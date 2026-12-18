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
 * tests of the protocol versions per device
 *
 * @package     Syncroton
 * @subpackage  Tests
 */
class Syncroton_ProtocolVersionTests extends \PHPUnit\Framework\TestCase
{
    protected function tearDown(): void
    {
        if (Syncroton_Registry::isRegistered(Syncroton_Registry::MAX_PROTOCOL_VERSION)) {
            Syncroton_Registry::getInstance()->offsetUnset(Syncroton_Registry::MAX_PROTOCOL_VERSION);
        }
    }

    public function testDefaultVersions()
    {
        $this->assertSame('2.5,12.0,12.1,14.0,14.1', Syncroton_ProtocolVersion::getVersionsHeader());
        $this->assertSame(Syncroton_ProtocolVersion::LEGACY_VERSIONS, Syncroton_ProtocolVersion::getVersionsHeader());
        $this->assertSame('14.00.0536.000', Syncroton_ProtocolVersion::getServerVersion());

        $this->assertTrue(Syncroton_ProtocolVersion::isAllowed('14.1'));
        $this->assertTrue(Syncroton_ProtocolVersion::isAllowed('2.5'));
        $this->assertTrue(Syncroton_ProtocolVersion::isAllowed(null), 'a request without a version is not refused');
        $this->assertFalse(Syncroton_ProtocolVersion::isAllowed('16.0'));
        $this->assertFalse(Syncroton_ProtocolVersion::isAllowed('16.1'));
    }

    public function testRegistryDefault()
    {
        Syncroton_Registry::set(Syncroton_Registry::MAX_PROTOCOL_VERSION, '16.1');

        $this->assertSame('2.5,12.0,12.1,14.0,14.1,16.0,16.1', Syncroton_ProtocolVersion::getVersionsHeader());
        $this->assertSame('15.1', Syncroton_ProtocolVersion::getServerVersion());
        $this->assertTrue(Syncroton_ProtocolVersion::isAllowed('16.1'));

        Syncroton_Registry::set(Syncroton_Registry::MAX_PROTOCOL_VERSION, '16.0');
        $this->assertSame('2.5,12.0,12.1,14.0,14.1,16.0', Syncroton_ProtocolVersion::getVersionsHeader());
        $this->assertFalse(Syncroton_ProtocolVersion::isAllowed('16.1'));
    }

    public function testDeviceOverridesRegistry()
    {
        $device = new Syncroton_Model_Device(['maxProtocolVersion' => '16.1']);
        $this->assertSame('16.1', Syncroton_ProtocolVersion::getMaxVersion($device));
        $this->assertTrue(Syncroton_ProtocolVersion::isAllowed('16.1', $device));
        $this->assertFalse(Syncroton_ProtocolVersion::isAllowed('16.1'), 'other devices keep the default');

        Syncroton_Registry::set(Syncroton_Registry::MAX_PROTOCOL_VERSION, '16.1');
        $device = new Syncroton_Model_Device(['maxProtocolVersion' => '14.1']);
        $this->assertSame('2.5,12.0,12.1,14.0,14.1', Syncroton_ProtocolVersion::getVersionsHeader($device),
            'a device can be held on 14.1 after the default was raised');

        $device = new Syncroton_Model_Device(['maxProtocolVersion' => '']);
        $this->assertSame('16.1', Syncroton_ProtocolVersion::getMaxVersion($device), 'empty: default of the registry');

        $device = new Syncroton_Model_Device([]);
        $this->assertSame('16.1', Syncroton_ProtocolVersion::getMaxVersion($device), 'no value: default of the registry');
        $this->assertFalse(isset($device->maxProtocolVersion), 'reading the version must not add the property');
    }

    public function testUnknownVersionFallsBackToDefault()
    {
        $device = new Syncroton_Model_Device(['maxProtocolVersion' => '15.0']);
        $this->assertSame(Syncroton_ProtocolVersion::DEFAULT_MAX_VERSION,
            Syncroton_ProtocolVersion::getMaxVersion($device));

        Syncroton_Registry::set(Syncroton_Registry::MAX_PROTOCOL_VERSION, 'foo');
        $this->assertSame(Syncroton_ProtocolVersion::DEFAULT_MAX_VERSION, Syncroton_ProtocolVersion::getMaxVersion());
    }

    public function testOptionsCommand()
    {
        $command = new Syncroton_Command_Options();

        $headers = $command->getHeaders();
        $this->assertSame('2.5,12.0,12.1,14.0,14.1', $headers['MS-ASProtocolVersions']);
        $this->assertSame('14.00.0536.000', $headers['MS-Server-ActiveSync']);

        $headers = $command->getHeaders(new Syncroton_Model_Device(['maxProtocolVersion' => '16.1']));
        $this->assertSame('2.5,12.0,12.1,14.0,14.1,16.0,16.1', $headers['MS-ASProtocolVersions']);
        $this->assertSame('15.1', $headers['MS-Server-ActiveSync']);
    }
}
