<?php
/**
 * Syncroton
 *
 * @package     Syncroton
 * @subpackage  Model
 * @license     http://www.tine20.org/licenses/lgpl.html LGPL Version 3
 * @copyright   Copyright (c) 2012-2012 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 */

/**
 * class to handle ActiveSync Sync collection
 *
 * @package     Syncroton
 * @subpackage  Model
 * @property    string  $class
 * @property    string  $collectionId
 * @property    bool    $deletesAsMoves
 * @property    bool    $getChanges
 * @property    string  $syncKey
 * @property    int     $windowSize
 * @property    array   $options
 * @property    array|null $supported  the children of the Supported element ([MS-ASCMD] 2.2.3.179): [namespace, element
 *                                     name] pairs, e.g. [['Contacts', 'JobTitle']]; [] for an empty Supported element,
 *                                     null without
 */

class Syncroton_Model_SyncCollection extends Syncroton_Model_AXMLEntry
{
    protected $_elements = [
        'syncState' => null,
        'folder'    => null
    ];
    
    protected $_xmlCollection;
    
    protected $_xmlBaseElement = 'Collection';
    
    public function __construct($properties = null)
    {
        if ($properties instanceof SimpleXMLElement) {
            $this->setFromSimpleXMLElement($properties);
        } elseif (is_array($properties)) {
            $this->setFromArray($properties);
        }
        
        if (!isset($this->_elements['options'])) {
            $this->_elements['options'] = [];
        }
        if (!isset($this->_elements['options']['filterType'])) {
            $this->_elements['options']['filterType'] = Syncroton_Command_Sync::FILTER_NOTHING;
        }
        if (!isset($this->_elements['options']['mimeSupport'])) {
            $this->_elements['options']['mimeSupport'] = Syncroton_Command_Sync::MIMESUPPORT_DONT_SEND_MIME;
        }
        if (!isset($this->_elements['options']['mimeTruncation'])) {
            $this->_elements['options']['mimeTruncation'] = Syncroton_Command_Sync::TRUNCATE_NOTHING;
        }
            if (!isset($this->_elements['options']['bodyPreferences'])) {
            $this->_elements['options']['bodyPreferences'] = [];
        }
    }
    
    /**
     * return XML element which holds all client Add commands
     * 
     * @return SimpleXMLElement
     */
    public function getClientAdds()
    {
        if (! $this->_xmlCollection instanceof SimpleXMLElement) {
            throw new InvalidArgumentException('no collection xml element set');
        }
        
        return $this->_xmlCollection->Commands->Add;
    }
    
    /**
     * return XML element which holds all client Change commands
     * 
     * @return SimpleXMLElement
     */
    public function getClientChanges()
    {
        if (! $this->_xmlCollection instanceof SimpleXMLElement) {
            throw new InvalidArgumentException('no collection xml element set');
        }
        
        return $this->_xmlCollection->Commands->Change;
    }
    
    /**
     * return XML element which holds all client Delete commands
     * 
     * @return SimpleXMLElement
     */
    public function getClientDeletes()
    {
        if (! $this->_xmlCollection instanceof SimpleXMLElement) {
            throw new InvalidArgumentException('no collection xml element set');
        }
        
        return $this->_xmlCollection->Commands->Delete;
    }
    
    /**
     * return XML element which holds all client Fetch commands
     * 
     * @return SimpleXMLElement
     */
    public function getClientFetches()
    {
        if (! $this->_xmlCollection instanceof SimpleXMLElement) {
            throw new InvalidArgumentException('no collection xml element set');
        }
        
        return $this->_xmlCollection->Commands->Fetch;
    }
    
    /**
     * check if client sent a Add command
     * 
     * @throws InvalidArgumentException
     * @return bool
     */
    public function hasClientAdds()
    {
        if (! $this->_xmlCollection instanceof SimpleXMLElement) {
            return false;
        }
        
        return isset($this->_xmlCollection->Commands->Add);
    }
    
    /**
     * check if client sent a Change command
     * 
     * @throws InvalidArgumentException
     * @return bool
     */
    public function hasClientChanges()
    {
        if (! $this->_xmlCollection instanceof SimpleXMLElement) {
            return false;
        }
        
        return isset($this->_xmlCollection->Commands->Change);
    }
    
    /**
     * check if client sent a Delete command
     * 
     * @throws InvalidArgumentException
     * @return bool
     */
    public function hasClientDeletes()
    {
        if (! $this->_xmlCollection instanceof SimpleXMLElement) {
            return false;
        }
        
        return isset($this->_xmlCollection->Commands->Delete);
    }
    
    /**
     * check if client sent a Fetch command
     * 
     * @throws InvalidArgumentException
     * @return bool
     */
    public function hasClientFetches()
    {
        if (! $this->_xmlCollection instanceof SimpleXMLElement) {
            return false;
        }
        
        return isset($this->_xmlCollection->Commands->Fetch);
    }
    
    /**
     * this functions does not only set from SimpleXMLElement but also does merge from SimpleXMLElement
     * to support partial sync requests
     * 
     * @param SimpleXMLElement $properties
     * @throws InvalidArgumentException
     */
    public function setFromSimpleXMLElement(SimpleXMLElement $properties)
    {
        if (!in_array($properties->getName(), (array) $this->_xmlBaseElement)) {
            throw new InvalidArgumentException('Unexpected element name: ' . $properties->getName());
        }
        
        $this->_xmlCollection = $properties;
        
        if (isset($properties->CollectionId)) {
            $this->_elements['collectionId'] = (string)$properties->CollectionId;
        }
        
        if (isset($properties->SyncKey)) {
            $this->_elements['syncKey'] = (int)$properties->SyncKey;
        }
        
        if (isset($properties->Class)) {
            $this->_elements['class'] = (string)$properties->Class;
        } elseif (!array_key_exists('class', $this->_elements)) {
            $this->_elements['class'] = null;
        }
        
        if (isset($properties->WindowSize)) {
            $this->_elements['windowSize'] = (string)$properties->WindowSize;
        } elseif (!array_key_exists('windowSize', $this->_elements)) {
            $this->_elements['windowSize'] = 100;
        }
        
        if (isset($properties->DeletesAsMoves)) {
            if ((string)$properties->DeletesAsMoves === '0') {
                $this->_elements['deletesAsMoves'] = false;
            } else {
                $this->_elements['deletesAsMoves'] = true;
            }
        } elseif (!array_key_exists('deletesAsMoves', $this->_elements)) {
            $this->_elements['deletesAsMoves'] = true;
        }
        
        if (isset($properties->ConversationMode)) {
            if ((string)$properties->ConversationMode === '0') {
                $this->_elements['conversationMode'] = false;
            } else {
                $this->_elements['conversationMode'] = true;
            }
        } elseif (!array_key_exists('conversationMode', $this->_elements)) {
            $this->_elements['conversationMode'] = true;
        }
        
        if (isset($properties->GetChanges)) {
            if ((string)$properties->GetChanges === '0') {
                $this->_elements['getChanges'] = false;
            } else {
                $this->_elements['getChanges'] = true;
            }
        } elseif (!array_key_exists('getChanges', $this->_elements)) {
            $this->_elements['getChanges'] = true;
        }
        
        if (isset($properties->Supported)) {
            // the children are in the namespaces of the class, e.g. contacts:JobTitle or airsyncbase:Body
            $supported = [];
            foreach (dom_import_simplexml($properties->Supported)->childNodes as $element) {
                if ($element instanceof DOMElement) {
                    $supported[] = [preg_replace('/^uri:/', '', (string) $element->namespaceURI), $element->localName];
                }
            }
            $this->_elements['supported'] = $supported;
        } elseif (!array_key_exists('supported', $this->_elements)) {
            $this->_elements['supported'] = null;
        }
        
        // process options
        if (isset($properties->Options)) {
            $this->_elements['options'] = [];
            
            // optional parameters
            if (isset($properties->Options->FilterType)) {
                $this->_elements['options']['filterType'] = (int)$properties->Options->FilterType;
            }
            if (isset($properties->Options->MIMESupport)) {
                $this->_elements['options']['mimeSupport'] = (int)$properties->Options->MIMESupport;
            }
            if (isset($properties->Options->MIMETruncation)) {
                $this->_elements['options']['mimeTruncation'] = (int)$properties->Options->MIMETruncation;
            }
            if (isset($properties->Options->Class)) {
                $this->_elements['options']['class'] = (string)$properties->Options->Class;
            }
            
            // try to fetch element from AirSyncBase:BodyPreference
            $airSyncBase = $properties->Options->children('uri:AirSyncBase');
            
            if (isset($airSyncBase->BodyPreference)) {
                
                foreach ($airSyncBase->BodyPreference as $bodyPreference) {
                    $type = (int) $bodyPreference->Type;
                    $this->_elements['options']['bodyPreferences'][$type] = [
                        'type' => $type
                    ];
                    
                    // optional
                    if (isset($bodyPreference->TruncationSize)) {
                        $this->_elements['options']['bodyPreferences'][$type]['truncationSize'] = (int) $bodyPreference->TruncationSize;
                    }
                    
                    // optional
                    if (isset($bodyPreference->Preview)) {
                        $this->_elements['options']['bodyPreferences'][$type]['preview'] = (int) $bodyPreference->Preview;
                    }
                }
            }
            
            if (isset($airSyncBase->BodyPartPreference)) {
                // process BodyPartPreference elements
            }
        }
    }
    
    public function toArray()
    {
        $result = [];
        
        foreach (['syncKey', 'collectionId', 'deletesAsMoves', 'conversationMode', 'getChanges', 'windowSize', 'class', 'options'] as $key) {
            if (isset($this->$key)) {
                $result[$key] = $this->$key;
            }
        }
        
        return $result;
    }
    
    public function &__get($name)
    {
        if (array_key_exists($name, $this->_elements)) {
            return $this->_elements[$name];
        }
        echo $name . PHP_EOL;
        return null; 
    }
    
    public function __set($name, $value)
    {
        $this->_elements[$name] = $value;
    }
}