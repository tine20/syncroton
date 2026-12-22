<?php
/**
 * Syncroton
 *
 * @package     Syncroton
 * @subpackage  Tests
 * @license     http://www.tine20.org/licenses/lgpl.html LGPL Version 3
 * @copyright   Copyright (c) 2009-2022 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 */

/**
 * class to test <...>
 *
 * @package     Syncroton
 * @subpackage  Tests
 */
class Syncroton_Model_EventTests extends Syncroton_Model_ATestCase
{
    /**
     * @var array test objects
     */
    protected $objects = array();
    
    protected $_testXMLInput = '<!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
        <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Calendar="uri:Calendar">
            <Collections>
                <Collection>
                    <Class>Calendar</Class>
                    <SyncKey>9</SyncKey>
                    <CollectionId>41</CollectionId>
                    <DeletesAsMoves/>
                    <GetChanges/>
                    <WindowSize>50</WindowSize>
                    <Options><FilterType>5</FilterType></Options>
                    <Commands>
                        <Change>
                            <ServerId>6de7cb687964dc6eea109cd81750177979362217</ServerId>
                            <ApplicationData>
                                <Calendar:Timezone>xP///wAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAoAAAAFAAMAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAMAAAAFAAIAAAAAAAAAxP///w==</Calendar:Timezone>
                                <Calendar:AllDayEvent>0</Calendar:AllDayEvent>
                                <Calendar:BusyStatus>2</Calendar:BusyStatus>
                                <Calendar:DtStamp>20101125T150537Z</Calendar:DtStamp>
                                <Calendar:EndTime>20101123T160000Z</Calendar:EndTime>
                                <Calendar:Sensitivity>0</Calendar:Sensitivity>
                                <Calendar:Subject>Repeat</Calendar:Subject>
                                <Calendar:StartTime>20101123T130000Z</Calendar:StartTime>
                                <Calendar:UID>6de7cb687964dc6eea109cd81750177979362217</Calendar:UID>
                                <Calendar:MeetingStatus>1</Calendar:MeetingStatus>
                                <Calendar:Attendees>
                                    <Calendar:Attendee><Calendar:Name>Lars Kneschke</Calendar:Name><Calendar:Email>lars@kneschke.de</Calendar:Email></Calendar:Attendee>
                                </Calendar:Attendees>
                                <Calendar:Recurrence>
                                    <Calendar:Type>0</Calendar:Type>
                                    <Calendar:Interval>1</Calendar:Interval>
                                    <Calendar:Until>20101128T225959Z</Calendar:Until>
                                </Calendar:Recurrence>
                                <Calendar:Exceptions>
                                    <Calendar:Exception>
                                        <Calendar:Deleted>0</Calendar:Deleted>
                                        <Calendar:ExceptionStartTime>20101125T130000Z</Calendar:ExceptionStartTime>
                                        <Calendar:StartTime>20101125T140000Z</Calendar:StartTime>
                                        <Calendar:EndTime>20101125T170000Z</Calendar:EndTime>
                                        <Calendar:Subject>Repeat mal anders</Calendar:Subject>
                                        <Calendar:BusyStatus>2</Calendar:BusyStatus>
                                        <Calendar:AllDayEvent>0</Calendar:AllDayEvent>
                                    </Calendar:Exception>
                                    <Calendar:Exception>
                                        <Calendar:Deleted>1</Calendar:Deleted>
                                        <Calendar:ExceptionStartTime>20101124T130000Z</Calendar:ExceptionStartTime>
                                    </Calendar:Exception>
                                </Calendar:Exceptions>
                                <Calendar:Reminder>15</Calendar:Reminder>
                                <AirSyncBase:Body>
                                    <AirSyncBase:Data>lars</AirSyncBase:Data>
                                    <AirSyncBase:Type>1</AirSyncBase:Type>
                                </AirSyncBase:Body>
                            </ApplicationData>
                        </Change>
                    </Commands>
                </Collection>
            </Collections>
        </Sync>';

    
    /**
     * test add contact
     */
    public function testParseSimpleXMLElement()
    {
        $xml = new SimpleXMLElement($this->_testXMLInput);
        $event = new Syncroton_Model_Event($xml->Collections->Collection->Commands->Change->ApplicationData);
        $event->copyFieldsFromParent();
        
        #foreach ($event as $key => $value) {echo "$key: "; var_dump($value);} 
        
        $this->assertEquals(15, count($event));
        $this->assertEquals(0,  $event->allDayEvent); 
        $this->assertEquals(2,  $event->busyStatus);
        $this->assertEquals(0,  $event->sensitivity);
        $this->assertEquals(1,  $event->meetingStatus);
        $this->assertEquals(1,  count($event->attendees));
        $this->assertTrue(is_array($event->exceptions));
        $this->assertEquals(2,  count($event->exceptions), 'exceptions mismatch');
        $this->assertEquals(0,  $event->exceptions[0]->sensitivity, 'sensitivity of exception mismatch');
        $this->assertEquals(15, $event->reminder);
        $this->assertEquals('Repeat', $event->subject);
        $this->assertEquals('20101125T150537Z', $event->dtStamp->format("Ymd\THis\Z"));
        $this->assertEquals('20101123T160000Z', $event->endTime->format("Ymd\THis\Z"));
        $this->assertEquals('20101123T130000Z', $event->startTime->format("Ymd\THis\Z"));
        $this->assertEquals('20101128T225959Z', $event->recurrence->until->format("Ymd\THis\Z"));
        $this->assertEquals('6de7cb687964dc6eea109cd81750177979362217', $event->uID);
    }
    
    /**
     * test xml generation for IPhone
     * 
     * birthday must have 12 hours added
     */
    public function testAppendXmlData()
    {
        $imp                   = new DOMImplementation();
        
        $dtd                   = $imp->createDocumentType('AirSync', "-//AIRSYNC//DTD AirSync//EN", "http://www.microsoft.com/");
        $testDoc               = $imp->createDocument('uri:AirSync', 'Sync', $dtd);
        $testDoc->formatOutput = true;
        $testDoc->encoding     = 'utf-8';
        
        $appData    = $testDoc->documentElement->appendChild($testDoc->createElementNS('uri:AirSync', 'ApplicationData'));
        $xml = new SimpleXMLElement($this->_testXMLInput);
        $event = new Syncroton_Model_Event($xml->Collections->Collection->Commands->Change->ApplicationData);
        $event->body = new Syncroton_Model_EmailBody(array('data' => 'lars', 'type' => Syncroton_Model_EmailBody::TYPE_PLAINTEXT));
        
        $event->appendXML($appData, $this->_testDevice);
        
        #echo $testDoc->saveXML();
        
        $xpath = new DomXPath($testDoc);
        $xpath->registerNamespace('AirSync', 'uri:AirSync');
        $xpath->registerNamespace('AirSyncBase', 'uri:AirSyncBase');
        $xpath->registerNamespace('Calendar', 'uri:Calendar');
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/Calendar:Subject');
        $this->assertEquals(1, $nodes->length, $testDoc->saveXML());
        $this->assertEquals('Repeat', $nodes->item(0)->nodeValue, $testDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/Calendar:Recurrence/Calendar:Until');
        $this->assertEquals(1, $nodes->length, $testDoc->saveXML());
        $this->assertEquals('20101128T225959Z', $nodes->item(0)->nodeValue, $testDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/Calendar:Exceptions/Calendar:Exception/Calendar:ExceptionStartTime');
        $this->assertEquals(2, $nodes->length, $testDoc->saveXML());
        $this->assertEquals('20101125T130000Z', $nodes->item(0)->nodeValue, $testDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/Calendar:Exceptions/Calendar:Exception/Calendar:AllDayEvent');
        $this->assertEquals(0, $nodes->length, $testDoc->saveXML());

        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/Calendar:Exceptions/Calendar:Exception/Calendar:BusyStatus');
        $this->assertEquals(0, $nodes->length, $testDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/AirSyncBase:Body');
        $this->assertEquals(1, $nodes->length, $testDoc->saveXML());
        
        // try to encode XML until we have wbxml tests
        $outputStream = fopen("php://temp", 'r+');
        $encoder = new Syncroton_Wbxml_Encoder($outputStream, 'UTF-8', 3);
        $encoder->encode($testDoc);
    }

    /**
     * calendar:Location is a string up to 14.1 - 16.0 has airsyncbase:Location instead
     */
    public function testAppendXmlLocationSupportedUntil141()
    {
        foreach (['14.1' => 1, '16.0' => 0, '16.1' => 0] as $version => $expected) {
            $imp     = new DOMImplementation();
            $dtd     = $imp->createDocumentType('AirSync', "-//AIRSYNC//DTD AirSync//EN", "http://www.microsoft.com/");
            $testDoc = $imp->createDocument('uri:AirSync', 'Sync', $dtd);
            $appData = $testDoc->documentElement->appendChild($testDoc->createElementNS('uri:AirSync', 'ApplicationData'));

            $event = new Syncroton_Model_Event(array(
                'subject'    => 'location test',
                'location'   => 'Hamburg',
                'startTime'  => new DateTime('2026-12-18 10:00:00', new DateTimeZone('UTC')),
                'endTime'    => new DateTime('2026-12-18 11:00:00', new DateTimeZone('UTC')),
                'exceptions' => array(new Syncroton_Model_EventException(array(
                    'exceptionStartTime' => new DateTime('2026-12-25 10:00:00', new DateTimeZone('UTC')),
                    'location'           => 'Berlin',
                ))),
            ));

            $this->_testDevice->acsversion = $version;
            $event->appendXML($appData, $this->_testDevice);

            $xpath = new DomXPath($testDoc);
            $xpath->registerNamespace('AirSync', 'uri:AirSync');
            $xpath->registerNamespace('Calendar', 'uri:Calendar');

            $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/Calendar:Location');
            $this->assertEquals($expected, $nodes->length, $version . ': ' . $testDoc->saveXML());
            $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/Calendar:Exceptions/Calendar:Exception/Calendar:Location');
            $this->assertEquals($expected, $nodes->length, $version . ': ' . $testDoc->saveXML());
            $nodes = $xpath->query('//AirSync:Sync/AirSync:ApplicationData/Calendar:Subject');
            $this->assertEquals(1, $nodes->length, $version . ': ' . $testDoc->saveXML());
        }
    }

    /**
     * appends the event to an ApplicationData element for a device with the protocol version
     */
    protected function _appendEvent(Syncroton_Model_Event $event, string $version): DOMXPath
    {
        $imp     = new DOMImplementation();
        $dtd     = $imp->createDocumentType('AirSync', "-//AIRSYNC//DTD AirSync//EN", "http://www.microsoft.com/");
        $testDoc = $imp->createDocument('uri:AirSync', 'Sync', $dtd);
        $appData = $testDoc->documentElement->appendChild($testDoc->createElementNS('uri:AirSync', 'ApplicationData'));

        $this->_testDevice->acsversion = $version;
        $event->appendXML($appData, $this->_testDevice);

        $xpath = new DOMXPath($testDoc);
        $xpath->registerNamespace('AirSync', 'uri:AirSync');
        $xpath->registerNamespace('AirSyncBase', 'uri:AirSyncBase');
        $xpath->registerNamespace('Calendar', 'uri:Calendar');

        return $xpath;
    }

    /**
     * text of the first node of the query, null if there is none
     */
    protected function _queryText(DOMXPath $xpath, string $query): ?string
    {
        $nodes = $xpath->query($query);

        return $nodes->length > 0 ? $nodes->item(0)->nodeValue : null;
    }

    /**
     * 16.0: airsyncbase:Location with its children (doubles without exponent), no calendar:Location
     */
    public function testAppendXmlStructuredLocation160()
    {
        $event = new Syncroton_Model_Event(array(
            'subject'             => 'structured location',
            'location'            => 'Metaways, Hamburg',
            'airSyncBaseLocation' => new Syncroton_Model_Location(array(
                'displayName' => 'Metaways',
                'street'      => 'Pickhuben 2',
                'city'        => 'Hamburg',
                'country'     => 'Germany',
                'latitude'    => 53.5444,
                'longitude'   => -0.00001,
                'locationUri' => 'geo:53.5444,-0.00001',
            )),
            'startTime'           => new DateTime('2026-12-18 10:00:00', new DateTimeZone('UTC')),
            'endTime'             => new DateTime('2026-12-18 11:00:00', new DateTimeZone('UTC')),
        ));

        $xpath = $this->_appendEvent($event, '16.0');
        $location = '//AirSync:ApplicationData/AirSyncBase:Location';

        $this->assertNull($this->_queryText($xpath, '//AirSync:ApplicationData/Calendar:Location'));
        $this->assertSame('Metaways', $this->_queryText($xpath, "$location/AirSyncBase:DisplayName"));
        $this->assertSame('Pickhuben 2', $this->_queryText($xpath, "$location/AirSyncBase:Street"));
        $this->assertSame('53.5444', $this->_queryText($xpath, "$location/AirSyncBase:Latitude"));
        $this->assertSame('-0.00001', $this->_queryText($xpath, "$location/AirSyncBase:Longitude"));
        $this->assertSame('geo:53.5444,-0.00001', $this->_queryText($xpath, "$location/AirSyncBase:LocationUri"));
        $this->assertNull($this->_queryText($xpath, "$location/AirSyncBase:Altitude"));

        // 14.1: the text of calendar:Location, no airsyncbase:Location
        $xpath = $this->_appendEvent($event, '14.1');
        $this->assertSame('Metaways, Hamburg', $this->_queryText($xpath, '//AirSync:ApplicationData/Calendar:Location'));
        $this->assertNull($this->_queryText($xpath, $location));
    }

    /**
     * a backend that sets only one of the two location elements: the other version gets it too
     */
    public function testAppendXmlLocationFallbacks()
    {
        $textOnly = new Syncroton_Model_Event(array('subject' => 'text only', 'location' => 'Room 1'));
        $xpath = $this->_appendEvent($textOnly, '16.1');
        $this->assertSame('Room 1', $this->_queryText($xpath, '//AirSync:ApplicationData/AirSyncBase:Location/AirSyncBase:DisplayName'));
        $this->assertNull($this->_queryText($xpath, '//AirSync:ApplicationData/AirSyncBase:Location/AirSyncBase:Latitude'));

        $structuredOnly = new Syncroton_Model_Event(array(
            'subject'             => 'structured only',
            'airSyncBaseLocation' => new Syncroton_Model_Location(array('displayName' => 'Room 2', 'latitude' => 1.5)),
        ));
        $xpath = $this->_appendEvent($structuredOnly, '14.1');
        $this->assertSame('Room 2', $this->_queryText($xpath, '//AirSync:ApplicationData/Calendar:Location'));

        // the fallbacks don't change the event
        $this->assertNull($textOnly->airSyncBaseLocation);
        $this->assertNull($structuredOnly->location);
    }

    /**
     * 16.0 request: airsyncbase:Location (also the text in location), ClientUid; an empty Location removes it
     */
    public function testParseStructuredLocation160()
    {
        $xml = new SimpleXMLElement('
            <ApplicationData xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Calendar="uri:Calendar">
                <Calendar:Subject>structured location</Calendar:Subject>
                <Calendar:ClientUid>client-uid-1</Calendar:ClientUid>
                <AirSyncBase:Location>
                    <AirSyncBase:DisplayName>Metaways</AirSyncBase:DisplayName>
                    <AirSyncBase:City>Hamburg</AirSyncBase:City>
                    <AirSyncBase:Latitude>53.5444</AirSyncBase:Latitude>
                    <AirSyncBase:Longitude>9.9926</AirSyncBase:Longitude>
                    <AirSyncBase:Accuracy>65</AirSyncBase:Accuracy>
                </AirSyncBase:Location>
            </ApplicationData>
        ');

        $event = new Syncroton_Model_Event($xml);

        $this->assertSame('client-uid-1', $event->clientUid);
        $this->assertInstanceOf('Syncroton_Model_Location', $event->airSyncBaseLocation);
        $this->assertSame('Metaways', $event->airSyncBaseLocation->displayName);
        $this->assertSame('Hamburg', $event->airSyncBaseLocation->city);
        $this->assertSame(53.5444, $event->airSyncBaseLocation->latitude);
        $this->assertSame(9.9926, $event->airSyncBaseLocation->longitude);
        $this->assertSame(65.0, $event->airSyncBaseLocation->accuracy);
        $this->assertSame('Metaways', $event->location, 'the text of the location');

        $removed = new Syncroton_Model_Event(new SimpleXMLElement('
            <ApplicationData xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Calendar="uri:Calendar">
                <AirSyncBase:Location/>
            </ApplicationData>
        '));
        $this->assertInstanceOf('Syncroton_Model_Location', $removed->airSyncBaseLocation);
        $this->assertSame('', $removed->location, 'an empty Location removes the location');

        // 14.1 request: calendar:Location stays the text, no structured location
        $text = new Syncroton_Model_Event(new SimpleXMLElement('
            <ApplicationData xmlns="uri:AirSync" xmlns:Calendar="uri:Calendar">
                <Calendar:Location>Room 1</Calendar:Location>
            </ApplicationData>
        '));
        $this->assertSame('Room 1', $text->location);
        $this->assertNull($text->airSyncBaseLocation);
    }

    /**
     * an empty Reminder element is an item without reminder (16.0, [MS-ASCAL] 2.2.2.38) - not a reminder at the start
     */
    public function testParseEmptyReminder()
    {
        $event = new Syncroton_Model_Event(new SimpleXMLElement('
            <ApplicationData xmlns="uri:AirSync" xmlns:Calendar="uri:Calendar">
                <Calendar:Reminder/>
                <Calendar:Exceptions>
                    <Calendar:Exception>
                        <Calendar:Reminder>0</Calendar:Reminder>
                    </Calendar:Exception>
                    <Calendar:Exception>
                        <Calendar:Reminder></Calendar:Reminder>
                    </Calendar:Exception>
                </Calendar:Exceptions>
            </ApplicationData>
        '));

        $this->assertSame('', $event->reminder);
        $this->assertSame(0, $event->exceptions[0]->reminder, 'a reminder at the start of the occurrence');
        $this->assertSame('', $event->exceptions[1]->reminder);

        $reminder = new Syncroton_Model_Event(new SimpleXMLElement('
            <ApplicationData xmlns="uri:AirSync" xmlns:Calendar="uri:Calendar">
                <Calendar:Reminder>15</Calendar:Reminder>
            </ApplicationData>
        '));
        $this->assertSame(15, $reminder->reminder);
    }

    /**
     * exceptions: InstanceId in 16.0 (from exceptionStartTime), ExceptionStartTime up to 14.1
     */
    public function testExceptionInstanceId()
    {
        $event = new Syncroton_Model_Event(array(
            'subject'    => 'series',
            'startTime'  => new DateTime('2026-12-18 10:00:00', new DateTimeZone('UTC')),
            'endTime'    => new DateTime('2026-12-18 11:00:00', new DateTimeZone('UTC')),
            'exceptions' => array(new Syncroton_Model_EventException(array(
                'exceptionStartTime' => new DateTime('2026-12-25 10:00:00', new DateTimeZone('UTC')),
                'deleted'            => 1,
            ))),
        ));
        $exception = '//AirSync:ApplicationData/Calendar:Exceptions/Calendar:Exception';

        $xpath = $this->_appendEvent($event, '16.0');
        $this->assertSame('20261225T100000Z', $this->_queryText($xpath, "$exception/AirSyncBase:InstanceId"));
        $this->assertNull($this->_queryText($xpath, "$exception/Calendar:ExceptionStartTime"));
        $this->assertSame('1', $this->_queryText($xpath, "$exception/Calendar:Deleted"));

        $xpath = $this->_appendEvent($event, '14.1');
        $this->assertSame('20261225T100000Z', $this->_queryText($xpath, "$exception/Calendar:ExceptionStartTime"));
        $this->assertNull($this->_queryText($xpath, "$exception/AirSyncBase:InstanceId"));

        // 16.0 request: the InstanceId is the exceptionStartTime for the backend
        $parsed = new Syncroton_Model_EventException(new SimpleXMLElement('
            <Exception xmlns="uri:Calendar" xmlns:AirSyncBase="uri:AirSyncBase">
                <AirSyncBase:InstanceId>20261225T100000Z</AirSyncBase:InstanceId>
                <Subject>moved</Subject>
            </Exception>
        '));
        $this->assertEquals(new DateTime('2026-12-25 10:00:00', new DateTimeZone('UTC')), $parsed->instanceId);
        $this->assertEquals(new DateTime('2026-12-25 10:00:00', new DateTimeZone('UTC')), $parsed->exceptionStartTime);
        $this->assertSame('moved', $parsed->subject);
    }
    /**
     * 16.0: the attachments of the event and of its exceptions ([MS-ASAIRS] 2.2.2.8, [MS-ASCAL] 2.2.2.21) - not up
     * to 14.1
     */
    public function testAppendXmlAttachments160()
    {
        $event = new Syncroton_Model_Event(array(
            'subject'     => 'with attachments',
            'startTime'   => new DateTime('2026-12-18 10:00:00', new DateTimeZone('UTC')),
            'endTime'     => new DateTime('2026-12-18 11:00:00', new DateTimeZone('UTC')),
            'attachments' => array(new Syncroton_Model_EmailAttachment(array(
                'displayName'       => 'agenda.pdf',
                'fileReference'     => 'event-1:att-1',
                'method'            => 1,
                'estimatedDataSize' => 1234,
            ))),
            'exceptions'  => array(new Syncroton_Model_EventException(array(
                'exceptionStartTime' => new DateTime('2026-12-25 10:00:00', new DateTimeZone('UTC')),
                'subject'            => 'moved',
                'attachments'        => array(new Syncroton_Model_EmailAttachment(array(
                    'displayName'       => 'minutes.txt',
                    'fileReference'     => 'exception-1:att-2',
                    'method'            => 1,
                    'estimatedDataSize' => 10,
                ))),
            ))),
        ));
        $attachment = '//AirSync:ApplicationData/AirSyncBase:Attachments/AirSyncBase:Attachment';
        $exceptionAttachment = '//AirSync:ApplicationData/Calendar:Exceptions/Calendar:Exception'
            . '/AirSyncBase:Attachments/AirSyncBase:Attachment';

        $xpath = $this->_appendEvent($event, '16.0');
        $this->assertSame('agenda.pdf', $this->_queryText($xpath, "$attachment/AirSyncBase:DisplayName"));
        $this->assertSame('event-1:att-1', $this->_queryText($xpath, "$attachment/AirSyncBase:FileReference"));
        $this->assertSame('1', $this->_queryText($xpath, "$attachment/AirSyncBase:Method"));
        $this->assertSame('1234', $this->_queryText($xpath, "$attachment/AirSyncBase:EstimatedDataSize"));
        $this->assertSame(1, $xpath->query($attachment)->length, 'the attachment of the exception is not the event\'s');
        $this->assertSame('exception-1:att-2', $this->_queryText($xpath, "$exceptionAttachment/AirSyncBase:FileReference"));

        $xpath = $this->_appendEvent($event, '14.1');
        $this->assertSame(0, $xpath->query('//AirSyncBase:Attachments')->length);
    }

    /**
     * 16.0 request: the client adds / removes attachments of the event or of an occurrence with Add / Delete
     * ([MS-ASAIRS] 2.2.2.2, 2.2.2.21), it sends no Attachment elements
     */
    public function testParseAttachmentChanges160()
    {
        $event = new Syncroton_Model_Event(new SimpleXMLElement('
            <ApplicationData xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Calendar="uri:Calendar">
                <Calendar:Subject>with attachments</Calendar:Subject>
                <AirSyncBase:Attachments>
                    <AirSyncBase:Add>
                        <AirSyncBase:ClientId>client-att-1</AirSyncBase:ClientId>
                        <AirSyncBase:DisplayName>agenda.txt</AirSyncBase:DisplayName>
                        <AirSyncBase:Method>1</AirSyncBase:Method>
                        <AirSyncBase:ContentType>text/plain</AirSyncBase:ContentType>
                        <AirSyncBase:Content>the agenda</AirSyncBase:Content>
                    </AirSyncBase:Add>
                    <AirSyncBase:Delete>
                        <AirSyncBase:FileReference>event-1:att-1</AirSyncBase:FileReference>
                    </AirSyncBase:Delete>
                </AirSyncBase:Attachments>
            </ApplicationData>
        '));

        $this->assertSame('with attachments', $event->subject);
        $this->assertNull($event->attachments, 'a request has no attachments, only Add / Delete');
        $this->assertCount(1, $event->attachmentsAdd);
        $this->assertInstanceOf('Syncroton_Model_EmailAttachmentAdd', $event->attachmentsAdd[0]);
        $this->assertSame('client-att-1', $event->attachmentsAdd[0]->clientId);
        $this->assertSame('agenda.txt', $event->attachmentsAdd[0]->displayName);
        $this->assertSame('text/plain', $event->attachmentsAdd[0]->contentType);
        $this->assertSame('the agenda', $event->attachmentsAdd[0]->content);
        $this->assertSame(array('event-1:att-1'), $event->attachmentsDelete);

        // the change of an occurrence (Change with InstanceId) and an exception of the Add of a series
        $exception = new Syncroton_Model_EventException(new SimpleXMLElement('
            <Exception xmlns="uri:Calendar" xmlns:AirSyncBase="uri:AirSyncBase">
                <AirSyncBase:InstanceId>20261225T100000Z</AirSyncBase:InstanceId>
                <AirSyncBase:Attachments>
                    <AirSyncBase:Delete>
                        <AirSyncBase:FileReference>event-1:att-1</AirSyncBase:FileReference>
                    </AirSyncBase:Delete>
                </AirSyncBase:Attachments>
            </Exception>
        '));
        $this->assertNull($exception->attachmentsAdd);
        $this->assertSame(array('event-1:att-1'), $exception->attachmentsDelete);

        // without Attachments: nothing changes
        $unchanged = new Syncroton_Model_Event(new SimpleXMLElement('
            <ApplicationData xmlns="uri:AirSync" xmlns:Calendar="uri:Calendar">
                <Calendar:Subject>unchanged</Calendar:Subject>
            </ApplicationData>
        '));
        $this->assertNull($unchanged->attachmentsAdd);
        $this->assertNull($unchanged->attachmentsDelete);
    }
}
