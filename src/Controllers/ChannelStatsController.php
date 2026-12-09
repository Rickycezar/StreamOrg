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

        $days     = ChannelStats::period($_GET['days'] ?? null);
        $channels = ChannelStats::channels($days);
        $earlier  = ChannelStats::channels($days, $days);
        $totals   = ['chatters' => ChannelStats::people($days)] + ChannelStats::totals($channels);
        $before   = ['chatters' => ChannelStats::people($days, $days)] + ChannelStats::totals($earlier) + ['by_user' => array_column($earlier, null, 'user_id')];

        View::render('admin/channels', [
            'days'     => $days,
            'channels' => $channels,
            'totals'   => $totals,
            'before'   => $before,
            'daily'    => ChannelStats::daily(null, $days),
        ], __('ui.channel_stats.title'));
    }

    /** GET /admin/channels/view?id=&days= — one channel in detail. */
    public static function view(): void
    {
        Auth::requireAdmin();
        ChannelStats::useTimezone(self::timezone());

        $id      = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
        $days    = ChannelStats::period($_GET['days'] ?? null);
        $channel = ChannelStats::channel($id, $days);

        if ($channel === null) {
            flash('error', __('ui.channel_stats.not_found'));
            redirect('/admin/channels?days=' . $days);
        }

        View::render('admin/channel', [
            'days'     => $days,
            'channel'  => $channel,
            'switcher' => ChannelStats::switcher(),
            'stats'    => self::stats($id, $days, $channel, true),
        ], $channel['name'] . ' · ' . __('ui.channel_stats.title'));
    }

    /**
     * Everything partials/channel_stats shows for one channel; the account
     * part only for administrators ($withAccount). ChannelStats::useTimezone()
     * must have been called.
     *
     * @param array<string, mixed> $channel ChannelStats::channel()
     * @return array<string, mixed>
     */
    public static function stats(int $userId, int $days, array $channel, bool $withAccount): array
    {
        $timezone   = self::timezone();
        $prev       = ChannelStats::channel($userId, $days, $days);
        $broadcasts = ChannelStats::broadcasts($userId, $days);
        $heat       = ChannelStats::heatmap($broadcasts, $timezone);
        $categories = ChannelStats::categories($userId, $days);
        $audience   = ChannelStats::audience($userId, $days);

        return [
            'c'          => $channel,
            'prev'       => $prev,
            'days'       => $days,
            'daily'      => ChannelStats::daily($userId, $days),
            'broadcasts' => $broadcasts,
            'heat'       => $heat,
            'categories' => $categories,
            'audience'   => $audience,
            'events'     => ChannelStats::events($userId, $days),
            'giveaways'  => ChannelStats::giveaways($userId, $days),
            'insights'   => ChannelStats::insights($channel, ChannelStats::comparable('avg_viewers', $days) ? $prev : null, $broadcasts, $heat, $categories, $audience),
            'account'    => $withAccount ? ChannelStats::account($userId, $days) : null,
            'links'      => $withAccount,
        ];
    }

    /** The signed-in person's time zone, for days and hours. */
    public static function timezone(): string
    {
        return ChannelStats::timezone((string) (Auth::user()['timezone'] ?? Config::get('app.timezone', 'UTC')));
    }
}
