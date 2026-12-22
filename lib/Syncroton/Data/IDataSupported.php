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
 * interface for backends which handle ghosted elements: the elements of a Change the client leaves out
 *
 * With the Supported element of its initial Sync of a folder (SyncKey 0) the client lists the elements it manages itself
 * ([MS-ASCMD] 2.2.3.179). Syncroton keeps the list for the later syncs of the folder:
 * - no Supported element: no element is ghosted - an element left out of a Change is deleted (calendar items in
 *   protocol version 16.0 and later: all elements are ghosted by default, [MS-ASCAL] 3.1.5.3.2)
 * - listed elements are not ghosted, all others are: an element left out of a Change keeps its value
 * - an empty Supported element: all elements are ghosted
 *
 * @package     Syncroton
 * @subpackage  Data
 */
interface Syncroton_Data_IDataSupported
{
    /**
     * the Supported element of the folder, before the changes of the client
     *
     * @param  string         $folderId
     * @param  string[]|null  $properties  the listed elements as property names of the model (e.g. jobTitle, body);
     *                                     null: the client sent no Supported element
     */
    public function setSupported($folderId, ?array $properties);
}
