<?php
/**
 * Syncroton
 *
 * @package     Syncroton
 * @subpackage  Model
 * @license     http://www.tine20.org/licenses/lgpl.html LGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * class to handle AirSyncBase:Location ([MS-ASAIRS] 2.2.2.27), protocol version 16.0 and 16.1
 *
 * a structured location of a calendar item (or a meeting request): text and coordinates. The client sends an empty
 * Location element to remove the location of an item.
 *
 * @package     Syncroton
 * @subpackage  Model
 * @property    float   $accuracy          accuracy of latitude / longitude
 * @property    float   $altitude          meters above the WGS-84 ellipsoid
 * @property    float   $altitudeAccuracy
 * @property    string  $annotation
 * @property    string  $city
 * @property    string  $country
 * @property    string  $displayName
 * @property    float   $latitude
 * @property    string  $locationUri
 * @property    float   $longitude
 * @property    string  $postalCode
 * @property    string  $state
 * @property    string  $street
 */
class Syncroton_Model_Location extends Syncroton_Model_AXMLEntry
{
    protected $_xmlBaseElement = 'Location';

    protected $_properties = [
        'AirSyncBase' => [
            'accuracy'         => ['type' => 'double'],
            'altitude'         => ['type' => 'double'],
            'altitudeAccuracy' => ['type' => 'double'],
            'annotation'       => ['type' => 'string'],
            'city'             => ['type' => 'string'],
            'country'          => ['type' => 'string'],
            'displayName'      => ['type' => 'string'],
            'latitude'         => ['type' => 'double'],
            'locationUri'      => ['type' => 'string'],
            'longitude'        => ['type' => 'double'],
            'postalCode'       => ['type' => 'string'],
            'state'            => ['type' => 'string'],
            'street'           => ['type' => 'string'],
        ],
    ];

    /**
     * location with just a text, e.g. for an item that has only the text of protocol version 14.1 (calendar:Location)
     */
    public static function fromDisplayName(string $displayName): self
    {
        return new self(['displayName' => $displayName]);
    }

    /**
     * fills the location element of the protocol version from the other one, so a backend can set either:
     * - 16.0 and later: airSyncBaseLocation (airsyncbase:Location) from location (the text of calendar:Location)
     * - up to 14.1: location from the displayName of airSyncBaseLocation
     *
     * @param array  $elements        elements of an event / exception (location, airSyncBaseLocation)
     * @param string $protocolVersion of the device
     * @return array
     */
    public static function fillForProtocolVersion(array $elements, $protocolVersion): array
    {
        $text = $elements['location'] ?? null;
        $structured = $elements['airSyncBaseLocation'] ?? null;

        if (version_compare((string) $protocolVersion, '16.0', '>=')) {
            if (!$structured instanceof self && $text !== null && $text !== '') {
                $elements['airSyncBaseLocation'] = self::fromDisplayName((string) $text);
            }
        } elseif (($text === null || $text === '') && $structured instanceof self
                && (string) $structured->displayName !== '') {
            $elements['location'] = (string) $structured->displayName;
        }

        return $elements;
    }

    /**
     * the text of an event / exception parsed from a request of protocol version 16.0 and later: the displayName of
     * airsyncbase:Location, so a backend which knows only the text (location) gets it too - an empty Location
     * element (the client removed the location) gives an empty text
     *
     * @param array $elements elements of an event / exception
     * @return array
     */
    public static function fillTextFromStructured(array $elements): array
    {
        if (!isset($elements['location']) && ($elements['airSyncBaseLocation'] ?? null) instanceof self) {
            $elements['location'] = (string) $elements['airSyncBaseLocation']->displayName;
        }

        return $elements;
    }
}
