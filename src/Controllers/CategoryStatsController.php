<?php
declare(strict_types=1);

/**
 * Administration → Categories: the Twitch categories played on the
 * channels (or one channel), how each did against the channel's own level,
 * and one category in detail. See CategoryStats.
 */
final class CategoryStatsController
{
    /** GET /admin/categories?days=&channel=&q= */
    public static function index(): void
    {
        Auth::requireAdmin();
        ChannelStats::useTimezone(ChannelStatsController::timezone());

        $scope   = StatsScope::admin();
        $days    = ChannelStats::period($_GET['days'] ?? 90);
        $channel = filter_input(INPUT_GET, 'channel', FILTER_VALIDATE_INT) ?: null;
        $query   = mb_substr(trim(ChannelStats::param('q')), 0, 60);
        $pairs   = CategoryStats::pairs($scope, $channel, $days);
        $summary = CategoryStats::summary($pairs, CategoryStats::people($scope, $channel, $days));

        if ($query !== '') {
            $summary = array_values(array_filter($summary, static fn (array $c): bool => mb_stripos($c['category'], $query) !== false));
        }

        View::render('admin/categories', [
            'days'     => $days,
            'channel'  => $channel,
            'q'        => $query,
            'pairs'    => $pairs,
            'summary'  => $summary,
            'twitch'   => TwitchLevel::page(array_column($summary, 'category_id'), $days, $channel === null || TwitchLevel::isPortuguese($channel)),
            'switcher' => ChannelStats::switcher($scope),
            'links'    => StatsLinks::admin(),
        ], __('ui.categories.title'));
    }

    /** GET /admin/categories/view?id=&days=&channel= */
    public static function view(): void
    {
        Auth::requireAdmin();
        ChannelStats::useTimezone(ChannelStatsController::timezone());

        $id      = preg_match('/^\d{1,20}$/', ChannelStats::param('id')) === 1 ? ChannelStats::param('id') : '';
        $days    = ChannelStats::period($_GET['days'] ?? 90);
        $channel = filter_input(INPUT_GET, 'channel', FILTER_VALIDATE_INT) ?: null;
        $scope   = StatsScope::admin();
        $all     = CategoryStats::pairs($scope, null, $days);
        $pairs   = array_values(array_filter($all, static fn (array $p): bool => $p['category_id'] === $id));

        if ($pairs === []) {
            flash('error', __('ui.categories.not_found'));
            redirect('/admin/categories?days=' . $days);
        }

        $shown   = $channel === null ? $pairs : array_values(array_filter($pairs, static fn (array $p): bool => $p['user_id'] === $channel));
        $summary = CategoryStats::summary($shown === [] ? $pairs : $shown, CategoryStats::people($scope, $channel, $days));

        View::render('admin/category', [
            'days'     => $days,
            'id'       => $id,
            'channel'  => $channel,
            'pairs'    => $pairs,
            'info'     => $summary[0],
            'daily'    => CategoryStats::daily($scope, $id, $channel, $days),
            'overlap'  => CategoryStats::overlap($scope, $id, $channel, $days),
            'lives'    => CategoryStats::lives($scope, $id, $channel, $days),
            'viewers'  => CategoryStats::viewers($scope, $id, $channel, $days),
            'switcher' => ChannelStats::switcher($scope),
            'links'    => StatsLinks::admin(),
        ], $pairs[0]['category'] . ' · ' . __('ui.categories.title'));
    }
}
