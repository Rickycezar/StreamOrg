<?php
declare(strict_types=1);

/**
 * Follower lists read on demand by an administrator, for Administration →
 * Channels → one channel → Followers and viewers: the channel's own list
 * and those of the StreamOrg channels that raided it in the last
 * PERIOD_DAYS. Read from Twitch with each channel's own connection (it
 * must allow moderator:read:followers), a few pages per request so the
 * page can show the progress. The last complete list stays in use while
 * a new load runs, and when one fails. Kept apart from the Unfollows
 * feature's daily look (channel_followers).
 */
final class StatsFollowers
{
    /** The days the page looks back over: viewers, raids and raiders. */
    public const PERIOD_DAYS = 30;

    /** Pages of 100 followers read per request. */
    public const PAGES_PER_STEP = 10;

    /** The largest list read: channels with more followers are left alone. */
    public const PAGES_MAX = 1000;

    /**
     * The channel and every channel that raided it in the period, the
     * channel first, then raiders by raids: whether its list can be read
     * (a StreamOrg channel connected with the followers permission) and
     * the state of its last load.
     *
     * @return list<array{user_id:?int, twitch_id:string, login:string, name:string, raids:int, last_raid:?string, own:bool, readable:bool, list:?array}>
     */
    public static function channels(int $userId): array
    {
        $pdo  = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT tc.twitch_user_id, tc.twitch_login AS login, coalesce(nullif(u.display_name, ''), tc.twitch_login) AS name
               FROM twitch_connections tc JOIN users u ON u.id = tc.user_id WHERE tc.user_id = ?"
        );
        $stmt->execute([$userId]);
        $own = $stmt->fetch();

        $out = [];

        if ($own !== false) {
            $out[] = self::entry($userId, (string) $own['twitch_user_id'], (string) $own['login'], (string) $own['name'], 0, null, true);
        }

        $stmt = $pdo->prepare(
            "SELECT e.actor_id, max(e.actor_login) AS login, max(coalesce(e.actor_name, e.actor_login)) AS name,
                    count(*) AS raids, max(e.at) AS last_raid, max(tc.user_id) AS raider_user
               FROM channel_events e
          LEFT JOIN twitch_connections tc ON tc.twitch_user_id = e.actor_id
              WHERE e.user_id = ? AND e.type = 'raid' AND e.actor_id IS NOT NULL
                AND e.at > now() - make_interval(days => ?)
              GROUP BY e.actor_id
              ORDER BY count(*) DESC, max(e.at) DESC"
        );
        $stmt->execute([$userId, self::PERIOD_DAYS]);

        foreach ($stmt->fetchAll() as $r) {
            $raider = $r['raider_user'] !== null ? (int) $r['raider_user'] : null;
            $out[]  = self::entry($raider, (string) $r['actor_id'], (string) $r['login'], (string) $r['name'], (int) $r['raids'], (string) $r['last_raid'], false);
        }

        return $out;
    }

    /** @return array{user_id:?int, twitch_id:string, login:string, name:string, raids:int, last_raid:?string, own:bool, readable:bool, list:?array} */
    private static function entry(?int $userId, string $twitchId, string $login, string $name, int $raids, ?string $lastRaid, bool $own): array
    {
        return [
            'user_id'   => $userId,
            'twitch_id' => $twitchId,
            'login'     => $login,
            'name'      => $name !== '' ? $name : $login,
            'raids'     => $raids,
            'last_raid' => $lastRaid,
            'own'       => $own,
            'readable'  => $userId !== null && TwitchUser::hasScope($userId, TwitchUser::FOLLOWERS_SCOPE),
            'list'      => $userId !== null ? self::state($userId) : null,
        ];
    }

    /**
     * A channel's list: when its last load started and finished, how many
     * of how many it read, the error that stopped it, if any, and the last
     * complete list in use (when, and how many followers).
     *
     * @return ?array{started_at:string, finished_at:?string, total:?int, loaded:int, error:?string, done:bool, ready_at:?string, ready_count:int}
     */
    public static function state(int $userId): ?array
    {
        $stmt = Database::connection()->prepare('SELECT started_at, finished_at, total, loaded, last_error, ready_at, ready_count FROM stats_follower_lists WHERE user_id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        return $row === false ? null : [
            'started_at'  => (string) $row['started_at'],
            'finished_at' => $row['finished_at'] !== null ? (string) $row['finished_at'] : null,
            'total'       => $row['total'] !== null ? (int) $row['total'] : null,
            'loaded'      => (int) $row['loaded'],
            'error'       => $row['last_error'] !== null ? (string) $row['last_error'] : null,
            'done'        => $row['finished_at'] !== null,
            'ready_at'    => $row['ready_at'] !== null ? (string) $row['ready_at'] : null,
            'ready_count' => (int) $row['ready_count'],
        ];
    }

    /** Whether this channel has a complete list, so it can be crossed with viewers. */
    public static function ready(int $userId): bool
    {
        return (self::state($userId)['ready_at'] ?? null) !== null;
    }

    /**
     * Starts reading the channel's list again from the first page. The
     * last complete list stays in use until this load completes.
     */
    public static function start(int $userId, int $adminId): void
    {
        Database::connection()->prepare(
            'INSERT INTO stats_follower_lists (user_id, loaded_by) VALUES (?, ?)
             ON CONFLICT (user_id) DO UPDATE SET started_at = clock_timestamp(), finished_at = NULL, total = NULL, loaded = 0,
                                                 cursor = NULL, last_error = NULL, loaded_by = EXCLUDED.loaded_by'
        )->execute([$userId, $adminId]);
    }

    /**
     * Reads the next pages of the channel's list (up to PAGES_PER_STEP),
     * and says how far it got. A list already complete or stopped by an
     * error is left as it is.
     *
     * @param ?callable(int, ?string): ?array $fetch a page reader, for tests; TwitchUser::followersPage by default
     * @return ?array{started_at:string, finished_at:?string, total:?int, loaded:int, error:?string, done:bool}
     */
    public static function step(int $userId, ?callable $fetch = null): ?array
    {
        $fetch ??= static fn (int $id, ?string $after): ?array => TwitchUser::followersPage($id, $after);
        $pdo     = Database::connection();
        $stmt    = $pdo->prepare('SELECT cursor, loaded, finished_at, last_error FROM stats_follower_lists WHERE user_id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        if ($row === false || $row['finished_at'] !== null || $row['last_error'] !== null) {
            return self::state($userId);
        }

        $cursor = $row['cursor'] !== null ? (string) $row['cursor'] : null;
        $loaded = (int) $row['loaded'];
        $done   = false;
        $error  = null;
        $total  = null;

        for ($n = 0; $n < self::PAGES_PER_STEP; $n++) {
            $page = $fetch($userId, $cursor);

            if ($page === null) {
                $error = self::why(TwitchUser::lastError());
                break;
            }

            $total = $page['total'];

            if ($cursor === null && $total > self::PAGES_MAX * 100) {
                $error = sprintf(__('ui.followers.too_many'), StatsView::num(self::PAGES_MAX * 100));
                break;
            }

            self::store($userId, $page['rows']);
            $loaded += count($page['rows']);
            $cursor  = $page['cursor'];

            if ($cursor === null) {
                $done = true;
                break;
            }
        }

        Database::transaction(static function (PDO $pdo) use ($userId, $cursor, $total, $error, $done): void {
            $pdo->prepare(
                'UPDATE stats_follower_lists l
                    SET cursor = ?, total = coalesce(?, total), last_error = ?,
                        loaded = (SELECT count(*) FROM stats_followers f WHERE f.user_id = l.user_id AND f.seen_at >= l.started_at)
                  WHERE user_id = ?'
            )->execute([$cursor, $total, $error, $userId]);

            if ($done) {
                $pdo->prepare('DELETE FROM stats_followers f USING stats_follower_lists l WHERE l.user_id = ? AND f.user_id = l.user_id AND f.seen_at < l.started_at')
                    ->execute([$userId]);
                $pdo->prepare('UPDATE stats_follower_lists SET finished_at = clock_timestamp(), ready_at = clock_timestamp(), ready_count = loaded WHERE user_id = ?')
                    ->execute([$userId]);
            }
        });

        return self::state($userId);
    }

    /** What stopped a load, in words, from TwitchUser::lastError(). */
    private static function why(?string $error): string
    {
        return match ($error) {
            'not_connected' => __('ui.message.twitch_not_connected'),
            'reconnect'     => __('ui.message.twitch_reconnect'),
            null            => __('ui.followers.twitch_refused'),
            default         => $error,
        };
    }

    /** @param list<array{id:string, login:string, followed_at:?string}> $rows */
    private static function store(int $userId, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $values = [];
        $params = [];

        foreach ($rows as $r) {
            $values[] = '(?, ?, ?, ?)';
            array_push($params, $userId, $r['id'], $r['login'], $r['followed_at']);
        }

        Database::connection()->prepare(
            'INSERT INTO stats_followers (user_id, follower_id, login, followed_at) VALUES ' . implode(', ', $values) . '
             ON CONFLICT (user_id, follower_id) DO UPDATE SET login = EXCLUDED.login, followed_at = EXCLUDED.followed_at, seen_at = clock_timestamp()'
        )->execute($params);
    }
}
