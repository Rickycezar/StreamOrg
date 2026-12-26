<?php
declare(strict_types=1);

/**
 * The numbers behind Administration → Usage: how streamers and viewers use
 * StreamOrg over a period (planning, the chat bot, the vault, giveaways,
 * the game, and access), each with series per day (per week past 90 days)
 * for the charts, totals against the period before, splits, and the
 * accounts behind them for going down to detail.
 *
 * Most of it comes from what StreamOrg already keeps, so it reaches back as
 * far as the data does. Page views and the games' requests come from
 * UsageLog and start with it; the bot's own log lasts 14 days, so its
 * daily totals are kept in usage_counters (rollupBot()).
 *
 * Administrators' accounts (and what they own) are left out unless
 * $admins is true.
 */
final class UsageStats
{
    /** Periods offered, in days. */
    public const PERIODS = [7, 30, 90, 180, 365];

    /** Rows in the "top" lists. */
    private const TOP = 15;

    /** Bot log lines grouped into what the bot did. */
    public const BOT_KINDS = ['shoutout', 'streak', 'command', 'timer', 'clip', 'problem', 'other'];

    public readonly int $days;
    public readonly bool $admins;
    public readonly string $unit;
    private string $from;
    private string $before;
    private string $until;
    /** @var list<string> */
    private array $labels;

    public function __construct(int $days, bool $admins)
    {
        $this->days   = in_array($days, self::PERIODS, true) ? $days : 30;
        $this->admins = $admins;
        $this->unit   = $this->days > 90 ? 'week' : 'day';

        $today = new DateTimeImmutable('today');
        $start = $today->modify('-' . ($this->days - 1) . ' days');

        if ($this->unit === 'week') {
            $start = $start->modify('monday this week');
        }

        $this->from   = $start->format('Y-m-d');
        $this->until  = $today->modify('+1 day')->format('Y-m-d');
        $this->before = $start->modify('-' . ($today->diff($start)->days + 1) . ' days')->format('Y-m-d');

        $this->labels = [];

        for ($d = $start; $d <= $today; $d = $d->modify($this->unit === 'week' ? '+7 days' : '+1 day')) {
            $this->labels[] = $d->format('Y-m-d');
        }
    }

    /** @return list<string> the first day of each bucket */
    public function labels(): array
    {
        return $this->labels;
    }

    /** The first day of the period. */
    public function from(): string
    {
        return $this->from;
    }

    /** The first day of the period before, which the changes compare with. */
    public function before(): string
    {
        return $this->before;
    }

    /** Days per bucket. */
    public function span(): int
    {
        return $this->unit === 'week' ? 7 : 1;
    }

    /**
     * " AND <column> is not an administrator's", or nothing when
     * administrators count.
     */
    public function notAdmin(string $column): string
    {
        return $this->admins ? '' : " AND NOT EXISTS (SELECT 1 FROM users ua WHERE ua.id = $column AND ua.role = 'admin')";
    }

    /** The same for a viewer profile: viewers that are an administrator's own profile are left out. */
    public function notAdminViewer(string $column): string
    {
        return $this->admins ? '' : " AND NOT EXISTS (SELECT 1 FROM viewers va JOIN users ua ON ua.id = va.user_id WHERE va.id = $column AND ua.role = 'admin')";
    }

    /** Streamers active in the last $days days (today included), as the usage screens count them. */
    public function activeSince(int $days): int
    {
        $from = (new DateTimeImmutable('today'))->modify('-' . max(0, $days - 1) . ' days')->format('Y-m-d');

        return (int) $this->value('SELECT count(DISTINCT user_id) FROM (' . $this->actsSql() . ') a WHERE d >= :a', ['a' => $from, 'b' => $this->until]);
    }

    /** Everything on the overview: people, activity and which parts they use. */
    public function overview(): array
    {
        $acts = $this->actsSql();

        $active = $this->pair("SELECT count(DISTINCT user_id) FROM ($acts) a WHERE d >= :a AND d < :b");
        $people = $this->pair('SELECT count(*) FROM users u WHERE u.created_at >= :a AND u.created_at < :b' . $this->notAdmin('u.id'));
        $viewer = $this->pair('SELECT count(*) FROM viewers v WHERE v.user_id IS NULL AND v.created_at >= :a AND v.created_at < :b');
        $views  = $this->pair('SELECT coalesce(sum(hits), 0) FROM usage_days x WHERE x.day >= :a AND x.day < :b' . $this->usageFilter());

        $totals = $this->row(
            "SELECT (SELECT count(*) FROM users u WHERE u.is_active" . $this->notAdmin('u.id') . ") AS accounts,
                    (SELECT count(*) FROM viewers v WHERE v.user_id IS NULL) AS viewers,
                    (SELECT count(DISTINCT user_id) FROM ($acts) a WHERE d >= current_date - 6) AS active_week,
                    (SELECT count(DISTINCT user_id) FROM ($acts) a WHERE d = current_date) AS active_today,
                    (SELECT min(day) FROM usage_days) AS log_since",
            ['a' => (new DateTimeImmutable('today'))->modify('-6 days')->format('Y-m-d'), 'b' => $this->until]
        );

        return [
            'totals'  => $totals,
            'kpis'    => compact('active', 'people', 'viewer', 'views'),
            'series'  => [
                'active'  => $this->series("SELECT date_trunc(:unit, d)::date AS b, count(DISTINCT user_id) AS v FROM ($acts) a WHERE d >= :a AND d < :b GROUP BY 1"),
                'people'  => $this->series('SELECT date_trunc(:unit, u.created_at)::date AS b, count(*) AS v FROM users u WHERE u.created_at >= :a AND u.created_at < :b' . $this->notAdmin('u.id') . ' GROUP BY 1'),
                'viewers' => $this->series('SELECT date_trunc(:unit, v.created_at)::date AS b, count(*) AS v FROM viewers v WHERE v.user_id IS NULL AND v.created_at >= :a AND v.created_at < :b GROUP BY 1'),
                'views'   => $this->series('SELECT date_trunc(:unit, x.day)::date AS b, sum(hits) AS v FROM usage_days x WHERE x.day >= :a AND x.day < :b' . $this->usageFilter() . ' GROUP BY 1'),
            ],
            'adoption' => $this->adoption(),
            'top'      => $this->rows(
                "SELECT u.id, coalesce(nullif(u.display_name, ''), u.username) AS name, u.role, count(DISTINCT a.d) AS days, max(a.d) AS last
                   FROM ($acts) a JOIN users u ON u.id = a.user_id
                  WHERE a.d >= :a AND a.d < :b
                  GROUP BY u.id ORDER BY days DESC, last DESC LIMIT " . self::TOP
            ),
        ];
    }

    /**
     * A few headline numbers with their series, for the Administration
     * overview: one per tab, each with the period before.
     *
     * @return array<string, array{pair:array{0:float, 1:float}, series:list<int|float>}>
     */
    public function summary(): array
    {
        $acts = $this->actsSql();
        $bot  = $this->botKindsSql();

        $items = [
            'active'    => ["SELECT count(DISTINCT user_id) FROM ($acts) a WHERE d >= :a AND d < :b",
                            "SELECT date_trunc(:unit, d)::date AS b, count(DISTINCT user_id) AS v FROM ($acts) a WHERE d >= :a AND d < :b GROUP BY 1"],
            'created'   => ['SELECT count(*) FROM streams s WHERE s.created_at >= :a AND s.created_at < :b' . $this->notAdmin('s.user_id'),
                            'SELECT date_trunc(:unit, s.created_at)::date AS b, count(*) AS v FROM streams s WHERE s.created_at >= :a AND s.created_at < :b' . $this->notAdmin('s.user_id') . ' GROUP BY 1'],
            'actions'   => ["SELECT coalesce(sum(n), 0) FROM ($bot) k WHERE k.d >= :a AND k.d < :b AND k.kind <> 'problem'",
                            "SELECT date_trunc(:unit, k.d)::date AS b, sum(k.n) AS v FROM ($bot) k WHERE k.d >= :a AND k.d < :b AND k.kind <> 'problem' GROUP BY 1"],
            'added'     => ['SELECT count(*) FROM game_keys k WHERE NOT k.is_placeholder AND k.created_at >= :a AND k.created_at < :b' . $this->notAdmin('k.user_id'),
                            'SELECT date_trunc(:unit, k.created_at)::date AS b, count(*) AS v FROM game_keys k WHERE NOT k.is_placeholder AND k.created_at >= :a AND k.created_at < :b' . $this->notAdmin('k.user_id') . ' GROUP BY 1'],
            'g_created' => ['SELECT count(*) FROM giveaways g WHERE g.created_at >= :a AND g.created_at < :b' . $this->notAdmin('g.user_id'),
                            'SELECT date_trunc(:unit, g.created_at)::date AS b, count(*) AS v FROM giveaways g WHERE g.created_at >= :a AND g.created_at < :b' . $this->notAdmin('g.user_id') . ' GROUP BY 1'],
            'draws'     => ['SELECT count(*) FROM giveaway_game_draws d JOIN giveaways g ON g.id = d.giveaway_id WHERE d.created_at >= :a AND d.created_at < :b' . $this->notAdmin('g.user_id'),
                            'SELECT date_trunc(:unit, d.created_at)::date AS b, count(*) AS v FROM giveaway_game_draws d JOIN giveaways g ON g.id = d.giveaway_id WHERE d.created_at >= :a AND d.created_at < :b' . $this->notAdmin('g.user_id') . ' GROUP BY 1'],
            'views'     => ['SELECT coalesce(sum(hits), 0) FROM usage_days x WHERE x.day >= :a AND x.day < :b' . $this->usageFilter(),
                            'SELECT date_trunc(:unit, x.day)::date AS b, sum(hits) AS v FROM usage_days x WHERE x.day >= :a AND x.day < :b' . $this->usageFilter() . ' GROUP BY 1'],
        ];

        $out = [];

        foreach ($items as $key => [$total, $series]) {
            $out[$key] = ['pair' => $this->pair($total), 'series' => $this->series($series)];
        }

        return $out;
    }

    /**
     * For each part of StreamOrg, how many streamers used it in the period
     * and how many ever did.
     *
     * @return list<array{key:string, period:int, ever:int}>
     */
    public function adoption(): array
    {
        $parts = [
            'planning'  => ['streams', 'created_at', 'user_id', ''],
            'lives'     => ['planned_streams', 'created_at', 'user_id', ' AND NOT t.auto'],
            'vault'     => ['game_keys', 'created_at', 'user_id', ' AND NOT t.is_placeholder'],
            'giveaways' => ['giveaways', 'created_at', 'user_id', ''],
            'bot'       => ['bot_log', 'at', 'user_id', ''],
            'overlays'  => ['overlays', 'updated_at', 'user_id', ''],
            'collabs'   => ['collabs', 'created_at', 'user_id', ''],
        ];

        $out = [];

        foreach ($parts as $key => [$table, $at, $owner, $where]) {
            $r = $this->row(
                "SELECT count(DISTINCT t.$owner) FILTER (WHERE t.$at >= :a AND t.$at < :b) AS period, count(DISTINCT t.$owner) AS ever
                   FROM $table t WHERE t.$owner IS NOT NULL$where" . $this->notAdmin("t.$owner")
            );
            $out[] = ['key' => $key, 'period' => (int) $r['period'], 'ever' => (int) $r['ever']];
        }

        $r = $this->row(
            "SELECT count(DISTINCT g.user_id) FILTER (WHERE d.created_at >= :a AND d.created_at < :b) AS period, count(DISTINCT g.user_id) AS ever
               FROM giveaway_game_draws d JOIN giveaways g ON g.id = d.giveaway_id WHERE true" . $this->notAdmin('g.user_id')
        );
        $out[] = ['key' => 'game', 'period' => (int) $r['period'], 'ever' => (int) $r['ever']];

        return $out;
    }

    /** Contents and lives: what is planned, what happened, and how close the plan was. */
    public function planning(): array
    {
        $own = $this->notAdmin('s.user_id');

        $kpis = [
            'created'   => $this->pair("SELECT count(*) FROM streams s WHERE s.created_at >= :a AND s.created_at < :b$own"),
            'done'      => $this->pair("SELECT count(*) FROM streams s WHERE s.status = 'done' AND coalesce(s.actual_start, s.scheduled_start) >= :a AND coalesce(s.actual_start, s.scheduled_start) < :b$own"),
            'cancelled' => $this->pair("SELECT count(*) FROM streams s WHERE s.status = 'cancelled' AND s.updated_at >= :a AND s.updated_at < :b$own"),
            'lives'     => $this->pair("SELECT count(*) FROM planned_streams s WHERE NOT s.auto AND s.created_at >= :a AND s.created_at < :b$own"),
            'pushed'    => $this->pair("SELECT count(*) FROM streams s WHERE s.twitch_pushed_at >= :a AND s.twitch_pushed_at < :b$own"),
            'planners'  => $this->pair("SELECT count(DISTINCT s.user_id) FROM streams s WHERE s.created_at >= :a AND s.created_at < :b$own"),
        ];

        $timing = $this->row(
            "SELECT count(*) FILTER (WHERE s.actual_start IS NULL) AS untracked,
                    count(*) FILTER (WHERE abs(extract(epoch FROM s.actual_start - s.scheduled_start)) <= 600) AS on_time,
                    count(*) FILTER (WHERE s.actual_start - s.scheduled_start > interval '10 minutes') AS late,
                    count(*) FILTER (WHERE s.actual_start - s.scheduled_start < interval '-10 minutes') AS early,
                    coalesce(avg(extract(epoch FROM s.actual_start - s.scheduled_start) / 60) FILTER (WHERE s.actual_start - s.scheduled_start BETWEEN interval '-6 hours' AND interval '6 hours'), 0) AS avg_delay,
                    count(*) FILTER (WHERE s.planned_minutes > 0 AND s.ended_at IS NOT NULL AND s.actual_start IS NOT NULL
                                       AND extract(epoch FROM s.ended_at - s.actual_start) / 60 BETWEEN s.planned_minutes * 0.85 AND s.planned_minutes * 1.15) AS length_ok,
                    count(*) FILTER (WHERE s.planned_minutes > 0 AND s.ended_at IS NOT NULL AND s.actual_start IS NOT NULL
                                       AND extract(epoch FROM s.ended_at - s.actual_start) / 60 > s.planned_minutes * 1.15) AS length_over,
                    count(*) FILTER (WHERE s.planned_minutes > 0 AND s.ended_at IS NOT NULL AND s.actual_start IS NOT NULL
                                       AND extract(epoch FROM s.ended_at - s.actual_start) / 60 < s.planned_minutes * 0.85) AS length_under
               FROM streams s
              WHERE s.status = 'done' AND s.scheduled_start >= :a AND s.scheduled_start < :b$own"
        );

        $lives = $this->row(
            "SELECT count(*) FILTER (WHERE NOT s.auto) AS saved, count(*) FILTER (WHERE s.auto) AS auto,
                    count(*) FILTER (WHERE coalesce(s.title, '') <> '' OR coalesce(s.title_template, '') <> '') AS titled,
                    count(*) FILTER (WHERE s.category_id IS NOT NULL OR coalesce(s.category_name, '') <> '') AS category,
                    count(*) FILTER (WHERE coalesce(array_length(s.tags, 1), 0) > 0) AS tags,
                    count(*) FILTER (WHERE coalesce(s.pin_message, '') <> '') AS pinned,
                    (SELECT count(*) FROM streams c WHERE c.scheduled_start >= :a AND c.scheduled_start < :b AND c.status <> 'cancelled'" . $this->notAdmin('c.user_id') . ") AS contents
               FROM planned_streams s WHERE s.starts_at >= :a AND s.starts_at < :b$own"
        );

        $heat = ['hours' => array_fill(0, 7, array_fill(0, 24, 0.0)), 'viewers' => array_fill(0, 7, array_fill(0, 24, 0.0)), 'max' => 0.0];

        foreach ($this->rows("SELECT extract(dow FROM s.scheduled_start)::int AS w, extract(hour FROM s.scheduled_start)::int AS h, count(*) AS n
                                FROM streams s WHERE s.status <> 'cancelled' AND s.scheduled_start >= :a AND s.scheduled_start < :b$own GROUP BY 1, 2") as $r) {
            $heat['hours'][(int) $r['w']][(int) $r['h']] = (float) $r['n'];
            $heat['max'] = max($heat['max'], (float) $r['n']);
        }

        return [
            'kpis'   => $kpis,
            'series' => [
                'created' => $this->series("SELECT date_trunc(:unit, s.created_at)::date AS b, count(*) AS v FROM streams s WHERE s.created_at >= :a AND s.created_at < :b$own GROUP BY 1"),
                'lives'   => $this->series("SELECT date_trunc(:unit, s.created_at)::date AS b, count(*) AS v FROM planned_streams s WHERE NOT s.auto AND s.created_at >= :a AND s.created_at < :b$own GROUP BY 1"),
                'status'  => $this->seriesBy("SELECT date_trunc(:unit, s.scheduled_start)::date AS b, s.status AS k, count(*) AS v FROM streams s WHERE s.scheduled_start >= :a AND s.scheduled_start < :b$own GROUP BY 1, 2", ['done', 'planned', 'cancelled']),
                'pushed'  => $this->series("SELECT date_trunc(:unit, s.twitch_pushed_at)::date AS b, count(*) AS v FROM streams s WHERE s.twitch_pushed_at >= :a AND s.twitch_pushed_at < :b$own GROUP BY 1"),
            ],
            'timing' => $timing,
            'lives'  => $lives,
            'heat'   => $heat,
            'undated' => (int) $this->value("SELECT count(*) FROM streams s WHERE s.scheduled_start IS NULL AND s.status = 'planned'$own"),
            'top'    => $this->rows(
                "SELECT u.id, coalesce(nullif(u.display_name, ''), u.username) AS name, u.role,
                        count(*) FILTER (WHERE s.created_at >= :a AND s.created_at < :b) AS created,
                        count(*) FILTER (WHERE s.status = 'done' AND s.scheduled_start >= :a AND s.scheduled_start < :b) AS done,
                        count(*) FILTER (WHERE s.twitch_pushed_at >= :a AND s.twitch_pushed_at < :b) AS pushed,
                        (SELECT count(*) FROM planned_streams p WHERE p.user_id = u.id AND NOT p.auto AND p.created_at >= :a AND p.created_at < :b) AS lives,
                        max(s.updated_at) AS last
                   FROM streams s JOIN users u ON u.id = s.user_id
                  WHERE (s.created_at >= :a OR s.scheduled_start >= :a)$own
                  GROUP BY u.id HAVING count(*) FILTER (WHERE s.created_at >= :a AND s.created_at < :b) + count(*) FILTER (WHERE s.status = 'done' AND s.scheduled_start >= :a AND s.scheduled_start < :b) > 0
                  ORDER BY created DESC, done DESC LIMIT " . self::TOP
            ),
        ];
    }

    /** The chat bot: channels, what it did, and which of its features are set up. */
    public function bot(): array
    {
        self::rollupBot();

        $own   = $this->notAdmin('b.user_id');
        $kinds = $this->botKinds();

        $setup = $this->row(
            "SELECT (SELECT count(*) FROM bot_channels b WHERE b.is_enabled AND NOT b.is_blocked$own) AS enabled,
                    (SELECT count(*) FROM bot_channels b WHERE true$own) AS joined,
                    (SELECT count(DISTINCT b.user_id) FROM bot_custom_commands b WHERE b.is_enabled$own) AS commands_users,
                    (SELECT count(*) FROM bot_custom_commands b WHERE b.is_enabled$own) AS commands,
                    (SELECT count(DISTINCT b.user_id) FROM bot_timers b WHERE b.is_enabled$own) AS timers_users,
                    (SELECT count(*) FROM bot_timers b WHERE b.is_enabled$own) AS timers,
                    (SELECT count(*) FROM bot_auto_shoutouts b WHERE b.is_enabled$own) AS auto_so,
                    (SELECT count(*) FROM bot_auto_shoutouts b WHERE b.is_enabled AND b.on_raid$own) AS raid_so,
                    (SELECT count(DISTINCT b.user_id) FROM viewer_clips b WHERE b.outcome = 'made'$own) AS clip_users"
        );

        $overlays = $this->rows(
            "SELECT b.type AS key, count(*) AS overlays, count(DISTINCT b.user_id) AS users, count(*) FILTER (WHERE b.is_enabled) AS enabled,
                    count(*) FILTER (WHERE b.last_seen_at >= :a) AS seen
               FROM overlays b WHERE true$own GROUP BY 1 ORDER BY users DESC, overlays DESC"
        );

        $perKind = array_fill_keys(self::BOT_KINDS, 0);

        foreach ($kinds['series'] as $k => $values) {
            $perKind[$k] = array_sum($values);
        }

        return [
            'kpis' => [
                'actions'  => $this->pair("SELECT coalesce(sum(n), 0) FROM ({$kinds['sql']}) k WHERE k.d >= :a AND k.d < :b AND k.kind <> 'problem'"),
                'channels' => $this->pair("SELECT count(DISTINCT k.user_id) FROM ({$kinds['sql']}) k WHERE k.d >= :a AND k.d < :b AND k.kind <> 'problem'"),
                'clips'    => $this->pair("SELECT count(*) FROM viewer_clips b WHERE b.outcome = 'made' AND b.created_at >= :a AND b.created_at < :b$own"),
                'problems' => $this->pair("SELECT coalesce(sum(n), 0) FROM ({$kinds['sql']}) k WHERE k.d >= :a AND k.d < :b AND k.kind = 'problem'"),
            ],
            'series'   => $kinds['series'],
            'perKind'  => $perKind,
            'setup'    => $setup,
            'overlays' => $overlays,
            'since'    => $this->value("SELECT least((SELECT min(day) FROM usage_counters WHERE kind LIKE 'bot:%'), (SELECT min(at)::date FROM bot_log))"),
            'top'      => $this->rows(
                "SELECT u.id, coalesce(nullif(u.display_name, ''), u.username) AS name, u.role,
                        coalesce(sum(k.n) FILTER (WHERE k.kind <> 'problem'), 0) AS actions,
                        coalesce(sum(k.n) FILTER (WHERE k.kind = 'shoutout'), 0) AS shoutout,
                        coalesce(sum(k.n) FILTER (WHERE k.kind = 'streak'), 0) AS streak,
                        coalesce(sum(k.n) FILTER (WHERE k.kind = 'command'), 0) AS command,
                        coalesce(sum(k.n) FILTER (WHERE k.kind = 'timer'), 0) AS timer,
                        coalesce(sum(k.n) FILTER (WHERE k.kind = 'problem'), 0) AS problem
                   FROM ({$kinds['sql']}) k JOIN users u ON u.id = k.user_id
                  WHERE k.d >= :a AND k.d < :b
                  GROUP BY u.id ORDER BY actions DESC LIMIT " . self::TOP
            ),
        ];
    }

    /** The vault: keys coming in and going out, reveals and transfers. */
    public function vault(): array
    {
        $own = $this->notAdmin('k.user_id');

        return [
            'kpis' => [
                'added'     => $this->pair("SELECT count(*) FROM game_keys k WHERE NOT k.is_placeholder AND k.created_at >= :a AND k.created_at < :b$own"),
                'given'     => $this->pair("SELECT count(*) FROM giveaway_prizes p JOIN giveaways g ON g.id = p.giveaway_id WHERE p.game_key_id IS NOT NULL AND p.claimed_at >= :a AND p.claimed_at < :b" . $this->notAdmin('g.user_id')),
                'reveals'   => $this->pair("SELECT count(*) FROM key_reveals k WHERE k.happened_at >= :a AND k.happened_at < :b$own"),
                'transfers' => $this->pair("SELECT count(*) FROM key_transfers t WHERE t.created_at >= :a AND t.created_at < :b" . $this->notAdmin('t.from_user_id')),
                'keepers'   => $this->pair("SELECT count(DISTINCT k.user_id) FROM game_keys k WHERE k.created_at >= :a AND k.created_at < :b$own"),
            ],
            'series' => [
                'origin'  => $this->seriesBy("SELECT date_trunc(:unit, k.created_at)::date AS b, k.origin AS k, count(*) AS v FROM game_keys k WHERE NOT k.is_placeholder AND k.created_at >= :a AND k.created_at < :b$own GROUP BY 1, 2", ['own', 'streamorg', 'transfer']),
                'reveals' => $this->series("SELECT date_trunc(:unit, k.happened_at)::date AS b, count(*) AS v FROM key_reveals k WHERE k.happened_at >= :a AND k.happened_at < :b$own GROUP BY 1"),
            ],
            'status' => $this->pairs("SELECT k.status, count(*) FROM game_keys k WHERE NOT k.is_placeholder$own GROUP BY 1 ORDER BY 2 DESC"),
            'modes'  => $this->pairs("SELECT coalesce(u.vault_mode, 'none'), count(*) FROM users u WHERE EXISTS (SELECT 1 FROM game_keys k WHERE k.user_id = u.id)" . $this->notAdmin('u.id') . ' GROUP BY 1 ORDER BY 2 DESC'),
            'reveal_kinds' => $this->pairs("SELECT k.kind, count(*) FROM key_reveals k WHERE k.happened_at >= :a AND k.happened_at < :b$own GROUP BY 1 ORDER BY 2 DESC"),
            'top'    => $this->rows(
                "SELECT u.id, coalesce(nullif(u.display_name, ''), u.username) AS name, u.role,
                        count(*) FILTER (WHERE k.created_at >= :a AND k.created_at < :b) AS added,
                        count(*) FILTER (WHERE k.status = 'available') AS available,
                        count(*) FILTER (WHERE k.status = 'given_away') AS given,
                        count(*) AS total, max(k.created_at) AS last
                   FROM game_keys k JOIN users u ON u.id = k.user_id
                  WHERE NOT k.is_placeholder$own
                  GROUP BY u.id ORDER BY added DESC, total DESC LIMIT " . self::TOP
            ),
        ];
    }

    /** Giveaways: how many, how they are run, winners and claims. */
    public function giveaways(): array
    {
        $own = $this->notAdmin('g.user_id');

        $winners = $this->row(
            "SELECT count(*) AS total,
                    count(*) FILTER (WHERE w.claimed_at IS NOT NULL) AS claimed,
                    count(*) FILTER (WHERE w.claimed_at IS NULL AND w.cancelled_at IS NULL AND w.removed_at IS NULL AND (w.expires_at IS NULL OR w.expires_at > now())) AS waiting,
                    count(*) FILTER (WHERE w.claimed_at IS NULL AND w.cancelled_at IS NULL AND w.removed_at IS NULL AND w.expires_at <= now()) AS expired,
                    count(*) FILTER (WHERE w.cancelled_at IS NOT NULL OR w.removed_at IS NOT NULL) AS cancelled,
                    count(DISTINCT w.twitch_user_id) AS people,
                    coalesce(avg(w.entrants) FILTER (WHERE w.entrants > 0), 0) AS entrants,
                    coalesce(avg(extract(epoch FROM w.claimed_at - w.created_at) / 3600) FILTER (WHERE w.claimed_at IS NOT NULL), 0) AS claim_hours
               FROM giveaway_winners w JOIN giveaways g ON g.id = w.giveaway_id
              WHERE w.created_at >= :a AND w.created_at < :b$own"
        );

        return [
            'kpis' => [
                'created' => $this->pair("SELECT count(*) FROM giveaways g WHERE g.created_at >= :a AND g.created_at < :b$own"),
                'drawn'   => $this->pair("SELECT count(*) FROM giveaways g WHERE g.drawn_at >= :a AND g.drawn_at < :b$own"),
                'winners' => $this->pair("SELECT count(*) FROM giveaway_winners w JOIN giveaways g ON g.id = w.giveaway_id WHERE w.created_at >= :a AND w.created_at < :b$own"),
                'claimed' => $this->pair("SELECT count(*) FROM giveaway_winners w JOIN giveaways g ON g.id = w.giveaway_id WHERE w.claimed_at >= :a AND w.claimed_at < :b$own"),
                'hosts'   => $this->pair("SELECT count(DISTINCT g.user_id) FROM giveaways g WHERE g.created_at >= :a AND g.created_at < :b$own"),
            ],
            'series' => [
                'created' => $this->series("SELECT date_trunc(:unit, g.created_at)::date AS b, count(*) AS v FROM giveaways g WHERE g.created_at >= :a AND g.created_at < :b$own GROUP BY 1"),
                'winners' => $this->series("SELECT date_trunc(:unit, w.created_at)::date AS b, count(*) AS v FROM giveaway_winners w JOIN giveaways g ON g.id = w.giveaway_id WHERE w.created_at >= :a AND w.created_at < :b$own GROUP BY 1"),
                'claimed' => $this->series("SELECT date_trunc(:unit, w.claimed_at)::date AS b, count(*) AS v FROM giveaway_winners w JOIN giveaways g ON g.id = w.giveaway_id WHERE w.claimed_at >= :a AND w.claimed_at < :b$own GROUP BY 1"),
            ],
            'winners' => $winners,
            'entry'   => $this->pairs("SELECT coalesce(g.entry_method, 'manual'), count(*) FROM giveaways g WHERE g.created_at >= :a AND g.created_at < :b$own GROUP BY 1 ORDER BY 2 DESC"),
            'mode'    => $this->pairs("SELECT coalesce(g.winner_mode, 'pick'), count(*) FROM giveaways g WHERE g.created_at >= :a AND g.created_at < :b$own GROUP BY 1 ORDER BY 2 DESC"),
            'status'  => $this->pairs("SELECT g.status, count(*) FROM giveaways g WHERE g.created_at >= :a AND g.created_at < :b$own GROUP BY 1 ORDER BY 2 DESC"),
            'options' => $this->row(
                "SELECT count(*) AS total, count(*) FILTER (WHERE g.is_surprise) AS surprise, count(*) FILTER (WHERE g.is_direct) AS direct,
                        count(*) FILTER (WHERE g.badge_gate) AS badges, count(*) FILTER (WHERE coalesce(g.keyword, '') <> '') AS keyword,
                        count(*) FILTER (WHERE EXISTS (SELECT 1 FROM giveaway_prizes p WHERE p.giveaway_id = g.id AND p.custom_prize_id IS NOT NULL)) AS custom
                   FROM giveaways g WHERE g.created_at >= :a AND g.created_at < :b$own"
            ),
            'top' => $this->rows(
                "SELECT u.id, coalesce(nullif(u.display_name, ''), u.username) AS name, u.role,
                        count(DISTINCT g.id) AS giveaways,
                        count(w.id) AS winners,
                        count(w.id) FILTER (WHERE w.claimed_at IS NOT NULL) AS claimed,
                        max(g.created_at) AS last
                   FROM giveaways g JOIN users u ON u.id = g.user_id
                   LEFT JOIN giveaway_winners w ON w.giveaway_id = g.id
                  WHERE g.created_at >= :a AND g.created_at < :b$own
                  GROUP BY u.id ORDER BY giveaways DESC, winners DESC LIMIT " . self::TOP
            ),
        ];
    }

    /** The game (boss-draw and any other): draws in giveaways, players' looks, cosmetics. */
    public function game(): array
    {
        $own = $this->notAdmin('g.user_id');

        return [
            'kpis' => [
                'draws'    => $this->pair("SELECT count(*) FROM giveaway_game_draws d JOIN giveaways g ON g.id = d.giveaway_id WHERE d.created_at >= :a AND d.created_at < :b$own"),
                'channels' => $this->pair("SELECT count(DISTINCT g.user_id) FROM giveaway_game_draws d JOIN giveaways g ON g.id = d.giveaway_id WHERE d.created_at >= :a AND d.created_at < :b$own"),
                'looks'    => $this->pair('SELECT count(*) FROM game_profiles p WHERE p.updated_at >= :a AND p.updated_at < :b' . $this->notAdminViewer('p.viewer_id')),
                'grants'   => $this->pair('SELECT count(*) FROM cosmetic_grants c WHERE c.created_at >= :a AND c.created_at < :b' . $this->notAdminViewer('c.viewer_id')),
                'lookups'  => $this->pair("SELECT coalesce(sum(items), 0) FROM usage_counters c WHERE c.kind = 'game_profiles' AND c.day >= :a AND c.day < :b"),
            ],
            'series' => [
                'draws'   => $this->series("SELECT date_trunc(:unit, d.created_at)::date AS b, count(*) AS v FROM giveaway_game_draws d JOIN giveaways g ON g.id = d.giveaway_id WHERE d.created_at >= :a AND d.created_at < :b$own GROUP BY 1"),
                'players' => $this->series("SELECT date_trunc(:unit, d.created_at)::date AS b, sum(d.winners) AS v FROM giveaway_game_draws d JOIN giveaways g ON g.id = d.giveaway_id WHERE d.created_at >= :a AND d.created_at < :b$own GROUP BY 1"),
                'lookups' => $this->series("SELECT date_trunc(:unit, c.day)::date AS b, sum(items) AS v FROM usage_counters c WHERE c.kind = 'game_profiles' AND c.day >= :a AND c.day < :b GROUP BY 1"),
                'looks'   => $this->series('SELECT date_trunc(:unit, p.updated_at)::date AS b, count(*) AS v FROM game_profiles p WHERE p.updated_at >= :a AND p.updated_at < :b' . $this->notAdminViewer('p.viewer_id') . ' GROUP BY 1'),
                'visits'  => $this->series("SELECT date_trunc(:unit, x.day)::date AS b, sum(hits) AS v FROM usage_days x WHERE x.area = 'game' AND x.day >= :a AND x.day < :b" . $this->usageFilter() . ' GROUP BY 1'),
            ],
            'totals' => $this->row(
                'SELECT (SELECT count(*) FROM game_profiles p WHERE true' . $this->notAdminViewer('p.viewer_id') . ') AS profiles,
                        (SELECT count(DISTINCT c.viewer_id) FROM cosmetic_grants c WHERE true' . $this->notAdminViewer('c.viewer_id') . ') AS owners,
                        (SELECT count(*) FROM cosmetic_code_uses c WHERE c.created_at >= :a AND c.created_at < :b' . $this->notAdminViewer('c.viewer_id') . ') AS code_uses,
                        (SELECT coalesce(avg(d.winners), 0) FROM giveaway_game_draws d JOIN giveaways g ON g.id = d.giveaway_id WHERE d.created_at >= :a AND d.created_at < :b' . $own . ') AS winners_per_draw,
                        (SELECT min(day) FROM usage_counters WHERE kind = \'game_profiles\') AS lookups_since'
            ),
            'grants' => $this->rows(
                'SELECT c.kind, c.source, count(*) AS n FROM cosmetic_grants c WHERE c.created_at >= :a AND c.created_at < :b' . $this->notAdminViewer('c.viewer_id') . ' GROUP BY 1, 2 ORDER BY 3 DESC'
            ),
            'versions' => $this->pairs("SELECT d.game || ' ' || d.version, count(*) FROM giveaway_game_draws d JOIN giveaways g ON g.id = d.giveaway_id WHERE d.created_at >= :a AND d.created_at < :b$own GROUP BY 1 ORDER BY 2 DESC LIMIT 8"),
            'top' => $this->rows(
                "SELECT u.id, coalesce(nullif(u.display_name, ''), u.username) AS name, u.role,
                        count(*) AS draws, coalesce(sum(d.winners), 0) AS winners, count(DISTINCT g.id) AS giveaways, max(d.created_at) AS last
                   FROM giveaway_game_draws d JOIN giveaways g ON g.id = d.giveaway_id JOIN users u ON u.id = g.user_id
                  WHERE d.created_at >= :a AND d.created_at < :b$own
                  GROUP BY u.id ORDER BY draws DESC LIMIT " . self::TOP
            ),
            'channels' => $this->rows(
                "SELECT split_part(c.ref, ':', 2) AS channel, sum(c.hits) AS hits, sum(c.items) AS items, max(c.day) AS last
                   FROM usage_counters c WHERE c.kind = 'game_profiles' AND c.day >= :a AND c.day < :b
                  GROUP BY 1 ORDER BY items DESC LIMIT " . self::TOP
            ),
        ];
    }

    /** Access: sign-ins, page views per area, people per day, devices. */
    public function access(): array
    {
        $filter = $this->usageFilter();

        $areas = $this->rows(
            "SELECT x.area AS key, sum(x.hits) AS hits, count(DISTINCT coalesce(x.user_id, -x.viewer_id)) AS people
               FROM usage_days x WHERE x.day >= :a AND x.day < :b$filter GROUP BY 1 ORDER BY hits DESC"
        );

        $devices = [];

        foreach ($this->rows('SELECT s.user_agent FROM user_sessions s WHERE s.revoked_at IS NULL AND s.last_seen_at >= :a' . $this->notAdmin('s.user_id')) as $r) {
            $agent = UserInsights::agent($r['user_agent']);
            $devices[$agent] = ($devices[$agent] ?? 0) + 1;
        }

        arsort($devices);

        return [
            'kpis' => [
                'views'     => $this->pair("SELECT coalesce(sum(x.hits), 0) FROM usage_days x WHERE x.day >= :a AND x.day < :b$filter"),
                'streamers' => $this->pair("SELECT count(DISTINCT x.user_id) FROM usage_days x WHERE x.user_id IS NOT NULL AND x.day >= :a AND x.day < :b$filter"),
                'viewers'   => $this->pair("SELECT count(DISTINCT x.viewer_id) FROM usage_days x WHERE x.viewer_id IS NOT NULL AND x.day >= :a AND x.day < :b$filter"),
                'logins'    => $this->pair("SELECT count(*) FROM user_sessions s WHERE s.created_at >= :a AND s.created_at < :b" . $this->notAdmin('s.user_id')),
                'failed'    => $this->pair("SELECT count(*) FROM auth_attempts t WHERE NOT t.succeeded AND t.scope = 'login' AND t.attempted_at >= :a AND t.attempted_at < :b"),
            ],
            'series' => [
                'streamer_views' => $this->series("SELECT date_trunc(:unit, x.day)::date AS b, sum(x.hits) AS v FROM usage_days x WHERE x.user_id IS NOT NULL AND x.day >= :a AND x.day < :b$filter GROUP BY 1"),
                'viewer_views'   => $this->series("SELECT date_trunc(:unit, x.day)::date AS b, sum(x.hits) AS v FROM usage_days x WHERE x.viewer_id IS NOT NULL AND x.day >= :a AND x.day < :b GROUP BY 1"),
                'streamers'      => $this->series("SELECT date_trunc(:unit, x.day)::date AS b, count(DISTINCT x.user_id) AS v FROM usage_days x WHERE x.user_id IS NOT NULL AND x.day >= :a AND x.day < :b$filter GROUP BY 1"),
                'viewers'        => $this->series("SELECT date_trunc(:unit, x.day)::date AS b, count(DISTINCT x.viewer_id) AS v FROM usage_days x WHERE x.viewer_id IS NOT NULL AND x.day >= :a AND x.day < :b$filter GROUP BY 1"),
                'logins'         => $this->series('SELECT date_trunc(:unit, s.created_at)::date AS b, count(*) AS v FROM user_sessions s WHERE s.created_at >= :a AND s.created_at < :b' . $this->notAdmin('s.user_id') . ' GROUP BY 1'),
                'viewer_logins'  => $this->series('SELECT date_trunc(:unit, v.last_login_at)::date AS b, count(*) AS v FROM viewers v WHERE v.last_login_at >= :a AND v.last_login_at < :b' . $this->notAdminViewer('v.id') . ' GROUP BY 1'),
                'failed'         => $this->series("SELECT date_trunc(:unit, t.attempted_at)::date AS b, count(*) AS v FROM auth_attempts t WHERE NOT t.succeeded AND t.attempted_at >= :a AND t.attempted_at < :b GROUP BY 1"),
                'area'           => $this->seriesBy("SELECT date_trunc(:unit, x.day)::date AS b, x.area AS k, sum(x.hits) AS v FROM usage_days x WHERE x.day >= :a AND x.day < :b$filter GROUP BY 1, 2", UsageLog::AREA_LIST),
            ],
            'areas'   => $areas,
            'devices' => $devices,
            'online'  => (int) $this->value("SELECT count(DISTINCT s.user_id) FROM user_sessions s WHERE s.revoked_at IS NULL AND s.last_seen_at > now() - interval '15 minutes'" . $this->notAdmin('s.user_id')),
            'since'   => $this->value('SELECT min(day) FROM usage_days'),
            'heat'    => $this->accessHeat(),
            'top'     => $this->rows(
                "SELECT u.id, coalesce(nullif(u.display_name, ''), u.username) AS name, u.role, sum(x.hits) AS hits, count(DISTINCT x.day) AS days,
                        (array_agg(x.area ORDER BY x.hits DESC))[1] AS area, max(x.day) AS last
                   FROM usage_days x JOIN users u ON u.id = x.user_id
                  WHERE x.day >= :a AND x.day < :b$filter
                  GROUP BY u.id ORDER BY hits DESC LIMIT " . self::TOP
            ),
        ];
    }

    /**
     * Security: requests by kind of visitor, country and robot; robots',
     * scripts' and scanners' addresses; sign-ins, failed and blocked
     * attempts, and sign-ins from a country the account never used before.
     * The administrators switch applies to sign-ins (requests carry no
     * account).
     */
    public function security(): array
    {
        $events = 'SELECT e.* FROM security_events e WHERE true' . $this->notAdmin('e.user_id');

        $byClass = $this->seriesBy('SELECT date_trunc(:unit, d.day)::date AS b, d.class AS k, sum(d.hits) AS v FROM security_days d WHERE d.day >= :a AND d.day < :b GROUP BY 1, 2', SecurityLog::CLASSES);

        $unusual = $this->rows(
            "SELECT e.at, e.ip, e.country, e.asn, e.user_agent, u.id, coalesce(nullif(u.display_name, ''), u.username) AS name, u.role,
                    (SELECT string_agg(DISTINCT p.country, ' ') FROM security_events p WHERE p.user_id = e.user_id AND p.kind = 'login' AND p.at < e.at AND p.country <> '') AS before
               FROM ($events) e JOIN users u ON u.id = e.user_id
              WHERE e.kind = 'login' AND e.at >= :a AND e.at < :b AND e.country <> ''
                AND EXISTS (SELECT 1 FROM security_events p WHERE p.user_id = e.user_id AND p.kind = 'login' AND p.at < e.at AND p.country <> '')
                AND NOT EXISTS (SELECT 1 FROM security_events p WHERE p.user_id = e.user_id AND p.kind = 'login' AND p.at < e.at AND p.country = e.country)
              ORDER BY e.at DESC LIMIT 20"
        );

        $suspects  = $this->addresses($events, true);
        $attackers = $this->addresses($events, false);

        return [
            'kpis' => [
                'requests' => $this->pair('SELECT coalesce(sum(hits), 0) FROM security_days d WHERE d.day >= :a AND d.day < :b'),
                'humans'   => $this->pair("SELECT coalesce(sum(hits), 0) FROM security_days d WHERE d.class IN ('person', 'visitor') AND d.day >= :a AND d.day < :b"),
                'robots'   => $this->pair("SELECT coalesce(sum(hits), 0) FROM security_days d WHERE d.class IN ('bot', 'tool') AND d.day >= :a AND d.day < :b"),
                'scans'    => $this->pair("SELECT coalesce(sum(hits), 0) FROM security_days d WHERE d.class = 'scanner' AND d.day >= :a AND d.day < :b"),
                'failed'   => $this->pair("SELECT count(*) FROM ($events) e WHERE e.kind IN ('failed', 'blocked') AND e.at >= :a AND e.at < :b"),
                'signins'  => $this->pair("SELECT count(*) FROM ($events) e WHERE e.kind = 'login' AND e.at >= :a AND e.at < :b"),
            ],
            'series' => $byClass + [
                'failed' => $this->series("SELECT date_trunc(:unit, e.at)::date AS b, count(*) AS v FROM ($events) e WHERE e.kind IN ('failed', 'blocked') AND e.at >= :a AND e.at < :b GROUP BY 1"),
                'logins' => $this->series("SELECT date_trunc(:unit, e.at)::date AS b, count(*) AS v FROM ($events) e WHERE e.kind = 'login' AND e.at >= :a AND e.at < :b GROUP BY 1"),
            ],
            'countries' => $this->rows(
                "SELECT d.country, sum(d.hits) FILTER (WHERE d.class = 'person') AS person, sum(d.hits) FILTER (WHERE d.class = 'visitor') AS visitor,
                        sum(d.hits) FILTER (WHERE d.class IN ('bot', 'tool')) AS robots, sum(d.hits) FILTER (WHERE d.class = 'scanner') AS scanner, sum(d.hits) AS total
                   FROM security_days d WHERE d.day >= :a AND d.day < :b GROUP BY 1 ORDER BY total DESC LIMIT 20"
            ),
            'country_count' => (int) $this->value("SELECT count(DISTINCT d.country) FROM security_days d WHERE d.country <> '' AND d.day >= :a AND d.day < :b"),
            'robots' => $this->rows(
                "SELECT d.agent, d.class, sum(d.hits) AS hits, count(DISTINCT d.country) AS countries, sum(d.hits) FILTER (WHERE d.status >= 400) AS errors, max(d.day) AS last
                   FROM security_days d WHERE d.class IN ('bot', 'tool') AND d.day >= :a AND d.day < :b GROUP BY 1, 2 ORDER BY hits DESC LIMIT 25"
            ),
            'status' => $this->pairs("SELECT d.status::text, sum(d.hits) FROM security_days d WHERE d.class IN ('bot', 'tool', 'scanner') AND d.day >= :a AND d.day < :b GROUP BY 1 ORDER BY 1"),
            'probes' => $this->rows(
                "SELECT d.agent AS target, sum(d.hits) AS hits, count(DISTINCT nullif(d.country, '')) AS countries, max(d.day) AS last
                   FROM security_days d WHERE d.class = 'scanner' AND d.day >= :a AND d.day < :b GROUP BY 1 ORDER BY hits DESC"
            ),
            'ips' => $this->rows(
                "SELECT i.ip, (array_agg(i.class ORDER BY i.class = 'scanner' DESC, i.day DESC))[1] AS class, (array_agg(i.agent ORDER BY i.class = 'scanner' DESC, i.day DESC))[1] AS agent,
                        max(i.country) AS country, max(i.asn) AS asn, sum(i.hits) AS hits, sum(i.errors) AS errors, max(i.last_at) AS last_at,
                        (array_agg(i.last_path ORDER BY i.last_at DESC))[1] AS last_path, count(*) AS days
                   FROM security_ips i WHERE i.day >= :a AND i.day < :b GROUP BY i.ip ORDER BY bool_or(i.class = 'scanner') DESC, hits DESC LIMIT 25"
            ),
            'kinds' => $this->pairs("SELECT e.kind, count(*) FROM ($events) e WHERE e.at >= :a AND e.at < :b GROUP BY 1 ORDER BY 2 DESC"),
            'scopes' => $this->pairs("SELECT e.scope, count(*) FROM ($events) e WHERE e.kind IN ('failed', 'blocked') AND e.at >= :a AND e.at < :b GROUP BY 1 ORDER BY 2 DESC"),
            'suspects' => $suspects,
            'attackers' => $attackers,
            'login_countries' => $this->rows(
                "SELECT e.country, count(*) AS logins, count(DISTINCT e.user_id) AS people FROM ($events) e
                  WHERE e.kind = 'login' AND e.at >= :a AND e.at < :b GROUP BY 1 ORDER BY logins DESC LIMIT 12"
            ),
            'unusual' => $unusual,
            'since'   => $this->value('SELECT least((SELECT min(day) FROM security_days), (SELECT min(at)::date FROM security_events))'),
            'geoip'   => GeoIp::available(),
        ];
    }

    /**
     * Addresses with failed sign-ins and the names they tried, real
     * accounts first: the suspicious ones (SecurityLog::judge) with their
     * different names and most tries on one, or all the others.
     *
     * @return list<array<string, mixed>>
     */
    private function addresses(string $events, bool $suspicious): array
    {
        $flag = $suspicious ? "<> ''" : "= ''";
        $rows = $this->rows(
            "SELECT e.ip, max(e.country) AS country, max(e.asn) AS asn, count(*) AS attempts, count(*) FILTER (WHERE e.kind = 'blocked') AS blocked, max(e.at) AS last,
                    bool_or(e.flag = 'names') AS by_names, count(DISTINCT nullif(e.who, '')) AS names_n, max(e.same) AS same,
                    count(*) FILTER (WHERE e.subject = '' AND e.scope IN ('login', 'viewer')) AS unknown,
                    EXISTS (SELECT 1 FROM security_ips i WHERE i.ip = e.ip AND i.class = 'scanner') AS scanner
               FROM (SELECT x.*, CASE WHEN x.who <> '' THEN count(*) OVER (PARTITION BY x.ip, x.who) ELSE 0 END AS same
                       FROM ($events) x WHERE x.kind IN ('failed', 'blocked') AND x.flag $flag AND x.at >= :a AND x.at < :b) e
              GROUP BY e.ip ORDER BY " . ($suspicious ? 'last' : 'attempts') . ' DESC LIMIT ' . ($suspicious ? 50 : 15)
        );
        $tried = $this->withAccounts($this->rows(
            "SELECT e.ip, e.scope, e.subject, count(*) AS n FROM ($events) e
              WHERE e.kind IN ('failed', 'blocked') AND e.flag $flag AND e.subject <> '' AND e.at >= :a AND e.at < :b
                AND e.ip IN (SELECT jsonb_array_elements_text(CAST(:ips AS jsonb)))
              GROUP BY 1, 2, 3 ORDER BY n DESC LIMIT 5000",
            ['a' => $this->from, 'b' => $this->until, 'ips' => json_encode(array_values(array_filter(array_column($rows, 'ip'))))]
        ));

        foreach ($rows as &$row) {
            $names = array_values(array_filter($tried, static fn (array $t): bool => $t['ip'] === $row['ip'] && $t['typed'] !== ''));
            usort($names, static fn (array $x, array $y): int => [$y['account'] !== null, (int) $y['n']] <=> [$x['account'] !== null, (int) $x['n']]);
            $row['names'] = $names;
        }

        return $rows;
    }

    /**
     * Adds to sign-in events what was typed ("typed") and the account it
     * names ("account", or null): a streamer's by username, e-mail or
     * Twitch channel, else a viewer's. Some forms log the account itself
     * rather than a name (confirming a password, wrong codes).
     *
     * @param list<array<string, mixed>> $events with scope and subject
     * @return list<array<string, mixed>>
     */
    private function withAccounts(array $events): array
    {
        $typed = $users = $viewers = [];

        foreach ($events as &$e) {
            $subject    = (string) $e['subject'];
            $e['typed'] = $subject;
            $e['key']   = null;

            if (in_array($e['scope'], ['password', 'vault'], true) && ctype_digit($subject)) {
                $e['key'] = 'u' . (int) $subject;
                $users[]  = (int) $subject;
            } elseif (preg_match($e['scope'] === 'cosmetic_code' ? '/^viewer:(\d+)$/' : '/^viewer#(\d+)$/', $subject, $m)) {
                $e['key']  = 'v' . (int) $m[1];
                $viewers[] = (int) $m[1];
            } elseif ($e['scope'] === 'cosmetic_code') {
                $e['typed'] = '';
            } else {
                $e['typed'] = (string) preg_replace('/^viewer:/', '', $subject);
                $typed[]    = mb_strtolower($e['typed']);
            }
        }
        unset($e);

        $names = json_encode(array_values(array_unique(array_filter($typed, 'strlen'))), JSON_INVALID_UTF8_SUBSTITUTE);
        $found = [];

        foreach ($this->rows(
            "WITH typed AS (SELECT jsonb_array_elements_text(CAST(:names AS jsonb)) AS t)
             SELECT v.id, coalesce(nullif(v.display_name, ''), v.twitch_login) AS name, v.twitch_user_id, lower(v.username::text) AS k1, lower(v.email::text) AS k2, lower(v.twitch_login) AS k3
               FROM viewers v
              WHERE v.id IN (SELECT jsonb_array_elements_text(CAST(:ids AS jsonb))::bigint)
                 OR lower(v.username::text) IN (SELECT t FROM typed) OR lower(v.email::text) IN (SELECT t FROM typed) OR lower(v.twitch_login) IN (SELECT t FROM typed)",
            ['names' => $names, 'ids' => json_encode($viewers)]
        ) as $v) {
            $account = ['type' => 'viewer', 'id' => (int) $v['id'], 'name' => $v['name'], 'twitch' => $v['twitch_user_id']];
            $found['v' . $v['id']] = $account;

            foreach (array_filter([$v['k1'], $v['k2'], $v['k3']]) as $k) {
                $found['t' . $k] = $account;
            }
        }

        foreach ($this->rows(
            "WITH typed AS (SELECT jsonb_array_elements_text(CAST(:names AS jsonb)) AS t)
             SELECT u.id, coalesce(nullif(u.display_name, ''), u.username::text) AS name, lower(u.username::text) AS k1, lower(u.email::text) AS k2, lower(tc.twitch_login) AS k3
               FROM users u LEFT JOIN twitch_connections tc ON tc.user_id = u.id
              WHERE u.id IN (SELECT jsonb_array_elements_text(CAST(:ids AS jsonb))::bigint)
                 OR lower(u.username::text) IN (SELECT t FROM typed) OR lower(u.email::text) IN (SELECT t FROM typed) OR lower(tc.twitch_login) IN (SELECT t FROM typed)",
            ['names' => $names, 'ids' => json_encode($users)]
        ) as $u) {
            $account = ['type' => 'user', 'id' => (int) $u['id'], 'name' => $u['name']];
            $found['u' . $u['id']] = $account;

            foreach (array_filter([$u['k3'], $u['k2'], $u['k1']]) as $k) {
                $found['t' . $k] = $account;
            }
        }

        foreach ($events as &$e) {
            $e['account'] = $found[$e['key'] ?? 't' . mb_strtolower($e['typed'])] ?? null;

            if ($e['key'] !== null) {
                $e['typed'] = $e['account']['name'] ?? '';
            }
        }
        unset($e);

        return $events;
    }

    /**
     * The security detail of a day (or week): robots', scripts' and
     * scanners' addresses, and sign-in events.
     *
     * @return array{ips:list<array>, events:list<array>}
     */
    public function securityDay(string $date, int $span): array
    {
        $params = ['a' => $date, 'b' => (new DateTimeImmutable($date))->modify('+' . max(1, $span) . ' days')->format('Y-m-d')];

        return [
            'ips' => $this->rows(
                'SELECT i.ip, (array_agg(i.class ORDER BY i.class = \'scanner\' DESC, i.day DESC))[1] AS class, (array_agg(i.agent ORDER BY i.class = \'scanner\' DESC, i.day DESC))[1] AS agent, max(i.country) AS country, max(i.asn) AS asn, sum(i.hits) AS hits, sum(i.errors) AS errors,
                        max(i.last_at) AS last_at, (array_agg(i.last_path ORDER BY i.last_at DESC))[1] AS last_path, (array_agg(i.last_ua ORDER BY i.last_at DESC))[1] AS last_ua
                   FROM security_ips i WHERE i.day >= :a AND i.day < :b GROUP BY i.ip ORDER BY bool_or(i.class = \'scanner\') DESC, hits DESC LIMIT 200',
                $params
            ),
            'events' => $this->withAccounts($this->rows(
                "SELECT e.at, e.kind, e.scope, e.ip, e.country, e.asn, e.subject, e.user_agent, u.id, coalesce(nullif(u.display_name, ''), u.username) AS name, u.role
                   FROM security_events e LEFT JOIN users u ON u.id = e.user_id
                  WHERE e.at >= :a AND e.at < :b" . $this->notAdmin('e.user_id') . '
                  ORDER BY e.at DESC LIMIT 300',
                $params
            )),
        ];
    }

    /**
     * Everything that happened from $date for $span days, per streamer:
     * the drill-down behind a click on a chart.
     *
     * @return list<array<string, mixed>>
     */
    public function day(string $date, int $span): array
    {
        $params = ['a' => $date, 'b' => (new DateTimeImmutable($date))->modify('+' . max(1, $span) . ' days')->format('Y-m-d')];
        $count  = static fn (string $table, string $at, string $where = 'true'): string => "(SELECT count(*) FROM $table t WHERE t.user_id = u.id AND $where AND t.$at >= :a AND t.$at < :b)";

        return $this->rows(
            "SELECT * FROM (
                SELECT u.id, coalesce(nullif(u.display_name, ''), u.username) AS name, u.role,
                       (SELECT coalesce(sum(x.hits), 0) FROM usage_days x WHERE x.user_id = u.id AND x.day >= :a AND x.day < :b) AS views,
                       (SELECT string_agg(x.area || ' ' || x.hits, ', ' ORDER BY x.hits DESC) FROM (SELECT area, sum(hits) AS hits FROM usage_days WHERE user_id = u.id AND day >= :a AND day < :b GROUP BY area) x) AS areas,
                       {$count('streams', 'created_at')} AS contents,
                       {$count('streams', 'scheduled_start', "t.status = 'done'")} AS done,
                       {$count('planned_streams', 'created_at', 'NOT t.auto')} AS lives,
                       {$count('game_keys', 'created_at', 'NOT t.is_placeholder')} AS keys,
                       {$count('key_reveals', 'happened_at')} AS reveals,
                       {$count('giveaways', 'created_at')} AS giveaways,
                       (SELECT count(*) FROM giveaway_winners w JOIN giveaways g ON g.id = w.giveaway_id WHERE g.user_id = u.id AND w.created_at >= :a AND w.created_at < :b) AS winners,
                       (SELECT count(*) FROM giveaway_game_draws d JOIN giveaways g ON g.id = d.giveaway_id WHERE g.user_id = u.id AND d.created_at >= :a AND d.created_at < :b) AS draws,
                       (SELECT coalesce(sum(k.n), 0) FROM ({$this->botKindsSql()}) k WHERE k.user_id = u.id AND k.kind <> 'problem' AND k.d >= :a AND k.d < :b) AS bot,
                       {$count('user_sessions', 'created_at')} AS logins
                  FROM users u WHERE true" . $this->notAdmin('u.id') . "
             ) r
             WHERE views + contents + done + lives + keys + reveals + giveaways + winners + draws + bot + logins > 0
             ORDER BY views + 3 * (contents + lives + keys + giveaways) + bot DESC",
            $params
        );
    }

    /** Viewer accounts active from $date for $span days: count and page views. */
    public function dayViewers(string $date, int $span): array
    {
        $params = ['a' => $date, 'b' => (new DateTimeImmutable($date))->modify('+' . max(1, $span) . ' days')->format('Y-m-d')];

        return $this->row(
            'SELECT count(DISTINCT x.viewer_id) AS people, coalesce(sum(x.hits), 0) AS views,
                    (SELECT count(*) FROM viewers v WHERE v.user_id IS NULL AND v.created_at >= :a AND v.created_at < :b) AS new,
                    (SELECT count(*) FROM giveaway_winners w WHERE w.claimed_at >= :a AND w.claimed_at < :b) AS claims,
                    (SELECT count(*) FROM cosmetic_code_uses c WHERE c.created_at >= :a AND c.created_at < :b) AS codes
               FROM usage_days x WHERE x.viewer_id IS NOT NULL AND x.day >= :a AND x.day < :b' . $this->notAdminViewer('x.viewer_id'),
            $params
        );
    }

    /**
     * Copies the bot log's daily totals per channel and kind into
     * usage_counters, for every finished day the log still holds, so they
     * outlive the log's 14 days; a day the log has already trimmed in part
     * keeps its full total. Also drops usage and security rows past their
     * keeping time. Runs at most once an hour, unless $force.
     */
    public static function rollupBot(bool $force = false): void
    {
        $pdo  = Database::connection();
        $last = (string) Settings::get('usage.bot_rollup', '');

        if (!$force && $last !== '' && strtotime($last) > time() - 3600) {
            return;
        }

        $kinds = self::kindCase();
        $own   = !$pdo->inTransaction();

        if ($own) {
            $pdo->beginTransaction();
        }

        try {
            $pdo->exec(
                "INSERT INTO usage_counters (day, kind, ref, hits, items)
                 SELECT at::date, 'bot:' || ($kinds), user_id::text, count(*), 0
                   FROM bot_log WHERE at < current_date AND user_id IS NOT NULL
                  GROUP BY 1, 2, 3
                 ON CONFLICT (day, kind, ref) DO UPDATE SET hits = greatest(usage_counters.hits, excluded.hits)"
            );
            UsageLog::prune();
            SecurityLog::prune();

            if ($own) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($own) {
                $pdo->rollBack();
            }
            throw $e;
        }

        Settings::set('usage.bot_rollup', date('c'), null);
    }

    /** The SQL turning a bot_log row into one of BOT_KINDS. */
    private static function kindCase(): string
    {
        return "CASE WHEN level <> 'info' THEN 'problem'
                     WHEN message LIKE 'Gave an automatic shoutout%' OR message LIKE 'Gave a raid shoutout%' OR message LIKE 'Answered a shoutout%' THEN 'shoutout'
                     WHEN message LIKE 'Answered a watch streak%' THEN 'streak'
                     WHEN message LIKE 'Posted a timed message%' THEN 'timer'
                     WHEN message LIKE 'Made a clip%' OR message LIKE '!clip%' THEN 'clip'
                     WHEN message LIKE 'Answered %' THEN 'command'
                     ELSE 'other' END";
    }

    /**
     * The bot's actions as (user_id, d, kind, n): the kept daily totals,
     * and the log itself for days not kept yet.
     */
    private function botKindsSql(): string
    {
        $kinds = self::kindCase();

        return "SELECT ref::bigint AS user_id, day AS d, substr(kind, 5) AS kind, hits AS n FROM usage_counters
                 WHERE kind LIKE 'bot:%' AND ref ~ '^[0-9]+$'" . $this->notAdmin('ref::bigint') . "
                UNION ALL
                SELECT user_id, at::date, $kinds, count(*) FROM bot_log
                 WHERE user_id IS NOT NULL AND at::date NOT IN (SELECT DISTINCT day FROM usage_counters WHERE kind LIKE 'bot:%')" . $this->notAdmin('user_id') . '
                 GROUP BY 1, 2, 3';
    }

    /** @return array{sql:string, series:array<string, list<int>>} */
    private function botKinds(): array
    {
        $sql = $this->botKindsSql();

        return ['sql' => $sql, 'series' => $this->seriesBy("SELECT date_trunc(:unit, k.d)::date AS b, k.kind AS k, sum(k.n) AS v FROM ($sql) k WHERE k.d >= :a AND k.d < :b GROUP BY 1, 2", self::BOT_KINDS)];
    }

    /** When people use StreamOrg: page views per weekday and hour are not kept, so sign-ins are used. */
    private function accessHeat(): array
    {
        $heat = ['hours' => array_fill(0, 7, array_fill(0, 24, 0.0)), 'viewers' => array_fill(0, 7, array_fill(0, 24, 0.0)), 'max' => 0.0];

        foreach ($this->rows("SELECT extract(dow FROM t.at)::int AS w, extract(hour FROM t.at)::int AS h, count(*) AS n FROM (
                                SELECT s.created_at AS at FROM user_sessions s WHERE s.created_at >= :a AND s.created_at < :b" . $this->notAdmin('s.user_id') . "
                                UNION ALL SELECT s.last_seen_at FROM user_sessions s WHERE s.last_seen_at >= :a AND s.last_seen_at < :b" . $this->notAdmin('s.user_id') . "
                                UNION ALL SELECT s.created_at FROM streams s WHERE s.created_at >= :a AND s.created_at < :b" . $this->notAdmin('s.user_id') . "
                                UNION ALL SELECT k.created_at FROM game_keys k WHERE k.created_at >= :a AND k.created_at < :b" . $this->notAdmin('k.user_id') . "
                                UNION ALL SELECT g.created_at FROM giveaways g WHERE g.created_at >= :a AND g.created_at < :b" . $this->notAdmin('g.user_id') . '
                              ) t GROUP BY 1, 2') as $r) {
            $heat['hours'][(int) $r['w']][(int) $r['h']] = (float) $r['n'];
            $heat['max'] = max($heat['max'], (float) $r['n']);
        }

        return $heat;
    }

    /**
     * The days each streamer did something, as (user_id, d): pages seen,
     * sign-ins, and anything they created or changed.
     */
    private function actsSql(): string
    {
        $pieces = [
            ['usage_days', 'day', 'user_id'],
            ['user_sessions', 'created_at', 'user_id'],
            ['user_sessions', 'last_seen_at', 'user_id'],
            ['streams', 'created_at', 'user_id'],
            ['streams', 'updated_at', 'user_id'],
            ['planned_streams', 'updated_at', 'user_id'],
            ['game_keys', 'created_at', 'user_id'],
            ['giveaways', 'created_at', 'user_id'],
            ['collabs', 'created_at', 'user_id'],
            ['overlays', 'updated_at', 'user_id'],
            ['bot_custom_commands', 'updated_at', 'user_id'],
            ['media_assets', 'created_at', 'user_id'],
            ['custom_prizes', 'created_at', 'user_id'],
            ['key_transfers', 'created_at', 'from_user_id'],
        ];

        $sql = [];

        foreach ($pieces as [$table, $at, $owner]) {
            $sql[] = "SELECT t.$owner AS user_id, t.$at::date AS d FROM $table t WHERE t.$owner IS NOT NULL AND t.$at >= :p" . $this->notAdmin("t.$owner");
        }

        return implode(' UNION ', $sql);
    }

    /** " AND …" leaving administrators' page views out (viewers stay unless they are an administrator's profile). */
    private function usageFilter(): string
    {
        return $this->admins ? '' : " AND (x.user_id IS NULL OR NOT EXISTS (SELECT 1 FROM users ua WHERE ua.id = x.user_id AND ua.role = 'admin'))" . $this->notAdminViewer('x.viewer_id');
    }

    /**
     * A count for the period and the one before it; null for the one
     * before when StreamOrg did not exist yet for all of it.
     *
     * @return array{0:float, 1:?float}
     */
    private function pair(string $sql): array
    {
        return [
            (float) $this->value($sql, ['a' => $this->from, 'b' => $this->until]),
            $this->comparable() ? (float) $this->value($sql, ['a' => $this->before, 'b' => $this->from]) : null,
        ];
    }

    /** Whether the period before this one is all after the first account, so comparing with it means something. */
    public function comparable(): bool
    {
        static $first = null;
        $first ??= (string) ($this->value('SELECT min(created_at)::date FROM users', []) ?: date('Y-m-d'));

        return $this->before >= $first;
    }

    /** @return list<int|float> one value per bucket */
    private function series(string $sql): array
    {
        $values = array_fill_keys($this->labels, 0);

        foreach ($this->rows($sql) as $r) {
            if (array_key_exists((string) $r['b'], $values)) {
                $values[(string) $r['b']] = (float) $r['v'] == (int) $r['v'] ? (int) $r['v'] : (float) $r['v'];
            }
        }

        return array_values($values);
    }

    /**
     * Series per key (b, k, v rows), keys in $order first.
     *
     * @param list<string> $order
     * @return array<string, list<int>>
     */
    private function seriesBy(string $sql, array $order): array
    {
        $index = array_flip($this->labels);
        $out   = [];

        foreach ($order as $k) {
            $out[$k] = array_fill(0, count($this->labels), 0);
        }

        foreach ($this->rows($sql) as $r) {
            $k = (string) $r['k'];
            $out[$k] ??= array_fill(0, count($this->labels), 0);

            if (isset($index[(string) $r['b']])) {
                $out[$k][$index[(string) $r['b']]] = (int) $r['v'];
            }
        }

        return $out;
    }

    /** @return array<string, int> first column => second */
    private function pairs(string $sql): array
    {
        $out = [];

        foreach ($this->rows($sql) as $r) {
            $r = array_values($r);
            $out[(string) $r[0]] = (int) $r[1];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $sql, ?array $params = null): array
    {
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($this->bind($sql, $params));

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed> */
    private function row(string $sql, ?array $params = null): array
    {
        return $this->rows($sql, $params)[0] ?? [];
    }

    private function value(string $sql, ?array $params = null): mixed
    {
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($this->bind($sql, $params));

        return $stmt->fetchColumn();
    }

    /** The named parameters $sql uses: a/b (the period, unless given), p (the earliest day read) and unit. */
    private function bind(string $sql, ?array $params): array
    {
        $params ??= ['a' => $this->from, 'b' => $this->until];
        $all     = $params + ['p' => min($this->before, $params['a'] ?? $this->before), 'unit' => $this->unit];
        $out     = [];

        foreach ($all as $name => $value) {
            if (preg_match('/:' . $name . '\b/', $sql)) {
                $out[$name] = $value;
            }
        }

        return $out;
    }
}
