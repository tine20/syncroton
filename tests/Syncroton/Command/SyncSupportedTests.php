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
 * tests of the Supported element of the initial Sync of a folder ([MS-ASCMD] 2.2.3.179), without a database
 *
 * @package     Syncroton
 * @subpackage  Tests
 */
class Syncroton_Command_SyncSupportedTests extends \PHPUnit\Framework\TestCase
{
    /**
     * @var Syncroton_Command_Sync
     */
    protected $_sync;

    /**
     * folder backend which only records its updates
     */
    protected $_folderBackend;

    protected function setUp(): void
    {
        $this->_sync = (new ReflectionClass('Syncroton_Command_Sync'))->newInstanceWithoutConstructor();
        $this->_folderBackend = new class extends Syncroton_Backend_Folder {
            public array $updated = [];

            public function __construct()
            {
            }

            public function update($model)
            {
                $this->updated[] = $model->supportedfields;

                return $model;
            }
        };

        $property = new ReflectionProperty($this->_sync, '_folderBackend');
        $property->setAccessible(true);
        $property->setValue($this->_sync, $this->_folderBackend);
    }

    /**
     * the collection of an initial Sync (SyncKey 0) of a folder of the class
     */
    protected function _getCollection(string $class, ?string $supported, ?array $storedSupported = null): Syncroton_Model_SyncCollection
    {
        $xml = new SimpleXMLElement('<Sync xmlns="uri:AirSync" xmlns:Contacts="uri:Contacts"'
            . ' xmlns:Calendar="uri:Calendar" xmlns:AirSyncBase="uri:AirSyncBase"><Collections><Collection>'
            . '<SyncKey>0</SyncKey><CollectionId>folder-1</CollectionId>' . $supported
            . '</Collection></Collections></Sync>');

        $collection = new Syncroton_Model_SyncCollection($xml->Collections->Collection[0]);
        $collection->folder = new Syncroton_Model_Folder([
            'id'              => 'folder-state-1',
            'serverId'        => 'folder-1',
            'class'           => $class,
            'supportedfields' => $storedSupported,
        ]);

        return $collection;
    }

    protected function _storeSupported(Syncroton_Model_SyncCollection $collection): void
    {
        $method = new ReflectionMethod($this->_sync, '_storeSupported');
        $method->setAccessible(true);
        $method->invoke($this->_sync, $collection);
    }

    /**
     * the listed elements as property names of the model; elements the model doesn't have are left out
     */
    public function testContacts()
    {
        $collection = $this->_getCollection(Syncroton_Data_Factory::CLASS_CONTACTS,
            '<Supported><Contacts:JobTitle/><Contacts:OfficeLocation/><Contacts:NoSuchElement/></Supported>');

        $this->_storeSupported($collection);

        $this->assertSame(['jobTitle', 'officeLocation'], $collection->folder->supportedfields);
        $this->assertSame([['jobTitle', 'officeLocation']], $this->_folderBackend->updated);
    }

    /**
     * 16.0: airsyncbase:Body and airsyncbase:Location
     */
    public function testCalendar()
    {
        $collection = $this->_getCollection(Syncroton_Data_Factory::CLASS_CALENDAR,
            '<Supported><AirSyncBase:Body/><AirSyncBase:Location/><Calendar:Subject/></Supported>');

        $this->_storeSupported($collection);

        $this->assertSame(['body', 'airSyncBaseLocation', 'subject'], $collection->folder->supportedfields);
    }

    /**
     * an empty Supported element (all elements ghosted) differs from none (no element ghosted)
     */
    public function testEmptyAndNone()
    {
        $collection = $this->_getCollection(Syncroton_Data_Factory::CLASS_CONTACTS, '<Supported/>', ['jobTitle']);
        $this->_storeSupported($collection);
        $this->assertSame([], $collection->folder->supportedfields);

        $collection = $this->_getCollection(Syncroton_Data_Factory::CLASS_CONTACTS, null, []);
        $this->_storeSupported($collection);
        $this->assertNull($collection->folder->supportedfields, 'a new initial Sync without Supported removes it');

        $this->assertSame([[], null], $this->_folderBackend->updated);
    }

    /**
     * the same list again: no update of the folder
     */
    public function testUnchanged()
    {
        $this->_storeSupported($this->_getCollection(Syncroton_Data_Factory::CLASS_CONTACTS,
            '<Supported><Contacts:JobTitle/></Supported>', ['jobTitle']));
        $this->_storeSupported($this->_getCollection(Syncroton_Data_Factory::CLASS_CONTACTS, null));

        $this->assertSame([], $this->_folderBackend->updated);
    }

    /**
     * the folder backend stores the list as JSON: [] and null stay different
     */
    public function testFolderBackendJson()
    {
        $toArray = new ReflectionMethod($this->_folderBackend, '_convertModelToArray');
        $toArray->setAccessible(true);
        $getObject = new ReflectionMethod($this->_folderBackend, '_getObject');
        $getObject->setAccessible(true);

        foreach ([['jobTitle', 'body'], [], null] as $supported) {
            $data = $toArray->invoke($this->_folderBackend, new Syncroton_Model_Folder([
                'id'              => 'folder-state-1',
                'supportedfields' => $supported,
            ]));
            $this->assertSame($supported === null ? null : json_encode($supported), $data['supportedfields']);

            $this->assertSame($supported, $getObject->invoke($this->_folderBackend, $data)->supportedfields);
        }

        $data = $toArray->invoke($this->_folderBackend, new Syncroton_Model_Folder(['id' => 'folder-state-1']));
        $this->assertArrayNotHasKey('supportedfields', $data, 'a folder without the field leaves the column alone');
    }
}
