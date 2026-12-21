<?php
/**
 * A key picker (rows from KeyPicker::rows): a search that ignores accents
 * and case over game, platform, source and bundle name; filters by
 * status, platform, source, type and content; keys grouped by game, with the
 * game's picture and a "select all" per game; a bundle as one item
 * listing its keys; how many are chosen, with "only chosen" and
 * "clear". The checkboxes are named $name and post the keys' ids (a
 * bundle posts its first key, which brings the rest). Quick filters keep
 * the games with more than one key, or the keys still sealed (always
 * shown, greyed out with a note when no key here fits). Game keys,
 * StreamOrg looks and (where they can go: giveaways and direct gifts,
 * never transfers) custom prizes sit on tabs of their own, shown when
 * there is more than one kind. With $single, one choice only (radios):
 * a key posts $name, a custom prize $customName.
 *
 * @var list<array> $rows @var string $name @var list<int> $picked
 * @var ?list<array> $custom CustomPrizes::available(), or null where they cannot go
 * @var ?string $customName @var ?bool $single
 */
$picked     ??= [];
$custom     ??= null;
$customName ??= 'custom[]';
$single     ??= false;
$input      = $single ? 'radio' : 'checkbox';
$plain  = static fn (string $text): string => mb_strtolower(trim($text));
$facets = ['status' => [], 'platform' => [], 'source' => [], 'key_type' => [], 'content_type' => []];

foreach ($rows as $row) {
    foreach ($row['bundle']['keys'] ?? [$row] as $k) {
        $facets['status'][$k['status']] = code_label('key_status', $k['status']);
        $facets['platform'][$k['platform']] = code_label('game_platform', $k['platform']);
        $facets['source'][$k['source']] = code_label('key_platform', $k['source']);
        $facets['key_type'][$k['key_type']] = code_label('key_type', $k['key_type']);
        $facets['content_type'][$k['content_type']] = code_label('content_type', $k['content_type']);
    }
}

$groups = [];

foreach ($rows as $row) {
    $groupKey = isset($row['bundle']) ? 'b' . $row['id'] : 'g' . $row['game_id'];
    $groups[$groupKey] ??= ['bundle' => $row['bundle'] ?? null, 'title' => $row['bundle']['label'] ?? $row['title'], 'thumb' => $row['thumb'], 'items' => [], 'kind' => !empty($row['look']) ? 'looks' : 'games'];
    $groups[$groupKey]['items'][] = $row;
}

$tabs = array_filter([
    'games'  => count(array_filter($rows, static fn (array $r): bool => empty($r['look']))),
    'looks'  => count(array_filter($rows, static fn (array $r): bool => !empty($r['look']))),
    'custom' => count($custom ?? []),
]);
$firstTab = (string) (array_key_first($tabs) ?? 'games');
$hasMany   = array_filter($groups, static fn (array $g): bool => !$g['bundle'] && count($g['items']) > 1) !== [];
$hasSealed = array_filter($rows, static fn (array $r): bool => array_filter(array_column($r['bundle']['keys'] ?? [$r], 'sealed')) !== []) !== [];

$line = static fn (array $k): string => implode(' · ', array_filter([
    code_label('game_platform', $k['platform']),
    code_label('key_platform', $k['source']),
    code_label('key_type', $k['key_type']),
    $k['content_type'] === 'dlc' ? code_label('content_type', 'dlc') : null,
    $k['status'] !== 'available' ? code_label('key_status', $k['status']) : null,
    $k['expires_at'] ? sprintf(__('ui.label.redeem_by_date'), fmt_date($k['expires_at'])) : null,
]));
$attrs = static function (array $keys) use ($plain): string {
    $out = '';

    foreach (['status', 'platform', 'source', 'key_type', 'content_type'] as $facet) {
        $out .= ' data-' . str_replace('_', '-', $facet) . '="' . e(implode(' ', array_unique(array_column($keys, $facet)))) . '"';
    }

    return $out;
};
?>
<div class="key-pick" data-key-pick data-kind="<?= e($firstTab) ?>"<?= $single ? ' data-single' : '' ?>>
    <?php if (count($tabs) > 1): ?>
        <div class="segmented key-pick-tabs" role="radiogroup" aria-label="<?= e(__('ui.label.vault_kind')) ?>">
            <?php foreach ($tabs as $tab => $n): ?>
                <button type="button" role="radio" aria-checked="<?= $tab === $firstTab ? 'true' : 'false' ?>" data-key-pick-tab="<?= e($tab) ?>">
                    <?= e(__('ui.key_pick.tab_' . $tab)) ?> <small class="muted">(<?= (int) $n ?>)</small>
                </button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="key-pick-box">
    <div class="key-pick-tools">
        <input type="search" placeholder="<?= e(__('ui.key_pick.search')) ?>" data-key-pick-search aria-label="<?= e(__('ui.key_pick.search')) ?>">
        <?php foreach ($facets as $facet => $options): if (count($options) < 2) continue; asort($options); ?>
            <select data-key-pick-filter="<?= e(str_replace('_', '-', $facet)) ?>" aria-label="<?= e(__('ui.key_pick.filter_' . $facet)) ?>">
                <option value=""><?= e(__('ui.key_pick.filter_' . $facet)) ?></option>
                <?php foreach ($options as $value => $label): ?>
                    <option value="<?= e((string) $value) ?>"><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endforeach; ?>
        <?php foreach (['many' => $hasMany, 'sealed' => $hasSealed] as $flag => $any): ?>
            <label class="inline key-pick-flag<?= $any ? '' : ' is-empty' ?>" title="<?= e(__('ui.key_pick.flag_' . $flag . '_' . ($any ? 'hint' : 'none'))) ?>">
                <input type="checkbox" data-key-pick-flag="<?= $flag ?>"<?= $any ? '' : ' disabled' ?>> <span><?= e(__('ui.key_pick.flag_' . $flag)) ?></span>
            </label>
        <?php endforeach; ?>
    </div>
    <div class="key-pick-status">
        <span data-key-pick-count data-template="<?= e(__('ui.key_pick.chosen')) ?>"></span>
        <?php if (!$single): ?>
            <label class="inline"><input type="checkbox" data-key-pick-only> <?= e(__('ui.key_pick.only_chosen')) ?></label>
        <?php endif; ?>
        <button type="button" class="btn small ghost" data-key-pick-clear><?= e(__('ui.key_pick.clear')) ?></button>
    </div>
    <div class="key-pick-list">
        <?php foreach ($groups as $group): $bundle = $group['bundle']; ?>
            <section class="key-pick-group<?= $bundle ? ' is-bundle' : '' ?>" data-key-pick-group data-kind="<?= e($group['kind']) ?>">
                <header>
                    <?php if ($group['thumb']): ?><img src="<?= e($group['thumb']) ?>" alt="" loading="lazy"><?php else: ?><span class="key-pick-thumb"></span><?php endif; ?>
                    <span class="key-pick-title">
                        <?php if ($bundle): ?><span class="badge"><?= e(__('ui.bundle.badge')) ?></span> <?php endif; ?>
                        <?= game_name($group['title'], true) ?>
                        <small class="muted"><?= e(sprintf(__($bundle ? 'ui.key_pick.bundle_keys' : 'ui.key_pick.keys'), $bundle ? count($bundle['keys']) : count($group['items']))) ?></small>
                    </span>
                    <?php if (!$single && !$bundle && count($group['items']) > 1): ?>
                        <button type="button" class="btn small ghost" data-key-pick-all><?= e(__('ui.key_pick.all')) ?></button>
                    <?php endif; ?>
                </header>
                <ul>
                    <?php foreach ($group['items'] as $item): $keys = $item['bundle']['keys'] ?? [$item]; ?>
                        <li data-key-pick-item data-search="<?= e($plain(implode(' ', array_merge(array_column($keys, 'title'), [$group['title']], array_map(static fn (array $k): string => code_label('game_platform', $k['platform']) . ' ' . code_label('key_platform', $k['source']), $keys))))) ?>"<?= $attrs($keys) ?><?= !$bundle && count($group['items']) > 1 ? ' data-many' : '' ?><?= array_filter(array_column($keys, 'sealed')) ? ' data-sealed' : '' ?>>
                            <label>
                                <input type="<?= $input ?>" name="<?= e($name) ?>" value="<?= (int) $item['id'] ?>" data-key-count="<?= count($keys) ?>"<?= in_array((int) $item['id'], $picked, true) ? ' checked' : '' ?>>
                                <span>
                                    <?php if ($bundle): ?>
                                        <?php foreach ($keys as $k): ?>
                                            <span class="key-pick-line"><strong><?= game_name($k['title'], true) ?></strong> <small class="muted"><?= e($line($k)) ?></small></span>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <span class="key-pick-line"><?= e($line($item)) ?></span>
                                    <?php endif; ?>
                                    <?php if (array_filter(array_column($keys, 'sealed'))): ?><span class="badge ok"><?= e(__('ui.transfer.sealed')) ?></span><?php endif; ?>
                                </span>
                            </label>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
        <?php if ($custom !== null && $custom !== []): ?>
            <section class="key-pick-group" data-key-pick-group data-kind="custom">
                <ul>
                    <?php foreach ($custom as $c): ?>
                        <li data-key-pick-item data-search="<?= e($plain($c['title'] . ' ' . __('ui.custom_prize.kind_' . $c['kind']))) ?>">
                            <label class="key-pick-custom">
                                <input type="<?= $input ?>" name="<?= e($customName) ?>" value="<?= (int) $c['id'] ?>" data-key-count="1">
                                <?= View::partial('keys/_custom_look', ['image' => CustomPrizes::imageUrl($c['image_path'], $c['image_updated_at']), 'icon' => $c['icon']]) ?>
                                <span><strong><?= e($c['title']) ?></strong> <small class="muted"><?= e(__('ui.custom_prize.kind_' . $c['kind'])) ?></small></span>
                            </label>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
        <p class="empty" data-key-pick-none hidden><?= e(__('ui.key_pick.none')) ?></p>
    </div>
    </div>
</div>
