<?php
/**
 * Syncroton
 *
 * @package     Syncroton
 * @subpackage  Data
 * @license     http://www.tine20.org/licenses/lgpl.html LGPL Version 3
 * @copyright   Copyright (c) 2012-2012 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 */

/**
 * interface for extended calendar backend
 *
 * @package     Syncroton
 * @subpackage  Data
 */
interface Syncroton_Data_IDataCalendar
{
    /**
     * set attendee status for meeting
     * 
     * protocol version 16.0 and later: the server sends the response mail to the organizer if
     * $request->sendResponse is set (with its body, if any), no mail without it - up to 14.1 the client sends it
     *
     * @param  Syncroton_Model_MeetingResponse  $request  the meeting response
     * @return  string  id of new calendar entry
     */
    public function setAttendeeStatus(Syncroton_Model_MeetingResponse $request);
}

