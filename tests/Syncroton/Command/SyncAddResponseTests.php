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
 * tests of the response to a Sync Add (16.0: ApplicationData with e.g. the UID of a calendar item), without a database
 *
 * @package     Syncroton
 * @subpackage  Tests
 */
class Syncroton_Command_SyncAddResponseTests extends \PHPUnit\Framework\TestCase
{
    /**
     * @var Syncroton_Command_Sync
     */
    protected $_sync;

    /**
     * @var Syncroton_Model_SyncCollection
     */
    protected $_collection;

    protected function setUp(): void
    {
        $this->_sync = (new ReflectionClass('Syncroton_Command_Sync'))->newInstanceWithoutConstructor();
        $this->_collection = new Syncroton_Model_SyncCollection(['collectionId' => 'calendar-folder']);

        $outputDom = (new DOMImplementation())->createDocument('uri:AirSync', 'Sync');
        $this->_setProperty('_outputDom', $outputDom);
        $this->_setDevice('16.1');
    }

    protected function _setProperty(string $name, $value): void
    {
        $property = new ReflectionProperty($this->_sync, $name);
        $property->setAccessible(true);
        $property->setValue($this->_sync, $value);
    }

    protected function _setDevice(string $acsVersion): void
    {
        $this->_setProperty('_device', new Syncroton_Model_Device(['acsversion' => $acsVersion]));
    }

    protected function _call(string $method, ...$args)
    {
        $reflectionMethod = new ReflectionMethod($this->_sync, $method);
        $reflectionMethod->setAccessible(true);

        return $reflectionMethod->invokeArgs($this->_sync, $args);
    }

    /**
     * backend which returns an event with the UID of the added item (or throws $throw)
     */
    protected function _getBackend(?Exception $throw = null): Syncroton_Data_IDataAddResponse
    {
        return new class ($throw) implements Syncroton_Data_IDataAddResponse {
            public array $calls = [];

            public function __construct(private ?Exception $_throw)
            {
            }

            public function getAddResponseData($folderId, $serverId)
            {
                $this->calls[] = [$folderId, $serverId];
                if ($this->_throw) {
                    throw $this->_throw;
                }

                return new Syncroton_Model_Event(['uID' => 'uid-of-' . $serverId]);
            }
        };
    }

    /**
     * the Add element that _appendAddResponse() appends to a new Responses element
     */
    protected function _appendResponse(array $entryData): DOMElement
    {
        $outputDom = new ReflectionProperty($this->_sync, '_outputDom');
        $outputDom->setAccessible(true);
        $dom = $outputDom->getValue($this->_sync);
        $responses = $dom->documentElement->appendChild($dom->createElementNS('uri:AirSync', 'Responses'));

        $this->_call('_appendAddResponse', $responses, $entryData);

        return $responses->firstChild;
    }

    public function testUidOfTheAddedItem()
    {
        $backend = $this->_getBackend();

        $applicationData = $this->_call('_getAddResponseData', $backend, $this->_collection, 'event-1');

        $this->assertSame([['calendar-folder', 'event-1']], $backend->calls);
        $this->assertInstanceOf('Syncroton_Model_Event', $applicationData);

        $add = $this->_appendResponse([
            'clientId'        => 'client-1',
            'serverId'        => 'event-1',
            'status'          => Syncroton_Command_Sync::STATUS_SUCCESS,
            'applicationData' => $applicationData,
        ]);

        // the order of the children of Add in Responses: [MS-ASCMD] 2.2.3.7.2
        $children = [];
        foreach ($add->childNodes as $child) {
            $children[] = $child->localName;
        }
        $this->assertSame(['ClientId', 'ServerId', 'ApplicationData', 'Status'], $children);

        $uid = $add->getElementsByTagNameNS('uri:Calendar', 'UID');
        $this->assertSame(1, $uid->length);
        $this->assertSame('uid-of-event-1', $uid->item(0)->textContent);
        $this->assertSame('ApplicationData', $uid->item(0)->parentNode->localName);
    }

    /**
     * up to 14.1 the response to an add has no ApplicationData - the backend isn't asked
     */
    public function testNoApplicationDataUpTo141()
    {
        $this->_setDevice('14.1');
        $backend = $this->_getBackend();

        $this->assertNull($this->_call('_getAddResponseData', $backend, $this->_collection, 'event-1'));
        $this->assertSame([], $backend->calls);
    }

    public function testBackendWithoutInterface()
    {
        $backend = new class {
            public function getAddResponseData($folderId, $serverId)
            {
                throw new Exception('must not be called');
            }
        };

        $this->assertNull($this->_call('_getAddResponseData', $backend, $this->_collection, 'event-1'));
    }

    /**
     * the item is added anyway: only the ApplicationData of the response is missing
     */
    public function testBackendFails()
    {
        $this->assertNull($this->_call('_getAddResponseData', $this->_getBackend(new Exception('failed')),
            $this->_collection, 'event-1'));
    }

    public function testFailedAdd()
    {
        $add = $this->_appendResponse([
            'clientId' => 'client-1',
            'status'   => Syncroton_Command_Sync::STATUS_SERVER_ERROR,
        ]);

        $children = [];
        foreach ($add->childNodes as $child) {
            $children[] = $child->localName . '=' . $child->textContent;
        }
        $this->assertSame(['ClientId=client-1', 'Status=' . Syncroton_Command_Sync::STATUS_SERVER_ERROR], $children);
    }
}
