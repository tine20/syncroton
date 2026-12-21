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
 * tests of Sync Change / Delete of single occurrences (16.0: airsyncbase:InstanceId), without a database
 *
 * @package     Syncroton
 * @subpackage  Tests
 */
class Syncroton_Command_SyncInstanceTests extends \PHPUnit\Framework\TestCase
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
    }

    /**
     * backend which records the calls; $throw is thrown by updateInstance / deleteInstance
     */
    protected function _getBackend(?Exception $throw = null): Syncroton_Data_IDataCalendarInstances
    {
        return new class ($throw) implements Syncroton_Data_IDataCalendarInstances {
            public array $calls = [];

            public function __construct(private ?Exception $_throw)
            {
            }

            public function updateInstance($folderId, $serverId, DateTime $instanceId, Syncroton_Model_IEntry $entry)
            {
                $this->calls[] = ['update', $folderId, $serverId, $instanceId, $entry];
                if ($this->_throw) {
                    throw $this->_throw;
                }
            }

            public function deleteInstance($folderId, $serverId, DateTime $instanceId)
            {
                $this->calls[] = ['delete', $folderId, $serverId, $instanceId];
                if ($this->_throw) {
                    throw $this->_throw;
                }
            }
        };
    }

    protected function _command(string $name, string $instanceId, string $applicationData = ''): SimpleXMLElement
    {
        return new SimpleXMLElement('
            <' . $name . ' xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Calendar="uri:Calendar">
                <ServerId>series-1</ServerId>
                <AirSyncBase:InstanceId>' . $instanceId . '</AirSyncBase:InstanceId>
                ' . $applicationData . '
            </' . $name . '>
        ');
    }

    protected function _call(string $method, ...$args): array
    {
        $clientModifications = ['changed' => [], 'forceChange' => [], 'instances' => []];
        $args[] = &$clientModifications;

        $reflectionMethod = new ReflectionMethod($this->_sync, $method);
        $reflectionMethod->setAccessible(true);
        $reflectionMethod->invokeArgs($this->_sync, $args);

        return $clientModifications;
    }

    public function testUpdateInstance()
    {
        $backend = $this->_getBackend();
        $change = $this->_command('Change', '20261218T090000Z',
            '<ApplicationData><Calendar:Subject>moved</Calendar:Subject></ApplicationData>');

        $result = $this->_call('_updateInstance', $backend, $this->_collection, 'Syncroton_Model_Event', $change);

        $this->assertCount(1, $backend->calls);
        [$call, $folderId, $serverId, $instanceId, $entry] = $backend->calls[0];
        $this->assertSame(['update', 'calendar-folder', 'series-1'], [$call, $folderId, $serverId]);
        $this->assertEquals(new DateTime('2026-12-18 09:00:00', new DateTimeZone('UTC')), $instanceId);
        $this->assertSame('UTC', $instanceId->getTimezone()->getName());
        $this->assertInstanceOf('Syncroton_Model_Event', $entry);
        $this->assertSame('moved', $entry->subject);

        $this->assertSame([[
            'command' => 'Change', 'serverId' => 'series-1', 'instanceId' => '20261218T090000Z',
            'status' => Syncroton_Command_Sync::STATUS_SUCCESS, 'applicationData' => null,
        ]], $result['instances']);
        $this->assertSame(['series-1' => Syncroton_Command_Sync::STATUS_SUCCESS], $result['changed'],
            'the series counts as changed by the client (no echo to the client, new SyncKey)');
        $this->assertSame([], $result['forceChange']);
    }

    /**
     * a backend without single occurrences must never get the change (it would change the whole series)
     */
    public function testUpdateInstanceWithoutSupport()
    {
        $backend = new class {
            public array $calls = [];
            public function updateEntry(...$args)
            {
                $this->calls[] = $args;
            }
        };
        $change = $this->_command('Change', '20261218T090000Z', '<ApplicationData/>');

        $result = $this->_call('_updateInstance', $backend, $this->_collection, 'Syncroton_Model_Event', $change);

        $this->assertSame([], $backend->calls);
        $this->assertSame(Syncroton_Command_Sync::STATUS_ERROR_IN_CLIENT_SERVER_CONVERSION, $result['instances'][0]['status']);
    }

    public function testUpdateInstanceInvalidInstanceId()
    {
        $backend = $this->_getBackend();
        $change = $this->_command('Change', '2026-12-18T09:00:00.000Z', '<ApplicationData/>');

        $result = $this->_call('_updateInstance', $backend, $this->_collection, 'Syncroton_Model_Event', $change);

        $this->assertSame([], $backend->calls);
        $this->assertSame(Syncroton_Command_Sync::STATUS_ERROR_IN_CLIENT_SERVER_CONVERSION, $result['instances'][0]['status']);
        $this->assertSame('2026-12-18T09:00:00.000Z', $result['instances'][0]['instanceId'], 'the response repeats it');
    }

    public function testUpdateInstanceAccessDenied()
    {
        $change = $this->_command('Change', '20261218T090000Z', '<ApplicationData/>');

        $result = $this->_call('_updateInstance', $this->_getBackend(new Syncroton_Exception_AccessDenied()),
            $this->_collection, 'Syncroton_Model_Event', $change);

        $this->assertSame(Syncroton_Command_Sync::STATUS_CONFLICT_MATCHING_THE_CLIENT_AND_SERVER_OBJECT,
            $result['instances'][0]['status']);
        $this->assertSame(['series-1' => 'series-1'], $result['forceChange'], 'the server sends the series again');
    }

    public function testDeleteInstance()
    {
        $backend = $this->_getBackend();

        $result = $this->_call('_deleteInstance', $backend, $this->_collection,
            $this->_command('Delete', '20261225T100000Z'));

        $this->assertSame('delete', $backend->calls[0][0]);
        $this->assertSame('series-1', $backend->calls[0][2]);
        $this->assertEquals(new DateTime('2026-12-25 10:00:00', new DateTimeZone('UTC')), $backend->calls[0][3]);
        $this->assertSame('Delete', $result['instances'][0]['command']);
        $this->assertSame(Syncroton_Command_Sync::STATUS_SUCCESS, $result['instances'][0]['status']);
        $this->assertSame(['series-1' => Syncroton_Command_Sync::STATUS_SUCCESS], $result['changed']);
    }

    public function testDeleteInstanceFailures()
    {
        $delete = $this->_command('Delete', '20261225T100000Z');

        // gone already: the delete of the client is done
        $result = $this->_call('_deleteInstance', $this->_getBackend(new Syncroton_Exception_NotFound()),
            $this->_collection, $delete);
        $this->assertSame(Syncroton_Command_Sync::STATUS_SUCCESS, $result['instances'][0]['status']);
        $this->assertSame([], $result['forceChange']);

        // other errors: the server sends the series again
        $result = $this->_call('_deleteInstance', $this->_getBackend(new Syncroton_Exception('failed')),
            $this->_collection, $delete);
        $this->assertSame(Syncroton_Command_Sync::STATUS_SERVER_ERROR, $result['instances'][0]['status']);
        $this->assertSame(['series-1' => 'series-1'], $result['forceChange']);
    }
    /**
     * 16.0: the response to the change of an occurrence has the ApplicationData of the backend, e.g. the
     * FileReference of an attachment the client added to the occurrence ([MS-ASAIRS] 2.2.2.7)
     */
    public function testUpdateInstanceChangeResponse()
    {
        $backend = new class implements Syncroton_Data_IDataCalendarInstances, Syncroton_Data_IDataChangeResponse {
            public array $calls = [];

            public function updateInstance($folderId, $serverId, DateTime $instanceId, Syncroton_Model_IEntry $entry)
            {
                $this->calls[] = ['update', $serverId, $entry->attachmentsAdd[0]->clientId];
            }

            public function deleteInstance($folderId, $serverId, DateTime $instanceId)
            {
            }

            public function getChangeResponseData($folderId, $serverId, ?DateTime $instanceId = null)
            {
                $this->calls[] = ['response', $serverId, $instanceId];

                return new Syncroton_Model_Event(['attachments' => [new Syncroton_Model_EmailAttachment([
                    'clientId'      => 'client-att-1',
                    'fileReference' => 'exception-1:att-1',
                ])]]);
            }
        };
        (new ReflectionProperty($this->_sync, '_device'))->setValue($this->_sync,
            new Syncroton_Model_Device(['acsversion' => '16.0']));
        $change = $this->_command('Change', '20261218T090000Z', '
            <ApplicationData>
                <AirSyncBase:Attachments>
                    <AirSyncBase:Add>
                        <AirSyncBase:ClientId>client-att-1</AirSyncBase:ClientId>
                        <AirSyncBase:DisplayName>agenda.txt</AirSyncBase:DisplayName>
                        <AirSyncBase:Method>1</AirSyncBase:Method>
                        <AirSyncBase:Content>the agenda</AirSyncBase:Content>
                    </AirSyncBase:Add>
                </AirSyncBase:Attachments>
            </ApplicationData>');

        $result = $this->_call('_updateInstance', $backend, $this->_collection, 'Syncroton_Model_Event', $change);

        $instanceId = new DateTime('2026-12-18 09:00:00', new DateTimeZone('UTC'));
        $this->assertEquals([['update', 'series-1', 'client-att-1'], ['response', 'series-1', $instanceId]],
            $backend->calls);
        $this->assertSame(Syncroton_Command_Sync::STATUS_SUCCESS, $result['instances'][0]['status']);

        $xpath = $this->_appendInstanceResponse($result['instances'][0]);
        $this->assertSame(['ServerId', 'InstanceId', 'ApplicationData', 'Status'], $this->_childNames($xpath));
        $attachment = '//AirSync:Change/AirSync:ApplicationData/AirSyncBase:Attachments/AirSyncBase:Attachment';
        $this->assertSame('client-att-1', $xpath->query($attachment . '/AirSyncBase:ClientId')->item(0)?->textContent);
        $this->assertSame('exception-1:att-1',
            $xpath->query($attachment . '/AirSyncBase:FileReference')->item(0)?->textContent);
    }

    /**
     * a failed change / delete of an occurrence has a response with its InstanceId, a successful one without
     * ApplicationData has none
     */
    public function testInstanceResponses()
    {
        $instance = [
            'command' => 'Delete', 'serverId' => 'series-1', 'instanceId' => '20261225T100000Z',
            'status' => Syncroton_Command_Sync::STATUS_SERVER_ERROR, 'applicationData' => null,
        ];

        $xpath = $this->_appendInstanceResponse($instance);
        $this->assertSame(['ServerId', 'InstanceId', 'Status'], $this->_childNames($xpath));
        $this->assertSame('20261225T100000Z', $xpath->query('//AirSyncBase:InstanceId')->item(0)?->textContent);

        $instance['status'] = Syncroton_Command_Sync::STATUS_SUCCESS;
        $xpath = $this->_appendInstanceResponse($instance);
        $this->assertSame(0, $xpath->query('//AirSync:Responses/*')->length);
    }

    /**
     * Responses with the response to the change / delete of an occurrence
     */
    protected function _appendInstanceResponse(array $instance): DOMXPath
    {
        $outputDom = (new DOMImplementation())->createDocument('uri:AirSync', 'Sync');
        (new ReflectionProperty($this->_sync, '_outputDom'))->setValue($this->_sync, $outputDom);
        $responses = $outputDom->documentElement->appendChild($outputDom->createElementNS('uri:AirSync', 'Responses'));

        (new ReflectionMethod($this->_sync, '_appendInstanceResponse'))->invokeArgs($this->_sync, [$responses, $instance]);

        $xpath = new DOMXPath($outputDom);
        $xpath->registerNamespace('AirSync', 'uri:AirSync');
        $xpath->registerNamespace('AirSyncBase', 'uri:AirSyncBase');

        return $xpath;
    }

    /**
     * the names of the children of the (first) response
     */
    protected function _childNames(DOMXPath $xpath): array
    {
        $names = [];
        foreach ($xpath->query('//AirSync:Responses/*[1]/*') as $child) {
            $names[] = $child->localName;
        }

        return $names;
    }
}
