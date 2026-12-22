<?php
/**
 * Syncroton
 *
 * @package     Syncroton
 * @license     http://www.tine20.org/licenses/lgpl.html LGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * the ActiveSync protocol versions offered to a device
 *
 * The highest version a device may use is the maxProtocolVersion of the device, or - if it has none - the default of
 * the registry (Syncroton_Registry::MAX_PROTOCOL_VERSION, 14.1 if not set). So the newer versions can be offered to
 * single devices first.
 *
 * @package     Syncroton
 */
class Syncroton_ProtocolVersion
{
    /**
     * all protocol versions Syncroton implements, in ascending order
     */
    public const VERSIONS = ['2.5', '12.0', '12.1', '14.0', '14.1', '16.0', '16.1'];

    /**
     * the highest version, if neither the device nor the registry has one
     */
    public const DEFAULT_MAX_VERSION = '14.1';

    /**
     * the versions Syncroton offered to every device before the versions could be set per device - a device that never
     * got the versions of its own (OPTIONS with its DeviceId) knows these
     */
    public const LEGACY_VERSIONS = '2.5,12.0,12.1,14.0,14.1';

    /**
     * the highest version the device may use
     *
     * @param Syncroton_Model_IDevice|null $device null: a device that isn't known (yet)
     * @return string
     */
    public static function getMaxVersion(?Syncroton_Model_IDevice $device = null)
    {
        $maxVersion = $device !== null && !empty($device->maxProtocolVersion)
            ? (string) $device->maxProtocolVersion
            : (string) Syncroton_Registry::getMaxProtocolVersion();

        return in_array($maxVersion, self::VERSIONS, true) ? $maxVersion : self::DEFAULT_MAX_VERSION;
    }

    /**
     * the versions offered to the device
     *
     * @param Syncroton_Model_IDevice|null $device
     * @return string[]
     */
    public static function getVersions(?Syncroton_Model_IDevice $device = null)
    {
        $maxVersion = self::getMaxVersion($device);

        return array_values(array_filter(
            self::VERSIONS,
            fn($version) => version_compare($version, $maxVersion, '<=')
        ));
    }

    /**
     * the versions offered to the device as the value of the headers MS-ASProtocolVersions / X-MS-RP
     *
     * @param Syncroton_Model_IDevice|null $device
     * @return string
     */
    public static function getVersionsHeader(?Syncroton_Model_IDevice $device = null)
    {
        return implode(',', self::getVersions($device));
    }

    /**
     * may the device send requests with this version?
     *
     * A request without a version is left as before (not refused here).
     *
     * @param string|null $version
     * @param Syncroton_Model_IDevice|null $device
     * @return bool
     */
    public static function isAllowed($version, ?Syncroton_Model_IDevice $device = null)
    {
        if ($version === null || $version === '') {
            return true;
        }

        return version_compare((string) $version, self::getMaxVersion($device), '<=');
    }

    /**
     * the value of the header MS-Server-ActiveSync
     *
     * Exchange 2010 SP1 (14.1) as before, if the device may not use 16.x; otherwise Exchange 2016 (16.1).
     *
     * @param Syncroton_Model_IDevice|null $device
     * @return string
     */
    public static function getServerVersion(?Syncroton_Model_IDevice $device = null)
    {
        return version_compare(self::getMaxVersion($device), '16.0', '>=') ? '15.1' : '14.00.0536.000';
    }
}
