<?php
declare(strict_types=1);

/** The averages across channels are plain ones, of every channel, and name none. */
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

    public function testEveryChannelCountsOnceAndNothingIsRoundedOrLeftOut(): void
    {
        $own = $this->channel(1, 7);
        $this->channel(2, 10, '111', 1);
        $this->channel(3, 21);
        $big = $this->channel(4, 9000, '222', 12);
        $page = GlobalStats::page($own, 'UTC', $this->now);

        self::assertSame(4, $page['channels']);
        self::assertSame(['average' => 9038 / 4, 'median' => 15.5], $page['numbers']['viewers']);
        self::assertSame(4.0, $page['numbers']['length']['average']);
        self::assertSame(7.0, $page['own']['viewers']);
        self::assertSame([['Game 111', 3], ['Game 222', 1]], array_map(static fn (array $c): array => [$c['category'], $c['channels']], $page['categories']));
        self::assertSame(100.0, $page['heat']['hours'][2][21], 'Tuesday at 21:00: every channel was live that week.');
        self::assertStringNotContainsString('phpunit_global', (string) json_encode($page));
        self::assertNull(GlobalStats::page($big + 1000, 'UTC', $this->now)['own']);
    }

    public function testOneChannelIsEnoughAndIgnoredOnesDoNotCount(): void
    {
        $own = $this->channel(1, 10);
        self::assertSame(['average' => 10.0, 'median' => 10.0], GlobalStats::page($own, 'UTC', $this->now)['numbers']['viewers']);

        $this->pdo->exec("INSERT INTO stats_ignored_accounts (login) VALUES ('phpunit_global_1')");
        $page = GlobalStats::page($own, 'UTC', $this->now);
        self::assertSame(0, $page['channels']);
        self::assertSame([], $page['categories']);
        self::assertSame(0.0, $page['heat']['max']);
    }

    public function testThePeriodMovesOnlyOnMondays(): void
    {
        [$from, $to] = GlobalStats::window(new DateTimeImmutable('2035-05-20 23:59:00 UTC'));
        self::assertSame('2035-05-14', $to->format('Y-m-d'));
        self::assertSame(GlobalStats::DAYS, $from->diff($to)->days);
        self::assertSame('2035-05-21', GlobalStats::window(new DateTimeImmutable('2035-05-21 00:00:00 UTC'))[1]->format('Y-m-d'));
    }
}
