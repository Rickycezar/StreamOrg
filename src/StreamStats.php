<?php
declare(strict_types=1);

/**
 * One live in detail, for its channel's statistics (/stats/stream) and
 * Administration (/admin/channels/stream): the chat over the stream's
 * time (who was in the chat's viewer list, who arrived, and what happened),
 * the categories and content played, every event, the giveaways, and
 * everyone who was there (new to the channel or back, followed, came with
 * a raid, supported). Compared with the channel's lives before it.
 *
 * Lives recorded minute by minute (since 090_stream_timelines) show the
 * chat and messages per minute, how each category did, and each person's
 * own minutes. Twitch's viewer count per minute is recorded too but not
 * shown yet (it is being gathered for a few months first); older lives only have when
 * each person was first and last seen in each category and content, so a
 * person who left and came back counts as there in between.
 */
final class StreamStats
{
    /**
     * Whether each person's own timeline (their minutes in the chat and
     * when they chatted) opens from the people list. Off while the data
     * builds up; the minutes are recorded either way.
     */
    public const VIEWER_TIMELINES = false;

    /** How many earlier lives the comparison averages. */
    public const COMPARE_LIVES = 10;

    /** How long after a raid someone first seen in the live counts as having come with it. */
    public const RAID_MINUTES = 10;

    /** The event types that count as support. */
    private const SUPPORT = ['sub', 'resub', 'gift_sub', 'community_gift', 'prime_upgrade', 'gift_upgrade', 'cheer', 'charity'];

    /**
     * The averages of the channel's lives before this one (at most
     * COMPARE_LIVES), or null when there were none.
     *
     * @param array<string, mixed> $live ChannelStats::broadcast()
     * @return ?array{lives:int, seconds:float, avg_viewers:float, peak:float, viewer_hours:float, chatters:float, talkers:float, messages:float, per_hour:float, follows:float, raids:float}
     */
    public static function before(StatsScope $scope, array $live): ?array
    {
        $rows = ChannelStats::broadcastsBefore($scope, $live['user_id'], $live['started_at'], self::COMPARE_LIVES);

        if ($rows === []) {
            return null;
        }

        $avg = ['lives' => count($rows)];

        foreach (['seconds', 'avg_viewers', 'peak', 'viewer_hours', 'chatters', 'talkers', 'messages', 'per_hour', 'follows', 'raids'] as $key) {
            $avg[$key] = round(array_sum(array_column($rows, $key)) / count($rows), 1);
        }

        return $avg;
    }

    /**
     * The channel's lives just before and after this one, for moving
     * between them.
     *
     * @param array<string, mixed> $live
     * @return array{prev:?array{id:int, started_at:string, title:string}, next:?array{id:int, started_at:string, title:string}}
     */
    public static function neighbours(StatsScope $scope, array $live): array
    {
        $pick = static function (string $sql) use ($scope, $live): ?array {
            $statement = Database::connection()->prepare($sql);
            $statement->execute(['user' => $scope->only($live['user_id']), 'at' => $live['started_at']]);
            $row = $statement->fetch();

            return $row === false ? null : ['id' => (int) $row['id'], 'started_at' => (string) $row['started_at'], 'title' => (string) $row['title']];
        };

        return [
            'prev' => $pick('SELECT id, started_at, coalesce(title, \'\') AS title FROM twitch_broadcasts WHERE user_id = :user AND started_at < :at ORDER BY started_at DESC LIMIT 1'),
            'next' => $pick('SELECT id, started_at, coalesce(title, \'\') AS title FROM twitch_broadcasts WHERE user_id = :user AND started_at > :at ORDER BY started_at LIMIT 1'),
        ];
    }

    /**
     * Everything about the live past its summary.
     *
     * @param array<string, mixed> $live ChannelStats::broadcast()
     * @return array{minutes:?array, runs:list<array>, timeline:array, categories:list<array>, contents:list<array>, events:list<array>, totals:array, viewers:list<array>, giveaways:list<array>}
     */
    public static function detail(StatsScope $scope, array $live): array
    {
        $userId = $scope->only($live['user_id']);
        $start  = (new DateTimeImmutable($live['started_at']))->getTimestamp();
        $end    = $start + max(60, (int) $live['seconds']);
        $events = self::events($userId, $live);
        $people = self::people($userId, (int) $live['id']);

        $minutes = self::minutes((int) $live['id']);

        return [
            'minutes'    => $minutes === [] ? null : self::byMinute($minutes, $events, $start, $end),
            'runs'       => $minutes === [] ? [] : self::runs($minutes, $events, $start),
            'timeline'   => self::timeline($people['spans'], $events, $start, $end),
            'categories' => self::segments($userId, (int) $live['id'], 'category'),
            'contents'   => self::segments($userId, (int) $live['id'], 'content'),
            'events'     => $events,
            'totals'     => self::totals($events, $people['viewers']),
            'viewers'    => self::viewers($people['viewers'], $events),
            'giveaways'  => self::giveaways($userId, $live),
        ];
    }

    /**
     * The live's minutes as recorded, oldest first.
     *
     * @return list<array{minute:int, chatters:?int, messages:int, talkers:int, category_id:string, category:string}>
     */
    private static function minutes(int $liveId): array
    {
        $statement = Database::connection()->prepare(
            'SELECT minute, chatters, messages, talkers, category_id, coalesce(nullif(category_name, \'\'), \'—\') AS category
               FROM twitch_broadcast_minutes WHERE broadcast_id = ? ORDER BY minute'
        );
        $statement->execute([$liveId]);

        return array_map(static fn (array $r): array => [
            'minute'      => (int) $r['minute'],
            'chatters'    => $r['chatters'] === null ? null : (int) $r['chatters'],
            'messages'    => (int) $r['messages'],
            'talkers'     => (int) $r['talkers'],
            'category_id' => (string) $r['category_id'],
            'category'    => (string) $r['category'],
        ], $statement->fetchAll());
    }

    /** The slice the minute charts group minutes in, so a live has at most about 120 points. */
    public static function minuteStep(int $minutes): int
    {
        foreach ([1, 2, 3, 5, 10] as $step) {
            if ($minutes / $step <= 120) {
                return $step;
            }
        }

        return 15;
    }

    /**
     * The recorded minutes grouped in slices of minuteStep(): people in
     * the chat on average, messages and people who chatted,
     * the category, and the support in each slice (follows, subscriptions
     * and gifts, bits, raid viewers).
     *
     * @param list<array<string, mixed>> $minutes
     * @param list<array<string, mixed>> $events
     * @return array{step:int, count:int, labels:list<string>, tips:list<string>, chatters:list<?float>, messages:list<int>, talkers:list<int>, follows:list<int>, support:list<int>, bits:list<int>, raids:list<int>}
     */
    private static function byMinute(array $minutes, array $events, int $start, int $end): array
    {
        $length = (int) max(1, ceil(($end - $start) / 60), max(array_column($minutes, 'minute')) + 1);
        $step   = self::minuteStep($length);
        $count  = (int) ceil($length / $step);
        $zone   = new DateTimeZone(ChannelStats::zone());
        $sum    = ['chatters' => array_fill(0, $count, 0)];
        $n      = $sum;
        $out    = ['step' => $step, 'count' => $count, 'labels' => [], 'tips' => []];
        $cats   = array_fill(0, $count, []);

        foreach (['messages', 'talkers', 'follows', 'support', 'bits', 'raids'] as $key) {
            $out[$key] = array_fill(0, $count, 0);
        }

        foreach ($minutes as $m) {
            $i = min($count - 1, intdiv($m['minute'], $step));

            if ($m['chatters'] !== null) {
                $sum['chatters'][$i] += $m['chatters'];
                $n['chatters'][$i]++;
            }

            $out['messages'][$i] += $m['messages'];
            $out['talkers'][$i]   = max($out['talkers'][$i], $m['talkers']);
            $cats[$i][$m['category']] = true;
        }

        foreach ($events as $e) {
            $i = min($count - 1, intdiv(intdiv($e['offset'], 60), $step));

            match (true) {
                $e['type'] === 'follow'                   => $out['follows'][$i]++,
                $e['type'] === 'raid'                     => $out['raids'][$i] += max(1, (int) $e['amount']),
                $e['type'] === 'cheer'                    => $out['bits'][$i] += (int) $e['amount'],
                in_array($e['type'], self::SUPPORT, true) => $out['support'][$i] += $e['type'] === 'community_gift' ? max(1, (int) $e['amount']) : 1,
                default                                   => null,
            };
        }

        for ($i = 0; $i < $count; $i++) {
            $out['chatters'][$i] = $n['chatters'][$i] > 0 ? round($sum['chatters'][$i] / $n['chatters'][$i], 1) : null;
            $at = (new DateTimeImmutable('@' . ($start + $i * $step * 60)))->setTimezone($zone);
            $out['labels'][] = $at->format('H:i');
            $out['tips'][]   = $at->format('H:i') . ' · ' . StatsView::duration($i * $step * 60) . ($cats[$i] !== [] ? ' · ' . implode(' / ', array_keys($cats[$i])) : '');
        }

        return $out;
    }

    /**
     * The live's stretches in one category, in order (a category played
     * twice shows twice): when, people in the chat at its start, end, on
     * average and at most, messages a minute, how many chatted, and the
     * follows and support during it.
     *
     * @param list<array<string, mixed>> $minutes
     * @param list<array<string, mixed>> $events
     * @return list<array<string, mixed>>
     */
    private static function runs(array $minutes, array $events, int $start): array
    {
        $runs = [];

        foreach ($minutes as $m) {
            $last = array_key_last($runs);

            if ($last === null || $runs[$last]['category_id'] !== $m['category_id']) {
                $runs[] = ['category_id' => $m['category_id'], 'category' => $m['category'], 'from' => $m['minute'], 'to' => $m['minute'], 'list' => []];
                $last = array_key_last($runs);
            }

            $runs[$last]['to'] = $m['minute'];
            $runs[$last]['list'][] = $m;
        }

        return array_map(static function (array $r) use ($events, $start): array {
            $chatters = array_values(array_filter(array_column($r['list'], 'chatters'), static fn ($v): bool => $v !== null));
            $minutes  = $r['to'] - $r['from'] + 1;
            $in       = array_filter($events, static fn (array $e): bool => intdiv($e['offset'], 60) >= $r['from'] && intdiv($e['offset'], 60) <= $r['to']);
            $count    = static fn (array $types): int => count(array_filter($in, static fn (array $e): bool => in_array($e['type'], $types, true)));

            return [
                'category_id' => $r['category_id'],
                'category'    => $r['category'],
                'from'        => date(DATE_ATOM, $start + $r['from'] * 60),
                'to'          => date(DATE_ATOM, $start + ($r['to'] + 1) * 60),
                'minutes'     => $minutes,
                'start'       => $chatters[0] ?? null,
                'end'         => $chatters === [] ? null : $chatters[count($chatters) - 1],
                'avg'         => $chatters === [] ? null : round(array_sum($chatters) / count($chatters), 1),
                'peak'        => $chatters === [] ? null : max($chatters),
                'talkers'     => max([0, ...array_column($r['list'], 'talkers')]),
                'per_minute'  => round(array_sum(array_column($r['list'], 'messages')) / max(1, $minutes), 1),
                'follows'     => $count(['follow']),
                'support'     => $count(self::SUPPORT),
                'raids'       => $count(['raid']),
            ];
        }, $runs);
    }

    /**
     * The live's events, oldest first, with how far into the live each
     * happened.
     *
     * @param array<string, mixed> $live
     * @return list<array<string, mixed>>
     */
    private static function events(int $userId, array $live): array
    {
        $statement = Database::connection()->prepare(
            "SELECT e.at, e.type, e.actor_id, e.actor_login, coalesce(e.actor_name, e.actor_login, '') AS actor_name, e.amount, e.tier, e.data
               FROM channel_events e JOIN twitch_broadcasts b ON b.id = :live AND b.user_id = e.user_id
              WHERE e.user_id = :user AND e.type <> 'unfollow'
                AND e.at BETWEEN b.started_at AND coalesce(b.ended_at, b.last_seen_at, now())
              ORDER BY e.at"
        );
        $statement->execute(['user' => $userId, 'live' => $live['id']]);
        $start = (new DateTimeImmutable($live['started_at']))->getTimestamp();

        return array_map(static fn (array $r): array => [
            'at'         => (string) $r['at'],
            'offset'     => max(0, (new DateTimeImmutable((string) $r['at']))->getTimestamp() - $start),
            'type'       => (string) $r['type'],
            'actor_id'   => (string) ($r['actor_id'] ?? ''),
            'actor_name' => (string) $r['actor_name'],
            'amount'     => $r['amount'] === null ? null : (int) $r['amount'],
            'tier'       => $r['tier'] === null ? null : (string) $r['tier'],
            'data'       => json_decode((string) $r['data'], true) ?: [],
        ], $statement->fetchAll());
    }

    /**
     * Who was in the live's chat: per person their time, messages and when
     * first and last seen, whether it was their first live in the channel
     * and how many lives before it they came to; and every span (first to
     * last seen, per category and content) for the timeline.
     *
     * @return array{viewers:list<array<string, mixed>>, spans:list<array{0:int, 1:int, 2:string}>}
     */
    private static function people(int $userId, int $liveId): array
    {
        $statement = Database::connection()->prepare(
            "SELECT s.viewer_id, cv.login, coalesce(cv.display_name, cv.login) AS name,
                    sum(s.watch_seconds) AS watch, sum(s.messages) AS messages,
                    min(s.first_seen_at) AS first_seen, max(s.last_seen_at) AS last_seen,
                    (SELECT count(DISTINCT p.broadcast_id) FROM chat_viewer_stats p JOIN twitch_broadcasts pb ON pb.id = p.broadcast_id AND pb.user_id = p.user_id
                      WHERE p.user_id = :user AND p.viewer_id = s.viewer_id AND pb.started_at < (SELECT started_at FROM twitch_broadcasts WHERE id = :live)) AS before,
                    json_agg(json_build_array(extract(epoch FROM s.first_seen_at)::bigint, extract(epoch FROM s.last_seen_at)::bigint)) AS spans,
                    (SELECT t.present::text FROM chat_viewer_timelines t WHERE t.broadcast_id = :live AND t.viewer_id = s.viewer_id) AS present,
                    (SELECT array_to_json(t.said) FROM chat_viewer_timelines t WHERE t.broadcast_id = :live AND t.viewer_id = s.viewer_id) AS said
               FROM chat_viewer_stats s JOIN chat_viewers cv ON cv.twitch_user_id = s.viewer_id
              WHERE s.broadcast_id = :live AND s.user_id = :user AND " . ChannelStats::personSql('s') . "
              GROUP BY s.viewer_id, cv.login, cv.display_name
              ORDER BY watch DESC, messages DESC"
        );
        $statement->execute(['user' => $userId, 'live' => $liveId]);

        $viewers = [];
        $spans   = [];

        foreach ($statement->fetchAll() as $r) {
            $id = (string) $r['viewer_id'];

            foreach (json_decode((string) $r['spans'], true) ?: [] as $span) {
                $spans[] = [(int) $span[0], (int) $span[1], $id];
            }

            $viewers[] = [
                'id'         => $id,
                'login'      => (string) $r['login'],
                'name'       => (string) $r['name'],
                'hours'      => round((int) $r['watch'] / 3600, 2),
                'messages'   => (int) $r['messages'],
                'first_seen' => (string) $r['first_seen'],
                'last_seen'  => (string) $r['last_seen'],
                'before'     => (int) $r['before'],
                'is_new'     => (int) $r['before'] === 0,
                'present'    => $r['present'] === null ? null : (string) $r['present'],
                'said'       => $r['said'] === null ? [] : array_map('intval', json_decode((string) $r['said'], true) ?: []),
            ];
        }

        return ['viewers' => $viewers, 'spans' => $spans];
    }

    /**
     * The live cut into equal slices (5, 10 or 15 minutes, by its length):
     * per slice, how many people were in the chat, how many arrived, and
     * the follows, raids, support and bits in it.
     *
     * @param list<array{0:int, 1:int, 2:string}> $spans
     * @param list<array<string, mixed>> $events
     * @return array{step:int, labels:list<string>, tips:list<string>, present:list<int>, arrived:list<int>, follows:list<int>, raids:list<int>, support:list<int>, bits:list<int>}
     */
    private static function timeline(array $spans, array $events, int $start, int $end): array
    {
        $length = $end - $start;
        $step   = $length <= 2 * 3600 ? 300 : ($length <= 6 * 3600 ? 600 : 900);
        $count  = max(1, (int) ceil($length / $step));
        $zone   = new DateTimeZone(ChannelStats::zone());
        $out    = ['step' => $step, 'labels' => [], 'tips' => []];

        foreach (['present', 'arrived', 'follows', 'raids', 'support', 'bits'] as $key) {
            $out[$key] = array_fill(0, $count, 0);
        }

        $present = array_fill(0, $count, []);
        $first   = [];

        foreach ($spans as [$from, $to, $id]) {
            $a = max(0, intdiv(max(0, $from - $start), $step));
            $b = min($count - 1, intdiv(max(0, $to - $start), $step));

            for ($i = $a; $i <= $b; $i++) {
                $present[$i][$id] = true;
            }

            $first[$id] = min($first[$id] ?? PHP_INT_MAX, $from);
        }

        foreach ($first as $from) {
            $out['arrived'][min($count - 1, intdiv(max(0, $from - $start), $step))]++;
        }

        foreach ($events as $e) {
            $i = min($count - 1, intdiv($e['offset'], $step));

            match (true) {
                $e['type'] === 'follow'                 => $out['follows'][$i]++,
                $e['type'] === 'raid'                   => $out['raids'][$i] += max(1, (int) $e['amount']),
                $e['type'] === 'cheer'                  => $out['bits'][$i] += (int) $e['amount'],
                in_array($e['type'], self::SUPPORT, true) => $out['support'][$i] += $e['type'] === 'community_gift' ? max(1, (int) $e['amount']) : 1,
                default                                 => null,
            };
        }

        for ($i = 0; $i < $count; $i++) {
            $out['present'][$i] = count($present[$i]);
            $at = (new DateTimeImmutable('@' . ($start + $i * $step)))->setTimezone($zone);
            $out['labels'][] = $at->format('H:i');
            $out['tips'][]   = $at->format('H:i') . '–' . $at->modify('+' . $step . ' seconds')->format('H:i') . ' · ' . StatsView::duration($i * $step);
        }

        return $out;
    }

    /**
     * The live by category or by the content shown: people, talkers,
     * messages, time in the chat, and from when to when.
     *
     * @return list<array{id:string, name:string, people:int, talkers:int, messages:int, hours:float, from:string, to:string}>
     */
    private static function segments(int $userId, int $liveId, string $by): array
    {
        $key  = $by === 'category' ? "s.category_id" : "s.stream_id::text";
        $name = $by === 'category' ? "coalesce(nullif(max(s.category_name), ''), '—')" : "coalesce(max(st.title), '—')";
        $join = $by === 'category' ? '' : 'LEFT JOIN streams st ON st.id = s.stream_id AND st.user_id = s.user_id';
        $only = $by === 'category' ? '' : 'AND s.stream_id IS NOT NULL';

        $statement = Database::connection()->prepare(
            "SELECT {$key} AS id, {$name} AS name, count(DISTINCT s.viewer_id) AS people,
                    count(DISTINCT s.viewer_id) FILTER (WHERE s.messages > 0) AS talkers,
                    sum(s.messages) AS messages, sum(s.watch_seconds) AS watch, min(s.first_seen_at) AS from_at, max(s.last_seen_at) AS to_at
               FROM chat_viewer_stats s {$join}
              WHERE s.broadcast_id = :live AND s.user_id = :user {$only} AND " . ChannelStats::personSql('s') . "
              GROUP BY 1 ORDER BY min(s.first_seen_at)"
        );
        $statement->execute(['user' => $userId, 'live' => $liveId]);

        return array_map(static fn (array $r): array => [
            'id'       => (string) $r['id'],
            'name'     => (string) $r['name'],
            'people'   => (int) $r['people'],
            'talkers'  => (int) $r['talkers'],
            'messages' => (int) $r['messages'],
            'hours'    => round((int) $r['watch'] / 3600, 1),
            'from'     => (string) $r['from_at'],
            'to'       => (string) $r['to_at'],
        ], $statement->fetchAll());
    }

    /**
     * The live's totals beyond the summary: new and returning people,
     * subscriptions and gifts, bits, viewers brought by raids, and people
     * who came with them.
     *
     * @param list<array<string, mixed>> $events
     * @param list<array<string, mixed>> $viewers
     * @return array{new:int, returning:int, subs:int, gifted:int, bits:int, raid_viewers:int, supporters:int}
     */
    private static function totals(array $events, array $viewers): array
    {
        $t = ['new' => 0, 'returning' => 0, 'subs' => 0, 'gifted' => 0, 'bits' => 0, 'raid_viewers' => 0, 'supporters' => 0];

        foreach ($viewers as $v) {
            $t[$v['is_new'] ? 'new' : 'returning']++;
        }

        $supporters = [];

        foreach ($events as $e) {
            match ($e['type']) {
                'sub', 'resub', 'prime_upgrade', 'gift_upgrade' => $t['subs']++,
                'gift_sub'       => $t['gifted']++,
                'community_gift' => $t['gifted'] += max(1, (int) $e['amount']),
                'cheer'          => $t['bits'] += (int) $e['amount'],
                'raid'           => $t['raid_viewers'] += (int) $e['amount'],
                default          => null,
            };

            if (in_array($e['type'], self::SUPPORT, true) && $e['actor_id'] !== '') {
                $supporters[$e['actor_id']] = true;
            }
        }

        $t['supporters'] = count($supporters);

        return $t;
    }

    /**
     * Everyone in the live, with what they did in it: followed, came with
     * a raid (first seen from a minute before to RAID_MINUTES after it),
     * subscribed, gifted or cheered.
     *
     * @param list<array<string, mixed>> $viewers
     * @param list<array<string, mixed>> $events
     * @return list<array<string, mixed>>
     */
    private static function viewers(array $viewers, array $events): array
    {
        $raids  = array_values(array_filter($events, static fn (array $e): bool => $e['type'] === 'raid'));
        $by     = [];

        foreach ($events as $e) {
            if ($e['actor_id'] === '') {
                continue;
            }

            $by[$e['actor_id']] ??= ['followed' => false, 'subs' => 0, 'gifted' => 0, 'bits' => 0];

            match ($e['type']) {
                'follow'                                        => $by[$e['actor_id']]['followed'] = true,
                'sub', 'resub', 'prime_upgrade', 'gift_upgrade' => $by[$e['actor_id']]['subs']++,
                'gift_sub'                                      => $by[$e['actor_id']]['gifted']++,
                'community_gift'                                => $by[$e['actor_id']]['gifted'] += max(1, (int) $e['amount']),
                'cheer'                                         => $by[$e['actor_id']]['bits'] += (int) $e['amount'],
                default                                         => null,
            };
        }

        return array_map(static function (array $v) use ($raids, $by): array {
            $first = (new DateTimeImmutable($v['first_seen']))->getTimestamp();
            $raid  = null;

            foreach ($raids as $r) {
                $at = (new DateTimeImmutable($r['at']))->getTimestamp();

                if ($first >= $at - 60 && $first <= $at + self::RAID_MINUTES * 60) {
                    $raid = $r['actor_name'];
                    break;
                }
            }

            return $v + ['raid' => $raid] + ($by[$v['id']] ?? ['followed' => false, 'subs' => 0, 'gifted' => 0, 'bits' => 0]);
        }, $viewers);
    }

    /**
     * The channel's giveaways created or drawn during the live.
     *
     * @param array<string, mixed> $live
     * @return list<array{id:int, title:string, status:string, entries:int, winners:int, first_entry:?string, last_entry:?string, entrants:list<string>}>
     */
    private static function giveaways(int $userId, array $live): array
    {
        $statement = Database::connection()->prepare(
            "SELECT g.id, g.title, g.status,
                    (SELECT count(*) FROM giveaway_entries WHERE giveaway_id = g.id) AS entries,
                    (SELECT count(*) FROM giveaway_winners WHERE giveaway_id = g.id AND cancelled_at IS NULL AND removed_at IS NULL) AS winners,
                    (SELECT min(entered_at) FROM giveaway_entries WHERE giveaway_id = g.id) AS first_entry,
                    (SELECT max(entered_at) FROM giveaway_entries WHERE giveaway_id = g.id) AS last_entry,
                    (SELECT coalesce(json_agg(twitch_user_id), '[]') FROM giveaway_entries WHERE giveaway_id = g.id) AS entrants
               FROM giveaways g JOIN twitch_broadcasts b ON b.id = :live AND b.user_id = g.user_id
              WHERE g.user_id = :user AND NOT g.is_direct
                AND (g.created_at BETWEEN b.started_at AND coalesce(b.ended_at, b.last_seen_at, now())
                  OR g.drawn_at BETWEEN b.started_at AND coalesce(b.ended_at, b.last_seen_at, now()))
              ORDER BY g.created_at"
        );
        $statement->execute(['user' => $userId, 'live' => $live['id']]);

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'title' => (string) $r['title'], 'status' => (string) $r['status'],
            'entries' => (int) $r['entries'], 'winners' => (int) $r['winners'],
            'first_entry' => $r['first_entry'] === null ? null : (string) $r['first_entry'],
            'last_entry'  => $r['last_entry'] === null ? null : (string) $r['last_entry'],
            'entrants'    => array_map('strval', json_decode((string) $r['entrants'], true) ?: []),
        ], $statement->fetchAll());
    }
}
