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

        $days    = ChannelStats::period($_GET['days'] ?? 90);
        $channel = filter_input(INPUT_GET, 'channel', FILTER_VALIDATE_INT) ?: null;
        $query   = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60);
        $pairs   = CategoryStats::pairs($channel, $days);
        $summary = CategoryStats::summary($pairs, CategoryStats::people($channel, $days));

        if ($query !== '') {
            $summary = array_values(array_filter($summary, static fn (array $c): bool => mb_stripos($c['category'], $query) !== false));
        }

        View::render('admin/categories', [
            'days'     => $days,
            'channel'  => $channel,
            'q'        => $query,
            'pairs'    => $pairs,
            'summary'  => $summary,
            'switcher' => ChannelStats::switcher(),
        ], __('ui.categories.title'));
    }

    /** GET /admin/categories/view?id=&days=&channel= */
    public static function view(): void
    {
        Auth::requireAdmin();
        ChannelStats::useTimezone(ChannelStatsController::timezone());

        $id      = preg_match('/^\d{1,20}$/', (string) ($_GET['id'] ?? '')) === 1 ? (string) $_GET['id'] : '';
        $days    = ChannelStats::period($_GET['days'] ?? 90);
        $channel = filter_input(INPUT_GET, 'channel', FILTER_VALIDATE_INT) ?: null;
        $all     = CategoryStats::pairs(null, $days);
        $pairs   = array_values(array_filter($all, static fn (array $p): bool => $p['category_id'] === $id));

        if ($pairs === []) {
            flash('error', __('ui.categories.not_found'));
            redirect('/admin/categories?days=' . $days);
        }

        $shown   = $channel === null ? $pairs : array_values(array_filter($pairs, static fn (array $p): bool => $p['user_id'] === $channel));
        $summary = CategoryStats::summary($shown === [] ? $pairs : $shown, CategoryStats::people($channel, $days));

        View::render('admin/category', [
            'days'     => $days,
            'id'       => $id,
            'channel'  => $channel,
            'pairs'    => $pairs,
            'info'     => $summary[0],
            'daily'    => CategoryStats::daily($id, $channel, $days),
            'overlap'  => CategoryStats::overlap($id, $channel, $days),
            'lives'    => CategoryStats::lives($id, $channel, $days),
            'viewers'  => CategoryStats::viewers($id, $channel, $days),
            'switcher' => ChannelStats::switcher(),
        ], $pairs[0]['category'] . ' · ' . __('ui.categories.title'));
    }
}
