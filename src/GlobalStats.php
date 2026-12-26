<?php
declare(strict_types=1);

/**
 * StreamOrg's statistics across every channel, for signed-in streamers
 * (/stats/global). It is the only reader outside Administration that
 * crosses channels (StatsScope pins everything else to one). It returns
 * no channel names, stream titles or viewers, nor how many channels are
 * behind a number; the only channel's own
 * numbers it gives as such are the asking streamer's.
 *
 * Every channel with a stream in the period counts, once whatever its
 * size, and the numbers are plain: the average and the median of the
 * channels' own numbers, nothing left out or rounded, even when only one
 * channel is behind them. Channels whose account administrators set aside
 * (StatsIgnored) do not count, as everywhere in the statistics. The period
 * is DAYS days ending last Monday.
 */
final class GlobalStats
{
    public const DAYS = 90;

    /** The tiles, in order, and how each number is shown. */
    public const NUMBERS = [
        'length'   => 'hours',
        'per_week' => 'dec',
        'viewers'  => 'dec',
        'people'   => 'dec',
        'talkers'  => 'pct',
        'messages' => 'dec',
    ];

    /**
     * Everything the page shows.
     *
     * @return array{from:DateTimeImmutable, to:DateTimeImmutable, any:bool, numbers:array<string, ?array{average:float, median:float}>,
     *               own:?array<string, float>, heat:array, categories:list<array{category_id:string, category:string, lift:?float, own:?float}>}
     */
    public static function page(int $userId, string $timezone, ?DateTimeImmutable $now = null): array
    {
        [$from, $to] = self::window($now ?? new DateTimeImmutable());
        $streams  = self::streams($from, $to);
        $channels = self::channels($streams, $to);
        $numbers  = [];

        foreach (array_keys(self::NUMBERS) as $key) {
            $numbers[$key] = self::level(array_column($channels, $key));
        }

        return [
            'from'       => $from,
            'to'         => $to,
            'any'        => $channels !== [],
            'numbers'    => $numbers,
            'own'        => $channels[$userId] ?? null,
            'heat'       => self::heat($streams, $channels, $timezone),
            'categories' => self::categories(array_keys($channels), $userId, $from, $to),
        ];
    }

    /** The period: DAYS days up to the start of this week (Monday, UTC). */
    public static function window(DateTimeImmutable $now): array
    {
        $to = $now->setTimezone(new DateTimeZone('UTC'))->modify('monday this week')->setTime(0, 0);

        return [$to->modify('-' . self::DAYS . ' days'), $to];
    }

    /**
     * The plain average and median of the channels' numbers; null when no
     * channel has one.
     *
     * @param array<int, int|float|null> $values one per channel
     * @return ?array{average:float, median:float}
     */
    public static function level(array $values): ?array
    {
        $values = array_values(array_filter($values, static fn ($v): bool => $v !== null));

        if ($values === []) {
            return null;
        }

        sort($values);
        $n = count($values);

        return ['average' => array_sum($values) / $n, 'median' => ($values[intdiv($n - 1, 2)] + $values[intdiv($n, 2)]) / 2];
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
     * Each channel's own numbers: they leave this class averaged, or to that
     * channel's streamer.
     *
     * @param array<int, list<array<string, mixed>>> $streams
     * @return array<int, array<string, ?float>>
     */
    private static function channels(array $streams, DateTimeImmutable $to): array
    {
        $out = [];

        foreach ($streams as $userId => $rows) {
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
     * How many of the channels are live at each hour of the week, on
     * average and in percent, as StatsView::heatmap() takes it.
     *
     * @param array<int, list<array<string, mixed>>> $streams
     * @param array<int, array<string, ?float>> $channels
     * @return array{hours:array<int, array<int, float>>, viewers:array<int, array<int, float>>, max:float}
     */
    private static function heat(array $streams, array $channels, string $timezone): array
    {
        $empty = array_fill(0, 7, array_fill(0, 24, 0.0));
        $share = $empty;

        foreach ($streams as $userId => $rows) {
            $rows = array_map(static fn (array $r): array => $r + ['avg_viewers' => 0], $rows);

            foreach (ChannelStats::heatmap($rows, $timezone)['hours'] as $day => $hours) {
                foreach ($hours as $hour => $live) {
                    $share[$day][$hour] += min(1.0, $live / $channels[$userId]['weeks']);
                }
            }
        }

        $max = 0.0;

        foreach ($share as $day => $hours) {
            foreach ($hours as $hour => $sum) {
                $share[$day][$hour] = $sum / max(1, count($channels)) * 100;
                $max = max($max, $share[$day][$hour]);
            }
        }

        return ['hours' => $share, 'viewers' => $empty, 'max' => $max];
    }

    /**
     * The period's categories, those most channels streamed first, with how
     * the people in the chat at once compare with each channel's own average
     * (in percent, the average of the channels that streamed it for
     * CategoryStats::MIN_HOURS or more) and the asking channel's own
     * comparison.
     *
     * @param list<int> $channels
     * @return list<array{category_id:string, category:string, lift:?float, own:?float}>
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
            if ((string) $r['name'] !== '') {
                $by[(string) $r['category_id']]['name'] = (string) $r['name'];
                $by[(string) $r['category_id']]['lifts'][(int) $r['user_id']] = (float) $r['usual'] > 0 && (float) $r['secs'] >= CategoryStats::MIN_HOURS * 3600
                    ? ((float) $r['audience'] / (float) $r['usual'] - 1) * 100
                    : null;
            }
        }

        $out = [];

        foreach ($by as $id => $category) {
            $out[] = [
                'category_id' => (string) $id,
                'category' => $category['name'],
                'channels' => count($category['lifts']),
                'lift'     => self::level($category['lifts'])['average'] ?? null,
                'own'      => $category['lifts'][$userId] ?? null,
            ];
        }

        usort($out, static fn (array $a, array $b): int => [$b['channels'], mb_strtolower($a['category'])] <=> [$a['channels'], mb_strtolower($b['category'])]);

        return array_map(static fn (array $c): array => array_diff_key($c, ['channels' => 0]), $out);
    }
}
