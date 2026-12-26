<?php
/** @var string $content */
/** @var ?string $pageTitle */
/** @var bool $bare a sign-in style page (View::authPage): never the app's menu, even when signed in */
$user   = Auth::user();
$chrome = empty($bare) ? $user : null;
$layoutPrefs = PreferenceController::all();
$viewMode = PreferenceController::viewMode($layoutPrefs);

$here = '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$isHere = static function (string $path) use ($here): bool {
    return $path === '/' ? $here === '/' : str_starts_with($here, $path);
};

$brand = __('ui.app_name');
$brandSplit = str_contains($brand, 'Org')
    ? [substr($brand, 0, strpos($brand, 'Org')), 'Org']
    : [$brand, ''];

$asset = static fn (string $path): string => url($path) . '?v=' . (@filemtime(dirname(__DIR__) . '/public' . $path) ?: 0);
?>
<!DOCTYPE html>
<html lang="<?= e(Lang::locale()) ?>" class="is-preparing" <?= Themes::htmlAttributes($user) ?> data-view="<?= e($viewMode) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle ? $pageTitle . ' · ' . __('ui.app_name') : __('ui.app_name')) ?></title>
    <link rel="icon" href="<?= e(url('/assets/brand/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="icon" href="<?= e(url('/favicon.ico')) ?>" sizes="16x16 32x32 48x48">
    <link rel="apple-touch-icon" href="<?= e(url('/assets/brand/icon-180.png')) ?>">
    <?php $themeAttrs = Themes::forUser($user); ?>
    <meta name="streamorg-theme" content="<?= e($themeAttrs['light'] . ' ' . $themeAttrs['dark'] . ' ' . $themeAttrs['mode']) ?>">
    <meta name="streamorg-text-size" content="<?= e(Themes::textSize($user)) ?>">
    <script src="<?= e($asset('/assets/theme.js')) ?>"></script>
    <meta name="streamorg-lang" content="<?= e(Lang::locale()) ?>">
    <link rel="stylesheet" href="<?= e($asset('/assets/vendor/tom-select.css')) ?>" data-turbo-track="reload">
    <link rel="stylesheet" href="<?= e($asset('/assets/app.css')) ?>" data-turbo-track="reload">
    <link rel="stylesheet" href="<?= e($asset('/assets/looks.css')) ?>" data-turbo-track="reload">
    <?php if ($chrome === null): ?>
    <link rel="stylesheet" href="<?= e($asset('/assets/transitions.css')) ?>">
    <?php endif; ?>
    <script src="<?= e($asset('/assets/vendor/turbo.js')) ?>" defer data-turbo-track="reload"></script>
    <script src="<?= e($asset('/assets/vendor/tom-select.js')) ?>" defer data-turbo-track="reload"></script>
    <script src="<?= e($asset('/assets/sound.js')) ?>" defer data-turbo-track="reload"></script>
    <script src="<?= e($asset('/assets/app.js')) ?>" defer data-turbo-track="reload"></script>
    <script src="<?= e($asset('/assets/charts.js')) ?>" defer data-turbo-track="reload"></script>
</head>
<body class="<?= $chrome !== null ? 'has-topbar' : '' ?>">
<?php if ($chrome !== null): ?>
<header class="topbar">
    <a class="brand" href="<?= e(url('/dashboard')) ?>">
        <?php require dirname(__DIR__) . '/views/partials/logo.php'; ?>
        <span class="brand-word"><?= e($brandSplit[0]) ?><b><?= e($brandSplit[1]) ?></b></span>
    </a>

    <button type="button" class="navtoggle" id="nav-toggle"
            aria-expanded="false" aria-controls="mainnav"
            aria-label="<?= e(__('ui.action.menu')) ?>">
        <span></span><span></span><span></span>
    </button>

    <nav class="mainnav" id="mainnav" aria-label="<?= e(__('ui.action.menu')) ?>">
        <div class="drawer-head">
            <span class="brand">
                <?php require dirname(__DIR__) . '/views/partials/logo.php'; ?>
                <span class="brand-word"><?= e($brandSplit[0]) ?><b><?= e($brandSplit[1]) ?></b></span>
            </span>
            <button type="button" class="drawer-close" data-close-nav aria-label="<?= e(__('ui.action.close')) ?>">&times;</button>
        </div>
        <?php
        $nav = [
            ['path' => '/dashboard', 'label' => __('ui.nav.dashboard')],
            ['path' => '/stats', 'label' => __('ui.stats.title')],
            [
                'label'    => __('ui.nav.sponsorships'),
                'children' => [
                    '/keys'         => __('ui.nav.vault'),
                    '/keys/given'   => __('ui.nav.given_keys'),
                    '/keys/transfers' => __('ui.nav.key_transfers'),
                    '/keys/bundles' => __('ui.nav.key_bundles'),
                    '/giveaways'    => __('ui.nav.giveaways'),
                    '/negotiations' => __('ui.nav.negotiations'),
                ],
            ],
            [
                'label'    => __('ui.nav.content'),
                'children' => [
                    '/content'   => __('ui.nav.content'),
                    '/collabs'   => __('ui.nav.collabs'),
                    '/streamers' => __('ui.nav.streamers'),
                    '/embargoes' => __('ui.nav.embargoes'),
                ],
            ],
            ['path' => '/catalog', 'label' => __('ui.nav.catalog')],
        ];

        if (Auth::isAdmin()) {
            $nav[] = [
                'label'  => __('ui.nav.admin'),
                'groups' => [
                    __('ui.nav.admin_people') => [
                        '/admin'       => __('ui.label.overview'),
                        '/admin/usage' => __('ui.usage.title'),
                        '/admin/users' => __('ui.nav.users'),
                        '/admin/data'  => __('ui.admin_data.title'),
                        '/admin/channels' => __('ui.channel_stats.title'), '/admin/viewers' => __('ui.audience.viewers_title'), '/admin/categories' => __('ui.categories.title'),
                    ],
                    __('ui.nav.catalog') => [
                        '/admin/games'      => __('ui.nav.games'),
                        '/admin/publishers' => __('ui.nav.publishers'),
                        '/admin/developers' => __('ui.nav.developers'),
                        '/admin/key-sites'  => __('ui.nav.key_sites'),
                        '/admin/import'     => __('ui.nav.import'),
                    ],
                    __('ui.nav.admin_community') => [
                        '/admin/notifications' => __('ui.nav.notifications'),
                        '/admin/winners'       => __('ui.nav.winners'),
                        '/admin/cosmetics'     => __('ui.cosmetics.title'),
                        '/admin/testimonials'  => __('ui.nav.testimonials'),
                    ],
                    __('ui.nav.stream_tools') => [
                        '/admin/bot'      => __('ui.nav.chat_bot'),
                        '/admin/overlays' => __('ui.nav.overlays'),
                        '/admin/stats-ignored' => __('ui.stats_ignored.nav'),
                    ],
                    __('ui.nav.support') => [
                        '/admin/bugs'     => __('ui.nav.bug_tracker'),
                        '/admin/feedback' => __('ui.nav.feedback_inbox'),
                        '/admin/surveys'  => __('ui.nav.surveys'),
                        '/admin/errors'   => __('ui.nav.errors'),
                    ],
                    __('ui.nav.admin_system') => [
                        '/admin/settings' => __('ui.nav.settings'),
                        '/admin/maintenance' => __('ui.maintenance.nav'),
                        '/admin/api'      => __('ui.nav.api_settings'),
                        '/admin/lang'     => __('ui.nav.languages'),
                        '/admin/game-texts' => __('ui.nav.game_texts'),
                        '/admin/emails'   => __('ui.nav.emails'),
                    ],
                ],
            ];
        }

        foreach ($nav as $i => $item):
            if (isset($item['groups'])):
                $paths = array_merge(...array_map('array_keys', array_values($item['groups'])));
                $on    = array_filter($paths, $isHere) !== [];
                ?>
                <div class="navgroup <?= $on ? 'active' : '' ?>">
                    <button type="button" class="navtop" aria-expanded="false"
                            aria-controls="navmenu-<?= $i ?>"><?= e($item['label']) ?></button>
                    <div class="navmenu navmenu-grouped" id="navmenu-<?= $i ?>">
                        <?php foreach ($item['groups'] as $groupLabel => $children): ?>
                            <div class="navmenu-group">
                                <span class="navmenu-heading"><?= e($groupLabel) ?></span>
                                <?php foreach ($children as $childPath => $childLabel):
                                    $childOn = $isHere($childPath) && ($childPath !== '/admin' || $here === '/admin'); ?>
                                    <a href="<?= e(url($childPath)) ?>" class="<?= $childOn ? 'active' : '' ?>"
                                       <?= $childOn ? 'aria-current="page"' : '' ?>><?= e($childLabel) ?></a>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php
                continue;
            endif;

            if (!isset($item['children'])):
                $on = $isHere($item['path']);
                ?>
                <a href="<?= e(url($item['path'])) ?>" class="<?= $on ? 'active' : '' ?>"
                   <?= $on ? 'aria-current="page"' : '' ?>><?= e($item['label']) ?></a>
            <?php
                continue;
            endif;

            $on = false;

            foreach (array_keys($item['children']) as $childPath) {
                $on = $on || $isHere($childPath);
            }
            ?>
            <div class="navgroup <?= $on ? 'active' : '' ?>">
                <button type="button" class="navtop" aria-expanded="false"
                        aria-controls="navmenu-<?= $i ?>"><?= e($item['label']) ?></button>
                <div class="navmenu" id="navmenu-<?= $i ?>">
                    <?php $best = array_reduce(array_keys($item['children']), static fn (?string $best, string $p): ?string => $isHere($p) && strlen($p) > strlen((string) $best) ? $p : $best);
                    foreach ($item['children'] as $childPath => $childLabel):
                        $childOn = $childPath === $best && ($childPath !== '/admin' || $here === '/admin'); ?>
                        <a href="<?= e(url($childPath)) ?>" class="<?= $childOn ? 'active' : '' ?>"
                           <?= $childOn ? 'aria-current="page"' : '' ?>><?= e($childLabel) ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </nav>

    <?php $unreadNotes = Notifications::unreadCount((int) $user['id']); ?>
    <div class="notify" id="notify">
        <button type="button" class="notify-button" id="notify-button" aria-expanded="false" aria-controls="notify-panel"
                aria-haspopup="true" aria-label="<?= e(__('ui.nav.notifications')) ?>" title="<?= e(__('ui.nav.notifications')) ?>"
                data-panel="<?= e(url('/notifications/panel')) ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
            <span class="notify-count" id="notify-count" <?= $unreadNotes > 0 ? '' : 'hidden' ?>><?= $unreadNotes > 99 ? '99+' : $unreadNotes ?></span>
        </button>
        <div class="notify-panel" id="notify-panel" hidden></div>
    </div>

    <?php $menuHandle = ($user['channel_platform_code'] ?? '') === 'twitch' && !empty($user['channel_handle']) ? (string) $user['channel_handle'] : (string) $user['username']; ?>
    <div class="usermenu" id="usermenu">
        <button type="button" class="usermenu-button" id="usermenu-button"
                aria-expanded="false" aria-controls="usermenu-panel" aria-haspopup="true"
                aria-label="<?= e(__('ui.label.user_menu')) ?>">
            <?php $avatarUser = $user; $avatarSize = 'sm'; require dirname(__DIR__) . '/views/partials/avatar.php'; ?>
            <span class="keys-badge" id="keys-badge" title="<?= e(__('ui.label.streamer_mode_on')) ?>"
                  data-on="<?= e(__('ui.label.streamer_mode_off')) ?>" data-off="<?= e(__('ui.label.streamer_mode_on')) ?>">
                <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12s3.5-6 9-6 9 6 9 6-3.5 6-9 6-9-6-9-6zM4 4l16 16"/></svg>
                <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12s3.5-6 9-6 9 6 9 6-3.5 6-9 6-9-6-9-6zM12 14a2 2 0 1 0 0-4 2 2 0 0 0 0 4z"/></svg>
            </span>
            <span class="usermenu-name"><?= e($menuHandle) ?></span>
        </button>

        <div class="usermenu-panel" id="usermenu-panel" hidden>
            <div class="usermenu-head">
                <?php $avatarSize = 'md'; require dirname(__DIR__) . '/views/partials/avatar.php'; ?>
                <span>
                    <strong><?= e($menuHandle) ?></strong>
                    <?php if (!empty($user['display_name'])): ?>
                        <small><?= pii($user['display_name']) ?></small>
                    <?php elseif ($menuHandle !== (string) $user['username']): ?>
                        <small>@<?= e($user['username']) ?></small>
                    <?php endif; ?>
                </span>
            </div>

            <button type="button" id="reveal-toggle" class="usermenu-row reveal-toggle on" aria-pressed="true"
                    title="<?= e(__('ui.label.reveal_toggle_hint')) ?>">
                <span class="usermenu-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 10a4 4 0 1 0-3.9 4H11l1.5 1.5L14 14l1.5 1.5L17 14l2 2M7.5 10.5h.01"/></svg>
                </span>
                <span class="txt"><?= e(__('ui.action.streamer_mode')) ?></span>
                <span class="switch-track"><span class="switch-thumb"></span></span>
            </button>

            <div class="usermenu-row usermenu-mode">
                <span class="usermenu-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9 7 7 0 0 1-9-9z"/></svg>
                </span>
                <span class="segmented small" role="radiogroup" aria-label="<?= e(__('ui.label.theme_mode')) ?>">
                    <?php foreach (Themes::MODES as $mode): ?>
                        <button type="button" role="radio" data-set-mode="<?= e($mode) ?>"
                                aria-checked="<?= $themeAttrs['mode'] === $mode ? 'true' : 'false' ?>"><?= e(__('ui.label.mode_' . $mode)) ?></button>
                    <?php endforeach; ?>
                </span>
            </div>

            <div class="usermenu-row usermenu-mode">
                <span class="usermenu-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/></svg>
                </span>
                <span class="segmented small" role="radiogroup" aria-label="<?= e(__('ui.label.view_mode')) ?>">
                    <?php foreach (['table', 'cards'] as $listView): ?>
                        <button type="button" role="radio" data-set-view="<?= e($listView) ?>"
                                aria-checked="<?= $viewMode === $listView ? 'true' : 'false' ?>"><?= e(__('ui.label.view_' . $listView)) ?></button>
                    <?php endforeach; ?>
                </span>
            </div>

            <a class="usermenu-row" href="<?= e(url('/profile')) ?>">
                <span class="usermenu-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c0-4 4-6 8-6s8 2 8 6"/></svg>
                </span>
                <?= e(__('ui.nav.profile')) ?>
            </a>
            <a class="usermenu-row" href="<?= e(url('/profile/appearance')) ?>">
                <span class="usermenu-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21a9 9 0 1 1 9-9c0 2-1.5 3-3 3h-2a2 2 0 0 0-1 3.7A1.5 1.5 0 0 1 12 21zM7.5 11h.01M10 7h.01M15 7.5h.01"/></svg>
                </span>
                <?= e(__('ui.label.profile_appearance')) ?>
            </a>

            <a class="usermenu-row" href="<?= e(url('/overlays')) ?>">
                <span class="usermenu-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5h18v12H3zM8 21h8M12 17v4M7 9l3 2-3 2M12 13h4"/></svg>
                </span>
                <?= e(__('ui.nav.stream_tools')) ?>
            </a>

            <?php if (TwitchUser::connection((int) $user['id']) !== null || Viewers::forUser((int) $user['id']) !== null): ?>
                <a class="usermenu-row" href="<?= e(url('/prizes')) ?>">
                    <span class="usermenu-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 11h16v10H4zM2 7h20v4H2zM12 7v14M12 7c-2-4-6-4-6-1.5S9 7 12 7zM12 7c2-4 6-4 6-1.5S15 7 12 7z"/></svg>
                    </span>
                    <?= e(__('ui.viewer.area_link')) ?>
                </a>
            <?php endif; ?>

            <?php $supportAttention = SupportCenter::attentionFor((int) $user['id'])['total']; ?>
            <a class="usermenu-row" href="<?= e(url('/support')) ?>">
                <span class="usermenu-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 15.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM5.6 5.6l3.9 3.9M14.5 14.5l3.9 3.9M18.4 5.6l-3.9 3.9M9.5 14.5l-3.9 3.9"/></svg>
                </span>
                <?= e(__('ui.nav.support')) ?>
                <?php if ($supportAttention > 0): ?><span class="usermenu-badge"><?= (int) $supportAttention ?></span><?php endif; ?>
            </a>
            <?php $herePath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH); if (!str_starts_with($herePath, '/support')): ?>
                <a class="usermenu-row" href="<?= e(url('/support/bug?page=' . rawurlencode($herePath))) ?>">
                    <span class="usermenu-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 6V4.5a4 4 0 0 1 8 0V6M6 6h12a1 1 0 0 1 1 1v6a7 7 0 0 1-14 0V7a1 1 0 0 1 1-1zM12 13v6"/></svg>
                    </span>
                    <?= e(__('ui.support.report_here')) ?>
                </a>
            <?php endif; ?>

            <form method="post" action="<?= e(url('/logout')) ?>" data-turbo="false" class="usermenu-logout">
                <?= Csrf::field() ?>
                <button type="submit" class="usermenu-row">
                    <span class="usermenu-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10"/></svg>
                    </span>
                    <?= e(__('ui.action.logout')) ?>
                </button>
            </form>
            <p class="usermenu-version">StreamOrg <?= e(AppVersion::current()) ?></p>
        </div>
    </div>
</header>
<div class="nav-backdrop" id="nav-backdrop" hidden></div>
<?php endif; ?>

<main class="<?= $chrome === null ? 'centered' : '' ?>">
    <?php if (Auth::isAdmin() && Maintenance::on()): ?>
        <div class="maint-banner"><?= e(__('ui.maintenance.banner')) ?> <a href="<?= e(url('/admin/maintenance')) ?>"><?= e(__('ui.maintenance.banner_link')) ?></a></div>
    <?php endif; ?>
    <?php foreach (take_flashes() as $flash): ?>
        <div class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endforeach; ?>

    <?= $content ?>
</main>

<div id="modal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="modal-title">
    <div class="modal-backdrop" data-close-modal></div>
    <div class="modal-panel">
        <div class="modal-head">
            <h2 id="modal-title"></h2>
            <button type="button" class="modal-close" data-close-modal aria-label="<?= e(__('ui.action.close')) ?>">&times;</button>
        </div>
        <div id="modal-body" class="modal-body"></div>
    </div>
</div>

<?php
$globals = [
    'CSRF_TOKEN'        => Csrf::token(),
    'STREAMORG_SESSION' => Auth::clientMarker(),
    'BASE_URL'          => url('/'),
    'STREAMORG_PREFS'   => $layoutPrefs ?: new stdClass(),
    'STREAMORG_TWITCH_L' => [
        'heading'    => __('ui.action.twitch_send'),
        'channel'    => __('ui.label.twitch_channel'),
        'title'      => __('ui.field.title'),
        'now'        => __('ui.label.twitch_now'),
        'category'   => __('ui.label.twitch_category'),
        'keep'       => __('ui.label.twitch_category_keep'),
        'choose'     => __('ui.label.twitch_category_choose'),
        'none_found' => __('ui.message.twitch_no_category'),
        'tags'       => __('ui.label.twitch_tags'),
        'added'      => __('ui.label.twitch_tag_added'),
        'removed'    => __('ui.label.twitch_tag_removed'),
        'no_tags'    => __('ui.label.twitch_no_tags'),
        'too_long'   => __('ui.message.twitch_title_too_long'),
        'send'       => __('ui.action.twitch_send'),
        'cancel'     => __('ui.action.cancel'),
    ],
    'STREAMORG_L'       => [
        'form_failed' => __('ui.message.server_error'), 'loading_page' => __('ui.label.loading_page'),
        'followers_reading' => __('ui.followers.reading'), 'followers_done' => __('ui.followers.done'), 'followers_failed' => __('ui.followers.failed_some'),
        'status' => __('ui.field.status'),   'platform'  => __('ui.field.platform'),
        'scheduled' => __('ui.field.scheduled'), 'deadline' => __('ui.field.deadline'),
        'started' => __('ui.field.started'), 'ended'     => __('ui.field.ended'),
        'peak' => __('ui.field.peak_viewers'), 'avg'     => __('ui.field.avg_viewers'),
        'collab' => __('ui.label.collab'),   'vod'       => __('ui.field.vod_url'),
        'notes' => __('ui.field.notes'),     'created'   => __('ui.field.created_at'),
        'updated' => __('ui.field.updated_at'), 'games'  => __('ui.nav.games'),
        'release' => __('ui.field.release_date'), 'coverage' => __('ui.nav.coverage'),
        'embargo' => __('ui.field.embargo'), 'note'      => __('ui.field.notes'),
        'key' => __('ui.field.key'),         'source'    => __('ui.field.source'),
        'redeem_by' => __('ui.field.redeem_by'), 'edit' => __('ui.action.edit'),
        'reopen' => __('ui.action.reopen'), 'reopen_done_hint' => __('ui.action.reopen_done_hint'), 'reopen_cancelled_hint' => __('ui.action.reopen_cancelled_hint'),
        'undated' => __('ui.label.undated'), 'collaborators' => __('ui.nav.streamers'),
        'conflict_asked' => __('ui.live_conflict.asked'), 'conflict_choose' => __('ui.live_conflict.choose'),
        'conflict_pick' => __('ui.live_conflict.pick'), 'conflict_apply' => __('ui.live_conflict.apply'),
        'conflict_keep' => __('ui.live_conflict.keep'), 'conflict_more' => __('ui.live_conflict.more'),
        'conflict_cannot' => __('ui.live_conflict.cannot'), 'conflict_overlap' => __('ui.live_conflict.overlap'),
        'conflict_asked_again' => __('ui.live_conflict.asked_again'), 'conflict_was' => __('ui.live_conflict.was'),
        'conflict_day_first' => !str_starts_with(Lang::locale(), 'en'),
        'cancel' => __('ui.action.cancel'), 'confirm_anyway' => __('ui.action.confirm_anyway'),
        'activate_sealed_title' => __('ui.activate.sealed_title'), 'activate_sealed' => __('ui.activate.sealed'),
        'activate_title' => __('ui.activate.title'), 'activate_ask' => __('ui.activate.ask'),
        'activate_yes' => __('ui.activate.yes'), 'activate_no' => __('ui.activate.no'), 'activate_blocked' => __('ui.activate.blocked'),
        'embargo_giveaway_title' => __('ui.message.embargo_giveaway_title'),
        'needs_date' => __('ui.label.needs_date'),
        'confirm_delete_title' => __('ui.action.delete'),
        'confirm_delete' => __('ui.message.confirm_delete'),
        'confirm_delete_named' => __('ui.message.confirm_delete_named'),
        'columns' => __('ui.action.columns'), 'peek' => __('ui.action.peek'),
        'more_actions' => __('ui.label.more_actions'), 'list_showing' => __('ui.label.list_showing'), 'no_games' => __('ui.dashboard.no_games'), 'list_more' => __('ui.label.list_more'), 'sort_by' => __('ui.label.sort_by'),
        'on_streamorg' => __('ui.label.on_streamorg'), 'on_streamorg_hint' => __('ui.label.on_streamorg_hint'),
        'move_up' => __('ui.action.move_up'), 'move_down' => __('ui.action.move_down'),
        'columns_hint' => __('ui.message.columns_hint'), 'columns_reset' => __('ui.action.columns_reset'),
        'key_type' => __('ui.field.key_type'), 'content_type' => __('ui.field.content_type'),
        'region' => __('ui.field.region'), 'received' => __('ui.field.received'),
        'key_code' => __('ui.field.key_code'),
        'picker_search' => __('ui.label.picker_search'), 'picker_none' => __('ui.label.picker_none'),
        'picker_games' => __('ui.label.picker_games'), 'picker_clear' => __('ui.action.clear'),
        'activated' => __('ui.field.activated'), 'provenance' => __('ui.field.provenance'),
        'publisher' => __('ui.nav.publishers'), 'developer' => __('ui.nav.developers'),
        'store_url' => __('ui.field.store_url'), 'title' => __('ui.field.title'),
        'negotiation' => __('ui.nav.negotiations'), 'used_in' => __('ui.label.used_in'),
        'giveaway' => __('ui.nav.giveaways'), 'winner' => __('ui.field.winner'),
        'won_at' => __('ui.field.won_at'), 'delivered' => __('ui.field.delivered'),
        'under_embargo_until' => __('ui.label.under_embargo_until'),
        'in_catalog' => __('ui.label.in_catalog'),
        'picker_group_catalog' => __('ui.label.picker_group_catalog'), 'picker_group_add' => __('ui.label.picker_group_add'),
        'picker_add_from' => __('ui.label.picker_add_from'), 'picker_adding' => __('ui.label.picker_adding'), 'picker_searching' => __('ui.label.picker_searching'),
        'picker_add_failed' => __('ui.message.picker_add_failed'),
        'add_games' => CatalogController::canAddGames(),
    ],
];
?>
<script type="application/json" data-globals><?= json_encode($globals, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
</body>
</html>
