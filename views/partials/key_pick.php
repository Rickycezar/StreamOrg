<?php
/**
 * A key picker (rows from KeyPicker::rows): a search that ignores accents
 * and case over game, platform, source and bundle name; filters by
 * status, platform, source, type and content; keys grouped by game, with the
 * game's picture and a "select all" per game; a bundle as one item
 * listing its keys; how many are chosen, with "only chosen" and
 * "clear". The checkboxes are named $name and post the keys' ids (a
 * bundle posts its first key, which brings the rest).
 *
 * @var list<array> $rows @var string $name @var list<int> $picked
 */
$picked ??= [];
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
    $groups[$groupKey] ??= ['bundle' => $row['bundle'] ?? null, 'title' => $row['bundle']['label'] ?? $row['title'], 'thumb' => $row['thumb'], 'items' => []];
    $groups[$groupKey]['items'][] = $row;
}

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
<div class="key-pick" data-key-pick>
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
    </div>
    <div class="key-pick-status">
        <span data-key-pick-count data-template="<?= e(__('ui.key_pick.chosen')) ?>"></span>
        <label class="inline"><input type="checkbox" data-key-pick-only> <?= e(__('ui.key_pick.only_chosen')) ?></label>
        <button type="button" class="btn small ghost" data-key-pick-clear><?= e(__('ui.key_pick.clear')) ?></button>
    </div>
    <div class="key-pick-list">
        <?php foreach ($groups as $group): $bundle = $group['bundle']; ?>
            <section class="key-pick-group<?= $bundle ? ' is-bundle' : '' ?>" data-key-pick-group>
                <header>
                    <?php if ($group['thumb']): ?><img src="<?= e($group['thumb']) ?>" alt="" loading="lazy"><?php else: ?><span class="key-pick-thumb"></span><?php endif; ?>
                    <span class="key-pick-title">
                        <?php if ($bundle): ?><span class="badge"><?= e(__('ui.bundle.badge')) ?></span> <?php endif; ?>
                        <?= game_name($group['title'], true) ?>
                        <small class="muted"><?= e(sprintf(__($bundle ? 'ui.key_pick.bundle_keys' : 'ui.key_pick.keys'), $bundle ? count($bundle['keys']) : count($group['items']))) ?></small>
                    </span>
                    <?php if (!$bundle && count($group['items']) > 1): ?>
                        <button type="button" class="btn small ghost" data-key-pick-all><?= e(__('ui.key_pick.all')) ?></button>
                    <?php endif; ?>
                </header>
                <ul>
                    <?php foreach ($group['items'] as $item): $keys = $item['bundle']['keys'] ?? [$item]; ?>
                        <li data-key-pick-item data-search="<?= e($plain(implode(' ', array_merge(array_column($keys, 'title'), [$group['title']], array_map(static fn (array $k): string => code_label('game_platform', $k['platform']) . ' ' . code_label('key_platform', $k['source']), $keys))))) ?>"<?= $attrs($keys) ?>>
                            <label>
                                <input type="checkbox" name="<?= e($name) ?>" value="<?= (int) $item['id'] ?>" data-key-count="<?= count($keys) ?>"<?= in_array((int) $item['id'], $picked, true) ? ' checked' : '' ?>>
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
        <p class="empty" data-key-pick-none hidden><?= e(__('ui.key_pick.none')) ?></p>
    </div>
</div>
