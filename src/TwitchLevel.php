<?php
declare(strict_types=1);

/**
 * How Twitch as a whole does in StreamOrg's categories, from the hourly
 * numbers TwitchHours collects: the average viewers of a stream (all
 * viewers ÷ all streams of an hour), the median, and how many streams were
 * live at once. In every language ('all') and in Portuguese ('pt').
 *
 * - One live (stream()) is compared with the hours it was on: each of its
 *   minutes takes the numbers collected closest to it, and a category's
 *   level is their average over those minutes.
 * - A period (period()) is the average of every hour collected in it.
 * - Where nothing was collected at the time, the closest hour is used,
 *   earlier or later. 'far' says when that hour was, once it is more than
 *   FAR_HOURS from what it is compared with.
 */
final class TwitchLevel
{
    /** Twitch's language code for Portuguese streams. */
    public const PORTUGUESE = 'pt';

    /** The id all the collected categories together are stored under. */
    public const ALL_CATEGORIES = '0';

    /** Past this, a comparison says which hour it used. */
    public const FAR_HOURS = 3;

    private const COLUMNS = [
        'all' => ['streams', 'viewers', 'median'],
        'pt'  => ['pt_streams', 'pt_viewers', 'pt_median'],
    ];

    /** Whether a channel streams in Portuguese, by the language set on Twitch. */
    public static function isPortuguese(int $userId): bool
    {
        $statement = Database::connection()->prepare('SELECT language FROM twitch_connections WHERE user_id = ?');
        $statement->execute([$userId]);

        return $statement->fetchColumn() === self::PORTUGUESE;
    }

    /**
     * How many hours were collected in a period and the first and last of
     * them; the closest one when there was none, null before any was.
     *
     * @return ?array{hours:int, from:string, to:string}
     */
    public static function collected(DateTimeImmutable $from, DateTimeImmutable $to): ?array
    {
        $statement = Database::connection()->prepare(
            "SELECT count(*) AS hours, min(collected_at) AS from_at, max(collected_at) AS to_at FROM twitch_hour_runs
              WHERE hour >= date_trunc('day', CAST(? AS timestamptz), 'UTC') AND hour <= ?"
        );
        $statement->execute([$from->format(DATE_ATOM), $to->format(DATE_ATOM)]);
        $row = $statement->fetch();

        if ((int) $row['hours'] > 0) {
            return ['hours' => (int) $row['hours'], 'from' => (string) $row['from_at'], 'to' => (string) $row['to_at']];
        }

        $statement = Database::connection()->prepare('SELECT collected_at FROM twitch_hour_runs ORDER BY abs(extract(epoch FROM hour - CAST(? AS timestamptz))) LIMIT 1');
        $statement->execute([$to->format(DATE_ATOM)]);
        $at = $statement->fetchColumn();

        return $at === false ? null : ['hours' => 1, 'from' => (string) $at, 'to' => (string) $at];
    }

    /**
     * What a page about the last $days days shows: the categories' levels,
     * the hours behind them, and whether Portuguese goes beside them.
     *
     * @param list<string> $categories
     * @return array{collected:?array, levels:array, portuguese:bool}
     */
    public static function page(array $categories, int $days, bool $portuguese): array
    {
        $to        = new DateTimeImmutable();
        $from      = $to->modify("-{$days} days");
        $collected = self::collected($from, $to);
        $ids       = array_values(array_filter(array_map('strval', $categories), 'ctype_digit'));

        return ['collected' => $collected, 'levels' => $collected === null ? [] : self::period($ids, $from, $to), 'portuguese' => $portuguese];
    }

    /**
     * Each category's level over a period.
     *
     * @param list<string> $categories
     * @return array<int|string, array{all:?array{average:float, median:float, streams:float, viewers:float, far:?string}, pt:?array{average:float, median:float, streams:float, viewers:float, far:?string}}>
     */
    public static function period(array $categories, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $out = array_fill_keys($categories, ['all' => null, 'pt' => null]);

        foreach (self::COLUMNS as $which => [$streams, $viewers, $median]) {
            $statement = Database::connection()->prepare(
                "SELECT category_id, avg(coalesce({$streams}[i], 0)) AS streams, avg(coalesce({$viewers}[i], 0)) AS viewers,
                        avg({$viewers}[i]::float8 / {$streams}[i]) FILTER (WHERE {$streams}[i] > 0) AS average, avg({$median}[i]) AS median
                   FROM twitch_category_hours, generate_series(1, 24) AS i
                  WHERE category_id = ANY(CAST(:ids AS bigint[])) AND day >= :from AND day <= :to AND streams[i] IS NOT NULL
                  GROUP BY 1"
            );
            $utc = new DateTimeZone('UTC');
            $statement->execute(['ids' => pg_int_array($categories), 'from' => $from->setTimezone($utc)->format('Y-m-d'), 'to' => $to->setTimezone($utc)->format('Y-m-d')]);

            foreach ($statement->fetchAll() as $r) {
                if ($r['average'] !== null) {
                    $out[(string) $r['category_id']][$which] = self::shape($r) + ['far' => null];
                }
            }

            $missing = array_keys(array_filter($out, static fn (array $c): bool => $c[$which] === null));

            foreach (self::closest($which, array_map(static fn ($id): array => [(string) $id, $to->getTimestamp()], $missing)) as $n => $r) {
                $out[$missing[$n]][$which] = self::shape($r) + ['far' => (string) $r['collected_at']];
            }
        }

        return $out;
    }

    /**
     * One live against Twitch, per category in the order it had them: the
     * channel's own average viewers in the category and Twitch's level in
     * those same hours. Lives from before the viewer count was noted every
     * minute show the live's average for every category ('exact' false).
     *
     * @param array<string, mixed> $live ChannelStats::broadcast()
     * @param list<array<string, mixed>> $segments StreamStats::detail()['categories'], for those older lives
     * @return list<array{category_id:string, category:string, own:float, exact:bool, all:?array, pt:?array}>
     */
    public static function stream(StatsScope $scope, array $live, array $segments): array
    {
        $statement = Database::connection()->prepare(
            "SELECT m.category_id, max(m.category_name) AS name, min(m.minute) AS first, count(*) AS minutes, sum(m.viewers) AS viewers,
                    floor((extract(epoch FROM b.started_at) + m.minute * 60 + 1800) / 3600)::bigint * 3600 AS at
               FROM twitch_broadcast_minutes m JOIN twitch_broadcasts b ON b.id = m.broadcast_id
              WHERE b.id = :live AND b.user_id = :user AND m.viewers IS NOT NULL AND m.category_id ~ '^[1-9][0-9]*$'
              GROUP BY m.category_id, at ORDER BY min(m.minute)"
        );
        $statement->execute(['live' => $live['id'], 'user' => $scope->only($live['user_id'])]);
        $rows  = [];
        $exact = true;

        foreach ($statement->fetchAll() as $r) {
            $rows[] = ['id' => (string) $r['category_id'], 'name' => (string) $r['name'], 'at' => (int) $r['at'], 'minutes' => (int) $r['minutes'], 'viewers' => (float) $r['viewers']];
        }

        if ($rows === []) {
            $exact = false;

            foreach ($segments as $s) {
                $from = (new DateTimeImmutable($s['from']))->getTimestamp();
                $to   = max($from + 60, (new DateTimeImmutable($s['to']))->getTimestamp());

                for ($at = $from; ctype_digit($s['id']) && $s['id'] !== '0' && $at < $to; $at = $next) {
                    $hour    = intdiv($at + 1800, 3600) * 3600;
                    $next    = min($to, $hour + 1800);
                    $minutes = ($next - $at) / 60;
                    $rows[]  = ['id' => $s['id'], 'name' => $s['name'], 'at' => $hour, 'minutes' => $minutes, 'viewers' => $live['avg_viewers'] * $minutes];
                }
            }
        }

        $slots = array_map(static fn (array $r): array => [$r['id'], $r['at']], $rows);
        $near  = ['all' => self::closest('all', $slots), 'pt' => self::closest('pt', $slots)];
        $by    = [];

        foreach ($rows as $n => $r) {
            $by[$r['id']][$n] = $r;
        }

        $out = [];

        foreach ($by as $id => $list) {
            $entry = [
                'category_id' => (string) $id,
                'category'    => end($list)['name'],
                'own'         => array_sum(array_column($list, 'viewers')) / array_sum(array_column($list, 'minutes')),
                'exact'       => $exact,
            ];

            foreach ($near as $which => $found) {
                $entry[$which] = self::weighted($list, array_intersect_key($found, $list));
            }

            $out[] = $entry;
        }

        return $out;
    }

    /**
     * The hours found for a category's slots, averaged by the minutes each
     * slot has.
     *
     * @param array<int, array<string, mixed>> $slots
     * @param array<int, array<string, mixed>> $found closest() for them
     */
    private static function weighted(array $slots, array $found): ?array
    {
        if ($found === []) {
            return null;
        }

        $sum   = ['average' => 0.0, 'median' => 0.0, 'streams' => 0.0, 'viewers' => 0.0];
        $total = 0;
        $far   = null;
        $most  = self::FAR_HOURS * 3600;

        foreach ($found as $n => $r) {
            $total += $slots[$n]['minutes'];

            foreach (self::shape($r) as $key => $value) {
                $sum[$key] += $value * $slots[$n]['minutes'];
            }

            if ((int) $r['gap'] > $most) {
                $most = (int) $r['gap'];
                $far  = (string) $r['collected_at'];
            }
        }

        return array_map(static fn (float $v): float => $v / $total, $sum) + ['far' => $far];
    }

    /**
     * For each [category, moment], the collected hour closest to it in
     * which the category had streams; keys as given, those with none left
     * out.
     *
     * @param list<array{0:string, 1:int}> $slots
     * @return array<int, array<string, mixed>>
     */
    private static function closest(string $which, array $slots): array
    {
        if ($slots === []) {
            return [];
        }

        [$streams, $viewers, $median] = self::COLUMNS[$which];
        $statement = Database::connection()->prepare(
            "SELECT s.n - 1 AS n, x.streams, x.viewers, x.median, x.viewers::float8 / x.streams AS average, x.gap, r.collected_at
               FROM unnest(CAST(:ids AS bigint[]), CAST(:ats AS bigint[])) WITH ORDINALITY AS s(id, at, n)
         CROSS JOIN LATERAL (
                SELECT h.{$streams}[i] AS streams, h.{$viewers}[i] AS viewers, h.{$median}[i] AS median,
                       (h.day + (i - 1) * interval '1 hour') AT TIME ZONE 'UTC' AS hour,
                       abs(extract(epoch FROM h.day) + (i - 1) * 3600 - s.at)::bigint AS gap
                  FROM twitch_category_hours h, generate_series(1, 24) AS i
                 WHERE h.category_id = s.id AND h.{$streams}[i] > 0
                 ORDER BY gap, hour LIMIT 1
               ) x
               JOIN twitch_hour_runs r ON r.hour = x.hour"
        );
        $statement->execute(['ids' => pg_int_array(array_column($slots, 0)), 'ats' => pg_int_array(array_column($slots, 1))]);

        return array_column($statement->fetchAll(), null, 'n');
    }

    /** @return array{average:float, median:float, streams:float, viewers:float} */
    private static function shape(array $r): array
    {
        return ['average' => (float) $r['average'], 'median' => (float) $r['median'], 'streams' => (float) $r['streams'], 'viewers' => (float) $r['viewers']];
    }
}
