<?php
declare(strict_types=1);

/**
 * The people in the channels' chats, from the bot's viewer statistics
 * (chat_viewer_stats, kept ChannelStats::STATS_DAYS) and channel events:
 * one channel's whole audience, a search across every channel, and one
 * viewer's participation channel by channel. Periods, the time zone and
 * who counts as a person follow ChannelStats (call useTimezone() first).
 */
final class AudienceStats
{
    /** SQL: chat_viewer_stats row s is not the streamer in their own chat. */
    private const OWN = 'NOT EXISTS (SELECT 1 FROM twitch_connections tc WHERE tc.user_id = s.user_id AND tc.twitch_user_id = s.viewer_id)';

    /** Rows per page in the audience lists. */
    public const PAGE_SIZE = 100;

    /** Who to show in a channel's audience list. */
    public const SEGMENTS = ['all', 'talkers', 'lurkers', 'new', 'returning', 'regulars', 'supporters'];

    /** Orders of the audience lists: key => SQL. */
    private const SORTS = [
        'watch'     => 'watch DESC, messages DESC',
        'messages'  => 'messages DESC, watch DESC',
        'lives'     => 'lives DESC, watch DESC',
        'support'   => 'support DESC, watch DESC',
        'first'     => 'first_seen DESC',
        'last'      => 'last_seen DESC',
        'channels'  => 'channels DESC, watch DESC',
        'name'      => 'lower(coalesce(v.display_name, v.login, x.viewer_id))',
    ];

    /** A known segment, or 'all'. */
    public static function segment(mixed $value): string
    {
        return in_array($value, self::SEGMENTS, true) ? (string) $value : 'all';
    }

    /**
     * A known order, or $default. Ordering by how many channels someone
     * visits reads other channels, so only administrators get it.
     */
    public static function sort(mixed $value, string $default = 'watch', ?StatsScope $scope = null): string
    {
        if ($value === 'channels' && $scope !== null && !$scope->isAdmin()) {
            return $default;
        }

        return is_string($value) && isset(self::SORTS[$value]) ? $value : $default;
    }

    /**
     * One channel's audience in the period, a page at a time: everyone in
     * the chat's viewer list (in category $category when given), with their
     * lives, time, messages, support and giveaways in the channel, when
     * they were first seen there and how many other channels they visit.
     *
     * @return array{rows:list<array<string, mixed>>, total:int, lives:int}
     */
    public static function channelAudience(StatsScope $scope, ?int $userId, int $days, string $query, string $segment, string $category, string $sort, int $page): array
    {
        $userId = $scope->only($userId);

        $where = match ($segment) {
            'talkers'    => 'x.messages > 0',
            'lurkers'    => 'x.messages = 0',
            'new'        => 'f.first_live >= ' . self::start(),
            'returning'  => 'f.first_live < ' . self::start(),
            'regulars'   => 'x.lives >= 4',
            'supporters' => 'coalesce(ev.subs, 0) + coalesce(ev.gifted, 0) + coalesce(ev.bits, 0) > 0',
            default      => 'true',
        };

        $statement = ChannelStats::prepare(
            "WITH x AS (
                SELECT s.viewer_id, count(DISTINCT s.broadcast_id) AS lives, sum(s.messages) AS messages,
                       sum(s.watch_seconds) AS watch, max(s.last_seen_at) AS last_seen
                  FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                 WHERE s.user_id = :user AND tb.started_at > now() - make_interval(days => :days)
                   AND (:cat = '' OR s.category_id = :cat) AND " . ChannelStats::personSql('s') . "
                 GROUP BY 1
             ), f AS (
                SELECT s.viewer_id, min(tb.started_at) AS first_live, min(s.first_seen_at) AS first_seen
                  FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                 WHERE s.user_id = :user AND s.viewer_id IN (SELECT viewer_id FROM x) GROUP BY 1
             ), ev AS (
                SELECT actor_id,
                       count(*) FILTER (WHERE type IN ('sub', 'resub')) AS subs,
                       count(*) FILTER (WHERE type = 'gift_sub') + coalesce(sum(amount) FILTER (WHERE type = 'community_gift'), 0) AS gifted,
                       coalesce(sum(amount) FILTER (WHERE type = 'cheer'), 0) AS bits,
                       bool_or(type = 'follow') AS followed
                  FROM channel_events
                 WHERE user_id = :user AND at > now() - make_interval(days => :days) AND actor_id IN (SELECT viewer_id FROM x)
                 GROUP BY 1
             ), o AS (" . ($scope->isAdmin()
                ? 'SELECT viewer_id, count(DISTINCT user_id) AS channels FROM chat_viewer_stats WHERE viewer_id IN (SELECT viewer_id FROM x) GROUP BY 1'
                : 'SELECT NULL::text AS viewer_id, NULL::bigint AS channels WHERE false') . "
             ), g AS (
                SELECT e.twitch_user_id, count(*) AS entered FROM giveaway_entries e JOIN giveaways ga ON ga.id = e.giveaway_id
                 WHERE ga.user_id = :user AND NOT ga.is_direct AND e.entered_at > now() - make_interval(days => :days) GROUP BY 1
             ), w AS (
                SELECT w.twitch_user_id, count(*) AS won FROM giveaway_winners w JOIN giveaways ga ON ga.id = w.giveaway_id
                 WHERE ga.user_id = :user AND NOT ga.is_direct AND w.cancelled_at IS NULL AND w.removed_at IS NULL
                   AND w.created_at > now() - make_interval(days => :days) GROUP BY 1
             )
             SELECT x.*, f.first_seen, f.first_live >= " . self::start() . " AS is_new,
                    coalesce(v.display_name, v.login, x.viewer_id) AS name, coalesce(v.login, '') AS login,
                    coalesce(ev.subs, 0) AS subs, coalesce(ev.gifted, 0) AS gifted, coalesce(ev.bits, 0) AS bits,
                    coalesce(ev.followed, false) AS followed,
                    coalesce(ev.subs, 0) * 500 + coalesce(ev.gifted, 0) * 500 + coalesce(ev.bits, 0) AS support,
                    coalesce(o.channels, 1) AS channels, coalesce(g.entered, 0) AS entered, coalesce(w.won, 0) AS won,
                    count(*) OVER () AS total
               FROM x JOIN f USING (viewer_id)
               LEFT JOIN chat_viewers v ON v.twitch_user_id = x.viewer_id
               LEFT JOIN ev ON ev.actor_id = x.viewer_id
               LEFT JOIN o ON o.viewer_id = x.viewer_id
               LEFT JOIN g ON g.twitch_user_id = x.viewer_id
               LEFT JOIN w ON w.twitch_user_id = x.viewer_id
              WHERE {$where} AND (:q = '' OR v.login ILIKE :like OR v.display_name ILIKE :like)
              ORDER BY " . self::SORTS[self::sort($sort, 'watch', $scope)] . ', x.viewer_id
              LIMIT ' . self::PAGE_SIZE . ' OFFSET ' . (max(1, $page) - 1) * self::PAGE_SIZE
        );
        $statement->execute(['user' => $userId, 'days' => $days, 'cat' => $category, 'q' => trim($query), 'like' => self::like($query)]);
        $rows = $statement->fetchAll();

        $lives = ChannelStats::prepare(
            "SELECT count(DISTINCT tb.id) FROM twitch_broadcasts tb
              WHERE tb.user_id = :user AND tb.started_at > now() - make_interval(days => :days)
                AND (:cat = '' OR EXISTS (SELECT 1 FROM chat_viewer_stats s WHERE s.broadcast_id = tb.id AND s.user_id = tb.user_id AND s.category_id = :cat))"
        );
        $lives->execute(['user' => $userId, 'days' => $days, 'cat' => $category]);

        return [
            'rows'  => array_map(static fn (array $r): array => [
                'id'          => (string) $r['viewer_id'],
                'name'        => (string) $r['name'],
                'login'       => (string) $r['login'],
                'lives'       => (int) $r['lives'],
                'messages'    => (int) $r['messages'],
                'watch_hours' => round((int) $r['watch'] / 3600, 1),
                'first_seen'  => (string) $r['first_seen'],
                'last_seen'   => (string) $r['last_seen'],
                'is_new'      => (bool) $r['is_new'],
                'subs'        => (int) $r['subs'],
                'gifted'      => (int) $r['gifted'],
                'bits'        => (int) $r['bits'],
                'followed'    => (bool) $r['followed'],
                'channels'    => $scope->isAdmin() ? (int) $r['channels'] : null,
                'entered'     => (int) $r['entered'],
                'won'         => (int) $r['won'],
            ], $rows),
            'total' => $rows === [] ? 0 : (int) $rows[0]['total'],
            'lives' => (int) $lives->fetchColumn(),
        ];
    }

    /**
     * People across every channel in the period (optionally only those seen
     * in one channel or category), a page at a time: how many channels and
     * lives they were in, their time, messages and when last seen.
     *
     * @return array{rows:list<array<string, mixed>>, total:int}
     */
    public static function search(StatsScope $scope, int $days, string $query, ?int $channel, string $category, string $sort, int $page): array
    {
        $scope->requireAdmin();

        $statement = ChannelStats::prepare(
            "WITH x AS (
                SELECT s.viewer_id, count(DISTINCT s.user_id) AS channels, count(DISTINCT s.broadcast_id) AS lives,
                       sum(s.messages) AS messages, sum(s.watch_seconds) AS watch,
                       min(s.first_seen_at) AS first_seen, max(s.last_seen_at) AS last_seen,
                       (array_agg(s.user_id ORDER BY s.watch_seconds DESC))[1] AS main_channel
                  FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                 WHERE tb.started_at > now() - make_interval(days => :days) AND " . ChannelStats::personSql('s') . "
                 GROUP BY 1
             )
             SELECT x.*, coalesce(v.display_name, v.login, x.viewer_id) AS name, coalesce(v.login, '') AS login,
                    coalesce(nullif(u.display_name, ''), u.username) AS main_name,
                    EXISTS (SELECT 1 FROM viewers a WHERE a.twitch_user_id = x.viewer_id) AS has_account,
                    EXISTS (SELECT 1 FROM twitch_connections tc WHERE tc.twitch_user_id = x.viewer_id) AS is_streamer,
                    count(*) OVER () AS total
               FROM x LEFT JOIN chat_viewers v ON v.twitch_user_id = x.viewer_id
               LEFT JOIN users u ON u.id = x.main_channel
              WHERE (:q = '' OR v.login ILIKE :like OR v.display_name ILIKE :like OR x.viewer_id = :q)
                AND (CAST(:channel AS int) IS NULL OR EXISTS (
                        SELECT 1 FROM chat_viewer_stats c JOIN twitch_broadcasts cb ON cb.id = c.broadcast_id
                         WHERE c.viewer_id = x.viewer_id AND c.user_id = CAST(:channel AS int) AND cb.started_at > now() - make_interval(days => :days)))
                AND (:cat = '' OR EXISTS (
                        SELECT 1 FROM chat_viewer_stats c JOIN twitch_broadcasts cb ON cb.id = c.broadcast_id
                         WHERE c.viewer_id = x.viewer_id AND c.category_id = :cat AND cb.started_at > now() - make_interval(days => :days)))
              ORDER BY " . self::SORTS[self::sort($sort)] . ', x.viewer_id
              LIMIT ' . self::PAGE_SIZE . ' OFFSET ' . (max(1, $page) - 1) * self::PAGE_SIZE
        );
        $statement->execute(['days' => $days, 'q' => trim($query), 'like' => self::like($query), 'channel' => $channel, 'cat' => $category]);
        $rows = $statement->fetchAll();

        return [
            'rows'  => array_map(static fn (array $r): array => [
                'id'          => (string) $r['viewer_id'],
                'name'        => (string) $r['name'],
                'login'       => (string) $r['login'],
                'channels'    => (int) $r['channels'],
                'lives'       => (int) $r['lives'],
                'messages'    => (int) $r['messages'],
                'watch_hours' => round((int) $r['watch'] / 3600, 1),
                'first_seen'  => (string) $r['first_seen'],
                'last_seen'   => (string) $r['last_seen'],
                'main'        => (string) ($r['main_name'] ?? ''),
                'main_id'     => (int) $r['main_channel'],
                'has_account' => (bool) $r['has_account'],
                'is_streamer' => (bool) $r['is_streamer'],
            ], $rows),
            'total' => $rows === [] ? 0 : (int) $rows[0]['total'],
        ];
    }

    /**
     * Who a viewer is: their Twitch names, their StreamOrg viewer account
     * and streamer account if any, and when they were first and last seen
     * in any chat. Null when the bot never saw them.
     *
     * @return array<string, mixed>|null
     */
    public static function viewer(StatsScope $scope, string $id): ?array
    {
        $scope->requireAdmin();

        $statement = ChannelStats::prepare(
            "SELECT v.twitch_user_id, v.login, coalesce(v.display_name, v.login) AS name,
                    (SELECT min(first_seen_at) FROM chat_viewer_stats WHERE viewer_id = v.twitch_user_id) AS first_seen,
                    (SELECT max(last_seen_at) FROM chat_viewer_stats WHERE viewer_id = v.twitch_user_id) AS last_seen,
                    a.id AS account_id, a.created_at AS account_since, a.last_login_at, a.username, a.public_profile, a.avatar_url, a.avatar_path, a.avatar_updated_at,
                    tc.user_id AS streamer_id
               FROM chat_viewers v
               LEFT JOIN viewers a ON a.twitch_user_id = v.twitch_user_id
               LEFT JOIN twitch_connections tc ON tc.twitch_user_id = v.twitch_user_id
              WHERE v.twitch_user_id = :id"
        );
        $statement->execute(['id' => $id]);
        $r = $statement->fetch();

        if ($r === false) {
            return null;
        }

        return [
            'id'            => (string) $r['twitch_user_id'],
            'login'         => (string) $r['login'],
            'name'          => (string) $r['name'],
            'first_seen'    => $r['first_seen'],
            'last_seen'     => $r['last_seen'],
            'account_id'    => $r['account_id'] === null ? null : (int) $r['account_id'],
            'account_since' => $r['account_since'],
            'last_login_at' => $r['last_login_at'],
            'username'      => $r['username'],
            'public'        => (bool) $r['public_profile'],
            'avatar_url'    => $r['account_id'] === null ? null : Avatars::viewerUrl($r),
            'streamer_id'   => $r['streamer_id'] === null ? null : (int) $r['streamer_id'],
            'is_bot'        => in_array(strtolower((string) $r['login']), ChannelStats::BOTS, true),
        ];
    }

    /**
     * Who a viewer is in one channel: their Twitch names and when they were
     * first and last in that channel's chat. Null unless the channel has
     * something of theirs (chat, an event or a giveaway entry), so other
     * channels' viewers stay unknown. Nothing from other channels or from
     * StreamOrg accounts.
     *
     * @return array{id:string, login:string, name:string, first_seen:?string, last_seen:?string}|null
     */
    public static function viewerIn(StatsScope $scope, ?int $channel, string $id): ?array
    {
        $channel   = $scope->only($channel);
        $statement = ChannelStats::prepare(
            "SELECT v.twitch_user_id, v.login, coalesce(v.display_name, v.login) AS name,
                    (SELECT min(first_seen_at) FROM chat_viewer_stats WHERE user_id = :ch AND viewer_id = v.twitch_user_id) AS first_seen,
                    (SELECT max(last_seen_at) FROM chat_viewer_stats WHERE user_id = :ch AND viewer_id = v.twitch_user_id) AS last_seen
               FROM chat_viewers v
              WHERE v.twitch_user_id = :id
                AND (EXISTS (SELECT 1 FROM chat_viewer_stats WHERE user_id = :ch AND viewer_id = v.twitch_user_id)
                  OR EXISTS (SELECT 1 FROM channel_events WHERE user_id = :ch AND actor_id = v.twitch_user_id)
                  OR EXISTS (SELECT 1 FROM giveaway_entries e JOIN giveaways g ON g.id = e.giveaway_id
                              WHERE g.user_id = :ch AND NOT g.is_direct AND e.twitch_user_id = v.twitch_user_id))"
        );
        $statement->execute(['id' => $id, 'ch' => $channel]);
        $r = $statement->fetch();

        return $r === false ? null : [
            'id' => (string) $r['twitch_user_id'], 'login' => (string) $r['login'], 'name' => (string) $r['name'],
            'first_seen' => $r['first_seen'], 'last_seen' => $r['last_seen'],
        ];
    }

    /**
     * A viewer's participation in each channel in the period: lives they
     * were in out of the channel's lives, time, messages, first time ever in
     * that chat, support given and giveaways entered and won.
     *
     * @return list<array<string, mixed>>
     */
    public static function channels(StatsScope $scope, string $id, int $days): array
    {
        $channel = $scope->filter();

        $statement = ChannelStats::prepare(
            "WITH x AS (
                SELECT s.user_id, count(DISTINCT s.broadcast_id) AS lives, sum(s.messages) AS messages,
                       sum(s.watch_seconds) AS watch, max(s.last_seen_at) AS last_seen
                  FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                 WHERE s.viewer_id = :id AND tb.started_at > now() - make_interval(days => :days) AND " . self::OWN . "
                   AND (CAST(:ch AS int) IS NULL OR s.user_id = CAST(:ch AS int))

                 GROUP BY 1
             ), ev AS (
                SELECT user_id,
                       min(at) FILTER (WHERE type = 'follow') AS followed_at,
                       count(*) FILTER (WHERE type IN ('sub', 'resub')) AS subs,
                       count(*) FILTER (WHERE type = 'gift_sub') + coalesce(sum(amount) FILTER (WHERE type = 'community_gift'), 0) AS gifted,
                       coalesce(sum(amount) FILTER (WHERE type = 'cheer'), 0) AS bits,
                       count(*) FILTER (WHERE type = 'raid') AS raids
                  FROM channel_events
                 WHERE actor_id = :id AND at > now() - make_interval(days => :days) AND (CAST(:ch AS int) IS NULL OR channel_events.user_id = CAST(:ch AS int))
                   AND user_id NOT IN (SELECT user_id FROM twitch_connections WHERE twitch_user_id = :id)
                 GROUP BY 1
             ), g AS (
                SELECT ga.user_id, count(*) AS entered FROM giveaway_entries e JOIN giveaways ga ON ga.id = e.giveaway_id
                 WHERE e.twitch_user_id = :id AND NOT ga.is_direct AND (CAST(:ch AS int) IS NULL OR ga.user_id = CAST(:ch AS int)) AND e.entered_at > now() - make_interval(days => :days) GROUP BY 1
             ), w AS (
                SELECT ga.user_id, count(*) AS won FROM giveaway_winners w JOIN giveaways ga ON ga.id = w.giveaway_id
                 WHERE w.twitch_user_id = :id AND NOT ga.is_direct AND (CAST(:ch AS int) IS NULL OR ga.user_id = CAST(:ch AS int)) AND w.cancelled_at IS NULL AND w.removed_at IS NULL
                   AND w.created_at > now() - make_interval(days => :days) GROUP BY 1
             ), k AS (
                SELECT user_id FROM x UNION SELECT user_id FROM ev UNION SELECT user_id FROM g UNION SELECT user_id FROM w
             )
             SELECT k.user_id, coalesce(nullif(u.display_name, ''), u.username) AS channel, t.twitch_login,
                    coalesce(x.lives, 0) AS lives, coalesce(x.messages, 0) AS messages, coalesce(x.watch, 0) AS watch, x.last_seen,
                    (SELECT count(*) FROM twitch_broadcasts b WHERE b.user_id = k.user_id AND b.started_at > now() - make_interval(days => :days)) AS channel_lives,
                    (SELECT min(first_seen_at) FROM chat_viewer_stats f WHERE f.user_id = k.user_id AND f.viewer_id = :id) AS first_seen,
                    ev.followed_at, coalesce(ev.subs, 0) AS subs, coalesce(ev.gifted, 0) AS gifted, coalesce(ev.bits, 0) AS bits,
                    coalesce(ev.raids, 0) AS raids, coalesce(g.entered, 0) AS entered, coalesce(w.won, 0) AS won
               FROM k JOIN users u ON u.id = k.user_id
               LEFT JOIN twitch_connections t ON t.user_id = k.user_id
               LEFT JOIN x ON x.user_id = k.user_id LEFT JOIN ev ON ev.user_id = k.user_id
               LEFT JOIN g ON g.user_id = k.user_id LEFT JOIN w ON w.user_id = k.user_id
              ORDER BY watch DESC, messages DESC, lower(coalesce(nullif(u.display_name, ''), u.username))"
        );
        $statement->execute(['id' => $id, 'days' => $days, 'ch' => $channel]);

        return array_map(static fn (array $r): array => [
            'user_id'       => (int) $r['user_id'],
            'channel'       => (string) $r['channel'],
            'twitch_login'  => (string) ($r['twitch_login'] ?? ''),
            'lives'         => (int) $r['lives'],
            'channel_lives' => (int) $r['channel_lives'],
            'messages'      => (int) $r['messages'],
            'watch_hours'   => round((int) $r['watch'] / 3600, 1),
            'per_hour'      => (int) $r['watch'] > 0 ? round((int) $r['messages'] / ((int) $r['watch'] / 3600), 1) : 0.0,
            'first_seen'    => $r['first_seen'],
            'last_seen'     => $r['last_seen'],
            'followed_at'   => $r['followed_at'],
            'subs'          => (int) $r['subs'],
            'gifted'        => (int) $r['gifted'],
            'bits'          => (int) $r['bits'],
            'raids'         => (int) $r['raids'],
            'entered'       => (int) $r['entered'],
            'won'           => (int) $r['won'],
        ], $statement->fetchAll());
    }

    /**
     * A viewer's hours in chat and messages day by day, per channel (the
     * day of the live).
     *
     * @return array{days:list<string>, hours:array<int, list<float>>, messages:list<int>}
     */
    public static function daily(StatsScope $scope, string $id, int $days): array
    {
        $channel = $scope->filter();

        $statement = ChannelStats::prepare(
            "SELECT s.user_id, (tb.started_at AT TIME ZONE :tz)::date::text AS day, sum(s.watch_seconds) AS watch, sum(s.messages) AS messages
               FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
              WHERE s.viewer_id = :id AND tb.started_at > now() - make_interval(days => :days) AND (CAST(:ch AS int) IS NULL OR s.user_id = CAST(:ch AS int)) AND " . self::OWN . "
              GROUP BY 1, 2"
        );
        $statement->execute(['id' => $id, 'days' => $days, 'ch' => $channel, 'tz' => ChannelStats::zone()]);

        $list     = ChannelStats::dayList($days);
        $index    = array_flip($list);
        $hours    = [];
        $messages = array_fill(0, $days, 0);

        foreach ($statement->fetchAll() as $r) {
            if (!isset($index[$r['day']])) {
                continue;
            }

            $i = $index[$r['day']];
            $hours[(int) $r['user_id']] ??= array_fill(0, $days, 0.0);
            $hours[(int) $r['user_id']][$i] = round((int) $r['watch'] / 3600, 2);
            $messages[$i] += (int) $r['messages'];
        }

        return ['days' => $list, 'hours' => $hours, 'messages' => $messages];
    }

    /**
     * The categories a viewer was in the chat for, by time.
     *
     * @return list<array{category_id:string, category:string, channels:int, lives:int, messages:int, watch_hours:float}>
     */
    public static function categories(StatsScope $scope, string $id, int $days): array
    {
        $channel = $scope->filter();

        $statement = ChannelStats::prepare(
            "SELECT s.category_id, coalesce(max(s.category_name), '') AS category, count(DISTINCT s.user_id) AS channels,
                    count(DISTINCT s.broadcast_id) AS lives, sum(s.messages) AS messages, sum(s.watch_seconds) AS watch
               FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
              WHERE s.viewer_id = :id AND tb.started_at > now() - make_interval(days => :days) AND (CAST(:ch AS int) IS NULL OR s.user_id = CAST(:ch AS int)) AND " . self::OWN . "
              GROUP BY 1 ORDER BY watch DESC LIMIT 30"
        );
        $statement->execute(['id' => $id, 'days' => $days, 'ch' => $channel]);

        return array_map(static fn (array $r): array => [
            'category_id' => (string) $r['category_id'],
            'category'    => (string) $r['category'],
            'channels'    => (int) $r['channels'],
            'lives'       => (int) $r['lives'],
            'messages'    => (int) $r['messages'],
            'watch_hours' => round((int) $r['watch'] / 3600, 1),
        ], $statement->fetchAll());
    }

    /**
     * The lives a viewer was in, newest first (at most 200), with the
     * channel, the time and messages, and the categories.
     *
     * @return list<array<string, mixed>>
     */
    public static function lives(StatsScope $scope, string $id, int $days): array
    {
        $channel = $scope->filter();

        $statement = ChannelStats::prepare(
            "SELECT tb.id, tb.user_id, coalesce(nullif(u.display_name, ''), u.username) AS channel, tb.started_at, tb.title,
                    extract(epoch FROM coalesce(tb.ended_at, tb.last_seen_at) - tb.started_at)::int AS seconds,
                    sum(s.watch_seconds) AS watch, sum(s.messages) AS messages, min(s.first_seen_at) AS arrived,
                    string_agg(DISTINCT s.category_name, ' · ') AS categories
               FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id JOIN users u ON u.id = tb.user_id
              WHERE s.viewer_id = :id AND tb.started_at > now() - make_interval(days => :days) AND (CAST(:ch AS int) IS NULL OR s.user_id = CAST(:ch AS int)) AND " . self::OWN . "
              GROUP BY tb.id, u.display_name, u.username
              ORDER BY tb.started_at DESC LIMIT 200"
        );
        $statement->execute(['id' => $id, 'days' => $days, 'ch' => $channel]);

        return array_map(static fn (array $r): array => [
            'user_id'    => (int) $r['user_id'],
            'channel'    => (string) $r['channel'],
            'started_at' => (string) $r['started_at'],
            'title'      => (string) ($r['title'] ?? ''),
            'seconds'    => max(0, (int) $r['seconds']),
            'watch'      => (int) $r['watch'],
            'messages'   => (int) $r['messages'],
            'arrived'    => (string) $r['arrived'],
            'categories' => (string) ($r['categories'] ?? ''),
        ], $statement->fetchAll());
    }

    /**
     * When a viewer is in the chats, weekday × hour, in the shape of
     * ChannelStats::heatmap() (from each stay in a chat).
     *
     * @return array{hours:array<int, array<int, float>>, viewers:array<int, array<int, float>>, max:float}
     */
    public static function heat(StatsScope $scope, string $id, int $days): array
    {
        $channel = $scope->filter();

        $statement = ChannelStats::prepare(
            "SELECT s.first_seen_at AS started_at, extract(epoch FROM s.last_seen_at - s.first_seen_at)::int AS seconds, 1 AS avg_viewers
               FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
              WHERE s.viewer_id = :id AND tb.started_at > now() - make_interval(days => :days) AND (CAST(:ch AS int) IS NULL OR s.user_id = CAST(:ch AS int)) AND " . self::OWN
        );
        $statement->execute(['id' => $id, 'days' => $days, 'ch' => $channel]);

        return ChannelStats::heatmap($statement->fetchAll(), ChannelStats::zone());
    }

    /**
     * What a viewer did in the channels (follows, subs, gifts, bits, raids,
     * streaks), newest first (at most 100; events are kept EVENTS_DAYS).
     *
     * @return list<array<string, mixed>>
     */
    public static function events(StatsScope $scope, string $id, int $days): array
    {
        $channel = $scope->filter();

        $statement = ChannelStats::prepare(
            "SELECT e.at, e.type, e.amount, e.tier, e.message, e.user_id, coalesce(nullif(u.display_name, ''), u.username) AS channel
               FROM channel_events e JOIN users u ON u.id = e.user_id
              WHERE e.actor_id = :id AND e.at > now() - make_interval(days => :days) AND (CAST(:ch AS int) IS NULL OR e.user_id = CAST(:ch AS int))
                AND e.user_id NOT IN (SELECT user_id FROM twitch_connections WHERE twitch_user_id = :id)
              ORDER BY e.at DESC LIMIT 100"
        );
        $statement->execute(['id' => $id, 'days' => $days, 'ch' => $channel]);

        return array_map(static fn (array $r): array => [
            'at' => (string) $r['at'], 'type' => (string) $r['type'], 'amount' => $r['amount'] === null ? null : (int) $r['amount'],
            'tier' => (string) ($r['tier'] ?? ''), 'message' => (string) ($r['message'] ?? ''),
            'user_id' => (int) $r['user_id'], 'channel' => (string) $r['channel'],
        ], $statement->fetchAll());
    }

    /**
     * The giveaways a viewer entered or won (all time, newest first, at most
     * 100): the channel, the giveaway, and whether they won and claimed.
     *
     * @return list<array<string, mixed>>
     */
    public static function giveaways(StatsScope $scope, string $id): array
    {
        $channel = $scope->filter();

        $statement = ChannelStats::prepare(
            "WITH k AS (
                SELECT giveaway_id, entered_at AS at FROM giveaway_entries WHERE twitch_user_id = :id
                 UNION
                SELECT giveaway_id, created_at FROM giveaway_winners WHERE twitch_user_id = :id
             )
             SELECT g.id, g.title, g.is_direct, g.user_id, coalesce(nullif(u.display_name, ''), u.username) AS channel, min(k.at) AS at,
                    bool_or(w.id IS NOT NULL AND w.cancelled_at IS NULL AND w.removed_at IS NULL) AS won,
                    bool_or(w.claimed_at IS NOT NULL AND w.removed_at IS NULL) AS claimed
               FROM k JOIN giveaways g ON g.id = k.giveaway_id JOIN users u ON u.id = g.user_id
               LEFT JOIN giveaway_winners w ON w.giveaway_id = g.id AND w.twitch_user_id = :id
              WHERE (CAST(:ch AS int) IS NULL OR g.user_id = CAST(:ch AS int))
              GROUP BY g.id, u.display_name, u.username
              ORDER BY at DESC LIMIT 100"
        );
        $statement->execute(['id' => $id, 'ch' => $channel]);

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'title' => (string) $r['title'], 'direct' => (bool) $r['is_direct'],
            'user_id' => (int) $r['user_id'], 'channel' => (string) $r['channel'], 'at' => (string) $r['at'],
            'won' => (bool) $r['won'], 'claimed' => (bool) $r['claimed'],
        ], $statement->fetchAll());
    }

    /**
     * The categories a channel (or every channel) played in the period, for
     * a category filter: id => name, most watched first.
     *
     * @return array<string, string>
     */
    public static function categoryOptions(StatsScope $scope, ?int $userId, int $days): array
    {
        $userId = $scope->filter($userId);

        $statement = ChannelStats::prepare(
            "SELECT s.category_id, max(s.category_name) AS name FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
              WHERE tb.started_at > now() - make_interval(days => :days) AND (CAST(:user AS int) IS NULL OR s.user_id = CAST(:user AS int))
                AND s.category_id <> ''
              GROUP BY 1 ORDER BY sum(s.watch_seconds) DESC"
        );
        $statement->execute(['days' => $days, 'user' => $userId]);

        $options = [];

        foreach ($statement->fetchAll() as $r) {
            $options[(string) $r['category_id']] = (string) ($r['name'] ?? $r['category_id']);
        }

        return $options;
    }

    /** SQL for the start of the period (:days). */
    private static function start(): string
    {
        return "((date_trunc('day', now() AT TIME ZONE '" . ChannelStats::zone() . "') - make_interval(days => CAST(:days AS int) - 1)) AT TIME ZONE '" . ChannelStats::zone() . "')";
    }

    /** An ILIKE pattern for words typed in a search box. */
    private static function like(string $query): string
    {
        return '%' . addcslashes(trim($query), '%_\\') . '%';
    }
}
