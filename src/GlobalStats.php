<?php
declare(strict_types=1);

/**
 * StreamOrg's statistics across every channel, for signed-in streamers
 * (/stats/global): what is typical here, never whose numbers they are.
 * It is the only reader outside Administration that crosses channels
 * (StatsScope pins everything else to one), so nothing it returns may
 * describe a single channel:
 *
 * - a number needs MIN_CHANNELS channels behind it, or it is not given;
 * - each channel counts once, whatever its size, and the "typical" value
 *   is the average of the middle half (middle()), as a plain median is
 *   exactly one channel's own number;
 * - values are rounded, and how many channels there are is a range;
 * - no totals, records, names, titles or dates of streams;
 * - the period is DAYS days ending last Monday, so the numbers move once a
 *   week and a change cannot be read as one stream.
 *
 * Channels whose account administrators set aside (StatsIgnored) and
 * those with fewer than MIN_STREAMS streams in the period do not count.
 * The only channel's own numbers returned are the asking streamer's.
 */
final class GlobalStats
{
    public const DAYS = 90;

    public const MIN_CHANNELS = 5;

    public const MIN_STREAMS = 3;

    /** The tiles, in order: how each is shown and what it is rounded to. */
    public const NUMBERS = [
        'length'   => ['hours', 0.5],
        'per_week' => ['dec', 0.5],
        'viewers'  => ['int', 1.0],
        'people'   => ['int', 5.0],
        'talkers'  => ['pct', 5.0],
        'messages' => ['int', 10.0],
    ];

    /**
     * Everything the page shows.
     *
     * @return array{from:DateTimeImmutable, to:DateTimeImmutable, channels:?string, numbers:array<string, ?float>,
     *               own:?array<string, float>, heat:array, categories:list<array{category:string, channels:string, lift:?float, own:?float}>}
     */
    public static function page(int $userId, string $timezone, ?DateTimeImmutable $now = null): array
    {
        [$from, $to] = self::window($now ?? new DateTimeImmutable());
        $streams  = self::streams($from, $to);
        $channels = self::channels($streams, $to);
        $numbers  = [];

        foreach (self::NUMBERS as $key => [, $step]) {
            $numbers[$key] = self::typical(array_column($channels, $key), $step);
        }

        return [
            'from'       => $from,
            'to'         => $to,
            'channels'   => self::range(count($channels)),
            'numbers'    => $numbers,
            'own'        => $channels[$userId] ?? null,
            'heat'       => self::heat(array_intersect_key($streams, $channels), $channels, $timezone),
            'categories' => self::categories(array_keys($channels), $userId, $from, $to),
        ];
    }

    /** The period: DAYS days up to the start of this week (Monday, UTC). */
    public static function window(DateTimeImmutable $now): array
    {
        $to = $now->setTimezone(new DateTimeZone('UTC'))->modify('monday this week')->setTime(0, 0);

        return [$to->modify('-' . self::DAYS . ' days'), $to];
    }

    /** How many channels, as a range; null when too few to show anything. */
    public static function range(int $channels): ?string
    {
        return match (true) {
            $channels < self::MIN_CHANNELS => null,
            $channels < 10 => '5–9',
            $channels < 20 => '10–19',
            $channels < 50 => '20–49',
            default => '50+',
        };
    }

    /**
     * The average of the middle half of the values (the highest and the
     * lowest quarter left out), or null without values.
     *
     * @param list<int|float> $values
     */
    public static function middle(array $values): ?float
    {
        sort($values);
        $cut  = intdiv(count($values), 4);
        $kept = array_slice($values, $cut, count($values) - 2 * $cut);

        return $kept === [] ? null : array_sum($kept) / count($kept);
    }

    /**
     * middle() rounded to $step, when enough channels have a value.
     *
     * @param array<int, int|float|null> $values one per channel
     */
    private static function typical(array $values, float $step): ?float
    {
        $values = array_values(array_filter($values, static fn ($v): bool => $v !== null));

        return count($values) < self::MIN_CHANNELS ? null : round(self::middle($values) / $step) * $step;
    }

    /**
     * The period's streams by channel, for this class only.
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private static function streams(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $statement = ChannelStats::prepare(
            "SELECT b.user_id, b.started_at, b.viewer_total, b.viewer_samples,
                    extract(epoch FROM coalesce(b.ended_at, b.last_seen_at) - b.started_at)::int AS seconds,
                    coalesce(c.people, 0) AS people, coalesce(c.talkers, 0) AS talkers, coalesce(c.messages, 0) AS messages
               FROM twitch_broadcasts b
               JOIN twitch_connections t ON t.user_id = b.user_id
          LEFT JOIN (SELECT s.broadcast_id, s.user_id, count(DISTINCT s.viewer_id) AS people,
                            count(DISTINCT s.viewer_id) FILTER (WHERE s.messages > 0) AS talkers, sum(s.messages) AS messages
                       FROM chat_viewer_stats s WHERE " . ChannelStats::personSql('s') . "
                      GROUP BY 1, 2) c ON c.broadcast_id = b.id AND c.user_id = b.user_id
              WHERE b.started_at >= :from AND b.started_at < :to
                AND lower(t.twitch_login) NOT IN (SELECT login FROM stats_ignored_accounts)
           ORDER BY b.started_at"
        );
        $statement->execute(['from' => $from->format(DATE_ATOM), 'to' => $to->format(DATE_ATOM)]);
        $by = [];

        foreach ($statement->fetchAll() as $row) {
            $by[(int) $row['user_id']][] = $row;
        }

        return $by;
    }

    /**
     * Each counted channel's own numbers, unrounded: they leave this class
     * only as typical values, or to that channel's streamer.
     *
     * @param array<int, list<array<string, mixed>>> $streams
     * @return array<int, array<string, ?float>>
     */
    private static function channels(array $streams, DateTimeImmutable $to): array
    {
        $out = [];

        foreach ($streams as $userId => $rows) {
            if (count($rows) < self::MIN_STREAMS) {
                continue;
            }

            $sum     = static fn (string $key): float => (float) array_sum(array_column($rows, $key));
            $weeks   = max(1.0, ($to->getTimestamp() - (new DateTimeImmutable($rows[0]['started_at']))->getTimestamp()) / 604800);
            $seconds = max(1.0, $sum('seconds'));
            $chat    = $sum('people') > 0;

            $out[$userId] = [
                'weeks'    => $weeks,
                'length'   => $seconds / count($rows) / 3600,
                'per_week' => count($rows) / $weeks,
                'viewers'  => $sum('viewer_samples') > 0 ? $sum('viewer_total') / $sum('viewer_samples') : null,
                'people'   => $chat ? $sum('people') / count($rows) : null,
                'talkers'  => $chat ? $sum('talkers') / $sum('people') * 100 : null,
                'messages' => $chat ? $sum('messages') / ($seconds / 3600) : null,
            ];
        }

        return $out;
    }

    /**
     * How many of the channels are usually live at each hour of the week,
     * in percent rounded to 5, as StatsView::heatmap() takes it. An hour
     * fewer than MIN_CHANNELS channels ever streamed in stays empty.
     *
     * @param array<int, list<array<string, mixed>>> $streams
     * @param array<int, array<string, ?float>> $channels
     * @return array{hours:array<int, array<int, float>>, viewers:array<int, array<int, float>>, max:float}
     */
    private static function heat(array $streams, array $channels, string $timezone): array
    {
        $empty = array_fill(0, 7, array_fill(0, 24, 0.0));
        $share = $empty;
        $seen  = $empty;

        foreach ($streams as $userId => $rows) {
            $rows = array_map(static fn (array $r): array => $r + ['avg_viewers' => 0], $rows);

            foreach (ChannelStats::heatmap($rows, $timezone)['hours'] as $day => $hours) {
                foreach ($hours as $hour => $live) {
                    $share[$day][$hour] += min(1.0, $live / $channels[$userId]['weeks']);
                    $seen[$day][$hour]  += $live > 0 ? 1 : 0;
                }
            }
        }

        $max = 0.0;

        foreach ($share as $day => $hours) {
            foreach ($hours as $hour => $sum) {
                $share[$day][$hour] = $seen[$day][$hour] >= self::MIN_CHANNELS ? max(5.0, round($sum / count($channels) * 20) * 5) : 0.0;
                $max = max($max, $share[$day][$hour]);
            }
        }

        return ['hours' => $share, 'viewers' => $empty, 'max' => $max];
    }

    /**
     * The categories at least MIN_CHANNELS counted channels streamed for
     * CategoryStats::MIN_HOURS or more, by name, with how the people in the
     * chat at once usually compare with each channel's own average (in
     * percent, rounded to 5), and the asking channel's own comparison.
     *
     * @param list<int> $channels
     * @return list<array{category:string, channels:string, lift:?float, own:?float}>
     */
    private static function categories(array $channels, int $userId, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $statement = ChannelStats::prepare(
            "WITH seg AS (
                SELECT s.user_id, s.category_id, max(s.category_name) AS name, sum(s.watch_seconds) AS watch,
                       greatest(60, extract(epoch FROM max(s.last_seen_at) - min(s.first_seen_at))) AS secs
                  FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                 WHERE tb.started_at >= :from AND tb.started_at < :to AND s.user_id = ANY(CAST(:channels AS bigint[]))
                   AND " . ChannelStats::personSql('s') . "
                 GROUP BY s.user_id, s.category_id, s.broadcast_id
             ), cat AS (
                SELECT user_id, category_id, max(name) AS name, sum(watch) AS watch, sum(secs) AS secs FROM seg GROUP BY 1, 2
             )
             SELECT user_id, category_id, name, secs, watch / secs AS audience,
                    sum(watch) OVER (PARTITION BY user_id) / sum(secs) OVER (PARTITION BY user_id) AS usual
               FROM cat"
        );
        $statement->execute(['from' => $from->format(DATE_ATOM), 'to' => $to->format(DATE_ATOM), 'channels' => pg_int_array($channels)]);
        $by = [];

        foreach ($statement->fetchAll() as $r) {
            if ((string) $r['name'] !== '' && (float) $r['secs'] >= CategoryStats::MIN_HOURS * 3600) {
                $by[(string) $r['category_id']]['name'] = (string) $r['name'];
                $by[(string) $r['category_id']]['lifts'][(int) $r['user_id']] = (float) $r['usual'] > 0
                    ? ((float) $r['audience'] / (float) $r['usual'] - 1) * 100
                    : null;
            }
        }

        $out = [];

        foreach ($by as $category) {
            $range = self::range(count($category['lifts']));

            if ($range !== null) {
                $out[] = [
                    'category' => $category['name'],
                    'channels' => $range,
                    'lift'     => self::typical($category['lifts'], 5.0),
                    'own'      => $category['lifts'][$userId] ?? null,
                ];
            }
        }

        usort($out, static fn (array $a, array $b): int => strcasecmp($a['category'], $b['category']));

        return $out;
    }
}
