<?php
declare(strict_types=1);

/**
 * One live in detail: only its own channel sees it, the chat is followed
 * through the live's time, and each person shows whether they were new,
 * followed or came with a raid.
 */
final class StreamStatsTest extends DatabaseTestCase
{
    public function testALiveInDetailStaysInItsChannel(): void
    {
        $host  = $this->createUser('phpunit_stream_host');
        $other = $this->createUser('phpunit_stream_other');
        ChannelStats::useTimezone('UTC');

        $this->pdo->exec("INSERT INTO chat_viewers (twitch_user_id, login, display_name) VALUES ('ps-1', 'ps_1', 'Old'), ('ps-2', 'ps_2', 'Raided'), ('ps-3', 'ps_3', 'Late')");
        $old  = (int) $this->pdo->query("INSERT INTO twitch_broadcasts (user_id, twitch_stream_id, started_at, ended_at, viewer_samples, viewer_total, peak_viewers)
                                         VALUES ({$host}, 'ps-a', now() - interval '3 days', now() - interval '3 days' + interval '1 hour', 60, 600, 15) RETURNING id")->fetchColumn();
        $live = (int) $this->pdo->query("INSERT INTO twitch_broadcasts (user_id, twitch_stream_id, started_at, ended_at, viewer_samples, viewer_total, peak_viewers)
                                         VALUES ({$host}, 'ps-b', now() - interval '2 hours', now() - interval '30 minutes', 90, 1800, 30) RETURNING id")->fetchColumn();

        $seen = function (int $broadcast, string $viewer, string $from, string $to, int $seconds, int $messages, string $category = '1') use ($host): void {
            $this->pdo->prepare(
                "INSERT INTO chat_viewer_stats (broadcast_id, user_id, viewer_id, category_id, category_name, watch_seconds, messages, first_seen_at, last_seen_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, now() - ?::interval, now() - ?::interval)"
            )->execute([$broadcast, $host, $viewer, $category, 'Game ' . $category, $seconds, $messages, $from, $to]);
        };

        $seen($old, 'ps-1', '3 days', '3 days', 3000, 4);
        $seen($live, 'ps-1', '118 minutes', '31 minutes', 5000, 6);
        $seen($live, 'ps-2', '88 minutes', '60 minutes', 1600, 0, '2');
        $seen($live, 'ps-3', '50 minutes', '31 minutes', 1100, 2, '2');

        $this->pdo->exec(
            "INSERT INTO channel_events (user_id, at, type, actor_id, actor_login, actor_name, amount) VALUES
             ({$host}, now() - interval '90 minutes', 'raid', 'tw-r', 'raider', 'Raider', 12),
             ({$host}, now() - interval '80 minutes', 'follow', 'ps-2', 'ps_2', 'Raided', NULL),
             ({$host}, now() - interval '40 minutes', 'cheer', 'ps-3', 'ps_3', 'Late', 300),
             ({$host}, now() - interval '5 days', 'follow', 'ps-x', 'ps_x', 'Before', NULL)"
        );

        self::assertNull(ChannelStats::broadcast(StatsScope::channel($other), $live), 'Another channel cannot open it.');

        $scope = StatsScope::channel($host);
        $data  = ChannelStats::broadcast($scope, $live);
        self::assertSame($host, $data['user_id']);
        self::assertSame(3, $data['chatters']);
        self::assertSame(1, $data['follows']);

        $before = StreamStats::before($scope, $data);
        self::assertSame(1, $before['lives']);
        self::assertSame(1.0, $before['chatters']);

        $around = StreamStats::neighbours($scope, $data);
        self::assertSame($old, $around['prev']['id']);
        self::assertNull($around['next']);

        $detail = StreamStats::detail($scope, $data);
        $by     = array_column($detail['viewers'], null, 'id');

        self::assertFalse($by['ps-1']['is_new']);
        self::assertSame(1, $by['ps-1']['before']);
        self::assertTrue($by['ps-2']['is_new']);
        self::assertSame('Raider', $by['ps-2']['raid'], 'First seen two minutes after the raid.');
        self::assertTrue($by['ps-2']['followed']);
        self::assertNull($by['ps-3']['raid']);
        self::assertSame(300, $by['ps-3']['bits']);

        self::assertSame(['new' => 2, 'returning' => 1, 'subs' => 0, 'gifted' => 0, 'bits' => 300, 'raid_viewers' => 12, 'supporters' => 1], $detail['totals']);
        self::assertSame(['raid', 'follow', 'cheer'], array_column($detail['events'], 'type'), 'Only the live\'s own events, in order.');
        self::assertSame(['Game 1', 'Game 2'], array_column($detail['categories'], 'name'));

        $tl = $detail['timeline'];
        self::assertSame(300, $tl['step']);
        self::assertSame(3, array_sum($tl['arrived']));
        self::assertSame(2, max($tl['present']), 'Raided left before Late came, so never all three at once.');
        self::assertSame(1, array_sum($tl['follows']));
        self::assertSame(12, array_sum($tl['raids']));
        self::assertSame(300, array_sum($tl['bits']));
        self::assertNull($detail['minutes'], 'Recorded before minute-by-minute tracking.');
        self::assertNull($by['ps-1']['present']);

        $this->pdo->exec(
            "INSERT INTO twitch_broadcast_minutes (broadcast_id, minute, viewers, chatters, messages, talkers, category_id, category_name) VALUES
             ({$live}, 0, 20, 2, 3, 1, '1', 'Game 1'), ({$live}, 1, 22, 3, 0, 0, '1', 'Game 1'),
             ({$live}, 2, 25, 4, 6, 2, '2', 'Game 2'), ({$live}, 3, 21, 1, 1, 1, '1', 'Game 1')"
        );
        $this->pdo->exec("INSERT INTO chat_viewer_timelines (broadcast_id, viewer_id, present, said) VALUES ({$live}, 'ps-1', B'1101', '{0,3,3,1}')");

        $detail = StreamStats::detail($scope, $data);
        $mm     = $detail['minutes'];
        self::assertSame(1, $mm['step']);
        self::assertSame([2.0, 3.0, 4.0, 1.0], array_slice($mm['chatters'], 0, 4));
        self::assertSame([3, 0, 6, 1], array_slice($mm['messages'], 0, 4));
        self::assertArrayNotHasKey('viewers', $mm, 'Twitch\'s viewer count per minute is kept, not shown yet.');

        self::assertSame(['Game 1', 'Game 2', 'Game 1'], array_column($detail['runs'], 'category'), 'A category played twice shows twice.');
        $first = $detail['runs'][0];
        self::assertSame([2, 3, 3, 1], [$first['start'], $first['end'], $first['peak'], $first['talkers']], 'People in the chat at its start, end and most; most chatting at once.');
        self::assertSame(1.5, $detail['runs'][0]['per_minute']);

        $ana = array_column($detail['viewers'], null, 'id')['ps-1'];
        self::assertSame('1101', $ana['present']);
        self::assertSame([0, 3, 3, 1], $ana['said']);

        $insights = array_column(StreamInsights::for($scope, $data, $before, $detail, StreamStats::neighbours($scope, $data)), 'text');
        self::assertContains(sprintf(__('ui.stream_insights.raid'), '1', 'Raider', '0', '1'), $insights, 'Raided came with the raid, left before 30 minutes and followed.');
        self::assertContains(sprintf(__('ui.stream_insights.newcomers'), '2', '0', '1'), $insights);
        self::assertContains(sprintf(__('ui.stream_insights.compare_up'), __('ui.stream_insights.m_chatters'), StatsView::num(200, 'pct'), '3', '1'), $insights);
    }
}
