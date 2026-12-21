<?php
/**
 * Syncroton
 *
 * @package     Syncroton
 * @subpackage  Command
 * @license     http://www.tine20.org/licenses/lgpl.html LGPL Version 3
 * @copyright   Copyright (c) 2008-2012 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 */

/**
 * class to handle ActiveSync http options request
 *
 * @package     Syncroton
 * @subpackage  Command
 */
class Syncroton_Command_Options
{
    /**
     * this function generates the response for the client
     *
     * @param Syncroton_Model_IDevice|null $device the versions depend on the device (null: unknown device)
     * @return array
     */
    public function getHeaders(?Syncroton_Model_IDevice $device = null)
    {
        return [
            'MS-Server-ActiveSync'  => Syncroton_ProtocolVersion::getServerVersion($device),
            'MS-ASProtocolVersions' => Syncroton_ProtocolVersion::getVersionsHeader($device),
            'MS-ASProtocolCommands' => implode(',', $this->getCommands($device)),
        ];
    }

    /**
     * the commands of the server - Find only for devices that may use its protocol version (16.1)
     *
     * @param Syncroton_Model_IDevice|null $device
     * @return string[]
     */
    public function getCommands(?Syncroton_Model_IDevice $device = null)
    {
        $commands = ['FolderCreate', 'FolderDelete', 'FolderSync', 'FolderUpdate', 'GetAttachment',
            'GetItemEstimate', 'ItemOperations', 'MeetingResponse', 'MoveItems', 'Provision', 'ResolveRecipients', 'Ping',
            'SendMail', 'Search', 'Settings', 'SmartForward', 'SmartReply', 'Sync', 'ValidateCert'];

        if (Syncroton_ProtocolVersion::isAllowed(Syncroton_Command_Find::PROTOCOL_VERSION, $device)) {
            array_unshift($commands, 'Find');
        }

        return $commands;
    }
}
