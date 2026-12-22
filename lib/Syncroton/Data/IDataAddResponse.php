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
 * interface for backends which return elements of an item the client added (protocol version 16.0 and later)
 *
 * In 16.0 the response to a Sync Add can have an ApplicationData ([MS-ASCMD] 2.2.3.7.2), e.g. with the UID of a
 * calendar item: the client sends no UID in 16.0, the server generates it and returns it in the response to the add
 * ([MS-ASCAL] 2.2.2.46). Without this interface, the response has ClientId, ServerId and Status only.
 *
 * @package     Syncroton
 * @subpackage  Data
 */
interface Syncroton_Data_IDataAddResponse
{
    /**
     * the elements of an item the client just added, for the ApplicationData of the response
     *
     * @param  string  $folderId
     * @param  string  $serverId  id of the added item (the result of createEntry())
     * @return Syncroton_Model_IEntry|null  e.g. a Syncroton_Model_Event with uID; null: no ApplicationData
     */
    public function getAddResponseData($folderId, $serverId);
}
