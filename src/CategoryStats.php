<?php
declare(strict_types=1);

/**
 * Twitch categories, per channel and across channels, from the bot's
 * viewer statistics (each chat_viewer_stats row carries the category the
 * live was in). A category's time in a live is the span its rows cover;
 * its audience is the people in the chat's viewer list at once (time in
 * chat / time live), as Twitch's viewer count has no category. Growth is
 * read against each channel's own level in the period (its baseline): the
 * audience, new people and follows per hour in a category compared with
 * the channel's numbers across all its categories, so a big channel does
 * not hide a small one. Periods and the time zone follow ChannelStats.
 */
final class CategoryStats
{
    /** A lift above this (in %) counts as growth in a channel. */
    public const GROWTH = 10.0;

    /** Hours a channel must have in a category for its lift to count. */
    public const MIN_HOURS = 1.0;

    /**
     * Every channel × category in the period (one channel when $userId),
     * with the channel's baseline and the lift against it.
     *
     * @return list<array<string, mixed>>
     */
    public static function pairs(StatsScope $scope, ?int $userId, int $days): array
    {
        $userId = $scope->filter($userId);
        $person = ChannelStats::personSql('s');
        $user   = '(CAST(:user AS int) IS NULL OR s.user_id = CAST(:user AS int))';

        $statement = ChannelStats::prepare(
            "WITH seg AS (
                SELECT s.user_id, s.broadcast_id, s.category_id, max(s.category_name) AS name,
                       min(s.first_seen_at) AS seg_from, max(s.last_seen_at) AS seg_to,
                       greatest(60, extract(epoch FROM max(s.last_seen_at) - min(s.first_seen_at))) AS secs,
                       sum(s.watch_seconds) AS watch, sum(s.messages) AS messages
                  FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                 WHERE tb.started_at > now() - make_interval(days => :days) AND {$user} AND {$person}
                 GROUP BY 1, 2, 3
             ), firsts AS (
                SELECT DISTINCT ON (s.user_id, s.viewer_id) s.user_id, s.viewer_id, s.broadcast_id, s.category_id
                  FROM chat_viewer_stats s
                 WHERE {$user} AND {$person}
                 ORDER BY s.user_id, s.viewer_id, s.first_seen_at
             ), newp AS (
                SELECT f.user_id, f.broadcast_id, f.category_id, count(*) AS new_people,
                       count(*) FILTER (WHERE EXISTS (SELECT 1 FROM chat_viewer_stats r
                                                       WHERE r.user_id = f.user_id AND r.viewer_id = f.viewer_id AND r.broadcast_id <> f.broadcast_id)) AS came_back
                  FROM firsts f GROUP BY 1, 2, 3
             ), fol AS (
                SELECT seg.user_id, seg.broadcast_id, seg.category_id, count(*) AS follows
                  FROM seg JOIN channel_events e ON e.user_id = seg.user_id AND e.type = 'follow' AND e.at BETWEEN seg.seg_from AND seg.seg_to
                 GROUP BY 1, 2, 3
             ), ppl AS (
                SELECT s.user_id, s.category_id, count(DISTINCT s.viewer_id) AS people, count(DISTINCT s.viewer_id) FILTER (WHERE s.messages > 0) AS talkers
                  FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                 WHERE tb.started_at > now() - make_interval(days => :days) AND {$user} AND {$person}
                 GROUP BY 1, 2
             ), cc AS (
                SELECT seg.user_id, seg.category_id, max(seg.name) AS name, count(*) AS lives, sum(seg.secs) AS secs,
                       sum(seg.watch) AS watch, sum(seg.messages) AS messages, max(seg.seg_to) AS last_at,
                       sum(coalesce(newp.new_people, 0)) AS new_people, sum(coalesce(newp.came_back, 0)) AS came_back,
                       sum(coalesce(fol.follows, 0)) AS follows
                  FROM seg
                  LEFT JOIN newp ON newp.user_id = seg.user_id AND newp.broadcast_id = seg.broadcast_id AND newp.category_id = seg.category_id
                  LEFT JOIN fol ON fol.user_id = seg.user_id AND fol.broadcast_id = seg.broadcast_id AND fol.category_id = seg.category_id
                 GROUP BY 1, 2
             ), base AS (
                SELECT user_id, sum(secs) AS secs, sum(watch) AS watch, sum(new_people) AS new_people, sum(follows) AS follows,
                       sum(messages) AS messages, count(*) AS categories
                  FROM cc GROUP BY 1
             )
             SELECT cc.*, coalesce(ppl.people, 0) AS people, coalesce(ppl.talkers, 0) AS talkers,
                    base.secs AS b_secs, base.watch AS b_watch, base.new_people AS b_new, base.follows AS b_follows,
                    base.messages AS b_messages, base.categories AS b_categories,
                    coalesce(nullif(u.display_name, ''), u.username) AS channel
               FROM cc JOIN base USING (user_id) JOIN users u ON u.id = cc.user_id
               LEFT JOIN ppl ON ppl.user_id = cc.user_id AND ppl.category_id = cc.category_id
              ORDER BY cc.watch DESC"
        );
        $statement->execute(['days' => $days, 'user' => $userId]);

        return array_map([self::class, 'pair'], $statement->fetchAll());
    }

    /**
     * The categories across the given channel × category rows: totals, the
     * audience and discovery rates, and how many channels grew with them.
     *
     * @param list<array<string, mixed>> $pairs pairs()
     * @param array<string, int> $people distinct people per category (people())
     * @return list<array<string, mixed>>
     */
    public static function summary(array $pairs, array $people): array
    {
        $by = [];

        foreach ($pairs as $p) {
            $by[$p['category_id']][] = $p;
        }

        $out = [];

        foreach ($by as $id => $rows) {
            $sum   = static fn (string $key): float => (float) array_sum(array_column($rows, $key));
            $hours = $sum('hours');
            $rated = array_values(array_filter($rows, static fn (array $r): bool => $r['lift'] !== null));
            $lifts = array_column($rated, 'lift');

            $out[] = [
                'category_id' => (string) $id,
                'category'    => $rows[0]['category'],
                'channels'    => count($rows),
                'lives'       => (int) $sum('lives'),
                'hours'       => round($hours, 1),
                'chat_hours'  => round($sum('chat_hours'), 1),
                'people'      => $people[$id] ?? (int) $sum('people'),
                'messages'    => (int) $sum('messages'),
                'in_chat'     => $hours > 0 ? round($sum('chat_hours') / $hours, 1) : 0.0,
                'new_people'  => (int) $sum('new_people'),
                'new_per_h'   => $hours > 0 ? round($sum('new_people') / $hours, 1) : 0.0,
                'follows'     => (int) $sum('follows'),
                'follows_h'   => $hours > 0 ? round($sum('follows') / $hours, 2) : 0.0,
                'came_back'   => $sum('new_people') > 0 ? round($sum('came_back') / $sum('new_people') * 100, 1) : null,
                'lift'        => self::median($lifts),
                'new_lift'    => self::median(array_column(array_filter($rated, static fn (array $r): bool => $r['new_lift'] !== null), 'new_lift')),
                'rated'       => count($rated),
                'grew'        => count(array_filter($rated, static fn (array $r): bool => $r['lift'] > self::GROWTH)),
                'shrank'      => count(array_filter($rated, static fn (array $r): bool => $r['lift'] < -self::GROWTH)),
                'last_at'     => max(array_column($rows, 'last_at')),
            ];
        }

        usort($out, static fn (array $a, array $b): int => $b['chat_hours'] <=> $a['chat_hours']);

        return $out;
    }

    /**
     * Different people in each category's chats across the channels.
     *
     * @return array<string, int>
     */
    public static function people(StatsScope $scope, ?int $userId, int $days): array
    {
        $userId = $scope->filter($userId);

        $statement = ChannelStats::prepare(
            "SELECT s.category_id, count(DISTINCT s.viewer_id) AS people
               FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
              WHERE tb.started_at > now() - make_interval(days => :days) AND (CAST(:user AS int) IS NULL OR s.user_id = CAST(:user AS int))
                AND " . ChannelStats::personSql('s') . ' GROUP BY 1'
        );
        $statement->execute(['days' => $days, 'user' => $userId]);

        return array_map('intval', array_column($statement->fetchAll(), 'people', 'category_id'));
    }

    /**
     * One category day by day (on the channels or one channel): hours live
     * in it, hours in chat and people at once.
     *
     * @return array{days:list<string>, hours:list<float>, chat_hours:list<float>, in_chat:list<float>, people:list<int>}
     */
    public static function daily(StatsScope $scope, string $categoryId, ?int $userId, int $days): array
    {
        $userId = $scope->filter($userId);

        $statement = ChannelStats::prepare(
            "WITH seg AS (
                SELECT s.broadcast_id, (min(tb.started_at) AT TIME ZONE :tz)::date::text AS day,
                       greatest(60, extract(epoch FROM max(s.last_seen_at) - min(s.first_seen_at))) AS secs, sum(s.watch_seconds) AS watch
                  FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                 WHERE s.category_id = :cat AND tb.started_at > now() - make_interval(days => :days)
                   AND (CAST(:user AS int) IS NULL OR s.user_id = CAST(:user AS int)) AND " . ChannelStats::personSql('s') . "
                 GROUP BY 1
             ), ppl AS (
                SELECT (tb.started_at AT TIME ZONE :tz)::date::text AS day, count(DISTINCT s.viewer_id) AS people
                  FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                 WHERE s.category_id = :cat AND tb.started_at > now() - make_interval(days => :days)
                   AND (CAST(:user AS int) IS NULL OR s.user_id = CAST(:user AS int)) AND " . ChannelStats::personSql('s') . "
                 GROUP BY 1
             )
             SELECT seg.day, sum(seg.secs) AS secs, sum(seg.watch) AS watch, max(ppl.people) AS people
               FROM seg LEFT JOIN ppl ON ppl.day = seg.day GROUP BY 1"
        );
        $statement->execute(['cat' => $categoryId, 'days' => $days, 'user' => $userId, 'tz' => ChannelStats::zone()]);

        $list  = ChannelStats::dayList($days);
        $index = array_flip($list);
        $out   = ['days' => $list] + array_fill_keys(['hours', 'chat_hours', 'in_chat'], array_fill(0, $days, 0.0)) + ['people' => array_fill(0, $days, 0)];

        foreach ($statement->fetchAll() as $r) {
            if (isset($index[$r['day']])) {
                $i = $index[$r['day']];
                $out['hours'][$i]      = round((float) $r['secs'] / 3600, 2);
                $out['chat_hours'][$i] = round((int) $r['watch'] / 3600, 1);
                $out['in_chat'][$i]    = (float) $r['secs'] > 0 ? round((int) $r['watch'] / (float) $r['secs'], 1) : 0.0;
                $out['people'][$i]     = (int) $r['people'];
            }
        }

        return $out;
    }

    /**
     * Where a category's audience also goes: the other categories the same
     * people were in the chat for, by people shared.
     *
     * @return list<array{category_id:string, category:string, shared:int, share:float}>
     */
    public static function overlap(StatsScope $scope, string $categoryId, ?int $userId, int $days): array
    {
        $userId = $scope->filter($userId);

        $statement = ChannelStats::prepare(
            "WITH p AS (
                SELECT DISTINCT s.viewer_id FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
                 WHERE s.category_id = :cat AND tb.started_at > now() - make_interval(days => :days)
                   AND (CAST(:user AS int) IS NULL OR s.user_id = CAST(:user AS int)) AND " . ChannelStats::personSql('s') . "
             )
             SELECT s.category_id, max(s.category_name) AS name, count(DISTINCT s.viewer_id) AS shared, (SELECT count(*) FROM p) AS total
               FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
              WHERE s.viewer_id IN (SELECT viewer_id FROM p) AND s.category_id <> :cat AND s.category_id <> ''
                AND (CAST(:user AS int) IS NULL OR s.user_id = CAST(:user AS int)) AND " . ChannelStats::personSql('s') . "
                AND tb.started_at > now() - make_interval(days => :days)
              GROUP BY 1 ORDER BY shared DESC LIMIT 12"
        );
        $statement->execute(['cat' => $categoryId, 'days' => $days, 'user' => $userId]);

        return array_map(static fn (array $r): array => [
            'category_id' => (string) $r['category_id'],
            'category'    => (string) ($r['name'] ?? ''),
            'shared'      => (int) $r['shared'],
            'share'       => StatsView::share((int) $r['shared'], (int) $r['total']),
        ], $statement->fetchAll());
    }

    /**
     * The lives a category was played in (newest first, at most 100), with
     * the time in it and the chat during it.
     *
     * @return list<array<string, mixed>>
     */
    public static function lives(StatsScope $scope, string $categoryId, ?int $userId, int $days): array
    {
        $userId = $scope->filter($userId);

        $statement = ChannelStats::prepare(
            "SELECT tb.id, tb.user_id, coalesce(nullif(u.display_name, ''), u.username) AS channel, tb.started_at, tb.title,
                    greatest(60, extract(epoch FROM max(s.last_seen_at) - min(s.first_seen_at))) AS secs,
                    sum(s.watch_seconds) AS watch, sum(s.messages) AS messages, count(DISTINCT s.viewer_id) AS people,
                    CASE WHEN tb.viewer_samples > 0 THEN round(tb.viewer_total::numeric / tb.viewer_samples, 1) ELSE 0 END AS live_avg
               FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id JOIN users u ON u.id = tb.user_id
              WHERE s.category_id = :cat AND tb.started_at > now() - make_interval(days => :days)
                AND (CAST(:user AS int) IS NULL OR s.user_id = CAST(:user AS int)) AND " . ChannelStats::personSql('s') . "
              GROUP BY tb.id, u.display_name, u.username
              ORDER BY tb.started_at DESC LIMIT 100"
        );
        $statement->execute(['cat' => $categoryId, 'days' => $days, 'user' => $userId]);

        return array_map(static fn (array $r): array => [
            'user_id'    => (int) $r['user_id'],
            'channel'    => (string) $r['channel'],
            'started_at' => (string) $r['started_at'],
            'title'      => (string) ($r['title'] ?? ''),
            'hours'      => round((float) $r['secs'] / 3600, 1),
            'in_chat'    => (float) $r['secs'] > 0 ? round((int) $r['watch'] / (float) $r['secs'], 1) : 0.0,
            'people'     => (int) $r['people'],
            'messages'   => (int) $r['messages'],
            'live_avg'   => (float) $r['live_avg'],
        ], $statement->fetchAll());
    }

    /**
     * Who watches a category (on the channels or one): people by their time
     * in the chat while it was played, at most 30.
     *
     * @return list<array{id:string, name:string, watch_hours:float, lives:int, messages:int}>
     */
    public static function viewers(StatsScope $scope, string $categoryId, ?int $userId, int $days): array
    {
        $userId = $scope->filter($userId);

        $statement = ChannelStats::prepare(
            "SELECT s.viewer_id, coalesce(v.display_name, v.login, s.viewer_id) AS name, sum(s.watch_seconds) AS watch,
                    count(DISTINCT s.broadcast_id) AS lives, sum(s.messages) AS messages
               FROM chat_viewer_stats s JOIN twitch_broadcasts tb ON tb.id = s.broadcast_id
               LEFT JOIN chat_viewers v ON v.twitch_user_id = s.viewer_id
              WHERE s.category_id = :cat AND tb.started_at > now() - make_interval(days => :days)
                AND (CAST(:user AS int) IS NULL OR s.user_id = CAST(:user AS int)) AND " . ChannelStats::personSql('s') . "
              GROUP BY s.viewer_id, v.display_name, v.login ORDER BY watch DESC LIMIT 30"
        );
        $statement->execute(['cat' => $categoryId, 'days' => $days, 'user' => $userId]);

        return array_map(static fn (array $r): array => [
            'id' => (string) $r['viewer_id'], 'name' => (string) $r['name'], 'watch_hours' => round((int) $r['watch'] / 3600, 1),
            'lives' => (int) $r['lives'], 'messages' => (int) $r['messages'],
        ], $statement->fetchAll());
    }

    /** The middle value, or null for none. */
    public static function median(array $values): ?float
    {
        if ($values === []) {
            return null;
        }

        sort($values);
        $n = count($values);

        return round($n % 2 === 1 ? (float) $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2, 1);
    }

    /**
     * One channel × category row, with its rates and lifts (null when the
     * channel had a single category or too little time in this one).
     *
     * @param array<string, mixed> $r
     * @return array<string, mixed>
     */
    private static function pair(array $r): array
    {
        $hours   = (float) $r['secs'] / 3600;
        $bHours  = (float) $r['b_secs'] / 3600;
        $inChat  = $hours > 0 ? (int) $r['watch'] / 3600 / $hours : 0.0;
        $bInChat = $bHours > 0 ? (int) $r['b_watch'] / 3600 / $bHours : 0.0;
        $newH    = $hours > 0 ? (int) $r['new_people'] / $hours : 0.0;
        $bNewH   = $bHours > 0 ? (int) $r['b_new'] / $bHours : 0.0;
        $rated   = (int) $r['b_categories'] > 1 && $hours >= self::MIN_HOURS && $bHours > $hours;
        $lift    = static fn (float $now, float $base): ?float => $rated && $base > 0 ? round(($now / $base - 1) * 100, 1) : null;

        return [
            'user_id'     => (int) $r['user_id'],
            'channel'     => (string) $r['channel'],
            'category_id' => (string) $r['category_id'],
            'category'    => (string) ($r['name'] ?? ''),
            'lives'       => (int) $r['lives'],
            'hours'       => round($hours, 2),
            'chat_hours'  => round((int) $r['watch'] / 3600, 1),
            'people'      => (int) $r['people'],
            'talkers'     => (int) $r['talkers'],
            'messages'    => (int) $r['messages'],
            'in_chat'     => round($inChat, 1),
            'base_in_chat' => round($bInChat, 1),
            'new_people'  => (int) $r['new_people'],
            'came_back'   => (int) $r['came_back'],
            'new_per_h'   => round($newH, 1),
            'base_new_h'  => round($bNewH, 1),
            'follows'     => (int) $r['follows'],
            'follows_h'   => $hours > 0 ? round((int) $r['follows'] / $hours, 2) : 0.0,
            'per_hour'    => $hours > 0 ? round((int) $r['messages'] / $hours, 1) : 0.0,
            'share'       => StatsView::share($hours, $bHours),
            'lift'        => $lift($inChat, $bInChat),
            'new_lift'    => $lift($newH, $bNewH),
            'last_at'     => (string) $r['last_at'],
        ];
    }
}
