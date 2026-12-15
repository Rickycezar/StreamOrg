<?php
declare(strict_types=1);

/**
 * Administration → Channels → audience: one channel's whole audience
 * (search, segments, category, order, pages), every viewer across the
 * channels, and one viewer's participation channel by channel. See
 * AudienceStats.
 */
final class AudienceController
{
    /** GET /admin/channels/audience?id=&days=&q=&show=&cat=&sort=&page= */
    public static function channel(): void
    {
        Auth::requireAdmin();
        ChannelStats::useTimezone(ChannelStatsController::timezone());

        $scope   = StatsScope::admin();
        $id      = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
        $days    = ChannelStats::period($_GET['days'] ?? null);
        $channel = ChannelStats::channel($scope, $id, $days);

        if ($channel === null) {
            flash('error', __('ui.channel_stats.not_found'));
            redirect('/admin/channels?days=' . $days);
        }

        $filters = self::filters();
        $show    = AudienceStats::segment($_GET['show'] ?? 'all');
        $list    = AudienceStats::channelAudience($scope, $id, $days, $filters['q'], $show, $filters['cat'], $filters['sort'], $filters['page']);

        View::render('admin/channel_audience', $filters + [
            'days'       => $days,
            'channel'    => $channel,
            'switcher'   => ChannelStats::switcher($scope),
            'links'      => StatsLinks::admin(),
            'show'       => $show,
            'list'       => $list,
            'categories' => AudienceStats::categoryOptions($scope, $id, $days),
        ], $channel['name'] . ' · ' . __('ui.audience.title'));
    }

    /** GET /admin/viewers?days=&q=&channel=&cat=&sort=&page= */
    public static function index(): void
    {
        Auth::requireAdmin();
        ChannelStats::useTimezone(ChannelStatsController::timezone());

        $scope   = StatsScope::admin();
        $days    = ChannelStats::period($_GET['days'] ?? null);
        $filters = self::filters('watch');
        $channel = filter_input(INPUT_GET, 'channel', FILTER_VALIDATE_INT) ?: null;

        View::render('admin/viewers', $filters + [
            'days'       => $days,
            'channel'    => $channel,
            'list'       => AudienceStats::search($scope, $days, $filters['q'], $channel, $filters['cat'], $filters['sort'], $filters['page']),
            'switcher'   => ChannelStats::switcher($scope),
            'categories' => AudienceStats::categoryOptions($scope, $channel, $days),
        ], __('ui.audience.viewers_title'));
    }

    /** GET /admin/viewers/view?id=&days= — one viewer across the channels. */
    public static function view(): void
    {
        Auth::requireAdmin();
        ChannelStats::useTimezone(ChannelStatsController::timezone());

        $id     = preg_match('/^\d{1,20}$/', ChannelStats::param('id')) === 1 ? ChannelStats::param('id') : '';
        $days   = ChannelStats::period($_GET['days'] ?? 90);
        $scope  = StatsScope::admin();
        $viewer = $id === '' ? null : AudienceStats::viewer($scope, $id);

        if ($viewer === null) {
            flash('error', __('ui.audience.viewer_not_found'));
            redirect('/admin/viewers?days=' . $days);
        }

        View::render('admin/viewer', [
            'days'       => $days,
            'viewer'     => $viewer,
            'channels'   => AudienceStats::channels($scope, $id, $days),
            'daily'      => AudienceStats::daily($scope, $id, $days),
            'categories' => AudienceStats::categories($scope, $id, $days),
            'lives'      => AudienceStats::lives($scope, $id, $days),
            'heat'       => AudienceStats::heat($scope, $id, $days),
            'events'     => AudienceStats::events($scope, $id, $days),
            'giveaways'  => AudienceStats::giveaways($scope, $id),
        ], $viewer['name'] . ' · ' . __('ui.audience.viewers_title'));
    }

    /**
     * The list filters in the address: words, category, order and page.
     *
     * @return array{q:string, cat:string, sort:string, page:int}
     */
    public static function filters(string $sort = 'watch'): array
    {
        $cat = ChannelStats::param('cat');

        return [
            'q'    => mb_substr(trim(ChannelStats::param('q')), 0, 60),
            'cat'  => preg_match('/^\d{1,20}$/', $cat) === 1 ? $cat : '',
            'sort' => AudienceStats::sort($_GET['sort'] ?? $sort, $sort),
            'page' => max(1, min(1000, (int) ($_GET['page'] ?? 1))),
        ];
    }
}
