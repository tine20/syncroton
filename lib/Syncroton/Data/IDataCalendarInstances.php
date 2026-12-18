<?php
/**
 * Syncroton
 *
 * @package     Syncroton
 * @subpackage  Data
 * @license     http://www.tine20.org/licenses/lgpl.html LGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * interface for calendar backends which change / delete single occurrences of a series (protocol version 16.0 and
 * later)
 *
 * In 16.0 the client doesn't send the exceptions of a series anymore ([MS-ASCAL] Exceptions): it changes or deletes
 * one occurrence with a Sync Change / Delete of the series (ServerId) and the airsyncbase:InstanceId of the occurrence
 * ([MS-ASCMD] 2.2.3.24, 2.2.3.42.2). Without this interface, such a request fails (Status 6) - it must never change
 * or delete the whole series.
 *
 * @package     Syncroton
 * @subpackage  Data
 */
interface Syncroton_Data_IDataCalendarInstances
{
    /**
     * change one occurrence of a series
     *
     * @param  string                  $folderId
     * @param  string                  $serverId    id of the series
     * @param  DateTime                $instanceId  original start of the occurrence (UTC)
     * @param  Syncroton_Model_IEntry  $entry       the changed elements of the occurrence (unchanged ones are ghosted)
     * @throws Syncroton_Exception_NotFound        no such series / occurrence
     * @throws Syncroton_Exception_AccessDenied    the server sends its version of the series to the client again
     */
    public function updateInstance($folderId, $serverId, DateTime $instanceId, Syncroton_Model_IEntry $entry);

    /**
     * delete one occurrence of a series
     *
     * @param  string    $folderId
     * @param  string    $serverId    id of the series
     * @param  DateTime  $instanceId  original start of the occurrence (UTC)
     * @throws Syncroton_Exception_NotFound  no such series / occurrence (the client's delete is done then)
     * @throws Syncroton_Exception           the server sends its version of the series to the client again
     */
    public function deleteInstance($folderId, $serverId, DateTime $instanceId);
}
