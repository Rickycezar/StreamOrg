<?php
declare(strict_types=1);

/**
 * Who may open a channel's statistics: the streamer, and the moderators
 * they let in by Twitch account (stats_access). A moderator only ever gets
 * the channel scope of a channel that granted them; nothing here reads
 * across channels for them.
 */
final class StatsAccess
{
    /** Moderators one channel can let in. */
    public const MAX = 25;

    /**
     * The moderators a channel let in, newest first.
     *
     * @return list<array{twitch_user_id:string, twitch_login:string, display_name:?string, granted_at:string}>
     */
    public static function moderators(int $userId): array
    {
        $statement = Database::connection()->prepare(
            'SELECT a.twitch_user_id, a.twitch_login, a.display_name, a.granted_at
               FROM stats_access a JOIN twitch_connections t ON t.user_id = a.user_id AND t.twitch_user_id = a.channel_twitch_id
              WHERE a.user_id = ? ORDER BY a.granted_at DESC'
        );
        $statement->execute([$userId]);

        return $statement->fetchAll();
    }

    /**
     * Lets a Twitch account into a channel's statistics. The account is
     * looked up on Twitch (or, without Twitch, among the people seen in this
     * channel's own chat). Returns an error label key, or null when done.
     */
    public static function grant(int $userId, string $login): ?string
    {
        $login = strtolower(ltrim(trim($login), '@'));

        if (preg_match('/^[a-z0-9_]{3,25}$/', $login) !== 1) {
            return 'ui.stats_access.bad_login';
        }

        $account = self::lookup($userId, $login);

        if ($account === null) {
            return 'ui.stats_access.unknown_login';
        }

        $channel = Database::connection()->prepare('SELECT twitch_user_id FROM twitch_connections WHERE user_id = ?');
        $channel->execute([$userId]);
        $channelId = $channel->fetchColumn();

        if ($channelId === false) {
            return 'ui.stats.connect_twitch';
        }

        if ((string) $channelId === $account['id']) {
            return 'ui.stats_access.is_you';
        }

        if (count(self::moderators($userId)) >= self::MAX) {
            return 'ui.stats_access.too_many';
        }

        Database::connection()->prepare(
            'INSERT INTO stats_access (user_id, channel_twitch_id, twitch_user_id, twitch_login, display_name) VALUES (?, ?, ?, ?, ?)
             ON CONFLICT (user_id, twitch_user_id) DO UPDATE SET channel_twitch_id = EXCLUDED.channel_twitch_id,
                    twitch_login = EXCLUDED.twitch_login, display_name = EXCLUDED.display_name, granted_at = now()'
        )->execute([$userId, (string) $channelId, $account['id'], $account['login'], $account['name']]);

        return null;
    }

    /** Takes a moderator's access away from a channel. */
    public static function revoke(int $userId, string $twitchUserId): void
    {
        Database::connection()->prepare('DELETE FROM stats_access WHERE user_id = ? AND twitch_user_id = ?')->execute([$userId, $twitchUserId]);
    }

    /**
     * The channels that let a Twitch account into their statistics (as a
     * moderator). A streamer's own channel is never here: that comes only
     * from their StreamOrg sign-in.
     *
     * @return list<array{user_id:int, name:string, twitch_login:string}>
     */
    public static function granted(string $twitchUserId): array
    {
        $statement = Database::connection()->prepare(
            "SELECT u.id, coalesce(nullif(u.display_name, ''), u.username) AS name, t.twitch_login
               FROM stats_access a JOIN users u ON u.id = a.user_id
               JOIN twitch_connections t ON t.user_id = u.id AND t.twitch_user_id = a.channel_twitch_id
              WHERE a.twitch_user_id = ? AND u.is_active
              ORDER BY lower(coalesce(nullif(u.display_name, ''), u.username))"
        );
        $statement->execute([$twitchUserId]);

        return array_map(static fn (array $r): array => [
            'user_id' => (int) $r['id'], 'name' => (string) $r['name'], 'twitch_login' => (string) $r['twitch_login'],
        ], $statement->fetchAll());
    }

    /**
     * A Twitch account by login: from Twitch, or else from this channel's
     * own chat (never from other channels), and then only when a single
     * account in that chat has the login (logins can be reused after a
     * rename).
     *
     * @return array{id:string, login:string, name:string}|null
     */
    private static function lookup(int $userId, string $login): ?array
    {
        $twitch = Twitch::user($login, true);

        if ($twitch !== null) {
            return ['id' => $twitch['ref'], 'login' => $twitch['login'], 'name' => $twitch['name']];
        }

        $statement = Database::connection()->prepare(
            'SELECT v.twitch_user_id, v.login, coalesce(v.display_name, v.login) AS name FROM chat_viewers v
              WHERE lower(v.login) = ? AND EXISTS (SELECT 1 FROM chat_viewer_stats s WHERE s.user_id = ? AND s.viewer_id = v.twitch_user_id)'
        );
        $statement->execute([$login, $userId]);
        $rows = $statement->fetchAll();

        if (count($rows) !== 1) {
            return null;
        }

        $r = $rows[0];

        return ['id' => (string) $r['twitch_user_id'], 'login' => (string) $r['login'], 'name' => (string) $r['name']];
    }
}
