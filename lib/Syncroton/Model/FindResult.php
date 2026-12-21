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
 * the Result element of a Find response ([MS-ASCMD] 2.2.3.155.1, protocol version 16.1)
 *
 * The order of the children is fixed (Find response schema): airsync:Class, airsync:ServerId, airsync:CollectionId,
 * Properties - appendXML() writes the elements in the order they are set, so set them in this order.
 *
 * @package     Syncroton
 * @subpackage  Model
 * @property    string                          $class
 * @property    string                          $serverId
 * @property    string                          $collectionId
 * @property    Syncroton_Model_FindProperties  $properties
 */
class Syncroton_Model_FindResult extends Syncroton_Model_AXMLEntry
{
    protected $_xmlBaseElement = 'Result';

    protected $_properties = [
        'AirSync' => [
            'class'        => ['type' => 'string'],
            'serverId'     => ['type' => 'string'],
            'collectionId' => ['type' => 'string'],
        ],
        'Find' => [
            'properties'   => ['type' => 'container'],
        ],
    ];
}
