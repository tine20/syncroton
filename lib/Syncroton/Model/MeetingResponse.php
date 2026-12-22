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
 * class to handle MeetingResponse request
 *
 * @package     Syncroton
 * @subpackage  Model
 * @property    int     $userResponse
 * @property    string  $collectionId
 * @property    string  $calendarId
 * @property    string  $requestId
 * @property    string  $instanceId
 * @property    string  $longId
 * @property    Syncroton_Model_MeetingResponseSendResponse $sendResponse  16.0: send the response mail (body, proposed
 *                                                                          times), none without it
 */
class Syncroton_Model_MeetingResponse extends Syncroton_Model_AXMLEntry
{
    protected $_xmlBaseElement = 'Request';
    
    /**
     * attendee status
     */
    const RESPONSE_ACCEPTED  = 1;
    const RESPONSE_TENTATIVE = 2;
    const RESPONSE_DECLINED  = 3;
    
    protected $_properties = [
        'MeetingResponse' => [
            'userResponse'  => ['type' => 'number'],
            'collectionId'  => ['type' => 'string'],
            'calendarId'    => ['type' => 'string'],
            'requestId'     => ['type' => 'string'],
            'instanceId'    => ['type' => 'datetime'],
            // 16.0 and later: the server sends the response to the organizer only if this is set
            'sendResponse'  => [
                'type'           => 'container',
                'class'          => 'Syncroton_Model_MeetingResponseSendResponse',
                'supportedSince' => '16.0',
            ],
        ],
        'Search' => [
            'longId'        => ['type' => 'string']
        ]
    ];
}