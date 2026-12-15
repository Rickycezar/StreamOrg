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

        $this->expectException(UserError::class);
        ChatBot::saveAutoShoutouts($user, true, 'bad-login!', false, false, 'Hi {name}');
    }
}
