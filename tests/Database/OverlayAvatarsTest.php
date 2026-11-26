<?php
declare(strict_types=1);

/**
 * Chatters' pictures for the chat overlay: answered from the day-long
 * cache, only to an enabled overlay of a type that shows avatars, with
 * ids that are not Twitch ids left out.
 */
final class OverlayAvatarsTest extends DatabaseTestCase
{
    private static function keyOf(array $overlay): string
    {
        return substr((string) $overlay['link'], strpos((string) $overlay['link'], '#') + 1);
    }

    public function testCachedPicturesAreAnsweredToAChatOverlay(): void
    {
        $user  = $this->createUser('phpunit_avatars');
        $chat  = Overlays::find(Overlays::create($user, 'chat'), $user);
        $alert = Overlays::find(Overlays::create($user, 'alert'), $user);

        $this->pdo->exec("INSERT INTO twitch_avatars (twitch_user_id, url) VALUES ('990001', 'https://static-cdn.jtvnw.net/a.png'), ('990002', NULL)
                          ON CONFLICT (twitch_user_id) DO UPDATE SET url = EXCLUDED.url, fetched_at = now()");

        self::assertSame(['990001' => 'https://static-cdn.jtvnw.net/a.png'], Overlays::avatars(self::keyOf($chat), ['990001', '990002', 'nope', '990001']));
        self::assertNull(Overlays::avatars(self::keyOf($alert), ['990001']), 'The alert overlay shows no avatars.');
        self::assertNull(Overlays::avatars('not-a-key', ['990001']));

        $this->pdo->exec('UPDATE overlays SET is_enabled = false WHERE id = ' . (int) $chat['id']);
        self::assertNull(Overlays::avatars(self::keyOf($chat), ['990001']), 'Not for an overlay that is off.');
    }

    public function testNothingIsRememberedWhenTwitchCannotBeAsked(): void
    {
        $user = $this->createUser('phpunit_avatars2');
        $chat = Overlays::find(Overlays::create($user, 'chat'), $user);

        if (Twitch::isConfigured()) {
            self::markTestSkipped('Twitch is set up here: asking it would be a real call.');
        }

        self::assertSame([], Overlays::avatars(self::keyOf($chat), ['990003']));
        self::assertFalse($this->pdo->query("SELECT 1 FROM twitch_avatars WHERE twitch_user_id = '990003'")->fetchColumn());
    }
}
