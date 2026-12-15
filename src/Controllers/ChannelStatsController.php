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
