<?php
declare(strict_types=1);

/**
 * Administration → Channels → one channel → Followers and viewers: the
 * channel's follower list (StatsFollowers) crossed with who was in its
 * streams in the last StatsFollowers::PERIOD_DAYS: per viewer, whether
 * they follow (and whether they followed after first coming), whether
 * they chatted or only watched, for how long, on how many days and
 * streams, and whether they arrived with a raid: from whom, whether the
 * raider's own chat confirms it (when the bot reads the raider) and
 * whether they follow the raider (when the raider's list was loaded).
 *
 * A raid arrival: someone first seen in a stream from one minute before
 * to RAID_MINUTES after a raid on it.
 */
final class FollowersReport
{
    /** How long after a raid someone first seen in the stream counts as having come with it. */
    public const RAID_MINUTES = 10;

    /** How long before the raid the raider's chat must have seen them, to confirm it. */
    private const RAIDER_CHAT_MINUTES = 20;

    /** The viewer lists the page can show. */
    public const SHOWS = ['not', 'following', 'all'];

    /**
     * Everyone in the channel's streams in the period (most time watched
     * first), the totals and the raiders. Empty when the channel's list
     * has not been loaded.
     *
     * @return array{viewers:list<array<string,mixed>>, totals:array<string,int|float>, raiders:array<string,array<string,mixed>>}
     */
    public static function build(int $userId, string $timezone): array
    {
        $days    = StatsFollowers::PERIOD_DAYS;
        $totals  = array_fill_keys(['viewers', 'following', 'not', 'not_chatted', 'not_lurked', 'following_chatted', 'following_lurked',
                                    'new_follows', 'from_raids', 'followers', 'followers_seen'], 0)
                 + ['hours_following' => 0.0, 'hours_not' => 0.0];

        if (!StatsFollowers::ready($userId)) {
            return ['viewers' => [], 'totals' => $totals, 'raiders' => []];
        }

        $arrivals = self::raidArrivals($userId, $days);
        $stmt     = Database::connection()->prepare(
            "WITH v AS (
                SELECT s.viewer_id,
                       count(DISTINCT (tb.started_at AT TIME ZONE :tz)::date) AS days,
                       count(DISTINCT s.broadcast_id) AS streams,
                       sum(s.watch_seconds) AS watch_seconds, sum(s.messages) AS messages,
                       min(s.first_seen_at) AS first_seen, max(s.last_seen_at) AS last_seen
                  FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                 WHERE s.user_id = :user AND tb.started_at > now() - make_interval(days => :days)
                   AND " . ChannelStats::personSql('s') . "
                 GROUP BY s.viewer_id
             )
             SELECT v.*, cv.login, coalesce(cv.display_name, cv.login) AS name,
                    f.follower_id IS NOT NULL AS follows, f.followed_at
               FROM v JOIN chat_viewers cv ON cv.twitch_user_id = v.viewer_id
          LEFT JOIN stats_followers f ON f.user_id = :user AND f.follower_id = v.viewer_id
              ORDER BY v.watch_seconds DESC, v.messages DESC"
        );
        $stmt->execute(['user' => $userId, 'days' => $days, 'tz' => $timezone]);

        $viewers = [];

        foreach ($stmt->fetchAll() as $r) {
            $follows = (bool) $r['follows'];
            $chatted = (int) $r['messages'] > 0;
            $hours   = (int) $r['watch_seconds'] / 3600;
            $raid    = $arrivals[(string) $r['viewer_id']] ?? null;
            $newly   = $follows && $r['followed_at'] !== null && strtotime((string) $r['followed_at']) >= strtotime((string) $r['first_seen']) - 60;

            $viewers[] = [
                'id'          => (string) $r['viewer_id'],
                'login'       => (string) $r['login'],
                'name'        => (string) $r['name'],
                'follows'     => $follows,
                'followed_at' => $r['followed_at'] !== null ? (string) $r['followed_at'] : null,
                'followed_here' => $newly,
                'days'        => (int) $r['days'],
                'streams'     => (int) $r['streams'],
                'hours'       => round($hours, 2),
                'messages'    => (int) $r['messages'],
                'first'       => (string) $r['first_seen'],
                'last'        => (string) $r['last_seen'],
                'raid'        => $raid,
            ];

            $group = $follows ? 'following' : 'not';
            $totals['viewers']++;
            $totals[$group]++;
            $totals[$group . '_' . ($chatted ? 'chatted' : 'lurked')]++;
            $totals['hours_' . $group] += $hours;
            $totals['new_follows'] += $newly ? 1 : 0;
            $totals['from_raids'] += $raid !== null ? 1 : 0;
        }

        $totals['hours_following'] = round($totals['hours_following'], 1);
        $totals['hours_not']       = round($totals['hours_not'], 1);
        $totals['followers']       = (int) (StatsFollowers::state($userId)['ready_count'] ?? 0);
        $totals['followers_seen']  = $totals['following'];

        return ['viewers' => $viewers, 'totals' => $totals, 'raiders' => self::raiders($arrivals, $viewers)];
    }

    /** The viewers one list shows: who does not follow, who does, or everyone. */
    public static function only(array $viewers, string $show): array
    {
        return match ($show) {
            'not'       => array_values(array_filter($viewers, static fn (array $v): bool => !$v['follows'])),
            'following' => array_values(array_filter($viewers, static fn (array $v): bool => $v['follows'])),
            default     => $viewers,
        };
    }

    /**
     * Who arrived with a raid on this channel in the period, by viewer id:
     * the first raid they came with, how many raids they came with, whether
     * the raider's chat saw them just before, and whether they follow the
     * raider (null when the raider's list has not been loaded).
     *
     * @return array<string, array{raider_id:string, raider_login:string, raider_name:string, at:string, raids:int, confirmed:?bool, follows_raider:?bool}>
     */
    private static function raidArrivals(int $userId, int $days): array
    {
        $stmt = Database::connection()->prepare(
            "WITH arrival AS (
                SELECT s.viewer_id, s.broadcast_id, min(s.first_seen_at) AS first_seen
                  FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                 WHERE s.user_id = :user AND tb.started_at > now() - make_interval(days => :days)
                   AND " . ChannelStats::personSql('s') . "
                 GROUP BY s.viewer_id, s.broadcast_id
             ), came AS (
                SELECT a.viewer_id, e.actor_id, coalesce(e.actor_login, '') AS actor_login,
                       coalesce(e.actor_name, e.actor_login, '') AS actor_name, e.at, ru.user_id AS raider_user
                  FROM arrival a
                  JOIN channel_events e ON e.user_id = :user AND e.type = 'raid' AND e.actor_id IS NOT NULL
                   AND a.first_seen BETWEEN e.at - interval '1 minute' AND e.at + make_interval(mins => :minutes)
             LEFT JOIN twitch_connections ru ON ru.twitch_user_id = e.actor_id
             )
             SELECT DISTINCT ON (c.viewer_id) c.viewer_id, c.actor_id, c.actor_login, c.actor_name, c.at,
                    count(*) OVER (PARTITION BY c.viewer_id) AS raids,
                    CASE WHEN rb.user_id IS NULL THEN NULL ELSE EXISTS (
                        SELECT 1 FROM chat_viewer_stats rs
                         WHERE rs.user_id = c.raider_user AND rs.viewer_id = c.viewer_id
                           AND rs.last_seen_at BETWEEN c.at - make_interval(mins => :before) AND c.at + interval '2 minutes') END AS confirmed,
                    CASE WHEN rl.ready_at IS NULL THEN NULL
                         ELSE EXISTS (SELECT 1 FROM stats_followers rf WHERE rf.user_id = c.raider_user AND rf.follower_id = c.viewer_id) END AS follows_raider
               FROM came c
          LEFT JOIN bot_channels rb ON rb.user_id = c.raider_user
          LEFT JOIN stats_follower_lists rl ON rl.user_id = c.raider_user
              ORDER BY c.viewer_id, c.at"
        );
        $stmt->execute(['user' => $userId, 'days' => $days, 'minutes' => self::RAID_MINUTES, 'before' => self::RAIDER_CHAT_MINUTES]);

        $out = [];

        foreach ($stmt->fetchAll() as $r) {
            $out[(string) $r['viewer_id']] = [
                'raider_id'      => (string) $r['actor_id'],
                'raider_login'   => (string) $r['actor_login'],
                'raider_name'    => (string) $r['actor_name'],
                'at'             => (string) $r['at'],
                'raids'          => (int) $r['raids'],
                'confirmed'      => $r['confirmed'] === null ? null : (bool) $r['confirmed'],
                'follows_raider' => $r['follows_raider'] === null ? null : (bool) $r['follows_raider'],
            ];
        }

        return $out;
    }

    /**
     * Per raider, by the first raid each person came with: how many came,
     * how many follow the channel now, how many of those followed after
     * coming, and how many follow the raider (null without its list).
     *
     * @param array<string, array<string, mixed>> $arrivals raidArrivals()
     * @param list<array<string, mixed>> $viewers
     * @return array<string, array{came:int, following:int, followed_here:int, chatted:int, follows_raider:?int}> by raider Twitch id
     */
    private static function raiders(array $arrivals, array $viewers): array
    {
        $by = [];

        foreach ($viewers as $v) {
            $a = $arrivals[$v['id']] ?? null;

            if ($a === null) {
                continue;
            }

            $by[$a['raider_id']] ??= ['came' => 0, 'following' => 0, 'followed_here' => 0, 'chatted' => 0, 'follows_raider' => null];
            $row = &$by[$a['raider_id']];
            $row['came']++;
            $row['following']     += $v['follows'] ? 1 : 0;
            $row['followed_here'] += $v['followed_here'] ? 1 : 0;
            $row['chatted']       += $v['messages'] > 0 ? 1 : 0;

            if ($a['follows_raider'] !== null) {
                $row['follows_raider'] = (int) $row['follows_raider'] + ($a['follows_raider'] ? 1 : 0);
            }

            unset($row);
        }

        return $by;
    }
}
