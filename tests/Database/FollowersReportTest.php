<?php
declare(strict_types=1);

/**
 * Administration → a channel's followers and viewers: follower lists read
 * a few pages at a time (StatsFollowers), then crossed with the viewers
 * (FollowersReport): who follows, who followed after coming, and who came
 * with a raid, confirmed by the raider's chat and following the raider.
 */
final class FollowersReportTest extends DatabaseTestCase
{
    private function channel(string $name, string $twitchId, bool $canRead = true): int
    {
        $user = $this->createUser($name);
        $this->pdo->prepare(
            "INSERT INTO twitch_connections (user_id, twitch_user_id, twitch_login, access_token, refresh_token, expires_at, scopes)
             VALUES (?, ?, ?, 'x', 'x', now(), ?)"
        )->execute([$user, $twitchId, $name, $canRead ? 'moderator:read:followers' : '']);

        return $user;
    }

    /** A page reader serving fixed pages, by cursor ('' for the first). */
    private static function pages(array $pages, int $total): callable
    {
        return static function (int $userId, ?string $after) use ($pages, $total): ?array {
            $page = $pages[$after ?? ''] ?? null;

            return $page === null ? null : ['total' => $total, 'cursor' => $page[1], 'rows' => array_map(
                static fn (array $f): array => ['id' => $f[0], 'login' => $f[0], 'followed_at' => $f[1]],
                $page[0]
            )];
        };
    }

    private function seen(int $broadcast, int $user, string $viewer, string $first, int $seconds, int $messages): void
    {
        $this->pdo->prepare(
            "INSERT INTO chat_viewer_stats (broadcast_id, user_id, viewer_id, category_id, watch_seconds, messages, first_seen_at, last_seen_at)
             VALUES (?, ?, ?, '1', ?, ?, now() + ?::interval, now() - interval '5 minutes')"
        )->execute([$broadcast, $user, $viewer, $seconds, $messages, $first]);
    }

    public function testListsAreReadInStepsAndCrossedWithViewersAndRaids(): void
    {
        $host   = $this->channel('phpunit_host', 'tw-ph-host');
        $raider = $this->channel('phpunit_raider', 'tw-ph-raider');
        ChatBot::setChannel($raider, true);

        $this->pdo->exec(
            "INSERT INTO chat_viewers (twitch_user_id, login, display_name) VALUES
             ('ph-v1', 'ph_v1', 'Fan'), ('ph-v2', 'ph_v2', 'Lurker'), ('ph-v3', 'ph_v3', 'Talker'), ('ph-v4', 'ph_v4', 'Convert')"
        );
        $here  = (int) $this->pdo->query("INSERT INTO twitch_broadcasts (user_id, twitch_stream_id, started_at) VALUES ({$host}, 'ph-b1', now() - interval '2 hours') RETURNING id")->fetchColumn();
        $there = (int) $this->pdo->query("INSERT INTO twitch_broadcasts (user_id, twitch_stream_id, started_at) VALUES ({$raider}, 'ph-b2', now() - interval '4 hours') RETURNING id")->fetchColumn();

        $this->pdo->exec(
            "INSERT INTO channel_events (user_id, at, type, actor_id, actor_login, actor_name, amount) VALUES
             ({$host}, now() - interval '60 minutes', 'raid', 'tw-ph-raider', 'phpunit_raider', 'Raider', 12),
             ({$host}, now() - interval '30 minutes', 'raid', 'tw-ph-outside', 'outsider', 'Outsider', 4)"
        );

        $this->seen($here, $host, 'ph-v1', '-110 minutes', 6000, 9);
        $this->seen($here, $host, 'ph-v2', '-57 minutes', 3000, 0);
        $this->seen($here, $host, 'ph-v3', '-28 minutes', 1200, 3);
        $this->seen($here, $host, 'ph-v4', '-100 minutes', 5000, 0);
        $this->pdo->exec("INSERT INTO chat_viewer_stats (broadcast_id, user_id, viewer_id, category_id, watch_seconds, first_seen_at, last_seen_at)
                          VALUES ({$there}, {$raider}, 'ph-v2', '1', 3600, now() - interval '3 hours', now() - interval '62 minutes')");

        self::assertFalse(StatsFollowers::ready($host));
        self::assertSame([], FollowersReport::build($host, 'UTC')['viewers'], 'Nothing is crossed before the list is loaded.');

        StatsFollowers::start($host, $host);
        $state = StatsFollowers::step($host, self::pages([
            ''   => [[['ph-v1', '2025-01-01T00:00:00Z'], ['ph-v4', gmdate('Y-m-d\TH:i:s\Z', time() - 3000)]], 'c1'],
            'c1' => [[['ph-f9', '2025-02-01T00:00:00Z']], null],
        ], 3));
        self::assertTrue($state['done']);
        self::assertSame(3, $state['loaded']);
        self::assertSame(3, $state['total']);

        StatsFollowers::start($raider, $host);
        StatsFollowers::step($raider, self::pages(['' => [[['ph-v2', null]], null]], 1));

        $lists = StatsFollowers::channels($host);
        self::assertSame(['phpunit_host', 'outsider', 'phpunit_raider'], array_column($lists, 'login'), 'The channel, then raiders by raids and the latest first.');
        self::assertTrue($lists[0]['own']);
        self::assertTrue($lists[2]['readable']);
        self::assertTrue($lists[2]['list']['done']);
        self::assertNull($lists[1]['user_id'], 'A raider outside StreamOrg cannot be read.');
        self::assertFalse($lists[1]['readable']);

        $report = FollowersReport::build($host, 'UTC');
        $by     = array_column($report['viewers'], null, 'id');
        $t      = $report['totals'];

        self::assertSame(['ph-v1', 'ph-v4', 'ph-v2', 'ph-v3'], array_keys($by), 'Most time watched first.');
        self::assertSame([4, 2, 2, 1, 1, 2], [$t['viewers'], $t['following'], $t['not'], $t['not_chatted'], $t['not_lurked'], $t['from_raids']]);
        self::assertSame(1, $t['new_follows']);
        self::assertSame([3, 2], [$t['followers'], $t['followers_seen']]);
        self::assertTrue($by['ph-v4']['followed_here'], 'Followed after first being seen.');
        self::assertFalse($by['ph-v1']['followed_here']);
        self::assertNull($by['ph-v1']['raid']);

        self::assertSame('Raider', $by['ph-v2']['raid']['raider_name']);
        self::assertTrue($by['ph-v2']['raid']['confirmed'], 'The raider\'s chat saw them just before.');
        self::assertTrue($by['ph-v2']['raid']['follows_raider']);
        self::assertSame('Outsider', $by['ph-v3']['raid']['raider_name']);
        self::assertNull($by['ph-v3']['raid']['confirmed'], 'Unknown without the bot in the raider\'s chat.');
        self::assertNull($by['ph-v3']['raid']['follows_raider'], 'Unknown without the raider\'s list.');

        self::assertSame(['came' => 1, 'following' => 0, 'followed_here' => 0, 'chatted' => 0, 'follows_raider' => 1], $report['raiders']['tw-ph-raider']);
        self::assertNull($report['raiders']['tw-ph-outside']['follows_raider']);

        self::assertSame(['ph-v2', 'ph-v3'], array_column(FollowersReport::only($report['viewers'], 'not'), 'id'));
    }

    public function testAStepStopsAtTheLimitOrAnErrorAndAStartBeginsAgain(): void
    {
        $host = $this->channel('phpunit_big', 'tw-ph-big');

        StatsFollowers::start($host, $host);
        $state = StatsFollowers::step($host, self::pages(['' => [[['ph-a', null]], 'c1']], StatsFollowers::PAGES_MAX * 100 + 1));
        self::assertNotNull($state['error'], 'Too large a list is not read.');
        self::assertSame(0, $state['loaded']);

        StatsFollowers::start($host, $host);
        $pages = [];
        for ($n = 0; $n < StatsFollowers::PAGES_PER_STEP + 2; $n++) {
            $pages[$n === 0 ? '' : 'c' . $n] = [[['ph-' . $n, null]], $n === StatsFollowers::PAGES_PER_STEP + 1 ? null : 'c' . ($n + 1)];
        }

        $state = StatsFollowers::step($host, self::pages($pages, count($pages)));
        self::assertFalse($state['done'], 'One step reads at most PAGES_PER_STEP pages.');
        self::assertSame(StatsFollowers::PAGES_PER_STEP, $state['loaded']);

        $state = StatsFollowers::step($host, self::pages($pages, count($pages)));
        self::assertTrue($state['done']);
        self::assertSame(count($pages), $state['loaded']);

        StatsFollowers::start($host, $host);
        self::assertSame(0, StatsFollowers::state($host)['loaded']);
        self::assertTrue(StatsFollowers::ready($host), 'The last complete list stays in use while a new load runs.');

        $state = StatsFollowers::step($host, static fn (): ?array => null);
        self::assertNotNull($state['error'], 'A refused page stops the load with its reason.');
        self::assertFalse($state['done']);
        self::assertSame(count($pages), $state['ready_count'], 'A failed load keeps the last complete list.');

        StatsFollowers::start($host, $host);
        $state = StatsFollowers::step($host, self::pages(['' => [[['ph-1', null], ['ph-new', null]], null]], 2));
        self::assertTrue($state['done']);
        self::assertSame(2, $state['ready_count']);
        self::assertEqualsCanonicalizing(['ph-1', 'ph-new'], $this->pdo->query("SELECT follower_id FROM stats_followers WHERE user_id = {$host}")->fetchAll(PDO::FETCH_COLUMN),
            'A complete load drops who no longer follows.');
    }
}
