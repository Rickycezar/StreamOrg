<?php
declare(strict_types=1);

/** Administration → Usage: the page-view log, the bot's kept totals, and the numbers with and without administrators. */
final class UsageTest extends DatabaseTestCase
{
    public function testPathsFallIntoAreas(): void
    {
        self::assertSame('home', UsageLog::area('/'));
        self::assertSame('planning', UsageLog::area('/content/calendar'));
        self::assertSame('vault', UsageLog::area('/keys'));
        self::assertSame('game', UsageLog::area('/me/game'));
        self::assertSame('viewer', UsageLog::area('/me'));
        self::assertSame('admin', UsageLog::area('/admin/usage/bot'));
        self::assertSame('other', UsageLog::area('/sorteio-batalha'));
    }

    public function testPageViewsAddUpPerPersonAreaAndDay(): void
    {
        $user = $this->createUser('phpunit_usage_pages');
        $this->pdo->exec("INSERT INTO viewers (twitch_user_id, twitch_login, display_name) VALUES ('phpunit-v-1', 'phpunit_viewer_u', 'V')");
        $viewer = (int) $this->pdo->lastInsertId();

        UsageLog::hit($user, null, 'planning');
        UsageLog::hit($user, null, 'planning');
        UsageLog::hit($user, null, 'vault');
        UsageLog::hit(null, $viewer, 'game');

        $rows = $this->pdo->query("SELECT coalesce(user_id, 0), coalesce(viewer_id, 0), area, hits FROM usage_days WHERE user_id = $user OR viewer_id = $viewer ORDER BY area")->fetchAll(PDO::FETCH_NUM);

        self::assertSame([[0, $viewer, 'game', 1], [$user, 0, 'planning', 2], [$user, 0, 'vault', 1]], $rows);
    }

    public function testCountersAddRequestsAndItems(): void
    {
        UsageLog::count('phpunit_kind', 'boss-draw:chan', 3);
        UsageLog::count('phpunit_kind', 'boss-draw:chan', 2);

        self::assertSame([2, 5], array_map('intval', $this->pdo->query("SELECT hits, items FROM usage_counters WHERE kind = 'phpunit_kind'")->fetch(PDO::FETCH_NUM)));
    }

    public function testAdministratorsAreLeftOutUnlessAsked(): void
    {
        $without = (new UsageStats(7, false))->planning()['kpis']['created'][0];
        $with    = (new UsageStats(7, true))->planning()['kpis']['created'][0];

        $streamer = $this->createUser('phpunit_usage_streamer');
        $admin    = $this->createUser('phpunit_usage_admin');
        $this->pdo->exec("UPDATE users SET role = 'admin' WHERE id = $admin");

        foreach ([$streamer, $admin, $admin] as $owner) {
            $this->pdo->exec("INSERT INTO streams (user_id, streaming_platform_id, title, status) VALUES ($owner, (SELECT min(id) FROM streaming_platforms), 'phpunit usage', 'planned')");
        }

        self::assertSame($without + 1, (new UsageStats(7, false))->planning()['kpis']['created'][0]);
        self::assertSame($with + 3, (new UsageStats(7, true))->planning()['kpis']['created'][0]);

        $day = array_column((new UsageStats(7, false))->day(date('Y-m-d'), 1), null, 'id');
        self::assertArrayHasKey($streamer, $day);
        self::assertArrayNotHasKey($admin, $day);
        self::assertSame(1, (int) $day[$streamer]['contents']);
    }

    public function testTheBotsDailyTotalsAreKeptOnceEach(): void
    {
        $user = $this->createUser('phpunit_usage_bot');
        $this->pdo->exec("DELETE FROM usage_counters WHERE kind LIKE 'bot:%' AND day = current_date - 1");

        foreach (['Answered a shoutout to x', 'Gave a raid shoutout to y', 'Answered !lia', 'Posted a timed message', 'Answered a watch streak of 10'] as $message) {
            $this->pdo->prepare("INSERT INTO bot_log (user_id, level, message, at) VALUES (?, 'info', ?, current_date - 1 + interval '12 hours')")->execute([$user, $message]);
        }
        $this->pdo->prepare("INSERT INTO bot_log (user_id, level, message, at) VALUES (?, 'warn', 'Twitch did not post the reply', current_date - 1 + interval '13 hours')")->execute([$user]);

        UsageStats::rollupBot(true);
        UsageStats::rollupBot(true);

        $kept = $this->pdo->query("SELECT substr(kind, 5), hits FROM usage_counters WHERE ref = '$user' ORDER BY 1")->fetchAll(PDO::FETCH_KEY_PAIR);
        self::assertSame(['command' => 1, 'problem' => 1, 'shoutout' => 2, 'streak' => 1, 'timer' => 1], array_map('intval', $kept));

        $this->pdo->exec("DELETE FROM bot_log WHERE user_id = $user AND message LIKE '%shoutout to x'");
        UsageStats::rollupBot(true);
        self::assertSame(2, (int) $this->pdo->query("SELECT hits FROM usage_counters WHERE kind = 'bot:shoutout' AND ref = '$user'")->fetchColumn(), 'A partly trimmed day keeps its full total.');

        $this->pdo->exec("DELETE FROM bot_log WHERE user_id = $user");
        $top = array_column((new UsageStats(7, true))->bot()['top'], null, 'id');
        self::assertSame(5, (int) $top[$user]['actions'], 'The kept totals still count once the log is gone.');
        self::assertSame(1, (int) $top[$user]['problem']);
    }

    public function testBucketsArePerDayUpTo90DaysThenPerWeek(): void
    {
        $week = new UsageStats(7, false);
        self::assertCount(7, $week->labels());
        $labels = $week->labels();
        self::assertSame(date('Y-m-d'), end($labels));
        self::assertSame(1, $week->span());

        $year = new UsageStats(365, false);
        self::assertSame(7, $year->span());
        self::assertSame('1', (new DateTimeImmutable($year->labels()[0]))->format('N'), 'Weeks start on Monday.');
        self::assertSame(30, (new UsageStats(12, false))->days, 'An unknown period falls back to 30 days.');
    }
}
