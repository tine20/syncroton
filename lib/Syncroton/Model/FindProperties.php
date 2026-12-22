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
 * the Properties element of a Find result ([MS-ASCMD] 2.2.3.139.1, protocol version 16.1): the properties of a found
 * email, or of a GAL entry
 *
 * @package     Syncroton
 * @subpackage  Model
 * @property    string    $subject
 * @property    DateTime  $dateReceived
 * @property    string    $displayTo
 * @property    string    $displayCc
 * @property    string    $displayBcc
 * @property    int       $importance
 * @property    int       $read
 * @property    int       $isDraft
 * @property    string    $preview
 * @property    bool      $hasAttachments
 * @property    string    $from
 * @property    string    $displayName
 */
class Syncroton_Model_FindProperties extends Syncroton_Model_AXMLEntry
{
    /**
     * Preview: "up to 255-character preview of the Email Text Body" ([MS-ASCMD] 2.2.3.137)
     */
    const PREVIEW_LENGTH = 255;

    protected $_xmlBaseElement = 'Properties';

    protected $_properties = [
        'Email' => [
            'subject'        => ['type' => 'string'],
            'dateReceived'   => ['type' => 'datetime'],
            'displayTo'      => ['type' => 'string'],
            'importance'     => ['type' => 'number'],
            'read'           => ['type' => 'number'],
            'from'           => ['type' => 'string'],
        ],
        'Email2' => [
            'isDraft'        => ['type' => 'number'],
        ],
        'Find' => [
            'displayCc'      => ['type' => 'string'],
            'displayBcc'     => ['type' => 'string'],
            'preview'        => ['type' => 'string'],
            'hasAttachments' => ['type' => 'boolean'],
        ],
        'GAL' => [
            'alias'          => ['type' => 'string'],
            'company'        => ['type' => 'string'],
            'displayName'    => ['type' => 'string'],
            'emailAddress'   => ['type' => 'string'],
            'firstName'      => ['type' => 'string'],
            'homePhone'      => ['type' => 'string'],
            'lastName'       => ['type' => 'string'],
            'mobilePhone'    => ['type' => 'string'],
            'office'         => ['type' => 'string'],
            'phone'          => ['type' => 'string'],
            'title'          => ['type' => 'string'],
        ],
    ];

    /**
     * the properties of a found email, from the email of the search backend
     *
     * @param Syncroton_Model_Email $email
     * @return Syncroton_Model_FindProperties
     */
    public static function fromEmail(Syncroton_Model_Email $email)
    {
        $properties = new self();

        foreach (['subject', 'dateReceived', 'displayTo', 'importance', 'read', 'from'] as $name) {
            if (isset($email->$name)) {
                $properties->$name = $email->$name;
            }
        }
        if (isset($email->cc)) {
            $properties->displayCc = $email->cc;
        }
        $properties->hasAttachments = isset($email->attachments) && count($email->attachments) > 0;

        $preview = self::_getPreview($email);
        if ($preview !== '') {
            $properties->preview = $preview;
        }

        return $properties;
    }

    /**
     * the properties of a found GAL entry
     *
     * @param Syncroton_Model_GAL $gal
     * @return Syncroton_Model_FindProperties
     */
    public static function fromGAL(Syncroton_Model_GAL $gal)
    {
        $properties = new self();

        foreach ($properties->getProperties('GAL') as $name) {
            if (isset($gal->$name) && $gal->$name !== '') {
                $properties->$name = $gal->$name;
            }
        }

        return $properties;
    }

    /**
     * the preview of the text body: the preview of the body, else its plain text
     *
     * @param Syncroton_Model_Email $email
     * @return string
     */
    protected static function _getPreview(Syncroton_Model_Email $email)
    {
        if (! isset($email->body) || ! $email->body instanceof Syncroton_Model_EmailBody) {
            return '';
        }

        $body = $email->body;
        if (isset($body->preview) && $body->preview !== '') {
            $text = $body->preview;
        } elseif (isset($body->data) && is_string($body->data)
                && in_array((string) $body->type, [(string) Syncroton_Model_EmailBody::TYPE_PLAINTEXT,
                    (string) Syncroton_Model_EmailBody::TYPE_HTML], true)) {
            $text = (string) $body->type === (string) Syncroton_Model_EmailBody::TYPE_HTML
                ? html_entity_decode(strip_tags($body->data), ENT_QUOTES | ENT_HTML5, 'UTF-8')
                : $body->data;
        } else {
            return '';
        }

        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        return mb_substr($text, 0, self::PREVIEW_LENGTH, 'UTF-8');
    }
}
