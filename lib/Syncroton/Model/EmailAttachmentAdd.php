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
 * an attachment the client adds to a draft or a calendar item: airsyncbase:Attachments/Add in a Sync Add / Change
 * (16.0 and later, [MS-ASAIRS] 2.2.2.2)
 *
 * The server returns the FileReference of the new attachment with the ClientId in the response
 * (Syncroton_Model_EmailAttachment with clientId and fileReference).
 *
 * @package     Syncroton
 * @subpackage  Model
 * @property    string  $clientId
 * @property    string  $content      the content of the file
 * @property    string  $contentId
 * @property    string  $contentLocation
 * @property    string  $contentType
 * @property    string  $displayName
 * @property    int     $isInline
 * @property    int     $method
 */
class Syncroton_Model_EmailAttachmentAdd extends Syncroton_Model_AXMLEntry
{
    protected $_xmlBaseElement = 'Add';

    protected $_properties = [
        'AirSyncBase' => [
            'clientId'        => ['type' => 'string'],
            'content'         => ['type' => 'string'],
            'contentId'       => ['type' => 'string'],
            'contentLocation' => ['type' => 'string'],
            'contentType'     => ['type' => 'string'],
            'displayName'     => ['type' => 'string'],
            'isInline'        => ['type' => 'number'],
            'method'          => ['type' => 'number'],
        ],
    ];

    /**
     * the WBXML decoder keeps the content (opaque binary data) base64 encoded - other XML has it as text
     *
     * @param SimpleXMLElement $properties
     */
    public function setFromSimpleXMLElement(SimpleXMLElement $properties)
    {
        parent::setFromSimpleXMLElement($properties);

        foreach ($properties->children('uri:AirSyncBase')->Content as $content) {
            if ((string) $content->attributes('uri:Syncroton')['encoding'] === 'base64') {
                $this->content = base64_decode((string) $content);
            }
        }
    }
}
