<?php
declare(strict_types=1);

/** The numbers across channels appear only with enough channels behind them, and point to none. */
final class GlobalStatsTest extends DatabaseTestCase
{
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->now = new DateTimeImmutable('2035-05-16 12:00:00 UTC');
    }

    /** A channel with $streams four-hour streams, one a day from Tuesday, 8 May 2035, in one category. */
    private function channel(int $n, int $viewers, string $category = '111', int $streams = 3): int
    {
        $id = $this->createUser('phpunit_global_' . $n);
        $this->pdo->prepare("INSERT INTO twitch_connections (user_id, twitch_user_id, twitch_login, access_token, refresh_token, expires_at, scopes)
            VALUES (?, ?, ?, 'x', 'x', now(), '')")->execute([$id, '98000000' . $n, 'phpunit_global_' . $n]);
        $this->pdo->prepare('INSERT INTO chat_viewers (twitch_user_id, login) VALUES (?, ?)')->execute(['97000000' . $n, 'phpunit_person_' . $n]);

        for ($i = 0; $i < $streams; $i++) {
            $start = (new DateTimeImmutable('2035-05-08 20:00:00 UTC'))->modify("+{$i} days");
            $end   = $start->modify('+4 hours');
            $stmt  = $this->pdo->prepare('INSERT INTO twitch_broadcasts (user_id, twitch_stream_id, started_at, ended_at, last_seen_at, viewer_samples, viewer_total) VALUES (?, ?, ?, ?, ?, 10, ?) RETURNING id');
            $stmt->execute([$id, "g{$n}-{$i}", $start->format(DATE_ATOM), $end->format(DATE_ATOM), $end->format(DATE_ATOM), $viewers * 10]);
            $this->pdo->prepare("INSERT INTO chat_viewer_stats (broadcast_id, user_id, category_id, category_name, viewer_id, messages, watch_seconds, first_seen_at, last_seen_at)
                VALUES (?, ?, ?, ?, ?, 40, 14400, ?, ?)")->execute([(int) $stmt->fetchColumn(), $id, $category, 'Game ' . $category, '97000000' . $n, $start->format(DATE_ATOM), $end->format(DATE_ATOM)]);
        }

        return $id;
    }

    public function testFourChannelsShowNothing(): void
    {
        foreach ([1, 2, 3, 4] as $n) {
            $own = $this->channel($n, $n * 10);
        }

        $this->channel(5, 50, '111', 2);
        $page = GlobalStats::page($own, 'UTC', $this->now);

        self::assertNull($page['channels'], 'The fifth has too few streams to count.');
        self::assertSame([null], array_values(array_unique($page['numbers'])));
        self::assertSame(0.0, $page['heat']['max']);
        self::assertSame([], $page['categories']);
    }

    public function testFiveChannelsShowTheMiddleAndTheAskersOwn(): void
    {
        $own = $this->channel(1, 7);
        $this->channel(2, 10);
        $this->channel(3, 20);
        $this->channel(4, 33);
        $big = $this->channel(5, 9000, '222');
        $page = GlobalStats::page($own, 'UTC', $this->now);

        self::assertSame('5–9', $page['channels']);
        self::assertSame(21.0, $page['numbers']['viewers'], 'The highest and lowest are left out; no channel has this number.');
        self::assertSame(4.0, $page['numbers']['length']);
        self::assertSame(7.0, $page['own']['viewers']);
        self::assertSame([], $page['categories'], 'Four channels in one category and one in another are too few.');
        self::assertGreaterThan(0, $page['heat']['hours'][2][21]);
        self::assertStringNotContainsString('9000', (string) json_encode($page));
        self::assertStringNotContainsString('phpunit_global', (string) json_encode($page));
        self::assertNull(GlobalStats::page($big + 1000, 'UTC', $this->now)['own']);
    }

    public function testACategoryNeedsFiveChannelsAndIgnoredChannelsDoNotCount(): void
    {
        foreach ([1, 2, 3, 4, 5] as $n) {
            $own = $this->channel($n, 10);
        }

        self::assertSame([['category' => 'Game 111', 'channels' => '5–9', 'lift' => 0.0, 'own' => 0.0]], GlobalStats::page($own, 'UTC', $this->now)['categories']);

        $this->pdo->exec("INSERT INTO stats_ignored_accounts (login) VALUES ('phpunit_global_1')");
        self::assertNull(GlobalStats::page($own, 'UTC', $this->now)['channels']);
    }

    public function testThePeriodMovesOnlyOnMondays(): void
    {
        [$from, $to] = GlobalStats::window(new DateTimeImmutable('2035-05-20 23:59:00 UTC'));
        self::assertSame('2035-05-14', $to->format('Y-m-d'));
        self::assertSame(GlobalStats::DAYS, $from->diff($to)->days);
        self::assertSame('2035-05-21', GlobalStats::window(new DateTimeImmutable('2035-05-21 00:00:00 UTC'))[1]->format('Y-m-d'));
    }
}
