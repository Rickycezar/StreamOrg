<?php
declare(strict_types=1);

/**
 * Channel statistics: what happened in connected Twitch channels over a
 * period, compared with the period before, from what StreamOrg records on
 * its own. Administration → Channels shows every channel; the same numbers
 * are meant for each streamer's own tracking center.
 *
 * Where the numbers come from:
 * - lives, time live and viewers: the live tracking (twitch_broadcasts,
 *   one viewer count a minute while tracked; hours watched are the
 *   average viewers × time live, so a live tracked late is not cut short);
 * - people in the chat and messages: the chat bot (chat_viewer_stats,
 *   only where the bot is in the chat), without the streamer, StreamOrg's
 *   bot and the accounts administrators set aside (StatsIgnored);
 * - follows, subs, gifts, bits and raids: the bot's events
 *   (channel_events), kept EVENTS_DAYS days;
 * - giveaways, keys, content, overlays: StreamOrg itself.
 *
 * Periods run from local midnight (useTimezone()) to now. Viewer
 * statistics are kept STATS_DAYS and events EVENTS_DAYS, so "new" people
 * are new since the bot's oldest kept data, and a period is compared with
 * the one before only where that one is still kept (comparable()).
 * Nothing secret is read: no tokens, key codes or e-mail addresses.
 */
final class ChannelStats
{
    /** The periods to choose from, in days. */
    public const PERIODS = [7, 30, 90, 365];

    public const DEFAULT_PERIOD = 30;

    /** Days the bot keeps channel events (see bot/src/store.js). */
    public const EVENTS_DAYS = 90;

    /** Days the bot keeps lives and chat statistics (12 months, see bot/src/store.js). */
    public const STATS_DAYS = 365;

    /** Numbers that come from channel events, kept only EVENTS_DAYS. */
    public const EVENT_KEYS = ['follows', 'subs', 'gifted', 'bits', 'raids', 'raiders'];

    /** Numbers that StreamOrg keeps for good. */
    public const KEPT_KEYS = ['giveaways', 'winners', 'claimed', 'entries'];

    private static string $zone = 'UTC';


    /** Lives attended, the audience's loyalty steps: label => [from, to]. */
    public const LOYALTY = ['1' => [1, 1], '2-3' => [2, 3], '4-7' => [4, 7], '8+' => [8, PHP_INT_MAX]];

    /** The period asked for, or the default one. */
    public static function period(mixed $days): int
    {
        return in_array((int) $days, self::PERIODS, true) ? (int) $days : self::DEFAULT_PERIOD;
    }

    /** A query-string value as text ('' when missing or given as a list, as in ?q[]=). */
    public static function param(string $key): string
    {
        $value = $_GET[$key] ?? '';

        return is_string($value) ? $value : '';
    }

    /** A known IANA time zone, or UTC. */
    public static function timezone(string $timezone): string
    {
        return in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'UTC';
    }

    /** The time zone days start in (the viewer's), for every query after this. */
    public static function useTimezone(string $timezone): void
    {
        self::$zone = self::timezone($timezone);
    }

    /**
     * Whether a number can be compared with the period before: only while
     * the period before is still kept (events EVENTS_DAYS, lives and chat
     * STATS_DAYS; giveaways for good).
     */
    public static function comparable(string $key, int $days): bool
    {
        if (in_array($key, self::KEPT_KEYS, true)) {
            return true;
        }

        return 2 * $days <= (in_array($key, self::EVENT_KEYS, true) ? self::EVENTS_DAYS : self::STATS_DAYS);
    }

    /**
     * Different people in the chats across every channel in the period
     * (someone in two chats counts once).
     */
    public static function people(StatsScope $scope, int $days, int $offset = 0): int
    {
        $scope->requireAdmin();

        $statement = self::prepare(
            'SELECT count(DISTINCT s.viewer_id) FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
              WHERE ' . self::window('tb.started_at') . ' AND ' . self::personSql('s')
        );
        $statement->execute(['from' => $days + $offset, 'to' => $offset]);

        return (int) $statement->fetchColumn();
    }

    /**
     * Every account with a connected Twitch channel and its numbers for
     * the period ($offset days back: 0 now, $days for the period before),
     * the busiest channels first.
     *
     * @return list<array<string, mixed>>
     */
    public static function channels(StatsScope $scope, int $days, int $offset = 0): array
    {
        $scope->requireAdmin();

        $statement = self::prepare(
            'SELECT * FROM (' . self::summarySql('true') . ') x ORDER BY seconds_live DESC, last_live DESC NULLS LAST, lower(name)'
        );
        $statement->execute(['from' => $days + $offset, 'to' => $offset, 'only' => null]);

        return array_map([self::class, 'summaryRow'], $statement->fetchAll());
    }

    /**
     * One channel's numbers for the period, or null when the account has
     * no connected Twitch channel.
     *
     * @return array<string, mixed>|null
     */
    public static function channel(StatsScope $scope, ?int $userId, int $days, int $offset = 0): ?array
    {
        $userId = $scope->only($userId);

        $statement = self::prepare(self::summarySql('u.id = :user'));
        $statement->execute(['from' => $days + $offset, 'to' => $offset, 'user' => $userId, 'only' => $userId]);
        $row = $statement->fetch();

        if ($row === false) {
            return null;
        }

        $summary = self::summaryRow($row);

        return $scope->isAdmin() ? $summary : array_diff_key($summary, array_flip(['role', 'last_seen', 'overlays']));
    }

    /**
     * The connected channels for a channel switcher: id, name, login and
     * whether they are live, live ones first.
     *
     * @return list<array{user_id:int, name:string, twitch_login:string, is_live:bool}>
     */
    public static function switcher(StatsScope $scope): array
    {
        $scope->requireAdmin();

        $rows = Database::connection()->query(
            "SELECT u.id, " . KeyTransfers::handleSql('u') . " AS name, t.twitch_login, t.is_live
               FROM users u JOIN twitch_connections t ON t.user_id = u.id
              ORDER BY t.is_live DESC, lower(" . KeyTransfers::handleSql('u') . ")"
        )->fetchAll();

        return array_map(static fn (array $r): array => [
            'user_id' => (int) $r['id'], 'name' => (string) $r['name'], 'twitch_login' => (string) $r['twitch_login'], 'is_live' => (bool) $r['is_live'],
        ], $rows);
    }

    /**
     * The period's totals across channels (summary rows).
     *
     * @param list<array<string, mixed>> $channels
     * @return array<string, int|float>
     */
    public static function totals(array $channels): array
    {
        $sum = static fn (string $key): float => (float) array_sum(array_column($channels, $key));

        return [
            'channels'     => count($channels),
            'live_now'     => count(array_filter($channels, static fn (array $c): bool => $c['is_live'])),
            'active'       => count(array_filter($channels, static fn (array $c): bool => $c['broadcasts'] > 0)),
            'broadcasts'   => (int) $sum('broadcasts'),
            'hours'        => round($sum('seconds_live') / 3600, 1),
            'viewer_hours' => round($sum('viewer_hours'), 1),
            'avg_viewers'  => round($sum('avg_viewers'), 1),
            'peak'         => (int) max([0, ...array_column($channels, 'peak')]),
            'chatters'     => (int) $sum('chatters'),
            'messages'     => (int) $sum('messages'),
            'follows'      => (int) $sum('follows'),
            'subs'         => (int) $sum('subs'),
            'gifted'       => (int) $sum('gifted'),
            'bits'         => (int) $sum('bits'),
            'raids'        => (int) $sum('raids'),
            'giveaways'    => (int) $sum('giveaways'),
            'entries'      => (int) $sum('entries'),
            'winners'      => (int) $sum('winners'),
        ];
    }

    /**
     * Day by day, every day of the period (empty days included, oldest
     * first, in $timezone): for one channel, or summed over every channel
     * when $userId is null. Also returns each channel's own days (for
     * sparklines) under 'by_channel'.
     *
     * @return array{days:list<string>, series:array<string, list<float|int>>, by_channel:array<int, array<string, list<float|int>>>}
     */
    public static function daily(StatsScope $scope, ?int $userId, int $days): array
    {
        $userId = $scope->filter($userId);
        $timezone = self::$zone;
        $statement = self::prepare(
            "WITH b AS (
                SELECT user_id, (started_at AT TIME ZONE :tz)::date AS day,
                       sum(extract(epoch FROM coalesce(ended_at, last_seen_at, now()) - started_at)) AS seconds,
                       sum(viewer_total) AS viewer_total, sum(viewer_samples) AS samples, max(peak_viewers) AS peak, count(*) AS lives,
                       sum(CASE WHEN viewer_samples > 0 THEN viewer_total::float / viewer_samples
                           * extract(epoch FROM coalesce(ended_at, last_seen_at, now()) - started_at) / 3600 ELSE 0 END) AS watched
                  FROM twitch_broadcasts
                 WHERE started_at > now() - make_interval(days => :days) AND (CAST(:user AS int) IS NULL OR user_id = CAST(:user AS int))
                 GROUP BY 1, 2
             ), c AS (
                SELECT s.user_id, (tb.started_at AT TIME ZONE :tz)::date AS day, count(DISTINCT s.viewer_id) AS chatters, sum(s.messages) AS messages
                  FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                 WHERE tb.started_at > now() - make_interval(days => :days) AND (CAST(:user AS int) IS NULL OR s.user_id = CAST(:user AS int))
                   AND " . self::personSql('s') . "
                 GROUP BY 1, 2
             ), n AS (
                SELECT user_id, (first_seen AT TIME ZONE :tz)::date AS day, count(*) AS new_chatters
                  FROM (SELECT s.user_id, s.viewer_id, min(tb.started_at) AS first_seen
                          FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                         WHERE (CAST(:user AS int) IS NULL OR s.user_id = CAST(:user AS int)) AND " . self::personSql('s') . "
                         GROUP BY 1, 2) f
                 WHERE first_seen > now() - make_interval(days => :days)
                 GROUP BY 1, 2
             ), e AS (
                SELECT user_id, (at AT TIME ZONE :tz)::date AS day,
                       count(*) FILTER (WHERE type = 'follow') AS follows,
                       count(*) FILTER (WHERE type IN ('sub', 'resub')) AS subs,
                       count(*) FILTER (WHERE type = 'gift_sub') + coalesce(sum(amount) FILTER (WHERE type = 'community_gift'), 0) AS gifted,
                       coalesce(sum(amount) FILTER (WHERE type = 'cheer'), 0) AS bits,
                       count(*) FILTER (WHERE type = 'raid') AS raids
                  FROM channel_events
                 WHERE at > now() - make_interval(days => :days) AND (CAST(:user AS int) IS NULL OR user_id = CAST(:user AS int))
                 GROUP BY 1, 2
             ), k AS (
                SELECT user_id, day FROM b UNION SELECT user_id, day FROM c UNION SELECT user_id, day FROM n UNION SELECT user_id, day FROM e
             )
             SELECT k.user_id, k.day::text AS day,
                    coalesce(b.seconds, 0) AS seconds, coalesce(b.viewer_total, 0) AS viewer_total, coalesce(b.samples, 0) AS samples,
                    coalesce(b.peak, 0) AS peak, coalesce(b.lives, 0) AS lives, coalesce(b.watched, 0) AS watched,
                    coalesce(c.chatters, 0) AS chatters, coalesce(c.messages, 0) AS messages, coalesce(n.new_chatters, 0) AS new_chatters,
                    coalesce(e.follows, 0) AS follows, coalesce(e.subs, 0) AS subs, coalesce(e.gifted, 0) AS gifted,
                    coalesce(e.bits, 0) AS bits, coalesce(e.raids, 0) AS raids
               FROM k
               LEFT JOIN b ON b.user_id = k.user_id AND b.day = k.day
               LEFT JOIN c ON c.user_id = k.user_id AND c.day = k.day
               LEFT JOIN n ON n.user_id = k.user_id AND n.day = k.day
               LEFT JOIN e ON e.user_id = k.user_id AND e.day = k.day"
        );
        $statement->execute(['days' => $days, 'tz' => $timezone, 'user' => $userId]);

        $list = self::dayList($days);

        $index   = array_flip($list);
        $metrics = ['hours', 'lives', 'viewer_hours', 'avg_viewers', 'peak', 'chatters', 'messages', 'new_chatters', 'returning', 'follows', 'subs', 'gifted', 'bits', 'raids'];
        $empty   = array_fill_keys($metrics, array_fill(0, $days, 0));
        $total   = $empty;
        $byUser  = [];

        foreach ($statement->fetchAll() as $r) {
            if (!isset($index[$r['day']])) {
                continue;
            }

            $i    = $index[$r['day']];
            $uid  = (int) $r['user_id'];
            $byUser[$uid] ??= $empty;
            $row  = [
                'hours'        => (float) $r['seconds'] / 3600,
                'lives'        => (int) $r['lives'],
                'viewer_hours' => (float) $r['watched'],
                'avg_viewers'  => (int) $r['samples'] > 0 ? (float) $r['viewer_total'] / (int) $r['samples'] : 0.0,
                'peak'         => (int) $r['peak'],
                'chatters'     => (int) $r['chatters'],
                'messages'     => (int) $r['messages'],
                'new_chatters' => (int) $r['new_chatters'],
                'returning'    => max(0, (int) $r['chatters'] - (int) $r['new_chatters']),
                'follows'      => (int) $r['follows'],
                'subs'         => (int) $r['subs'],
                'gifted'       => (int) $r['gifted'],
                'bits'         => (int) $r['bits'],
                'raids'        => (int) $r['raids'],
            ];

            foreach ($row as $metric => $value) {
                $byUser[$uid][$metric][$i] = $value;
                $total[$metric][$i] = $metric === 'peak' ? max($total[$metric][$i], $value) : $total[$metric][$i] + $value;
            }
        }

        if ($userId === null) {
            $people = self::prepare(
                "SELECT x.day::text AS day, count(DISTINCT x.viewer_id) AS people,
                        count(DISTINCT x.viewer_id) FILTER (WHERE f.first_day = x.day) AS new_people
                   FROM (SELECT (tb.started_at AT TIME ZONE :tz)::date AS day, s.viewer_id
                           FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                          WHERE tb.started_at > now() - make_interval(days => :days) AND " . self::personSql('s') . ") x
                   JOIN (SELECT s.viewer_id, (min(tb.started_at) AT TIME ZONE :tz)::date AS first_day
                           FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                          WHERE " . self::personSql('s') . " GROUP BY 1) f USING (viewer_id)
                  GROUP BY 1"
            );
            $people->execute(['days' => $days, 'tz' => $timezone]);
            $total['chatters'] = $total['new_chatters'] = $total['returning'] = array_fill(0, $days, 0);

            foreach ($people->fetchAll() as $r) {
                if (isset($index[$r['day']])) {
                    $i = $index[$r['day']];
                    $total['chatters'][$i]     = (int) $r['people'];
                    $total['new_chatters'][$i] = (int) $r['new_people'];
                    $total['returning'][$i]    = (int) $r['people'] - (int) $r['new_people'];
                }
            }
        }

        $round = static fn (array $series): array => array_map(static fn (array $values): array => array_map(static fn ($v) => is_float($v) ? round($v, 1) : $v, $values), $series);

        return ['days' => $list, 'series' => $round($total), 'by_channel' => array_map($round, $byUser)];
    }

    /**
     * The period's lives, newest first, with their viewers, chat, follows
     * and the categories played.
     *
     * @return list<array<string, mixed>>
     */
    public static function broadcasts(StatsScope $scope, ?int $userId, int $days): array
    {
        $userId = $scope->only($userId);

        $statement = self::prepare(self::broadcastSql('b.user_id = :user AND b.started_at > now() - make_interval(days => :days)') . ' ORDER BY b.started_at DESC');
        $statement->execute(['user' => $userId, 'days' => $days]);

        return array_map([self::class, 'broadcastRow'], $statement->fetchAll());
    }

    /**
     * One live, as broadcasts() gives it (plus its channel), when $scope
     * may see it; null otherwise.
     *
     * @return ?array<string, mixed>
     */
    public static function broadcast(StatsScope $scope, int $id): ?array
    {
        $statement = self::prepare(self::broadcastSql('b.id = :id AND (CAST(:only AS bigint) IS NULL OR b.user_id = CAST(:only AS bigint))'));
        $statement->execute(['id' => $id, 'only' => $scope->filter()]);
        $row = $statement->fetch();

        return $row === false ? null : self::broadcastRow($row);
    }

    /**
     * The channel's lives that started before $before, newest first, at
     * most $limit, for comparing a live with the ones before it.
     *
     * @return list<array<string, mixed>>
     */
    public static function broadcastsBefore(StatsScope $scope, ?int $userId, string $before, int $limit): array
    {
        $statement = self::prepare(self::broadcastSql('b.user_id = :user AND b.started_at < :before') . ' ORDER BY b.started_at DESC LIMIT ' . max(1, $limit));
        $statement->execute(['user' => $scope->only($userId), 'before' => $before]);

        return array_map([self::class, 'broadcastRow'], $statement->fetchAll());
    }

    /** The lives query: viewers, chat, follows, raids and categories per live, for the lives matching $where. */
    private static function broadcastSql(string $where): string
    {
        return "SELECT b.id, b.user_id, b.started_at, b.ended_at, b.title, b.peak_viewers, b.viewer_total, b.viewer_samples,
                    extract(epoch FROM coalesce(b.ended_at, b.last_seen_at, now()) - b.started_at) AS seconds,
                    (SELECT count(DISTINCT s.viewer_id) FROM chat_viewer_stats s WHERE s.broadcast_id = b.id AND s.user_id = b.user_id AND " . self::personSql('s') . ") AS chatters,
                    (SELECT count(DISTINCT s.viewer_id) FROM chat_viewer_stats s WHERE s.broadcast_id = b.id AND s.user_id = b.user_id AND s.messages > 0 AND " . self::personSql('s') . ") AS talkers,
                    (SELECT coalesce(sum(s.messages), 0) FROM chat_viewer_stats s WHERE s.broadcast_id = b.id AND s.user_id = b.user_id AND " . self::personSql('s') . ") AS messages,
                    (SELECT string_agg(DISTINCT category_name, ' · ') FROM chat_viewer_stats WHERE broadcast_id = b.id AND user_id = b.user_id AND category_name <> '') AS categories,
                    (SELECT count(*) FROM channel_events e WHERE e.user_id = b.user_id AND e.type = 'follow'
                        AND e.at BETWEEN b.started_at AND coalesce(b.ended_at, b.last_seen_at, now())) AS follows,
                    (SELECT count(*) FROM channel_events e WHERE e.user_id = b.user_id AND e.type = 'raid'
                        AND e.at BETWEEN b.started_at AND coalesce(b.ended_at, b.last_seen_at, now())) AS raids
               FROM twitch_broadcasts b
              WHERE {$where}";
    }

    /**
     * @param array<string, mixed> $r a row of broadcastSql()
     * @return array<string, mixed>
     */
    private static function broadcastRow(array $r): array
    {
        $seconds = max(1, (int) $r['seconds']);

        return [
            'id'           => (int) $r['id'],
            'user_id'      => (int) $r['user_id'],
            'started_at'   => (string) $r['started_at'],
            'ended_at'     => $r['ended_at'] === null ? null : (string) $r['ended_at'],
            'title'        => (string) $r['title'],
            'seconds'      => (int) $r['seconds'],
            'peak'         => (int) $r['peak_viewers'],
            'avg_viewers'  => (int) $r['viewer_samples'] > 0 ? round((int) $r['viewer_total'] / (int) $r['viewer_samples'], 1) : 0.0,
            'viewer_hours' => (int) $r['viewer_samples'] > 0 ? round((int) $r['viewer_total'] / (int) $r['viewer_samples'] * $seconds / 3600, 1) : 0.0,
            'chatters'     => (int) $r['chatters'],
            'talkers'      => (int) $r['talkers'],
            'messages'     => (int) $r['messages'],
            'per_hour'     => round((int) $r['messages'] / (((int) $r['viewer_samples'] > 0 ? (int) $r['viewer_samples'] * 60 : $seconds) / 3600), 1),
            'follows'      => (int) $r['follows'],
            'raids'        => (int) $r['raids'],
            'categories'   => (string) ($r['categories'] ?? ''),
        ];
    }

    /**
     * When the channel streams: hours live and the average viewers, by
     * weekday (0 = Sunday) and hour of the day in $timezone, from the
     * period's lives.
     *
     * @param list<array<string, mixed>> $broadcasts as broadcasts() gives them
     * @return array{hours:array<int, array<int, float>>, viewers:array<int, array<int, float>>, max:float}
     */
    public static function heatmap(array $broadcasts, string $timezone): array
    {
        $zone    = new DateTimeZone($timezone);
        $hours   = array_fill(0, 7, array_fill(0, 24, 0.0));
        $weights = array_fill(0, 7, array_fill(0, 24, 0.0));

        foreach ($broadcasts as $b) {
            $at  = (new DateTimeImmutable($b['started_at']))->getTimestamp();
            $end = $at + max(0, (int) $b['seconds']);

            while ($at < $end) {
                $local = (new DateTimeImmutable('@' . $at))->setTimezone($zone);
                $next  = min($end, $at - (($at + $local->getOffset()) % 3600 + 3600) % 3600 + 3600);
                $slice = ($next - $at) / 3600;
                $day   = (int) $local->format('w');
                $hour  = (int) $local->format('G');
                $hours[$day][$hour]   += $slice;
                $weights[$day][$hour] += $slice * (float) $b['avg_viewers'];
                $at = $next;
            }
        }

        $viewers = [];
        $max     = 0.0;

        foreach ($hours as $day => $row) {
            foreach ($row as $hour => $h) {
                $viewers[$day][$hour] = $h > 0 ? round($weights[$day][$hour] / $h, 1) : 0.0;
                $hours[$day][$hour]   = round($h, 2);
                $max = max($max, $hours[$day][$hour]);
            }
        }

        return ['hours' => $hours, 'viewers' => $viewers, 'max' => $max];
    }

    /**
     * The categories played in the period, by the time people spent in
     * the chat's viewer list during them (chat_hours; not Twitch's viewer
     * count, which has no category).
     *
     * @return list<array{category_id:string, category:string, broadcasts:int, chatters:int, messages:int, chat_hours:float}>
     */
    public static function categories(StatsScope $scope, ?int $userId, int $days): array
    {
        $userId = $scope->only($userId);

        $statement = self::prepare(
            "SELECT s.category_id, coalesce(nullif(max(s.category_name), ''), '—') AS category, count(DISTINCT s.broadcast_id) AS broadcasts,
                    count(DISTINCT s.viewer_id) AS chatters, sum(s.messages) AS messages, sum(s.watch_seconds) AS watch
               FROM chat_viewer_stats s JOIN twitch_broadcasts b ON b.id = s.broadcast_id
              WHERE s.user_id = :user AND b.started_at > now() - make_interval(days => :days) AND " . self::personSql('s') . "
              GROUP BY 1 ORDER BY watch DESC NULLS LAST, messages DESC LIMIT 25"
        );
        $statement->execute(['user' => $userId, 'days' => $days]);

        return array_map(static fn (array $r): array => [
            'category_id'  => (string) $r['category_id'],
            'category'     => (string) $r['category'],
            'broadcasts'   => (int) $r['broadcasts'],
            'chatters'     => (int) $r['chatters'],
            'messages'     => (int) $r['messages'],
            'chat_hours'   => round((int) $r['watch'] / 3600, 1),
        ], $statement->fetchAll());
    }

    /**
     * The audience in the period: how many people came, how many were new
     * (first seen in the period), how many talked, how many lives each
     * came to (LOYALTY), and the most present people.
     *
     * 'since' is the start of the oldest kept chat data; 'partial' tells
     * that it falls inside the period, so everyone before it counts as new.
     *
     * @return array{unique:int, new:int, returning:int, talkers:int, per_live:float, loyalty:array<string, int>, since:?string, partial:bool, top:list<array<string, mixed>>}
     */
    public static function audience(StatsScope $scope, ?int $userId, int $days): array
    {
        $userId = $scope->only($userId);

        $pdo   = Database::connection();
        $stats = self::prepare(
            "WITH p AS (
                SELECT s.viewer_id, count(DISTINCT s.broadcast_id) AS lives, sum(s.messages) AS messages
                  FROM chat_viewer_stats s JOIN twitch_broadcasts b ON b.id = s.broadcast_id
                 WHERE s.user_id = :user AND b.started_at > now() - make_interval(days => :days) AND " . self::personSql('s') . "
                 GROUP BY 1
             ), first AS (
                SELECT s.viewer_id, min(tb.started_at) AS first_seen
                  FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                 WHERE s.user_id = :user AND s.viewer_id IN (SELECT viewer_id FROM p) GROUP BY 1
             )
             SELECT p.lives, p.messages > 0 AS talked, f.first_seen > now() - make_interval(days => :days) AS is_new
               FROM p JOIN first f USING (viewer_id)"
        );
        $stats->execute(['user' => $userId, 'days' => $days]);

        $lives = self::prepare('SELECT count(*) FROM twitch_broadcasts WHERE user_id = :user AND started_at > now() - make_interval(days => :days)');
        $lives->execute(['user' => $userId, 'days' => $days]);
        $liveCount = (int) $lives->fetchColumn();

        $since = self::prepare('SELECT min(tb.started_at) FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id WHERE s.user_id = :user');
        $since->execute(['user' => $userId]);
        $trackedSince = $since->fetchColumn() ?: null;

        $unique = 0;
        $new = 0;
        $talkers = 0;
        $attendances = 0;
        $loyalty = array_fill_keys(array_keys(self::LOYALTY), 0);

        foreach ($stats->fetchAll() as $r) {
            $unique++;
            $new         += $r['is_new'] ? 1 : 0;
            $talkers     += $r['talked'] ? 1 : 0;
            $attendances += (int) $r['lives'];

            foreach (self::LOYALTY as $label => [$from, $to]) {
                if ((int) $r['lives'] >= $from && (int) $r['lives'] <= $to) {
                    $loyalty[$label]++;
                }
            }
        }

        $top = self::prepare(
            "SELECT s.viewer_id, coalesce(v.display_name, v.login, s.viewer_id) AS name, v.login,
                    count(DISTINCT s.broadcast_id) AS lives, sum(s.messages) AS messages, sum(s.watch_seconds) AS watch,
                    (SELECT min(x.first_seen_at) FROM chat_viewer_stats x WHERE x.user_id = :user AND x.viewer_id = s.viewer_id) AS first_seen,
                    max(s.last_seen_at) AS last_seen
               FROM chat_viewer_stats s JOIN twitch_broadcasts b ON b.id = s.broadcast_id
               LEFT JOIN chat_viewers v ON v.twitch_user_id = s.viewer_id
              WHERE s.user_id = :user AND b.started_at > now() - make_interval(days => :days) AND " . self::personSql('s') . "
              GROUP BY s.viewer_id, v.display_name, v.login
              ORDER BY watch DESC, messages DESC LIMIT 50"
        );
        $top->execute(['user' => $userId, 'days' => $days]);

        return [
            'unique'    => $unique,
            'new'       => $new,
            'returning' => $unique - $new,
            'talkers'   => $talkers,
            'per_live'  => $liveCount > 0 ? round($attendances / $liveCount, 1) : 0.0,
            'loyalty'   => $loyalty,
            'since'     => $trackedSince,
            'partial'   => $trackedSince !== null && strtotime((string) $trackedSince) > self::periodStart($days),
            'top'       => array_map(static fn (array $r): array => [
                'id'          => (string) $r['viewer_id'],
                'name'        => (string) $r['name'],
                'login'       => (string) ($r['login'] ?? ''),
                'lives'       => (int) $r['lives'],
                'messages'    => (int) $r['messages'],
                'watch_hours' => round((int) $r['watch'] / 3600, 1),
                'first_seen'  => (string) $r['first_seen'],
                'last_seen'   => (string) $r['last_seen'],
            ], $top->fetchAll()),
        ];
    }

    /**
     * The period's channel events: how many of each type (with the sum of
     * their amounts: months, bits, raiders, gifted subs, streak days), the
     * biggest supporters and the raids received.
     *
     * @return array{types:array<string, array{count:int, amount:int}>, supporters:list<array<string, mixed>>, raids:list<array<string, mixed>>}
     */
    public static function events(StatsScope $scope, ?int $userId, int $days): array
    {
        $userId = $scope->only($userId);

        $pdo   = Database::connection();
        $types = self::prepare(
            "SELECT type, count(*) AS n, coalesce(sum(amount), 0) AS amount FROM channel_events
              WHERE user_id = :user AND at > now() - make_interval(days => :days) GROUP BY type ORDER BY n DESC"
        );
        $types->execute(['user' => $userId, 'days' => $days]);

        $supporters = self::prepare(
            "SELECT * FROM (
                SELECT actor_id, coalesce(max(actor_name), max(actor_login), actor_id) AS name, max(actor_login) AS login,
                       coalesce(sum(amount) FILTER (WHERE type = 'cheer'), 0) AS bits,
                       count(*) FILTER (WHERE type = 'gift_sub') + coalesce(sum(amount) FILTER (WHERE type = 'community_gift'), 0) AS gifted,
                       count(*) FILTER (WHERE type IN ('sub', 'resub')) AS subs,
                       max(amount) FILTER (WHERE type IN ('sub', 'resub')) AS months,
                       max(at) AS last_at
                  FROM channel_events
                 WHERE user_id = :user AND at > now() - make_interval(days => :days) AND actor_id IS NOT NULL
                   AND type IN ('cheer', 'gift_sub', 'community_gift', 'sub', 'resub')
                 GROUP BY actor_id
             ) x
             ORDER BY bits + 500 * gifted DESC, subs DESC, months DESC NULLS LAST
             LIMIT 25"
        );
        $supporters->execute(['user' => $userId, 'days' => $days]);

        $raids = self::prepare(
            "SELECT at, actor_id, coalesce(actor_name, actor_login) AS name, actor_login AS login, coalesce(amount, 0) AS viewers
               FROM channel_events WHERE user_id = :user AND type = 'raid' AND at > now() - make_interval(days => :days)
              ORDER BY at DESC LIMIT 30"
        );
        $raids->execute(['user' => $userId, 'days' => $days]);

        $byType = [];

        foreach ($types->fetchAll() as $r) {
            $byType[(string) $r['type']] = ['count' => (int) $r['n'], 'amount' => (int) $r['amount']];
        }

        return [
            'types'      => $byType,
            'supporters' => array_map(static fn (array $r): array => [
                'id' => (string) $r['actor_id'], 'name' => (string) $r['name'], 'login' => (string) ($r['login'] ?? ''), 'bits' => (int) $r['bits'],
                'gifted' => (int) $r['gifted'], 'subs' => (int) $r['subs'], 'months' => (int) ($r['months'] ?? 0), 'last_at' => (string) $r['last_at'],
            ], $supporters->fetchAll()),
            'raids'      => array_map(static fn (array $r): array => [
                'at' => (string) $r['at'], 'id' => (string) ($r['actor_id'] ?? ''), 'name' => (string) $r['name'], 'login' => (string) ($r['login'] ?? ''), 'viewers' => (int) $r['viewers'],
            ], $raids->fetchAll()),
        ];
    }

    /**
     * The period's giveaways (direct gifts apart), with entries, prizes,
     * winners and claims, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public static function giveaways(StatsScope $scope, ?int $userId, int $days): array
    {
        $userId = $scope->only($userId);

        $statement = self::prepare(
            "SELECT g.id, g.title, g.status, g.created_at, g.drawn_at, g.entry_method,
                    (SELECT count(*) FROM giveaway_entries WHERE giveaway_id = g.id) AS entries,
                    (SELECT count(*) FROM giveaway_prizes WHERE giveaway_id = g.id) AS prizes,
                    (SELECT count(*) FROM giveaway_winners WHERE giveaway_id = g.id AND cancelled_at IS NULL AND removed_at IS NULL) AS winners,
                    (SELECT count(*) FROM giveaway_winners WHERE giveaway_id = g.id AND claimed_at IS NOT NULL AND removed_at IS NULL) AS claimed
               FROM giveaways g
              WHERE g.user_id = :user AND NOT g.is_direct AND g.created_at > now() - make_interval(days => :days)
              ORDER BY g.created_at DESC"
        );
        $statement->execute(['user' => $userId, 'days' => $days]);

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'title' => (string) $r['title'], 'status' => (string) $r['status'],
            'created_at' => (string) $r['created_at'], 'drawn_at' => $r['drawn_at'] === null ? null : (string) $r['drawn_at'],
            'entry_method' => (string) $r['entry_method'], 'entries' => (int) $r['entries'], 'prizes' => (int) $r['prizes'],
            'winners' => (int) $r['winners'], 'claimed' => (int) $r['claimed'],
        ], $statement->fetchAll());
    }

    /**
     * The account around the channel: keys by status, content in the
     * period by status, collabs by status, direct gifts, the chat bot,
     * overlays, media and when the person last used StreamOrg.
     *
     * @return array<string, mixed>
     */
    public static function account(StatsScope $scope, int $userId, int $days): array
    {
        $scope->requireAdmin();

        $pdo   = Database::connection();
        $count = static function (string $sql) use ($pdo, $userId, $days): array {
            $statement = self::prepare($sql);
            $statement->execute(str_contains($sql, ':days') ? ['user' => $userId, 'days' => $days] : ['user' => $userId]);
            $out = [];

            foreach ($statement->fetchAll() as $r) {
                $out[(string) $r['k']] = (int) $r['n'];
            }

            return $out;
        };

        $info = self::prepare(
            "SELECT u.created_at, u.last_login_at, u.locale, u.is_active,
                    (SELECT max(last_seen_at) FROM user_sessions WHERE user_id = u.id) AS last_seen,
                    (SELECT coalesce(sum(bytes), 0) FROM media_assets WHERE user_id = u.id) AS media_bytes,
                    (SELECT count(*) FROM giveaways WHERE user_id = u.id AND is_direct AND created_at > now() - make_interval(days => :days)) AS direct_gifts,
                    (SELECT count(*) FROM bot_custom_commands WHERE user_id = u.id AND is_enabled) AS commands,
                    (SELECT count(*) FROM bot_timers WHERE user_id = u.id AND is_enabled) AS timers,
                    bc.is_enabled AS bot_enabled, bc.is_blocked AS bot_blocked, bc.joined_at AS bot_joined, bc.last_error AS bot_error,
                    ft.follower_count, ft.checked_at AS followers_checked
               FROM users u
               LEFT JOIN bot_channels bc ON bc.user_id = u.id
               LEFT JOIN follower_tracking ft ON ft.user_id = u.id
              WHERE u.id = :user"
        );
        $info->execute(['user' => $userId, 'days' => $days]);

        $overlays = self::prepare('SELECT type, name, is_enabled, last_seen_at FROM overlays WHERE user_id = :user ORDER BY last_seen_at DESC NULLS LAST, type');
        $overlays->execute(['user' => $userId]);

        $log = self::prepare("SELECT at, level, message FROM bot_log WHERE user_id = :user AND level IN ('warn', 'error') ORDER BY at DESC LIMIT 10");
        $log->execute(['user' => $userId]);

        return [
            'info'     => $info->fetch() ?: [],
            'keys'     => $count('SELECT status AS k, count(*) AS n FROM game_keys WHERE user_id = :user AND NOT is_placeholder GROUP BY status ORDER BY n DESC'),
            'keys_new' => (int) ($count('SELECT 1 AS k, count(*) AS n FROM game_keys WHERE user_id = :user AND NOT is_placeholder AND created_at > now() - make_interval(days => :days)')['1'] ?? 0),
            'content'  => $count('SELECT status AS k, count(*) AS n FROM streams WHERE user_id = :user AND scheduled_start > now() - make_interval(days => :days) AND scheduled_start <= now() GROUP BY status ORDER BY n DESC'),
            'collabs'  => $count('SELECT status AS k, count(*) AS n FROM collabs WHERE user_id = :user GROUP BY status ORDER BY n DESC'),
            'overlays' => $overlays->fetchAll(),
            'bot_log'  => $log->fetchAll(),
        ];
    }

    /**
     * What stands out in a channel's period, as short sentences: the trend
     * in viewers, the best time slot and category, the best live, how much
     * of the chat talks, how many people come back and follows per hour.
     *
     * @param array<string, mixed>       $now        channel()
     * @param array<string, mixed>|null  $before     channel() for the period before
     * @param list<array<string, mixed>> $broadcasts broadcasts()
     * @param array<string, mixed>       $heat       heatmap()
     * @param list<array<string, mixed>> $categories categories()
     * @param array<string, mixed>       $audience   audience()
     * @return list<array{tone:string, text:string}>
     */
    public static function insights(array $now, ?array $before, array $broadcasts, array $heat, array $categories, array $audience): array
    {
        $out = [];

        if ($now['broadcasts'] === 0) {
            return [['tone' => 'muted', 'text' => __('ui.channel_stats.insight_no_lives')]];
        }

        if ($before !== null && $before['avg_viewers'] > 0) {
            $change = self::change($now['avg_viewers'], $before['avg_viewers']);
            $out[]  = [
                'tone' => $change >= 0 ? 'ok' : 'warn',
                'text' => sprintf(__($change >= 0 ? 'ui.channel_stats.insight_viewers_up' : 'ui.channel_stats.insight_viewers_down'), StatsView::num(abs((float) $change), 'pct'), StatsView::num($before['avg_viewers'], 'dec'), StatsView::num($now['avg_viewers'], 'dec')),
            ];
        }

        $best = null;

        foreach ($heat['viewers'] as $day => $hours) {
            foreach ($hours as $hour => $viewers) {
                if ($heat['hours'][$day][$hour] >= 0.75 && ($best === null || $viewers > $best[2])) {
                    $best = [$day, $hour, $viewers];
                }
            }
        }

        if ($best !== null && $best[2] > 0) {
            $out[] = ['tone' => 'accent', 'text' => sprintf(__('ui.channel_stats.insight_best_slot'), __('ui.weekday.' . ($best[0] === 0 ? 7 : $best[0])), sprintf('%02d:00', $best[1]), StatsView::num($best[2], 'dec'))];
        }

        $perLive = array_filter($categories, static fn (array $c): bool => $c['broadcasts'] >= 2 && $c['category'] !== '—');

        if (count($perLive) >= 2) {
            usort($perLive, static fn (array $a, array $b): int => $b['chat_hours'] / $b['broadcasts'] <=> $a['chat_hours'] / $a['broadcasts']);
            $top   = $perLive[0];
            $out[] = ['tone' => 'accent', 'text' => sprintf(__('ui.channel_stats.insight_best_category'), $top['category'], StatsView::num($top['chat_hours'] / $top['broadcasts'], 'hours'))];
        }

        if (count($broadcasts) >= 2) {
            $bestLive = array_reduce($broadcasts, static fn (?array $carry, array $b): array => $carry === null || $b['avg_viewers'] > $carry['avg_viewers'] ? $b : $carry);
            $out[]    = ['tone' => 'ok', 'text' => sprintf(__('ui.channel_stats.insight_best_live'), fmt_date($bestLive['started_at']), mb_strimwidth($bestLive['title'], 0, 60, '…'), StatsView::num($bestLive['avg_viewers'], 'dec'), StatsView::num($bestLive['peak']))];
        }

        if ($now['chatters'] >= 10) {
            $out[] = ['tone' => 'muted', 'text' => sprintf(__('ui.channel_stats.insight_talkers'), StatsView::num(StatsView::share($now['talkers'], $now['chatters']), 'pct'), StatsView::num($now['per_hour'], 'dec'))];
        }

        if ($audience['unique'] >= 10) {
            $regulars = $audience['unique'] - $audience['loyalty']['1'];
            $out[]    = ['tone' => 'muted', 'text' => sprintf(__('ui.channel_stats.insight_loyalty'), StatsView::num(StatsView::share($regulars, $audience['unique']), 'pct'), StatsView::num($audience['per_live'], 'dec'))];
        }

        if ($now['hours'] >= 1 && $now['follows'] > 0) {
            $out[] = ['tone' => 'muted', 'text' => sprintf(__('ui.channel_stats.insight_follows'), StatsView::num($now['follows'] / $now['hours'], 'dec'))];
        }

        return $out;
    }

    /**
     * How a number moved against the period before: the change in percent
     * (null when there was nothing before to compare with).
     */
    public static function change(float $now, float $before): ?float
    {
        if ($before == 0.0) {
            return null;
        }

        return round(($now - $before) / $before * 100, 1);
    }

    /**
     * SQL that is true when chat_viewer_stats row $alias is a person in the
     * audience: not the streamer, StreamOrg's bot or an ignored account
     * (StatsIgnored; written as NOT EXISTS so the database runs them as
     * anti-joins).
     */
    public static function personSql(string $alias): string
    {
        return "NOT EXISTS (SELECT 1 FROM twitch_connections tc WHERE tc.user_id = {$alias}.user_id AND tc.twitch_user_id = {$alias}.viewer_id)
            AND NOT EXISTS (SELECT 1 FROM bot_account ba WHERE ba.twitch_user_id = {$alias}.viewer_id)
            AND NOT EXISTS (SELECT 1 FROM chat_viewers cv WHERE cv.twitch_user_id = {$alias}.viewer_id AND cv.login IN (SELECT login FROM stats_ignored_accounts))";
    }

    /**
     * Prepares a query, with every "> now() - make_interval(days => :days)"
     * turned into "from local midnight :days - 1 days ago", so periods are
     * whole days in the viewer's time zone, like the daily charts, and
     * every join of a chat statistic to its live also requiring the same
     * channel (a guard: a row can never count for another channel's live).
     */
    public static function prepare(string $sql): PDOStatement
    {
        $sql = str_replace('> now() - make_interval(days => :days)', '>= ' . self::startSql(':days'), $sql);

        foreach (['tb', 'b', 't2', 'cb', 'rb'] as $alias) {
            foreach (['s', 'c', 's2'] as $stats) {
                $sql = str_replace(
                    "JOIN twitch_broadcasts {$alias} ON {$alias}.id = {$stats}.broadcast_id",
                    "JOIN twitch_broadcasts {$alias} ON {$alias}.id = {$stats}.broadcast_id AND {$alias}.user_id = {$stats}.user_id",
                    $sql
                );
            }
        }

        return Database::connection()->prepare($sql);
    }

    /** SQL for local midnight $days - 1 days ago (a period of $days days ends today). */
    private static function startSql(string $days): string
    {
        $zone = "'" . self::$zone . "'";

        return "((date_trunc('day', now() AT TIME ZONE {$zone}) - make_interval(days => CAST({$days} AS int) - 1)) AT TIME ZONE {$zone})";
    }

    /** SQL for $column in the days :from to :to ago (:to = 0: up to now). */
    private static function window(string $column): string
    {
        return "{$column} >= " . self::startSql(':from') . " AND (CAST(:to AS int) = 0 OR {$column} < " . self::startSql(':to') . ')';
    }

    /**
     * The local dates of a period of $days days, oldest first, ending today.
     *
     * @return list<string>
     */
    public static function dayList(int $days): array
    {
        $today = new DateTimeImmutable('now', new DateTimeZone(self::$zone));
        $list  = [];

        for ($i = $days - 1; $i >= 0; $i--) {
            $list[] = $today->modify("-{$i} days")->format('Y-m-d');
        }

        return $list;
    }

    /** The time zone set with useTimezone(). */
    public static function zone(): string
    {
        return self::$zone;
    }

    /** When a period of $days days starts, as a Unix time. */
    public static function periodStart(int $days): int
    {
        return (new DateTimeImmutable('today', new DateTimeZone(self::$zone)))->modify('-' . ($days - 1) . ' days')->getTimestamp();
    }

    /** The summary query, one row per connected channel matching $where, for the days :from to :to ago. */
    private static function summarySql(string $where): string
    {
        $in = static fn (string $column): string => self::window($column) . ' AND (CAST(:only AS int) IS NULL OR ' . (str_contains($column, '.') ? strtok($column, '.') . '.' : '') . 'user_id = CAST(:only AS int))';

        return "WITH b AS (
                    SELECT user_id, count(*) AS broadcasts,
                           sum(extract(epoch FROM coalesce(ended_at, last_seen_at, now()) - started_at)) AS seconds_live,
                           sum(viewer_total) AS viewer_total, sum(viewer_samples) AS viewer_samples, max(peak_viewers) AS peak,
                           sum(CASE WHEN viewer_samples > 0 THEN viewer_total::float / viewer_samples
                               * extract(epoch FROM coalesce(ended_at, last_seen_at, now()) - started_at) / 3600 ELSE 0 END) AS watched,
                           sum(CASE WHEN viewer_samples > 0 THEN viewer_samples * 60
                               ELSE extract(epoch FROM coalesce(ended_at, last_seen_at, now()) - started_at) END) AS tracked_seconds
                      FROM twitch_broadcasts WHERE {$in('started_at')} GROUP BY user_id
                ), c AS (
                    SELECT s.user_id, count(DISTINCT s.viewer_id) AS chatters, count(DISTINCT s.viewer_id) FILTER (WHERE s.messages > 0) AS talkers,
                           sum(s.messages) AS messages, sum(s.watch_seconds) AS watch_seconds
                      FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                     WHERE {$in('tb.started_at')} AND " . self::personSql('s') . " GROUP BY s.user_id
                ), ev AS (
                    SELECT user_id,
                           count(*) FILTER (WHERE type = 'follow') AS follows,
                           count(*) FILTER (WHERE type IN ('sub', 'resub')) AS subs,
                           count(*) FILTER (WHERE type = 'gift_sub') + coalesce(sum(amount) FILTER (WHERE type = 'community_gift'), 0) AS gifted,
                           coalesce(sum(amount) FILTER (WHERE type = 'cheer'), 0) AS bits,
                           count(*) FILTER (WHERE type = 'raid') AS raids,
                           coalesce(sum(amount) FILTER (WHERE type = 'raid'), 0) AS raiders
                      FROM channel_events WHERE {$in('at')} GROUP BY user_id
                ), gw AS (
                    SELECT g.user_id, count(DISTINCT g.id) AS giveaways,
                           count(w.id) FILTER (WHERE w.cancelled_at IS NULL AND w.removed_at IS NULL) AS winners,
                           count(w.id) FILTER (WHERE w.claimed_at IS NOT NULL AND w.removed_at IS NULL) AS claimed
                      FROM giveaways g LEFT JOIN giveaway_winners w ON w.giveaway_id = g.id
                     WHERE NOT g.is_direct AND {$in('g.created_at')} GROUP BY g.user_id
                ), ge AS (
                    SELECT g.user_id, count(*) AS entries
                      FROM giveaways g JOIN giveaway_entries e ON e.giveaway_id = g.id
                     WHERE NOT g.is_direct AND {$in('g.created_at')} GROUP BY g.user_id
                )
                SELECT u.id AS user_id, " . KeyTransfers::handleSql('u') . " AS name, u.role,
                       t.twitch_login, t.twitch_user_id, t.is_live, t.live_since, t.category_name,
                       (SELECT max(started_at) FROM twitch_broadcasts WHERE user_id = u.id) AS last_live,
                       coalesce(b.broadcasts, 0) AS broadcasts, coalesce(b.seconds_live, 0) AS seconds_live,
                       coalesce(b.viewer_total, 0) AS viewer_total, coalesce(b.viewer_samples, 0) AS viewer_samples, coalesce(b.peak, 0) AS peak,
                       coalesce(b.watched, 0) AS watched, coalesce(b.tracked_seconds, 0) AS tracked_seconds,
                       coalesce(c.chatters, 0) AS chatters, coalesce(c.talkers, 0) AS talkers, coalesce(c.messages, 0) AS messages,
                       coalesce(c.watch_seconds, 0) AS watch_seconds,
                       coalesce(ev.follows, 0) AS follows, coalesce(ev.subs, 0) AS subs, coalesce(ev.gifted, 0) AS gifted,
                       coalesce(ev.bits, 0) AS bits, coalesce(ev.raids, 0) AS raids, coalesce(ev.raiders, 0) AS raiders,
                       coalesce(gw.giveaways, 0) AS giveaways, coalesce(gw.winners, 0) AS winners, coalesce(gw.claimed, 0) AS claimed,
                       coalesce(ge.entries, 0) AS entries,
                       ft.follower_count,
                       coalesce(bc.is_enabled AND NOT bc.is_blocked, false) AS bot_on,
                       (SELECT count(*) FROM overlays o WHERE o.user_id = u.id) AS overlays,
                       (SELECT max(last_seen_at) FROM user_sessions WHERE user_id = u.id) AS last_seen
                  FROM users u
                  JOIN twitch_connections t ON t.user_id = u.id
                  LEFT JOIN b ON b.user_id = u.id
                  LEFT JOIN c ON c.user_id = u.id
                  LEFT JOIN ev ON ev.user_id = u.id
                  LEFT JOIN gw ON gw.user_id = u.id
                  LEFT JOIN ge ON ge.user_id = u.id
                  LEFT JOIN follower_tracking ft ON ft.user_id = u.id
                  LEFT JOIN bot_channels bc ON bc.user_id = u.id
                 WHERE {$where}";
    }

    /**
     * @param array<string, mixed> $r
     * @return array<string, mixed>
     */
    private static function summaryRow(array $r): array
    {
        $samples = (int) $r['viewer_samples'];
        $hours   = (int) $r['seconds_live'] / 3600;

        return [
            'user_id'      => (int) $r['user_id'],
            'name'         => (string) $r['name'],
            'role'         => (string) $r['role'],
            'twitch_login' => (string) $r['twitch_login'],
            'is_live'      => (bool) $r['is_live'],
            'live_since'   => $r['live_since'] === null ? null : (string) $r['live_since'],
            'category'     => (string) ($r['category_name'] ?? ''),
            'last_live'    => $r['last_live'] === null ? null : (string) $r['last_live'],
            'broadcasts'   => (int) $r['broadcasts'],
            'seconds_live' => (int) $r['seconds_live'],
            'hours'        => round($hours, 1),
            'viewer_hours' => round((float) $r['watched'], 1),
            'avg_viewers'  => $samples > 0 ? round((int) $r['viewer_total'] / $samples, 1) : 0.0,
            'peak'         => (int) $r['peak'],
            'chatters'     => (int) $r['chatters'],
            'talkers'      => (int) $r['talkers'],
            'messages'     => (int) $r['messages'],
            'per_hour'     => (float) $r['tracked_seconds'] > 0 ? round((int) $r['messages'] / ((float) $r['tracked_seconds'] / 3600), 1) : 0.0,
            'watch_hours'  => round((int) $r['watch_seconds'] / 3600, 1),
            'follows'      => (int) $r['follows'],
            'subs'         => (int) $r['subs'],
            'gifted'       => (int) $r['gifted'],
            'bits'         => (int) $r['bits'],
            'raids'        => (int) $r['raids'],
            'raiders'      => (int) $r['raiders'],
            'giveaways'    => (int) $r['giveaways'],
            'winners'      => (int) $r['winners'],
            'claimed'      => (int) $r['claimed'],
            'entries'      => (int) $r['entries'],
            'followers'    => $r['follower_count'] === null ? null : (int) $r['follower_count'],
            'bot_on'       => (bool) $r['bot_on'],
            'overlays'     => (int) $r['overlays'],
            'last_seen'    => $r['last_seen'] === null ? null : (string) $r['last_seen'],
        ];
    }
}
