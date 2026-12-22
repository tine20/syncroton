<?php
/**
 * Syncroton
 *
 * @package     Syncroton
 * @subpackage  Model
 * @license     http://www.tine20.org/licenses/lgpl.html LGPL Version 3
 * @copyright   Copyright (c) 2012-2019 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 */

/**
 * abstract class to handle ActiveSync entry
 *
 * @package     Syncroton
 * @subpackage  Model
 */

abstract class Syncroton_Model_AXMLEntry extends Syncroton_Model_AEntry implements Syncroton_Model_IXMLEntry
{
    protected $_xmlBaseElement;
    
    protected $_properties = [];
    
    protected $_dateTimeFormat = "Y-m-d\TH:i:s.000\Z";
    
    /**
     * (non-PHPdoc)
     * @see Syncroton_Model_IEntry::__construct()
     */
    public function __construct($properties = null)
    {
        if ($properties instanceof SimpleXMLElement) {
            $this->setFromSimpleXMLElement($properties);
        } elseif (is_array($properties)) {
            $this->setFromArray($properties);
        }
        
        $this->_isDirty = false;
    }
    
    /**
     * (non-PHPdoc)
     * @see Syncroton_Model_IEntry::appendXML()
     */
    public function appendXML(DOMElement $domParrent, Syncroton_Model_IDevice $device)
    {
        $this->_addXMLNamespaces($domParrent);
        
        foreach($this->_getElementsForXML($device) as $elementName => $value) {
            // skip empty values
            if($value === null || $value === '' || (is_array($value) && empty($value))) {
                continue;
            }
            
            [$nameSpace, $elementProperties] = $this->_getElementProperties($elementName);
            
            if ($nameSpace === 'Internal') {
                continue;
            }
            
            $elementVersion = $elementProperties['supportedSince'] ?? '12.0';
            
            if (version_compare($device->acsversion, $elementVersion, '<')) {
                continue;
            }

            // removed in a later protocol version: supportedUntil is the last version with the element, e.g.
            // calendar:Location (14.1) - 16.0 has airsyncbase:Location instead
            if (isset($elementProperties['supportedUntil'])
                    && version_compare($device->acsversion, $elementProperties['supportedUntil'], '>')) {
                continue;
            }
            
            $nameSpace = 'uri:' . $nameSpace;
            // elementName: the XML name if it differs from the property name, e.g. airsyncbase:Location next to
            // calendar:Location (property names are unique over all namespaces)
            $xmlElementName = $elementProperties['elementName'] ?? ucfirst($elementName);
            
            if (isset($elementProperties['childElement'])) {
                $element = $domParrent->ownerDocument->createElementNS($nameSpace, $xmlElementName);
                foreach($value as $subValue) {
                    $subElement = $domParrent->ownerDocument->createElementNS($nameSpace, ucfirst($elementProperties['childElement']));
                    $this->_appendXMLElement($device, $subElement, $elementProperties, $subValue);
                    $element->appendChild($subElement);
                }
                $domParrent->appendChild($element);
            } elseif ($elementProperties['type'] === 'container' && !empty($elementProperties['multiple'])) {
                foreach ($value as $element) {
                    $container = $domParrent->ownerDocument->createElementNS($nameSpace, $xmlElementName);
                    $element->appendXML($container, $device);
                    $domParrent->appendChild($container);
                }
            } elseif ($elementProperties['type'] === 'none') {
                if ($value) {
                    $element = $domParrent->ownerDocument->createElementNS($nameSpace, $xmlElementName);
                    $domParrent->appendChild($element);
                }
            } else {
                if ($elementProperties['type'] === 'boolean') {
                    $value = ($value) ? '1' : '0';
                } elseif ($elementProperties['type'] === 'double') {
                    $value = $this->_formatDouble($value);
                }
                $element = $domParrent->ownerDocument->createElementNS($nameSpace, $xmlElementName);
                $this->_appendXMLElement($device, $element, $elementProperties, $value);
                $domParrent->appendChild($element);
            }
        }
    }
    
    /**
     * the elements appendXML() writes for the device
     *
     * models override it to fill an element of the protocol version of the device from another one, e.g.
     * airsyncbase:Location (16.0) from calendar:Location (14.1)
     *
     * @param Syncroton_Model_IDevice $device
     * @return array
     */
    protected function _getElementsForXML(Syncroton_Model_IDevice $device)
    {
        return $this->_elements;
    }

    /**
     * (non-PHPdoc)
     * @see Syncroton_Model_IEntry::getProperties()
     */
    public function getProperties($selectedNamespace = null)
    {
        $properties = [];
        
        foreach($this->_properties as $namespace => $namespaceProperties) {
            if ($selectedNamespace !== null && $namespace != $selectedNamespace) {
                continue;
            }
            $properties = array_merge($properties, array_keys($namespaceProperties));
        }
        
        return $properties;
        
    }
    
    /**
     * set properties from SimpleXMLElement object
     *
     * @param SimpleXMLElement $xmlCollection
     * @throws InvalidArgumentException
     */
    public function setFromSimpleXMLElement(SimpleXMLElement $properties)
    {
        if (!in_array($properties->getName(), (array) $this->_xmlBaseElement)) {
            throw new InvalidArgumentException('Unexpected element name: ' . $properties->getName());
        }
    
        foreach (array_keys($this->_properties) as $namespace) {
            if ($namespace == 'Internal') {
                continue;
            }
            
            $this->_parseNamespace($namespace, $properties);
        }

        return;
    }

    /**
     * 16.0: the Add / Delete elements of airsyncbase:Attachments in a Sync request - the attachments the client adds
     * to a draft or a calendar item, and the FileReferences of the attachments it removes ([MS-ASAIRS] 2.2.2.2,
     * 2.2.2.21) - as the internal properties attachmentsAdd / attachmentsDelete of the model
     *
     * A request has no Attachment elements ([MS-ASAIRS] 2.2.2.7): the empty attachments of such a request are removed.
     *
     * @param SimpleXMLElement $properties
     */
    protected function _setAttachmentChanges(SimpleXMLElement $properties)
    {
        $add = [];
        $delete = [];
        foreach ($properties->children('uri:AirSyncBase')->Attachments as $attachments) {
            foreach ($attachments->children('uri:AirSyncBase') as $name => $element) {
                if ($name === 'Add') {
                    $add[] = new Syncroton_Model_EmailAttachmentAdd($element);
                } elseif ($name === 'Delete') {
                    $delete[] = (string) $element->children('uri:AirSyncBase')->FileReference;
                }
            }
        }

        if (($add || $delete) && ($this->_elements['attachments'] ?? null) === []) {
            unset($this->_elements['attachments']);
        }
        if ($add) {
            $this->_elements['attachmentsAdd'] = $add;
        }
        if ($delete) {
            $this->_elements['attachmentsDelete'] = $delete;
        }
    }

    /**
     * add needed xml namespaces to DomDocument
     * 
     * @param mixed $domParrent
     */
    protected function _addXMLNamespaces(DOMElement $domParrent)
    {
        foreach($this->_properties as $namespace => $namespaceProperties) {
            // don't add default namespace again
            if($domParrent->ownerDocument->documentElement->namespaceURI != 'uri:'.$namespace) {
                $domParrent->ownerDocument->documentElement->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:'.$namespace, 'uri:'.$namespace);
            }
        }
    }
    
    protected function _appendXMLElement(Syncroton_Model_IDevice $device, DOMElement $element, $elementProperties, $value)
    {
        if ($value instanceof Syncroton_Model_IEntry) {
            $value->appendXML($element, $device);
        } else {
            if ($value instanceof DateTime) {
                $value = $value->format($this->_dateTimeFormat);
                
            } elseif (isset($elementProperties['encoding']) && $elementProperties['encoding'] == 'base64') {
                if (is_resource($value)) {
                    rewind($value);
                    $value = stream_get_contents($value);
                }
                $value = base64_encode($value);
            }
            
            if ($elementProperties['type'] == 'byteArray') {
                $element->setAttributeNS('uri:Syncroton', 'Syncroton:encoding', 'opaque');
                // encode to base64; the wbxml encoder will base64_decode it again
                // this way we can also transport data, which would break the xmlparser otherwise
                $element->appendChild($element->ownerDocument->createCDATASection(base64_encode($value)));
            } else {
                // strip off any non printable control characters
                if (!ctype_print((string)$value)) {
                    $value = $this->_removeControlChars($value);
                }
                
                $element->appendChild($element->ownerDocument->createTextNode($this->_enforceUTF8($value)));
            }
        }
    }
    
    /**
     * remove control chars from a string which are not allowed in XML values
     *
     * @param string $dirty An input string
     * @return string Cleaned up string
     */
    protected function _removeControlChars($dirty)
    {
        // Replace non-character UTF-8 sequences that cause XML Parser to fail
        // https://git.kolab.org/T1311
        $dirty = str_replace(["\xEF\xBF\xBE", "\xEF\xBF\xBF"], '', $dirty);

        // Replace ASCII control-characters
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $dirty);
    }
    
    /**
     * enforce >valid< utf-8 encoding
     * 
     * @param  string  $dirty  the string with maybe invalid utf-8 data
     * @return string  string with valid utf-8
     */
    protected function _enforceUTF8($dirty)
    {
        // pcre checks strictly: iconv of glibc lets byte sequences pass that are no valid UTF-8 (code points above
        // U+10FFFF, the lead bytes \xF5 - \xFD), the xml parser of the encoder refuses them
        if (preg_match('//u', (string)$dirty) === 1) {
            return $dirty;
        }

        if (function_exists('iconv')) {
            if (($clean = @iconv('UTF-8', 'UTF-8//IGNORE', $dirty)) !== false && preg_match('//u', $clean) === 1) {
                return $clean;
            }
        }
        
        if (function_exists('mb_convert_encoding')) {
            if (($clean = mb_convert_encoding($dirty, 'UTF-8', 'UTF-8')) !== false) {
                return $clean;
            }
        }
    
        return $dirty;
    }
    
    /**
     * 
     * @param mixed $element
     * @throws InvalidArgumentException
     * @return multitype:unknown
     */
    protected function _getElementProperties($element)
    {
        foreach($this->_properties as $namespace => $namespaceProperties) {
            if (array_key_exists($element, $namespaceProperties)) {
                return [$namespace, $namespaceProperties[$element]];
            }
        }
        
        throw new InvalidArgumentException("$element is no valid property of " . static::class);
    }
    
    /**
     * the properties of XML elements, e.g. of the children of the Supported element of a Sync request
     *
     * @param  array  $elements  [namespace, element name] pairs, e.g. [['Contacts', 'JobTitle'], ['AirSyncBase', 'Body']]
     * @return string[]  the property names, e.g. ['jobTitle', 'body']; elements the model doesn't have are left out
     */
    public function getPropertyNames(array $elements)
    {
        $propertyNames = [];

        foreach ($elements as [$nameSpace, $xmlElementName]) {
            $propertyName = $this->_getPropertyName($nameSpace, $xmlElementName);

            if ($propertyName !== null && !in_array($propertyName, $propertyNames, true)) {
                $propertyNames[] = $propertyName;
            }
        }

        return $propertyNames;
    }

    /**
     * the property of an XML element of a namespace
     *
     * @param string $nameSpace
     * @param string $xmlElementName e.g. Location
     * @return string|null the property name, e.g. location (calendar:Location) or airSyncBaseLocation
     *   (airsyncbase:Location, a property with elementName); null if the namespace has no such element
     */
    protected function _getPropertyName($nameSpace, $xmlElementName)
    {
        $namespaceProperties = $this->_properties[$nameSpace] ?? [];

        foreach ($namespaceProperties as $propertyName => $propertyDefinition) {
            if (($propertyDefinition['elementName'] ?? null) === $xmlElementName) {
                return $propertyName;
            }
        }

        $propertyName = lcfirst($xmlElementName);

        return isset($namespaceProperties[$propertyName]) && !isset($namespaceProperties[$propertyName]['elementName'])
            ? $propertyName
            : null;
    }

    /**
     * a double ([MS-ASDTYPE] 2.4, xs:double) as a decimal number without exponent, e.g. 1.0E-5 -> 0.00001
     *
     * @param mixed $value
     * @return string
     */
    protected function _formatDouble($value)
    {
        if (!is_numeric($value)) {
            return (string) $value;
        }

        $formatted = rtrim(rtrim(sprintf('%.10F', (float) $value), '0'), '.');

        return $formatted === '-0' ? '0' : $formatted;
    }

    protected function _parseNamespace($nameSpace, SimpleXMLElement $properties)
    {
        // fetch data from Contacts namespace
        $children = $properties->children("uri:$nameSpace");
        
        foreach ($children as $xmlElementName => $xmlElement) {
            $elementName = $this->_getPropertyName($nameSpace, $xmlElementName);
            
            if ($elementName === null) {
                continue;
            }
            
            $elementProperties = $this->_properties[$nameSpace][$elementName];
            
            switch ($elementProperties['type']) {
                case 'container':
                    if (!empty($elementProperties['multiple'])) {
                        $property = (array) $this->$elementName;
                        
                        if (isset($elementProperties['class'])) {
                            $property[] = new $elementProperties['class']($xmlElement);
                        } else {
                            $property[] = (string) $xmlElement;
                        }
                    } else if (isset($elementProperties['childElement'])) {
                        $property = [];
                        
                        $childElement = ucfirst($elementProperties['childElement']);
                        
                        foreach ($xmlElement->$childElement as $subXmlElement) {
                            if (isset($elementProperties['class'])) {
                                $property[] = new $elementProperties['class']($subXmlElement);
                            } else {
                                $property[] = (string) $subXmlElement;
                            }
                        }
                    } else {
                        $subClassName = $elementProperties['class'] ?? $this::class . ucfirst($elementName);
                        
                        $property = new $subClassName($xmlElement);
                    }
                    
                    break;
                    
                case 'datetime':
                    $property = new DateTime((string) $xmlElement, new DateTimeZone('UTC'));
                    break;

                case 'boolean':
                    $property = (bool) ((int) $xmlElement);
                    break;

                case 'number':
                    // allowEmpty: an empty element is '' (e.g. calendar:Reminder: no reminder), not 0
                    $property = !empty($elementProperties['allowEmpty']) && trim((string) $xmlElement) === ''
                        ? ''
                        : (int) $xmlElement;
                    break;

                case 'double':
                    $property = (float) (string) $xmlElement;
                    break;

                default:
                    $property = (string) $xmlElement;
                    break;
            }

            if (isset($elementProperties['encoding']) && $elementProperties['encoding'] == 'base64') {
                $property = base64_decode($property);
            }
            
            $this->$elementName = $property;
        }
    }
    
    public function &__get($name)
    {
        $this->_getElementProperties($name);
    
        return $this->_elements[$name];
    }
    
    public function __set($name, $value)
    {
        [$nameSpace, $properties] = $this->_getElementProperties($name);
        
        if ($properties['type'] == 'datetime' && !$value instanceof DateTime) {
            throw new InvalidArgumentException("value for $name must be an instance of DateTime");
        }
        
        if (!array_key_exists($name, $this->_elements) || $this->_elements[$name] != $value) {
            $this->_elements[$name] = $value;
            
            $this->_isDirty = true;
        }
    }
}