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
        return [
            'AirSyncBase BodyPartPreference' => [17, 'BodyPartPreference', 0x19],
        ];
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
