<?php
declare(strict_types=1);

/**
 * The accounts the statistics leave out (taken from any way of writing a
 * login, never twice) and a streamer's automatic shoutouts (the list
 * cleaned up the same way, the default message when left empty).
 */
final class StatsIgnoredTest extends DatabaseTestCase
{
    public function testLoginsAreCleanedAddedOnceAndRemoved(): void
    {
        $user = $this->createUser('phpunit_ignored_admin');

        self::assertSame(2, StatsIgnored::add("@PHPUnit_Bot_One, https://www.twitch.tv/phpunit_bot_two\nnightbot", 'phpunit', $user), 'Nightbot was on the list already.');
        self::assertTrue(StatsIgnored::has('phpunit_bot_one'));
        self::assertTrue(StatsIgnored::has('PHPUNIT_BOT_TWO'));

        StatsIgnored::remove('phpunit_bot_one');
        self::assertFalse(StatsIgnored::has('phpunit_bot_one'));

        $this->expectException(UserError::class);
        StatsIgnored::add('not a/login!', '', $user);
    }

    public function testAutomaticShoutoutsKeepACleanListAndADefaultMessage(): void
    {
        $user = $this->createUser('phpunit_auto_so');

        self::assertFalse(ChatBot::autoShoutouts($user)['enabled']);

        ChatBot::saveAutoShoutouts($user, true, "@Amigo_Um\ntwitch.tv/amigo_dois, amigo_um", true, false, '  ');
        $saved = ChatBot::autoShoutouts($user);

        self::assertTrue($saved['enabled']);
        self::assertSame(['amigo_um', 'amigo_dois'], $saved['logins']);
        self::assertTrue($saved['on_raid']);
        self::assertSame(__('ui.auto_shoutout.default_message'), $saved['message']);

        self::assertSame([30, 10, 60], [$saved['min_minutes'], $saved['min_viewers'], $saved['max_minutes']], 'The default waiting limits.');
        self::assertFalse($saved['wait_twitch']);

        $this->expectException(UserError::class);
        ChatBot::saveAutoShoutouts($user, true, 'bad-login!', false, false, 'Hi {name}');
    }

    public function testAutomaticShoutoutLimitsAreSavedAndChecked(): void
    {
        $user = $this->createUser('phpunit_auto_so_limits');

        ChatBot::saveAutoShoutouts($user, true, 'amigo', false, true, 'Hi', ['min_minutes' => '15', 'min_viewers' => '0', 'max_minutes' => '15'], true);
        $saved = ChatBot::autoShoutouts($user);

        self::assertSame([15, 0, 15], [$saved['min_minutes'], $saved['min_viewers'], $saved['max_minutes']]);
        self::assertTrue($saved['wait_twitch']);

        $bad = [
            ['min_minutes' => '40', 'min_viewers' => '10', 'max_minutes' => '30'],
            ['min_minutes' => '-1', 'min_viewers' => '10', 'max_minutes' => '30'],
            ['min_minutes' => '10', 'min_viewers' => 'many', 'max_minutes' => '30'],
            ['min_minutes' => '10', 'min_viewers' => '10', 'max_minutes' => '481'],
        ];

        foreach ($bad as $limits) {
            try {
                ChatBot::saveAutoShoutouts($user, true, 'amigo', false, true, 'Hi', $limits);
                self::fail('Saved ' . json_encode($limits));
            } catch (UserError) {
                self::assertSame(15, ChatBot::autoShoutouts($user)['min_minutes'], 'Nothing changes on a refused save.');
            }
        }
    }

    public function testAutomaticShoutoutsAreLockedWithoutAShoutoutOverlayOrTheTwitchPermissions(): void
    {
        $user = $this->createUser('phpunit_auto_so_lock');

        self::assertSame(['overlay' => null, 'permission' => explode(' ', TwitchUser::SCOPE)], ChatBot::autoShoutoutLocks($user), 'No overlay, no Twitch connection.');

        $this->pdo->prepare(
            "INSERT INTO twitch_connections (user_id, twitch_user_id, twitch_login, access_token, refresh_token, expires_at, scopes)
             VALUES (?, 'tw-lock', 'phpunit_lock', 'x', 'x', now(), 'channel:bot')"
        )->execute([$user]);
        self::assertNotContains('channel:bot', ChatBot::autoShoutoutLocks($user)['permission'], 'Only the missing permissions.');

        $this->pdo->prepare(
            "INSERT INTO overlays (user_id, type, name, key_hash, key_secret, is_enabled) VALUES (?, 'shoutout', 'SO', md5(random()::text), 'x', false)"
        )->execute([$user]);
        $overlay = (int) $this->pdo->query("SELECT max(id) FROM overlays WHERE type = 'shoutout'")->fetchColumn();
        self::assertSame($overlay, ChatBot::autoShoutoutLocks($user)['overlay'], 'Switched off: the overlay to open.');

        $this->pdo->prepare('UPDATE overlays SET is_enabled = true WHERE id = ?')->execute([$overlay]);
        $this->pdo->prepare('UPDATE twitch_connections SET scopes = ? WHERE user_id = ?')->execute([TwitchUser::SCOPE, $user]);
        self::assertSame([], ChatBot::autoShoutoutLocks($user), 'Unlocked.');
    }
}
