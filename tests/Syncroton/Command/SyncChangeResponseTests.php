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
 * tests of the response to a Sync Change (16.0: ApplicationData, e.g. with the FileReferences of the attachments the
 * client added to a draft), without a database
 *
 * @package     Syncroton
 * @subpackage  Tests
 */
class Syncroton_Command_SyncChangeResponseTests extends \PHPUnit\Framework\TestCase
{
    /**
     * @var Syncroton_Command_Sync
     */
    protected $_sync;

    /**
     * @var Syncroton_Model_SyncCollection
     */
    protected $_collection;

    /**
     * @var DOMDocument
     */
    protected $_outputDom;

    protected function setUp(): void
    {
        $this->_sync = (new ReflectionClass('Syncroton_Command_Sync'))->newInstanceWithoutConstructor();
        $this->_collection = new Syncroton_Model_SyncCollection(['collectionId' => 'drafts-folder']);

        // ReflectionProperty::setValue() / ReflectionMethod::invokeArgs() reach protected members without
        // setAccessible() since PHP 8.1
        $this->_outputDom = (new DOMImplementation())->createDocument('uri:AirSync', 'Sync');
        (new ReflectionProperty($this->_sync, '_outputDom'))->setValue($this->_sync, $this->_outputDom);
        $this->_setDevice('16.0');
    }

    protected function _setDevice(string $acsVersion): void
    {
        (new ReflectionProperty($this->_sync, '_device'))->setValue($this->_sync,
            new Syncroton_Model_Device(['acsversion' => $acsVersion]));
    }

    protected function _call(string $method, ...$args)
    {
        return (new ReflectionMethod($this->_sync, $method))->invokeArgs($this->_sync, $args);
    }

    /**
     * backend which returns the FileReference of an attachment the client added (or throws $throw)
     */
    protected function _getBackend(?Exception $throw = null): Syncroton_Data_IDataChangeResponse
    {
        return new class ($throw) implements Syncroton_Data_IDataChangeResponse {
            public array $calls = [];

            public function __construct(private ?Exception $_throw)
            {
            }

            public function getChangeResponseData($folderId, $serverId, ?DateTime $instanceId = null)
            {
                $this->calls[] = [$folderId, $serverId, $instanceId];
                if ($this->_throw) {
                    throw $this->_throw;
                }

                return new Syncroton_Model_Email(['attachments' => [new Syncroton_Model_EmailAttachment([
                    'clientId'      => 'client-att-1',
                    'fileReference' => $serverId . ':2',
                ])]]);
            }
        };
    }

    /**
     * the children of Responses after _appendChangeResponse()
     */
    protected function _appendResponse(string $serverId, int $status, $applicationData = null): DOMElement
    {
        $responses = $this->_outputDom->documentElement->appendChild(
            $this->_outputDom->createElementNS('uri:AirSync', 'Responses'));

        $this->_call('_appendChangeResponse', $responses, $serverId, $status, $applicationData);

        return $responses;
    }

    public function testFileReferenceOfAnAddedAttachment()
    {
        $backend = $this->_getBackend();

        $applicationData = $this->_call('_getChangeResponseData', $backend, $this->_collection, 'draft-1');

        $this->assertSame([['drafts-folder', 'draft-1', null]], $backend->calls);
        $responses = $this->_appendResponse('draft-1', Syncroton_Command_Sync::STATUS_SUCCESS, $applicationData);

        $change = $responses->firstChild;
        $this->assertSame('Change', $change->localName);
        $children = [];
        foreach ($change->childNodes as $child) {
            $children[] = $child->localName;
        }
        // like Add: [MS-ASCMD] 2.2.3.24
        $this->assertSame(['ServerId', 'ApplicationData', 'Status'], $children);

        $xpath = new DOMXPath($this->_outputDom);
        $xpath->registerNamespace('AirSync', 'uri:AirSync');
        $xpath->registerNamespace('AirSyncBase', 'uri:AirSyncBase');
        $attachment = '//AirSync:Change/AirSync:ApplicationData/AirSyncBase:Attachments/AirSyncBase:Attachment';
        $this->assertSame('client-att-1', $xpath->query($attachment . '/AirSyncBase:ClientId')->item(0)?->textContent);
        $this->assertSame('draft-1:2', $xpath->query($attachment . '/AirSyncBase:FileReference')->item(0)?->textContent);
    }

    /**
     * a successful change without ApplicationData has no response (as before)
     */
    public function testNoResponseForSuccessfulChange()
    {
        $responses = $this->_appendResponse('draft-1', Syncroton_Command_Sync::STATUS_SUCCESS);

        $this->assertSame(0, $responses->childNodes->length);
    }

    public function testFailedChange()
    {
        $responses = $this->_appendResponse('draft-1', Syncroton_Command_Sync::STATUS_OBJECT_NOT_FOUND,
            $this->_call('_getChangeResponseData', $this->_getBackend(), $this->_collection, 'draft-1'));

        $children = [];
        foreach ($responses->firstChild->childNodes as $child) {
            $children[] = $child->localName . '=' . $child->textContent;
        }
        $this->assertSame(['ServerId=draft-1', 'Status=' . Syncroton_Command_Sync::STATUS_OBJECT_NOT_FOUND], $children);
    }

    /**
     * up to 14.1 the response to a change has no ApplicationData - the backend isn't asked
     */
    public function testNoApplicationDataUpTo141()
    {
        $this->_setDevice('14.1');
        $backend = $this->_getBackend();

        $this->assertNull($this->_call('_getChangeResponseData', $backend, $this->_collection, 'draft-1'));
        $this->assertSame([], $backend->calls);
    }

    /**
     * the item is changed anyway: only the ApplicationData of the response is missing
     */
    public function testBackendFails()
    {
        $this->assertNull($this->_call('_getChangeResponseData', $this->_getBackend(new Exception('failed')),
            $this->_collection, 'draft-1'));
    }
}
