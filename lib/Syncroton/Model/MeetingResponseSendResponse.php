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
 * class to handle the SendResponse element of a MeetingResponse request ([MS-ASCMD] 2.2.3.163), protocol version
 * 16.0 and later
 *
 * In 16.0 the server sends the response mail to the organizer: if the request has a SendResponse element - with its
 * body, if any (an empty SendResponse: a mail without body). Without SendResponse no mail is sent. Up to 14.1 the
 * client sends the mail itself (SendMail).
 *
 * @package     Syncroton
 * @subpackage  Model
 * @property    Syncroton_Model_EmailBody  $body               text of the response
 * @property    DateTime                   $proposedStartTime  new time the attendee proposes (16.1)
 * @property    DateTime                   $proposedEndTime    (16.1, required with proposedStartTime)
 */
class Syncroton_Model_MeetingResponseSendResponse extends Syncroton_Model_AXMLEntry
{
    protected $_xmlBaseElement = 'SendResponse';

    // Compact DateTime ([MS-ASDTYPE] 2.7.2)
    protected $_dateTimeFormat = "Ymd\THis\Z";

    protected $_properties = [
        'AirSyncBase' => [
            'body'              => ['type' => 'container', 'class' => 'Syncroton_Model_EmailBody'],
        ],
        'MeetingResponse' => [
            'proposedStartTime' => ['type' => 'datetime', 'supportedSince' => '16.1'],
            'proposedEndTime'   => ['type' => 'datetime', 'supportedSince' => '16.1'],
        ],
    ];
}
