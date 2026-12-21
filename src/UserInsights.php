<?php
declare(strict_types=1);

/**
 * What the administrator sees about each StreamOrg account (Administration
 * → Users): a few totals per account for the list, and for one account
 * its sign-ins and addresses, chat bot, content, vault, giveaways and chat
 * participation, each summed up and in detail.
 *
 * Addresses come from sign-in sessions (one per session, kept) and from
 * viewer e-mail confirmations. Accounts are "near" each other when they
 * used the same network: the same IPv4 address, or the same IPv6 /64 (a
 * home or phone keeps its /64 while the rest of the address changes).
 * Sharing a network is a hint, not proof: a household, an office, a
 * university or a mobile carrier puts many people behind one address.
 */
final class UserInsights
{
    /** Bot log lines kept (the bot deletes them after 14 days). */
    private const LOG_LIMIT = 60;

    /**
     * The network an address belongs to, for comparing: an IPv4 address as
     * it is, an IPv6 address cut to its /64; null when it is not one, or
     * is a private or reserved address (a proxy, the server itself), which
     * says nothing about who was there.
     */
    public static function network(?string $ip): ?string
    {
        $ip     = trim((string) $ip);
        $public = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | $public)) {
            return $ip;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | $public)) {
            $packed = (string) inet_pton($ip);

            return (string) inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
        }

        return null;
    }

    /** A browser's user agent in short: "Firefox · Windows". */
    public static function agent(?string $userAgent): string
    {
        $ua = (string) $userAgent;

        if ($ua === '') {
            return '—';
        }

        $browser = match (true) {
            str_contains($ua, 'Vivaldi/')                             => 'Vivaldi',
            str_contains($ua, 'Edg/')                                 => 'Edge',
            str_contains($ua, 'OPR/')                                 => 'Opera',
            str_contains($ua, 'Firefox/')                             => 'Firefox',
            str_contains($ua, 'Chrome/')                              => 'Chrome',
            str_contains($ua, 'Safari/') && str_contains($ua, 'Version/') => 'Safari',
            default                                                   => '?',
        };
        $system = match (true) {
            str_contains($ua, 'Android')                               => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad')   => 'iOS',
            str_contains($ua, 'Windows')                               => 'Windows',
            str_contains($ua, 'Mac OS X')                              => 'macOS',
            str_contains($ua, 'CrOS')                                  => 'ChromeOS',
            str_contains($ua, 'Linux')                                 => 'Linux',
            default                                                    => '?',
        };

        return $browser === '?' && $system === '?' ? '—' : $browser . ' · ' . $system;
    }

    /**
     * Totals per account for the users list, by user id: content, keys,
     * giveaways, whether the bot is on, networks used, and how many other
     * accounts share one of them.
     *
     * @return array<int, array{contents:int, keys:int, giveaways:int, bot:?string, networks:int, near:int}>
     */
    public static function totals(): array
    {
        $rows = Database::connection()->query(
            "SELECT u.id,
                    (SELECT count(*) FROM streams s WHERE s.user_id = u.id) AS contents,
                    kk.keys, kk.typed, kk.streamers, kk.streamorg, kk.looks, kk.statuses,
                    (SELECT count(*) FROM giveaways g WHERE g.user_id = u.id AND NOT g.is_direct) AS giveaways,
                    CASE WHEN bc.user_id IS NULL THEN NULL WHEN bc.is_blocked THEN 'blocked' WHEN bc.is_enabled THEN 'on' ELSE 'off' END AS bot
               FROM users u
          LEFT JOIN bot_channels bc ON bc.user_id = u.id
          LEFT JOIN LATERAL (
                SELECT count(*) FILTER (WHERE k.cosmetic_code_id IS NULL) AS keys,
                       count(*) FILTER (WHERE k.cosmetic_code_id IS NULL AND k.origin = 'own') AS typed,
                       count(*) FILTER (WHERE k.cosmetic_code_id IS NULL AND k.origin IN ('transfer', 'prize')) AS streamers,
                       count(*) FILTER (WHERE k.cosmetic_code_id IS NULL AND k.origin = 'streamorg') AS streamorg,
                       count(*) FILTER (WHERE k.cosmetic_code_id IS NOT NULL) AS looks,
                       (SELECT json_object_agg(x.status, x.n) FROM (SELECT status, count(*) AS n FROM game_keys
                                 WHERE user_id = u.id AND cosmetic_code_id IS NULL AND status <> 'transferred' GROUP BY status ORDER BY 2 DESC) x) AS statuses
                  FROM game_keys k WHERE k.user_id = u.id AND k.status <> 'transferred'
          ) kk ON true
              WHERE u.signup_status IS NULL"
        )->fetchAll();

        $nets = self::networksByUser();
        $near = self::nearByUser(self::networksByUser(false));
        $out  = [];

        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $out[$id] = [
                'contents'  => (int) $r['contents'],
                'keys'      => (int) $r['keys'],
                'key_from'  => ['typed' => (int) $r['typed'], 'streamers' => (int) $r['streamers'], 'streamorg' => (int) $r['streamorg']],
                'looks'     => (int) $r['looks'],
                'statuses'  => json_decode((string) ($r['statuses'] ?? '{}'), true) ?: [],
                'giveaways' => (int) $r['giveaways'],
                'bot'       => $r['bot'],
                'networks'  => count($nets[$id] ?? []),
                'near'      => count($near[$id] ?? []),
            ];
        }

        return $out;
    }

    /**
     * Groups of accounts that used the same networks, each the accounts
     * (and viewer profiles that confirmed an e-mail from there) linked by
     * any shared network, with the networks and when they were used.
     * Administrators (and their viewer profiles) are left out. Biggest
     * groups first.
     *
     * @return list<array{users:list<array{id:int, username:string, handle:string}>, viewers:list<array{id:int, login:string}>, networks:list<array{network:string, users:int, viewers:int, last:string}>}>
     */
    public static function groups(): array
    {
        $pdo      = Database::connection();
        $sessions = array_filter(self::sessionRows($pdo, null), static fn (array $s): bool => !$s['is_admin']);
        $viewers  = self::viewerTokenRows($pdo);
        $byNet    = [];

        foreach ($sessions as $s) {
            $byNet[$s['network']]['users'][(int) $s['user_id']] = true;
            $byNet[$s['network']]['last'] = max($byNet[$s['network']]['last'] ?? '', (string) $s['last']);
        }

        foreach ($viewers as $v) {
            $byNet[$v['network']]['viewers'][(int) $v['viewer_id']] = true;
            $byNet[$v['network']]['last'] = max($byNet[$v['network']]['last'] ?? '', (string) $v['created_at']);
        }

        $byNet = array_filter($byNet, static fn (array $n): bool => count($n['users'] ?? []) + count($n['viewers'] ?? []) > 1 && ($n['users'] ?? []) !== []);

        $parent = [];
        $find   = static function (string $x) use (&$parent, &$find): string {
            $parent[$x] ??= $x;

            return $parent[$x] === $x ? $x : ($parent[$x] = $find($parent[$x]));
        };

        foreach ($byNet as $net => $n) {
            $members = [...array_map(static fn (int $id): string => 'u' . $id, array_keys($n['users'] ?? [])), ...array_map(static fn (int $id): string => 'v' . $id, array_keys($n['viewers'] ?? []))];

            foreach ($members as $m) {
                $parent[$find($m)] = $find($members[0]);
            }
        }

        $clusters = [];

        foreach ($byNet as $net => $n) {
            $root = $find('u' . array_key_first($n['users']));
            $clusters[$root]['networks'][] = ['network' => (string) $net, 'users' => count($n['users'] ?? []), 'viewers' => count($n['viewers'] ?? []), 'last' => (string) $n['last']];

            foreach (array_keys($n['users'] ?? []) as $id) {
                $clusters[$root]['users'][$id] = true;
            }

            foreach (array_keys($n['viewers'] ?? []) as $id) {
                $clusters[$root]['viewers'][$id] = true;
            }
        }

        $names   = self::userNames($pdo);
        $logins  = self::viewerLogins($pdo, array_merge([], ...array_map(static fn (array $c): array => array_keys($c['viewers'] ?? []), array_values($clusters))));
        $result  = [];

        foreach ($clusters as $c) {
            usort($c['networks'], static fn (array $a, array $b): int => strcmp($b['last'], $a['last']));
            $result[] = [
                'users'    => array_values(array_map(static fn (int $id): array => ['id' => $id] + ($names[$id] ?? ['username' => '#' . $id, 'handle' => '']), array_keys($c['users'] ?? []))),
                'viewers'  => array_values(array_map(static fn (int $id): array => ['id' => $id, 'login' => $logins[$id] ?? '#' . $id], array_keys($c['viewers'] ?? []))),
                'networks' => $c['networks'],
            ];
        }

        usort($result, static fn (array $a, array $b): int => (count($b['users']) + count($b['viewers'])) <=> (count($a['users']) + count($a['viewers'])));

        return $result;
    }

    /**
     * Everything about one account, or null when there is none.
     *
     * @return array<string, mixed>|null
     */
    public static function profile(int $userId): ?array
    {
        $pdo  = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT u.id, u.username, u.display_name, u.email, u.email_verified_at, u.role, u.locale, u.timezone, u.is_active,
                    u.vault_mode, u.created_at, u.last_login_at, u.avatar_path, u.avatar_updated_at, u.twitch_signin,
                    ' . KeyTransfers::handleSql('u') . ' AS handle, tc.twitch_user_id, tc.twitch_login, tc.connected_at AS twitch_since,
                    bc.is_enabled AS bot_enabled, bc.is_blocked AS bot_blocked, bc.access AS bot_access, bc.joined_at AS bot_joined,
                    bc.last_error AS bot_error, bc.created_at AS bot_added
               FROM users u
          LEFT JOIN twitch_connections tc ON tc.user_id = u.id
          LEFT JOIN bot_channels bc ON bc.user_id = u.id
              WHERE u.id = ?'
        );
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if ($user === false) {
            return null;
        }

        return [
            'user'    => $user,
            'access'  => self::access($pdo, $userId),
            'bot'     => self::bot($pdo, $userId),
            'content' => self::content($pdo, $userId),
            'vault'   => self::vault($pdo, $userId),
            'chat'    => self::chat($pdo, $userId, $user['twitch_user_id'] !== null ? (string) $user['twitch_user_id'] : null),
        ];
    }

    /**
     * Sign-ins and networks: each network with its addresses, sessions,
     * browsers and the other accounts and viewer profiles seen there
     * (never administrators; an administrator is compared with nobody);
     * and every session.
     */
    private static function access(PDO $pdo, int $userId): array
    {
        $mine     = self::sessionRows($pdo, $userId, true);
        $compare  = $mine === [] || !$mine[0]['is_admin'];
        $everyone = $compare ? array_filter(self::sessionRows($pdo, null), static fn (array $s): bool => !$s['is_admin']) : [];
        $viewers  = $compare ? self::viewerTokenRows($pdo) : [];
        $names    = self::userNames($pdo);
        $networks = [];

        foreach ($mine as $s) {
            $net = $s['network'];
            $networks[$net] ??= ['network' => $net, 'private' => $s['private'], 'ips' => [], 'sessions' => 0, 'agents' => [], 'first' => $s['created_at'], 'last' => $s['last'], 'others' => [], 'viewers' => []];
            $networks[$net]['ips'][(string) $s['ip']] = true;
            $networks[$net]['sessions']++;
            $networks[$net]['agents'][self::agent($s['user_agent'])] = true;
            $networks[$net]['first'] = min($networks[$net]['first'], $s['created_at']);
            $networks[$net]['last']  = max($networks[$net]['last'], $s['last']);
        }

        foreach ($everyone as $s) {
            if ((int) $s['user_id'] !== $userId && isset($networks[$s['network']])) {
                $other = &$networks[$s['network']]['others'][(int) $s['user_id']];
                $other ??= ['id' => (int) $s['user_id'], 'sessions' => 0, 'last' => '', 'same_agent' => false] + ($names[(int) $s['user_id']] ?? ['username' => '#' . $s['user_id'], 'handle' => '']);
                $other['sessions']++;
                $other['last'] = max($other['last'], (string) $s['last']);
                $other['same_agent'] = $other['same_agent'] || isset($networks[$s['network']]['agents'][self::agent($s['user_agent'])]);
                unset($other);
            }
        }

        $logins = self::viewerLogins($pdo, array_map(static fn (array $v): int => (int) $v['viewer_id'], $viewers));

        foreach ($viewers as $v) {
            if (isset($networks[$v['network']]) && (int) ($v['user_id'] ?? 0) !== $userId) {
                $networks[$v['network']]['viewers'][(int) $v['viewer_id']] = ['id' => (int) $v['viewer_id'], 'login' => $logins[(int) $v['viewer_id']] ?? '#' . $v['viewer_id'], 'at' => (string) $v['created_at']];
            }
        }

        $networks = array_values(array_map(static function (array $n): array {
            $n['ips']     = array_keys($n['ips']);
            $n['agents']  = array_keys($n['agents']);
            $n['others']  = array_values($n['others']);
            $n['viewers'] = array_values($n['viewers']);

            return $n;
        }, $networks));
        usort($networks, static fn (array $a, array $b): int => strcmp((string) $b['last'], (string) $a['last']));

        $near = [];

        foreach ($networks as $n) {
            foreach ($n['others'] as $o) {
                $near[$o['id']] ??= $o + ['networks' => 0];
                $near[$o['id']]['networks']++;
            }
        }

        $stmt = $pdo->prepare('SELECT ip, user_agent, created_at, last_seen_at, revoked_at, revoked_reason FROM user_sessions WHERE user_id = ? ORDER BY created_at DESC');
        $stmt->execute([$userId]);
        $sessions = $stmt->fetchAll();

        return [
            'networks' => $networks,
            'near'     => array_values($near),
            'sessions' => array_map(static fn (array $s): array => $s + ['agent' => self::agent($s['user_agent'])], $sessions),
            'active'   => count(array_filter($sessions, static fn (array $s): bool => $s['revoked_at'] === null)),
        ];
    }

    /** The chat bot: its setup and what it did in the last two weeks. */
    private static function bot(PDO $pdo, int $userId): array
    {
        $one = static function (string $sql) use ($pdo, $userId): array {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$userId]);

            return $stmt->fetch() ?: [];
        };

        $setup = $one(
            'WITH me AS (SELECT CAST(? AS bigint) AS id)
             SELECT (SELECT count(*) FROM bot_commands WHERE user_id = me.id AND is_enabled) AS commands_on,
                    (SELECT count(*) FROM bot_commands WHERE user_id = me.id AND NOT is_enabled) AS commands_off,
                    (SELECT count(*) FROM bot_custom_commands WHERE user_id = me.id) AS custom,
                    (SELECT count(*) FROM bot_custom_commands WHERE user_id = me.id AND is_enabled) AS custom_on,
                    (SELECT count(*) FROM bot_timers WHERE user_id = me.id) AS timers,
                    (SELECT count(*) FROM bot_timers WHERE user_id = me.id AND is_enabled) AS timers_on,
                    (SELECT is_enabled FROM bot_auto_shoutouts WHERE user_id = me.id) AS shoutouts_on,
                    (SELECT count(*) FROM bot_auto_shoutout_log WHERE user_id = me.id AND source IN (\'auto\', \'raid\')) AS shoutouts_given
               FROM me'
        );

        $stmt = $pdo->prepare('SELECT at, level, message FROM bot_log WHERE user_id = ? ORDER BY at DESC, id DESC');
        $stmt->execute([$userId]);
        $log = $stmt->fetchAll();

        $answers = [];
        $levels  = [];

        foreach ($log as $line) {
            $levels[(string) $line['level']] = ($levels[(string) $line['level']] ?? 0) + 1;

            if (preg_match('/^Answered (!\S+|a shoutout|a watch streak)/', (string) $line['message'], $m)) {
                $key = str_starts_with($m[1], '!') ? strtolower($m[1]) : ($m[1] === 'a shoutout' ? 'shoutout' : 'streak');
                $answers[$key] = ($answers[$key] ?? 0) + 1;
            }
        }

        arsort($answers);

        $stmt = $pdo->prepare('SELECT code, trigger, is_enabled, permission FROM bot_commands WHERE user_id = ? ORDER BY code');
        $stmt->execute([$userId]);
        $commands = $stmt->fetchAll();

        $stmt = $pdo->prepare('SELECT trigger, is_enabled, permission FROM bot_custom_commands WHERE user_id = ? ORDER BY trigger');
        $stmt->execute([$userId]);

        return [
            'setup'    => $setup,
            'answers'  => $answers,
            'levels'   => $levels,
            'lines'    => count($log),
            'log'      => array_slice($log, 0, self::LOG_LIMIT),
            'commands' => $commands,
            'custom'   => $stmt->fetchAll(),
        ];
    }

    /** Content: by status, by month (last 12) and the latest ones. */
    private static function content(PDO $pdo, int $userId): array
    {
        $stmt = $pdo->prepare('SELECT status, count(*) AS n FROM streams WHERE user_id = ? GROUP BY status ORDER BY n DESC');
        $stmt->execute([$userId]);
        $byStatus = array_column($stmt->fetchAll(), 'n', 'status');

        $stmt = $pdo->prepare(
            "SELECT to_char(date_trunc('month', coalesce(scheduled_start, created_at)), 'YYYY-MM') AS month, count(*) AS n
               FROM streams WHERE user_id = ? AND coalesce(scheduled_start, created_at) > now() - interval '12 months'
           GROUP BY 1 ORDER BY 1"
        );
        $stmt->execute([$userId]);
        $byMonth = array_column($stmt->fetchAll(), 'n', 'month');

        $stmt = $pdo->prepare(
            "SELECT s.id, s.title, s.status, s.scheduled_start, s.created_at, s.twitch_pushed_at,
                    (SELECT string_agg(g.title, ', ' ORDER BY g.title) FROM stream_games sg JOIN games g ON g.id = sg.game_id WHERE sg.stream_id = s.id) AS games
               FROM streams s WHERE s.user_id = ?
           ORDER BY coalesce(s.scheduled_start, s.created_at) DESC LIMIT 25"
        );
        $stmt->execute([$userId]);
        $latest = $stmt->fetchAll();

        $stmt = $pdo->prepare('SELECT count(*) FILTER (WHERE twitch_pushed_at IS NOT NULL) AS pushed, count(*) FILTER (WHERE collab_id IS NOT NULL OR collab_session_id IS NOT NULL) AS collabs, min(created_at) AS first, max(created_at) AS last FROM streams WHERE user_id = ?');
        $stmt->execute([$userId]);

        return ['by_status' => $byStatus, 'by_month' => $byMonth, 'latest' => $latest, 'total' => array_sum($byStatus)] + $stmt->fetch();
    }

    /** The vault: keys by status, source and type; transfers; giveaways and gifts. */
    private static function vault(PDO $pdo, int $userId): array
    {
        $group = static function (string $sql) use ($pdo, $userId): array {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$userId]);

            return array_column($stmt->fetchAll(), 'n', 'k');
        };

        $stmt = $pdo->prepare(
            "SELECT count(*) FILTER (WHERE status <> 'transferred' AND cosmetic_code_id IS NULL) AS keys,
                    count(DISTINCT game_id) FILTER (WHERE status <> 'transferred' AND cosmetic_code_id IS NULL) AS games,
                    count(*) FILTER (WHERE origin = 'transfer' AND cosmetic_code_id IS NULL) AS received,
                    count(*) FILTER (WHERE origin = 'prize' AND cosmetic_code_id IS NULL) AS from_prizes,
                    count(*) FILTER (WHERE NOT code_seen AND status <> 'transferred' AND cosmetic_code_id IS NULL) AS sealed,
                    min(created_at) AS first, max(created_at) AS last
               FROM game_keys WHERE user_id = ?"
        );
        $stmt->execute([$userId]);
        $totals = $stmt->fetch();

        $stmt = $pdo->prepare(
            "SELECT count(*) FILTER (WHERE from_user_id = ?) AS sent, count(*) FILTER (WHERE to_user_id = ?) AS got,
                    count(*) FILTER (WHERE from_user_id = ? AND status = 'accepted') AS sent_ok
               FROM key_transfers WHERE from_user_id = ? OR to_user_id = ?"
        );
        $stmt->execute([$userId, $userId, $userId, $userId, $userId]);
        $transfers = $stmt->fetch();

        $stmt = $pdo->prepare(
            "SELECT count(*) FILTER (WHERE NOT g.is_direct) AS giveaways, count(*) FILTER (WHERE g.is_direct) AS gifts,
                    (SELECT count(*) FROM giveaway_winners w JOIN giveaways x ON x.id = w.giveaway_id WHERE x.user_id = ? AND w.removed_at IS NULL) AS winners,
                    (SELECT count(*) FROM giveaway_winners w JOIN giveaways x ON x.id = w.giveaway_id WHERE x.user_id = ? AND w.claimed_at IS NOT NULL) AS claimed,
                    (SELECT count(*) FROM giveaway_entries e JOIN giveaways x ON x.id = e.giveaway_id WHERE x.user_id = ?) AS entries
               FROM giveaways g WHERE g.user_id = ?"
        );
        $stmt->execute([$userId, $userId, $userId, $userId]);

        return [
            'totals'    => $totals,
            'transfers' => $transfers,
            'giveaways' => $stmt->fetch(),
            'by_origin' => $group("SELECT CASE origin WHEN 'own' THEN 'typed' WHEN 'transfer' THEN 'streamers' WHEN 'prize' THEN 'prizes' ELSE 'streamorg' END AS k, count(*) AS n
                                     FROM game_keys WHERE user_id = ? AND status <> 'transferred' AND cosmetic_code_id IS NULL GROUP BY 1 ORDER BY n DESC"),
            'by_status' => $group("SELECT status AS k, count(*) AS n FROM game_keys WHERE user_id = ? AND cosmetic_code_id IS NULL GROUP BY status ORDER BY n DESC"),
            'looks'     => $group("SELECT status AS k, count(*) AS n FROM game_keys WHERE user_id = ? AND cosmetic_code_id IS NOT NULL GROUP BY status ORDER BY n DESC"),
            'by_source' => $group("SELECT kp.code AS k, count(*) AS n FROM game_keys k JOIN key_platforms kp ON kp.id = k.key_platform_id WHERE k.user_id = ? AND k.status <> 'transferred' AND k.cosmetic_code_id IS NULL GROUP BY kp.code ORDER BY n DESC"),
            'by_type'   => $group("SELECT key_type AS k, count(*) AS n FROM game_keys WHERE user_id = ? AND status <> 'transferred' AND cosmetic_code_id IS NULL GROUP BY key_type ORDER BY n DESC"),
            'by_platform' => $group("SELECT gp.code AS k, count(*) AS n FROM game_keys k JOIN game_platforms gp ON gp.id = k.game_platform_id WHERE k.user_id = ? AND k.status <> 'transferred' AND k.cosmetic_code_id IS NULL GROUP BY gp.code ORDER BY n DESC"),
        ];
    }

    /**
     * Chat: their own channel's lives and chat (as a streamer), and the
     * channels whose chats their Twitch account took part in (as a viewer),
     * over the bot's 12 months.
     */
    private static function chat(PDO $pdo, int $userId, ?string $twitchId): array
    {
        $stmt = $pdo->prepare(
            "SELECT (SELECT count(*) FROM twitch_broadcasts b WHERE b.user_id = ?) AS lives,
                    (SELECT coalesce(sum(extract(epoch FROM coalesce(b.ended_at, b.last_seen_at) - b.started_at)), 0) / 3600 FROM twitch_broadcasts b WHERE b.user_id = ?) AS hours,
                    (SELECT max(b.started_at) FROM twitch_broadcasts b WHERE b.user_id = ?) AS last_live,
                    (SELECT count(DISTINCT s.viewer_id) FROM chat_viewer_stats s WHERE s.user_id = ?) AS chatters,
                    (SELECT coalesce(sum(s.messages), 0) FROM chat_viewer_stats s WHERE s.user_id = ?) AS messages"
        );
        $stmt->execute([$userId, $userId, $userId, $userId, $userId]);
        $own = $stmt->fetch();

        $elsewhere = [];

        if ($twitchId !== null) {
            $stmt = $pdo->prepare(
                'SELECT s.user_id, ' . KeyTransfers::handleSql('u') . ' AS channel, count(DISTINCT s.broadcast_id) AS lives,
                        sum(s.messages) AS messages, sum(s.watch_seconds) / 3600.0 AS hours, min(s.first_seen_at) AS first, max(s.last_seen_at) AS last
                   FROM chat_viewer_stats s JOIN users u ON u.id = s.user_id
                  WHERE s.viewer_id = ? AND s.user_id <> ?
               GROUP BY s.user_id, u.id ORDER BY hours DESC'
            );
            $stmt->execute([$twitchId, $userId]);
            $elsewhere = $stmt->fetchAll();
        }

        return ['own' => $own, 'elsewhere' => $elsewhere, 'twitch_id' => $twitchId];
    }

    /**
     * Sessions with their network, for one account or everyone. Private and
     * reserved addresses are left out, unless $keepPrivate, where each is
     * its own network marked private (listed, never compared).
     *
     * @return list<array{user_id:int, is_admin:bool, ip:string, network:string, private:bool, user_agent:?string, created_at:string, last:string, revoked_at:?string}>
     */
    private static function sessionRows(PDO $pdo, ?int $userId, bool $keepPrivate = false): array
    {
        $stmt = $pdo->prepare(
            "SELECT s.user_id, u.role = 'admin' AS is_admin, s.ip, s.user_agent, s.created_at, coalesce(s.last_seen_at, s.created_at) AS last, s.revoked_at
               FROM user_sessions s JOIN users u ON u.id = s.user_id
              WHERE coalesce(s.ip, '') <> '' AND (CAST(? AS bigint) IS NULL OR s.user_id = CAST(? AS bigint))"
        );
        $stmt->execute([$userId, $userId]);
        $rows = [];

        foreach ($stmt->fetchAll() as $r) {
            $net = self::network((string) $r['ip']);

            if ($net !== null) {
                $rows[] = $r + ['network' => $net, 'private' => false];
            } elseif ($keepPrivate) {
                $rows[] = $r + ['network' => (string) $r['ip'], 'private' => true];
            }
        }

        return $rows;
    }

    /** @return list<array{viewer_id:int, user_id:?int, network:string, created_at:string}> */
    private static function viewerTokenRows(PDO $pdo): array
    {
        $rows = [];

        foreach ($pdo->query("SELECT t.viewer_id, v.user_id, host(t.ip) AS ip, t.created_at
               FROM viewer_email_tokens t JOIN viewers v ON v.id = t.viewer_id
              WHERE t.ip IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM users a LEFT JOIN twitch_connections tc ON tc.user_id = a.id
                                 WHERE a.role = 'admin' AND (a.id = v.user_id OR tc.twitch_user_id = v.twitch_user_id))")->fetchAll() as $r) {
            $net = self::network((string) $r['ip']);

            if ($net !== null) {
                $rows[] = $r + ['network' => $net];
            }
        }

        return $rows;
    }

    /** @return array<int, list<string>> networks per user id, administrators left out unless $admins */
    private static function networksByUser(bool $admins = true): array
    {
        $out = [];

        foreach (self::sessionRows(Database::connection(), null) as $s) {
            if (!$admins && $s['is_admin']) {
                continue;
            }

            $out[(int) $s['user_id']][$s['network']] = $s['network'];
        }

        return array_map('array_values', $out);
    }

    /**
     * @param array<int, list<string>> $nets
     * @return array<int, array<int, true>> the other accounts sharing a network, per user id
     */
    private static function nearByUser(array $nets): array
    {
        $byNet = [];

        foreach ($nets as $id => $list) {
            foreach ($list as $net) {
                $byNet[$net][$id] = true;
            }
        }

        $near = [];

        foreach ($byNet as $ids) {
            if (count($ids) < 2) {
                continue;
            }

            foreach (array_keys($ids) as $a) {
                foreach (array_keys($ids) as $b) {
                    if ($a !== $b) {
                        $near[$a][$b] = true;
                    }
                }
            }
        }

        return $near;
    }

    /** @return array<int, array{username:string, handle:string}> */
    private static function userNames(PDO $pdo): array
    {
        $out = [];

        foreach ($pdo->query('SELECT u.id, u.username, ' . KeyTransfers::handleSql('u') . ' AS handle FROM users u')->fetchAll() as $r) {
            $out[(int) $r['id']] = ['username' => (string) $r['username'], 'handle' => (string) $r['handle']];
        }

        return $out;
    }

    /**
     * @param list<int> $ids
     * @return array<int, string> Twitch login per viewer id
     */
    private static function viewerLogins(PDO $pdo, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $stmt = $pdo->prepare('SELECT id, twitch_login FROM viewers WHERE id = ANY(CAST(? AS bigint[]))');
        $stmt->execute(['{' . implode(',', array_unique(array_map('intval', $ids))) . '}']);

        return array_column($stmt->fetchAll(), 'twitch_login', 'id');
    }
}
