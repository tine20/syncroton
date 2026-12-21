<?php
/**
 * Syncroton
 *
 * @package     Syncroton
 * @subpackage  Model
 * @license     http://www.tine20.org/licenses/lgpl.html LGPL Version 3
 * @copyright   Copyright (c) 2012-2012 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 */

/**
 * class to handle ActiveSync email
 *
 * @package     Syncroton
 * @subpackage  Model
 * @property    array     $attachments
 * @property    string    $contentType
 * @property    array     $flag
 * @property    Syncroton_Model_EmailBody    $body
 * @property    array     $cc
 * @property    array     $to
 * @property    int       $lastVerbExecuted
 * @property    DateTime  $lastVerbExecutionTime
 * @property    int       $read
 * @property    string    $bcc                16.0: drafts only
 * @property    int       $isDraft            16.0: server to client only
 * @property    string    $send               16.0: set (empty) if the client sends the draft of a Sync Add / Change
 * @property    Syncroton_Model_EmailAttachmentAdd[] $attachmentsAdd     16.0: attachments the client adds to a draft
 * @property    string[]  $attachmentsDelete  16.0: FileReferences of attachments the client removes from a draft
 */
class Syncroton_Model_Email extends Syncroton_Model_AXMLEntry
{
    const LASTVERB_UNKNOWN       = 0;
    const LASTVERB_REPLYTOSENDER = 1;
    const LASTVERB_REPLYTOALL    = 2;
    const LASTVERB_FORWARD       = 3;
    
    protected $_xmlBaseElement = 'ApplicationData';
    
    protected $_properties = [
        'AirSyncBase' => [
            'attachments'             => ['type' => 'container', 'childElement' => 'attachment', 'class' => 'Syncroton_Model_EmailAttachment'],
            'contentType'             => ['type' => 'string'],
            'body'                    => ['type' => 'container', 'class' => 'Syncroton_Model_EmailBody'],
            'nativeBodyType'          => ['type' => 'number'],
        ],
        'Email' => [
            'busyStatus'              => ['type' => 'number'],
            'categories'              => ['type' => 'container', 'childElement' => 'category', 'supportedSince' => '14.0'],
            'cc'                      => ['type' => 'string'],
            'completeTime'            => ['type' => 'datetime'],
            'contentClass'            => ['type' => 'string'],
            'dateReceived'            => ['type' => 'datetime'],
            'disallowNewTimeProposal' => ['type' => 'number'],
            'displayTo'               => ['type' => 'string'],
            'dTStamp'                 => ['type' => 'datetime'],
            'endTime'                 => ['type' => 'datetime'],
            'flag'                    => ['type' => 'container', 'class' => 'Syncroton_Model_EmailFlag'],
            'from'                    => ['type' => 'string'],
            'globalObjId'             => ['type' => 'string'],
            'importance'              => ['type' => 'number'],
            'instanceType'            => ['type' => 'number'],
            'internetCPID'            => ['type' => 'string'],
            'location'                => ['type' => 'string'],
            'meetingRequest'          => ['type' => 'container', 'class' => 'Syncroton_Model_EmailMeetingRequest'],
            'messageClass'            => ['type' => 'string'],
            'organizer'               => ['type' => 'string'],
            'read'                    => ['type' => 'number'],
            'recurrences'             => ['type' => 'container'],
            'reminder'                => ['type' => 'number'],
            'replyTo'                 => ['type' => 'string'],
            'responseRequested'       => ['type' => 'number'],
            'sensitivity'             => ['type' => 'number'],
            'startTime'               => ['type' => 'datetime'],
            'status'                  => ['type' => 'number'],
            'subject'                 => ['type' => 'string'],
            'threadTopic'             => ['type' => 'string'],
            'timeZone'                => ['type' => 'timezone'],
            'to'                      => ['type' => 'string'],
        ],
        'Email2' => [
            'accountId'             => ['type' => 'string', 'supportedSince' => '14.1'],
            // 16.0: drafts ([MS-ASEMAIL] 2.2.2.9, 2.2.2.42, 2.2.2.69)
            'bcc'                   => ['type' => 'string', 'supportedSince' => '16.0'],
            'isDraft'               => ['type' => 'number', 'supportedSince' => '16.0'],
            'send'                  => ['type' => 'string', 'supportedSince' => '16.0'],
            'conversationId'        => ['type' => 'byteArray', 'supportedSince' => '14.0'],
            'conversationIndex'     => ['type' => 'byteArray', 'supportedSince' => '14.0'],
            'lastVerbExecuted'      => ['type' => 'number', 'supportedSince' => '14.0'],
            'lastVerbExecutionTime' => ['type' => 'datetime', 'supportedSince' => '14.0'],
            'meetingMessageType'    => ['type' => 'number', 'supportedSince' => '14.1'],
            'receivedAsBcc'         => ['type' => 'number', 'supportedSince' => '14.0'],
            'sender'                => ['type' => 'string', 'supportedSince' => '14.0'],
            'umCallerID'            => ['type' => 'string', 'supportedSince' => '14.0'],
            'umUserNotes'           => ['type' => 'string', 'supportedSince' => '14.0'],
        ],
        // from airsyncbase:Attachments of a request (16.0: Add / Delete instead of Attachment)
        'Internal' => [
            'attachmentsAdd'        => ['type' => 'container'],
            'attachmentsDelete'     => ['type' => 'container'],
        ],
    ];

    /**
     * a draft of the client (16.0) has Add / Delete in airsyncbase:Attachments: the attachments it adds and the
     * FileReferences of the attachments it removes ([MS-ASAIRS] 2.2.2.2, 2.2.2.21)
     *
     * @param SimpleXMLElement $properties
     */
    public function setFromSimpleXMLElement(SimpleXMLElement $properties)
    {
        parent::setFromSimpleXMLElement($properties);

        $add = [];
        $delete = [];
        foreach ($properties->children('uri:AirSyncBase')->Attachments as $attachments) {
            foreach ($attachments->children('uri:AirSyncBase') as $name => $element) {
                if ($name === 'Add') {
                    $add[] = new Syncroton_Model_EmailAttachmentAdd($element);
                } elseif ($name === 'Delete') {
                    $delete[] = (string) $element->children('uri:AirSyncBase')->FileReference;
                }
            }
        }

        if ($add) {
            $this->attachmentsAdd = $add;
        }
        if ($delete) {
            $this->attachmentsDelete = $delete;
        }
    }
}
