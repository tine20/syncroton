<?php
/**
 * Syncroton
 *
 * @package     Syncroton
 * @subpackage  Tests
 * @license     http://www.tine20.org/licenses/lgpl.html LGPL Version 3
 * @copyright   Copyright (c) 2009-2022 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 */

/**
 * class to test <...>
 *
 * @package     Syncroton
 * @subpackage  Tests
 */
class Syncroton_Model_EmailTests extends Syncroton_Model_ATestCase
{
    protected $_testXMLInput = '<!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
        <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Email="uri:Email" xmlns:Tasks="uri:Tasks">
            <Collections>
                <Collection>
                    <SyncKey>17</SyncKey>
                    <CollectionId>a130b7462fde72c7d6215ce32226e1794d631fa8</CollectionId>
                    <DeletesAsMoves>1</DeletesAsMoves>
                    <GetChanges/>
                    <WindowSize>5</WindowSize>
                    <Options><FilterType>5</FilterType><BodyPreference xmlns="uri:AirSyncBase"><Type>2</Type><TruncationSize>200000</TruncationSize></BodyPreference></Options>
                    <Commands>
                        <Change>
                            <ServerId>193556ef7ce9ad9a6c3997b51b1c9e646c6cf373</ServerId>
                            <ApplicationData>
                                <Read xmlns="uri:Email">1</Read>
                                <Flag xmlns="uri:Email">
                                    <Status xmlns="uri:Email">2</Status>
                                    <FlagType xmlns="uri:Email">for Follow Up</FlagType>
                                    <StartDate xmlns="uri:Tasks">2009-02-24T08:00:00.000Z</StartDate>
                                    <UtcStartDate xmlns="uri:Tasks">2009-02-24T08:00:00.000Z</UtcStartDate>
                                    <DueDate xmlns="uri:Tasks">2009-02-25T12:00:00.000Z</DueDate>
                                    <UtcDueDate xmlns="uri:Tasks">2009-02-25T12:00:00.000Z</UtcDueDate>
                                    <ReminderSet xmlns="uri:Tasks">0</ReminderSet>
                                </Flag>
                            </ApplicationData>
                        </Change>
                    </Commands>
                </Collection>
            </Collections>
        </Sync>';
    
    /**
     * test add contact
     */
    public function testParseSimpleXMLElement()
    {
        $xml = new SimpleXMLElement($this->_testXMLInput);
        $email = new Syncroton_Model_Email($xml->Collections->Collection->Commands->Change->ApplicationData);
    
        #foreach ($event as $key => $value) {echo "$key: "; var_dump($value);}
    
        $this->assertEquals(2, count($email));
        $this->assertEquals(1, $email->read);
        $this->assertTrue($email->flag instanceof Syncroton_Model_EmailFlag);
        
        // validate flags        
        $this->assertEquals('0', $email->flag->reminderSet);
        $this->assertEquals('20090224T080000Z', $email->flag->startDate->format("Ymd\THis\Z"), 'StartDate');
        $this->assertEquals('20090224T080000Z', $email->flag->utcStartDate->format("Ymd\THis\Z"), 'UtcStartDate');
        $this->assertEquals('20090225T120000Z', $email->flag->dueDate->format("Ymd\THis\Z"), 'DueDate');
        $this->assertEquals('20090225T120000Z', $email->flag->utcDueDate->format("Ymd\THis\Z"), 'UtcDueDate');
    }
    
    /**
     * test xml generation for Android
     */
    public function testAppendXmlDataAS141()
    {
        $imp                   = new DOMImplementation();
        
        $dtd                   = $imp->createDocumentType('AirSync', "-//AIRSYNC//DTD AirSync//EN", "http://www.microsoft.com/");
        $testDoc               = $imp->createDocument('uri:AirSync', 'Sync', $dtd);
        $testDoc->documentElement->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:Syncroton', 'uri:Syncroton');
        $testDoc->formatOutput = true;
        $testDoc->encoding     = 'utf-8';
        
        $appData = $testDoc->documentElement->appendChild($testDoc->createElementNS('uri:AirSync', 'ApplicationData'));
        
        $email = new Syncroton_Model_Email(array(
            'accountId'    => 'FooBar',
            'attachments'  => array(
                new Syncroton_Model_EmailAttachment(array(
                    'displayName'   => 'example.pdf',
                    'fileReference' => '12345abcd',
                    'umAttOrder'    => 1
                )) 
            ),
            'categories'   => array('123', '456'),
            'cc'           => 'l.kneschke@metaways.de',
            'dateReceived' => new DateTime('2012-03-21 14:00:00', new DateTimeZone('UTC')), 
            'flag'         => new Syncroton_Model_EmailFlag(array(
                'status'       => Syncroton_Model_EmailFlag::STATUS_COMPLETE,
                'flagType'     => 'FollowUp',
                'reminderSet'  => 0,
            )),
            'from'         => 'k.kneschke@metaways.de',
            'subject'      => 'Test Subject',
            'to'           => 'j.kneschke@metaways.de',
            'read'         => 1,
            'body'         => new Syncroton_Model_EmailBody(array(
                'type'         => Syncroton_Model_EmailBody::TYPE_HTML,
                'data'         => 'Hallo <br>',
                'estimatedDataSize' => 1234,
                'truncated'    => 1
            )),
            'conversationId' => "\x00\x01\x02\x03"
        ));
        
        $this->_testDevice->acsversion = '14.1';
        $email->appendXML($appData, $this->_testDevice);
        
        #echo $testDoc->saveXML(); 
        
        $xpath = new DomXPath($testDoc);
        $xpath->registerNamespace('AirSync', 'uri:AirSync');
        $xpath->registerNamespace('AirSyncBase', 'uri:AirSyncBase');
        $xpath->registerNamespace('Email', 'uri:Email');
        $xpath->registerNamespace('Email2', 'uri:Email2');
        $xpath->registerNamespace('Tasks', 'uri:Tasks');
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/Email2:AccountId');
        $this->assertEquals(1, $nodes->length, $testDoc->saveXML());
        $this->assertEquals('FooBar', $nodes->item(0)->nodeValue, $testDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/Email:DateReceived');
        $this->assertEquals(1, $nodes->length, $testDoc->saveXML());
        $this->assertEquals('2012-03-21T14:00:00.000Z', $nodes->item(0)->nodeValue, $testDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/AirSyncBase:Attachments/AirSyncBase:Attachment/AirSyncBase:FileReference');
        $this->assertEquals(1, $nodes->length, $testDoc->saveXML());
        $this->assertEquals('12345abcd', $nodes->item(0)->nodeValue, $testDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/AirSyncBase:Attachments/AirSyncBase:Attachment/Email2:UmAttOrder');
        $this->assertEquals(1, $nodes->length, $testDoc->saveXML());
        $this->assertEquals('1', $nodes->item(0)->nodeValue, $testDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/AirSyncBase:Body/AirSyncBase:Type');
        $this->assertEquals(1, $nodes->length, $testDoc->saveXML());
        $this->assertEquals(Syncroton_Model_EmailBody::TYPE_HTML, $nodes->item(0)->nodeValue, $testDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/Email2:ConversationId');
        $this->assertEquals(1, $nodes->length, $testDoc->saveXML());
        $this->assertEquals("AAECAw==", $nodes->item(0)->nodeValue, $testDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/Email:Flag/Tasks:ReminderSet');
        $this->assertEquals(1, $nodes->length, $testDoc->saveXML());
        $this->assertEquals('0', $nodes->item(0)->nodeValue, $testDoc->saveXML());
        
        // try to encode XML until we have wbxml tests
        $outputStream = fopen("php://temp", 'r+');
        $encoder = new Syncroton_Wbxml_Encoder($outputStream, 'UTF-8', 3);
        $encoder->encode($testDoc);
        
        #rewind($outputStream);
        #file_put_contents('/tmp/wbxml.dump', $outputStream);
    }
    /**
     * test xml generation for Android
     */
    public function testAppendXmlDataAS120()
    {
        $imp                   = new DOMImplementation();
        
        $dtd                   = $imp->createDocumentType('AirSync', "-//AIRSYNC//DTD AirSync//EN", "http://www.microsoft.com/");
        $testDoc               = $imp->createDocument('uri:AirSync', 'Sync', $dtd);
        $testDoc->documentElement->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:Syncroton', 'uri:Syncroton');
        $testDoc->formatOutput = true;
        $testDoc->encoding     = 'utf-8';
        
        $appData = $testDoc->documentElement->appendChild($testDoc->createElementNS('uri:AirSync', 'ApplicationData'));
        
        $email = new Syncroton_Model_Email(array(
            'accountId'    => 'FooBar',
            'attachments'  => array(
                new Syncroton_Model_EmailAttachment(array(
                    'displayName'   => 'example.pdf',
                    'fileReference' => '12345abcd',
                    'umAttOrder'    => 1
                )) 
            ),
            'categories'   => array('123', '456'),
            'cc'           => 'l.kneschke@metaways.de',
            'dateReceived' => new DateTime('2012-03-21 14:00:00', new DateTimeZone('UTC')), 
            'flag'         => new Syncroton_Model_EmailFlag(array(
                'status'       => Syncroton_Model_EmailFlag::STATUS_COMPLETE,
                'reminderTime' => new DateTime('2012-04-21 14:00:00', new DateTimeZone('UTC'))
            )),
            'from'         => 'k.kneschke@metaways.de',
            'subject'      => 'Test Subject',
            'to'           => 'j.kneschke@metaways.de',
            'read'         => 1,
            'body'         => new Syncroton_Model_EmailBody(array(
                'type'         => Syncroton_Model_EmailBody::TYPE_HTML,
                'data'         => 'Hallo <br>',
                'estimatedDataSize' => 1234,
                'truncated'    => 1
            )),
            'conversationId' => 'abcd'
        ));
        
        $this->_testDevice->acsversion = '12.0';
        $email->appendXML($appData, $this->_testDevice);
        
        #echo $testDoc->saveXML(); 
        
        $xpath = new DomXPath($testDoc);
        $xpath->registerNamespace('AirSync', 'uri:AirSync');
        $xpath->registerNamespace('AirSyncBase', 'uri:AirSyncBase');
        $xpath->registerNamespace('Email', 'uri:Email');
        $xpath->registerNamespace('Email2', 'uri:Email2');
        $xpath->registerNamespace('Tasks', 'uri:Tasks');
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/Email2:AccountId');
        $this->assertEquals(0, $nodes->length, $testDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/Email:DateReceived');
        $this->assertEquals(1, $nodes->length, $testDoc->saveXML());
        $this->assertEquals('2012-03-21T14:00:00.000Z', $nodes->item(0)->nodeValue, $testDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/AirSyncBase:Attachments/AirSyncBase:Attachment/AirSyncBase:FileReference');
        $this->assertEquals(1, $nodes->length, $testDoc->saveXML());
        $this->assertEquals('12345abcd', $nodes->item(0)->nodeValue, $testDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/AirSyncBase:Attachments/AirSyncBase:Attachment/Email2:UmAttOrder');
        $this->assertEquals(0, $nodes->length, $testDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/AirSyncBase:Body/AirSyncBase:Type');
        $this->assertEquals(1, $nodes->length, $testDoc->saveXML());
        $this->assertEquals(Syncroton_Model_EmailBody::TYPE_HTML, $nodes->item(0)->nodeValue, $testDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/Email2:ConversationId');
        $this->assertEquals(0, $nodes->length, $testDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/Email:Flag/Tasks:ReminderTime');
        $this->assertEquals(1, $nodes->length, $testDoc->saveXML());
        $this->assertEquals('2012-04-21T14:00:00.000Z', $nodes->item(0)->nodeValue, $testDoc->saveXML());
        
        // try to encode XML until we have wbxml tests
        $outputStream = fopen("php://temp", 'r+');
        $encoder = new Syncroton_Wbxml_Encoder($outputStream, 'UTF-8', 3);
        $encoder->encode($testDoc);
    }

    /**
     * a draft of the client (16.0): Bcc, Send and the attachments it adds / removes ([MS-ASEMAIL] 3.1.5.4)
     */
    public function testParseDraft()
    {
        $xml = new SimpleXMLElement('<ApplicationData xmlns="uri:AirSync" xmlns:Email="uri:Email"
                xmlns:Email2="uri:Email2" xmlns:AirSyncBase="uri:AirSyncBase">
            <Email:To>"Device User 2" &lt;user2@example.com&gt;</Email:To>
            <Email2:Bcc>"Device User 3" &lt;user3@example.com&gt;</Email2:Bcc>
            <Email:Subject>draft with attachments</Email:Subject>
            <AirSyncBase:Body><AirSyncBase:Type>1</AirSyncBase:Type><AirSyncBase:Data>the text</AirSyncBase:Data></AirSyncBase:Body>
            <AirSyncBase:Attachments>
                <AirSyncBase:Add>
                    <AirSyncBase:ClientId>client-att-1</AirSyncBase:ClientId>
                    <AirSyncBase:Content>exampleTextContents</AirSyncBase:Content>
                    <AirSyncBase:DisplayName>example.txt</AirSyncBase:DisplayName>
                    <AirSyncBase:Method>1</AirSyncBase:Method>
                    <AirSyncBase:ContentType>text/plain</AirSyncBase:ContentType>
                </AirSyncBase:Add>
                <AirSyncBase:Delete><AirSyncBase:FileReference>5:1:2</AirSyncBase:FileReference></AirSyncBase:Delete>
            </AirSyncBase:Attachments>
            <Email2:Send/>
        </ApplicationData>');

        $email = new Syncroton_Model_Email($xml);

        $this->assertSame('"Device User 3" <user3@example.com>', $email->bcc);
        $this->assertTrue(isset($email->send), 'Send: the client sends the draft');
        $this->assertSame('the text', $email->body->data);
        $this->assertCount(1, $email->attachmentsAdd);
        $add = $email->attachmentsAdd[0];
        $this->assertSame('client-att-1', $add->clientId);
        $this->assertSame('exampleTextContents', $add->content);
        $this->assertSame('example.txt', $add->displayName);
        $this->assertSame(1, $add->method);
        $this->assertSame('text/plain', $add->contentType);
        $this->assertSame(['5:1:2'], $email->attachmentsDelete);
        $this->assertEmpty($email->attachments, 'no Attachment elements in a request');

        $email = new Syncroton_Model_Email(new SimpleXMLElement('<ApplicationData xmlns="uri:AirSync"
            xmlns:Email="uri:Email"><Email:Read>1</Email:Read></ApplicationData>'));
        $this->assertFalse(isset($email->send), 'without Send the draft is saved');
        $this->assertFalse(isset($email->attachmentsAdd));
        $this->assertFalse(isset($email->attachmentsDelete));
    }

    /**
     * the content of an added attachment is opaque binary data in WBXML, e.g. with NUL bytes
     */
    public function testDraftAttachmentContentFromWbxml()
    {
        $content = "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\xff";

        $dom = (new DOMImplementation())->createDocument('uri:AirSync', 'Sync',
            (new DOMImplementation())->createDocumentType('AirSync', '-//AIRSYNC//DTD AirSync//EN',
                'http://www.microsoft.com/'));
        $applicationData = $dom->documentElement->appendChild($dom->createElementNS('uri:AirSync', 'ApplicationData'));
        $attachments = $applicationData->appendChild($dom->createElementNS('uri:AirSyncBase', 'Attachments'));
        $add = $attachments->appendChild($dom->createElementNS('uri:AirSyncBase', 'Add'));
        $add->appendChild($dom->createElementNS('uri:AirSyncBase', 'ClientId', 'client-att-1'));
        $contentElement = $add->appendChild($dom->createElementNS('uri:AirSyncBase', 'Content'));
        $contentElement->setAttributeNS('uri:Syncroton', 'Syncroton:encoding', 'opaque');
        $contentElement->appendChild($dom->createCDATASection(base64_encode($content)));
        $add->appendChild($dom->createElementNS('uri:AirSyncBase', 'DisplayName', 'image.png'));

        $stream = fopen('php://temp', 'r+');
        (new Syncroton_Wbxml_Encoder($stream, 'UTF-8', 3))->encode($dom);
        rewind($stream);
        $decoded = (new Syncroton_Wbxml_Decoder($stream))->decode();

        $email = new Syncroton_Model_Email(simplexml_import_dom($decoded)->ApplicationData);

        $this->assertSame($content, $email->attachmentsAdd[0]->content);
        $this->assertSame('image.png', $email->attachmentsAdd[0]->displayName);
    }

    /**
     * server to client: IsDraft, Bcc of a draft and the ClientId of the FileReference of an added attachment only in
     * 16.0 and later
     */
    public function testAppendXmlDraft()
    {
        $email = new Syncroton_Model_Email([
            'subject'     => 'draft',
            'bcc'         => 'user3@example.com',
            'isDraft'     => 1,
            'attachments' => [new Syncroton_Model_EmailAttachment([
                'clientId'      => 'client-att-1',
                'fileReference' => 'message-1:2',
            ])],
        ]);

        foreach (['16.0' => true, '14.1' => false] as $acsVersion => $expected) {
            $dom = (new DOMImplementation())->createDocument('uri:AirSync', 'Sync');
            $element = $dom->documentElement->appendChild($dom->createElementNS('uri:AirSync', 'ApplicationData'));
            $email->appendXML($element, new Syncroton_Model_Device(['acsversion' => $acsVersion]));

            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('Email2', 'uri:Email2');
            $xpath->registerNamespace('AirSyncBase', 'uri:AirSyncBase');
            $this->assertSame($expected ? 1 : 0, $xpath->query('//Email2:IsDraft')->length, $acsVersion);
            $this->assertSame($expected ? 1 : 0, $xpath->query('//Email2:Bcc')->length, $acsVersion);
            $this->assertSame($expected ? 1 : 0, $xpath->query('//AirSyncBase:Attachment/AirSyncBase:ClientId')->length,
                $acsVersion);
            $this->assertSame(1, $xpath->query('//AirSyncBase:Attachment/AirSyncBase:FileReference')->length);
        }
    }

    /**
     * byte sequences that are no valid UTF-8, but pass iconv of glibc: a code point above U+10FFFF, the lead byte
     * \xF5 and a 5 byte sequence - the xml parser of the encoder refused them ("XML error: Invalid character")
     */
    public function testAppendXmlInvalidUtf8()
    {
        $imp     = new DOMImplementation();
        $dtd     = $imp->createDocumentType('AirSync', "-//AIRSYNC//DTD AirSync//EN", "http://www.microsoft.com/");
        $testDoc = $imp->createDocument('uri:AirSync', 'Sync', $dtd);
        $testDoc->encoding = 'utf-8';
        $appData = $testDoc->documentElement->appendChild($testDoc->createElementNS('uri:AirSync', 'ApplicationData'));

        $email = new Syncroton_Model_Email([
            'subject' => "Sub\xF4\x90\x80\x80ject",
            'from'    => "fr\xF8\x88\x80\x80\x80om@example.com",
            'body'    => new Syncroton_Model_EmailBody([
                'type' => Syncroton_Model_EmailBody::TYPE_PLAINTEXT,
                'data' => "Hällo\xF5\x80\x80\x80 Welt",
            ]),
        ]);
        $this->_testDevice->acsversion = '14.1';
        $email->appendXML($appData, $this->_testDevice);

        $xpath = new DOMXPath($testDoc);
        $xpath->registerNamespace('Email', 'uri:Email');
        $xpath->registerNamespace('AirSyncBase', 'uri:AirSyncBase');
        foreach ([
            '//Email:Subject'                     => ['Sub', 'ject'],
            '//Email:From'                        => ['fr', 'om@example.com'],
            '//AirSyncBase:Body/AirSyncBase:Data' => ['Hällo', ' Welt'],
        ] as $query => [$start, $end]) {
            $value = $xpath->query($query)->item(0)->nodeValue;
            $this->assertSame(1, preg_match('//u', $value), $query . ' is no valid UTF-8: ' . bin2hex($value));
            $this->assertStringStartsWith($start, $value, $query);
            $this->assertStringEndsWith($end, $value, $query);
        }

        $outputStream = fopen("php://temp", 'r+');
        $encoder = new Syncroton_Wbxml_Encoder($outputStream, 'UTF-8', 3);
        $encoder->encode($testDoc);

        rewind($outputStream);
        $this->assertStringContainsString(' Welt', stream_get_contents($outputStream));
    }
}
