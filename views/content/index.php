<?php
/** @var array $counts @var int $thisWeek @var array $backlog
 *  @var array $content @var array<int, array{path:string, updated_at:string}> $contentArt @var array $filters @var array $statuses @var array $platforms
 *  @var array $keys @var array $keySources @var array $gamePlatforms @var list<string> $tagSources
 *  @var list<array{code:string, uses_game_tag:bool}> $sponsors @var list<string> $titleOrder
 *  @var ?string $twitchLogin @var array $schedule @var bool $twitchCategories
 *  @var int $contentMinutes @var list<array{id:int, prefix:string, is_default:bool}> $prefixes
 *  @var array<string, array{base:int, dates:list<array{0:int, 1:int}>}> $timeline counters and the content they number
 *  @var string $collabPrefix the word before collab guests ("ft.")
 *  @var array{state:string, synced:int, last:?string} $twitchSchedule */

/** A key as the content forms list it: platform, type, status, site and its redeem-by date. */
$keyLabel = static fn (array $k): string => code_label('game_platform', $k['platform_code']) . ' · '
    . code_label('key_type', $k['key_type']) . ' · '
    . code_label('key_status', $k['status']) . ' · '
    . code_label('key_platform', $k['source_code'])
    . ($k['expires_at'] ? ' · ' . __('ui.label.redeem_by') . ' ' . fmt_date($k['expires_at']) : '');
?>
<?php
$archivedStatuses = ['done', 'cancelled'];
$activeRows   = array_values(array_filter($content, static fn (array $r): bool => !in_array($r['status'], $archivedStatuses, true)));
$archiveSearch = trim((string) ($_GET['aq'] ?? ''));
$archivedRows = array_values(array_filter($content, static fn (array $r): bool => in_array($r['status'], $archivedStatuses, true)
    && ($archiveSearch === '' || mb_stripos((string) $r['title'], $archiveSearch) !== false || mb_stripos((string) $r['games'], $archiveSearch) !== false)));
$listStatuses = array_values(array_diff($statuses, $archivedStatuses));
$tab = in_array($_GET['tab'] ?? '', ['calendar', 'list', 'archived'], true)
    ? (string) $_GET['tab']
    : ($archiveSearch !== '' ? 'archived' : null) ?? ($filters['status'] !== [] && array_diff($filters['status'], $archivedStatuses) === [] ? 'archived'
        : (array_filter($filters, static fn ($v): bool => $v !== '' && $v !== null && $v !== []) !== [] ? 'list' : 'calendar'));
$filterActive = array_filter($filters, static fn ($v): bool => $v !== '' && $v !== []) !== [];
?>
<div class="page-head">
    <h1><?= e(__('ui.nav.content')) ?></h1>
    <?php $helpPage = 'content'; require dirname(__DIR__) . '/partials/help_link.php'; ?>
    <button type="button" class="btn primary" data-new data-modal-form="#add-content"
            data-modal-title="<?= e(__('ui.action.add_content')) ?>"><?= e(__('ui.action.add_content')) ?></button>
</div>

<?php
$vendor = static fn (string $file): string => url('/assets/vendor/' . $file)
    . '?v=' . (@filemtime(dirname(__DIR__, 2) . '/public/assets/vendor/' . $file) ?: 0);
$fcLocale = strtolower(Lang::locale()) === 'pt-br' ? 'pt-br' : 'en';
?>
<?= View::partial('partials/tabs', ['name' => 'content', 'active' => $tab, 'tabs' => [
    'calendar' => __('ui.label.tab_calendar'),
    'list'     => __('ui.label.tab_list'),
    'archived' => __('ui.label.tab_archived'),
]]) ?>

<div data-tab-panel="calendar" <?= $tab === 'calendar' ? '' : 'hidden' ?>>
<section class="card planner"
         data-planner
         data-fc-src="<?= e($vendor('fullcalendar.js')) ?>"
         <?php if ($fcLocale !== 'en'): ?>data-fc-locale-src="<?= e($vendor('fullcalendar-' . $fcLocale . '.js')) ?>"<?php endif; ?>
         data-locale="<?= e($fcLocale) ?>"
         data-now="<?= e((new DateTimeImmutable())->format('Y-m-d\TH:i:s')) ?>"
         data-events-url="<?= e(url('/content/calendar')) ?>"
         data-streams-url="<?= e(url('/content/streams')) ?>"
         data-stream-labels="<?= e(json_encode([
             'new' => __('ui.planned_stream.new_button'), 'untitled' => __('ui.planned_stream.untitled'),
             'auto' => __('ui.planned_stream.auto'), 'rail_hint' => __('ui.planned_stream.rail_hint'),
             'auto_hint' => __('ui.planned_stream.auto_rail_hint'), 'edit_hint' => __('ui.planned_stream.edit_hint'),
             'board' => __('ui.planned_stream.board'), 'no_stream' => __('ui.planned_stream.no_stream'),
             'drop_here' => __('ui.planned_stream.drop_here'), 'refused' => __('ui.planned_stream.refused'), 'proposed' => __('ui.message.together_move_title'),
             'resize_hint' => __('ui.planned_stream.resize_hint'), 'drag_hint' => __('ui.planned_stream.drag_hint'),
             'drop_day' => __('ui.planned_stream.drop_day'), 'drop_undated' => __('ui.planned_stream.drop_undated'),
             'fixed_hint' => __('ui.planned_stream.fixed_hint'),
         ])) ?>"
         data-schedule="<?= e(json_encode((object) $schedule)) ?>"
         data-default-start="<?= e(StreamSchedule::FALLBACK_START) ?>"
         data-content-minutes="<?= $contentMinutes ?>">
    <?php if ($twitchLogin !== null): ?>
        <div class="planner-bar">
            <span class="muted small" data-twitch-schedule-status><?= e(TwitchSchedule::describe($twitchSchedule)) ?></span>
            <?php if ($twitchSchedule['state'] === 'reconnect'): ?>
                <a class="btn small" href="<?= e(url('/profile/twitch/connect')) ?>" data-turbo="false"><?= e(__('ui.action.twitch_reconnect')) ?></a>
            <?php else: ?>
                <button type="button" class="btn small twitch-schedule-send"><?= e(__('ui.action.twitch_schedule_send')) ?></button>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <div class="planner-layout">
        <div class="planner-calendar" id="planner-calendar">
            <div class="skeleton-calendar" aria-hidden="true">
                <div class="skeleton-calendar-head">
                    <span class="skeleton skeleton-line" style="width: 90px"></span>
                    <span class="skeleton skeleton-line" style="width: 160px"></span>
                    <span class="skeleton skeleton-line" style="width: 120px"></span>
                </div>
                <div class="skeleton-calendar-grid">
                    <?php for ($i = 0; $i < 42; $i++): ?><span class="skeleton"></span><?php endfor; ?>
                </div>
            </div>
        </div>

        <aside class="planner-backlog" id="planner-backlog">
            <h3><?= e(__('ui.label.undated')) ?> <span class="muted" data-backlog-count>(<?= count($backlog) ?>)</span></h3>
            <p class="muted small"><?= e(__('ui.message.planner_drag_hint')) ?></p>

            <div class="backlog-list">
                <?php foreach ($backlog as $row): ?>
                    <?php $item = ContentController::plannerItem($row); ?>
                    <div class="backlog-item undated-row" data-id="<?= (int) $row['id'] ?>"
                         data-event="<?= e(json_encode($item, JSON_UNESCAPED_UNICODE)) ?>"<?= $item['extendedProps']['art'] ? ' data-row-art style="--row-art: url(&quot;' . e($item['extendedProps']['art']) . '&quot;)"' : '' ?>>
                        <span class="undated-open">
                            <small class="undated-game"><?= $row['games'] ? game_name($row['games']) : e(__('ui.dashboard.no_games')) ?></small>
                            <strong class="undated-title"><?= e($row['title']) ?></strong>
                        </span>
                        <?php if ($row['deadline']): ?>
                            <span class="badge undated-due" title="<?= e(__('ui.field.deadline') . ' ' . fmt_date($row['deadline'])) ?>"><?= e((string) $item['extendedProps']['deadlineShort']) ?></span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <p class="empty backlog-empty <?= $backlog === [] ? '' : 'hidden' ?>"><?= e(__('ui.message.planner_backlog_empty')) ?></p>
            </div>
        </aside>
    </div>
</section>
</div>

<div data-tab-panel="list" <?= $tab === 'list' ? '' : 'hidden' ?>>
<section class="tiles">
    <?php foreach ($listStatuses as $status): ?>
        <a class="tile <?= $filters['status'] === [$status] ? 'active' : '' ?>"
           href="<?= e(url('/content?status=' . $status)) ?>">
            <span class="tile-value"><?= (int) ($counts[$status] ?? 0) ?></span>
            <span class="tile-label"><?= e(code_label('stream_status', $status)) ?></span>
        </a>
    <?php endforeach; ?>

    <a class="tile" href="<?= e(url('/embargoes')) ?>" title="<?= e(__('ui.label.embargoed_hint')) ?>">
        <span class="tile-value"><?= (int) $embargoed ?></span>
        <span class="tile-label"><?= e(__('ui.label.embargoed')) ?></span>
    </a>

    <a class="tile <?= $filters['dated'] === 'undated' ? 'active' : '' ?>"
       href="<?= e(url('/content?dated=undated')) ?>" title="<?= e(__('ui.label.undated_hint')) ?>">
        <span class="tile-value"><?= (int) $undated ?></span>
        <span class="tile-label"><?= e(__('ui.label.undated')) ?></span>
    </a>

    <a class="tile <?= $filters['show'] === 'conflicts' ? 'active' : '' ?>"
       href="<?= e(url('/content?show=conflicts')) ?>" title="<?= e(__('ui.label.conflicts_hint')) ?>">
        <span class="tile-value <?= $warningTotal > 0 ? 'danger' : '' ?>"><?= (int) $warningTotal ?></span>
        <span class="tile-label"><?= e(__('ui.label.conflicts')) ?></span>
    </a>

    <a class="tile total <?= $filters['show'] === 'week' ? 'active' : '' ?>" href="<?= e(url('/content?show=week')) ?>">
        <span class="tile-value"><?= $thisWeek ?></span>
        <span class="tile-label"><?= e(__('ui.label.this_week')) ?></span>
    </a>
</section>

<form class="card filters" method="get" action="<?= e(url('/content')) ?>" data-filters>
    <input type="hidden" name="tab" value="list">
    <?php if ($filters['show'] !== ''): ?><input type="hidden" name="show" value="<?= e($filters['show']) ?>"><?php endif; ?>
    <?= View::partial('partials/filter_search', ['value' => $filters['q']]) ?>
    <?= View::partial('partials/filter_select', [
        'name' => 'status', 'label' => __('ui.field.status'), 'selected' => $filters['status'],
        'options' => array_combine($listStatuses, array_map(static fn ($s) => code_label('stream_status', $s), $listStatuses)),
    ]) ?>
    <?= View::partial('partials/filter_select', [
        'name' => 'platform', 'label' => __('ui.field.platform'), 'selected' => $filters['platform'],
        'options' => array_combine($platforms, array_map(static fn ($p) => code_label('streaming_platform', $p), $platforms)),
    ]) ?>
    <?= View::partial('partials/filter_select', [
        'name' => 'dated', 'label' => __('ui.field.scheduled'), 'selected' => $filters['dated'], 'multiple' => false,
        'options' => ['dated' => __('ui.label.dated'), 'undated' => __('ui.label.undated')],
    ]) ?>
    <?= View::partial('partials/filter_actions', ['clear' => '/content?tab=list', 'active' => $filterActive]) ?>
</form>

<section class="card">
    <div class="card-head">
        <h2><?= e(__('ui.nav.content')) ?> (<?= count($activeRows) ?>)</h2>
    </div>

    <form id="add-content" class="subform hidden content-form" method="post" action="<?= e(url('/content')) ?>">
        <?= Csrf::field() ?>
        <fieldset class="form-section">
            <legend><?= e(__('ui.label.section_content')) ?></legend>
            <div class="title-block">
                <?= View::partial('content/title_field', [
                    'prefixes' => $prefixes,
                    'value'    => ContentDefaults::newTitle($prefixes)['value'],
                    'caret'    => ContentDefaults::newTitle($prefixes)['caret'],
                    'streamId' => null,
                    'order'    => $titleOrder,
                ]) ?>
            </div>
            <div class="grid">
                <label>
                    <span><?= e(__('ui.field.platform')) ?></span>
                    <select name="platform" required>
                        <?php foreach ($platforms as $platform): ?>
                            <option value="<?= e($platform) ?>" <?= $platform === 'twitch' ? 'selected' : '' ?>>
                                <?= e(code_label('streaming_platform', $platform)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span><?= e(__('ui.field.status')) ?></span>
                    <select name="status">
                        <?php foreach ($statuses as $status): ?>
                            <option value="<?= e($status) ?>"><?= e(code_label('stream_status', $status)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
        </fieldset>

        <fieldset class="form-section">
            <legend><?= e(__('ui.label.section_credits')) ?></legend>
            <div class="grid">
                <?= View::partial('content/sponsor_field', ['sponsors' => $tagSources, 'selected' => '']) ?>
                <label>
                    <span><?= e(__('ui.nav.collabs')) ?> <small class="muted"><?= e(__('ui.label.optional')) ?></small></span>
                    <select name="collab_id" id="content-collab" data-content-collab>
                        <option value=""><?= e(__('ui.label.no_collab')) ?></option>
                        <?php foreach ($collabs as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= e($c['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
        </fieldset>

        <fieldset class="form-section">
            <legend><?= e(__('ui.label.section_game')) ?></legend>
            <div class="grid">
                <label class="grow">
                    <span><?= e(__('ui.field.game')) ?> <small class="muted"><?= e(__('ui.label.optional')) ?></small></span>
                    <select name="game_id" id="content-game" data-picker="games" data-game-touch data-content-game
                            data-placeholder="<?= e(__('ui.label.no_game')) ?>">
                        <option value=""><?= e(__('ui.label.no_game')) ?></option>
                    </select>
                </label>
                <?php if ($twitchCategories): ?>
                    <label class="grow">
                        <span><?= e(__('ui.field.twitch_category')) ?> <small class="muted"><?= e(__('ui.label.optional')) ?></small></span>
                        <select name="category_id" data-picker="categories" data-placeholder="<?= e(__('ui.label.category_from_game')) ?>">
                            <option value=""><?= e(__('ui.label.category_from_game')) ?></option>
                        </select>
                    </label>
                <?php endif; ?>

                <label class="grow">
                    <span><?= e(__('ui.field.key')) ?> <small class="muted"><?= e(__('ui.label.optional')) ?></small></span>
                    <select name="game_key_id" id="content-key" data-content-key disabled>
                        <option value=""><?= e('—') ?></option>
                    </select>
                </label>

                <label data-content-embargo-field>
                    <span><?= e(__('ui.field.embargo')) ?> <small class="muted"><?= e(__('ui.label.per_game')) ?></small></span>
                    <input type="datetime-local" name="embargo_until" id="content-embargo" data-content-embargo
                           data-default="<?= e($defaultEmbargo) ?>" disabled>
                    <small class="muted"><?= e(__('ui.label.embargo_default')) ?></small>
                </label>
            </div>

            <div class="inline-actions">
                <button type="button" class="btn small" data-toggle="#inline-key" data-inline-key-open>+ <?= e(__('ui.action.new_key')) ?></button>
            </div>

            <fieldset id="inline-key" class="inset hidden">
                <legend><?= e(__('ui.action.new_key')) ?></legend>
                <p class="muted small"><?= e(__('ui.message.inline_key_hint')) ?></p>
                <div class="grid">
                    <label>
                        <span><?= e(__('ui.field.platform')) ?></span>
                        <select id="inline-key-platform">
                            <?php foreach ($gamePlatforms as $platform): ?>
                                <option value="<?= e($platform) ?>" <?= $platform === 'pc_steam' ? 'selected' : '' ?>>
                                    <?= e(code_label('game_platform', $platform)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        <span><?= e(__('ui.field.source')) ?></span>
                        <select id="inline-key-source">
                            <?php foreach ($keySources as $source): ?>
                                <option value="<?= e($source) ?>"><?= e(code_label('key_platform', $source)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        <span><?= e(__('ui.field.key_type')) ?></span>
                        <select id="inline-key-type">
                            <?php foreach (KeysController::KEY_TYPES as $type): ?>
                                <option value="<?= e($type) ?>"><?= e(code_label('key_type', $type)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        <span><?= e(__('ui.field.content_type')) ?></span>
                        <select id="inline-key-content">
                            <?php foreach (['game', 'dlc'] as $type): ?>
                                <option value="<?= e($type) ?>"><?= e(code_label('content_type', $type)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        <span><?= e(__('ui.field.status')) ?></span>
                        <select id="inline-key-status">
                            <?php foreach ($keyStatuses as $st): ?>
                                <option value="<?= e($st) ?>"><?= e(code_label('key_status', $st)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        <span><?= e(__('ui.field.redeem_by')) ?> <small class="muted"><?= e(__('ui.label.optional')) ?></small></span>
                        <input type="datetime-local" id="inline-key-expires">
                    </label>
                    <label class="grow">
                        <span><?= e(__('ui.field.key_code')) ?></span>
                        <span class="keyfield">
                            <input type="text" id="inline-key-code" class="key-field masked"
                                   autocomplete="off" spellcheck="false">
                        </span>
                    </label>
                </div>
                <button type="button" class="btn" id="inline-key-save"><?= e(__('ui.action.save_key')) ?></button>
                <span id="inline-key-result" class="muted small"></span>
            </fieldset>
        </fieldset>

        <fieldset class="form-section">
            <legend><?= e(__('ui.label.section_when')) ?></legend>
            <?= View::partial('content/when_fields', [
                'start' => '', 'minutes' => $contentMinutes, 'deadline' => $defaultDeadline, 'streamId' => null, 'isNew' => true,
            ]) ?>
        </fieldset>

        <fieldset class="form-section">
            <legend><?= e(__('ui.field.notes')) ?></legend>
            <label>
                <span class="visually-hidden"><?= e(__('ui.field.notes')) ?></span>
                <textarea name="notes" rows="2"></textarea>
            </label>
            <?= View::partial('content/pin_field', ['value' => '']) ?>
        </fieldset>

        <div class="card-actions">
            <button type="submit" class="btn primary"><?= e(__('ui.action.save')) ?></button>
            <button type="button" class="btn" data-close-modal><?= e(__('ui.action.cancel')) ?></button>
        </div>
    </form>

    <?php $rows = $activeRows; $archivedSet = false; require __DIR__ . '/list_table.php'; ?>
</section>
</div>

<div data-tab-panel="archived" <?= $tab === 'archived' ? '' : 'hidden' ?>>
<section class="card">
    <div class="card-head">
        <h2><?= e(__('ui.label.tab_archived')) ?> (<?= count($archivedRows) ?>)</h2>
    </div>
    <p class="muted small"><?= e(__('ui.label.archived_hint')) ?></p>
    <form class="filters archive-search" method="get" action="<?= e(url('/content')) ?>" data-filters>
        <input type="hidden" name="tab" value="archived">
        <?= View::partial('partials/filter_search', ['value' => $archiveSearch, 'name' => 'aq']) ?>
        <?= View::partial('partials/filter_actions', ['clear' => '/content?tab=archived', 'active' => $archiveSearch !== '']) ?>
    </form>
    <?php if ($archivedRows === [] && $archiveSearch !== ''): ?>
        <p class="empty"><?= e(__('ui.label.archive_no_match')) ?></p>
    <?php else: $rows = $archivedRows; $archivedSet = true; require __DIR__ . '/list_table.php'; endif; ?>
</section>
</div>

<?php
$pageGlobals = [
    'STREAMORG_TITLE_TIMELINE' => (object) $timeline,
    'STREAMORG_COLLAB_PREFIX'  => $collabPrefix,
    'STREAMORG_SPONSORS' => array_map(static fn (array $s): array => [
        'code'     => $s['code'],
        'label'    => code_label('key_platform', $s['code']),
        'game_tag' => (bool) $s['uses_game_tag'],
    ], $sponsors),
    'STREAMORG_KEYS' => array_map(static fn (array $k): array => [
        'id'      => (int) $k['id'],
        'game_id' => (int) $k['game_id'],
        'label'   => $keyLabel($k),
        'expires' => $k['expires_at'],
        'source'  => $k['source_code'],
    ], $keys),
    'STREAMORG_GAMES' => new stdClass(),
    'STREAMORG_COLLABS' => (object) array_reduce($collabs, static function (array $carry, array $c): array {
        $carry[(string) $c['id']] = [
            'cast'     => $c['cast_names'] ? explode('|', (string) $c['cast_names']) : [],
            'platform' => $c['platform_code'],
            'at'       => $c['proposed_at'] ? substr(str_replace(' ', 'T', (string) $c['proposed_at']), 0, 16) : null,
            'title'    => $c['title'],
        ];
        return $carry;
    }, []),
    'STREAMORG_PRESELECT_COLLAB' => $preselect,
    'STREAMORG_EMBARGOES' => (object) array_map(
        static fn (?string $d): string => $d === null ? '' : substr(str_replace(' ', 'T', $d), 0, 16),
        $embargoByGame
    ),
];
?>
<script type="application/json" data-globals><?= json_encode($pageGlobals, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
