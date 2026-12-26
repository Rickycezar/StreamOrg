<?php
declare(strict_types=1);

/** Twitch by the hour: what is added up, how it is stored, and which hour each comparison uses. */
final class TwitchHoursTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec('DELETE FROM twitch_category_hours');
        $this->pdo->exec('DELETE FROM twitch_hour_runs');
        ChannelStats::useTimezone('UTC');
    }

    /** Stores an hour as if collected five minutes into it: category => [viewers of each stream, those in Portuguese]. */
    private function hour(string $at, array $categories): void
    {
        $streams = [];

        foreach ($categories as $id => [$others, $portuguese]) {
            foreach (['en' => $others, 'pt' => $portuguese] as $language => $list) {
                foreach ($list as $viewers) {
                    $streams[] = ['category' => (string) $id, 'viewers' => $viewers, 'language' => $language];
                }
            }
        }

        $hour   = new DateTimeImmutable($at . ' UTC');
        $levels = TwitchHours::levels(array_map('strval', array_keys($categories)), $streams);
        TwitchHours::store($hour, $hour->modify('+5 minutes'), $levels, 60);
    }

    public function testLevelsAddUpEveryStreamAndTellPortugueseApart(): void
    {
        $levels = TwitchHours::levels(['7', '8'], [
            ['category' => '7', 'viewers' => 100, 'language' => 'en'],
            ['category' => '7', 'viewers' => 10, 'language' => 'pt'],
            ['category' => '7', 'viewers' => 0, 'language' => 'pt'],
            ['category' => '9', 'viewers' => 999, 'language' => 'pt'],
        ]);

        self::assertEquals(['all' => ['streams' => 3, 'viewers' => 110, 'median' => 10], 'pt' => ['streams' => 2, 'viewers' => 10, 'median' => 5]], $levels[7]);
        self::assertSame(0, $levels[8]['all']['streams']);
        self::assertNull($levels[8]['all']['median']);
        self::assertSame(3, $levels[0]['all']['streams'], 'A category that was not asked for does not count.');
    }

    public function testAPeriodAveragesItsHoursAndUsesTheClosestWhenItHasNone(): void
    {
        $this->hour('2035-05-10 20:00', [7 => [[30, 10], [6]], 8 => [[], []]]);
        $this->hour('2035-05-10 14:00', [7 => [[8], []], 8 => [[50], []]]);
        $day = TwitchLevel::period(['7', '8', '9'], new DateTimeImmutable('2035-05-10 00:00 UTC'), new DateTimeImmutable('2035-05-10 23:00 UTC'));

        self::assertEqualsWithDelta((46 / 3 + 8) / 2, $day['7']['all']['average'], 0.0001);
        self::assertEqualsWithDelta(2.0, $day['7']['all']['streams'], 0.0001);
        self::assertEqualsWithDelta(6.0, $day['7']['pt']['average'], 0.0001);
        self::assertEqualsWithDelta(0.5, $day['8']['all']['streams'], 0.0001, 'An hour with nobody live counts as none.');
        self::assertNull($day['8']['pt']);
        self::assertNull($day['9']['all']);

        $before = TwitchLevel::period(['7'], new DateTimeImmutable('2035-01-01 UTC'), new DateTimeImmutable('2035-02-01 UTC'));
        self::assertEqualsWithDelta(8.0, $before['7']['all']['average'], 0.0001, 'From before the first collection: the oldest one.');
        self::assertStringStartsWith('2035-05-10', (new DateTimeImmutable($before['7']['all']['far']))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i'));
    }

    public function testALiveIsComparedWithItsOwnHours(): void
    {
        $user = $this->createUser('phpunit_hours');
        $live = $this->pdo->prepare("INSERT INTO twitch_broadcasts (user_id, twitch_stream_id, started_at, ended_at, last_seen_at) VALUES (?, 'h1', '2035-05-10 19:30+00', '2035-05-10 21:30+00', '2035-05-10 21:30+00') RETURNING id");
        $live->execute([$user]);
        $id = (int) $live->fetchColumn();
        $this->pdo->exec("INSERT INTO twitch_broadcast_minutes (broadcast_id, minute, viewers, category_id, category_name)
            SELECT {$id}, m, CASE WHEN m < 60 THEN 10 ELSE 20 END, '7', 'Seven' FROM generate_series(0, 119) m");

        $this->hour('2035-05-10 20:00', [7 => [[100], []]]);
        $this->hour('2035-05-10 21:00', [7 => [[200], []]]);
        $this->hour('2035-05-10 22:00', [7 => [[9000], []]]);
        $this->hour('2035-05-12 09:00', [7 => [[], [4]]]);

        [$row] = TwitchLevel::stream(StatsScope::channel($user), ['id' => $id, 'user_id' => $user, 'avg_viewers' => 15.0], []);

        self::assertSame('Seven', $row['category']);
        self::assertEqualsWithDelta(15.0, $row['own'], 0.0001);
        self::assertEqualsWithDelta(150.0, $row['all']['average'], 0.0001, 'Half its minutes are closest to 20:00, half to 21:00.');
        self::assertNull($row['all']['far']);
        self::assertEqualsWithDelta(4.0, $row['pt']['average'], 0.0001);
        self::assertNotNull($row['pt']['far'], 'Portuguese was only seen two days later.');
        self::assertSame([], TwitchLevel::stream(StatsScope::channel($user + 1), ['id' => $id, 'user_id' => $user, 'avg_viewers' => 15.0], []));
    }

    public function testOldHoursAreDeletedAfterTwelveMonths(): void
    {
        $this->hour('2034-05-09 20:00', [7 => [[1], []]]);
        $this->hour('2034-05-11 20:00', [7 => [[1], []]]);
        TwitchHours::prune(new DateTimeImmutable('2035-05-10 20:00 UTC'));

        self::assertSame(1, (int) $this->pdo->query('SELECT count(*) FROM twitch_hour_runs')->fetchColumn());
        self::assertSame(['2034-05-11'], $this->pdo->query('SELECT DISTINCT day FROM twitch_category_hours')->fetchAll(PDO::FETCH_COLUMN));
    }
}
