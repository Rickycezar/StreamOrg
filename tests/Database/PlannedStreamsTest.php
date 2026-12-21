<?php
declare(strict_types=1);

/**
 * Planned streams group the contents starting inside them; the rest make
 * one automatic stream per day. Streams never overlap, and moving one
 * moves its planned contents along.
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

    private function startOf(int $content): string
    {
        $stmt = $this->pdo->prepare("SELECT to_char(scheduled_start AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI') FROM streams WHERE id = ?");
        $stmt->execute([$content]);

        return (string) $stmt->fetchColumn();
    }

    public function testContentsGroupIntoPlannedStreamsAndOneAutomaticStreamPerDay(): void
    {
        $night  = $this->plan('2030-01-05 23:00+00', '2030-01-06 05:00+00', 'Marathon');
        $first  = $this->content('2030-01-05 23:00+00');
        $second = $this->content('2030-01-06 03:30+00');
        $loose  = $this->content('2030-01-06 15:00+00');
        $loose2 = $this->content('2030-01-06 18:00+00', 'planned', 90);
        $this->content('2030-01-06 20:00+00', 'cancelled');

        $streams = PlannedStreams::between($this->user, new DateTimeImmutable('2030-01-05 00:00+00'), new DateTimeImmutable('2030-01-08 00:00+00'));

        self::assertSame(['p' . $night, 'd2030-01-06'], array_column($streams, 'key'));
        self::assertSame([$first, $second], $streams[0]['contents'], 'Past midnight, still in the planned stream.');
        self::assertSame('Marathon', $streams[0]['title']);
        self::assertTrue($streams[1]['auto']);
        self::assertSame([$loose, $loose2], $streams[1]['contents'], 'Cancelled content is left out.');
        self::assertSame(strtotime('2030-01-06 19:30+00'), strtotime($streams[1]['end']), 'An automatic stream ends with its last content.');
    }

    public function testStreamsNeverOverlapAndAreChecked(): void
    {
        $this->plan('2030-01-05 20:00+00', '2030-01-05 23:00+00');

        try {
            $this->plan('2030-01-05 22:00+00', '2030-01-06 01:00+00');
            self::fail('Saved an overlapping stream.');
        } catch (UserError) {
            self::assertTrue(true);
        }

        $this->plan('2030-01-05 23:00+00', '2030-01-06 01:00+00');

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

    public function testAnAutomaticStreamBecomesAPlannedOneAndDeletingKeepsTheContents(): void
    {
        $a = $this->content('2030-01-06 15:00+00');
        $b = $this->content('2030-01-06 18:00+00', 'planned', 90);

        $id      = PlannedStreams::materialize($this->user, '2030-01-06');
        $stream  = PlannedStreams::find($this->user, $id);
        $streams = PlannedStreams::between($this->user, new DateTimeImmutable('2030-01-06 00:00+00'), new DateTimeImmutable('2030-01-07 06:00+00'));

        self::assertSame(strtotime('2030-01-06 15:00+00'), strtotime($stream['start']));
        self::assertSame(strtotime('2030-01-06 19:30+00'), strtotime($stream['end']));
        self::assertSame(['p' . $id], array_column($streams, 'key'));
        self::assertSame([$a, $b], $streams[0]['contents']);

        PlannedStreams::delete($this->user, $id);
        $streams = PlannedStreams::between($this->user, new DateTimeImmutable('2030-01-06 00:00+00'), new DateTimeImmutable('2030-01-07 06:00+00'));
        self::assertSame(['d2030-01-06'], array_column($streams, 'key'));
        self::assertSame([$a, $b], $streams[0]['contents']);
    }
}
