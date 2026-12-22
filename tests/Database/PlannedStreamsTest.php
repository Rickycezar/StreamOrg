<?php
declare(strict_types=1);

/**
 * Streams group the contents starting inside them, and every dated
 * content has one: the database makes an automatic stream around a
 * content left outside, fits it to its contents and drops it once empty.
 * Moving a stream moves its planned contents along; its contents can be
 * reordered and placed. Finishing a live content ends it and names the
 * next one of its stream. Overlaps: see LivePlannerTest.
 */
final class PlannedStreamsTest extends DatabaseTestCase
{
    private int $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->createUser('phpunit_planned_' . bin2hex(random_bytes(3)));
        $this->pdo->exec("UPDATE users SET timezone = 'America/Sao_Paulo' WHERE id = {$this->user}");
    }

    private function content(string $at, string $status = 'planned', int $minutes = 60): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO streams (user_id, streaming_platform_id, title, status, scheduled_start, planned_minutes)
             VALUES (?, (SELECT id FROM streaming_platforms WHERE code = 'twitch'), 'Game', ?, ?, ?) RETURNING id"
        );
        $stmt->execute([$this->user, $status, $at, $minutes]);

        return (int) $stmt->fetchColumn();
    }

    private function plan(string $from, string $to, ?string $title = null): int
    {
        return PlannedStreams::save($this->user, null, [
            'start' => new DateTimeImmutable($from), 'end' => new DateTimeImmutable($to), 'title' => $title,
            'category' => [null, null], 'tags' => [], 'pin' => null,
        ]);
    }

    private function span(int $stream): string
    {
        $row = PlannedStreams::find($this->user, $stream);

        return $row === null ? 'gone' : gmdate('d H:i', strtotime($row['start'])) . '-' . gmdate('d H:i', strtotime($row['end']));
    }

    /** @return list<array{0:string, 1:bool, 2:list<int>}> each stream between two moments: its span, whether automatic, its contents */
    private function streams(string $from, string $to): array
    {
        return array_map(
            static fn (array $s): array => [gmdate('d H:i', strtotime($s['start'])) . '-' . gmdate('d H:i', strtotime($s['end'])), $s['auto'], $s['contents']],
            PlannedStreams::between($this->user, new DateTimeImmutable($from), new DateTimeImmutable($to))
        );
    }

    private function startOf(int $content): string
    {
        $stmt = $this->pdo->prepare("SELECT to_char(scheduled_start AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI') FROM streams WHERE id = ?");
        $stmt->execute([$content]);

        return (string) $stmt->fetchColumn();
    }

    public function testEveryDatedContentHasAStream(): void
    {
        $night  = $this->plan('2030-01-05 23:00+00', '2030-01-06 05:00+00', 'Marathon');
        $first  = $this->content('2030-01-05 23:00+00');
        $second = $this->content('2030-01-06 03:30+00');
        $loose  = $this->content('2030-01-06 15:00+00');
        $loose2 = $this->content('2030-01-06 15:30+00', 'planned', 90);
        $this->content('2030-01-06 20:00+00', 'cancelled');
        $this->pdo->exec("INSERT INTO streams (user_id, streaming_platform_id, title, status) VALUES ({$this->user}, (SELECT id FROM streaming_platforms WHERE code = 'twitch'), 'Undated', 'planned')");

        self::assertSame([
            ['05 23:00-06 05:00', false, [$first, $second]],
            ['06 15:00-06 17:00', true, [$loose, $loose2]],
        ], $this->streams('2030-01-05 00:00+00', '2030-01-08 00:00+00'), 'Past midnight still in the planned one; the loose ones get an automatic one fitted to them; cancelled and undated have none.');

        self::assertSame('Marathon', PlannedStreams::find($this->user, $night)['title']);
    }

    public function testAnAutomaticStreamFollowsItsContentsAndGoesWhenEmpty(): void
    {
        $a = $this->content('2030-02-06 15:00+00', 'planned', 60);
        $b = $this->content('2030-02-06 15:30+00', 'planned', 60);
        [$auto] = PlannedStreams::between($this->user, new DateTimeImmutable('2030-02-06 00:00+00'), new DateTimeImmutable('2030-02-07 00:00+00'));
        self::assertSame('06 15:00-06 16:30', $this->span($auto['id']));

        $this->pdo->exec("UPDATE streams SET scheduled_start = '2030-02-06 19:00+00' WHERE id = {$a}");
        self::assertSame('06 15:30-06 16:30', $this->span($auto['id']), 'It shrinks to what is left in it.');
        self::assertSame([['06 15:30-06 16:30', true, [$b]], ['06 19:00-06 20:00', true, [$a]]], $this->streams('2030-02-06 00:00+00', '2030-02-07 00:00+00'));

        $this->pdo->exec("UPDATE streams SET status = 'cancelled' WHERE id = {$b}");
        self::assertSame('gone', $this->span($auto['id']), 'Empty, it goes.');

        $own = $this->plan('2030-02-07 20:00+00', '2030-02-07 22:00+00');
        $c   = $this->content('2030-02-07 20:00+00');
        $this->pdo->exec("DELETE FROM streams WHERE id = {$c}");
        self::assertSame('07 20:00-07 22:00', $this->span($own), 'The creator\'s own stream stays, empty.');
    }

    public function testStreamsNeverOverlapAndTagsAreChecked(): void
    {
        $this->plan('2030-01-05 20:00+00', '2030-01-05 23:00+00');

        try {
            $this->plan('2030-01-05 22:00+00', '2030-01-06 01:00+00');
            self::fail('Saved an overlapping stream.');
        } catch (LiveConflict $c) {
            self::assertCount(4, $c->info['options']);
        }

        $this->plan('2030-01-05 23:00+00', '2030-01-06 01:00+00');

        try {
            PlannedStreams::fromInput(['tags' => 'Brasil, Chill Vibes'], new DateTimeImmutable('2030-01-07 20:00'), new DateTimeImmutable('2030-01-07 22:00'), [null, null]);
            self::fail('A tag with a space was split or taken.');
        } catch (UserError $e) {
            self::assertStringContainsString('Chill Vibes', $e->getMessage());
        }

        $this->expectException(UserError::class);
        PlannedStreams::fromInput(['tags' => 'Brasil, not-a-tag'], new DateTimeImmutable('2030-01-07 20:00'), new DateTimeImmutable('2030-01-07 22:00'), [null, null]);
    }

    public function testMovingAStreamMovesItsPlannedContentsAlong(): void
    {
        $stream = $this->plan('2030-01-05 20:00+00', '2030-01-05 23:00+00');
        $a      = $this->content('2030-01-05 20:00+00');
        $b      = $this->content('2030-01-05 21:30+00');
        $after  = $this->content('2030-01-05 23:00+00');

        PlannedStreams::move($this->user, $stream, new DateTimeImmutable('2030-01-07 19:00+00'));

        self::assertSame('2030-01-07 19:00', $this->startOf($a));
        self::assertSame('2030-01-07 20:30', $this->startOf($b));
        self::assertSame('2030-01-05 23:00', $this->startOf($after), 'Content after the end is not the stream\'s.');

        $this->content('2030-01-07 20:00+00', 'live');

        $this->expectException(UserError::class);
        PlannedStreams::move($this->user, $stream, new DateTimeImmutable('2030-01-08 19:00+00'));
    }

    public function testAStreamPlannedAroundAutomaticOnesTakesThemIn(): void
    {
        $a = $this->content('2030-03-06 15:00+00');
        $b = $this->content('2030-03-06 19:00+00');

        $id = $this->plan('2030-03-06 14:00+00', '2030-03-06 22:00+00', 'Day');
        self::assertSame([['06 14:00-06 22:00', false, [$a, $b]]], $this->streams('2030-03-06 00:00+00', '2030-03-07 00:00+00'), 'Both automatic streams inside it are taken in, without asking.');

        $this->plan('2030-03-07 15:00+00', '2030-03-07 20:00+00', 'Other');
        $this->content('2030-03-07 18:00+00');
        $this->expectException(LiveConflict::class);
        PlannedStreams::save($this->user, $id, [
            'start' => new DateTimeImmutable('2030-03-06 14:00+00'), 'end' => new DateTimeImmutable('2030-03-07 16:00+00'),
            'title' => 'Day', 'category' => [null, null], 'tags' => [], 'pin' => null,
        ]);
    }

    public function testDeletingAStreamKeepsItsContentsInAnAutomaticOne(): void
    {
        $id = $this->plan('2030-04-06 14:00+00', '2030-04-06 22:00+00', 'Day');
        $a  = $this->content('2030-04-06 15:00+00');

        PlannedStreams::delete($this->user, $id);
        $stream = PlannedStreams::find($this->user, $id);
        self::assertTrue($stream['auto']);
        self::assertNull($stream['title']);
        self::assertSame([['06 15:00-06 16:00', true, [$a]]], $this->streams('2030-04-06 00:00+00', '2030-04-07 00:00+00'), 'Untitled, fitted to its contents.');

        $empty = $this->plan('2030-04-08 14:00+00', '2030-04-08 22:00+00');
        PlannedStreams::delete($this->user, $empty);
        self::assertNull(PlannedStreams::find($this->user, $empty));
    }

    public function testResizingAStreamKeepsTheContentsWhereTheyAre(): void
    {
        $stream = $this->plan('2030-05-05 20:00+00', '2030-05-05 23:00+00');
        $inside = $this->content('2030-05-05 21:00+00', 'planned', 60);
        $out    = $this->content('2030-05-05 22:00+00', 'planned', 60);
        $this->plan('2030-05-06 02:00+00', '2030-05-06 04:00+00');

        PlannedStreams::resize($this->user, $stream, new DateTimeImmutable('2030-05-05 20:00+00'), new DateTimeImmutable('2030-05-05 22:00+00'));
        self::assertSame([['05 20:00-05 22:00', false, [$inside]], ['05 22:00-05 23:00', true, [$out]]], $this->streams('2030-05-05 00:00+00', '2030-05-06 00:00+00'), 'The one left out gets a stream of its own.');

        try {
            PlannedStreams::resize($this->user, $stream, new DateTimeImmutable('2030-05-05 20:00+00'), new DateTimeImmutable('2030-05-06 03:00+00'));
            self::fail('Resized onto another stream without asking.');
        } catch (LiveConflict) {
            self::assertSame('05 20:00-05 22:00', $this->span($stream));
        }

        $this->expectException(UserError::class);
        PlannedStreams::resize($this->user, $stream, new DateTimeImmutable('2030-05-05 21:00+00'), new DateTimeImmutable('2030-05-05 21:00+00'));
    }

    public function testAStreamEdgeNeverCutsAContent(): void
    {
        $stream = $this->plan('2030-07-05 18:00+00', '2030-07-05 23:00+00');
        $this->content('2030-07-05 19:00+00', 'planned', 120);
        $this->content('2030-07-05 21:00+00', 'planned', 120);
        $span = fn (): string => substr($this->span($stream), 3, 5) . '-' . substr($this->span($stream), -5);

        PlannedStreams::resize($this->user, $stream, new DateTimeImmutable('2030-07-05 18:00+00'), new DateTimeImmutable('2030-07-05 22:30+00'));
        self::assertSame('18:00-23:00', $span(), 'Closer to its end: the content stays in.');

        PlannedStreams::resize($this->user, $stream, new DateTimeImmutable('2030-07-05 18:00+00'), new DateTimeImmutable('2030-07-05 21:30+00'));
        self::assertSame('18:00-21:00', $span(), 'Closer to its start: the content is left out.');

        PlannedStreams::resize($this->user, $stream, new DateTimeImmutable('2030-07-05 19:45+00'), new DateTimeImmutable('2030-07-05 21:00+00'));
        self::assertSame('19:00-21:00', $span(), 'The start too.');
    }

    public function testReorderingKeepsThePlaces(): void
    {
        $stream = $this->plan('2030-08-05 20:00+00', '2030-08-06 00:00+00');
        $a = $this->content('2030-08-05 20:00+00', 'planned', 60);
        $b = $this->content('2030-08-05 21:30+00', 'planned', 120);
        $c = $this->content('2030-08-05 23:30+00', 'planned', 30);

        PlannedStreams::reorder($this->user, $stream, [$c, $a, $b]);
        self::assertSame(['2030-08-05 20:00', '2030-08-05 21:00', '2030-08-05 22:00'], [$this->startOf($c), $this->startOf($a), $this->startOf($b)], 'From the first start, own lengths, the gaps of the places.');
        self::assertSame('05 20:00-06 00:00', $this->span($stream));

        $this->pdo->exec("UPDATE streams SET status = 'done' WHERE id = {$c}");
        $this->expectException(UserError::class);
        PlannedStreams::reorder($this->user, $stream, [$a, $c, $b]);
    }

    public function testPlacingAContentInAStream(): void
    {
        $stream = $this->plan('2030-09-05 20:00+00', '2030-09-05 23:00+00');
        $a = $this->content('2030-09-05 20:00+00', 'planned', 60);
        $b = $this->content('2030-09-05 21:00+00', 'planned', 60);
        $x = $this->content('2030-09-10 10:00+00', 'planned', 60);

        PlannedStreams::place($this->user, $x, $stream, 1);
        self::assertSame(['2030-09-05 20:00', '2030-09-05 21:00', '2030-09-05 22:00'], [$this->startOf($a), $this->startOf($x), $this->startOf($b)], 'Where the one before ends; the next ones move later to fit.');
        self::assertSame([], $this->streams('2030-09-10 00:00+00', '2030-09-11 00:00+00'), 'Its old automatic stream went.');

        $y = $this->content('2030-09-12 10:00+00', 'planned', 120);
        PlannedStreams::place($this->user, $y, $stream, 9);
        self::assertSame('2030-09-05 23:00', $this->startOf($y));
        self::assertSame('05 20:00-06 01:00', $this->span($stream), 'At the end, the stream grows to hold it.');

        $this->pdo->exec("UPDATE streams SET status = 'done' WHERE id = {$x}");
        $this->expectException(UserError::class);
        PlannedStreams::place($this->user, $y, $stream, 1);
    }

    public function testFinishingAContentEndsItAndNamesTheNextOneOfItsStream(): void
    {
        $plan  = $this->plan('2031-03-04 19:00-03', '2031-03-05 01:00-03', 'Noite');
        $live  = $this->content('2031-03-04 20:00-03', 'live');
        $done  = $this->content('2031-03-04 20:30-03', 'done');
        $next  = $this->content('2031-03-04 23:00-03');
        $later = $this->content('2031-03-05 00:00-03');
        $loose = $this->content('2031-03-04 10:00-03');
        $other = $this->content('2031-03-04 10:30-03');

        self::assertSame($plan, PlannedStreams::holding($this->user, '2031-03-05 00:15-03')['id'], 'Past midnight, still inside the stream.');
        self::assertNull(PlannedStreams::holding($this->user, '2031-03-05 01:00-03'), 'Its end is not inside it.');

        self::assertSame($next, PlannedStreams::nextContent($this->user, $live), 'Done ones are skipped; the earliest planned one is next.');
        self::assertSame($later, PlannedStreams::nextContent($this->user, $next));
        self::assertNull(PlannedStreams::nextContent($this->user, $later));
        self::assertSame($other, PlannedStreams::nextContent($this->user, $loose), 'Within their automatic stream too.');
        self::assertNotNull($done);

        $result = TwitchPush::finish($this->user, $live);
        self::assertSame($next, $result['next']);
        self::assertNotNull($result['error'], 'No Twitch connection: the content still finishes, and the error comes back.');
        self::assertSame('done', $this->pdo->query("SELECT status FROM streams WHERE id = {$live}")->fetchColumn());
        self::assertNotNull($this->pdo->query("SELECT ended_at FROM streams WHERE id = {$live}")->fetchColumn());

        $this->expectException(UserError::class);
        TwitchPush::finish($this->user, $next);
    }

    public function testAStreamWithNothingOfItsOwnHasNothingToSend(): void
    {
        $plan = $this->plan('2031-04-04 19:00-03', '2031-04-04 23:00-03');

        self::assertNull(TwitchPush::streamPlan($this->user, PlannedStreams::find($this->user, $plan)));
    }
}
