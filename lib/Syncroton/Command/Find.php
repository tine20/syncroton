<?php
/**
 * Syncroton
 *
 * @package     Syncroton
 * @subpackage  Command
 * @license     http://www.tine20.org/licenses/lgpl.html LGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * the ActiveSync Find command ([MS-ASCMD] 2.2.1.2, protocol version 16.1 only): searches the mailbox or the GAL
 *
 * The search itself is done by the backend of the Search command (Syncroton_Data_IDataSearch, store "Mailbox" or
 * "GAL"): Find only has another request and response format. The search is stateless - every request is searched
 * again, so a client can ask for any Range of a SearchId.
 *
 * @package     Syncroton
 * @subpackage  Command
 */
class Syncroton_Command_Find extends Syncroton_Command_Wbxml
{
    const STATUS_SUCCESS             = 1;
    const STATUS_INVALID_REQUEST     = 2;
    const STATUS_FOLDERSYNC_REQUIRED = 3;

    /**
     * the protocol version of Find
     */
    const PROTOCOL_VERSION = '16.1';

    /**
     * the default Range - the spec doesn't name one for mailbox searches, the GAL returns up to 100 entries by default
     * ([MS-ASCMD] 2.2.3.143.1, 2.2.1.2)
     */
    const DEFAULT_RANGE = [0, 99];

    /**
     * the highest index of a Range: 0 <= m <= n <= 999 ([MS-ASCMD] 2.2.3.143.1)
     */
    const MAX_RANGE_INDEX = 999;

    /**
     * the GAL returns up to 100 entries ([MS-ASCMD] 2.2.1.2)
     */
    const MAX_GAL_RESULTS = 100;

    protected $_defaultNameSpace = 'uri:Find';
    protected $_documentElement  = 'Find';

    /**
     * the status of the Find element: the request could (not) be processed
     *
     * @var int
     */
    protected $_status = self::STATUS_SUCCESS;

    /**
     * @var string|null
     */
    protected $_searchId;

    /**
     * the store of the search backend: Syncroton_Data_Factory::STORE_EMAIL or STORE_GAL
     *
     * @var string|null
     */
    protected $_storeName;

    /**
     * the search as a request of the Search command
     *
     * @var Syncroton_Model_StoreRequest|null
     */
    protected $_storeRequest;

    /**
     * parse the Find request
     *
     * @throws Syncroton_Exception_UnexpectedValue
     */
    public function handle()
    {
        if (! $this->_requestBody instanceof DOMDocument) {
            throw new Syncroton_Exception_UnexpectedValue(
                'request body is no DOMDocument. got: ' . print_r($this->_requestBody, true));
        }

        if (version_compare((string) $this->_device->acsversion, self::PROTOCOL_VERSION, '<')) {
            $this->_log("Find needs protocol version " . self::PROTOCOL_VERSION . ", got: " . $this->_device->acsversion);
            $this->_status = self::STATUS_INVALID_REQUEST;
            return;
        }

        $xml = simplexml_import_dom($this->_requestBody);
        $this->_searchId = (string) $xml->SearchId;

        try {
            if (isset($xml->ExecuteSearch->MailBoxSearchCriterion)) {
                $this->_storeName = Syncroton_Data_Factory::STORE_EMAIL;
                $this->_storeRequest = $this->_getMailboxStoreRequest($xml->ExecuteSearch->MailBoxSearchCriterion);
            } elseif (isset($xml->ExecuteSearch->GALSearchCriterion)) {
                $this->_storeName = Syncroton_Data_Factory::STORE_GAL;
                $this->_storeRequest = $this->_getGALStoreRequest($xml->ExecuteSearch->GALSearchCriterion);
            } else {
                throw new InvalidArgumentException('no MailBoxSearchCriterion and no GALSearchCriterion');
            }
        } catch (InvalidArgumentException $e) {
            $this->_log('invalid Find request: ' . $e->getMessage());
            $this->_status = self::STATUS_INVALID_REQUEST;
            $this->_storeRequest = null;
        }
    }

    /**
     * the mailbox search ([MS-ASCMD] 2.2.3.99) as a request of the Search command
     *
     * @param SimpleXMLElement $criterion
     * @return Syncroton_Model_StoreRequest
     */
    protected function _getMailboxStoreRequest(SimpleXMLElement $criterion)
    {
        $airSync = $criterion->Query->children('uri:AirSync');
        if (isset($airSync->Class) && (string) $airSync->Class !== Syncroton_Data_Factory::CLASS_EMAIL) {
            // "the only supported value ... is Email" ([MS-ASCMD] 2.2.3.27.1)
            throw new InvalidArgumentException('unsupported class: ' . $airSync->Class);
        }

        $and = [
            'freeText' => $this->_getKeywords((string) $criterion->Query->FreeText),
            'classes'  => [Syncroton_Data_Factory::CLASS_EMAIL],
        ];
        if (isset($airSync->CollectionId) && (string) $airSync->CollectionId !== '') {
            $and['collections'] = [(string) $airSync->CollectionId];
        }

        return new Syncroton_Model_StoreRequest([
            'name'    => Syncroton_Data_Factory::STORE_EMAIL,
            'query'   => ['and' => $and],
            'options' => [
                'range'           => $this->_getRange($criterion->Options->Range ?? null),
                // without CollectionId all folders are searched, with it the folder and with DeepTraversal its
                // subfolders too ([MS-ASCMD] 2.2.3.41.1)
                'deepTraversal'   => ! isset($and['collections']) || isset($criterion->Options->DeepTraversal),
                'mimeSupport'     => Syncroton_Command_Sync::MIMESUPPORT_DONT_SEND_MIME,
                // the text for Preview
                'bodyPreferences' => [Syncroton_Model_EmailBody::TYPE_PLAINTEXT => [
                    'type'           => Syncroton_Model_EmailBody::TYPE_PLAINTEXT,
                    'truncationSize' => Syncroton_Model_FindProperties::PREVIEW_LENGTH,
                    'preview'        => Syncroton_Model_FindProperties::PREVIEW_LENGTH,
                ]],
            ],
        ]);
    }

    /**
     * the GAL search ([MS-ASCMD] 2.2.3.82) as a request of the Search command
     *
     * @param SimpleXMLElement $criterion
     * @return Syncroton_Model_StoreRequest
     */
    protected function _getGALStoreRequest(SimpleXMLElement $criterion)
    {
        $range = $this->_getRange($criterion->Options->Range ?? null);
        $range[1] = min($range[1], $range[0] + self::MAX_GAL_RESULTS - 1);

        $options = [
            'range'           => $range,
            'mimeSupport'     => Syncroton_Command_Sync::MIMESUPPORT_DONT_SEND_MIME,
            'bodyPreferences' => [],
        ];
        // pictures aren't returned yet (gal:Picture is optional) - the backend gets the request anyway
        if (isset($criterion->Options->Picture)) {
            $options['picture'] = [
                'maxSize'     => (int) $criterion->Options->Picture->MaxSize,
                'maxPictures' => (int) $criterion->Options->Picture->MaxPictures,
            ];
        }

        return new Syncroton_Model_StoreRequest([
            'name'    => Syncroton_Data_Factory::STORE_GAL,
            'query'   => trim((string) $criterion->Query),
            'options' => $options,
        ]);
    }

    /**
     * the Range "m-n" ([MS-ASCMD] 2.2.3.143.1) as [m, n]
     *
     * @param SimpleXMLElement|null $range
     * @return int[]
     * @throws InvalidArgumentException
     */
    protected function _getRange(?SimpleXMLElement $range)
    {
        if ($range === null || trim((string) $range) === '') {
            return self::DEFAULT_RANGE;
        }

        if (! preg_match('/^\s*(\d{1,3})-(\d{1,3})\s*$/', (string) $range, $matches)
                || (int) $matches[1] > (int) $matches[2]
                || (int) $matches[2] > self::MAX_RANGE_INDEX) {
            throw new InvalidArgumentException('invalid Range: ' . $range);
        }

        return [(int) $matches[1], (int) $matches[2]];
    }

    /**
     * the keywords of a KQL query: the backends search text, so property restrictions ("subject: mobile",
     * "from:anna") are dropped and their values searched in all fields
     *
     * @param string $query
     * @return string
     */
    protected function _getKeywords($query)
    {
        $keywords = preg_replace('/(?<![\w"])[A-Za-z][\w.]*:\s*/u', '', $query) ?? $query;

        return trim(preg_replace('/\s+/u', ' ', $keywords) ?? $keywords);
    }

    /**
     * the backend of the Search command for the store
     *
     * @param string $storeName
     * @return Syncroton_Data_IDataSearch
     * @throws RuntimeException
     */
    protected function _getSearchBackend($storeName)
    {
        $dataController = Syncroton_Data_Factory::factory($storeName, $this->_device, $this->_syncTimeStamp);

        if (! $dataController instanceof Syncroton_Data_IDataSearch) {
            throw new RuntimeException('class must be instanceof Syncroton_Data_IDataSearch');
        }

        return $dataController;
    }

    /**
     * generate the Find response
     *
     * @return DOMDocument
     */
    public function getResponse()
    {
        $find = $this->_outputDom->documentElement;

        if ($this->_status !== self::STATUS_SUCCESS || $this->_storeRequest === null) {
            $find->appendChild($this->_outputDom->createElementNS($this->_defaultNameSpace, 'Status',
                $this->_status !== self::STATUS_SUCCESS ? $this->_status : self::STATUS_INVALID_REQUEST));

            return $this->_outputDom;
        }

        $storeResponse = new Syncroton_Model_StoreResponse(['total' => 0]);
        $isMailbox = $this->_storeName === Syncroton_Data_Factory::STORE_EMAIL;
        if (! $isMailbox || $this->_storeRequest->query['and']['freeText'] !== '') {
            try {
                $storeResponse = $this->_getSearchBackend($this->_storeName)->search($this->_storeRequest);
            } catch (Syncroton_Exception_NotFound $e) {
                // e.g. an unknown CollectionId
                $this->_log('Find: ' . $e->getMessage());
                $find->appendChild($this->_outputDom->createElementNS($this->_defaultNameSpace, 'Status',
                    self::STATUS_FOLDERSYNC_REQUIRED));

                return $this->_outputDom;
            }
        }

        $find->appendChild($this->_outputDom->createElementNS($this->_defaultNameSpace, 'Status',
            self::STATUS_SUCCESS));
        $response = $find->appendChild($this->_outputDom->createElementNS($this->_defaultNameSpace, 'Response'));
        // "In the Find command response, the value of the Store element will be Mailbox" ([MS-ASCMD] 2.2.3.178.1)
        $response->appendChild($this->_outputDom->createElementNS('uri:ItemOperations', 'Store', 'Mailbox'));
        $response->appendChild($this->_outputDom->createElementNS($this->_defaultNameSpace, 'Status',
            self::STATUS_SUCCESS));

        $start = $this->_storeRequest->options['range'][0];
        $count = 0;
        foreach (isset($storeResponse->result) ? (array) $storeResponse->result : [] as $storeResult) {
            $result = $isMailbox ? $this->_getMailboxResult($storeResult) : $this->_getGALResult($storeResult);
            if ($result === null) {
                continue;
            }

            $element = $response->appendChild($this->_outputDom->createElementNS($this->_defaultNameSpace,
                'Result'));
            $result->appendXML($element, $this->_device);
            $count++;
        }

        if ($count > 0) {
            // the range actually returned
            $response->appendChild($this->_outputDom->createElementNS($this->_defaultNameSpace, 'Range',
                $start . '-' . ($start + $count - 1)));
        }
        $total = isset($storeResponse->total) ? (int) $storeResponse->total : $start + $count;
        $response->appendChild($this->_outputDom->createElementNS($this->_defaultNameSpace, 'Total',
            max($total, $start + $count)));

        return $this->_outputDom;
    }

    /**
     * a Result of the mailbox search: the email with the ServerId and CollectionId of the Sync
     *
     * @param Syncroton_Model_StoreResponseResult $storeResult
     * @return Syncroton_Model_FindResult|null
     */
    protected function _getMailboxResult($storeResult)
    {
        if (! $storeResult instanceof Syncroton_Model_StoreResponseResult
                || ! $storeResult->properties instanceof Syncroton_Model_Email) {
            return null;
        }

        // the LongId of the Search command is "<CollectionId><delimiter><ServerId>"
        $collectionId = $storeResult->collectionId ?? null;
        $serverId = (string) $storeResult->longId;
        if (str_contains($serverId, Syncroton_Data_AData::LONGID_DELIMITER)) {
            [$longIdCollectionId, $serverId] = explode(Syncroton_Data_AData::LONGID_DELIMITER, $serverId, 2);
            $collectionId = $collectionId ?: $longIdCollectionId;
        }
        if ($serverId === '' || empty($collectionId)) {
            return null;
        }

        return new Syncroton_Model_FindResult([
            'class'        => Syncroton_Data_Factory::CLASS_EMAIL,
            'serverId'     => $serverId,
            'collectionId' => $collectionId,
            'properties'   => Syncroton_Model_FindProperties::fromEmail($storeResult->properties),
        ]);
    }

    /**
     * a Result of the GAL search: only its Properties - a GAL entry has no ServerId and CollectionId (the spec has no
     * GAL example; like the GAL results of the Search command)
     *
     * @param Syncroton_Model_StoreResponseResult $storeResult
     * @return Syncroton_Model_FindResult|null
     */
    protected function _getGALResult($storeResult)
    {
        if (! $storeResult instanceof Syncroton_Model_StoreResponseResult
                || ! $storeResult->properties instanceof Syncroton_Model_GAL) {
            return null;
        }

        return new Syncroton_Model_FindResult([
            'properties' => Syncroton_Model_FindProperties::fromGAL($storeResult->properties),
        ]);
    }

    /**
     * @param string $message
     */
    protected function _log($message)
    {
        if ($this->_logger instanceof Zend_Log) {
            $this->_logger->info(__METHOD__ . '::' . __LINE__ . ' ' . $message);
        }
    }
}
