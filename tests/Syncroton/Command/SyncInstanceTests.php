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
            'status' => Syncroton_Command_Sync::STATUS_SUCCESS,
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
}
