<?php
/**
 * Keys → Bundles: keys of the vault grouped to be handed out as one item
 * (a game and its DLCs, the games of a pack, any platforms). A new bundle
 * is made from keys already added, chosen with the key picker; each
 * bundle can be renamed or undone (not while it waits in a giveaway or a
 * transfer). No codes here.
 *
 * @var list<array> $bundles @var list<array> $rows @var list<int> $picked
 */
?>
<p class="muted small"><a href="<?= e(url('/keys')) ?>">← <?= e(__('ui.nav.vault')) ?></a></p>
<div class="page-head">
    <h1><?= e(__('ui.bundle.title')) ?></h1>
    <?php $helpPage = 'keys'; require dirname(__DIR__) . '/partials/help_link.php'; ?>
</div>
<p class="muted"><?= e(__('ui.bundle.intro')) ?></p>

<section class="card" id="new-bundle">
    <h2><?= e(__('ui.bundle.new')) ?></h2>
    <?php if (count($rows) < 2): ?>
        <p class="empty"><?= e(__('ui.bundle.nothing_to_bundle')) ?></p>
    <?php else: ?>
        <form method="post" action="<?= e(url('/keys/bundles')) ?>" class="bundle-form" autocomplete="off">
            <?= Csrf::field() ?>
            <label>
                <span><?= e(__('ui.bundle.name')) ?> <small class="muted">(<?= e(__('ui.transfer.optional')) ?>)</small></span>
                <input type="text" name="title" maxlength="<?= KeyBundles::TITLE_MAX ?>" placeholder="<?= e(__('ui.bundle.name_placeholder')) ?>">
            </label>
            <?= View::partial('partials/key_pick', ['rows' => $rows, 'name' => 'key_ids[]', 'picked' => $picked]) ?>
            <div class="card-actions">
                <button type="submit" class="btn primary"><?= e(__('ui.bundle.create')) ?></button>
            </div>
        </form>
    <?php endif; ?>
</section>

<section class="card">
    <h2><?= e(__('ui.bundle.list')) ?> (<?= count($bundles) ?>)</h2>
    <?php if ($bundles === []): ?>
        <p class="empty"><?= e(__('ui.bundle.none')) ?></p>
    <?php else: ?>
        <div class="bundle-list">
            <?php foreach ($bundles as $bundle): ?>
                <article class="bundle-card" id="bundle-<?= (int) $bundle['id'] ?>">
                    <header>
                        <form method="post" action="<?= e(url('/keys/bundles/rename')) ?>" class="bundle-rename">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="id" value="<?= (int) $bundle['id'] ?>">
                            <input type="text" name="title" value="<?= e((string) $bundle['title']) ?>" maxlength="<?= KeyBundles::TITLE_MAX ?>"
                                   placeholder="<?= e($bundle['label']) ?>" aria-label="<?= e(__('ui.bundle.name')) ?>">
                            <button type="submit" class="btn small"><?= e(__('ui.action.save')) ?></button>
                        </form>
                        <?php if ($bundle['busy']): ?>
                            <span class="badge warn" title="<?= e(__('ui.bundle.error_busy')) ?>"><?= e(__('ui.bundle.busy')) ?></span>
                        <?php else: ?>
                            <form method="post" action="<?= e(url('/keys/bundles/dissolve')) ?>">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="id" value="<?= (int) $bundle['id'] ?>">
                                <button type="submit" class="btn small ghost" data-confirm="<?= e(__('ui.bundle.dissolve_confirm')) ?>"><?= e(__('ui.bundle.dissolve')) ?></button>
                            </form>
                        <?php endif; ?>
                    </header>
                    <ul>
                        <?php foreach ($bundle['keys'] as $key): ?>
                            <li>
                                <strong><?= game_name($key['title'], true) ?></strong>
                                <small class="muted"><?= e(implode(' · ', array_filter([
                                    code_label('game_platform', $key['platform_code']),
                                    code_label('key_platform', $key['source_code']),
                                    code_label('key_type', $key['key_type']),
                                    $key['content_type'] === 'dlc' ? code_label('content_type', 'dlc') : null,
                                ]))) ?></small>
                                <span class="badge status-badge-<?= e($key['status']) ?>"><?= e(code_label('key_status', $key['status'])) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
