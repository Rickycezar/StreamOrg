<?php
/** @var string $greeting @var string $name @var DateTimeImmutable $today @var array $todayItems
 *  @var ?array $streamDay @var bool $hasSchedule @var string $pickStart @var array $backlog
 *  @var array $upcoming @var array $attention @var ?string $twitchLogin @var ?array $onAir
 *  @var list<string> $missingScopes Twitch permissions the site asks for that the streamer's connection lacks
 *  @var string $scopePopup this version, as stored once its missing-permissions popup was shown
 *  @var list<array> $todayStreams today's streams not over yet, each with its items */
$scopeSeen = (PreferenceController::all()['notice.scopes'][0] ?? null) === ($scopePopup ?? '');

$zone  = new DateTimeZone(date_default_timezone_get());
$local = static fn (string $at): DateTimeImmutable => (new DateTimeImmutable($at))->setTimezone($zone);
$clock = static function (DateTimeImmutable $at) use ($today): string {
    $days = (int) round(((new DateTimeImmutable($at->format('Y-m-d'), $at->getTimezone()))->getTimestamp() - $today->getTimestamp()) / 86400);

    return $at->format('H:i') . ($days === 0 ? '' : ' ' . ($days > 0 ? '+' : '−') . abs($days));
};

$dateLabel = sprintf(
    __('ui.dashboard.date_format'),
    __('ui.weekday.' . $today->format('N')),
    (int) $today->format('j'),
    __('ui.month.' . $today->format('n'))
);

$shortcuts = [
    ['/content#new',   'ui.dashboard.new_content',  'M4 6h16v14H4zM4 10h16M9 3v4M15 3v4M12 13v4M10 15h4'],
    ['/keys#new',      'ui.dashboard.new_key',      'M14 10a4 4 0 1 0-3.9 4H11l1.5 1.5L14 14l1.5 1.5L17 14l2 2M7.5 10.5h.01'],
    ['/collabs#new',   'ui.dashboard.new_collab',   'M9 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM3 20c0-3 3-5 6-5s6 2 6 5M18 8v6M15 11h6'],
    ['/embargoes#new', 'ui.dashboard.new_embargo',  'M12 3l9 16H3zM12 10v4M12 17h.01'],
    ['/catalog',       'ui.dashboard.find_game',    'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM21 21l-5-5'],
];

$kindLabel = [
    'content'  => __('ui.nav.content'),
    'embargo'  => __('ui.field.embargo'),
    'deadline' => __('ui.field.deadline'),
    'expiry'   => __('ui.field.redeem_by'),
];
?>
<header class="dash-head">
    <div>
        <h1><?= sprintf(e(__('ui.dashboard.greeting_' . $greeting)), pii($name)) ?></h1>
        <p class="muted"><?= e($dateLabel) ?></p>
    </div>
    <?php $helpPage = 'dashboard'; require __DIR__ . '/partials/help_link.php'; ?>
</header>

<?php if (($missingScopes ?? []) !== []): ?>
    <section class="card scope-nudge" <?= $scopeSeen ? '' : 'data-scope-popup="' . e($scopePopup) . '"' ?>>
        <div>
            <h2><?= e(__('ui.dashboard.scopes_title')) ?></h2>
            <p class="muted small"><?= e(__('ui.dashboard.scopes_text')) ?></p>
            <ul class="small">
                <?php foreach (array_unique(array_map(static fn (string $s): string => __('ui.dashboard.scope_' . str_replace(':', '_', $s)), $missingScopes)) as $what): ?>
                    <li><?= e($what) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div class="scope-nudge-actions">
            <a class="btn primary" href="<?= e(url('/profile/twitch/connect')) ?>" data-turbo="false"><?= e(__('ui.auto_shoutout.locked_permission_fix')) ?></a>
            <button type="button" class="btn" data-close-modal><?= e(__('ui.dashboard.scopes_later')) ?></button>
        </div>
    </section>
<?php endif; ?>

<nav class="shortcuts" aria-label="<?= e(__('ui.dashboard.shortcuts')) ?>">
    <?php foreach ($shortcuts as [$href, $label, $icon]): ?>
        <a class="shortcut" href="<?= e(url($href)) ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="<?= e($icon) ?>"/></svg>
            <span><?= e(__($label)) ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<section class="card today">
    <div class="card-head">
        <h2><?= e(__('ui.dashboard.today_title')) ?></h2>
        <?php if ($onAir !== null): ?>
            <span class="today-onair"><span class="dot"></span><?= e(sprintf(__('ui.dashboard.on_air'), $onAir['category_name'] ?: '—')) ?></span>
        <?php endif; ?>
        <?php if (($todayItems !== [] || $todayStreams !== []) && $backlog !== []): ?>
            <button type="button" class="btn small" data-modal-form="#pick-today"
                    data-modal-title="<?= e(__('ui.dashboard.pick_title')) ?>">+ <?= e(__('ui.dashboard.pick_more')) ?></button>
        <?php endif; ?>
    </div>

    <?php if ($todayItems === [] && $todayStreams === []): ?>
        <div class="day-off">
            <svg class="day-off-art" viewBox="0 0 120 90" aria-hidden="true">
                <circle cx="88" cy="26" r="13" class="sun"/>
                <path d="M10 74c14-8 30-8 44 0s30 8 44 0" class="wave"/>
                <path d="M18 84c12-6 26-6 38 0s26 6 38 0" class="wave soft"/>
                <path d="M40 66V30M40 30c-10 0-16 6-18 12M40 30c10 0 16 6 18 12M40 30c-6-6-14-6-18-4M40 30c6-6 14-6 18-4" class="palm"/>
            </svg>
            <h3><?= e(__('ui.dashboard.day_off_title')) ?></h3>
            <p class="muted"><?= e(__('ui.dashboard.day_off_text')) ?></p>
            <?php if ($streamDay !== null): ?>
                <p class="muted small"><?= e(sprintf(__('ui.dashboard.stream_day_hint'), $streamDay['start'])) ?></p>
            <?php elseif (!$hasSchedule): ?>
                <p class="muted small">
                    <a href="<?= e(url('/profile/defaults')) ?>"><?= e(__('ui.dashboard.set_schedule')) ?></a>
                </p>
            <?php endif; ?>
            <div class="day-off-actions">
                <?php if ($backlog !== []): ?>
                    <button type="button" class="btn primary" data-modal-form="#pick-today"
                            data-modal-title="<?= e(__('ui.dashboard.pick_title')) ?>"><?= e(__('ui.dashboard.pick_content')) ?></button>
                <?php endif; ?>
                <a class="btn<?= $backlog === [] ? ' primary' : '' ?>" href="<?= e(url('/content#new')) ?>"><?= e(__('ui.dashboard.new_content')) ?></a>
            </div>
        </div>
    <?php else: ?>
        <div class="today-streams" data-relative
             data-in="<?= e(__('ui.dashboard.starts_in')) ?>" data-ago="<?= e(__('ui.dashboard.started_ago')) ?>"
             data-now-label="<?= e(__('ui.dashboard.starting_now')) ?>">
            <?php $accordion = count($todayStreams) > 1; ?>
            <?php foreach ($todayStreams as $group):
                $groupTitle = $group['title'] ?? __($group['auto'] ? 'ui.planned_stream.auto' : 'ui.planned_stream.untitled');
                $ownData = !$group['auto'] && ($group['title'] !== null || $group['category_name'] !== null || $group['tags'] !== []);
                $shell = $accordion ? 'details' : 'section'; ?>
                <<?= $shell ?> class="today-stream<?= $group['auto'] ? ' is-auto' : '' ?><?= $group['on_air'] ? ' is-on-air' : '' ?>"<?= $accordion ? ' name="today-streams"' . ($group['open'] ? ' open' : '') : '' ?>>
                    <<?= $accordion ? 'summary' : 'header' ?> class="today-stream-bar">
                        <span class="today-stream-head">
                            <strong><?= e($groupTitle) ?></strong>
                            <span class="today-stream-meta">
                                <span><?= e($clock($group['from'])) ?> – <?= e($clock($group['to'])) ?></span>
                                <?php if ($accordion): ?><span><?= e(sprintf(__(count($group['items']) === 1 ? 'ui.dashboard.contents_one' : 'ui.dashboard.contents_many'), count($group['items']))) ?></span><?php endif; ?>
                                <?php if ($group['on_air']): ?><span class="today-live"><span class="dot"></span><?= e(code_label('stream_status', 'live')) ?></span><?php endif; ?>
                                <?php if ($group['category_name'] !== null): ?><span><?= e($group['category_name']) ?></span><?php endif; ?>
                                <?php foreach ($group['tags'] as $tag): ?><span class="badge"><?= e($tag) ?></span><?php endforeach; ?>
                            </span>
                        </span>
                        <span class="today-stream-actions">
                            <button type="button" class="btn small ghost" data-stream-edit="<?= e($group['key']) ?>"
                                    title="<?= e(__('ui.planned_stream.edit_hint')) ?>"><?= icon_label('edit', __('ui.action.edit')) ?></button>
                            <?php if ($twitchLogin !== null && $ownData): ?>
                                <button type="button" class="btn small" data-stream-twitch="<?= (int) $group['id'] ?>"
                                        title="<?= e(sprintf(__('ui.planned_stream.send_hint'), $twitchLogin)) ?>"><?= e(__('ui.planned_stream.send')) ?></button>
                            <?php elseif ($twitchLogin !== null): ?>
                                <span class="today-stream-send" title="<?= e(__('ui.planned_stream.send_nothing')) ?>">
                                    <button type="button" class="btn small" disabled><?= e(__('ui.planned_stream.send')) ?></button>
                                </span>
                            <?php endif; ?>
                        </span>
                    </<?= $accordion ? 'summary' : 'header' ?>>
                    <div class="today-stream-body">
                    <?php if ($group['items'] === []): ?>
                        <p class="muted small today-stream-empty"><?= e(__('ui.planned_stream.no_contents')) ?></p>
                    <?php else: ?>
                    <div class="today-grid">
                    <?php foreach ($group['items'] as $itemIndex => $item):
                        $start  = $local($item['scheduled_start']);
                        $end    = $item['expected_end'];
                        $status = $item['status'];
                        $canPush = $twitchLogin !== null && $item['platform_code'] === 'twitch' && in_array($status, ['planned', 'live'], true); ?>
                        <article class="today-card status-<?= e($status) ?>">
                            <button type="button" class="today-open content-detail" data-id="<?= (int) $item['id'] ?>">
                                <span class="today-art"<?= $item['art'] ? '' : ' data-empty' ?>>
                                    <?php if ($item['art']): ?><img src="<?= e($item['art']) ?>" alt="" loading="lazy"><?php endif; ?>
                                    <span class="today-time"><?= e($start->format('H:i')) ?></span>
                                    <?php if ($status === 'live'): ?>
                                        <span class="today-live"><span class="dot"></span><?= e(code_label('stream_status', 'live')) ?></span>
                                    <?php elseif ($status !== 'planned'): ?>
                                        <span class="badge today-status"><?= e(code_label('stream_status', $status)) ?></span>
                                    <?php endif; ?>
                                </span>
                                <span class="today-body">
                                    <strong><?= e($item['title']) ?></strong>
                                    <small class="muted"><?= $item['games'] ? game_name($item['games']) : e(__('ui.dashboard.no_games')) ?></small>
                                    <?php if ($item['breaks_embargo']): ?>
                                        <span class="today-flags">
                                            <?php if ($item['breaks_embargo']): ?><span class="badge danger"><?= e(__('ui.label.before_embargo')) ?></span><?php endif; ?>
                                        </span>
                                    <?php endif; ?>
                                </span>
                            </button>
                            <footer class="today-foot">
                                <span class="today-when">
                                    <span class="today-range"><?= e($clock($start)) ?> – <?= e($clock($end)) ?></span>
                                    <?php if ($status === 'live' && $item['actual_start']): ?>
                                        <small class="muted"><?= e(sprintf(__('ui.dashboard.live_since'), $local($item['actual_start'])->format('H:i'))) ?></small>
                                    <?php elseif ($status === 'planned'): ?>
                                        <small class="muted" data-start="<?= $start->getTimestamp() ?>"></small>
                                    <?php endif; ?>
                                </span>
                                <?php if ($item['games']): ?>
                                    <button type="button" class="btn small ghost today-game-info" data-game-info="<?= (int) $item['id'] ?>"
                                            title="<?= e(__('ui.game_info.open_hint')) ?>"><?= icon_label('gamepad', __('ui.game_info.open')) ?></button>
                                <?php endif; ?>
                                <?php if ($canPush): ?>
                                    <span class="today-push">
                                        <?php if ($item['twitch_pushed_at']): ?>
                                            <small class="muted today-sent" title="<?= e(sprintf(__('ui.dashboard.twitch_sent_at'), $twitchLogin)) ?>">
                                                <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5"
                                                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>
                                                <?= e($local($item['twitch_pushed_at'])->format('H:i')) ?>
                                            </small>
                                        <?php endif; ?>
                                        <button type="button" class="btn small twitch-push<?= $status === 'planned' ? ' primary' : '' ?>" data-id="<?= (int) $item['id'] ?>"
                                                title="<?= e(sprintf(__('ui.action.twitch_send_hint'), $twitchLogin)) ?>">
                                            <?= e(__($item['twitch_pushed_at'] ? 'ui.dashboard.twitch_resend' : 'ui.action.twitch_send')) ?>
                                        </button>
                                        <?php if ($status === 'live'):
                                            $hasNext = array_filter(array_slice($group['items'], $itemIndex + 1), static fn (array $i): bool => $i['status'] === 'planned') !== []; ?>
                                            <button type="button" class="btn small" data-content-finish="<?= (int) $item['id'] ?>"
                                                    title="<?= e(__('ui.planned_stream.finish_hint')) ?>"><?= e(__('ui.planned_stream.finish')) ?></button>
                                            <?php if ($hasNext): ?>
                                                <button type="button" class="btn small primary" data-content-finish="<?= (int) $item['id'] ?>" data-then-next
                                                        title="<?= e(__('ui.planned_stream.next_hint')) ?>"><?= e(__('ui.planned_stream.next')) ?></button>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </span>
                                <?php endif; ?>
                            </footer>
                        </article>
                    <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                    </div>
                </<?= $shell ?>>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<div class="chart-grid">
    <section class="card">
        <div class="card-head">
            <h2><?= e(__('ui.dashboard.next_days')) ?></h2>
            <a class="btn small ghost" href="<?= e(url('/content')) ?>"><?= e(__('ui.nav.content')) ?></a>
        </div>
        <?php if ($upcoming === []): ?>
            <p class="empty"><?= e(__('ui.dashboard.next_days_empty')) ?></p>
        <?php else: ?>
            <ul class="upcoming">
                <?php foreach ($upcoming as $row):
                    $at = $local($row['at']); ?>
                    <li>
                        <span class="upcoming-when">
                            <b><?= e(__('ui.weekday_short.' . $at->format('N'))) ?></b>
                            <?= e($at->format(local_date_format('d/m'))) ?>
                        </span>
                        <span class="upcoming-what"><?= e(mb_strimwidth((string) $row['label'], 0, 60, '…')) ?></span>
                        <span class="badge kind-<?= e($row['kind']) ?>"><?= e($kindLabel[$row['kind']] ?? $row['kind']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card undated-card">
        <div class="card-head">
            <h2><?= e(__('ui.dashboard.undated_title')) ?><?php if ($attention['undated'] > 0): ?> <span class="muted">(<?= (int) $attention['undated'] ?>)</span><?php endif; ?></h2>
            <a class="btn small ghost" href="<?= e(url('/content?tab=list&dated=undated')) ?>"><?= e(__('ui.dashboard.undated_all')) ?></a>
        </div>
        <?php if ($backlog === []): ?>
            <p class="empty"><?= e(__('ui.dashboard.undated_empty')) ?></p>
        <?php else: ?>
            <ul class="undated-list icon-actions">
                <?php foreach ($backlog as $item): ?>
                    <li class="undated-row"<?= $item['game_id'] ? row_art($item['art_path'], $item['art_version']) : '' ?>>
                        <button type="button" class="undated-open content-detail" data-id="<?= (int) $item['id'] ?>">
                            <small class="undated-game"><?= $item['games'] ? game_name($item['games']) : e(__('ui.dashboard.no_games')) ?></small>
                            <strong class="undated-title"><?= e($item['title']) ?></strong>
                        </button>
                        <?php if ($item['deadline']): ?>
                            <span class="badge undated-due" title="<?= e(__('ui.field.deadline') . ' ' . fmt_date($item['deadline'])) ?>"><?= e(fmt_datetime($item['deadline'], 'd/m')) ?></span>
                        <?php endif; ?>
                        <button type="button" class="btn small" data-modal-form="#pick-today" data-pick-only="<?= (int) $item['id'] ?>"
                                data-modal-title="<?= e(__('ui.dashboard.pick_one_title')) ?>"><?= icon_label('calendar', __('ui.dashboard.add_today')) ?></button>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<?php if ($backlog !== []): ?>
<div id="pick-today" class="pick-today hidden" data-date="<?= e($today->format('Y-m-d')) ?>">
    <?php if ($todayStreams !== []): ?>
        <label class="pick-time">
            <span><?= e(__('ui.dashboard.pick_live')) ?></span>
            <select data-pick-live>
                <?php foreach ($todayStreams as $group): ?>
                    <option value="<?= (int) $group['id'] ?>"<?= $group['open'] ? ' selected' : '' ?>>
                        <?= e(($group['title'] ?? '') !== '' ? $group['title'] : __($group['auto'] ? 'ui.planned_stream.auto' : 'ui.planned_stream.untitled')) ?>
                        · <?= e(fmt_datetime($group['start'], 'H:i')) ?>–<?= e(fmt_datetime($group['end'], 'H:i')) ?>
                    </option>
                <?php endforeach; ?>
                <option value=""><?= e(__('ui.dashboard.pick_new_live')) ?></option>
            </select>
        </label>
        <p class="muted small" data-pick-live-hint><?= e(__('ui.dashboard.pick_live_hint')) ?></p>
    <?php endif; ?>
    <label class="pick-time" data-pick-time-row>
        <span><?= e(__('ui.dashboard.pick_at')) ?></span>
        <input type="time" value="<?= e($pickStart) ?>" data-pick-time required>
    </label>
    <p class="muted small"><?= e(__('ui.dashboard.pick_hint')) ?></p>
    <ul class="pick-list">
        <?php foreach ($backlog as $item): ?>
            <li>
                <button type="button" class="pick-item" data-pick-id="<?= (int) $item['id'] ?>">
                    <?php if ($item['thumb']): ?>
                        <img class="picker-cover" src="<?= e($item['thumb']) ?>" alt="">
                    <?php else: ?>
                        <span class="picker-cover"></span>
                    <?php endif; ?>
                    <span class="pick-text">
                        <strong><?= e($item['title']) ?></strong>
                        <small class="muted"><?= $item['games'] ? game_name($item['games']) : e(__('ui.dashboard.no_games')) ?></small>
                    </span>
                    <?php if ($item['deadline']): ?>
                        <span class="badge"><?= e(__('ui.field.deadline')) ?> <?= e(fmt_date($item['deadline'])) ?></span>
                    <?php endif; ?>
                    <span class="pick-go" aria-hidden="true">→</span>
                </button>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>
