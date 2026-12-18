<?php
/**
 * Syncroton
 *
 * @package     Syncroton
 * @subpackage  Tests
 * @license     http://www.tine20.org/licenses/lgpl.html LGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * tests of the MeetingResponse request (SendResponse of 16.0, InstanceId) and the InstanceId of its result
 *
 * @package     Syncroton
 * @subpackage  Tests
 */
class Syncroton_Model_MeetingResponseTests extends Syncroton_Model_ATestCase
{
    protected function _request(string $children): Syncroton_Model_MeetingResponse
    {
        return new Syncroton_Model_MeetingResponse(new SimpleXMLElement('
            <Request xmlns="uri:MeetingResponse" xmlns:AirSyncBase="uri:AirSyncBase">
                <UserResponse>1</UserResponse>
                <CollectionId>17</CollectionId>
                <RequestId>f0c79775b6b44be446f91187e24566aa1c5d06ab</RequestId>
                ' . $children . '
            </Request>
        '));
    }

    /**
     * 16.0 / 16.1: SendResponse with a body and the proposed time of the attendee (Compact DateTime)
     */
    public function testSendResponse()
    {
        $request = $this->_request('
            <InstanceId>2026-12-18T09:00:00.000Z</InstanceId>
            <SendResponse>
                <AirSyncBase:Body>
                    <AirSyncBase:Type>1</AirSyncBase:Type>
                    <AirSyncBase:Data>Can we meet an hour later?</AirSyncBase:Data>
                </AirSyncBase:Body>
                <ProposedStartTime>20261218T100000Z</ProposedStartTime>
                <ProposedEndTime>20261218T110000Z</ProposedEndTime>
            </SendResponse>
        ');

        $this->assertSame(Syncroton_Model_MeetingResponse::RESPONSE_ACCEPTED, $request->userResponse);
        $this->assertEquals(new DateTime('2026-12-18 09:00:00', new DateTimeZone('UTC')), $request->instanceId);
        $this->assertInstanceOf('Syncroton_Model_MeetingResponseSendResponse', $request->sendResponse);
        $this->assertInstanceOf('Syncroton_Model_EmailBody', $request->sendResponse->body);
        $this->assertSame('Can we meet an hour later?', $request->sendResponse->body->data);
        $this->assertEquals(new DateTime('2026-12-18 10:00:00', new DateTimeZone('UTC')), $request->sendResponse->proposedStartTime);
        $this->assertEquals(new DateTime('2026-12-18 11:00:00', new DateTimeZone('UTC')), $request->sendResponse->proposedEndTime);
    }

    /**
     * an empty SendResponse: a mail without body; no SendResponse: no mail
     */
    public function testSendResponseEmptyOrMissing()
    {
        $empty = $this->_request('<SendResponse/>');
        $this->assertInstanceOf('Syncroton_Model_MeetingResponseSendResponse', $empty->sendResponse);
        $this->assertNull($empty->sendResponse->body);

        $missing = $this->_request('');
        $this->assertNull($missing->sendResponse);
    }

    /**
     * the result has the InstanceId (dateTime with separators) only in 16.0 and later
     */
    public function testResultInstanceId()
    {
        $request = $this->_request('<InstanceId>2026-12-18T09:00:00.000Z</InstanceId>');

        foreach (['14.1' => null, '16.0' => '2026-12-18T09:00:00.000Z', '16.1' => '2026-12-18T09:00:00.000Z'] as $version => $expected) {
            $this->_testDevice->acsversion = $version;

            $command = (new ReflectionClass('Syncroton_Command_MeetingResponse'))->newInstanceWithoutConstructor();
            $imp = new DOMImplementation();
            $dtd = $imp->createDocumentType('AirSync', "-//AIRSYNC//DTD AirSync//EN", "http://www.microsoft.com/");
            foreach ([
                '_outputDom' => $imp->createDocument('uri:MeetingResponse', 'MeetingResponse', $dtd),
                '_device'    => $this->_testDevice,
                '_results'   => [['calendarId' => 'event-1', 'request' => $request, 'status' => 1]],
            ] as $property => $value) {
                $reflectionProperty = new ReflectionProperty($command, $property);
                $reflectionProperty->setAccessible(true);
                $reflectionProperty->setValue($command, $value);
            }

            $xpath = new DOMXPath($command->getResponse());
            $xpath->registerNamespace('MeetingResponse', 'uri:MeetingResponse');
            $nodes = $xpath->query('//MeetingResponse:Result/MeetingResponse:InstanceId');

            $this->assertSame($expected, $nodes->length ? $nodes->item(0)->nodeValue : null, $version);
            $this->assertSame(1, $xpath->query('//MeetingResponse:Result/MeetingResponse:CalendarId')->length, $version);
        }
    }
}
