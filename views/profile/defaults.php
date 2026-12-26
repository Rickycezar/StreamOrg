<?php
/**
 * @var array $user @var array<int, array{start: string, end: ?string}> $schedule
 * @var int $contentMinutes @var list<array{id:int, prefix:string, is_default:bool, kind:string}> $prefixes
 * @var list<array{id:int, name:string, value:int}> $counters @var string $collabPrefix @var list<string> $titleOrder
 * @var array{category:array{0:?string, 1:?string}, tags:list<string>, title:?string, pin:?string} $live what a new stream starts with (LiveDefaults)
 */
$remove = '<button type="button" class="btn small" data-row-remove aria-label="' . e(__('ui.action.delete')) . '">×</button>';

$prefixRow = static function (string $key, string $text, bool $default, string $kind = 'prefix') use ($remove): string {
    $kinds = '';

    foreach (ContentDefaults::KINDS as $option) {
        $kinds .= '<label><input type="radio" name="prefix[' . e($key) . '][kind]" value="' . $option . '"' . ($kind === $option ? ' checked' : '') . '>'
            . '<span>' . e(__('ui.label.affix_' . $option)) . '</span></label>';
    }

    return '<div class="prefix-row row-item">'
        . '<span class="affix-kind" role="radiogroup" aria-label="' . e(__('ui.label.affix_where')) . '">' . $kinds . '</span>'
        . '<input type="text" name="prefix[' . e($key) . '][text]" value="' . e($text) . '" maxlength="' . ContentDefaults::PREFIX_MAX . '" placeholder="' . e(__('ui.label.prefix_example')) . '" aria-label="' . e(__('ui.field.title_prefix')) . '">'
        . '<label class="prefix-default"><input type="checkbox" name="prefix[' . e($key) . '][default]" value="1"' . ($default ? ' checked' : '') . '> ' . e(__('ui.label.use_by_default')) . '</label>'
        . '<button type="button" class="btn small" data-row-up title="' . e(__('ui.action.move_up')) . '" aria-label="' . e(__('ui.action.move_up')) . '">↑</button>'
        . $remove
        . '</div>';
};

$counterRow = static function (string $key, ?array $counter) use ($remove): string {
    return '<div class="counter-row row-item">'
        . ($counter !== null ? '<input type="hidden" name="counter[' . e($key) . '][id]" value="' . (int) $counter['id'] . '">' : '')
        . '<span class="counter-name"><span>{</span><input type="text" name="counter[' . e($key) . '][name]" value="' . e($counter['name'] ?? '') . '" maxlength="20" pattern="[a-z][a-z0-9_]{0,19}" placeholder="' . e(__('ui.label.counter_name_example')) . '" autocomplete="off" aria-label="' . e(__('ui.field.counter_name')) . '"><span>}</span></span>'
        . '<label class="counter-value"><span>' . e(__('ui.field.counter_value')) . '</span><input type="number" name="counter[' . e($key) . '][value]" value="' . (int) ($counter['value'] ?? 0) . '" min="0" max="' . TitleCounters::VALUE_MAX . '"></label>'
        . '<label class="counter-per" title="' . e(__('ui.label.counter_per_hint')) . '"><span>' . e(__('ui.field.counter_per')) . '</span><select name="counter[' . e($key) . '][per]">'
        . implode('', array_map(static fn (string $per): string => '<option value="' . $per . '"' . (($counter['per'] ?? 'stream') === $per ? ' selected' : '') . '>' . e(__('ui.label.counter_per_' . $per)) . '</option>', TitleCounters::PER))
        . '</select></label>'
        . $remove
        . '</div>';
};
?>
<section class="card">
    <div class="card-head">
        <h2><?= e(__('ui.label.stream_schedule')) ?></h2>
        <span class="muted small"><?= e(sprintf(__('ui.label.n_stream_days'), count($schedule))) ?></span>
    </div>
    <p class="muted small"><?= e(__('ui.message.stream_schedule_explain')) ?></p>

    <form method="post" action="<?= e(url('/profile/defaults')) ?>" class="subform" data-schedule-form>
        <?= Csrf::field() ?>
        <div class="schedule">
            <div class="schedule-head" aria-hidden="true">
                <span></span>
                <span><?= e(__('ui.field.starts_at')) ?></span>
                <span><?= e(__('ui.field.ends_at')) ?></span>
            </div>
            <?php for ($day = 1; $day <= 7; $day++):
                $on = isset($schedule[$day]); ?>
                <div class="schedule-day<?= $on ? ' on' : '' ?>">
                    <label class="schedule-toggle">
                        <input type="checkbox" name="day[<?= $day ?>][on]" value="1" <?= $on ? 'checked' : '' ?>>
                        <span><?= e(__('ui.weekday.' . $day)) ?></span>
                    </label>
                    <input type="time" name="day[<?= $day ?>][start]"
                           value="<?= e($schedule[$day]['start'] ?? StreamSchedule::FALLBACK_START) ?>"
                           aria-label="<?= e(__('ui.weekday.' . $day) . ' · ' . __('ui.field.starts_at')) ?>">
                    <input type="time" name="day[<?= $day ?>][end]"
                           value="<?= e($schedule[$day]['end'] ?? '') ?>"
                           aria-label="<?= e(__('ui.weekday.' . $day) . ' · ' . __('ui.field.ends_at')) ?>">
                </div>
            <?php endfor; ?>
        </div>
        <p class="muted small"><?= e(__('ui.message.stream_schedule_end_hint')) ?></p>

        <button type="submit" class="btn primary"><?= e(__('ui.action.save')) ?></button>
    </form>
</section>

<section class="card" id="lives">
    <div class="card-head">
        <h2><?= e(__('ui.live_defaults.title')) ?></h2>
        <?php $helpPage = 'defaults'; require dirname(__DIR__) . '/partials/help_link.php'; ?>
    </div>
    <p class="muted small"><?= e(__('ui.live_defaults.explain')) ?></p>

    <form method="post" action="<?= e(url('/profile/defaults/lives')) ?>" class="subform live-defaults">
        <?= Csrf::field() ?>
        <div class="grid">
            <label>
                <span><?= e(__('ui.field.twitch_category')) ?></span>
                <select name="category_id" data-picker="categories" data-placeholder="<?= e(__('ui.planned_stream.no_category')) ?>">
                    <option value=""><?= e(__('ui.planned_stream.no_category')) ?></option>
                    <?php if ($live['category'][0] !== null): ?>
                        <option value="<?= e($live['category'][0]) ?>" selected><?= e((string) $live['category'][1]) ?></option>
                    <?php endif; ?>
                </select>
                <small class="muted"><?= e(__('ui.live_defaults.category_hint')) ?></small>
            </label>
            <label>
                <span><?= e(__('ui.planned_stream.tags')) ?></span>
                <input type="text" name="tags" value="<?= e(implode(', ', $live['tags'])) ?>" maxlength="300" placeholder="<?= e(__('ui.live_defaults.tags_placeholder')) ?>" autocomplete="off"
                       data-tag-picker data-max="<?= PlannedStreams::TAGS_MAX ?>" data-tag-length="<?= PlannedStreams::TAG_MAX ?>"
                       data-source-channel="<?= e(__('ui.planned_stream.tags_source_channel')) ?>" data-source-history="<?= e(__('ui.planned_stream.tags_source_history')) ?>"
                       data-source-category="<?= e(__('ui.planned_stream.tags_source_category')) ?>" data-add="<?= e(__('ui.planned_stream.tags_add')) ?>"
                       data-full="<?= e(sprintf(__('ui.planned_stream.tags_full'), PlannedStreams::TAGS_MAX)) ?>"
                       data-invalid="<?= e(sprintf(__('ui.planned_stream.error_tag'), '%s', PlannedStreams::TAG_MAX)) ?>" data-twice="<?= e(__('ui.planned_stream.tags_twice')) ?>">
                <small class="muted"><?= e(__('ui.live_defaults.tags_hint')) ?></small>
            </label>
        </div>

        <?= View::partial('content/title_field', [
            'prefixes'  => $prefixes,
            'value'     => (string) ($live['title'] ?? ''),
            'plannedId' => 0,
            'required'  => false,
        ]) ?>
        <p class="muted small"><?= e(__('ui.live_defaults.title_hint')) ?></p>

        <label>
            <span><?= e(__('ui.live_defaults.pin')) ?></span>
            <textarea name="pin_message" rows="2" maxlength="<?= PlannedStreams::PIN_MAX ?>" placeholder="<?= e(__('ui.label.pin_placeholder')) ?>"><?= e((string) ($live['pin'] ?? '')) ?></textarea>
            <small class="muted"><?= e(__('ui.live_defaults.pin_hint')) ?></small>
        </label>

        <button type="submit" class="btn primary"><?= e(__('ui.action.save')) ?></button>
    </form>
</section>

<section class="card">
    <div class="card-head">
        <h2><?= e(__('ui.label.content_defaults')) ?></h2>
        <?php $helpPage = 'defaults'; require dirname(__DIR__) . '/partials/help_link.php'; ?>
    </div>

    <form method="post" action="<?= e(url('/profile/defaults/content')) ?>" class="subform" data-prefix-form>
        <?= Csrf::field() ?>
        <label class="narrow">
            <span><?= e(__('ui.field.content_length')) ?></span>
            <span class="input-suffix">
                <input type="number" name="content_minutes" required step="5"
                       min="<?= ContentDefaults::MIN_MINUTES ?>" max="<?= ContentDefaults::MAX_MINUTES ?>"
                       value="<?= $contentMinutes ?>">
                <span class="muted"><?= e(__('ui.label.unit_minutes')) ?></span>
            </span>
            <small class="muted"><?= e(__('ui.message.content_length_hint')) ?></small>
        </label>

        <fieldset class="inset" data-rows-scope>
            <legend><?= e(__('ui.field.title_prefixes')) ?></legend>
            <p class="muted small"><?= e(__('ui.message.title_prefixes_hint')) ?></p>
            <div class="prefix-rows" data-rows="prefix">
                <?php foreach ($prefixes as $i => $p): ?>
                    <?= $prefixRow((string) $i, $p['prefix'], $p['is_default'], $p['kind']) ?>
                <?php endforeach; ?>
                <?= $prefixRow((string) count($prefixes), '', false) ?>
            </div>
            <template data-row-template="prefix"><?= $prefixRow('__KEY__', '', false) ?></template>
            <button type="button" class="btn small" data-row-add="prefix">+ <?= e(__('ui.action.add_prefix')) ?></button>
        </fieldset>

        <fieldset class="inset">
            <legend><?= e(__('ui.field.title_order')) ?></legend>
            <p class="muted small"><?= e(__('ui.message.title_order_hint')) ?></p>
            <?= View::partial('content/title_order', ['order' => $titleOrder, 'field' => true]) ?>
        </fieldset>

        <label class="collab-prefix">
            <span><?= e(__('ui.field.collab_prefix')) ?></span>
            <span class="input-suffix">
                <input type="text" name="collab_prefix" value="<?= e($collabPrefix) ?>" maxlength="<?= ContentDefaults::COLLAB_PREFIX_MAX ?>" placeholder="ft." autocomplete="off">
                <span class="muted collab-prefix-example" data-collab-example>
                    <?= e(trim($collabPrefix . ' @hoku_xx, @eulink')) ?>
                </span>
            </span>
            <small class="muted"><?= e(__('ui.message.collab_prefix_hint')) ?></small>
        </label>

        <fieldset class="inset" data-rows-scope>
            <legend><?= e(__('ui.field.counters')) ?></legend>
            <p class="muted small"><?= e(__('ui.message.counters_hint')) ?></p>
            <div class="counter-rows" data-rows="counter">
                <?php foreach ($counters as $i => $c): ?>
                    <?= $counterRow((string) $i, $c) ?>
                <?php endforeach; ?>
                <?php if ($counters === []): ?><?= $counterRow('0', null) ?><?php endif; ?>
            </div>
            <template data-row-template="counter"><?= $counterRow('__KEY__', null) ?></template>
            <button type="button" class="btn small" data-row-add="counter">+ <?= e(__('ui.action.add_counter')) ?></button>
        </fieldset>

        <button type="submit" class="btn primary"><?= e(__('ui.action.save')) ?></button>
    </form>
</section>
