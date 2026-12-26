<?php
declare(strict_types=1);

/**
 * Administration → Channels: every connected Twitch channel's numbers for
 * a period against the period before, and one channel in detail with a
 * switcher between channels. See ChannelStats.
 */
final class ChannelStatsController
{
    /** GET /admin/channels?days= */
    public static function index(): void
    {
        Auth::requireAdmin();
        ChannelStats::useTimezone(self::timezone());

        $scope    = StatsScope::admin();
        $days     = ChannelStats::period($_GET['days'] ?? null);
        $channels = ChannelStats::channels($scope, $days);
        $earlier  = ChannelStats::channels($scope, $days, $days);
        $totals   = ['chatters' => ChannelStats::people($scope, $days)] + ChannelStats::totals($channels);
        $before   = ['chatters' => ChannelStats::people($scope, $days, $days)] + ChannelStats::totals($earlier) + ['by_user' => array_column($earlier, null, 'user_id')];

        View::render('admin/channels', [
            'days'     => $days,
            'channels' => $channels,
            'totals'   => $totals,
            'before'   => $before,
            'daily'    => ChannelStats::daily($scope, null, $days),
        ], __('ui.channel_stats.title'));
    }

    /** GET /admin/channels/view?id=&days= — one channel in detail. */
    public static function view(): void
    {
        Auth::requireAdmin();
        ChannelStats::useTimezone(self::timezone());

        $id      = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
        $days    = ChannelStats::period($_GET['days'] ?? null);
        $scope   = StatsScope::admin();
        $channel = ChannelStats::channel($scope, $id, $days);

        if ($channel === null) {
            flash('error', __('ui.channel_stats.not_found'));
            redirect('/admin/channels?days=' . $days);
        }

        View::render('admin/channel', [
            'days'     => $days,
            'channel'  => $channel,
            'switcher' => ChannelStats::switcher($scope),
            'stats'    => self::stats($scope, $id, $days, $channel, StatsLinks::admin()),
        ], $channel['name'] . ' · ' . __('ui.channel_stats.title'));
    }

    /**
     * GET /admin/channels/followers?id=&show= — the channel's followers
     * crossed with its viewers of the last StatsFollowers::PERIOD_DAYS, the
     * raiders of that time, and the follower lists to load.
     */
    public static function followers(): void
    {
        Auth::requireAdmin();
        ChannelStats::useTimezone(self::timezone());

        $id      = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
        $days    = StatsFollowers::PERIOD_DAYS;
        $scope   = StatsScope::admin();
        $channel = ChannelStats::channel($scope, $id, $days);

        if ($channel === null) {
            flash('error', __('ui.channel_stats.not_found'));
            redirect('/admin/channels');
        }

        $show = in_array($_GET['show'] ?? '', FollowersReport::SHOWS, true) ? (string) $_GET['show'] : 'not';

        View::render('admin/channel_followers', [
            'channel'  => $channel,
            'switcher' => ChannelStats::switcher($scope),
            'lists'    => StatsFollowers::channels($id),
            'report'   => FollowersReport::build($id, self::timezone()),
            'show'     => $show,
            'timezone' => self::timezone(),
        ], sprintf(__('ui.followers.title'), $channel['name']));
    }

    /** GET /admin/channels/stream?id= — one live in detail. */
    public static function stream(): void
    {
        Auth::requireAdmin();
        ChannelStats::useTimezone(self::timezone());

        $scope = StatsScope::admin();
        $live  = ChannelStats::broadcast($scope, filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0);

        if ($live === null) {
            error_page(404);
        }

        View::render('stats/stream', self::streamData($scope, $live, StatsLinks::admin()) + [
            'info'    => ChannelStats::channel($scope, $live['user_id'], ChannelStats::DEFAULT_PERIOD),
        ], self::streamTitle($live));
    }

    /**
     * What stats/stream shows for one live, within $scope.
     *
     * @param array<string, mixed> $live ChannelStats::broadcast()
     * @return array<string, mixed>
     */
    public static function streamData(StatsScope $scope, array $live, StatsLinks $links): array
    {
        $before = StreamStats::before($scope, $live);
        $around = StreamStats::neighbours($scope, $live);
        $detail = StreamStats::detail($scope, $live);

        return [
            'live'     => $live,
            'before'   => $before,
            'around'   => $around,
            'detail'   => $detail,
            'twitch'   => ['portuguese' => TwitchLevel::isPortuguese((int) $live['user_id']), 'rows' => TwitchLevel::stream($scope, $live, $detail['categories'])],
            'insights' => StreamInsights::for($scope, $live, $before, $detail, $around),
            'links'    => $links,
        ];
    }

    /** A live's page title: its date and title. */
    public static function streamTitle(array $live): string
    {
        return fmt_datetime($live['started_at'], 'd/m/Y') . ' · ' . ($live['title'] !== '' ? mb_strimwidth($live['title'], 0, 60, '…') : __('ui.stream_stats.title'));
    }

    /**
     * POST /admin/channels/followers/load (JSON) — reads the next pages of
     * one channel's follower list; start=1 starts it over first.
     */
    public static function followersLoad(): void
    {
        Auth::requireAdmin();
        Csrf::verify(true);

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0;

        if ($id <= 0 || !TwitchUser::hasScope($id, TwitchUser::FOLLOWERS_SCOPE)) {
            json_response(['ok' => false, 'error' => __('ui.followers.not_readable')], 422);
        }

        if (($_POST['start'] ?? '') === '1') {
            StatsFollowers::start($id, (int) Auth::id());
        }

        json_response(['ok' => true] + (StatsFollowers::step($id) ?? []));
    }

    /**
     * Everything partials/channel_stats shows for one channel, within
     * $scope; the account part only in Administration. ChannelStats::useTimezone()
     * must have been called.
     *
     * @param array<string, mixed> $channel ChannelStats::channel()
     * @return array<string, mixed>
     */
    public static function stats(StatsScope $scope, int $userId, int $days, array $channel, StatsLinks $links): array
    {
        $userId = $scope->only($userId);
        $timezone   = self::timezone();
        $prev       = ChannelStats::channel($scope, $userId, $days, $days);
        $broadcasts = ChannelStats::broadcasts($scope, $userId, $days);
        $heat       = ChannelStats::heatmap($broadcasts, $timezone);
        $categories = ChannelStats::categories($scope, $userId, $days);
        $audience   = ChannelStats::audience($scope, $userId, $days);

        return [
            'c'          => $channel,
            'prev'       => $prev,
            'days'       => $days,
            'daily'      => ChannelStats::daily($scope, $userId, $days),
            'broadcasts' => $broadcasts,
            'heat'       => $heat,
            'categories' => $categories,
            'audience'   => $audience,
            'events'     => ChannelStats::events($scope, $userId, $days),
            'giveaways'  => ChannelStats::giveaways($scope, $userId, $days),
            'insights'   => ChannelStats::insights($channel, ChannelStats::comparable('avg_viewers', $days) ? $prev : null, $broadcasts, $heat, $categories, $audience),
            'account'    => $links->isAdmin() ? ChannelStats::account($scope, $userId, $days) : null,
            'links'      => $links,
        ];
    }

    /** The signed-in person's time zone, for days and hours. */
    public static function timezone(): string
    {
        return ChannelStats::timezone((string) (Auth::user()['timezone'] ?? Config::get('app.timezone', 'UTC')));
    }
}
