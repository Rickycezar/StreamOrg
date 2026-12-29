<?php
declare(strict_types=1);

/**
 * A channel's own statistics never show another channel's data. Two
 * channels share a viewer; channel B also has a viewer, a category, events
 * and a giveaway of its own. Everything channel A's scope can read must
 * come from A alone, and what reads across channels must refuse to run.
 */
final class StatsScopeTest extends DatabaseTestCase
{
    private int $a;
    private int $b;
    private StatsScope $scope;

    protected function setUp(): void
    {
        parent::setUp();

        Lang::setLocale('en');
        ChannelStats::useTimezone('UTC');

        $this->a = $this->channel('phpunit_chan_a', '990000001');
        $this->b = $this->channel('phpunit_chan_b', '990000002');
        $this->scope = StatsScope::channel($this->a);

        $this->pdo->exec("INSERT INTO chat_viewers (twitch_user_id, login, display_name) VALUES
            ('990000101', 'phpunit_shared', 'Shared'), ('990000102', 'phpunit_only_b', 'OnlyB')");

        $liveA = $this->live($this->a, 'a1', '-3 days');
        $liveB = $this->live($this->b, 'b1', '-2 days');
        $oldB  = $this->live($this->b, 'b0', '-20 days');

        $this->stat($liveA, $this->a, '990000101', '111', 'Game A', 10, 3600, '-3 days');
        $this->stat($liveB, $this->b, '990000101', '222', 'Game B', 50, 7200, '-2 days');
        $this->stat($oldB, $this->b, '990000101', '222', 'Game B', 5, 1800, '-20 days');
        $this->stat($liveB, $this->b, '990000102', '222', 'Game B', 7, 3600, '-2 days');

        $this->pdo->prepare("INSERT INTO channel_events (user_id, type, actor_id, actor_login, amount, at) VALUES
            (?, 'follow', '990000101', 'phpunit_shared', NULL, now() - interval '2 days'),
            (?, 'cheer', '990000101', 'phpunit_shared', 500, now() - interval '2 days'),
            (?, 'follow', '990000102', 'phpunit_only_b', NULL, now() - interval '2 days')")->execute([$this->b, $this->b, $this->b]);

        $give = $this->pdo->prepare("INSERT INTO giveaways (user_id, title) VALUES (?, 'B prize') RETURNING id");
        $give->execute([$this->b]);
        $giveaway = (int) $give->fetchColumn();
        $this->pdo->prepare("INSERT INTO giveaway_entries (giveaway_id, twitch_user_id, twitch_login) VALUES (?, '990000101', 'phpunit_shared')")->execute([$giveaway]);
        $this->pdo->prepare("INSERT INTO giveaway_winners (giveaway_id, twitch_user_id, twitch_login, claim_token_hash, claim_token, expires_at)
            VALUES (?, '990000101', 'phpunit_shared', 'h-phpunit', 't-phpunit', now() + interval '1 day')")->execute([$giveaway]);
    }

    private function channel(string $name, string $twitchId): int
    {
        $id = $this->createUser($name);
        $this->pdo->prepare("INSERT INTO twitch_connections (user_id, twitch_user_id, twitch_login, access_token, refresh_token, expires_at, scopes)
            VALUES (?, ?, ?, 'x', 'x', now(), '')")->execute([$id, $twitchId, $name]);

        return $id;
    }

    private function live(int $user, string $stream, string $ago): int
    {
        $statement = $this->pdo->prepare("INSERT INTO twitch_broadcasts (user_id, twitch_stream_id, started_at, ended_at, last_seen_at, title, peak_viewers, viewer_samples, viewer_total)
            VALUES (?, ?, now() + CAST(? AS interval), now() + CAST(? AS interval) + interval '3 hours', now() + CAST(? AS interval) + interval '3 hours', ?, 10, 180, 1800) RETURNING id");
        $statement->execute([$user, $stream, $ago, $ago, $ago, 'Live ' . $stream]);

        return (int) $statement->fetchColumn();
    }

    private function stat(int $live, int $user, string $viewer, string $category, string $name, int $messages, int $seconds, string $ago): void
    {
        $this->pdo->prepare("INSERT INTO chat_viewer_stats (broadcast_id, user_id, category_id, category_name, viewer_id, messages, watch_seconds, first_seen_at, last_seen_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, now() + CAST(? AS interval), now() + CAST(? AS interval) + make_interval(secs => ?))")
            ->execute([$live, $user, $category, $name, $viewer, $messages, $seconds, $ago, $ago, $seconds]);
    }

    public function testTheChannelSummaryCountsOnlyItsOwnChat(): void
    {
        $c = ChannelStats::channel($this->scope, null, 30);

        self::assertSame(1, $c['chatters']);
        self::assertSame(10, $c['messages']);
        self::assertSame(0, $c['follows'] + $c['bits'] + $c['giveaways']);
    }

    public function testAskingForAnotherChannelStillGivesYourOwn(): void
    {
        $c = ChannelStats::channel($this->scope, $this->b, 30);

        self::assertSame($this->a, $c['user_id']);
        self::assertSame(10, $c['messages']);
        self::assertSame(10, array_sum(ChannelStats::daily($this->scope, $this->b, 30)['series']['messages']));
    }

    public function testTheAudienceKnowsNothingFromOtherChats(): void
    {
        $audience = ChannelStats::audience($this->scope, null, 30);

        self::assertSame(1, $audience['unique']);
        self::assertSame(['990000101'], array_column($audience['top'], 'id'));
        self::assertSame(1.0, $audience['top'][0]['watch_hours']);

        $list = AudienceStats::channelAudience($this->scope, null, 30, '', 'all', '', 'channels', 1);
        self::assertSame(1, $list['total']);
        self::assertNull($list['rows'][0]['channels'], 'How many channels someone visits is not shown.');
        self::assertSame(0, $list['rows'][0]['subs'] + $list['rows'][0]['bits'] + $list['rows'][0]['entered'] + $list['rows'][0]['won']);
        self::assertFalse($list['rows'][0]['followed']);
        self::assertSame(0, AudienceStats::channelAudience($this->scope, null, 30, 'only_b', 'all', '', 'watch', 1)['total']);
        self::assertSame(['111' => 'Game A'], AudienceStats::categoryOptions($this->scope, null, 30));
        self::assertSame('watch', AudienceStats::sort('channels', 'watch', $this->scope));
    }

    public function testAViewerIsSeenOnlyThroughThisChannel(): void
    {
        self::assertNull(AudienceStats::viewerIn($this->scope, null, '990000102'), 'Seen only in another chat: unknown here.');
        self::assertNull(AudienceStats::viewerIn($this->scope, $this->b, '990000102'));

        $viewer = AudienceStats::viewerIn($this->scope, null, '990000101');
        self::assertSame(substr((string) $this->pdo->query("SELECT now() - interval '3 days'")->fetchColumn(), 0, 10), substr((string) $viewer['first_seen'], 0, 10));

        $rows = AudienceStats::channels($this->scope, '990000101', 365);
        self::assertSame([$this->a], array_column($rows, 'user_id'));
        self::assertSame(0, $rows[0]['bits'] + $rows[0]['entered'] + $rows[0]['won']);
        self::assertNull($rows[0]['followed_at']);

        self::assertSame([$this->a], array_keys(AudienceStats::daily($this->scope, '990000101', 30)['hours']));
        self::assertSame(10, array_sum(AudienceStats::daily($this->scope, '990000101', 30)['messages']));
        self::assertSame(['111'], array_column(AudienceStats::categories($this->scope, '990000101', 30), 'category_id'));
        self::assertSame([$this->a], array_column(AudienceStats::lives($this->scope, '990000101', 30), 'user_id'));
        self::assertEqualsWithDelta(1.0, array_sum(array_map('array_sum', AudienceStats::heat($this->scope, '990000101', 30)['hours'])), 0.02, 'Each hour is rounded to two decimals.');
        self::assertSame([], AudienceStats::events($this->scope, '990000101', 30));
        self::assertSame([], AudienceStats::giveaways($this->scope, '990000101'));
    }

    public function testCategoriesCompareOnlyWithThisChannel(): void
    {
        $pairs = CategoryStats::pairs($this->scope, null, 30);

        self::assertSame([$this->a], array_unique(array_column($pairs, 'user_id')));
        self::assertSame(['111'], array_column($pairs, 'category_id'));
        self::assertSame([], CategoryStats::overlap($this->scope, '111', null, 30), 'What the audience watches elsewhere stays elsewhere.');
        self::assertEquals($pairs, CategoryStats::pairs($this->scope, $this->b, 30), 'Asking for another channel gives your own.');
        self::assertSame(1.0, CategoryStats::viewers($this->scope, '111', null, 30)[0]['watch_hours']);
        self::assertSame([], CategoryStats::viewers($this->scope, '222', $this->b, 30));
        self::assertSame([], CategoryStats::lives($this->scope, '222', $this->b, 30));
        self::assertSame(['111' => 1], CategoryStats::people($this->scope, null, 30));
    }

    public function testTheChannelPagesShowOnlyItsOwnLivesEventsAndGiveaways(): void
    {
        $lives = ChannelStats::broadcasts($this->scope, $this->b, 30);

        self::assertSame(['Live a1'], array_column($lives, 'title'));
        self::assertSame('Game A', $lives[0]['categories']);
        self::assertSame(['111'], array_column(ChannelStats::categories($this->scope, null, 30), 'category_id'));
        self::assertSame([], ChannelStats::giveaways($this->scope, $this->b, 30));

        $events = ChannelStats::events($this->scope, $this->b, 30);
        self::assertSame([], $events['types']);
        self::assertSame([], $events['supporters']);
        self::assertSame([], $events['raids']);
    }

    public function testSomeoneNewHereIsNewEvenIfSeenInAnotherChat(): void
    {
        self::assertSame(1, ChannelStats::audience($this->scope, null, 30)['new']);
        self::assertSame(1, array_sum(ChannelStats::daily($this->scope, null, 30)['series']['new_chatters']));
        self::assertSame(1, CategoryStats::pairs($this->scope, null, 30)[0]['new_people']);
        self::assertSame(1, AudienceStats::channelAudience($this->scope, null, 30, '', 'new', '', 'watch', 1)['total']);
        self::assertSame(0, AudienceStats::channelAudience($this->scope, null, 30, '', 'returning', '', 'watch', 1)['total']);
    }

    public function testAnotherChannelsCategoryFindsNothing(): void
    {
        $list = AudienceStats::channelAudience($this->scope, null, 30, '', 'all', '222', 'watch', 1);

        self::assertSame(0, $list['total']);
        self::assertSame(0, $list['lives']);
    }

    public function testAStatsRowFiledUnderAnotherChannelsLiveIsIgnored(): void
    {
        $liveB = (int) $this->pdo->query("SELECT id FROM twitch_broadcasts WHERE twitch_stream_id = 'b1'")->fetchColumn();
        $this->pdo->exec("INSERT INTO chat_viewers (twitch_user_id, login, display_name) VALUES ('990000103', 'phpunit_stray', 'Stray')");
        $this->stat($liveB, $this->a, '990000103', '333', 'Game C', 99, 3600, '-2 days');

        self::assertSame(['Live a1'], array_column(ChannelStats::broadcasts($this->scope, null, 30), 'title'));
        self::assertSame(['111'], array_column(ChannelStats::categories($this->scope, null, 30), 'category_id'));
        self::assertSame(1, ChannelStats::audience($this->scope, null, 30)['unique']);
        self::assertSame(0, AudienceStats::channelAudience($this->scope, null, 30, '', 'all', '333', 'watch', 1)['lives']);
    }

    public function testAViewerSeenOnlyElsewhereCannotBeGrantedByLogin(): void
    {
        self::assertSame('ui.stats_access.unknown_login', StatsAccess::grant($this->a, 'phpunit_only_b'));
    }

    public function testAccessEndsWhenTheStreamerConnectsAnotherTwitchChannel(): void
    {
        $this->pdo->prepare("INSERT INTO stats_access (user_id, channel_twitch_id, twitch_user_id, twitch_login) VALUES (?, '990000001', '990000101', 'phpunit_shared')")->execute([$this->a]);
        self::assertCount(1, StatsAccess::moderators($this->a));

        $this->pdo->prepare("UPDATE twitch_connections SET twitch_user_id = '990000009' WHERE user_id = ?")->execute([$this->a]);

        self::assertSame([], StatsAccess::granted('990000101'));
        self::assertSame([], StatsAccess::moderators($this->a));
    }

    public function testModeratorsAreNotHandedTheStreamersAccountDetails(): void
    {
        $c = ChannelStats::channel($this->scope, null, 30);

        self::assertArrayNotHasKey('role', $c);
        self::assertArrayNotHasKey('last_seen', $c);
        self::assertArrayNotHasKey('overlays', $c);
        self::assertArrayHasKey('role', ChannelStats::channel(StatsScope::admin(), $this->a, 30));
    }

    public function testWhatReadsAcrossChannelsRefusesToRun(): void
    {
        $calls = [
            'channels' => fn () => ChannelStats::channels($this->scope, 30),
            'switcher' => fn () => ChannelStats::switcher($this->scope),
            'people'   => fn () => ChannelStats::people($this->scope, 30),
            'account'  => fn () => ChannelStats::account($this->scope, $this->a, 30),
            'search'   => fn () => AudienceStats::search($this->scope, 30, '', null, '', 'watch', 1),
            'viewer'   => fn () => AudienceStats::viewer($this->scope, '990000101'),
        ];

        foreach ($calls as $name => $call) {
            try {
                $call();
                self::fail($name . ' ran in a channel scope.');
            } catch (LogicException) {
                self::assertTrue(true);
            }
        }
    }

    public function testAdministratorsStillSeeEveryChannel(): void
    {
        $admin = StatsScope::admin();

        self::assertSame(2, count(AudienceStats::channels($admin, '990000101', 365)));
        self::assertNotSame([], CategoryStats::overlap($admin, '111', null, 30));
    }

    public function testModeratorsGetOnlyTheChannelsThatLetThemIn(): void
    {
        $this->pdo->prepare("INSERT INTO stats_access (user_id, channel_twitch_id, twitch_user_id, twitch_login) VALUES (?, '990000001', '990000101', 'phpunit_shared')")->execute([$this->a]);

        self::assertSame([$this->a], array_column(StatsAccess::granted('990000101'), 'user_id'));
        self::assertSame([], StatsAccess::granted('990000102'));
        self::assertSame([], StatsAccess::granted('990000001'), 'A streamer\'s own channel is never a grant.');

        StatsAccess::revoke($this->b, '990000101');
        self::assertCount(1, StatsAccess::granted('990000101'), 'Another channel cannot remove it.');

        StatsAccess::revoke($this->a, '990000101');
        self::assertSame([], StatsAccess::granted('990000101'));
        self::assertSame('ui.stats_access.bad_login', StatsAccess::grant($this->a, 'not a login!'));
    }
}
