<?php
/**
 * Syncroton
 *
 * @package     Syncroton
 * @subpackage  Tests
 * @license     http://www.tine20.org/licenses/lgpl.html LGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * the Find command without the database: a backend of the Search command answers the searches
 */
class Syncroton_Command_FindTestDouble extends Syncroton_Command_Find
{
    public array $searches = [];

    public ?Syncroton_Data_IDataSearch $backend = null;

    /**
     * without the backends of the registry (the signature is the one of Syncroton_Command_ICommand)
     */
    public function __construct($_requestBody, Syncroton_Model_IDevice $_device, $_policyKey)
    {
        $this->_requestBody = $_requestBody;
        $this->_device = $_device;
        $this->_syncTimeStamp = new DateTime('now', new DateTimeZone('UTC'));
        $imp = new DOMImplementation();
        $dtd = $imp->createDocumentType('AirSync', "-//AIRSYNC//DTD AirSync//EN", "http://www.microsoft.com/");
        $this->_outputDom = $imp->createDocument($this->_defaultNameSpace, $this->_documentElement, $dtd);
    }

    protected function _getSearchBackend($storeName)
    {
        $this->searches[] = $storeName;

        return $this->backend;
    }
}

/**
 * tests of the Find command ([MS-ASCMD] 2.2.1.2, protocol version 16.1)
 *
 * @package     Syncroton
 * @subpackage  Tests
 */
class Syncroton_Command_FindTests extends \PHPUnit\Framework\TestCase
{
    /**
     * a search backend which returns $results and remembers the requests
     */
    protected function _getBackend(array $results, ?int $total = null): Syncroton_Data_IDataSearch
    {
        return new class ($results, $total) implements Syncroton_Data_IDataSearch {
            public array $requests = [];

            public function __construct(private array $_results, private ?int $_total)
            {
            }

            public function search(Syncroton_Model_StoreRequest $store)
            {
                $this->requests[] = $store;

                return new Syncroton_Model_StoreResponse([
                    'result' => $this->_results,
                    'total'  => $this->_total ?? count($this->_results),
                ]);
            }
        };
    }

    protected function _getRequest(string $criterion): DOMDocument
    {
        $doc = new DOMDocument();
        $doc->loadXML('<?xml version="1.0" encoding="utf-8"?>
            <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
            <Find xmlns="uri:Find" xmlns:AirSync="uri:AirSync">
                <SearchId>7dc6ffa0-2aa5-43f6-b441-bdda13785428</SearchId>
                <ExecuteSearch>' . $criterion . '</ExecuteSearch>
            </Find>');

        return $doc;
    }

    protected function _find(string $criterion, ?Syncroton_Data_IDataSearch $backend, string $acsVersion = '16.1')
    {
        $find = new Syncroton_Command_FindTestDouble($this->_getRequest($criterion),
            new Syncroton_Model_Device(['acsversion' => $acsVersion]), null);
        $find->backend = $backend;
        $find->handle();
        $response = $find->getResponse();

        $xpath = new DOMXPath($response);
        $xpath->registerNamespace('Find', 'uri:Find');
        $xpath->registerNamespace('AirSync', 'uri:AirSync');
        $xpath->registerNamespace('Email', 'uri:Email');
        $xpath->registerNamespace('Email2', 'uri:Email2');
        $xpath->registerNamespace('ItemOperations', 'uri:ItemOperations');
        $xpath->registerNamespace('GAL', 'uri:GAL');

        return [$find, $xpath];
    }

    protected function _value(DOMXPath $xpath, string $query): ?string
    {
        $nodes = $xpath->query($query);

        return $nodes->length === 1 ? $nodes->item(0)->nodeValue : null;
    }

    protected function _getEmail(): Syncroton_Model_Email
    {
        return new Syncroton_Model_Email([
            'subject'      => 'Problem with your new mobile device partnership',
            'dateReceived' => new DateTime('2016-05-03 18:17:33', new DateTimeZone('UTC')),
            'displayTo'    => 'Mike Contoso',
            'cc'           => 'Mary Contoso; Susan Contoso',
            'importance'   => 2,
            'read'         => 0,
            'from'         => '"Microsoft Outlook" <MicrosoftExchange@contoso.com>',
            'body'         => new Syncroton_Model_EmailBody([
                'type' => Syncroton_Model_EmailBody::TYPE_HTML,
                'data' => '<p>You have <b>100</b> device   partnerships.</p>',
            ]),
            'attachments'  => [new Syncroton_Model_EmailAttachment(['displayName' => 'a.txt'])],
        ]);
    }

    /**
     * a mailbox search like the example of [MS-ASCMD] 4.11.1: the KQL property restriction is dropped, the result
     * has Class, ServerId and CollectionId in this order and the properties of the email
     */
    public function testMailboxSearch()
    {
        $backend = $this->_getBackend([new Syncroton_Model_StoreResponseResult([
            'class'        => 'Email',
            'longId'       => '5' . Syncroton_Data_AData::LONGID_DELIMITER . 'message-1',
            'collectionId' => '5',
            'properties'   => $this->_getEmail(),
        ])]);

        [$find, $xpath] = $this->_find('<MailBoxSearchCriterion><Query><AirSync:Class>Email</AirSync:Class>'
            . '<FreeText>subject: mobile</FreeText></Query><Options><Range>0-5</Range></Options>'
            . '</MailBoxSearchCriterion>', $backend);

        $this->assertSame([Syncroton_Data_Factory::STORE_EMAIL], $find->searches);
        $request = $backend->requests[0];
        $this->assertSame('mobile', $request->query['and']['freeText']);
        $this->assertSame([0, 5], $request->options['range']);
        $this->assertTrue($request->options['deepTraversal'], 'without CollectionId all folders are searched');
        $this->assertArrayNotHasKey('collections', $request->query['and']);

        $this->assertSame('1', $this->_value($xpath, '/Find:Find/Find:Status'));
        $this->assertSame('Mailbox', $this->_value($xpath, '//Find:Response/ItemOperations:Store'));
        $this->assertSame('1', $this->_value($xpath, '//Find:Response/Find:Status'));
        $this->assertSame('0-0', $this->_value($xpath, '//Find:Response/Find:Range'));
        $this->assertSame('1', $this->_value($xpath, '//Find:Response/Find:Total'));

        $children = [];
        foreach ($xpath->query('//Find:Response/Find:Result/*') as $child) {
            $children[] = $child->localName;
        }
        $this->assertSame(['Class', 'ServerId', 'CollectionId', 'Properties'], $children);
        $this->assertSame('message-1', $this->_value($xpath, '//Find:Result/AirSync:ServerId'));
        $this->assertSame('5', $this->_value($xpath, '//Find:Result/AirSync:CollectionId'));

        $properties = '//Find:Result/Find:Properties/';
        $this->assertSame('Problem with your new mobile device partnership',
            $this->_value($xpath, $properties . 'Email:Subject'));
        $this->assertSame('2016-05-03T18:17:33.000Z', $this->_value($xpath, $properties . 'Email:DateReceived'));
        $this->assertSame('Mike Contoso', $this->_value($xpath, $properties . 'Email:DisplayTo'));
        $this->assertSame('Mary Contoso; Susan Contoso', $this->_value($xpath, $properties . 'Find:DisplayCc'));
        $this->assertSame('2', $this->_value($xpath, $properties . 'Email:Importance'));
        $this->assertSame('0', $this->_value($xpath, $properties . 'Email:Read'));
        $this->assertSame('You have 100 device partnerships.', $this->_value($xpath, $properties . 'Find:Preview'));
        $this->assertSame('1', $this->_value($xpath, $properties . 'Find:HasAttachments'));
        $this->assertSame('"Microsoft Outlook" <MicrosoftExchange@contoso.com>',
            $this->_value($xpath, $properties . 'Email:From'));
    }

    /**
     * a CollectionId searches that folder, with DeepTraversal its subfolders too; the backend's total is kept
     */
    public function testMailboxSearchInFolder()
    {
        $backend = $this->_getBackend([], 0);
        [, $xpath] = $this->_find('<MailBoxSearchCriterion><Query><FreeText>invoice</FreeText>'
            . '<AirSync:Class>Email</AirSync:Class><AirSync:CollectionId>inbox</AirSync:CollectionId></Query>'
            . '</MailBoxSearchCriterion>', $backend);

        $request = $backend->requests[0];
        $this->assertSame(['inbox'], $request->query['and']['collections']);
        $this->assertFalse($request->options['deepTraversal']);
        $this->assertSame(Syncroton_Command_Find::DEFAULT_RANGE, $request->options['range']);
        $this->assertSame('1', $this->_value($xpath, '//Find:Response/Find:Status'));
        $this->assertSame(0, $xpath->query('//Find:Result')->length, 'no matches: no Result');
        $this->assertSame(0, $xpath->query('//Find:Response/Find:Range')->length);
        $this->assertSame('0', $this->_value($xpath, '//Find:Response/Find:Total'));

        $backend = $this->_getBackend([], 0);
        $this->_find('<MailBoxSearchCriterion><Query><FreeText>invoice</FreeText>'
            . '<AirSync:Class>Email</AirSync:Class><AirSync:CollectionId>inbox</AirSync:CollectionId></Query>'
            . '<Options><DeepTraversal/></Options></MailBoxSearchCriterion>', $backend);
        $this->assertTrue($backend->requests[0]->options['deepTraversal']);
    }

    /**
     * a GAL search: the backend of the GAL, at most 100 entries, the results with their GAL properties
     */
    public function testGALSearch()
    {
        $backend = $this->_getBackend([new Syncroton_Model_StoreResponseResult([
            'properties' => new Syncroton_Model_GAL([
                'displayName'  => 'Anna Weiss',
                'firstName'    => 'Anna',
                'lastName'     => 'Weiss',
                'emailAddress' => 'a.weiss@example.org',
                'phone'        => '+49 40 1234',
            ]),
        ])], 7);

        [$find, $xpath] = $this->_find('<GALSearchCriterion><Query>Weiss</Query>'
            . '<Options><Range>0-499</Range></Options></GALSearchCriterion>', $backend);

        $this->assertSame([Syncroton_Data_Factory::STORE_GAL], $find->searches);
        $this->assertSame('Weiss', $backend->requests[0]->query);
        $this->assertSame([0, 99], $backend->requests[0]->options['range'], 'at most 100 GAL entries');

        $this->assertSame('1', $this->_value($xpath, '/Find:Find/Find:Status'));
        $this->assertSame('Anna Weiss', $this->_value($xpath, '//Find:Result/Find:Properties/GAL:DisplayName'));
        $this->assertSame('a.weiss@example.org',
            $this->_value($xpath, '//Find:Result/Find:Properties/GAL:EmailAddress'));
        $this->assertSame('+49 40 1234', $this->_value($xpath, '//Find:Result/Find:Properties/GAL:Phone'));
        $this->assertSame('0-0', $this->_value($xpath, '//Find:Response/Find:Range'));
        $this->assertSame('7', $this->_value($xpath, '//Find:Response/Find:Total'));
    }

    /**
     * invalid requests: Status 2, no search
     */
    public function testInvalidRequests()
    {
        $invalid = [
            'protocol version 16.0' => ['<GALSearchCriterion><Query>Weiss</Query></GALSearchCriterion>', '16.0'],
            'no criterion'          => ['', '16.1'],
            'class Calendar'        => ['<MailBoxSearchCriterion><Query><AirSync:Class>Calendar</AirSync:Class>'
                . '<FreeText>x</FreeText></Query></MailBoxSearchCriterion>', '16.1'],
            'range 5-1'             => ['<GALSearchCriterion><Query>Weiss</Query><Options><Range>5-1</Range>'
                . '</Options></GALSearchCriterion>', '16.1'],
            'range up to 1000'      => ['<GALSearchCriterion><Query>Weiss</Query><Options><Range>0-1000</Range>'
                . '</Options></GALSearchCriterion>', '16.1'],
        ];

        foreach ($invalid as $case => [$criterion, $acsVersion]) {
            $backend = $this->_getBackend([]);
            [$find, $xpath] = $this->_find($criterion, $backend, $acsVersion);

            $this->assertSame('2', $this->_value($xpath, '/Find:Find/Find:Status'), $case);
            $this->assertSame(0, $xpath->query('//Find:Response')->length, $case);
            $this->assertSame([], $find->searches, $case);
        }
    }

    /**
     * an empty query (e.g. only a property restriction) finds nothing, without asking the backend; a paged request
     * gives the range of its results
     */
    public function testEmptyQueryAndPaging()
    {
        [$find, $xpath] = $this->_find('<MailBoxSearchCriterion><Query><AirSync:Class>Email</AirSync:Class>'
            . '<FreeText>subject:</FreeText></Query></MailBoxSearchCriterion>', $this->_getBackend([]));
        $this->assertSame([], $find->searches);
        $this->assertSame('1', $this->_value($xpath, '//Find:Response/Find:Status'));
        $this->assertSame('0', $this->_value($xpath, '//Find:Response/Find:Total'));

        $results = [];
        foreach (['a', 'b'] as $id) {
            $results[] = new Syncroton_Model_StoreResponseResult([
                'longId'     => 'inbox' . Syncroton_Data_AData::LONGID_DELIMITER . $id,
                'properties' => new Syncroton_Model_Email(['subject' => $id]),
            ]);
        }
        [, $xpath] = $this->_find('<MailBoxSearchCriterion><Query><AirSync:Class>Email</AirSync:Class>'
            . '<FreeText>invoice</FreeText></Query><Options><Range>10-19</Range></Options></MailBoxSearchCriterion>',
            $this->_getBackend($results, 12));
        $this->assertSame('10-11', $this->_value($xpath, '//Find:Response/Find:Range'));
        $this->assertSame('12', $this->_value($xpath, '//Find:Response/Find:Total'));
        $this->assertSame('inbox', $this->_value($xpath, '(//Find:Result)[1]/AirSync:CollectionId'),
            'the CollectionId of the LongId');
        $this->assertSame('0', $this->_value($xpath, '(//Find:Result)[1]/Find:Properties/Find:HasAttachments'));
    }

    /**
     * Find is offered to devices that may use 16.1 only
     */
    public function testOptionsOffersFindFor161Only()
    {
        $options = new Syncroton_Command_Options();

        $this->assertContains('Find', $options->getCommands(new Syncroton_Model_Device(['maxProtocolVersion' => '16.1'])));
        $this->assertNotContains('Find', $options->getCommands(new Syncroton_Model_Device(['maxProtocolVersion' => '16.0'])));
        $this->assertNotContains('Find', $options->getCommands(new Syncroton_Model_Device(['maxProtocolVersion' => '14.1'])));
    }

    /**
     * the WBXML of a Find response: the namespaces Find, AirSync, Email, Email2 and ItemOperations are encoded
     */
    public function testWbxmlEncoding()
    {
        $backend = $this->_getBackend([new Syncroton_Model_StoreResponseResult([
            'longId'     => '5' . Syncroton_Data_AData::LONGID_DELIMITER . 'message-1',
            'properties' => $this->_getEmail(),
        ])]);
        $find = new Syncroton_Command_FindTestDouble($this->_getRequest('<MailBoxSearchCriterion><Query>'
            . '<AirSync:Class>Email</AirSync:Class><FreeText>mobile</FreeText></Query></MailBoxSearchCriterion>'),
            new Syncroton_Model_Device(['acsversion' => '16.1']), null);
        $find->backend = $backend;
        $find->handle();
        $response = $find->getResponse();

        $outputStream = fopen('php://temp', 'r+');
        $encoder = new Syncroton_Wbxml_Encoder($outputStream, 'UTF-8', 3);
        $encoder->encode($response);
        rewind($outputStream);

        $decoder = new Syncroton_Wbxml_Decoder($outputStream);
        $decoded = $decoder->decode();

        $xpath = new DOMXPath($decoded);
        $xpath->registerNamespace('Find', 'uri:Find');
        $xpath->registerNamespace('Email', 'uri:Email');
        $this->assertSame('Problem with your new mobile device partnership',
            $this->_value($xpath, '//Find:Result/Find:Properties/Email:Subject'));
    }
}
