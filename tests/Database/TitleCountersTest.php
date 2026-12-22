<?php
declare(strict_types=1);

/** Title counters number content in calendar order, and keep up with every change. */
final class TitleCountersTest extends DatabaseTestCase
{
    private int $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->createUser('phpunit_counters_' . bin2hex(random_bytes(3)));
        $counters   = TitleCounters::fromInput([['name' => 'stream', 'value' => '152'], ['name' => 'day', 'value' => '0']]);
        ContentDefaults::save($this->user, 120, ContentDefaults::prefixesFromInput(
            [['text' => '[STREAM #{stream}]'], ['text' => '[PT-BR]'], ['text' => '[DAY {day} · #{stream}]']],
            ['stream', 'day']
        ), $counters);
    }

    private function stream(?string $at, array $prefixes, string $body = 'Playing'): int
    {
        $template = trim(implode(' ', $prefixes) . ' ' . $body);
        $stmt     = $this->pdo->prepare(
            "INSERT INTO streams (user_id, streaming_platform_id, title, title_template, status, scheduled_start)
             VALUES (?, (SELECT id FROM streaming_platforms WHERE code = 'twitch'), ?, ?, 'planned', ?) RETURNING id"
        );
        $stmt->execute([$this->user, $template, TitleCounters::templateFor($this->user, $template), $at]);

        return (int) $stmt->fetchColumn();
    }

    private function title(int $id): string
    {
        $stmt = $this->pdo->prepare('SELECT title FROM streams WHERE id = ?');
        $stmt->execute([$id]);

        return (string) $stmt->fetchColumn();
    }

    public function testNumbersFollowTheCalendarAndUndatedShowsAQuestionMark(): void
    {
        $later   = $this->stream('2030-01-10 20:00+00', ['[STREAM #{stream}]', '[PT-BR]']);
        $earlier = $this->stream('2030-01-05 20:00+00', ['[STREAM #{stream}]']);
        $undated = $this->stream(null, ['[STREAM #{stream}]']);
        $both    = $this->stream('2030-01-20 20:00+00', ['[DAY {day} · #{stream}]'], 'Control');

        self::assertSame('[STREAM #153] Playing', $this->title($earlier));
        self::assertSame('[STREAM #154] [PT-BR] Playing', $this->title($later));
        self::assertSame('[STREAM #?] Playing', $this->title($undated));
        self::assertSame('[DAY 1 · #155] Control', $this->title($both));
    }

    public function testAPerDayCounterGivesEveryContentOfADayTheSameNumber(): void
    {
        $this->pdo->exec("UPDATE users SET timezone = 'America/Sao_Paulo' WHERE id = {$this->user}");
        $this->pdo->exec("UPDATE user_counters SET per = 'day' WHERE user_id = {$this->user} AND name = 'stream'");

        $morning = $this->stream('2030-01-05 13:00+00', ['[STREAM #{stream}]']);
        $evening = $this->stream('2030-01-05 22:00+00', ['[STREAM #{stream}]']);
        $late    = $this->stream('2030-01-06 02:30+00', ['[STREAM #{stream}]']);
        $next    = $this->stream('2030-01-06 15:00+00', ['[STREAM #{stream}]']);

        self::assertSame('[STREAM #153] Playing', $this->title($morning));
        self::assertSame('[STREAM #153] Playing', $this->title($evening), 'Same day, same number.');
        self::assertSame('[STREAM #153] Playing', $this->title($late), 'Still the 5th in São Paulo (23:30), though the 6th in UTC.');
        self::assertSame('[STREAM #154] Playing', $this->title($next));

        $timeline = TitleCounters::timeline($this->user)['counters']['stream'];
        self::assertSame('day', $timeline['per']);
        $days = array_column($timeline['dates'], 2);
        sort($days);
        self::assertSame(['2030-01-05', '2030-01-05', '2030-01-05', '2030-01-06'], $days, 'The preview gets each content\'s local day.');

        $this->pdo->exec("UPDATE user_counters SET per = 'content' WHERE user_id = {$this->user} AND name = 'stream'");
        self::assertSame('[STREAM #155] Playing', $this->title($late), 'Turned off, each content counts again.');
        self::assertSame('[STREAM #156] Playing', $this->title($next));
    }

    private function plannedStream(string $from, string $to, ?string $template = null): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO planned_streams (user_id, starts_at, ends_at, title, title_template) VALUES (?, ?, ?, ?, ?) RETURNING id');
        $stmt->execute([$this->user, $from, $to, $template, $template]);

        return (int) $stmt->fetchColumn();
    }

    private function streamTitle(int $id): ?string
    {
        $stmt = $this->pdo->prepare('SELECT title FROM planned_streams WHERE id = ?');
        $stmt->execute([$id]);

        return $stmt->fetchColumn() ?: null;
    }

    public function testAPerStreamCounterGivesEveryContentOfAStreamTheSameNumber(): void
    {
        $this->pdo->exec("UPDATE users SET timezone = 'America/Sao_Paulo' WHERE id = {$this->user}");
        $this->pdo->exec("UPDATE user_counters SET per = 'stream' WHERE user_id = {$this->user} AND name = 'stream'");

        $night  = $this->plannedStream('2030-01-05 23:00+00', '2030-01-06 05:00+00', 'Night #{stream}');
        $first  = $this->stream('2030-01-05 23:00+00', ['[STREAM #{stream}]']);
        $second = $this->stream('2030-01-06 03:00+00', ['[STREAM #{stream}]'], 'Second game');
        $loose  = $this->stream('2030-01-06 15:00+00', ['[STREAM #{stream}]'], 'Afternoon');
        $loose2 = $this->stream('2030-01-06 16:00+00', ['[STREAM #{stream}]'], 'Evening');
        $early  = $this->stream('2030-01-04 15:00+00', ['[STREAM #{stream}]'], 'Before');

        self::assertSame('[STREAM #153] Before', $this->title($early), 'A content outside every stream gets one of its own.');
        self::assertSame('[STREAM #154] Playing', $this->title($first));
        self::assertSame('[STREAM #154] Second game', $this->title($second), 'Past midnight, still the same stream.');
        self::assertSame('Night #154', $this->streamTitle($night), 'The stream\'s own title shares its number.');
        self::assertSame('[STREAM #155] Afternoon', $this->title($loose));
        self::assertSame('[STREAM #155] Evening', $this->title($loose2), 'Starting inside the automatic stream of the first, it shares it.');

        $this->pdo->prepare('UPDATE planned_streams SET starts_at = ?, ends_at = ? WHERE id = ?')->execute(['2030-01-03 12:00+00', '2030-01-03 16:00+00', $night]);
        self::assertSame('Night #153', $this->streamTitle($night), 'Moved before every content: its own number comes first.');
        self::assertSame('[STREAM #154] Before', $this->title($early));
        self::assertSame('[STREAM #155] Playing', $this->title($first), 'Its contents left it: each got a stream of its own.');
        self::assertSame('[STREAM #156] Second game', $this->title($second));
        self::assertSame('[STREAM #157] Afternoon', $this->title($loose));

        $timeline = TitleCounters::timeline($this->user);
        self::assertSame('stream', $timeline['counters']['stream']['per']);
        self::assertContains($night, array_column($timeline['streams'], 0));
        self::assertCount(5, $timeline['streams'], 'Every stream, automatic ones too.');
    }

    public function testMovingCancellingAndDeletingRenumber(): void
    {
        $a = $this->stream('2030-01-05 20:00+00', ['[STREAM #{stream}]']);
        $b = $this->stream('2030-01-10 20:00+00', ['[STREAM #{stream}]']);
        $c = $this->stream('2030-01-15 20:00+00', ['[STREAM #{stream}]']);

        $this->pdo->prepare("UPDATE streams SET scheduled_start = '2030-01-12 20:00+00' WHERE id = ?")->execute([$a]);
        self::assertSame(['[STREAM #154] Playing', '[STREAM #153] Playing'], [$this->title($a), $this->title($b)]);

        $this->pdo->prepare("UPDATE streams SET status = 'cancelled' WHERE id = ?")->execute([$b]);
        self::assertSame('[STREAM #?] Playing', $this->title($b));
        self::assertSame('[STREAM #153] Playing', $this->title($a));

        $this->pdo->prepare('DELETE FROM streams WHERE id = ?')->execute([$a]);
        self::assertSame('[STREAM #153] Playing', $this->title($c));
    }

    public function testChangingWhereACounterStartsRenumbers(): void
    {
        $a = $this->stream('2030-01-05 20:00+00', ['[STREAM #{stream}]']);

        $this->pdo->prepare("UPDATE user_counters SET value = 199 WHERE user_id = ? AND name = 'stream'")->execute([$this->user]);

        self::assertSame('[STREAM #200] Playing', $this->title($a));
    }

    public function testRenamingFollowsIntoContentAndUsedCountersStay(): void
    {
        $a        = $this->stream('2030-01-05 20:00+00', ['[STREAM #{stream}]']);
        $existing = TitleCounters::forUser($this->user);
        $byName   = array_column($existing, 'id', 'name');
        $posted   = TitleCounters::fromInput([['id' => $byName['stream'], 'name' => 'live', 'value' => '152'], ['id' => $byName['day'], 'name' => 'day', 'value' => '0']]);
        $renames  = TitleCounters::renames($existing, $posted);

        ContentDefaults::save($this->user, 120, ContentDefaults::prefixesFromInput([['text' => '[STREAM #{stream}]']], ['live', 'day'], $renames), $posted, $renames);

        $stmt = $this->pdo->prepare('SELECT title_template FROM streams WHERE id = ?');
        $stmt->execute([$a]);
        self::assertSame('[STREAM #{live}] Playing', $stmt->fetchColumn());
        self::assertSame('[STREAM #153] Playing', $this->title($a));

        $this->expectException(UserError::class);
        ContentDefaults::save($this->user, 120, [], TitleCounters::fromInput([['id' => $byName['day'], 'name' => 'day', 'value' => '0']]));
    }

    public function testOnlyTitlesUsingACounterKeepATemplate(): void
    {
        self::assertSame('[STREAM #{stream}] Hi', TitleCounters::templateFor($this->user, '[STREAM #{stream}] Hi'));
        self::assertNull(TitleCounters::templateFor($this->user, '[PT-BR] Hi {nope}'));

        $plain = $this->stream('2030-01-05 20:00+00', ['[PT-BR]']);
        self::assertSame('[PT-BR] Playing', $this->title($plain));
    }

    public function testCounterInputIsChecked(): void
    {
        foreach ([[['name' => '1st']], [['name' => 'ok', 'value' => '-1']], [['name' => 'a'], ['name' => 'a']]] as $bad) {
            try {
                TitleCounters::fromInput($bad);
                self::fail('Accepted ' . json_encode($bad));
            } catch (UserError) {
                self::assertTrue(true);
            }
        }
    }

    private function counter(string $name): array
    {
        $stmt = $this->pdo->prepare('SELECT value, last_unit FROM user_counters WHERE user_id = ? AND name = ?');
        $stmt->execute([$this->user, $name]);

        return $stmt->fetch();
    }

    public function testAFinishedContentKeepsItsNumberAndTheCounterMovesOn(): void
    {
        $first  = $this->stream('2030-02-01 20:00+00', ['[STREAM #{stream}]']);
        $second = $this->stream('2030-02-02 20:00+00', ['[STREAM #{stream}]']);

        $this->pdo->exec("UPDATE streams SET status = 'done' WHERE id = {$first}");

        self::assertSame(['value' => 153, 'last_unit' => null], $this->counter('stream'));
        self::assertSame('[STREAM #153] Playing', $this->title($first));
        self::assertSame('[STREAM #154] Playing', $this->title($second));

        $this->pdo->exec("UPDATE streams SET scheduled_start = '2030-01-01 20:00+00' WHERE id = {$second}");
        self::assertSame('[STREAM #154] Playing', $this->title($second), 'history is not renumbered: what comes next continues after it');
        self::assertSame('[STREAM #153] Playing', $this->title($first));
    }

    public function testPerStreamTheRestOfAFinishedStreamKeepsItsNumber(): void
    {
        $this->pdo->exec("UPDATE user_counters SET per = 'stream' WHERE user_id = {$this->user} AND name = 'stream'");
        $live = PlannedStreams::save($this->user, null, [
            'start' => new DateTimeImmutable('2030-03-01 19:00+00'), 'end' => new DateTimeImmutable('2030-03-01 23:00+00'),
            'title' => 'Night #{stream}', 'category' => [null, null], 'tags' => [], 'pin' => null,
        ]);
        $a    = $this->stream('2030-03-01 19:00+00', ['[STREAM #{stream}]']);
        $b    = $this->stream('2030-03-01 21:00+00', ['[STREAM #{stream}]']);
        $next = $this->stream('2030-03-05 20:00+00', ['[STREAM #{stream}]']);

        $this->pdo->exec("UPDATE streams SET status = 'done' WHERE id = {$a}");

        self::assertSame(['value' => 153, 'last_unit' => 'p' . $live], $this->counter('stream'));
        self::assertSame('[STREAM #153] Playing', $this->title($b));
        self::assertSame('[STREAM #154] Playing', $this->title($next));

        $stmt = $this->pdo->prepare('SELECT title, title_template FROM planned_streams WHERE id = ?');
        $stmt->execute([$live]);
        self::assertSame(['title' => 'Night #153', 'title_template' => null], $stmt->fetch(), 'the stream keeps its title');
    }

    public function testMovingAContentIntoAnotherStreamRenumbersIt(): void
    {
        $this->pdo->exec("UPDATE user_counters SET per = 'stream' WHERE user_id = {$this->user} AND name = 'stream'");
        $one = $this->stream('2030-04-01 10:00+00', ['[STREAM #{stream}]']);
        $two = $this->stream('2030-04-01 15:30+00', ['[STREAM #{stream}]']);
        self::assertSame('[STREAM #154] Playing', $this->title($two), 'two streams');

        $this->pdo->exec("UPDATE streams SET scheduled_start = '2030-04-01 10:30+00' WHERE id = {$two}");
        self::assertSame('[STREAM #153] Playing', $this->title($two), 'starting inside the first one\'s stream, it shares its number');

        $this->pdo->exec("UPDATE streams SET scheduled_start = '2030-04-01 15:30+00' WHERE id = {$two}");
        self::assertSame('[STREAM #154] Playing', $this->title($two));
        self::assertSame('[STREAM #153] Playing', $this->title($one));
    }
}
