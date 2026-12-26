<?php
declare(strict_types=1);

/**
 * Collects Twitch by the hour (113_twitch_hours.sql): every live stream of
 * the categories StreamOrg's streamers use, added up per category, in
 * every language and in Portuguese. Only the sums are stored, never a
 * channel. TwitchLevel reads them.
 *
 * bin/twitch_hours.php calls run() every minute from its own loop in the
 * container. An hour is collected once, in its first START_MINUTES
 * minutes, and only stored whole: when Twitch keeps failing nothing is
 * saved and the next minute tries again.
 */
final class TwitchHours
{
    /** How long the numbers are kept, in days. */
    public const KEEP_DAYS = 365;

    /** A category is collected while a stream or a chat was in it within this many days. */
    public const CATEGORY_DAYS = 90;

    /** The minutes of an hour in which its collection may start, so it stays near the hour. */
    private const START_MINUTES = 30;

    /** Seconds waited before asking Twitch again after each failure of one page. */
    private const RETRIES = [2, 5, 15];

    /** Stops a paging that never ends. */
    private const MAX_PAGES = 1000;

    private const LOCK = 7311301;

    /**
     * Collects the current hour when it is due.
     *
     * @return ?array{categories:int, streams:int, seconds:int} null when there was nothing to do
     * @throws RuntimeException when Twitch did not answer
     */
    public static function run(?DateTimeImmutable $now = null): ?array
    {
        $now  = ($now ?? new DateTimeImmutable())->setTimezone(new DateTimeZone('UTC'));
        $hour = $now->setTime((int) $now->format('G'), 0);
        $pdo  = Database::connection();

        if ((int) $now->format('i') >= self::START_MINUTES || !Twitch::isConfigured()) {
            return null;
        }

        if (!$pdo->query('SELECT pg_try_advisory_lock(' . self::LOCK . ')')->fetchColumn()) {
            return null;
        }

        try {
            $done = $pdo->prepare('SELECT 1 FROM twitch_hour_runs WHERE hour = ?');
            $done->execute([$hour->format(DATE_ATOM)]);

            if ($done->fetchColumn() !== false) {
                return null;
            }

            $started    = microtime(true);
            $categories = self::categories();
            $levels     = $categories === [] ? [] : self::levels($categories, self::liveStreams($categories));
            $seconds    = (int) round(microtime(true) - $started);

            $pdo->beginTransaction();

            try {
                self::store($hour, $now, $levels, $seconds);
                self::prune($hour);
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }

            self::readLanguages();

            return ['categories' => count($categories), 'streams' => $levels[0]['all']['streams'] ?? 0, 'seconds' => $seconds];
        } finally {
            $pdo->query('SELECT pg_advisory_unlock(' . self::LOCK . ')');
        }
    }

    /**
     * The categories to collect: streamed lately, live now, or planned
     * (a content's own category or its games'), so a new game has numbers
     * by the time its stream starts.
     *
     * @return list<string>
     */
    public static function categories(): array
    {
        $statement = Database::connection()->prepare(
            "SELECT DISTINCT id FROM (
                SELECT s.category_id AS id FROM chat_viewer_stats s WHERE s.last_seen_at > now() - make_interval(days => :days)
                UNION
                SELECT m.category_id FROM twitch_broadcast_minutes m JOIN twitch_broadcasts b ON b.id = m.broadcast_id
                 WHERE b.started_at > now() - make_interval(days => :days)
                UNION
                SELECT category_id FROM twitch_connections
                UNION
                SELECT category_id FROM planned_streams WHERE ends_at > now()
                UNION
                SELECT coalesce(c.category_id, u.category_id, CASE WHEN g.twitch_category_source = 'default' THEN NULL ELSE g.twitch_category_id END)
                  FROM streams c
             LEFT JOIN stream_games sg ON sg.stream_id = c.id
             LEFT JOIN games g ON g.id = sg.game_id
             LEFT JOIN user_twitch_categories u ON u.game_id = g.id AND u.user_id = c.user_id
                 WHERE c.status IN ('planned', 'live') AND c.scheduled_start > now() - interval '1 day'
             ) x
             WHERE id ~ '^[1-9][0-9]{0,17}$' ORDER BY id"
        );
        $statement->execute(['days' => self::CATEGORY_DAYS]);

        return array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * The live streams of the categories, each once (streams move between
     * pages while they are read).
     *
     * @param list<string> $categories
     * @return Generator<array{category:string, viewers:int, language:string}>
     * @throws RuntimeException when Twitch did not answer
     */
    private static function liveStreams(array $categories): Generator
    {
        $seen = [];

        foreach (array_chunk($categories, 100) as $chunk) {
            $after = null;
            $pages = 0;

            do {
                $page = self::page($chunk, $after);

                foreach ($page['streams'] as $stream) {
                    if (!isset($seen[$stream['id']])) {
                        $seen[$stream['id']] = true;
                        yield $stream;
                    }
                }

                $after = $page['after'];
            } while ($after !== null && ++$pages < self::MAX_PAGES);
        }
    }

    /** One page of live streams, asked again after a failure. */
    private static function page(array $categories, ?string $after): array
    {
        foreach ([...self::RETRIES, null] as $wait) {
            $page = Twitch::liveIn($categories, $after);

            if ($page !== null) {
                return $page;
            }

            if ($wait !== null) {
                sleep($wait);
            }
        }

        throw new RuntimeException('Twitch did not answer: ' . Twitch::lastError());
    }

    /**
     * The numbers per category, and all together as category 0.
     *
     * @param list<string> $categories every one gets an entry, with 0 streams when nobody was live
     * @param iterable<array{category:string, viewers:int, language:string}> $streams
     * @return array<int, array{all:array{streams:int, viewers:int, median:?float}, pt:array{streams:int, viewers:int, median:?float}}>
     */
    public static function levels(array $categories, iterable $streams): array
    {
        $viewers = array_fill_keys([0, ...array_map('intval', $categories)], ['all' => [], 'pt' => []]);

        foreach ($streams as $s) {
            $id = (int) $s['category'];

            if (!isset($viewers[$id]) || $id === 0) {
                continue;
            }

            foreach ($s['language'] === 'pt' ? ['all', 'pt'] : ['all'] as $which) {
                $viewers[$id][$which][] = $s['viewers'];
                $viewers[0][$which][]   = $s['viewers'];
            }
        }

        $level = static fn (array $v): array => ['streams' => count($v), 'viewers' => (int) array_sum($v), 'median' => self::median($v)];

        return array_map(static fn (array $v): array => ['all' => $level($v['all']), 'pt' => $level($v['pt'])], $viewers);
    }

    /** @param list<int> $values */
    private static function median(array $values): ?float
    {
        $n = count($values);
        sort($values);

        return $n === 0 ? null : ($values[intdiv($n - 1, 2)] + $values[intdiv($n, 2)]) / 2;
    }

    /**
     * Writes one collected hour (in the caller's transaction, so an hour is
     * stored whole or not at all).
     *
     * @param array<int, array<string, array{streams:int, viewers:int, median:?float}>> $levels levels()
     */
    public static function store(DateTimeImmutable $hour, DateTimeImmutable $collectedAt, array $levels, int $seconds): void
    {
        $pdo  = Database::connection();
        $i    = (int) $hour->format('G') + 1;
        $sql  = [];
        $save = static function (array $columns, array $values) use ($pdo, $i, &$sql): void {
            $key = implode(',', $columns);
            $sql[$key] ??= $pdo->prepare(
                'INSERT INTO twitch_category_hours (category_id, day, ' . implode(', ', array_map(static fn (string $c): string => "{$c}[{$i}]", $columns)) . ')
                 VALUES (?, ?' . str_repeat(', ?', count($columns)) . ')
                 ON CONFLICT (category_id, day) DO UPDATE SET ' . implode(', ', array_map(static fn (string $c): string => "{$c}[{$i}] = EXCLUDED.{$c}[{$i}]", $columns))
            );
            $sql[$key]->execute($values);
        };

        foreach ($levels as $id => $level) {
            $columns = ['streams'];
            $values  = [$id, $hour->format('Y-m-d'), $level['all']['streams']];

            if ($level['all']['streams'] > 0) {
                array_push($columns, 'viewers', 'median');
                array_push($values, $level['all']['viewers'], $level['all']['median']);
            }

            if ($level['pt']['streams'] > 0) {
                array_push($columns, 'pt_streams', 'pt_viewers', 'pt_median');
                array_push($values, $level['pt']['streams'], $level['pt']['viewers'], $level['pt']['median']);
            }

            $save($columns, $values);
        }

        $pdo->prepare('INSERT INTO twitch_hour_runs (hour, collected_at, seconds, categories, streams) VALUES (?, ?, ?, ?, ?)')
            ->execute([$hour->format(DATE_ATOM), $collectedAt->format(DATE_ATOM), $seconds, max(0, count($levels) - 1), $levels[0]['all']['streams'] ?? 0]);
    }

    /** Deletes what is older than KEEP_DAYS. */
    public static function prune(DateTimeImmutable $now): void
    {
        $from = $now->modify('-' . self::KEEP_DAYS . ' days')->format('Y-m-d');
        $pdo  = Database::connection();
        $pdo->prepare('DELETE FROM twitch_category_hours WHERE day < ?')->execute([$from]);
        $pdo->prepare('DELETE FROM twitch_hour_runs WHERE hour < CAST(? AS date)')->execute([$from]);
    }

    /** Notes the language each connected channel has on Twitch. */
    private static function readLanguages(): void
    {
        $pdo  = Database::connection();
        $save = $pdo->prepare('UPDATE twitch_connections SET language = ? WHERE twitch_user_id = ? AND language IS DISTINCT FROM ?');

        foreach (array_chunk($pdo->query('SELECT twitch_user_id FROM twitch_connections')->fetchAll(PDO::FETCH_COLUMN), 100) as $ids) {
            foreach (Twitch::channelLanguages(array_map('strval', $ids)) as $id => $language) {
                $save->execute([$language, (string) $id, $language]);
            }
        }
    }
}
