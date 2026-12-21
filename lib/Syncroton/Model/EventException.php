<?php
/**
 * Syncroton
 *
 * @package     Syncroton
 * @subpackage  Model
 * @license     http://www.tine20.org/licenses/lgpl.html LGPL Version 3
 * @copyright   Copyright (c) 2012-2019 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 */

/**
 * class to handle ActiveSync event
 *
 * @package     Syncroton
 * @subpackage  Model
 * @property    string      $class
 * @property    string      $collectionId
 * @property    bool        $deletesAsMoves
 * @property    bool        $getChanges
 * @property    string      $syncKey
 * @property    int         $windowSize
 * @property    int         $meetingStatus
 * @property    int         $responseType
 * @property    bool        $responseRequested
 * @property    DateTime    $appointmentReplyTime
 * @property    Syncroton_Model_Location $airSyncBaseLocation structured location (16.0 and later)
 * @property    DateTime    $exceptionStartTime original start of the occurrence (up to 14.1)
 * @property    DateTime    $instanceId         original start of the occurrence (16.0 and later)
 * @property    string      $location           text of the location (calendar:Location up to 14.1)
 * @property    Syncroton_Model_EmailAttachment[]    $attachments        16.0: the attachments of the occurrence
 * @property    Syncroton_Model_EmailAttachmentAdd[] $attachmentsAdd     16.0: attachments the client adds
 * @property    string[]    $attachmentsDelete  16.0: FileReferences of attachments the client removes
 */

class Syncroton_Model_EventException extends Syncroton_Model_AXMLEntry
{    
    protected $_xmlBaseElement = 'Exception';
    
    protected $_dateTimeFormat = "Ymd\THis\Z";
    
    protected $_properties = [
        'AirSyncBase' => [
            // the attachments of the occurrence in 16.0 and later ([MS-ASCAL] 2.2.2.21)
            'attachments'             => [
                'type'           => 'container',
                'childElement'   => 'attachment',
                'class'          => 'Syncroton_Model_EmailAttachment',
                'supportedSince' => '16.0',
            ],
            'body'                    => ['type' => 'container', 'class' => 'Syncroton_Model_EmailBody'],
            // the structured location of 16.0 and later; calendar:Location (location) up to 14.1
            'airSyncBaseLocation'     => [
                'type'           => 'container',
                'class'          => 'Syncroton_Model_Location',
                'elementName'    => 'Location',
                'supportedSince' => '16.0',
            ],
            // identifies the occurrence in 16.0 and later (its original start), exceptionStartTime up to 14.1
            'instanceId'              => ['type' => 'datetime', 'supportedSince' => '16.0'],
        ],
        'Calendar' => [
            'allDayEvent'             => ['type' => 'number'],
            'appointmentReplyTime'    => ['type' => 'datetime'],
            'attendees'               => [
                'type' => 'container',
                'childElement' => 'attendee',
                'class' => 'Syncroton_Model_EventAttendee'
            ],
            'busyStatus'              => ['type' => 'number'],
            'categories'              => ['type' => 'container', 'childElement' => 'category'],
            'deleted'                 => ['type' => 'number'],
            'dtStamp'                 => ['type' => 'datetime'],
            'endTime'                 => ['type' => 'datetime'],
            'exceptionStartTime'      => ['type' => 'datetime', 'supportedUntil' => '14.1'],
            'location'                => ['type' => 'string', 'supportedUntil' => '14.1'],
            'meetingStatus'           => ['type' => 'number'],
            'reminder'                => ['type' => 'number', 'allowEmpty' => true],
            'responseRequested'       => ['type' => 'boolean'],
            'responseType'            => ['type' => 'number'],
            'sensitivity'             => ['type' => 'number'],
            'startTime'               => ['type' => 'datetime'],
            'subject'                 => ['type' => 'string'],
        ],
        'Internal' => [
            'attachmentsAdd'          => ['type' => 'container'],
            'attachmentsDelete'       => ['type' => 'container'],
        ],
    ];    

    /**
     * (non-PHPdoc)
     * @see Syncroton_Model_AXMLEntry::setFromSimpleXMLElement()
     */
    public function setFromSimpleXMLElement(SimpleXMLElement $properties)
    {
        parent::setFromSimpleXMLElement($properties);

        $this->_elements = Syncroton_Model_Location::fillTextFromStructured($this->_elements);
        $this->_setAttachmentChanges($properties);

        // 16.0 identifies the occurrence by its InstanceId: a backend can use exceptionStartTime for all versions
        if (!isset($this->_elements['exceptionStartTime']) && isset($this->_elements['instanceId'])) {
            $this->_elements['exceptionStartTime'] = clone $this->_elements['instanceId'];
        }
    }

    /**
     * (non-PHPdoc)
     * @see Syncroton_Model_AXMLEntry::_getElementsForXML()
     */
    protected function _getElementsForXML(Syncroton_Model_IDevice $device)
    {
        $elements = Syncroton_Model_Location::fillForProtocolVersion(
            parent::_getElementsForXML($device),
            $device->acsversion
        );

        // the InstanceId is required in 16.0 and later: the original start of the occurrence
        if (version_compare((string) $device->acsversion, '16.0', '>=') && !isset($elements['instanceId'])
                && isset($elements['exceptionStartTime'])) {
            $elements['instanceId'] = $elements['exceptionStartTime'];
        }

        return $elements;
    }
}
