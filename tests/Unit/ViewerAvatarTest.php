<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Which picture a viewer shows: their own, else their Twitch one, unless they removed it. */
final class ViewerAvatarTest extends TestCase
{
    public function testTheirOwnPictureComesFirst(): void
    {
        $url = Avatars::viewerUrl([
            'avatar_path' => 'media/avatars/v7-0123456789ab.webp', 'avatar_updated_at' => '2026-12-15 10:00:00',
            'avatar_url'  => 'https://static-cdn.jtvnw.net/x.png',
        ]);

        self::assertNotNull($url);
        self::assertStringContainsString('media/avatars/v7-0123456789ab.webp?v=', $url);
    }

    public function testTheTwitchPictureShowsUntilTheyChoose(): void
    {
        self::assertSame('https://static-cdn.jtvnw.net/x.png', Avatars::viewerUrl([
            'avatar_path' => null, 'avatar_updated_at' => null, 'avatar_url' => 'https://static-cdn.jtvnw.net/x.png',
        ]));
    }

    public function testARemovedPictureShowsNone(): void
    {
        self::assertNull(Avatars::viewerUrl([
            'avatar_path' => null, 'avatar_updated_at' => '2026-12-15 10:00:00', 'avatar_url' => 'https://static-cdn.jtvnw.net/x.png',
        ]));
    }

    public function testAnUnsafeTwitchAddressIsIgnored(): void
    {
        self::assertNull(Avatars::viewerUrl(['avatar_url' => 'javascript:alert(1)']));
        self::assertNull(Avatars::viewerUrl(null));
    }
}
