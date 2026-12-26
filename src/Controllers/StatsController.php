<?php
declare(strict_types=1);

/**
 * A channel's own statistics (/stats): the streamer's channel, or a
 * channel that let the signed-in viewer in as a moderator. Every query runs
 * in that one channel's StatsScope, so nothing from other channels can
 * show: no lists across channels, no viewer's activity elsewhere, no
 * comparisons with other channels. The channel is the streamer's own (from
 * their sign-in) unless ?channel= names one that granted the person
 * access; anything else is "not found", whether it exists or not.
 * Moderators do not manage access. The one page about more than one
 * channel is global(), for streamers: the averages of all of
 * StreamOrg, which GlobalStats gives without naming any.
 */
final class StatsController
{
    /** GET /stats?days=&channel= */
    public static function index(): void
    {
        $ctx  = self::context();
        $days = ChannelStats::period($_GET['days'] ?? null);

        if ($ctx['channel'] === null) {
            self::page('stats/gate', $ctx + ['days' => $days], __('ui.stats.title'));
            return;
        }

        $channel = ChannelStats::channel($ctx['scope'], null, $days);

        if ($channel === null) {
            self::page('stats/gate', $ctx + ['days' => $days, 'channel' => null], __('ui.stats.title'));
            return;
        }

        self::page('stats/channel', $ctx + [
            'days'  => $days,
            'info'  => $channel,
            'stats' => ChannelStatsController::stats($ctx['scope'], $ctx['channel'], $days, $channel, $ctx['links']),
        ], __('ui.stats.title'));
    }

    /** GET /stats/audience?days=&q=&show=&cat=&sort=&page=&channel= */
    public static function audience(): void
    {
        $ctx     = self::need(self::context());
        $days    = ChannelStats::period($_GET['days'] ?? null);
        $channel = ChannelStats::channel($ctx['scope'], null, $days) ?? self::notFound();
        $filters = AudienceController::filters();
        $show    = AudienceStats::segment($_GET['show'] ?? 'all');
        $filters['sort'] = AudienceStats::sort($filters['sort'], 'watch', $ctx['scope']);

        self::page('admin/channel_audience', $filters + [
            'days'       => $days,
            'channel'    => $channel,
            'switcher'   => null,
            'links'      => $ctx['links'],
            'modChannel' => $ctx['mod'] ? $ctx['channel'] : null,
            'show'       => $show,
            'list'       => AudienceStats::channelAudience($ctx['scope'], null, $days, $filters['q'], $show, $filters['cat'], $filters['sort'], $filters['page']),
            'categories' => AudienceStats::categoryOptions($ctx['scope'], null, $days),
        ] + $ctx, __('ui.audience.title'));
    }

    /** GET /stats/viewer?id=&days=&channel= — one viewer in this channel only. */
    public static function viewer(): void
    {
        $ctx    = self::need(self::context());
        $days   = ChannelStats::period($_GET['days'] ?? 90);
        $id     = preg_match('/^\d{1,20}$/', ChannelStats::param('id')) === 1 ? ChannelStats::param('id') : '';
        $viewer = $id === '' ? null : AudienceStats::viewerIn($ctx['scope'], null, $id);

        if ($viewer === null) {
            self::notFound();
        }

        $scope = $ctx['scope'];

        self::page('stats/viewer', $ctx + [
            'days'       => $days,
            'viewer'     => $viewer,
            'row'        => AudienceStats::channels($scope, $id, $days)[0] ?? null,
            'daily'      => AudienceStats::daily($scope, $id, $days),
            'categories' => AudienceStats::categories($scope, $id, $days),
            'lives'      => AudienceStats::lives($scope, $id, $days),
            'heat'       => AudienceStats::heat($scope, $id, $days),
            'events'     => AudienceStats::events($scope, $id, $days),
            'giveaways'  => AudienceStats::giveaways($scope, $id),
        ], $viewer['name']);
    }

    /** GET /stats/stream?id=&channel= — one live of this channel in detail. */
    public static function stream(): void
    {
        $ctx  = self::need(self::context());
        $live = ChannelStats::broadcast($ctx['scope'], filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0) ?? self::notFound();

        self::page('stats/stream', ChannelStatsController::streamData($ctx['scope'], $live, $ctx['links']) + $ctx + [
            'info'    => ChannelStats::channel($ctx['scope'], null, ChannelStats::DEFAULT_PERIOD),
        ], ChannelStatsController::streamTitle($live));
    }

    /** GET /stats/categories?days=&q=&channel= */
    public static function categories(): void
    {
        $ctx     = self::need(self::context());
        $days    = ChannelStats::period($_GET['days'] ?? 90);
        $query   = mb_substr(trim(ChannelStats::param('q')), 0, 60);
        $pairs   = CategoryStats::pairs($ctx['scope'], null, $days);
        $summary = CategoryStats::summary($pairs, CategoryStats::people($ctx['scope'], null, $days));

        if ($query !== '') {
            $summary = array_values(array_filter($summary, static fn (array $c): bool => mb_stripos($c['category'], $query) !== false));
        }

        self::page('admin/categories', [
            'days'       => $days,
            'channel'    => $ctx['channel'],
            'q'          => $query,
            'pairs'      => $pairs,
            'summary'    => $summary,
            'twitch'     => TwitchLevel::page(array_column($summary, 'category_id'), $days, TwitchLevel::isPortuguese((int) $ctx['channel'])),
            'switcher'   => null,
            'links'      => $ctx['links'],
            'modChannel' => $ctx['mod'] ? $ctx['channel'] : null,
        ] + $ctx, __('ui.categories.title'));
    }

    /** GET /stats/category?id=&days=&channel= */
    public static function category(): void
    {
        $ctx   = self::need(self::context());
        $days  = ChannelStats::period($_GET['days'] ?? 90);
        $id    = preg_match('/^\d{1,20}$/', ChannelStats::param('id')) === 1 ? ChannelStats::param('id') : '';
        $scope = $ctx['scope'];
        $pairs = array_values(array_filter(CategoryStats::pairs($scope, null, $days), static fn (array $p): bool => $p['category_id'] === $id));

        if ($pairs === []) {
            self::notFound();
        }

        self::page('admin/category', [
            'days'     => $days,
            'id'       => $id,
            'channel'  => $ctx['channel'],
            'pairs'    => $pairs,
            'info'     => CategoryStats::summary($pairs, CategoryStats::people($scope, null, $days))[0],
            'daily'    => CategoryStats::daily($scope, $id, null, $days),
            'overlap'  => CategoryStats::overlap($scope, $id, null, $days),
            'lives'    => CategoryStats::lives($scope, $id, null, $days),
            'viewers'  => CategoryStats::viewers($scope, $id, null, $days),
            'switcher' => null,
            'links'    => $ctx['links'],
        ] + $ctx, $pairs[0]['category']);
    }

    /** GET /stats/global — the averages of all channels, for streamers with a channel (not for moderators or viewers). */
    public static function global(): void
    {
        Auth::requireLogin();
        $ctx = self::context();

        if ($ctx['mod'] || $ctx['own'] === null) {
            self::notFound();
        }

        $global = GlobalStats::page($ctx['own'], ChannelStats::zone());

        View::render('stats/global', $ctx + [
            'days'   => ChannelStats::DEFAULT_PERIOD,
            'global' => $global,
            'twitch' => TwitchLevel::page([TwitchLevel::ALL_CATEGORIES, ...array_column($global['categories'], 'category_id')], GlobalStats::DAYS, TwitchLevel::isPortuguese($ctx['own'])),
        ], __('ui.global_stats.title'));
    }

    /** GET /stats/access — the streamer's moderators with access (not for moderators). */
    public static function access(): void
    {
        Auth::requireLogin();
        $ctx = self::context();

        if ($ctx['mod'] || $ctx['own'] === null) {
            self::notFound();
        }

        View::render('stats/access', $ctx + ['days' => ChannelStats::DEFAULT_PERIOD, 'moderators' => StatsAccess::moderators($ctx['own'])], __('ui.stats_access.title'));
    }

    /** POST /stats/access — lets a Twitch account in. */
    public static function grant(): void
    {
        Auth::requireLogin();
        Csrf::verify();
        $own = self::ownChannel();

        if ($own === null) {
            self::notFound();
        }

        $error = StatsAccess::grant($own, (string) ($_POST['login'] ?? ''));
        flash($error === null ? 'success' : 'error', __($error ?? 'ui.stats_access.granted'));
        redirect('/stats/access');
    }

    /** POST /stats/access/revoke — takes a moderator's access away. */
    public static function revoke(): void
    {
        Auth::requireLogin();
        Csrf::verify();
        $own = self::ownChannel();

        if ($own === null) {
            self::notFound();
        }

        StatsAccess::revoke($own, (string) ($_POST['twitch_user_id'] ?? ''));
        flash('success', __('ui.stats_access.revoked'));
        redirect('/stats/access');
    }

    /**
     * Who is looking and at which channel: the scope (one channel), the
     * links, whether it is a moderator's view, and the channels they may
     * switch between. Sends people who are signed in nowhere to sign in.
     *
     * @return array{scope:?StatsScope, channel:?int, own:?int, mod:bool, links:StatsLinks, channels:list<array>, creator:bool}
     */
    private static function context(): array
    {
        $creator = Auth::user();
        $viewer  = Viewers::current();

        if ($creator === null && $viewer === null) {
            redirect('/viewer/login?back=' . rawurlencode('/stats'));
        }

        ChannelStats::useTimezone((string) ($creator['timezone'] ?? Config::get('app.timezone', 'UTC')));

        $own      = self::ownChannel();
        $channels = [];
        $twitch   = [];

        if ($creator !== null) {
            $connection = TwitchUser::connection((int) $creator['id']);

            if ($connection !== null) {
                $twitch[]   = (string) $connection['twitch_user_id'];
                $channels[] = ['user_id' => (int) $creator['id'], 'name' => (string) ($creator['display_name'] ?: $creator['username']), 'twitch_login' => (string) $connection['twitch_login'], 'own' => true];
            }
        }

        if ($viewer !== null) {
            $twitch[] = (string) $viewer['twitch_user_id'];
        }

        foreach (array_unique($twitch) as $twitchId) {
            foreach (StatsAccess::granted($twitchId) as $g) {
                if (!in_array($g['user_id'], array_column($channels, 'user_id'), true)) {
                    $channels[] = $g + ['own' => false];
                }
            }
        }

        $asked   = filter_input(INPUT_GET, 'channel', FILTER_VALIDATE_INT) ?: null;
        $channel = $asked ?? ($channels[0]['user_id'] ?? null);

        if ($asked !== null && !in_array($asked, array_column($channels, 'user_id'), true)) {
            self::notFound();
        }

        $mod = $channel !== null && $channel !== $own;

        return [
            'scope'    => $channel === null ? null : StatsScope::channel($channel),
            'channel'  => $channel,
            'own'      => $own,
            'mod'      => $mod,
            'links'    => StatsLinks::channel($mod ? $channel : null),
            'channels' => $channels,
            'creator'  => $creator !== null,
        ];
    }

    /** The signed-in streamer's own channel, when their Twitch is connected. */
    private static function ownChannel(): ?int
    {
        $id = Auth::id();

        return $id !== null && TwitchUser::connection($id) !== null ? $id : null;
    }

    /**
     * @param array<string, mixed> $ctx
     * @return array<string, mixed>
     */
    private static function need(array $ctx): array
    {
        if ($ctx['scope'] === null) {
            redirect('/stats');
        }

        return $ctx;
    }

    /** The same answer for a channel or viewer that does not exist and one that is not yours. */
    private static function notFound(): never
    {
        error_page(404);
        exit;
    }

    /**
     * In the app's look for streamers; in the public look for moderators
     * signed in only as viewers.
     *
     * @param array<string, mixed> $data
     */
    private static function page(string $template, array $data, string $title): void
    {
        if ($data['creator']) {
            View::render($template, $data, $title);
        } else {
            View::publicPage($template, $data, $title);
        }
    }
}
