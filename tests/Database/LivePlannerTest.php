<?php
declare(strict_types=1);

/**
 * Streams never overlap: a change that would make them meet stops with
 * the four ways out (each tried and rolled back), and goes through once
 * one is chosen. Pushes go as far as needed; streams holding contents
 * that cannot move refuse; a content lands in the stream it starts in,
 * continues or runs into.
 */
final class LivePlannerTest extends DatabaseTestCase
{
    private int $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->createUser('phpunit_lives_' . bin2hex(random_bytes(3)));
    }

    private function content(string $at, int $minutes = 60, string $status = 'planned'): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO streams (user_id, streaming_platform_id, title, status, scheduled_start, planned_minutes)
             VALUES (?, (SELECT id FROM streaming_platforms WHERE code = 'twitch'), 'Game', ?, ?, ?) RETURNING id"
        );
        $stmt->execute([$this->user, $status, $at, $minutes]);

        return (int) $stmt->fetchColumn();
    }

    private function plan(string $from, string $to, ?string $title = null, array $choices = []): int
    {
        return PlannedStreams::save($this->user, null, [
            'start' => new DateTimeImmutable($from), 'end' => new DateTimeImmutable($to), 'title' => $title,
            'category' => [null, null], 'tags' => [], 'pin' => null,
        ], $choices);
    }

    /** Moves a content as the calendar does, with the choices given. */
    private function moveContent(int $id, string $at, ?int $minutes = null, array $choices = []): void
    {
        LivePlanner::run($this->user, $choices, function (PDO $pdo) use ($id, $at, $minutes): void {
            $pdo->prepare('UPDATE streams SET scheduled_start = ?, planned_minutes = coalesce(?, planned_minutes) WHERE id = ?')->execute([$at, $minutes, $id]);
            LivePlanner::fitContent($pdo, $this->user, $id);
        });
    }

    private function span(int $stream): string
    {
        $row = PlannedStreams::find($this->user, $stream);

        return $row === null ? 'gone' : gmdate('H:i', strtotime($row['start'])) . '-' . gmdate('H:i', strtotime($row['end']));
    }

    private function startOf(int $content): string
    {
        return gmdate('H:i', strtotime((string) $this->pdo->query("SELECT scheduled_start FROM streams WHERE id = {$content}")->fetchColumn()));
    }

    /** @return array{0:int, 1:int, 2:int, 3:int} the earlier stream, its content, the later stream, its content */
    private function twoStreams(): array
    {
        $a  = $this->plan('2032-01-10 20:00+00', '2032-01-10 22:00+00', 'Night');
        $ca = $this->content('2032-01-10 20:00+00');
        $b  = $this->plan('2032-01-10 22:00+00', '2032-01-11 00:00+00', 'Late');
        $cb = $this->content('2032-01-10 22:00+00');

        return [$a, $ca, $b, $cb];
    }

    public function testAContentGrowingIntoTheNextStreamAsksWithFourWaysOut(): void
    {
        [$a, $ca, $b] = $this->twoStreams();

        try {
            $this->moveContent($ca, '2032-01-10 21:30+00');
            self::fail('No question asked.');
        } catch (LiveConflict $c) {
            $info = $c->info;
        }

        self::assertSame([$a, $b], [$info['earlier']['id'], $info['later']['id']]);
        self::assertSame($ca, $info['focus']);
        self::assertSame(['push_earlier', 'push_later', 'join_earlier', 'join_later'], array_column($info['options'], 'choice'));
        self::assertSame([true, true, true, true], array_column($info['options'], 'ok'));
        self::assertStringContainsString('Night', $info['message']);
        self::assertSame('20:00-22:00', $this->span($a), 'Nothing changed meanwhile.');
        self::assertSame('20:00', $this->startOf($ca));

        $asked = array_column($info['asked'], null, 'id');
        self::assertSame(ContentController::toWall('2032-01-10 22:30+00'), $asked[$a]['end'], 'The picture shows the change as asked.');

        $pushLater = array_column($info['options'], null, 'choice')['push_later'];
        self::assertSame(ContentController::toWall('2032-01-10 22:30+00'), array_column($pushLater['after'], null, 'id')[$b]['start']);
        self::assertNotEmpty($pushLater['lines']);
    }

    public function testEachWayOutDoesWhatItSays(): void
    {
        [$a, $ca, $b, $cb] = $this->twoStreams();
        $this->moveContent($ca, '2032-01-10 21:30+00', null, ['push_earlier']);
        self::assertSame(['19:30-22:00', '21:00'], [$this->span($a), $this->startOf($ca)], 'Earlier by the overlap, contents along.');
        self::assertSame('22:00-00:00', $this->span($b));
    }

    public function testPushingLater(): void
    {
        [$a, $ca, $b, $cb] = $this->twoStreams();
        $this->moveContent($ca, '2032-01-10 21:30+00', null, ['push_later']);
        self::assertSame(['20:00-22:30', '22:30-00:30', '22:30'], [$this->span($a), $this->span($b), $this->startOf($cb)]);
    }

    public function testJoiningKeepsTheChosenOnesData(): void
    {
        [$a, $ca, $b, $cb] = $this->twoStreams();
        $this->moveContent($ca, '2032-01-10 21:30+00', null, ['join_later']);
        self::assertSame(['gone', '20:00-00:00'], [$this->span($a), $this->span($b)]);
        self::assertSame('Late', PlannedStreams::find($this->user, $b)['title']);
        self::assertSame(['21:30', '22:00'], [$this->startOf($ca), $this->startOf($cb)], 'Contents stay at their times.');
    }

    public function testPushesGoOnAsFarAsNeeded(): void
    {
        $p = $this->plan('2032-02-10 17:00+00', '2032-02-10 19:00+00', 'Afternoon');
        $this->content('2032-02-10 17:00+00');
        $a  = $this->plan('2032-02-10 19:00+00', '2032-02-10 21:00+00', 'Night');
        $ca = $this->content('2032-02-10 19:00+00');
        $far = $this->plan('2032-02-10 10:00+00', '2032-02-10 12:00+00', 'Morning');
        $this->plan('2032-02-10 21:00+00', '2032-02-10 23:00+00', 'Late');

        $this->moveContent($ca, '2032-02-10 19:00+00', 180, ['push_earlier']);
        self::assertSame(['18:00-21:00', '16:00-18:00', '10:00-12:00'], [$this->span($a), $this->span($p), $this->span($far)], 'The one in the way moves too; the one far enough does not.');
    }

    public function testAStreamHoldingAFinishedContentDoesNotMove(): void
    {
        $a = $this->plan('2032-03-10 20:00+00', '2032-03-10 22:00+00', 'Night');
        $this->content('2032-03-10 20:00+00', 30, 'done');
        $ca = $this->content('2032-03-10 20:30+00');
        $this->plan('2032-03-10 22:00+00', '2032-03-11 00:00+00', 'Late');

        try {
            $this->moveContent($ca, '2032-03-10 21:30+00');
            self::fail('No question asked.');
        } catch (LiveConflict $c) {
            $options = array_column($c->info['options'], null, 'choice');
        }

        self::assertFalse($options['push_earlier']['ok']);
        self::assertStringContainsString('Night', $options['push_earlier']['reason']);
        self::assertTrue($options['push_later']['ok']);
        self::assertSame('20:00-22:00', $this->span($a));
    }

    public function testMovingAStreamOntoAnotherAsks(): void
    {
        [$a, , $b] = $this->twoStreams();

        try {
            PlannedStreams::move($this->user, $a, new DateTimeImmutable('2032-01-10 21:00+00'));
            self::fail('No question asked.');
        } catch (LiveConflict $c) {
            self::assertSame([$a, $b], [$c->info['earlier']['id'], $c->info['later']['id']]);
        }

        $kept = PlannedStreams::move($this->user, $a, new DateTimeImmutable('2032-01-10 21:00+00'), ['join_earlier']);
        self::assertSame($a, $kept);
        self::assertSame(['21:00-00:00', 'gone'], [$this->span($a), $this->span($b)]);
    }

    public function testAContentLandsInTheStreamItContinuesOrRunsInto(): void
    {
        $a = $this->plan('2032-04-10 20:00+00', '2032-04-10 22:00+00', 'Night');
        $x = $this->content('2032-04-12 10:00+00');
        $y = $this->content('2032-04-13 10:00+00');

        $this->moveContent($x, '2032-04-10 22:00+00');
        self::assertSame('20:00-23:00', $this->span($a), 'Starting right as it ends, it continues it.');

        $this->moveContent($y, '2032-04-10 19:30+00');
        self::assertSame('19:30-23:00', $this->span($a), 'Running into it, the stream starts with it.');
        self::assertSame([], PlannedStreams::between($this->user, new DateTimeImmutable('2032-04-12 00:00+00'), new DateTimeImmutable('2032-04-14 00:00+00')), 'The streams it left went away.');
    }

    public function testCheckingRollsBack(): void
    {
        [$a, $ca] = $this->twoStreams();
        $action = function (PDO $pdo) use ($ca): void {
            $pdo->prepare("UPDATE streams SET scheduled_start = '2032-01-10 21:30+00' WHERE id = ?")->execute([$ca]);
            LivePlanner::fitContent($pdo, $this->user, $ca);
        };

        self::assertNotNull(LivePlanner::check($this->user, [], $action));
        self::assertNull(LivePlanner::check($this->user, ['push_later'], $action));
        self::assertSame(['20:00-22:00', '20:00'], [$this->span($a), $this->startOf($ca)]);
    }
}
