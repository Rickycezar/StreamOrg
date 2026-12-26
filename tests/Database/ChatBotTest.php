<?php
declare(strict_types=1);

/** Chat bot commands: defaults, a streamer's own versions, and channels. */
final class ChatBotTest extends DatabaseTestCase
{
    private const INPUT = ['trigger' => '!Ping', 'response' => '  pong   {user} ', 'permission' => 'moderator', 'cooldown_seconds' => '5', 'is_enabled' => '1'];

    public function testEveryBuiltInHasADefaultInEachLanguage(): void
    {
        $en = ChatBot::defaults('en');
        $pt = ChatBot::defaults('pt-BR');

        $offered = array_values(array_diff(array_keys(ChatBot::CODES), ChatBot::HIDDEN));

        self::assertSame($offered, array_keys($en));
        self::assertSame($offered, array_keys($pt));
        self::assertArrayNotHasKey('join', $pt, 'A hidden built-in is listed nowhere.');
        self::assertSame('giveaway', $en['giveaway']['trigger']);
        self::assertSame('sorteio', $pt['giveaway']['trigger']);
        self::assertSame(array_keys(ChatBot::MESSAGES['prizes']), array_keys($pt['prizes']['messages']));
        self::assertSame('giveaway', ChatBot::defaults('xx')['giveaway']['trigger'], 'Another language falls back to English.');
    }

    public function testAChannelUsesTheDefaultsInItsStreamersLanguage(): void
    {
        $pt = $this->createUser('phpunit_bot_pt');
        $this->pdo->exec("UPDATE users SET locale = 'pt-BR' WHERE id = {$pt}");
        $en = $this->createUser('phpunit_bot_en');
        $this->pdo->exec("UPDATE users SET locale = 'en' WHERE id = {$en}");

        self::assertSame('premios', ChatBot::commandsFor($pt)['prizes']['trigger']);
        self::assertSame('prizes', ChatBot::commandsFor($en)['prizes']['trigger']);

        ChatBot::saveCommand(null, 'prizes', ['trigger' => 'premiacao'] + ChatBot::commandFromInput('prizes', ['trigger' => 'x', 'response' => 'Prêmios: {link}', 'permission' => 'everyone', 'cooldown_seconds' => '5', 'is_enabled' => '1', 'messages' => ['ask' => '  Qual?  ', 'unknown' => '', 'none' => 'Nada']]), 'pt-BR');

        self::assertSame('premiacao', ChatBot::commandsFor($pt)['prizes']['trigger']);
        self::assertSame('Qual?', ChatBot::commandsFor($pt)['prizes']['messages']['ask']);
        self::assertSame('prizes', ChatBot::commandsFor($en)['prizes']['trigger'], 'The English default is untouched.');

        try {
            ChatBot::commandFromInput('join', self::INPUT);
            self::fail('A hidden built-in was accepted');
        } catch (UserError) {
            self::assertTrue(true);
        }

        $this->expectException(UserError::class);
        ChatBot::saveCommand(null, 'prizes', ChatBot::commandFromInput('prizes', self::INPUT), 'xx');
    }

    public function testCommandInputIsCleanedUp(): void
    {
        self::assertSame(
            ['trigger' => 'ping', 'aliases' => [], 'response' => 'pong {user}', 'is_enabled' => true, 'permission' => 'moderator', 'cooldown_seconds' => 5, 'messages' => []],
            ChatBot::commandFromInput('heartbeat', self::INPUT)
        );
        self::assertSame(
            ['none' => 'Nothing open', 'entry' => '', 'announce' => 'Go {link}', 'winner' => ''],
            ChatBot::commandFromInput('giveaway', self::INPUT + ['messages' => ['none' => ' Nothing   open ', 'announce' => 'Go {link}', 'other' => 'x']])['messages']
        );
    }

    public function testPostingNeedsTheBotReadingTheChannel(): void
    {
        $user = $this->createUser('phpunit_bot_post');
        $this->pdo->exec("UPDATE bot_account SET is_enabled = true, twitch_login = 'phpunit_bot', twitch_user_id = '1' WHERE id = 1");

        try {
            ChatBot::post($user, 'hello');
            self::fail('Posted without the bot in the channel');
        } catch (UserError) {
            self::assertFalse(ChatBot::canPost($user));
        }

        ChatBot::setChannel($user, true);
        ChatBot::post($user, "  hello\n  chat ");

        self::assertSame('hello chat', $this->pdo->query("SELECT message FROM bot_outbox WHERE user_id = {$user}")->fetchColumn());
    }

    public function testBadCommandInputIsRefused(): void
    {
        foreach ([['trigger' => 'two words'], ['response' => ''], ['permission' => 'admin'], ['cooldown_seconds' => '-1']] as $bad) {
            try {
                ChatBot::commandFromInput('heartbeat', $bad + self::INPUT);
                self::fail('Accepted ' . json_encode($bad));
            } catch (UserError) {
                self::assertTrue(true);
            }
        }

        $this->expectException(UserError::class);
        ChatBot::commandFromInput('no_such_command', self::INPUT);
    }

    public function testAStreamersVersionReplacesTheDefaultForThemOnly(): void
    {
        $mine  = $this->createUser('phpunit_bot_mine');
        $other = $this->createUser('phpunit_bot_other');

        ChatBot::saveCommand($mine, 'heartbeat', ChatBot::commandFromInput('heartbeat', self::INPUT));

        self::assertSame('ping', ChatBot::commandsFor($mine)['heartbeat']['trigger']);
        self::assertTrue(ChatBot::commandsFor($mine)['heartbeat']['personal']);
        self::assertSame('heartbeat', ChatBot::commandsFor($other)['heartbeat']['trigger']);

        ChatBot::resetCommand($mine, 'heartbeat');

        self::assertSame('heartbeat', ChatBot::commandsFor($mine)['heartbeat']['trigger']);
        self::assertFalse(ChatBot::commandsFor($mine)['heartbeat']['personal']);
    }

    public function testAliasesAreCleanedSavedAndNeverClash(): void
    {
        $mine = $this->createUser('phpunit_bot_alias');

        $input = ChatBot::commandFromInput('heartbeat', ['aliases' => '!Ping, ping beat heartbeat'] + self::INPUT);
        self::assertSame(['beat', 'heartbeat'], $input['aliases'], 'The trigger itself and repeats are dropped.');

        ChatBot::saveCommand($mine, 'heartbeat', ChatBot::commandFromInput('heartbeat', ['aliases' => 'beat alive'] + self::INPUT));
        self::assertSame(['beat', 'alive'], ChatBot::commandsFor($mine)['heartbeat']['aliases']);

        ChatBot::saveCustom($mine, null, ChatBot::customFromInput(['trigger' => 'discord', 'aliases' => 'dc', 'response' => 'x', 'permission' => 'everyone', 'cooldown_seconds' => 0, 'is_enabled' => 1]));
        self::assertSame(['dc'], ChatBot::customCommands($mine)[0]['aliases']);

        foreach (['beat' => 'an alias of a built-in', 'ping' => 'a built-in trigger'] as $word => $why) {
            try {
                ChatBot::saveCustom($mine, null, ChatBot::customFromInput(['trigger' => 'other', 'aliases' => $word, 'response' => 'x', 'permission' => 'everyone', 'cooldown_seconds' => 0]));
                self::fail('An alias must not take ' . $why . '.');
            } catch (UserError) {
                self::assertCount(1, ChatBot::customCommands($mine));
            }
        }

        Overlays::create($mine, 'shoutout');

        try {
            ChatBot::saveCustom($mine, null, ChatBot::customFromInput(['trigger' => 'other', 'aliases' => 'so', 'response' => 'x', 'permission' => 'everyone', 'cooldown_seconds' => 0]));
            self::fail('An alias must not take the shoutout overlay\'s command.');
        } catch (UserError $e) {
            self::assertStringContainsString('!so', $e->getMessage());
        }

        $this->expectException(UserError::class);
        ChatBot::commandFromInput('heartbeat', ['aliases' => 'a b c d e f'] + self::INPUT);
    }

    public function testChannelsAreAddedByTheStreamerAndBlockedByAnAdmin(): void
    {
        $user = $this->createUser('phpunit_bot_channel');

        self::assertNull(ChatBot::channel($user));

        ChatBot::setChannel($user, true);
        ChatBot::setBlocked($user, true);

        $channel = ChatBot::channel($user);
        self::assertTrue((bool) $channel['is_enabled']);
        self::assertTrue((bool) $channel['is_blocked']);

        ChatBot::setChannel($user, false);
        self::assertFalse((bool) ChatBot::channel($user)['is_enabled']);
        self::assertNotEmpty(ChatBot::recentLog($user));
    }

    public function testAdminsSeeEveryTwitchChannelAndCanAddTheBot(): void
    {
        $user = $this->createUser('phpunit_bot_admin_add');
        $this->pdo->prepare(
            "INSERT INTO twitch_connections (user_id, twitch_user_id, twitch_login, access_token, refresh_token, expires_at, scopes)
             VALUES (?, 'tw-phpunit', 'phpunit_channel', 'x', 'x', now(), '')"
        )->execute([$user]);

        $row = array_values(array_filter(ChatBot::channels(), static fn (array $c): bool => (int) $c['user_id'] === $user))[0] ?? null;
        self::assertNotNull($row);
        self::assertFalse((bool) $row['added']);

        ChatBot::setChannel($user, true, true);

        self::assertTrue((bool) ChatBot::channel($user)['is_enabled']);
        self::assertSame('Added to the channel by an admin', ChatBot::recentLog($user)[0]['message']);
    }

    public function testStatisticsSummaryCountsOneChannelOrAll(): void
    {
        $user = $this->createUser('phpunit_bot_stats');
        ChatBot::setChannel($user, true);

        $broadcast = (int) $this->pdo->query(
            "INSERT INTO twitch_broadcasts (user_id, twitch_stream_id, started_at) VALUES ({$user}, 'phpunit-s', now()) RETURNING id"
        )->fetchColumn();
        $this->pdo->exec("INSERT INTO chat_viewers (twitch_user_id, login) VALUES ('phpunit-v1', 'ana'), ('phpunit-v2', 'bia')");
        $this->pdo->exec(
            "INSERT INTO chat_viewer_stats (broadcast_id, user_id, viewer_id, category_id, watch_seconds, messages)
             VALUES ({$broadcast}, {$user}, 'phpunit-v1', '1', 120, 2), ({$broadcast}, {$user}, 'phpunit-v2', '1', 60, 0)"
        );

        $mine = ChatBot::statsSummary($user);
        self::assertSame(1, $mine['broadcasts']);
        self::assertSame(2, $mine['viewers']);
        self::assertTrue($mine['live']);
        self::assertNull($mine['bytes']);
        self::assertGreaterThan(0, ChatBot::statsSummary()['bytes']);
        self::assertSame('unknown', ChatBot::channel($user)['access']);
    }

    public function testRecheckForgetsWhatTheBotFoundOnlyWhereItIsAdded(): void
    {
        $user  = $this->createUser('phpunit_bot_recheck');
        $other = $this->createUser('phpunit_bot_recheck_off');

        ChatBot::setChannel($user, true);
        $this->pdo->prepare("UPDATE bot_channels SET access = 'none', access_checked_at = now() WHERE user_id = ?")->execute([$user]);

        ChatBot::recheck($user);
        ChatBot::recheck($other);

        self::assertSame('unknown', ChatBot::channel($user)['access']);
        self::assertNull(ChatBot::channel($other));
    }

    public function testCustomCommandsAreTheStreamersAndNeverShareATrigger(): void
    {
        $user  = $this->createUser('phpunit_bot_custom');
        $other = $this->createUser('phpunit_bot_custom_other');
        $input = ['trigger' => 'discord', 'response' => 'Join us', 'permission' => 'everyone', 'cooldown_seconds' => '30', 'is_enabled' => '1'];

        ChatBot::saveCustom($user, null, ChatBot::customFromInput($input));
        $mine = ChatBot::customCommands($user);
        self::assertSame('discord', $mine[0]['trigger']);

        foreach ([['trigger' => 'heartbeat'], ['trigger' => 'discord']] as $clash) {
            try {
                ChatBot::saveCustom($user, null, ChatBot::customFromInput($clash + $input));
                self::fail('Accepted a taken trigger: ' . $clash['trigger']);
            } catch (UserError) {
                self::assertTrue(true);
            }
        }

        ChatBot::saveCustom($user, (int) $mine[0]['id'], ChatBot::customFromInput(['response' => 'Join the server'] + $input));
        self::assertSame('Join the server', ChatBot::customCommands($user)[0]['response']);

        try {
            ChatBot::saveCustom($other, (int) $mine[0]['id'], ChatBot::customFromInput(['trigger' => 'mine'] + $input));
            self::fail('Changed someone else\'s command');
        } catch (UserError) {
            self::assertSame('discord', ChatBot::customCommands($user)[0]['trigger']);
        }

        ChatBot::setCustom($user, (int) $mine[0]['id'], false);
        $off = ChatBot::customCommands($user)[0];
        self::assertSame([false, 'Join the server'], [(bool) $off['is_enabled'], $off['response']], 'Only the switch changes.');
        ChatBot::setCustom($user, (int) $mine[0]['id'], true);

        try {
            ChatBot::setCustom($other, (int) $mine[0]['id'], false);
            self::fail('Switched someone else\'s command.');
        } catch (UserError) {
            self::assertTrue((bool) ChatBot::customCommands($user)[0]['is_enabled']);
        }

        ChatBot::deleteCustom($other, (int) $mine[0]['id']);
        self::assertCount(1, ChatBot::customCommands($user));
        ChatBot::deleteCustom($user, (int) $mine[0]['id']);
        self::assertSame([], ChatBot::customCommands($user));
    }

    public function testRenamingABuiltInCommandCannotTakeACustomTrigger(): void
    {
        $user = $this->createUser('phpunit_bot_clash');
        ChatBot::saveCustom($user, null, ChatBot::customFromInput(self::INPUT));

        $this->expectException(UserError::class);
        ChatBot::saveCommand($user, 'heartbeat', ChatBot::commandFromInput('heartbeat', self::INPUT));
    }

    public function testTimedMessagesAreValidatedAndOwned(): void
    {
        $user  = $this->createUser('phpunit_bot_timer');
        $timer = ChatBot::timerFromInput(['message' => ' Follow   me! ', 'interval_minutes' => '15', 'min_messages' => '5', 'is_enabled' => '1']);

        self::assertSame(['message' => 'Follow me!', 'interval_minutes' => 15, 'min_messages' => 5, 'is_enabled' => true, 'at_start' => false], $timer);

        foreach ([['interval_minutes' => '4'], ['interval_minutes' => '1441'], ['min_messages' => '-1'], ['message' => '']] as $bad) {
            try {
                ChatBot::timerFromInput($bad + ['message' => 'x', 'interval_minutes' => '15', 'min_messages' => '5']);
                self::fail('Accepted ' . json_encode($bad));
            } catch (UserError) {
                self::assertTrue(true);
            }
        }

        ChatBot::saveTimer($user, null, $timer);
        $saved = ChatBot::timers($user)[0];
        ChatBot::saveTimer($user, (int) $saved['id'], ['interval_minutes' => 30] + $timer);
        self::assertSame(30, (int) ChatBot::timers($user)[0]['interval_minutes']);
        ChatBot::saveTimer($user, (int) $saved['id'], ['at_start' => true] + $timer);
        self::assertTrue((bool) ChatBot::timers($user)[0]['at_start'], 'Posts its first message when the stream starts.');

        ChatBot::setTimer($user, (int) $saved['id'], false);
        $off = ChatBot::timers($user)[0];
        self::assertFalse((bool) $off['is_enabled']);
        self::assertSame(['Follow me!', true], [$off['message'], (bool) $off['at_start']], 'Everything else stays.');
        ChatBot::setTimer($user, (int) $saved['id'], true);
        self::assertTrue((bool) ChatBot::timers($user)[0]['is_enabled']);

        try {
            ChatBot::setTimer($this->createUser('phpunit_bot_timer_other'), (int) $saved['id'], false);
            self::fail('Switched someone else\'s message.');
        } catch (UserError) {
            self::assertTrue((bool) ChatBot::timers($user)[0]['is_enabled']);
        }

        ChatBot::deleteTimer($user, (int) $saved['id']);
        self::assertSame([], ChatBot::timers($user));
    }

    public function testPrefixMustBeASymbol(): void
    {
        $this->expectException(UserError::class);
        ChatBot::saveSettings(true, 'go');
    }

    public function testTheAutomaticShoutoutCanUseAShoutoutOverlaysReply(): void
    {
        $user  = $this->createUser('phpunit_so_message');
        $other = $this->createUser('phpunit_so_other');
        $add   = function (int $owner, string $reply): int {
            $stmt = $this->pdo->prepare(
                "INSERT INTO overlays (user_id, type, name, key_hash, key_secret, settings) VALUES (?, 'shoutout', 'SO', md5(random()::text), 'x', ?) RETURNING id"
            );
            $stmt->execute([$owner, json_encode(['bot_reply' => $reply])]);

            return (int) $stmt->fetchColumn();
        };
        $mine   = $add($user, 'Overlay says {name}');
        $theirs = $add($other, 'Not yours');
        $add($user, '');

        self::assertSame([$mine], array_column(ChatBot::shoutoutOverlays($user), 'id'), 'Only shoutout overlays with a reply.');

        ChatBot::saveAutoShoutouts($user, true, 'amigo', false, false, 'Own text', ChatBot::AUTO_SHOUTOUT_LIMITS, false, $mine);
        self::assertSame($mine, ChatBot::autoShoutouts($user)['message_overlay']);

        ChatBot::saveAutoShoutouts($user, true, 'amigo', false, false, 'Own text', ChatBot::AUTO_SHOUTOUT_LIMITS, false, $theirs);
        self::assertNull(ChatBot::autoShoutouts($user)['message_overlay'], "Another streamer's overlay is not taken.");
    }

    public function testShoutoutSuggestionsAreRecentShoutoutsNotOnTheList(): void
    {
        $user = $this->createUser('phpunit_so_suggest');
        $this->pdo->prepare(
            "INSERT INTO twitch_connections (user_id, twitch_user_id, twitch_login, access_token, refresh_token, expires_at, scopes)
             VALUES (?, 'tw-so-suggest', 'phpunit_so_self', 'x', 'x', now(), '')"
        )->execute([$user]);
        ChatBot::saveAutoShoutouts($user, true, 'listed_one', false, false, 'Go see {name}');

        foreach (['Answered a shoutout to Friend_A', 'Answered a shoutout to friend_a', 'Answered a shoutout to listed_one',
                  'Answered a shoutout to phpunit_so_self', 'Answered a shoutout to nightbot',
                  'Ignored !so @Friend_B: whoever typed it is not one of the roles set on the shoutout overlay', 'Gave an automatic shoutout to friend_c'] as $line) {
            ChatBot::log($user, 'info', $line);
        }

        $found = ChatBot::shoutoutSuggestions($user);
        self::assertSame(['friend_a', 'friend_b'], array_column($found, 'login'), 'Most often first; listed, own, bot and automatic ones left out.');
        self::assertSame(2, $found[0]['times']);
    }
}
