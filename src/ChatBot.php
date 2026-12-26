<?php
declare(strict_types=1);

/**
 * The app's side of the chat bot (the Node service in bot/; see
 * 032_chat_bot.sql): the Twitch account it speaks as, which channels it
 * joins, the commands it answers and what it has been doing.
 *
 * The bot reads all of this from the database and reports its status
 * there; this class never talks to the bot directly. Every change ends
 * with NOTIFY streamorg_bot so the bot picks it up at once.
 *
 * Commands are built-in behaviours (CODES), each with a default row per
 * language an admin edits and, per streamer, an optional personal row
 * that replaces it in their channel: trigger, reply, further messages
 * (MESSAGES), who may use it, cooldown, on/off. A channel uses the
 * defaults in its streamer's language (users.locale), or English.
 */
final class ChatBot
{
    /**
     * Scopes asked of the bot account: reading and writing chat through
     * Twitch's chat API (so it shows as a chat bot), and, in channels
     * where the streamer made it a moderator, the chatter list, the
     * followers and Twitch's own /shoutout.
     */
    public const SCOPES = 'user:read:chat user:write:chat user:bot moderator:read:chatters moderator:read:followers moderator:manage:shoutouts moderator:manage:chat_messages clips:edit';

    /** The scope Twitch's /shoutout needs on the bot's account. */
    public const SHOUTOUT_SCOPE = 'moderator:manage:shoutouts';

    /** Lets the bot's own account clip for viewers who have not allowed !clip, where the streamer lets it. */
    public const CLIPS_SCOPE = 'clips:edit';

    /** Most channels on a streamer's automatic shoutout list. */
    public const AUTO_SHOUTOUT_MAX = 200;

    /** How long automatic shoutouts wait, until saved otherwise: minutes into the stream, viewers, and the most minutes they wait for viewers. */
    public const AUTO_SHOUTOUT_LIMITS = ['min_minutes' => 30, 'min_viewers' => 10, 'max_minutes' => 60];

    /** Built-in behaviours, and the {placeholders} their reply may use. */
    public const CODES = [
        'heartbeat' => ['user', 'channel', 'uptime'],
        'giveaway'  => ['user', 'list', 'prizes'],
        'join'      => ['user', 'giveaway'],
        'prizes'    => ['user', 'giveaway', 'link', 'games'],
        'today'     => ['user', 'list'],
        'week'      => ['user', 'list'],
        'watchtime' => ['user', 'target', 'time', 'since'],
        'profile'   => ['user', 'target', 'link'],
        'clip'      => ['user', 'link'],
    ];

    /**
     * The further messages of each built-in, by name, with their
     * {placeholders}. An empty message means saying nothing in that case.
     */
    public const MESSAGES = [
        'giveaway'  => ['none' => ['user'], 'entry' => ['command'], 'announce' => ['giveaway', 'entry', 'link'], 'winner' => ['user', 'giveaway', 'link']],
        'join'      => ['already' => ['user', 'giveaway'], 'which' => ['user', 'list'], 'unknown' => ['user', 'keyword', 'list'], 'none' => ['user']],
        'prizes'    => ['ask' => ['user', 'command', 'list'], 'unknown' => ['user', 'name', 'list'], 'none' => ['user'], 'empty' => ['user', 'giveaway']],
        'today'     => ['none' => ['user']],
        'week'      => ['none' => ['user']],
        'watchtime' => ['none' => ['user', 'target']],
        'profile'   => ['none' => ['user', 'target'], 'setup' => ['user', 'link']],
        'clip'      => ['making' => ['user'], 'permission' => ['user', 'link'], 'offline' => ['user'], 'blocked' => ['user'], 'busy' => ['user'], 'failed' => ['user'], 'denied' => ['user']],
    ];

    /** The language whose defaults a channel falls back to. */
    public const FALLBACK_LOCALE = 'en';

    /**
     * Built-ins not offered yet: kept in the database, but listed nowhere,
     * never answered by the bot, and never mentioned (the giveaway pages
     * show no chat command to enter with).
     */
    public const HIDDEN = ['join'];

    public const PERMISSIONS = ['everyone', 'subscriber', 'vip', 'moderator', 'broadcaster'];

    /** Placeholders a streamer's own commands may use: {target} is the first word after the command, or the user. */
    public const CUSTOM_PLACEHOLDERS = ['user', 'channel', 'target'];

    /** Placeholders a timed message may use. */
    public const TIMER_PLACEHOLDERS = ['channel'];

    public const CUSTOM_MAX = 50;

    /** Most extra words (aliases) one command answers to. */
    public const ALIASES_MAX = 5;

    public const TIMERS_MAX = 20;
    public const TIMER_MINUTES_MIN = 5;
    public const TIMER_MINUTES_MAX = 1440;
    public const TIMER_MESSAGES_MAX = 1000;

    public const RESPONSE_MAX = 450;
    public const COOLDOWN_MAX = 3600;

    /** The bot counts as online when it reported within this many seconds. */
    public const ONLINE_WITHIN = 90;

    private const STATE_KEY = 'streamorg_bot_state';

    /** @return array<string,mixed> the account row, without tokens, plus whether the bot is online */
    public static function account(): array
    {
        $row = Database::connection()->query(
            "SELECT is_enabled, command_prefix, twitch_user_id, twitch_login, scopes, connected_at,
                    seen_at, started_at, state, state_detail, version,
                    coalesce(seen_at > now() - make_interval(secs => " . self::ONLINE_WITHIN . "), false) AS online
               FROM bot_account WHERE id = 1"
        )->fetch();

        return $row === false ? ['is_enabled' => false, 'command_prefix' => '!', 'twitch_login' => null, 'online' => false] : $row;
    }

    /** Whether streamers can add the bot: an account is connected and an admin switched it on. */
    public static function isAvailable(): bool
    {
        $account = self::account();

        return !empty($account['is_enabled']) && !empty($account['twitch_login']);
    }

    /** The Twitch consent page for the bot account, to be opened while signed in to Twitch as the bot. */
    public static function authorizeUrl(): string
    {
        $state = bin2hex(random_bytes(16));
        $_SESSION[self::STATE_KEY] = $state;

        return 'https://id.twitch.tv/oauth2/authorize?' . http_build_query([
            'client_id'     => Twitch::clientId(),
            'redirect_uri'  => TwitchUser::redirectUri(),
            'response_type' => 'code',
            'scope'         => self::SCOPES,
            'state'         => $state,
            'force_verify'  => 'true',
        ]);
    }

    /** Whether a Twitch callback is the bot account being connected. */
    public static function isBotCallback(string $state): bool
    {
        $expected = $_SESSION[self::STATE_KEY] ?? '';

        return is_string($expected) && $expected !== '' && hash_equals($expected, $state);
    }

    /**
     * Finishes connecting the bot account: stores its tokens, encrypted.
     *
     * @return string the bot's Twitch login
     * @throws UserError when Twitch does not hand over a usable token
     */
    public static function complete(string $code): string
    {
        unset($_SESSION[self::STATE_KEY]);

        $tokens = $code === '' ? null : TwitchUser::tokenRequest([
            'grant_type'   => 'authorization_code',
            'code'         => $code,
            'redirect_uri' => TwitchUser::redirectUri(),
        ]);

        $who = $tokens === null ? null : Http::json(Http::get('https://id.twitch.tv/oauth2/validate', [
            'Authorization' => 'OAuth ' . $tokens['access_token'],
        ]));

        if ($who === null || empty($who['user_id']) || empty($who['login'])) {
            ErrorLog::note('bot connect: ' . TwitchUser::lastError());
            throw new UserError(__('ui.message.bot_connect_failed'));
        }

        Database::connection()->prepare(
            'UPDATE bot_account
                SET twitch_user_id = ?, twitch_login = ?, access_token = ?, refresh_token = ?,
                    expires_at = now() + make_interval(secs => ?), scopes = ?, connected_at = now()
              WHERE id = 1'
        )->execute([
            (string) $who['user_id'],
            (string) $who['login'],
            Crypto::encrypt($tokens['access_token']),
            Crypto::encrypt($tokens['refresh_token']),
            $tokens['expires_in'],
            implode(' ', $tokens['scope']),
        ]);

        self::log(null, 'info', 'Bot account connected: ' . $who['login']);
        self::notify();

        return (string) $who['login'];
    }

    /** Forgets the bot account (revoking its token at Twitch, best effort) and switches the bot off. */
    public static function disconnect(): void
    {
        $token = Crypto::decrypt(Database::connection()->query('SELECT access_token FROM bot_account WHERE id = 1')->fetchColumn() ?: null);

        if ($token !== null && $token !== '') {
            Http::post('https://id.twitch.tv/oauth2/revoke', http_build_query([
                'client_id' => Twitch::clientId(),
                'token'     => $token,
            ]), ['Content-Type' => 'application/x-www-form-urlencoded']);
        }

        Database::connection()->exec(
            'UPDATE bot_account
                SET is_enabled = false, twitch_user_id = NULL, twitch_login = NULL, access_token = NULL,
                    refresh_token = NULL, expires_at = NULL, scopes = NULL, connected_at = NULL
              WHERE id = 1'
        );

        self::log(null, 'info', 'Bot account disconnected');
        self::notify();
    }

    /** @throws UserError on a prefix outside what chat commands use */
    public static function saveSettings(bool $enabled, string $prefix): void
    {
        $prefix = trim($prefix);

        if (!preg_match('/^[!?.#$%&*+~-]{1,2}$/', $prefix)) {
            throw new UserError(__('ui.message.bot_prefix_invalid'));
        }

        Database::connection()->prepare('UPDATE bot_account SET is_enabled = ?, command_prefix = ? WHERE id = 1')
            ->execute([$enabled ? 'true' : 'false', $prefix]);

        self::log(null, 'info', $enabled ? 'Bot switched on' : 'Bot switched off');
        self::notify();
    }

    /**
     * @return array{is_enabled:bool, is_blocked:bool, joined_at:?string, last_error:?string, access:string, chatters_ok:?bool}|null
     *         null when never added
     */
    public static function channel(int $userId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT is_enabled, is_blocked, joined_at, last_error, access, chatters_ok FROM bot_channels WHERE user_id = ?'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** Adds the bot to a streamer's channel, or removes it: by the streamer, or by an admin. */
    public static function setChannel(int $userId, bool $enabled, bool $byAdmin = false): void
    {
        Database::connection()->prepare(
            'INSERT INTO bot_channels (user_id, is_enabled) VALUES (?, ?)
             ON CONFLICT (user_id) DO UPDATE SET is_enabled = EXCLUDED.is_enabled, last_error = NULL'
        )->execute([$userId, $enabled ? 'true' : 'false']);

        self::log($userId, 'info', ($enabled ? 'Added to the channel' : 'Removed from the channel') . ($byAdmin ? ' by an admin' : ''));
        self::notify();
    }

    /**
     * Asks the bot to check a channel's access again now, instead of at its
     * next retry: after the streamer reconnected Twitch (new permissions)
     * or made the bot a moderator, neither of which Twitch announces.
     */
    public static function recheck(int $userId): void
    {
        $stmt = Database::connection()->prepare(
            "UPDATE bot_channels SET access = 'unknown', access_checked_at = NULL WHERE user_id = ? AND is_enabled"
        );
        $stmt->execute([$userId]);

        if ($stmt->rowCount() > 0) {
            self::notify();
        }
    }

    /** An admin keeps the bot out of a channel (or lets it back in). */
    public static function setBlocked(int $userId, bool $blocked): void
    {
        Database::connection()->prepare('UPDATE bot_channels SET is_blocked = ? WHERE user_id = ?')
            ->execute([$blocked ? 'true' : 'false', $userId]);

        self::log($userId, 'warn', $blocked ? 'Blocked by an admin' : 'Unblocked by an admin');
        self::notify();
    }

    /**
     * Every channel the bot could be in, for the admin: users who added it
     * (or had it added) and active users with a connected Twitch account,
     * the ones with the bot first. 'added' tells them apart.
     *
     * @return list<array<string,mixed>>
     */
    public static function channels(): array
    {
        return Database::connection()->query(
            'SELECT u.id AS user_id, u.username, u.display_name, t.twitch_login,
                    b.user_id IS NOT NULL AS added,
                    coalesce(b.is_enabled, false) AS is_enabled, coalesce(b.is_blocked, false) AS is_blocked,
                    b.joined_at, b.last_error, b.created_at, coalesce(b.access, \'unknown\') AS access, b.chatters_ok
               FROM users u
          LEFT JOIN bot_channels b       ON b.user_id = u.id
          LEFT JOIN twitch_connections t ON t.user_id = u.id
              WHERE b.user_id IS NOT NULL OR (t.user_id IS NOT NULL AND u.is_active)
           ORDER BY coalesce(b.is_enabled, false) DESC, lower(coalesce(t.twitch_login, u.username))'
        )->fetchAll();
    }

    /**
     * The default commands in one language, one per built-in behaviour;
     * a built-in without a default in that language takes the English one.
     *
     * @return array<string, array<string,mixed>> by code, in CODES order
     */
    public static function defaults(string $locale = self::FALLBACK_LOCALE): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT code, locale, trigger, aliases, response, messages, is_enabled, permission, cooldown_seconds
               FROM bot_commands WHERE user_id IS NULL AND locale IN (?, ?)'
        );
        $stmt->execute([$locale, self::FALLBACK_LOCALE]);

        $byCode = [];

        foreach ($stmt->fetchAll() as $row) {
            if (!isset($byCode[$row['code']]) || $row['locale'] === $locale) {
                $byCode[$row['code']] = self::withMessages($row);
            }
        }

        $ordered = [];

        foreach (array_keys(self::CODES) as $code) {
            if (isset($byCode[$code]) && !in_array($code, self::HIDDEN, true)) {
                $ordered[$code] = $byCode[$code];
            }
        }

        return $ordered;
    }

    /** A command row with its messages and aliases decoded, every message of its built-in present. */
    private static function withMessages(array $row): array
    {
        $row['aliases'] = self::aliasList($row['aliases'] ?? null);
        $stored = is_array($row['messages'] ?? null) ? $row['messages'] : (json_decode((string) ($row['messages'] ?? '{}'), true) ?: []);
        $row['messages'] = [];

        foreach (array_keys(self::MESSAGES[$row['code']] ?? []) as $key) {
            $row['messages'][$key] = (string) ($stored[$key] ?? '');
        }

        return $row;
    }

    /** The language a streamer's channel speaks: their account's. */
    public static function localeOf(int $userId): string
    {
        $stmt = Database::connection()->prepare('SELECT locale FROM users WHERE id = ?');
        $stmt->execute([$userId]);

        return (string) ($stmt->fetchColumn() ?: self::FALLBACK_LOCALE);
    }

    /**
     * The commands as they work in one channel: the streamer's own version
     * where they made one, the default otherwise.
     *
     * @return array<string, array<string,mixed>> by code, each with 'personal' telling which
     */
    public static function commandsFor(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT code, trigger, aliases, response, messages, is_enabled, permission, cooldown_seconds FROM bot_commands WHERE user_id = ?'
        );
        $stmt->execute([$userId]);
        $personal = array_map(self::withMessages(...), array_column($stmt->fetchAll(), null, 'code'));

        $commands = [];

        foreach (self::defaults(self::localeOf($userId)) as $code => $default) {
            $commands[$code] = ($personal[$code] ?? $default) + ['personal' => isset($personal[$code]), 'default' => $default];
        }

        return $commands;
    }

    /**
     * Whether a command as posted differs from how it works in the channel
     * now, so a form that also carries other settings (!clip's) only makes
     * the streamer's own version when the command itself was changed.
     *
     * @param array<string,mixed> $command as commandFromInput() reads it
     */
    public static function commandChanged(int $userId, string $code, array $command): bool
    {
        $current = self::commandsFor($userId)[$code] ?? null;

        if ($current === null) {
            return true;
        }

        foreach ($command as $key => $value) {
            $was = $current[$key] ?? null;

            if ($key === 'messages') {
                $value = array_filter((array) $value, static fn ($v): bool => $v !== '');
                $was = array_filter((array) $was, static fn ($v): bool => $v !== '');
                ksort($value);
                ksort($was);
            }

            if ($value != $was) {
                return true;
            }
        }

        return false;
    }

    /**
     * Reads a command form, with the built-in's further messages.
     *
     * @return array{trigger:string, response:string, is_enabled:bool, permission:string, cooldown_seconds:int, messages:array<string,string>}
     * @throws UserError naming what is wrong
     */
    public static function commandFromInput(string $code, array $input): array
    {
        if (!isset(self::CODES[$code]) || in_array($code, self::HIDDEN, true)) {
            throw new UserError(__('ui.message.not_found'));
        }

        $messages = [];
        $given    = is_array($input['messages'] ?? null) ? $input['messages'] : [];

        foreach (array_keys(self::MESSAGES[$code] ?? []) as $key) {
            $text = trim((string) preg_replace('/\s+/u', ' ', (string) ($given[$key] ?? '')));

            if (mb_strlen($text) > self::RESPONSE_MAX) {
                throw new UserError(sprintf(__('ui.message.bot_response_invalid'), self::RESPONSE_MAX));
            }

            $messages[$key] = $text;
        }

        return self::parseCommand($input) + ['messages' => $messages];
    }

    /**
     * @return array{trigger:string, aliases:list<string>, response:string, is_enabled:bool, permission:string, cooldown_seconds:int}
     * @throws UserError naming what is wrong
     */
    private static function parseCommand(array $input): array
    {
        $trigger    = strtolower(ltrim(trim((string) ($input['trigger'] ?? '')), '!?.#$%&*+~-'));
        $response   = trim((string) preg_replace('/\s+/u', ' ', (string) ($input['response'] ?? '')));
        $permission = (string) ($input['permission'] ?? 'everyone');
        $cooldown   = filter_var($input['cooldown_seconds'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::COOLDOWN_MAX]]);

        if (!preg_match('/^[a-z0-9_]{1,25}$/', $trigger)) {
            throw new UserError(__('ui.message.bot_trigger_invalid'));
        }

        $aliases = [];

        foreach (preg_split('/[\s,;]+/', strtolower((string) ($input['aliases'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $word = ltrim($word, '!?.#$%&*+~-');

            if ($word === '' || $word === $trigger || in_array($word, $aliases, true)) {
                continue;
            }

            if (!preg_match('/^[a-z0-9_]{1,25}$/', $word)) {
                throw new UserError(sprintf(__('ui.message.bot_alias_invalid'), $word));
            }

            $aliases[] = $word;
        }

        if (count($aliases) > self::ALIASES_MAX) {
            throw new UserError(sprintf(__('ui.message.bot_aliases_full'), self::ALIASES_MAX));
        }

        if ($response === '' || mb_strlen($response) > self::RESPONSE_MAX) {
            throw new UserError(sprintf(__('ui.message.bot_response_invalid'), self::RESPONSE_MAX));
        }

        if (!in_array($permission, self::PERMISSIONS, true) || $cooldown === false) {
            throw new UserError(__('ui.message.invalid_input'));
        }

        return [
            'trigger'          => $trigger,
            'aliases'          => $aliases,
            'response'         => $response,
            'is_enabled'       => !empty($input['is_enabled']),
            'permission'       => $permission,
            'cooldown_seconds' => $cooldown,
        ];
    }

    /**
     * Saves a command: a default (no user, in one language) or a streamer's own version.
     *
     * @param array{trigger:string, response:string, is_enabled:bool, permission:string, cooldown_seconds:int, messages?:array<string,string>} $command
     * @throws UserError when another command in the channel already answers to that trigger
     */
    public static function saveCommand(?int $userId, string $code, array $command, string $locale = self::FALLBACK_LOCALE): void
    {
        if ($userId === null && !in_array($locale, Lang::available(), true)) {
            throw new UserError(__('ui.message.invalid_input'));
        }

        $words = self::wordsOf($command);

        if ($userId === null) {
            foreach (self::defaults($locale) as $otherCode => $other) {
                if ($otherCode !== $code && ($taken = array_intersect($words, self::wordsOf($other))) !== []) {
                    throw new UserError(sprintf(__('ui.message.bot_trigger_taken'), reset($taken)));
                }
            }
        } else {
            self::assertTriggerFree($userId, $words, null, $code);
        }

        $pdo = Database::connection();

        $pdo->prepare(
            $userId === null
                ? 'INSERT INTO bot_commands (locale, code, trigger, aliases, response, messages, is_enabled, permission, cooldown_seconds)
                   VALUES (:locale, :code, :trigger, CAST(:aliases AS text[]), :response, CAST(:messages AS jsonb), :enabled, :permission, :cooldown)
                   ON CONFLICT (code, locale) WHERE user_id IS NULL DO UPDATE
                      SET trigger = EXCLUDED.trigger, aliases = EXCLUDED.aliases, response = EXCLUDED.response, messages = EXCLUDED.messages,
                          is_enabled = EXCLUDED.is_enabled, permission = EXCLUDED.permission,
                          cooldown_seconds = EXCLUDED.cooldown_seconds, updated_at = now()'
                : 'INSERT INTO bot_commands (user_id, code, trigger, aliases, response, messages, is_enabled, permission, cooldown_seconds)
                   VALUES (:user, :code, :trigger, CAST(:aliases AS text[]), :response, CAST(:messages AS jsonb), :enabled, :permission, :cooldown)
                   ON CONFLICT (user_id, code) WHERE user_id IS NOT NULL DO UPDATE
                      SET trigger = EXCLUDED.trigger, aliases = EXCLUDED.aliases, response = EXCLUDED.response, messages = EXCLUDED.messages,
                          is_enabled = EXCLUDED.is_enabled, permission = EXCLUDED.permission,
                          cooldown_seconds = EXCLUDED.cooldown_seconds, updated_at = now()'
        )->execute(($userId === null ? ['locale' => $locale] : ['user' => $userId]) + [
            'code'       => $code,
            'trigger'    => $command['trigger'],
            'aliases'    => self::aliasArray($command['aliases'] ?? []),
            'response'   => $command['response'],
            'messages'   => json_encode((object) ($command['messages'] ?? []), JSON_UNESCAPED_UNICODE),
            'enabled'    => $command['is_enabled'] ? 'true' : 'false',
            'permission' => $command['permission'],
            'cooldown'   => $command['cooldown_seconds'],
        ]);

        self::log($userId, 'info', ($userId === null ? 'Default command saved (' . $locale . '): ' : 'Command personalised: ') . $code);
        self::notify();
    }

    /**
     * Refuses words (a trigger and its aliases) another command already
     * answers to in this channel, by its trigger or an alias: a built-in
     * one (as the channel uses it) or a custom one.
     *
     * @param list<string> $words
     * @throws UserError
     */
    private static function assertTriggerFree(int $userId, array $words, ?int $customId, ?string $code = null): void
    {
        foreach (self::commandsFor($userId) as $otherCode => $other) {
            if ($otherCode !== $code && ($taken = array_intersect($words, self::wordsOf($other))) !== []) {
                throw new UserError(sprintf(__('ui.message.bot_trigger_taken'), reset($taken)));
            }
        }

        foreach (self::customCommands($userId) as $other) {
            if ((int) $other['id'] !== $customId && ($taken = array_intersect($words, self::wordsOf($other))) !== []) {
                throw new UserError(sprintf(__('ui.message.bot_trigger_taken'), reset($taken)));
            }
        }
        $overlayWords = self::overlayWords($userId);

        foreach (array_slice($words, 1) as $alias) {
            if (in_array($alias, $overlayWords, true)) {
                throw new UserError(sprintf(__('ui.message.bot_alias_overlay'), $alias));
            }
        }
    }

    /**
     * The words a streamer's overlays answer to in chat (the shoutout
     * overlay's commands, each alert's command): an alias must not take
     * them, or the bot would answer it and the overlay would never run.
     *
     * @return list<string>
     */
    private static function overlayWords(int $userId): array
    {
        $words = [];

        foreach (Overlays::forUser($userId) as $overlay) {
            $settings = is_array($overlay['settings'] ?? null) ? $overlay['settings'] : [];

            if ($overlay['type'] === 'shoutout') {
                $words = [...$words, ...array_map('strval', (array) ($settings['commands'] ?? []))];
            } elseif ($overlay['type'] === 'alert' && trim((string) ($settings['command'] ?? '')) !== '') {
                $words[] = (string) $settings['command'];
            }
        }

        return array_values(array_unique(array_map(static fn (string $w): string => strtolower(ltrim(trim($w), '!')), $words)));
    }

    /** @return list<string> a command's trigger and aliases */
    private static function wordsOf(array $command): array
    {
        return [(string) $command['trigger'], ...self::aliasList($command['aliases'] ?? null)];
    }

    /**
     * Aliases as a list, from the database's text[] ("{a,b}") or a list.
     *
     * @return list<string>
     */
    public static function aliasList(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_map('strval', $value));
        }

        $value = trim((string) $value, '{}');

        return $value === '' ? [] : explode(',', $value);
    }

    /** @param list<string> $aliases checked words, written as a text[] literal */
    private static function aliasArray(array $aliases): string
    {
        return '{' . implode(',', $aliases) . '}';
    }

    /** @return list<array<string,mixed>> a streamer's own commands, by trigger */
    public static function customCommands(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, trigger, aliases, response, is_enabled, permission, cooldown_seconds
               FROM bot_custom_commands WHERE user_id = ? ORDER BY trigger'
        );
        $stmt->execute([$userId]);

        return array_map(static fn (array $row): array => ['aliases' => self::aliasList($row['aliases'])] + $row, $stmt->fetchAll());
    }

    /**
     * @return array{trigger:string, aliases:list<string>, response:string, is_enabled:bool, permission:string, cooldown_seconds:int}
     * @throws UserError naming what is wrong
     */
    public static function customFromInput(array $input): array
    {
        return self::parseCommand($input);
    }

    /**
     * Adds a custom command (no id) or changes one of the streamer's.
     *
     * @throws UserError on a taken trigger, a full list, or someone else's command
     */
    public static function saveCustom(int $userId, ?int $id, array $command): void
    {
        self::assertTriggerFree($userId, self::wordsOf($command), $id);

        $pdo  = Database::connection();
        $data = [
            'user'       => $userId,
            'trigger'    => $command['trigger'],
            'aliases'    => self::aliasArray($command['aliases'] ?? []),
            'response'   => $command['response'],
            'enabled'    => $command['is_enabled'] ? 'true' : 'false',
            'permission' => $command['permission'],
            'cooldown'   => $command['cooldown_seconds'],
        ];

        if ($id === null) {
            if (count(self::customCommands($userId)) >= self::CUSTOM_MAX) {
                throw new UserError(sprintf(__('ui.message.bot_custom_full'), self::CUSTOM_MAX));
            }

            $pdo->prepare(
                'INSERT INTO bot_custom_commands (user_id, trigger, aliases, response, is_enabled, permission, cooldown_seconds)
                 VALUES (:user, :trigger, CAST(:aliases AS text[]), :response, :enabled, :permission, :cooldown)'
            )->execute($data);
        } else {
            $stmt = $pdo->prepare(
                'UPDATE bot_custom_commands
                    SET trigger = :trigger, aliases = CAST(:aliases AS text[]), response = :response, is_enabled = :enabled, permission = :permission,
                        cooldown_seconds = :cooldown, updated_at = now()
                  WHERE id = :id AND user_id = :user'
            );
            $stmt->execute($data + ['id' => $id]);

            if ($stmt->rowCount() === 0) {
                throw new UserError(__('ui.message.not_found'));
            }
        }

        self::log($userId, 'info', ($id === null ? 'Command added: ' : 'Command changed: ') . $command['trigger']);
        self::notify();
    }

    /**
     * Turns a custom command on or off, keeping everything else about it;
     * off, its trigger stays taken.
     *
     * @throws UserError on someone else's command
     */
    public static function setCustom(int $userId, int $id, bool $on): void
    {
        $stmt = Database::connection()->prepare('UPDATE bot_custom_commands SET is_enabled = ?, updated_at = now() WHERE id = ? AND user_id = ? RETURNING trigger');
        $stmt->execute([$on ? 'true' : 'false', $id, $userId]);
        $trigger = $stmt->fetchColumn();

        if ($trigger === false) {
            throw new UserError(__('ui.message.not_found'));
        }

        self::log($userId, 'info', ($on ? 'Command switched on: ' : 'Command switched off: ') . $trigger);
        self::notify();
    }

    public static function deleteCustom(int $userId, int $id): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM bot_custom_commands WHERE id = ? AND user_id = ? RETURNING trigger');
        $stmt->execute([$id, $userId]);
        $trigger = $stmt->fetchColumn();

        if ($trigger !== false) {
            self::log($userId, 'info', 'Command deleted: ' . $trigger);
            self::notify();
        }
    }

    /**
     * A streamer's automatic shoutouts (see 082_auto_shoutouts_stats_ignored.sql),
     * or the defaults when never saved: off, nobody on the list, waiting
     * 30 minutes with 10 viewers or 60 minutes whatever the count.
     *
     * @return array{enabled: bool, logins: list<string>, on_raid: bool, twitch_shoutout: bool, wait_twitch: bool, message: string, message_overlay: ?int,
     *               min_minutes: int, min_viewers: int, max_minutes: int}
     */
    public static function autoShoutouts(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT is_enabled, array_to_json(logins) AS logins, on_raid, twitch_shoutout, wait_twitch, message, message_overlay_id, min_minutes, min_viewers, max_minutes
               FROM bot_auto_shoutouts WHERE user_id = ?'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        if ($row === false) {
            return ['enabled' => false, 'logins' => [], 'on_raid' => false, 'twitch_shoutout' => false, 'wait_twitch' => false,
                    'message' => __('ui.auto_shoutout.default_message'), 'message_overlay' => null] + self::AUTO_SHOUTOUT_LIMITS;
        }

        return [
            'enabled'         => (bool) $row['is_enabled'],
            'logins'          => array_map('strval', json_decode((string) $row['logins'], true) ?: []),
            'on_raid'         => (bool) $row['on_raid'],
            'twitch_shoutout' => (bool) $row['twitch_shoutout'],
            'wait_twitch'     => (bool) $row['wait_twitch'],
            'message'         => (string) $row['message'],
            'message_overlay' => $row['message_overlay_id'] !== null ? (int) $row['message_overlay_id'] : null,
            'min_minutes'     => (int) $row['min_minutes'],
            'min_viewers'     => (int) $row['min_viewers'],
            'max_minutes'     => (int) $row['max_minutes'],
        ];
    }

    /**
     * A streamer's shoutout overlays that have a chat reply, whose reply the
     * automatic shoutout can use as its message.
     *
     * @return list<array{id: int, name: string, reply: string, enabled: bool}>
     */
    public static function shoutoutOverlays(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT id, name, settings->>'bot_reply' AS reply, is_enabled FROM overlays
              WHERE user_id = ? AND type = 'shoutout' AND coalesce(settings->>'bot_reply', '') <> ''
              ORDER BY created_at, id"
        );
        $stmt->execute([$userId]);

        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'reply' => (string) $r['reply'], 'enabled' => (bool) $r['is_enabled']], $stmt->fetchAll());
    }

    /**
     * What keeps a streamer's automatic shoutouts locked: no shoutout
     * overlay switched on (the shoutouts show on it), and a Twitch
     * connection without every permission the site asks for now (signing
     * in again with Twitch adds them). Empty when nothing does.
     *
     * @return array{overlay?: ?int, permission?: list<string>} overlay: the id of a switched-off shoutout overlay, or null when there is none
     */
    public static function autoShoutoutLocks(int $userId): array
    {
        $locks = [];

        $stmt = Database::connection()->prepare("SELECT id, is_enabled FROM overlays WHERE user_id = ? AND type = 'shoutout' ORDER BY is_enabled DESC, id LIMIT 1");
        $stmt->execute([$userId]);
        $overlay = $stmt->fetch();

        if ($overlay === false || !$overlay['is_enabled']) {
            $locks['overlay'] = $overlay === false ? null : (int) $overlay['id'];
        }

        $missing = TwitchUser::connection($userId) === null ? explode(' ', TwitchUser::SCOPE) : TwitchUser::missingScopes($userId);

        if ($missing !== []) {
            $locks['permission'] = $missing;
        }

        return $locks;
    }

    /**
     * Checks the waiting limits of automatic shoutouts as posted: whole
     * numbers within range, the maximum wait no shorter than the minimum.
     *
     * @param array<string,mixed> $posted min_minutes, min_viewers, max_minutes (a missing one takes its default)
     * @return array{min_minutes:int, min_viewers:int, max_minutes:int}
     * @throws UserError
     */
    public static function autoShoutoutLimits(array $posted): array
    {
        $limits = [];

        foreach (self::AUTO_SHOUTOUT_LIMITS as $key => $default) {
            $value = trim((string) ($posted[$key] ?? ''));
            $limits[$key] = $value === '' ? $default : filter_var($value, FILTER_VALIDATE_INT);
        }

        $ranges = ['min_minutes' => [0, 240, 'error_min_minutes'], 'min_viewers' => [0, 100000, 'error_min_viewers'], 'max_minutes' => [0, 480, 'error_max_wait']];

        foreach ($ranges as $key => [$low, $high, $error]) {
            if ($limits[$key] === false || $limits[$key] < $low || $limits[$key] > $high) {
                throw new UserError(__('ui.auto_shoutout.' . $error));
            }
        }

        if ($limits['max_minutes'] < $limits['min_minutes']) {
            throw new UserError(sprintf(__('ui.auto_shoutout.error_max_lt_min'), $limits['max_minutes'], $limits['min_minutes']));
        }

        return $limits;
    }

    /**
     * Saves a streamer's automatic shoutouts and tells the bot. The list
     * takes Twitch logins one per line, or separated by commas or spaces
     * (an "@" or a twitch.tv link is fine).
     *
     * @throws UserError
     */
    public static function saveAutoShoutouts(int $userId, bool $enabled, string $logins, bool $onRaid, bool $twitchShoutout, string $message,
                                             array $limits = self::AUTO_SHOUTOUT_LIMITS, bool $waitTwitch = false, ?int $messageOverlay = null): void
    {
        if ($messageOverlay !== null && !in_array($messageOverlay, array_column(self::shoutoutOverlays($userId), 'id'), true)) {
            $messageOverlay = null;
        }

        $limits = self::autoShoutoutLimits($limits);

        $list = [];

        foreach (preg_split('/[\s,;]+/', strtolower($logins)) ?: [] as $word) {
            $word = (string) preg_replace('#^(https?://)?(www\.)?twitch\.tv/#', '', trim($word, " \t@/"));

            if ($word === '') {
                continue;
            }

            if (!preg_match('/^[a-z0-9_]{1,25}$/', $word)) {
                throw new UserError(sprintf(__('ui.auto_shoutout.error_login'), $word));
            }

            $list[$word] = true;
        }

        if (count($list) > self::AUTO_SHOUTOUT_MAX) {
            throw new UserError(sprintf(__('ui.auto_shoutout.error_many'), self::AUTO_SHOUTOUT_MAX));
        }

        $message = trim((string) preg_replace('/\s+/u', ' ', $message));

        if ($message === '') {
            $message = __('ui.auto_shoutout.default_message');
        }

        Database::connection()->prepare(
            'INSERT INTO bot_auto_shoutouts (user_id, is_enabled, logins, on_raid, twitch_shoutout, message, min_minutes, min_viewers, max_minutes, wait_twitch, message_overlay_id)
             VALUES (?, ?, CAST(? AS text[]), ?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (user_id) DO UPDATE SET is_enabled = EXCLUDED.is_enabled, logins = EXCLUDED.logins, on_raid = EXCLUDED.on_raid,
                    twitch_shoutout = EXCLUDED.twitch_shoutout, message = EXCLUDED.message, min_minutes = EXCLUDED.min_minutes,
                    min_viewers = EXCLUDED.min_viewers, max_minutes = EXCLUDED.max_minutes, wait_twitch = EXCLUDED.wait_twitch,
                    message_overlay_id = EXCLUDED.message_overlay_id, updated_at = now()'
        )->execute([$userId, $enabled ? 'true' : 'false', pg_text_array(array_keys($list)), $onRaid ? 'true' : 'false', $twitchShoutout ? 'true' : 'false',
                    mb_substr($message, 0, 300), $limits['min_minutes'], $limits['min_viewers'], $limits['max_minutes'], $waitTwitch ? 'true' : 'false', $messageOverlay]);

        self::notify();
    }

    /**
     * Channels shouted out in this streamer's chat lately (the bot's
     * activity log, kept 14 days: shoutouts the bot answered and the ones
     * typed for another bot) that are not on the automatic list yet, most
     * often first. Leaves out the channel itself and the accounts the
     * statistics ignore (chat bots).
     *
     * @return list<array{login:string, times:int, last_at:string}>
     */
    public static function shoutoutSuggestions(int $userId, int $limit = 40): array
    {
        $stmt = Database::connection()->prepare(
            "WITH said AS (
                SELECT lower(coalesce(substring(message from '^Answered a shoutout to ([A-Za-z0-9_]{1,25})$'),
                                      substring(message from '^Ignored ![^ ]+ @?([A-Za-z0-9_]{1,25}):'))) AS login, at
                  FROM bot_log
                 WHERE user_id = :user AND (message LIKE 'Answered a shoutout to %' OR message LIKE 'Ignored !%')
             )
             SELECT login, count(*) AS times, max(at) AS last_at FROM said
              WHERE login IS NOT NULL
                AND login <> coalesce((SELECT lower(twitch_login) FROM twitch_connections WHERE user_id = :user), '')
                AND login NOT IN (SELECT login FROM stats_ignored_accounts)
                AND NOT login = ANY (coalesce((SELECT logins FROM bot_auto_shoutouts WHERE user_id = :user), '{}'))
              GROUP BY login ORDER BY count(*) DESC, max(at) DESC LIMIT " . max(1, $limit)
        );
        $stmt->execute(['user' => $userId]);

        return array_map(static fn (array $r): array => ['login' => (string) $r['login'], 'times' => (int) $r['times'], 'last_at' => (string) $r['last_at']], $stmt->fetchAll());
    }

    /** Whether the bot's Twitch account allows Twitch's /shoutout (connected with its scope). */
    public static function canClip(): bool
    {
        return in_array(self::CLIPS_SCOPE, preg_split('/\s+/', (string) (self::account()['scopes'] ?? '')) ?: [], true);
    }

    public static function canTwitchShoutout(): bool
    {
        return in_array(self::SHOUTOUT_SCOPE, preg_split('/\s+/', (string) (self::account()['scopes'] ?? '')) ?: [], true);
    }

    /** @return list<array<string,mixed>> a streamer's timed messages, oldest first */
    public static function timers(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, message, interval_minutes, min_messages, is_enabled, at_start, last_sent_at
               FROM bot_timers WHERE user_id = ? ORDER BY id'
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    /**
     * Reads a timed message form.
     *
     * @return array{message:string, interval_minutes:int, min_messages:int, is_enabled:bool, at_start:bool}
     * @throws UserError naming what is wrong
     */
    public static function timerFromInput(array $input): array
    {
        $message  = trim((string) preg_replace('/\s+/u', ' ', (string) ($input['message'] ?? '')));
        $interval = filter_var($input['interval_minutes'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => self::TIMER_MINUTES_MIN, 'max_range' => self::TIMER_MINUTES_MAX]]);
        $messages = filter_var($input['min_messages'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::TIMER_MESSAGES_MAX]]);

        if ($message === '' || mb_strlen($message) > self::RESPONSE_MAX) {
            throw new UserError(sprintf(__('ui.message.bot_response_invalid'), self::RESPONSE_MAX));
        }

        if ($interval === false || $messages === false) {
            throw new UserError(sprintf(__('ui.message.bot_timer_invalid'), self::TIMER_MINUTES_MIN, self::TIMER_MINUTES_MAX, self::TIMER_MESSAGES_MAX));
        }

        return ['message' => $message, 'interval_minutes' => $interval, 'min_messages' => $messages, 'is_enabled' => !empty($input['is_enabled']),
                'at_start' => !empty($input['at_start'])];
    }

    /** @throws UserError on a full list or someone else's timer */
    public static function saveTimer(int $userId, ?int $id, array $timer): void
    {
        $pdo  = Database::connection();
        $data = [
            'user'     => $userId,
            'message'  => $timer['message'],
            'interval' => $timer['interval_minutes'],
            'messages' => $timer['min_messages'],
            'enabled'  => $timer['is_enabled'] ? 'true' : 'false',
            'start'    => !empty($timer['at_start']) ? 'true' : 'false',
        ];

        if ($id === null) {
            if (count(self::timers($userId)) >= self::TIMERS_MAX) {
                throw new UserError(sprintf(__('ui.message.bot_timers_full'), self::TIMERS_MAX));
            }

            $pdo->prepare(
                'INSERT INTO bot_timers (user_id, message, interval_minutes, min_messages, is_enabled, at_start)
                 VALUES (:user, :message, :interval, :messages, :enabled, :start)'
            )->execute($data);
        } else {
            $stmt = $pdo->prepare(
                'UPDATE bot_timers
                    SET message = :message, interval_minutes = :interval, min_messages = :messages,
                        is_enabled = :enabled, at_start = :start, updated_at = now()
                  WHERE id = :id AND user_id = :user'
            );
            $stmt->execute($data + ['id' => $id]);

            if ($stmt->rowCount() === 0) {
                throw new UserError(__('ui.message.not_found'));
            }
        }

        self::log($userId, 'info', $id === null ? 'Timed message added' : 'Timed message changed');
        self::notify();
    }

    /**
     * Turns a timed message on or off, keeping everything else about it.
     *
     * @throws UserError on someone else's timer
     */
    public static function setTimer(int $userId, int $id, bool $on): void
    {
        $stmt = Database::connection()->prepare('UPDATE bot_timers SET is_enabled = ?, updated_at = now() WHERE id = ? AND user_id = ?');
        $stmt->execute([$on ? 'true' : 'false', $id, $userId]);

        if ($stmt->rowCount() === 0) {
            throw new UserError(__('ui.message.not_found'));
        }

        self::log($userId, 'info', $on ? 'Timed message switched on' : 'Timed message switched off');
        self::notify();
    }

    public static function deleteTimer(int $userId, int $id): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM bot_timers WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);

        if ($stmt->rowCount() > 0) {
            self::log($userId, 'info', 'Timed message deleted');
            self::notify();
        }
    }

    /** Drops a streamer's own version of a command: their channel uses the default again. */
    public static function resetCommand(int $userId, string $code): void
    {
        $default = self::defaults(self::localeOf($userId))[$code] ?? null;

        if ($default !== null) {
            foreach (self::customCommands($userId) as $other) {
                if (($taken = array_intersect(self::wordsOf($default), self::wordsOf($other))) !== []) {
                    throw new UserError(sprintf(__('ui.message.bot_trigger_taken'), reset($taken)));
                }
            }
        }

        Database::connection()->prepare('DELETE FROM bot_commands WHERE user_id = ? AND code = ?')->execute([$userId, $code]);

        self::log($userId, 'info', 'Command back to default: ' . $code);
        self::notify();
    }

    /**
     * What the bot has recorded: broadcasts, distinct viewers and the
     * latest broadcast, for one channel or all of them (with the space the
     * tables take, for the admin).
     *
     * @return array{broadcasts:int, viewers:int, rows:int, last:?string, live:bool, bytes:?int}
     */
    public static function statsSummary(?int $userId = null): array
    {
        $pdo  = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT (SELECT count(*) FROM twitch_broadcasts WHERE CAST(:user AS bigint) IS NULL OR user_id = :user) AS broadcasts,
                    (SELECT count(DISTINCT viewer_id) FROM chat_viewer_stats WHERE CAST(:user AS bigint) IS NULL OR user_id = :user) AS viewers,
                    (SELECT count(*) FROM chat_viewer_stats WHERE CAST(:user AS bigint) IS NULL OR user_id = :user) AS rows,
                    (SELECT max(started_at) FROM twitch_broadcasts WHERE CAST(:user AS bigint) IS NULL OR user_id = :user) AS last,
                    EXISTS (SELECT 1 FROM twitch_broadcasts WHERE ended_at IS NULL AND (CAST(:user AS bigint) IS NULL OR user_id = :user)) AS live'
        );
        $stmt->execute(['user' => $userId]);
        $row = $stmt->fetch();

        $bytes = $userId !== null ? null : (int) $pdo->query(
            "SELECT pg_total_relation_size('twitch_broadcasts') + pg_total_relation_size('chat_viewer_stats')
                  + pg_total_relation_size('chat_viewers')"
        )->fetchColumn();

        return [
            'broadcasts' => (int) $row['broadcasts'],
            'viewers'    => (int) $row['viewers'],
            'rows'       => (int) $row['rows'],
            'last'       => $row['last'],
            'live'       => (bool) $row['live'],
            'bytes'      => $bytes,
        ];
    }

    /** @return list<array{at:string, level:string, message:string, username:?string}> newest first; one user's, or everything */
    public static function recentLog(?int $userId = null, int $limit = 40): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT l.at, l.level, l.message, u.username
               FROM bot_log l
          LEFT JOIN users u ON u.id = l.user_id
              WHERE (CAST(:user AS bigint) IS NULL OR l.user_id = :user)
           ORDER BY l.at DESC, l.id DESC
              LIMIT ' . max(1, min(200, $limit))
        );
        $stmt->execute(['user' => $userId]);

        return $stmt->fetchAll();
    }

    public static function log(?int $userId, string $level, string $message): void
    {
        Database::connection()->prepare('INSERT INTO bot_log (user_id, level, message) VALUES (?, ?, ?)')
            ->execute([$userId, $level, mb_substr($message, 0, 500)]);
    }

    /** Tells a running bot to reload what changed, with the site's public addresses for its links. */
    public static function notify(): void
    {
        self::publishUrls();
        Database::connection()->exec('NOTIFY streamorg_bot');
    }

    /**
     * Keeps the addresses of the public prize page, of viewers' public
     * pages, of the page where a viewer turns theirs on and of the clips
     * page, for each language, where the bot reads them (app_settings
     * bot.prize_page_urls, bot.profile_page_urls, bot.profile_setup_urls,
     * bot.clip_page_urls), so the links it gives
     * in chat open on the streamer's language domain.
     */
    public static function publishUrls(): void
    {
        $urls = [];

        foreach (Lang::available() as $locale) {
            $urls[$locale] = Giveaways::publicUrl('', $locale);
        }

        $json = json_encode($urls, JSON_UNESCAPED_SLASHES);

        if (Settings::get('bot.prize_page_urls') !== $json) {
            Settings::set('bot.prize_page_urls', (string) $json, null);
        }

        $profiles = [];

        foreach (Lang::available() as $locale) {
            $profiles[$locale] = public_base_url($locale) . url('/player');
        }

        $json = json_encode($profiles, JSON_UNESCAPED_SLASHES);

        if (Settings::get('bot.profile_page_urls') !== $json) {
            Settings::set('bot.profile_page_urls', (string) $json, null);
        }

        $setup = [];

        foreach (Lang::available() as $locale) {
            $setup[$locale] = public_base_url($locale) . url('/me/public');
        }

        $json = json_encode($setup, JSON_UNESCAPED_SLASHES);

        if (Settings::get('bot.profile_setup_urls') !== $json) {
            Settings::set('bot.profile_setup_urls', (string) $json, null);
        }

        $clips = [];

        foreach (Lang::available() as $locale) {
            $clips[$locale] = public_base_url($locale) . url('/me/clips');
        }

        $json = json_encode($clips, JSON_UNESCAPED_SLASHES);

        if (Settings::get('bot.clip_page_urls') !== $json) {
            Settings::set('bot.clip_page_urls', (string) $json, null);
        }
    }

    /**
     * Asks the bot to post a message in a streamer's channel now (the
     * giveaway page's "post in chat"). The bot takes it within a second
     * or two, or drops it after a few minutes when it is not running.
     *
     * @throws UserError when the bot is not reading the channel
     */
    public static function post(int $userId, string $message): void
    {
        $channel = self::channel($userId);

        if (!self::isAvailable() || $channel === null || !$channel['is_enabled'] || $channel['is_blocked'] || $channel['access'] === 'none') {
            throw new UserError(__('ui.message.bot_cannot_post'));
        }

        $message = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $message)), 0, 500);

        if ($message === '') {
            throw new UserError(__('ui.message.invalid_input'));
        }

        Database::connection()->prepare('INSERT INTO bot_outbox (user_id, message) VALUES (?, ?)')->execute([$userId, $message]);
        Database::connection()->exec("NOTIFY streamorg_bot, 'outbox'");
    }

    /**
     * Asks the bot to bring a streamer's pinned chat message in line with
     * their live content now, instead of at its next minute (after "Send
     * to Twitch", or when a content starts). Sent with the transaction.
     */
    public static function wakePins(int $userId): void
    {
        Database::connection()->exec("NOTIFY streamorg_bot, 'pins:" . $userId . "'");
    }

    /** Whether the bot is in this streamer's channel and able to read and write its chat. */
    public static function canPost(int $userId): bool
    {
        $channel = self::channel($userId);

        return self::isAvailable() && $channel !== null && $channel['is_enabled'] && !$channel['is_blocked'] && $channel['access'] !== 'none';
    }

    /**
     * What a viewer types to enter a giveaway by chat ("!participar
     * natal"), or null when the bot is not in the channel or its join
     * command is off.
     */
    public static function joinCommand(int $userId, string $keyword): ?string
    {
        $join = self::commandsFor($userId)['join'] ?? null;

        if ($join === null || !$join['is_enabled'] || !self::canPost($userId)) {
            return null;
        }

        return self::account()['command_prefix'] . $join['trigger'] . ' ' . $keyword;
    }

    /** One message of a channel's built-in command, as it uses it (its own version or the default). */
    public static function message(int $userId, string $code, string $key): string
    {
        return (string) (self::commandsFor($userId)[$code]['messages'][$key] ?? '');
    }

    /** Fills {placeholders} the way the bot does; unknown ones stay as typed. */
    public static function render(string $template, array $values): string
    {
        return trim((string) preg_replace('/\s{2,}/u', ' ', (string) preg_replace_callback(
            '/\{([a-z_]+)\}/',
            static fn (array $m): string => array_key_exists($m[1], $values) ? (string) $values[$m[1]] : $m[0],
            $template
        )));
    }
}
