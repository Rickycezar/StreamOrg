<?php
declare(strict_types=1);

/**
 * What stands out in one live, as short sentences for its page: how it
 * compared with the channel's lives before it, how the categories did,
 * how many of a raid's people stayed, the new people and the first-timers
 * of the live before who came back, the regulars who missed it, how long
 * the chat took to fill, the biggest drop, the ending, how much of the
 * chat talked, follows right after raids, and the giveaways.
 *
 * Built from StreamStats; lives recorded minute by minute give the
 * category and drop sentences exact numbers, older ones estimates.
 */
final class StreamInsights
{
    /** A change against the lives before, as a share, worth a sentence. */
    private const CHANGE = 0.25;

    /** Minutes in the chat that count as having stayed. */
    private const STAYED_MINUTES = 30;

    /** Minutes after a raid in which a follow counts as coming from it. */
    private const AFTER_RAID = 10;

    /** How many lives back the regulars are looked for, and in how many of them they came. */
    private const REGULAR_LIVES = 5;
    private const REGULAR_MIN   = 3;

    /** Most names listed in one sentence. */
    private const NAMES = 10;

    /**
     * @param array<string, mixed>      $live   ChannelStats::broadcast()
     * @param array<string, mixed>|null $before StreamStats::before()
     * @param array<string, mixed>      $detail StreamStats::detail()
     * @param array<string, mixed>      $around StreamStats::neighbours()
     * @return list<array{tone:string, text:string}>
     */
    public static function for(StatsScope $scope, array $live, ?array $before, array $detail, array $around): array
    {
        $userId = $scope->only($live['user_id']);
        $series = self::series($detail);

        return array_values(array_filter([
            ...self::compared($live, $before),
            ...self::categories($detail),
            ...self::raids($detail['viewers']),
            ...self::newcomers($detail['viewers'], $before),
            self::cameBack($userId, (int) $live['id'], $around['prev']),
            self::missing($userId, $live),
            self::warmUp($series),
            self::drop($series),
            self::ending($series),
            self::talk($detail['viewers']),
            self::followsAfterRaids($detail['events']),
            ...self::giveaways($detail['giveaways'], $detail['viewers'], $detail['events']),
        ]));
    }

    /** A sentence from a label in ui.stream_insights. */
    private static function say(string $tone, string $key, mixed ...$values): array
    {
        return ['tone' => $tone, 'text' => sprintf(__('ui.stream_insights.' . $key), ...$values)];
    }

    /**
     * People in the chat over the live, with the slice length in seconds
     * and each slice's label and category: recorded minutes when there are
     * some, else the estimate from first and last seen.
     *
     * @return array{values:list<float>, labels:list<string>, step:int, minutes:bool, tips:list<string>}
     */
    private static function series(array $detail): array
    {
        $mm = $detail['minutes'];

        if ($mm !== null) {
            return ['values' => array_map(static fn ($v): float => (float) ($v ?? 0), $mm['chatters']), 'labels' => $mm['labels'], 'step' => $mm['step'] * 60, 'minutes' => true, 'tips' => $mm['tips']];
        }

        $tl = $detail['timeline'];

        return ['values' => array_map('floatval', $tl['present']), 'labels' => $tl['labels'], 'step' => $tl['step'], 'minutes' => false, 'tips' => $tl['tips']];
    }

    /**
     * Up to two of the biggest changes against the lives before (people in
     * the chat, messages, average viewers, follows), at least CHANGE.
     *
     * @return list<array{tone:string, text:string}>
     */
    private static function compared(array $live, ?array $before): array
    {
        if ($before === null) {
            return [];
        }

        $changes = [];

        foreach (['chatters' => 'int', 'messages' => 'int', 'avg_viewers' => 'dec', 'follows' => 'int'] as $key => $format) {
            $was = (float) $before[$key];

            if ($was >= 1 && abs((float) $live[$key] / $was - 1) >= self::CHANGE) {
                $changes[$key] = [(float) $live[$key] / $was - 1, $format, $was];
            }
        }

        uasort($changes, static fn (array $a, array $b): int => abs($b[0]) <=> abs($a[0]));

        $out = [];

        foreach (array_slice($changes, 0, 2, true) as $key => [$change, $format, $was]) {
            $out[] = self::say($change > 0 ? 'ok' : 'warn', $change > 0 ? 'compare_up' : 'compare_down',
                __('ui.stream_insights.m_' . $key), StatsView::num(abs($change) * 100, 'pct'), StatsView::num($live[$key], $format), StatsView::num($was, $format));
        }

        return $out;
    }

    /**
     * Where the chat was liveliest against where it was quietest (messages
     * an hour, categories played at least 10 minutes), and, with recorded
     * minutes, the stretch that lost or won the most people.
     *
     * @return list<array{tone:string, text:string}>
     */
    private static function categories(array $detail): array
    {
        $out  = [];
        $rate = [];

        foreach ($detail['categories'] as $c) {
            $hours = ((new DateTimeImmutable($c['to']))->getTimestamp() - (new DateTimeImmutable($c['from']))->getTimestamp()) / 3600;

            if ($hours >= 1 / 6 && $c['name'] !== '—') {
                $rate[$c['name']] = $c['messages'] / $hours;
            }
        }

        if (count($rate) >= 2) {
            arsort($rate);
            $best  = array_key_first($rate);
            $worst = array_key_last($rate);

            if ($rate[$worst] > 0 && $rate[$best] / $rate[$worst] >= 1.5) {
                $out[] = self::say('accent', 'category_chat', StatsView::num($rate[$best] / $rate[$worst], 'dec'), $best, $worst, StatsView::num($rate[$best]), StatsView::num($rate[$worst]));
            } elseif ($rate[$worst] === 0.0 && $rate[$best] > 0) {
                $out[] = self::say('accent', 'category_silent', $best, $worst);
            }
        }

        $runs = array_values(array_filter($detail['runs'], static fn (array $r): bool => $r['start'] !== null && $r['end'] !== null && $r['minutes'] >= 10));

        if ($runs !== []) {
            usort($runs, static fn (array $a, array $b): int => ($a['end'] - $a['start']) <=> ($b['end'] - $b['start']));
            $lost = $runs[0];
            $won  = $runs[count($runs) - 1];

            if ($lost['end'] - $lost['start'] <= -5) {
                $out[] = self::say('warn', 'category_lost', StatsView::num($lost['start'] - $lost['end']), $lost['category'], StatsView::num($lost['start']), StatsView::num($lost['end']));
            }

            if ($won !== $lost && $won['end'] - $won['start'] >= 5) {
                $out[] = self::say('ok', 'category_won', StatsView::num($won['end'] - $won['start']), $won['category'], StatsView::num($won['start']), StatsView::num($won['end']));
            }
        }

        return $out;
    }

    /**
     * Per raid (the three biggest), how many of the people who came with
     * it stayed STAYED_MINUTES and how many followed.
     *
     * @return list<array{tone:string, text:string}>
     */
    private static function raids(array $viewers): array
    {
        $by = [];

        foreach ($viewers as $v) {
            if ($v['raid'] === null) {
                continue;
            }

            $by[$v['raid']] ??= ['came' => 0, 'stayed' => 0, 'followed' => 0];
            $by[$v['raid']]['came']++;
            $by[$v['raid']]['stayed']   += $v['hours'] * 60 >= self::STAYED_MINUTES ? 1 : 0;
            $by[$v['raid']]['followed'] += $v['followed'] ? 1 : 0;
        }

        uasort($by, static fn (array $a, array $b): int => $b['came'] <=> $a['came']);

        $out = [];

        foreach (array_slice($by, 0, 3, true) as $raider => $r) {
            $out[] = self::say($r['stayed'] * 2 >= $r['came'] ? 'ok' : 'muted', 'raid', StatsView::num($r['came']), $raider, StatsView::num($r['stayed']), StatsView::num($r['followed']));
        }

        return $out;
    }

    /**
     * How many came for the first time, and of them how many stayed and
     * followed; only when there are lives before (else everyone is new).
     *
     * @return list<array{tone:string, text:string}>
     */
    private static function newcomers(array $viewers, ?array $before): array
    {
        $new = array_filter($viewers, static fn (array $v): bool => $v['is_new']);

        if ($before === null || $new === []) {
            return [];
        }

        $stayed   = count(array_filter($new, static fn (array $v): bool => $v['hours'] * 60 >= self::STAYED_MINUTES));
        $followed = count(array_filter($new, static fn (array $v): bool => $v['followed']));

        return [self::say('accent', 'newcomers', StatsView::num(count($new)), StatsView::num($stayed), StatsView::num($followed))];
    }

    /**
     * Of the people at their first live in the channel in the live before
     * this one, how many came back to this one (at least three of them).
     *
     * @param ?array{id:int, started_at:string} $prev
     */
    private static function cameBack(int $userId, int $liveId, ?array $prev): ?array
    {
        if ($prev === null) {
            return null;
        }

        $statement = Database::connection()->prepare(
            "SELECT count(*) AS firsts,
                    count(*) FILTER (WHERE EXISTS (SELECT 1 FROM chat_viewer_stats x WHERE x.broadcast_id = :live AND x.user_id = :user AND x.viewer_id = p.viewer_id)) AS back
               FROM (SELECT DISTINCT s.viewer_id FROM chat_viewer_stats s
                      WHERE s.broadcast_id = :prev AND s.user_id = :user AND " . ChannelStats::personSql('s') . "
                        AND NOT EXISTS (SELECT 1 FROM chat_viewer_stats o JOIN twitch_broadcasts ob ON ob.id = o.broadcast_id AND ob.user_id = o.user_id
                                         WHERE o.user_id = :user AND o.viewer_id = s.viewer_id AND ob.started_at < :at)) p"
        );
        $statement->execute(['user' => $userId, 'live' => $liveId, 'prev' => $prev['id'], 'at' => $prev['started_at']]);
        $r = $statement->fetch();

        if ((int) $r['firsts'] < 3) {
            return null;
        }

        return self::say((int) $r['back'] * 3 >= (int) $r['firsts'] ? 'ok' : 'muted', 'came_back', StatsView::num((int) $r['back']), StatsView::num((int) $r['firsts']));
    }

    /** The regulars (in REGULAR_MIN of the REGULAR_LIVES lives before) who did not come to this one. */
    private static function missing(int $userId, array $live): ?array
    {
        $statement = Database::connection()->prepare(
            "WITH prev AS (SELECT id FROM twitch_broadcasts WHERE user_id = :user AND started_at < :at ORDER BY started_at DESC LIMIT " . self::REGULAR_LIVES . ")
             SELECT coalesce(cv.display_name, cv.login) AS name
               FROM chat_viewer_stats s JOIN chat_viewers cv ON cv.twitch_user_id = s.viewer_id
              WHERE s.user_id = :user AND s.broadcast_id IN (SELECT id FROM prev) AND " . ChannelStats::personSql('s') . "
                AND NOT EXISTS (SELECT 1 FROM chat_viewer_stats x WHERE x.broadcast_id = :live AND x.user_id = :user AND x.viewer_id = s.viewer_id)
              GROUP BY s.viewer_id, cv.display_name, cv.login
             HAVING count(DISTINCT s.broadcast_id) >= " . self::REGULAR_MIN . "
              ORDER BY count(DISTINCT s.broadcast_id) DESC, sum(s.watch_seconds) DESC"
        );
        $statement->execute(['user' => $userId, 'live' => $live['id'], 'at' => $live['started_at']]);
        $names = $statement->fetchAll(PDO::FETCH_COLUMN);

        if ($names === []) {
            return null;
        }

        $list = implode(', ', array_slice($names, 0, self::NAMES));

        if (count($names) > self::NAMES) {
            $list .= ' ' . sprintf(__('ui.stream_insights.more'), count($names) - self::NAMES);
        }

        return self::say('muted', 'missing', self::REGULAR_MIN, self::REGULAR_LIVES, $list);
    }

    /** How long the chat took to reach 80% of its peak. */
    private static function warmUp(array $series): ?array
    {
        $peak = max([0, ...$series['values']]);

        if ($peak < 5) {
            return null;
        }

        foreach ($series['values'] as $i => $v) {
            if ($v >= 0.8 * $peak) {
                return $i === 0 ? null : self::say('muted', 'warm_up', StatsView::duration($i * $series['step']));
            }
        }

        return null;
    }

    /** The ten minutes (or the nearest slice) in which the chat lost the most people, if a real drop. */
    private static function drop(array $series): ?array
    {
        $values = $series['values'];
        $peak   = max([0, ...$values]);
        $span   = max(1, (int) round(600 / $series['step']));
        $best   = null;

        for ($i = 0; $i + $span < count($values) - 1; $i++) {
            $lost = $values[$i] - $values[$i + $span];

            if ($best === null || $lost > $best[1]) {
                $best = [$i, $lost];
            }
        }

        if ($best === null || $best[1] < max(3, 0.15 * $peak)) {
            return null;
        }

        [$i, $lost] = $best;
        $where = '';

        if ($series['minutes']) {
            $parts = explode(' · ', $series['tips'][$i + $span]);
            $where = count($parts) > 2 ? ' (' . $parts[2] . ')' : '';
        }

        return self::say('warn', 'drop', StatsView::num($lost, 'int'), $series['labels'][$i], $series['labels'][$i + $span], $where);
    }

    /** People at the end against the peak; said only when strong or weak. */
    private static function ending(array $series): ?array
    {
        $values = $series['values'];
        $peak   = max([0, ...$values]);

        if ($peak < 5 || count($values) < 4) {
            return null;
        }

        $share = $values[count($values) - 2] / $peak;

        return match (true) {
            $share >= 0.8 => self::say('ok', 'ending_strong', StatsView::num($share * 100, 'pct')),
            $share <= 0.5 => self::say('warn', 'ending_weak', StatsView::num($share * 100, 'pct')),
            default       => null,
        };
    }

    /** The share of the chat that never typed, and who talked the most. */
    private static function talk(array $viewers): ?array
    {
        if (count($viewers) < 5) {
            return null;
        }

        $silent = count(array_filter($viewers, static fn (array $v): bool => $v['messages'] === 0));
        $top    = array_filter($viewers, static fn (array $v): bool => $v['messages'] > 0);
        usort($top, static fn (array $a, array $b): int => $b['messages'] <=> $a['messages']);
        $names  = implode(', ', array_map(static fn (array $v): string => $v['name'] . ' (' . StatsView::num($v['messages']) . ')', array_slice($top, 0, 3)));

        return $top === []
            ? self::say('muted', 'all_silent')
            : self::say('muted', 'talk', StatsView::num($silent / count($viewers) * 100, 'pct'), $names);
    }

    /** How many of the follows came within AFTER_RAID minutes of a raid. */
    private static function followsAfterRaids(array $events): ?array
    {
        $raids   = array_column(array_filter($events, static fn (array $e): bool => $e['type'] === 'raid'), 'offset');
        $follows = array_column(array_filter($events, static fn (array $e): bool => $e['type'] === 'follow'), 'offset');

        if ($raids === [] || count($follows) < 3) {
            return null;
        }

        $after = count(array_filter($follows, static function (int $at) use ($raids): bool {
            foreach ($raids as $raid) {
                if ($at >= $raid && $at <= $raid + self::AFTER_RAID * 60) {
                    return true;
                }
            }

            return false;
        }));

        return $after < 2 ? null : self::say('accent', 'follows_after_raid', StatsView::num($after), StatsView::num(count($follows)), self::AFTER_RAID);
    }

    /**
     * Per giveaway with entries: how many entered, how many of them were
     * at their first live in the channel, and the follows while it took
     * entries.
     *
     * @return list<array{tone:string, text:string}>
     */
    private static function giveaways(array $giveaways, array $viewers, array $events): array
    {
        $new = array_flip(array_column(array_filter($viewers, static fn (array $v): bool => $v['is_new']), 'id'));
        $out = [];

        foreach ($giveaways as $g) {
            if ($g['entries'] === 0 || $g['first_entry'] === null) {
                continue;
            }

            $from    = (new DateTimeImmutable($g['first_entry']))->getTimestamp();
            $to      = (new DateTimeImmutable($g['last_entry']))->getTimestamp();
            $follows = count(array_filter($events, static function (array $e) use ($from, $to): bool {
                $at = (new DateTimeImmutable($e['at']))->getTimestamp();

                return $e['type'] === 'follow' && $at >= $from && $at <= $to;
            }));
            $fresh   = count(array_filter($g['entrants'], static fn (string $id): bool => isset($new[$id])));

            $out[] = self::say('muted', 'giveaway', $g['title'], StatsView::num($g['entries']), StatsView::num($fresh), StatsView::num($follows));
        }

        return $out;
    }
}
