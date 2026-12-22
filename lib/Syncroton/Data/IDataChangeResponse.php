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
 * interface for backends which return elements of an item the client changed (protocol version 16.0 and later)
 *
 * In 16.0 the response to a successful Sync Change can have an ApplicationData ([MS-ASCMD] 2.2.3.24), e.g. the
 * FileReferences of the attachments the client added to a draft or a calendar item ([MS-ASAIRS] 2.2.2.7). Without
 * this interface (or without elements) a successful change has no response.
 *
 * @package     Syncroton
 * @subpackage  Data
 */
interface Syncroton_Data_IDataChangeResponse
{
    /**
     * the elements of an item the client just changed, for the ApplicationData of the response
     *
     * @param  string         $folderId
     * @param  string         $serverId    id of the changed item
     * @param  DateTime|null  $instanceId  the changed occurrence of a series (a Change with InstanceId, see
     *                                     Syncroton_Data_IDataCalendarInstances::updateInstance()), null for the item
     * @return Syncroton_Model_IEntry|null  e.g. a Syncroton_Model_Email with attachments; null: no response
     */
    public function getChangeResponseData($folderId, $serverId, ?DateTime $instanceId = null);
}
