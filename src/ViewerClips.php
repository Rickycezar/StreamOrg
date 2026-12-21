<?php
declare(strict_types=1);

/**
 * Viewers making clips with !clip, as themselves. A viewer allows
 * StreamOrg once, on their clips page, to create clips on their Twitch
 * account (clips:edit, their own token, kept encrypted); the chat bot then
 * creates the clip with that token, so Twitch credits them, and posts its
 * link itself. Streamers clip with their channel connection, which asks
 * for the same permission. !clip works in every channel the bot is in,
 * unless its streamer turned the command off or put the viewer on the
 * channel's block list. See 083_viewer_clips.sql.
 *
 * app.viewer_clips set to false in the configuration hides it all.
 */
final class ViewerClips
{
    public const SCOPE = 'clips:edit';
    public const BLOCKED_MAX = 500;

    public const SECONDS_MIN = 5;
    public const SECONDS_MAX = 60;
    public const SECONDS_DEFAULT = 30;
    private const STATE = 'streamorg_clip_state';

    /** Whether the viewer area shows the clips page. */
    public static function enabled(): bool
    {
        return (bool) Config::get('app.viewer_clips', true);
    }

    /** Where "Allow on Twitch" goes: the clips:edit permission, for the signed-in viewer. */
    public static function authorizeUrl(): string
    {
        $state = bin2hex(random_bytes(16));
        $_SESSION[self::STATE] = $state;

        return 'https://id.twitch.tv/oauth2/authorize?' . http_build_query([
            'client_id'     => Twitch::clientId(),
            'redirect_uri'  => TwitchUser::redirectUri(),
            'response_type' => 'code',
            'scope'         => self::SCOPE,
            'state'         => $state,
            'force_verify'  => 'true',
        ]);
    }

    /** Whether a Twitch callback answers a viewer's clip permission. */
    public static function isCallback(string $state): bool
    {
        $expected = $_SESSION[self::STATE] ?? '';

        return is_string($expected) && $expected !== '' && hash_equals($expected, $state);
    }

    /**
     * Keeps the permission Twitch gave: only for the viewer's own Twitch
     * account (another one signed in on Twitch is refused and its access
     * given back at once), and only with clips:edit.
     *
     * @throws UserError
     */
    public static function complete(array $viewer, string $code): void
    {
        unset($_SESSION[self::STATE]);

        $tokens = $code === '' ? null : TwitchUser::tokenRequest([
            'grant_type'   => 'authorization_code',
            'code'         => $code,
            'redirect_uri' => TwitchUser::redirectUri(),
        ]);

        if ($tokens === null) {
            throw new UserError(__('ui.viewer_clips.error_declined'));
        }

        $who = Http::json(Http::get('https://id.twitch.tv/oauth2/validate', ['Authorization' => 'OAuth ' . $tokens['access_token']]));

        if (!is_array($who) || (string) ($who['user_id'] ?? '') !== (string) $viewer['twitch_user_id']) {
            self::giveBack($tokens['access_token']);
            throw new UserError(sprintf(__('ui.viewer_clips.error_other_account'), (string) $viewer['twitch_login']));
        }

        if (!in_array(self::SCOPE, $tokens['scope'], true)) {
            self::giveBack($tokens['access_token']);
            throw new UserError(__('ui.viewer_clips.error_declined'));
        }

        Database::connection()->prepare(
            'INSERT INTO viewer_twitch_tokens (viewer_id, access_token, refresh_token, expires_at, scopes)
             VALUES (?, ?, ?, now() + make_interval(secs => ?), ?)
             ON CONFLICT (viewer_id) DO UPDATE SET access_token = EXCLUDED.access_token, refresh_token = EXCLUDED.refresh_token,
                    expires_at = EXCLUDED.expires_at, scopes = EXCLUDED.scopes, granted_at = now()'
        )->execute([(int) $viewer['id'], Crypto::encrypt($tokens['access_token']), Crypto::encrypt($tokens['refresh_token']), $tokens['expires_in'], implode(' ', $tokens['scope'])]);
    }

    /** Takes the permission back: Twitch is told, and the tokens are dropped. */
    public static function revoke(array $viewer): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM viewer_twitch_tokens WHERE viewer_id = ? RETURNING access_token');
        $stmt->execute([(int) $viewer['id']]);
        $token = $stmt->fetchColumn();

        if (is_string($token) && $token !== '') {
            self::giveBack((string) Crypto::decrypt($token));
        }
    }

    /** Tells Twitch an access token is no longer wanted. */
    private static function giveBack(string $token): void
    {
        if ($token === '') {
            return;
        }

        Http::post('https://id.twitch.tv/oauth2/revoke', http_build_query(['client_id' => Twitch::clientId(), 'token' => $token]),
            ['Content-Type' => 'application/x-www-form-urlencoded']);
    }

    /**
     * Whether the viewer allowed clips, and since when; a streamer's own
     * account also counts when its channel connection has the permission.
     *
     * @return array{authorized: bool, since: ?string, via_channel: bool}
     */
    public static function authorization(array $viewer): array
    {
        $stmt = Database::connection()->prepare('SELECT granted_at FROM viewer_twitch_tokens WHERE viewer_id = ?');
        $stmt->execute([(int) $viewer['id']]);
        $since = $stmt->fetchColumn();

        if ($since !== false) {
            return ['authorized' => true, 'since' => (string) $since, 'via_channel' => false];
        }

        $stmt = Database::connection()->prepare('SELECT scopes FROM twitch_connections WHERE twitch_user_id = ?');
        $stmt->execute([(string) $viewer['twitch_user_id']]);
        $scopes = $stmt->fetchColumn();

        return ['authorized' => false, 'since' => null, 'via_channel' => $scopes !== false && in_array(self::SCOPE, explode(' ', (string) $scopes), true)];
    }

    /**
     * The channels where the viewer may use !clip: the bot is there, the
     * streamer kept the command on, and the viewer is not on its block list.
     * Named by their Twitch channel only, never the streamer's own name
     * (which may be their real one; see KeyTransfers::handleSql).
     *
     * @return list<array{login: string, name: string}>
     */
    public static function channels(array $viewer): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT tc.twitch_login AS login, tc.twitch_login AS name
               FROM bot_channels b
               JOIN users u ON u.id = b.user_id AND u.is_active
               JOIN twitch_connections tc ON tc.user_id = b.user_id
              WHERE b.is_enabled AND NOT b.is_blocked AND b.access <> 'none'
                AND coalesce((SELECT c.is_enabled FROM bot_commands c WHERE c.user_id = b.user_id AND c.code = 'clip' ORDER BY c.id LIMIT 1), true)
                AND NOT EXISTS (SELECT 1 FROM bot_clip_blocked k WHERE k.user_id = b.user_id AND k.login = lower(?))
           ORDER BY lower(tc.twitch_login) LIMIT 100"
        );
        $stmt->execute([(string) $viewer['twitch_login']]);

        return $stmt->fetchAll();
    }

    /** @return list<array{login: string, clip_id: string, created_at: string}> the viewer's latest clips, newest first */
    public static function recent(array $viewer, int $limit = 10): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT tc.twitch_login AS login, c.clip_id, c.created_at FROM viewer_clips c
               JOIN twitch_connections tc ON tc.user_id = c.user_id
              WHERE c.twitch_user_id = ? AND c.outcome = 'made' AND c.clip_id IS NOT NULL
           ORDER BY c.created_at DESC LIMIT " . max(1, $limit)
        );
        $stmt->execute([(string) $viewer['twitch_user_id']]);

        return $stmt->fetchAll();
    }

    /** @return list<string> the viewers a streamer keeps from using !clip, by login */
    public static function blocked(int $userId): array
    {
        $stmt = Database::connection()->prepare('SELECT login FROM bot_clip_blocked WHERE user_id = ? ORDER BY login');
        $stmt->execute([$userId]);

        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Replaces a streamer's !clip block list (logins one per line, or
     * separated by commas or spaces; an "@" or a twitch.tv link is fine)
     * and tells the bot.
     *
     * @throws UserError
     */
    public static function saveBlocked(int $userId, string $text): void
    {
        $logins = [];

        foreach (preg_split('/[\s,;]+/', strtolower($text)) ?: [] as $word) {
            $word = (string) preg_replace('#^(https?://)?(www\.)?twitch\.tv/#', '', trim($word, " \t@/"));

            if ($word === '') {
                continue;
            }

            if (!preg_match('/^[a-z0-9_]{1,25}$/', $word)) {
                throw new UserError(sprintf(__('ui.viewer_clips.error_login'), $word));
            }

            $logins[$word] = true;
        }

        if (count($logins) > self::BLOCKED_MAX) {
            throw new UserError(sprintf(__('ui.viewer_clips.error_many'), self::BLOCKED_MAX));
        }

        Database::transaction(static function () use ($userId, $logins): void {
            $pdo = Database::connection();
            $pdo->prepare('DELETE FROM bot_clip_blocked WHERE user_id = ?')->execute([$userId]);
            $add = $pdo->prepare('INSERT INTO bot_clip_blocked (user_id, login) VALUES (?, ?)');

            foreach (array_keys($logins) as $login) {
                $add->execute([$userId, $login]);
            }
        });

        ChatBot::notify();
    }

    /**
     * A streamer's !clip settings: the clip's length in seconds, whether
     * the bot's own account clips for viewers who have not allowed clips,
     * and whether those viewers also get the link to allow them.
     *
     * @return array{seconds: int, bot_fallback: bool, send_link: bool}
     */
    public static function settings(int $userId): array
    {
        $stmt = Database::connection()->prepare('SELECT seconds, bot_fallback, send_link FROM bot_clip_settings WHERE user_id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        return [
            'seconds'      => $row === false ? self::SECONDS_DEFAULT : (int) $row['seconds'],
            'bot_fallback' => $row !== false && (bool) $row['bot_fallback'],
            'send_link'    => $row === false || (bool) $row['send_link'],
        ];
    }

    /**
     * Stores the !clip settings as posted (seconds, bot_fallback, send_link) and tells
     * the bot.
     *
     * @param array<string,mixed> $posted
     * @throws UserError
     */
    public static function saveSettings(int $userId, array $posted): void
    {
        $seconds = filter_var($posted['seconds'] ?? self::SECONDS_DEFAULT, FILTER_VALIDATE_INT);

        if ($seconds === false || $seconds < self::SECONDS_MIN || $seconds > self::SECONDS_MAX) {
            throw new UserError(sprintf(__('ui.viewer_clips.error_seconds'), self::SECONDS_MIN, self::SECONDS_MAX));
        }

        Database::connection()->prepare(
            'INSERT INTO bot_clip_settings (user_id, seconds, bot_fallback, send_link) VALUES (?, ?, ?, ?)
             ON CONFLICT (user_id) DO UPDATE
                SET seconds = EXCLUDED.seconds, bot_fallback = EXCLUDED.bot_fallback, send_link = EXCLUDED.send_link, updated_at = now()'
        )->execute([$userId, $seconds, !empty($posted['bot_fallback']) ? 'true' : 'false', !empty($posted['send_link']) ? 'true' : 'false']);

        ChatBot::notify();
    }
}
