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
 * @property    string      $clientUid
 * @property    DateTime    $instanceId
 * @property    string      $location    text of the location (calendar:Location up to 14.1)
 * @property    Syncroton_Model_EmailAttachment[]    $attachments        16.0: the attachments of the event
 * @property    Syncroton_Model_EmailAttachmentAdd[] $attachmentsAdd     16.0: attachments the client adds
 * @property    string[]    $attachmentsDelete  16.0: FileReferences of attachments the client removes
 */

class Syncroton_Model_Event extends Syncroton_Model_AXMLEntry
{
    /**
     * busy status constants
     */
    const BUSY_STATUS_FREE      = 0;
    const BUSY_STATUS_TENATTIVE = 1;
    const BUSY_STATUS_BUSY      = 2;
    
    protected $_dateTimeFormat = "Ymd\THis\Z";
    
    protected $_xmlBaseElement = 'ApplicationData';
    
    protected $_properties = [
        'AirSyncBase' => [
            // the attachments of the event in 16.0 and later; the client adds / removes them with Add / Delete
            // (attachmentsAdd / attachmentsDelete, [MS-ASAIRS] 2.2.2.8)
            'attachments'               => [
                'type'           => 'container',
                'childElement'   => 'attachment',
                'class'          => 'Syncroton_Model_EmailAttachment',
                'supportedSince' => '16.0',
            ],
            'body'                      => ['type' => 'container', 'class' => 'Syncroton_Model_EmailBody'],
            // the structured location of 16.0 and later; calendar:Location (location) up to 14.1
            'airSyncBaseLocation'       => [
                'type'           => 'container',
                'class'          => 'Syncroton_Model_Location',
                'elementName'    => 'Location',
                'supportedSince' => '16.0',
            ],
            // original start time of an orphan instance (an occurrence without its series) in a Sync response
            'instanceId'                => ['type' => 'datetime', 'supportedSince' => '16.0'],
        ],
        'Calendar' => [
            'allDayEvent'               => ['type' => 'number'],
            'appointmentReplyTime'      => ['type' => 'datetime'],
            'attendees'                 => ['type' => 'container', 'childElement' => 'attendee', 'class' => 'Syncroton_Model_EventAttendee'],
            'busyStatus'                => ['type' => 'number'],
            'categories'                => ['type' => 'container', 'childElement' => 'category'],
            // random id of the client for an item it adds (16.0 and later, requests only): the same for repeated
            // adds of the same item, the server detects duplicates by it
            'clientUid'                 => ['type' => 'string', 'supportedSince' => '16.0'],
            'disallowNewTimeProposal'   => ['type' => 'number'],
            'dtStamp'                   => ['type' => 'datetime'],
            'endTime'                   => ['type' => 'datetime'],
            'exceptions'                => ['type' => 'container', 'childElement' => 'exception', 'class' => 'Syncroton_Model_EventException'],
            'location'                  => ['type' => 'string', 'supportedUntil' => '14.1'],
            'meetingStatus'             => ['type' => 'number'],
            'onlineMeetingConfLink'     => ['type' => 'string'],
            'onlineMeetingExternalLink' => ['type' => 'string'],
            'organizerEmail'            => ['type' => 'string'],
            'organizerName'             => ['type' => 'string'],
            'recurrence'                => ['type' => 'container'],
            // an empty Reminder element (16.0: an item without reminder, [MS-ASCAL] 2.2.2.38) is parsed as ''
            'reminder'                  => ['type' => 'number', 'allowEmpty' => true],
            'responseRequested'         => ['type' => 'boolean'],
            'responseType'              => ['type' => 'number'],
            'sensitivity'               => ['type' => 'number'],
            'startTime'                 => ['type' => 'datetime'],
            'subject'                   => ['type' => 'string'],
            'timezone'                  => ['type' => 'timezone'],
            'uID'                       => ['type' => 'string'],
            'appointmentReplyTime'      => ['type' => 'datetime'],
        ],
        'Internal' => [
            'attachmentsAdd'            => ['type' => 'container'],
            'attachmentsDelete'         => ['type' => 'container'],
        ],
    ];
    
    /**
     * (non-PHPdoc)
     * @see Syncroton_Model_IEntry::appendXML()
     * @todo handle Attendees element
     */
    public function appendXML(DOMElement $domParrent, Syncroton_Model_IDevice $device)
    {
        parent::appendXML($domParrent, $device);

        $exceptionElements = $domParrent->getElementsByTagName('Exception');
        $parentFields      = ['AllDayEvent'/*, 'Attendees'*/, 'Body', 'BusyStatus'/*, 'Categories'*/, 'DtStamp', 'EndTime', 'Location', 'MeetingStatus', 'Reminder', 'ResponseType', 'Sensitivity', 'StartTime', 'Subject'];

        if ($exceptionElements->length > 0) {
            $mainEventElement = $exceptionElements->item(0)->parentNode->parentNode;

            foreach ($mainEventElement->childNodes as $childNode) {
                if (in_array($childNode->localName, $parentFields)) {
                    foreach ($exceptionElements as $exception) {
                        $elementsToLeftOut = $exception->getElementsByTagName($childNode->localName);

                        foreach ($elementsToLeftOut as $elementToLeftOut) {
                            if ($elementToLeftOut->nodeValue == $childNode->nodeValue) {
                                $exception->removeChild($elementToLeftOut);
                            }
                        }
                    }
                }
            }
        }
    }
    
    /**
     * (non-PHPdoc)
     * @see Syncroton_Model_AXMLEntry::setFromSimpleXMLElement()
     */
    public function setFromSimpleXMLElement(SimpleXMLElement $properties)
    {
        parent::setFromSimpleXMLElement($properties);

        $this->_elements = Syncroton_Model_Location::fillTextFromStructured($this->_elements);
        $this->_setAttachmentChanges($properties);
    }

    /**
     * (non-PHPdoc)
     * @see Syncroton_Model_AXMLEntry::_getElementsForXML()
     */
    protected function _getElementsForXML(Syncroton_Model_IDevice $device)
    {
        return Syncroton_Model_Location::fillForProtocolVersion(parent::_getElementsForXML($device), $device->acsversion);
    }

    /**
     * some elements of an exception can be left out, if they have the same value 
     * like the main event
     * 
     * this function copies these elements to the exception for backends which need
     * this elements in the exceptions too. Tine 2.0 needs this for example.
     */
    public function copyFieldsFromParent()
    {
        if (isset($this->_elements['exceptions']) && is_array($this->_elements['exceptions'])) {
            foreach ($this->_elements['exceptions'] as $exception) {
                // no need to update deleted exceptions
                if ($exception->deleted == 1) {
                    continue;
                }
        
                $parentFields = ['allDayEvent', 'attendees', 'body', 'busyStatus', 'categories', 'dtStamp', 'endTime', 'location', 'airSyncBaseLocation', 'meetingStatus', 'reminder', 'responseType', 'sensitivity', 'startTime', 'subject'];
        
                foreach ($parentFields as $field) {
                    if (!isset($exception->$field) && isset($this->_elements[$field])) {
                        $exception->$field = $this->_elements[$field];
                    }
                }
            }
        }
    }
}