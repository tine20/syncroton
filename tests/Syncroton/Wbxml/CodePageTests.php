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
 * tests of the tokens of the WBXML code pages against [MS-ASWBXML] 2.1.2.1
 *
 * @package     Syncroton
 * @subpackage  Tests
 */
class Syncroton_Wbxml_CodePageTests extends \PHPUnit\Framework\TestCase
{
    /**
     * tokens as the spec lists them: code page => [tag => token]
     */
    public static function tokenProvider(): array
    {
        $tokens = [
            'AirSyncBase BodyPartPreference' => [17, 'BodyPartPreference', 0x19],
            // protocol version 16.0 / 16.1
            'Calendar ClientUid'                => [4, 'ClientUid', 0x3c],
            'MeetingResponse ProposedStartTime' => [8, 'ProposedStartTime', 0x10],
            'MeetingResponse ProposedEndTime'   => [8, 'ProposedEndTime', 0x11],
            'MeetingResponse SendResponse'      => [8, 'SendResponse', 0x12],
            'Email2 IsDraft'                    => [22, 'IsDraft', 0x15],
            'Email2 Bcc'                        => [22, 'Bcc', 0x16],
            'Email2 Send'                       => [22, 'Send', 0x17],
        ];

        $airSyncBase = [
            'Add' => 0x1c, 'Delete' => 0x1d, 'ClientId' => 0x1e, 'Content' => 0x1f, 'Location' => 0x20,
            'Annotation' => 0x21, 'Street' => 0x22, 'City' => 0x23, 'State' => 0x24, 'Country' => 0x25,
            'PostalCode' => 0x26, 'Latitude' => 0x27, 'Longitude' => 0x28, 'Accuracy' => 0x29, 'Altitude' => 0x2a,
            'AltitudeAccuracy' => 0x2b, 'LocationUri' => 0x2c, 'InstanceId' => 0x2d,
        ];
        foreach ($airSyncBase as $tag => $token) {
            $tokens["AirSyncBase $tag"] = [17, $tag, $token];
        }

        $find = [
            'Find' => 0x05, 'SearchId' => 0x06, 'ExecuteSearch' => 0x07, 'MailBoxSearchCriterion' => 0x08,
            'Query' => 0x09, 'Status' => 0x0a, 'FreeText' => 0x0b, 'Options' => 0x0c, 'Range' => 0x0d,
            'DeepTraversal' => 0x0e, 'Response' => 0x11, 'Result' => 0x12, 'Properties' => 0x13, 'Preview' => 0x14,
            'HasAttachments' => 0x15, 'Total' => 0x16, 'DisplayCc' => 0x17, 'DisplayBcc' => 0x18,
            'GalSearchCriterion' => 0x19, 'MaxPictures' => 0x20, 'MaxSize' => 0x21, 'Picture' => 0x22,
        ];
        foreach ($find as $tag => $token) {
            $tokens["Find $tag"] = [25, $tag, $token];
        }

        return $tokens;
    }

    /**
     * the namespace of a code page maps to its number (the encoder switches the code page by the namespace)
     */
    public function testFindCodePage(): void
    {
        $this->assertSame(25, Syncroton_Wbxml_Dtd_ActiveSync::CODEPAGE_FIND);
        $this->assertSame('uri:Find', (new Syncroton_Wbxml_Dtd_ActiveSync())->switchCodePage(25)->getNameSpace());
    }

    /**
     * a Sync request of protocol version 16.0 with the new elements survives encoding and decoding
     */
    public function testEncodeDecode160(): void
    {
        $xml = '<?xml version="1.0" encoding="utf-8"?>
            <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
            <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Calendar="uri:Calendar">
                <Collections><Collection><SyncKey>3</SyncKey><CollectionId>calendar</CollectionId><Commands>
                    <Change>
                        <ServerId>abc</ServerId>
                        <AirSyncBase:InstanceId>20261218T090000Z</AirSyncBase:InstanceId>
                        <ApplicationData>
                            <Calendar:ClientUid>client-uid-1</Calendar:ClientUid>
                            <AirSyncBase:Location>
                                <AirSyncBase:DisplayName>Metaways</AirSyncBase:DisplayName>
                                <AirSyncBase:City>Hamburg</AirSyncBase:City>
                                <AirSyncBase:Latitude>53.5511</AirSyncBase:Latitude>
                                <AirSyncBase:Longitude>-9.993682</AirSyncBase:Longitude>
                                <AirSyncBase:LocationUri>geo:53.5511,-9.993682</AirSyncBase:LocationUri>
                            </AirSyncBase:Location>
                        </ApplicationData>
                    </Change>
                </Commands></Collection></Collections>
            </Sync>';

        $doc = new DOMDocument();
        $doc->loadXML($xml);

        $stream = fopen('php://temp', 'r+');
        (new Syncroton_Wbxml_Encoder($stream, 'UTF-8', 3))->encode($doc);
        rewind($stream);
        $decoded = (new Syncroton_Wbxml_Decoder($stream))->decode();

        $change = simplexml_import_dom($decoded)->Collections->Collection->Commands->Change;
        $this->assertSame('20261218T090000Z', (string) $change->children('uri:AirSyncBase')->InstanceId);
        $this->assertSame('client-uid-1', (string) $change->ApplicationData->children('uri:Calendar')->ClientUid);
        $location = $change->ApplicationData->children('uri:AirSyncBase')->Location;
        $this->assertSame('Metaways', (string) $location->DisplayName);
        $this->assertSame('Hamburg', (string) $location->City);
        $this->assertSame('-9.993682', (string) $location->Longitude);
        $this->assertSame('geo:53.5511,-9.993682', (string) $location->LocationUri);
    }

    /**
     * @dataProvider tokenProvider
     */
    public function testToken(int $codePage, string $tag, int $token): void
    {
        $dtd = new Syncroton_Wbxml_Dtd_ActiveSync();
        $page = $dtd->switchCodePage($codePage);

        $this->assertSame($token, $page->getIdentity($tag), "token of $tag");
        $this->assertSame($tag, $page->getTag($token), "tag of token $token");
    }
}
