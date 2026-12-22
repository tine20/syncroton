<?php
/**
 * Syncroton
 *
 * @package     Syncroton
 * @license     http://www.tine20.org/licenses/lgpl.html LGPL Version 3
 * @copyright   Copyright (c) 2009-2012 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 */

/**
 * class to handle incoming http ActiveSync requests
 * 
 * @package     Syncroton
 */
class Syncroton_Server
{
    const PARAMETER_ATTACHMENTNAME = 0;
    const PARAMETER_COLLECTIONID   = 1;
    const PARAMETER_ITEMID         = 3;
    const PARAMETER_OPTIONS        = 7;
    const MAX_HEARTBEAT_INTERVAL   = 3540; // 59 minutes
    
    protected $_body;
    
    /**
     * informations about the currently device
     *
     * @var Syncroton_Backend_IDevice
     */
    protected $_deviceBackend;
    
    /**
     * @var Zend_Log
     */
    protected $_logger;
    
    /**
     * @var Zend_Controller_Request_Http
     */
    protected $_request;
    
    public function __construct(protected $_userId, ?Zend_Controller_Request_Http $request = null, $body = null)
    {
        if (Syncroton_Registry::isRegistered('loggerBackend')) {
            $this->_logger = Syncroton_Registry::get('loggerBackend');
        }
        $this->_request = $request instanceof Zend_Controller_Request_Http ? $request : new Zend_Controller_Request_Http();
        $this->_body    = $body ?? fopen('php://input', 'r');
        
        $this->_deviceBackend = Syncroton_Registry::getDeviceBackend();
        
    }
        
    public function handle()
    {
        if ($this->_logger instanceof Zend_Log)
            $this->_logger->debug(__METHOD__ . '::' . __LINE__ . ' REQUEST METHOD: ' . $this->_request->getMethod());
        
        switch($this->_request->getMethod()) {
            case 'OPTIONS':
                $this->_handleOptions();
                break;
        
            case 'POST':
                $this->_handlePost();
                break;
        
            case 'GET':
                echo "It works!<br>Your userid is: {$this->_userId} and your IP address is: {$_SERVER['REMOTE_ADDR']}.";
                break;
        }
    }
    
    /**
     * handle options request
     */
    protected function _handleOptions()
    {
        $device = $this->_getOptionsDevice();

        $command = new Syncroton_Command_Options();
        $headers = $command->getHeaders($device);

        if ($device !== null) {
            $this->_setAnnouncedProtocolVersions($device, $headers['MS-ASProtocolVersions']);
        }

        $this->_sendHeaders($headers);
    }

    /**
     * the device of an OPTIONS request
     *
     * The protocol versions depend on the device. The client may send its DeviceId with the OPTIONS request - without
     * it, or for a device that is not known yet, the default versions are offered.
     *
     * @return Syncroton_Model_IDevice|null
     */
    protected function _getOptionsDevice()
    {
        $deviceId = $this->_request->getQuery('DeviceId');
        if (empty($deviceId)) {
            return null;
        }

        try {
            if ($this->_userId !== null) {
                return $this->_deviceBackend->getUserDevice($this->_userId, $deviceId);
            }

            // OPTIONS request without a user (not authenticated): only a DeviceId used by a single device is resolved
            if (method_exists($this->_deviceBackend, 'getDeviceByDeviceId')) {
                return $this->_deviceBackend->getDeviceByDeviceId($deviceId);
            }
        } catch (Syncroton_Exception_NotFound) {
            // unknown device - default versions
        }

        return null;
    }

    /**
     * remember the protocol versions the device got (OPTIONS, X-MS-RP)
     *
     * @param Syncroton_Model_IDevice $device
     * @param string $versions
     * @return Syncroton_Model_IDevice
     */
    protected function _setAnnouncedProtocolVersions(Syncroton_Model_IDevice $device, $versions)
    {
        if (isset($device->announcedProtocolVersions) && $device->announcedProtocolVersions === $versions) {
            return $device;
        }

        $device->announcedProtocolVersions = $versions;

        try {
            return $this->_deviceBackend->update($device);
        } catch (Exception $e) {
            if ($this->_logger instanceof Zend_Log) {
                $this->_logger->warn(__METHOD__ . '::' . __LINE__ . ' could not save the protocol versions of the device: '
                    . $e->getMessage());
            }
            return $device;
        }
    }

    /**
     * the request uses a protocol version the device may not use (any more): the client is told the allowed versions
     *
     * NOTE: the HTTP status and whether the clients negotiate again have to be checked with real devices
     *
     * @param Syncroton_Model_IDevice|null $device
     * @param string $protocolVersion
     */
    protected function _refuseProtocolVersion(?Syncroton_Model_IDevice $device, $protocolVersion)
    {
        $versions = Syncroton_ProtocolVersion::getVersionsHeader($device);

        if ($this->_logger instanceof Zend_Log) {
            $this->_logger->notice(__METHOD__ . '::' . __LINE__ . " protocol version $protocolVersion is not allowed for"
                . " this device - allowed versions: $versions");
        }

        if ($device !== null) {
            $this->_setAnnouncedProtocolVersions($device, $versions);
        }

        $this->_sendStatus('HTTP/1.1 400 Bad Request');
        $this->_sendHeaders([
            'MS-Server-ActiveSync'  => Syncroton_ProtocolVersion::getServerVersion($device),
            'MS-ASProtocolVersions' => $versions,
            'X-MS-RP'               => $versions,
        ]);
    }
    
    protected function _sendHeaders(array $headers)
    {
        foreach ($headers as $name => $value) {
            header($name . ': ' . $value);
        }
    }

    /**
     * @param string $status e.g. "HTTP/1.1 400 Bad Request"
     */
    protected function _sendStatus($status)
    {
        header($status);
    }
    
    /**
     * handle post request
     */
    protected function _handlePost()
    {
        $requestParameters = $this->_getRequestParameters($this->_request);
        
        if ($this->_logger instanceof Zend_Log) 
            $this->_logger->debug(__METHOD__ . '::' . __LINE__ . ' REQUEST ' . print_r($requestParameters, true));
        
        $className = 'Syncroton_Command_' . $requestParameters['command'];
        
        if (!class_exists($className)) {
            if ($this->_logger instanceof Zend_Log)
                $this->_logger->notice(__METHOD__ . '::' . __LINE__ . " command not supported: " . $requestParameters['command']);
            
            $this->_sendStatus("HTTP/1.1 501 not implemented");
            
            return;
        }
        
        // get user device
        try {
            $device = $this->_deviceBackend->getUserDevice($this->_userId, $requestParameters['deviceId']);
        } catch (Syncroton_Exception_NotFound) {
            $device = null;
        }

        if (!Syncroton_ProtocolVersion::isAllowed($requestParameters['protocolVersion'], $device)) {
            $this->_refuseProtocolVersion($device, $requestParameters['protocolVersion']);

            return;
        }

        $device = $this->_getUserDevice($this->_userId, $requestParameters, $device);

        // the allowed versions changed since the device got them (e.g. the admin allowed 16.x for the device): the
        // client is told to fetch them again (OPTIONS). Devices that never got versions of their own know the legacy ones.
        $versions = Syncroton_ProtocolVersion::getVersionsHeader($device);
        $announcedVersions = !empty($device->announcedProtocolVersions)
            ? $device->announcedProtocolVersions
            : Syncroton_ProtocolVersion::LEGACY_VERSIONS;
        if ($announcedVersions !== $versions) {
            if ($this->_logger instanceof Zend_Log) {
                $this->_logger->info(__METHOD__ . '::' . __LINE__ . " protocol versions of the device changed from"
                    . " $announcedVersions to $versions - sending X-MS-RP");
            }
            $this->_sendHeaders(['X-MS-RP' => $versions]);
            $device = $this->_setAnnouncedProtocolVersions($device, $versions);
        }
        
        if ($requestParameters['contentType'] == 'application/vnd.ms-sync.wbxml' || $requestParameters['contentType'] == 'application/vnd.ms-sync') {
            // decode wbxml request
            try {
                $decoder = new Syncroton_Wbxml_Decoder($this->_body);
                $requestBody = $decoder->decode();
                if ($this->_logger instanceof Zend_Log) {
                    $requestBody->formatOutput = true;
                    $this->_logger->debug(__METHOD__ . '::' . __LINE__ . " xml request:\n" . $requestBody->saveXML());
                }
            } catch(Syncroton_Wbxml_Exception_UnexpectedEndOfFile) {
                $requestBody = NULL;
            }
        } else {
            $requestBody = $this->_body;
        }
        
        $this->_sendHeaders(['MS-Server-ActiveSync' => Syncroton_ProtocolVersion::getServerVersion($device)]);

        // avoid sending HTTP header "Content-Type: text/html" for empty sync responses
        ini_set('default_mimetype', 'application/vnd.ms-sync.wbxml');
        
        try {
            $command = new $className($requestBody, $device, $requestParameters);
        
            $response = $command->handle();

            if (!$response) {
                $response = $command->getResponse();
            }
        } catch (Syncroton_Exception_ProvisioningNeeded $sepn) {
            if ($this->_logger instanceof Zend_Log) 
                $this->_logger->info(__METHOD__ . '::' . __LINE__ . " provisioning needed");
            
            $this->_sendStatus("HTTP/1.1 449 Retry after sending a PROVISION command");
            
            if (version_compare($device->acsversion, '14.0', '>=')) {
                $response = $sepn->domDocument;
            } else {
                // pre 14.0 method
                return;
            }
            
        } catch (Exception $e) {
            if ($this->_logger instanceof Zend_Log)
                $this->_logger->err(__METHOD__ . '::' . __LINE__ . " unexpected exception occured: " . $e::class);
            if ($this->_logger instanceof Zend_Log)
                $this->_logger->err(__METHOD__ . '::' . __LINE__ . " exception message: " . $e->getMessage());
            if ($this->_logger instanceof Zend_Log)
                $this->_logger->debug(__METHOD__ . '::' . __LINE__ . " " . $e->getTraceAsString());
            
            $this->_sendStatus("HTTP/1.1 500 Internal server error");
            
            return;
        }
        
        if ($response instanceof DOMDocument) {
            if ($this->_logger instanceof Zend_Log) {
                $this->_logDomDocument(Zend_Log::DEBUG, $response, __METHOD__, __LINE__);
            }
            
            if (isset($command) && $command instanceof Syncroton_Command_ICommand) {
                $this->_sendHeaders($command->getHeaders());
            }
            
            $outputStream = $this->_encodeResponse($response);

            if ($outputStream === null) {
                $this->_sendStatus("HTTP/1.1 500 Internal server error");

                return;
            }
            
            if ($requestParameters['acceptMultipart'] == true) {
                $parts = $command->getParts();
                
                // output multipartheader
                $bodyPartCount = 1 + count($parts);
                
                // number of parts (4 bytes)
                $header  = pack('i', $bodyPartCount);
                
                $partOffset = 4 + (($bodyPartCount * 2) * 4);
                
                // wbxml body start and length
                $streamStat = fstat($outputStream);
                $header .= pack('ii', $partOffset, $streamStat['size']);
                
                $partOffset += $streamStat['size'];
                
                // calculate start and length of parts
                foreach ($parts as $partId => $partStream) {
                    rewind($partStream);
                    $streamStat = fstat($partStream);
                    
                    // part start and length
                    $header .= pack('ii', $partOffset, $streamStat['size']);
                    $partOffset += $streamStat['size'];
                }
                
                echo $header;
            }
            
            // output body
            rewind($outputStream);
            fpassthru($outputStream);
            
            // output multiparts
            if (isset($parts)) {
                foreach ($parts as $partStream) {
                    rewind($partStream);
                    fpassthru($partStream);
                }
            }
        }
    }
    
    /**
     * encode the response to wbxml
     *
     * a text the xml parser of the encoder refuses (no valid UTF-8, a character not allowed in xml) fails the whole
     * response - and every following sync of the device, as the same entries are sent again. so the invalid
     * characters get replaced and the response is encoded again
     *
     * @param  DOMDocument  $response
     * @return resource|null  the stream with the wbxml, null if the response can't be encoded
     */
    protected function _encodeResponse(DOMDocument $response)
    {
        $invalidCharactersReplaced = false;

        while (true) {
            $outputStream = fopen("php://temp", 'r+');

            try {
                (new Syncroton_Wbxml_Encoder($outputStream, 'UTF-8', 3))->encode($response);

                return $outputStream;
            } catch (Syncroton_Wbxml_Exception $swe) {
                fclose($outputStream);

                if (!$invalidCharactersReplaced && $this->_replaceInvalidCharacters($response)) {
                    if ($this->_logger instanceof Zend_Log) {
                        $this->_logger->warn(__METHOD__ . '::' . __LINE__ . " Could not encode output: "
                            . $swe->getMessage() . " - encoding again with the invalid characters replaced");
                    }
                    $invalidCharactersReplaced = true;

                    continue;
                }

                if ($this->_logger instanceof Zend_Log) {
                    $this->_logger->err(__METHOD__ . '::' . __LINE__ . " Could not encode output: " . $swe);
                    $this->_logDomDocument(Zend_Log::DEBUG, $response, __METHOD__, __LINE__);
                }

                return null;
            }
        }
    }

    /**
     * replace what the xml parser refuses in the texts of the document by U+FFFD: byte sequences that are no valid
     * UTF-8 and characters not allowed in xml (control characters, U+FFFE, U+FFFF)
     *
     * @param  DOMDocument  $dom
     * @return bool  whether a text was changed
     */
    protected function _replaceInvalidCharacters(DOMDocument $dom)
    {
        $replaced = false;

        foreach ((new DOMXPath($dom))->query('//text()') as $textNode) {
            // ENT_SUBSTITUTE replaces invalid UTF-8, ENT_DISALLOWED the characters not allowed in xml 1.0
            $clean = html_entity_decode(
                htmlspecialchars($textNode->data, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8'),
                ENT_XML1 | ENT_QUOTES,
                'UTF-8'
            );

            if ($clean === $textNode->data) {
                continue;
            }

            $textNode->data = $clean;
            $replaced = true;

            if ($this->_logger instanceof Zend_Log) {
                $this->_logger->warn(__METHOD__ . '::' . __LINE__ . ' replaced invalid characters in '
                    . $textNode->parentNode->nodeName . $this->_getServerIdOfNode($textNode));
            }
        }

        return $replaced;
    }

    /**
     * the ServerId of the entry a node belongs to (for the log)
     *
     * @param  DOMNode  $node
     * @return string  " of entry <ServerId>" or "" if the node is not part of an entry
     */
    protected function _getServerIdOfNode(DOMNode $node)
    {
        for ($parent = $node->parentNode; $parent instanceof DOMElement; $parent = $parent->parentNode) {
            foreach ($parent->childNodes as $child) {
                if ($child instanceof DOMElement && $child->localName === 'ServerId') {
                    return ' of entry ' . $child->textContent;
                }
            }
        }

        return '';
    }

    /**
     * write (possible big) DOMDocument in smaller chunks to log file
     * 
     * @param int         $priority
     * @param DOMDocument $dom
     * @param string      $method
     * @param int         $line
     */
    protected function _logDomDocument($priority, DOMDocument $dom, $method, $line)
    {
        $tempStream = fopen('php://temp/maxmemory:5242880', 'r+');
                
        $dom->formatOutput = true;
        fwrite($tempStream, $dom->saveXML());
        $dom->formatOutput = false;
        
        rewind($tempStream);

        $this->_logger->log($method . '::' . $line . " xml response(first 4k):\n" . fread($tempStream, 4 * 1024), $priority);
        
        fclose($tempStream);
    }
    
    /**
     * return request params
     * 
     * @return array
     */
    protected function _getRequestParameters(Zend_Controller_Request_Http $request)
    {
        if (!str_contains($request->getRequestUri(), '&')) {
            $commands = [
                0  => 'Sync',
                1  => 'SendMail',
                2  => 'SmartForward',
                3  => 'SmartReply',
                4  => 'GetAttachment',
                9  => 'FolderSync',
                10 => 'FolderCreate',
                11 => 'FolderDelete',
                12 => 'FolderUpdate',
                13 => 'MoveItems',
                14 => 'GetItemEstimate',
                15 => 'MeetingResponse',
                16 => 'Search',
                17 => 'Settings',
                18 => 'Ping',
                19 => 'ItemOperations',
                20 => 'Provision',
                21 => 'ResolveRecipients',
                22 => 'ValidateCert',
                // 16.1 ([MS-ASHTTP] 2.2.1.1.1.1.2)
                23 => 'Find',
            ];
            
            $requestParameters = substr($request->getRequestUri(), strpos($request->getRequestUri(), '?'));

            $stream = fopen("php://temp", 'r+');
            fwrite($stream, base64_decode($requestParameters));
            rewind($stream);

            // unpack the first 4 bytes
            $unpacked = unpack('CprotocolVersion/Ccommand/vlocale', fread($stream, 4));
            
            // 140 => 14.0
            $protocolVersion = substr($unpacked['protocolVersion'], 0, -1) . '.' . substr($unpacked['protocolVersion'], -1);
            $command = $commands[$unpacked['command']];
            $locale = $unpacked['locale'];
            
            // unpack deviceId
            $length = ord(fread($stream, 1));
            if ($length > 0) {
                $toUnpack = fread($stream, $length);
                
                $unpacked = unpack("H" . ($length * 2) . "string", $toUnpack);
                $deviceId = $unpacked['string'];
            }
            
            // unpack policyKey
            $length = ord(fread($stream, 1));
            if ($length > 0) {
                $unpacked  = unpack('Vstring', fread($stream, $length));
                $policyKey = $unpacked['string'];
            }
            
            // unpack device type
            $length = ord(fread($stream, 1));
            if ($length > 0) {
                $unpacked   = unpack('A' . $length . 'string', fread($stream, $length));
                $deviceType = $unpacked['string'];
            }
            
            while (! feof($stream)) {
                $tag    = ord(fread($stream, 1));
                $length = ord(fread($stream, 1));

                switch ($tag) {
                    case self::PARAMETER_ATTACHMENTNAME:
                        $attachmentName = $this->_unpackParam($stream, $length);
                        break;
                        
                    case self::PARAMETER_COLLECTIONID:
                        $collectionId = $this->_unpackParam($stream, $length);
                        break;
                        
                    case self::PARAMETER_ITEMID:
                        $itemId = $this->_unpackParam($stream, $length);
                        break;
                        
                    case self::PARAMETER_OPTIONS:
                        $options = ord(fread($stream, 1));
                        
                        $saveInSent      = !!($options & 0x01); 
                        $acceptMultiPart = !!($options & 0x02);
                        break;
                        
                    default:
                        if ($this->_logger instanceof Zend_Log)
                            $this->_logger->crit(__METHOD__ . '::' . __LINE__ . " Found unhandled command parameters");
                        
                }
            }
             
            $result = [
                'protocolVersion' => $protocolVersion,
                'command'         => $command,
                'deviceId'        => $deviceId,
                'deviceType'      => $deviceType ?? null,
                'policyKey'       => $policyKey ?? null,
                'saveInSent'      => $saveInSent ?? false,
                'collectionId'    => $collectionId ?? null,
                'itemId'          => $itemId ?? null,
                'attachmentName'  => $attachmentName ?? null,
                'acceptMultipart' => $acceptMultiPart ?? false
            ];
        } else {
            $result = [
                'protocolVersion' => $request->getServer('HTTP_MS_ASPROTOCOLVERSION'),
                'command'         => $request->getQuery('Cmd'),
                'deviceId'        => $request->getQuery('DeviceId'),
                'deviceType'      => $request->getQuery('DeviceType'),
                'policyKey'       => $request->getServer('HTTP_X_MS_POLICYKEY'),
                'saveInSent'      => $request->getQuery('SaveInSent') == 'T',
                'collectionId'    => $request->getQuery('CollectionId'),
                'itemId'          => $request->getQuery('ItemId'),
                'attachmentName'  => $request->getQuery('AttachmentName'),
                'acceptMultipart' => $request->getServer('HTTP_MS_ASACCEPTMULTIPART') == 'T'
            ];
        }
        
        $result['userAgent']   = $request->getServer('HTTP_USER_AGENT', $result['deviceType']);
        $result['contentType'] = $request->getServer('CONTENT_TYPE');
        
        return $result;
    }

    /**
     * unpack tag parameter
     *
     * @param $stream
     * @param $length
     * @return string
     */
    protected function _unpackParam($stream, $length)
    {
        if ($length > 0) {
            $unpacked = unpack('A' . $length . 'string', fread($stream, $length));
            $result = $unpacked['string'];
        } else {
            if ($this->_logger instanceof Zend_Log)
                $this->_logger->info(__METHOD__ . '::' . __LINE__ . " Got zero length tag param");
            $result = '';
        }

        return $result;
    }
    
    /**
     * get existing device of owner or create new device for owner
     *
     * @param mixed $ownerId
     * @param mixed $deviceId
     * @param mixed $deviceType
     * @param mixed $userAgent
     * @param mixed $protocolVersion
     * @param Syncroton_Model_IDevice|null|false $device the device, if fetched already (null: not found, false: not fetched)
     * @return Syncroton_Model_Device
     */
    protected function _getUserDevice($ownerId, $requestParameters, $device = false)
    {
        try {
            if ($device === null) {
                throw new Syncroton_Exception_NotFound('device not found');
            }
            if ($device === false) {
                $device = $this->_deviceBackend->getUserDevice($ownerId, $requestParameters['deviceId']);
            }
        
            $device->useragent  = $requestParameters['userAgent'];
            $device->acsversion = $requestParameters['protocolVersion'];
            
            if ($device->isDirty()) {
                $device = $this->_deviceBackend->update($device);
            }
        
        } catch (Syncroton_Exception_NotFound) {
            $device = $this->_deviceBackend->create(new Syncroton_Model_Device([
                'owner_id'   => $ownerId,
                'deviceid'   => $requestParameters['deviceId'],
                'devicetype' => $requestParameters['deviceType'],
                'useragent'  => $requestParameters['userAgent'],
                'acsversion' => $requestParameters['protocolVersion'],
                'policyId'   => Syncroton_Registry::isRegistered(Syncroton_Registry::DEFAULT_POLICY) ? Syncroton_Registry::get(Syncroton_Registry::DEFAULT_POLICY) : null
            ]));
        }

        return $device;
    }

    public static function validateSession()
    {
        $validatorFunction = Syncroton_Registry::getSessionValidator();
        return $validatorFunction();
    }
}
