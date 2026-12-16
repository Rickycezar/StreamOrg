<?php
/**
 * Sponsorships → Giveaways: the active ones (planned, open, closed) and,
 * on their own tab, the archived ones (finished, canceled).
 *
 * @var array $giveaways active @var array $archived finished and canceled @var string $tab active|archived
 * @var array $content @var string $join what viewers type before a giveaway's keyword ('' while the join command is hidden)
 */
$card = static function (array $g) use ($join): void { ?>
            <a class="card link giveaway-card status-<?= e($g['status']) ?>" href="<?= e(url('/giveaways/show?id=' . (int) $g['id'])) ?>">
                <span class="giveaway-card-head">
                    <strong><?= e($g['title']) ?></strong>
                    <span class="badge giveaway-status-<?= e($g['status']) ?>"><?= e(code_label('giveaway_status', $g['status'])) ?></span>
                </span>
                <span class="muted small">
                    <code><?= e($join . $g['keyword']) ?></code>
                    <?php if ($g['is_surprise']): ?> · <?= e(__('ui.label.surprise')) ?><?php endif; ?>
                    <?php if ($g['ends_at']): ?> · <?= e(sprintf(__('ui.label.until_date'), fmt_datetime($g['ends_at'], 'd/m H:i'))) ?><?php endif; ?>
                </span>
                <span class="giveaway-counts">
                    <span><b><?= (int) $g['claimed_count'] ?>/<?= (int) $g['prize_count'] ?></b> <?= e(__('ui.label.prizes_claimed')) ?></span>
                    <span><b><?= (int) $g['winner_count'] ?></b> <?= e(__('ui.label.winners')) ?></span>
                    <?php if (Giveaways::entryMethodOf($g) === 'chat'): ?><span><b><?= (int) $g['entry_count'] ?></b> <?= e(__('ui.label.entries')) ?></span><?php endif; ?>
                </span>
                <?php if ($g['content_title']): ?>
                    <small class="muted"><?= e(__('ui.field.during_content')) ?>: <?= e(mb_strimwidth($g['content_title'], 0, 70, '…')) ?></small>
                <?php endif; ?>
            </a>
<?php };
?>
<div class="page-head">
    <h1><?= e(__('ui.nav.giveaways')) ?></h1>
    <?php $helpPage = 'giveaways'; require dirname(__DIR__) . '/partials/help_link.php'; ?>
    <button type="button" class="btn primary" data-new data-modal-form="#new-giveaway"
            data-modal-title="<?= e(__('ui.action.new_giveaway')) ?>"><?= e(__('ui.action.new_giveaway')) ?></button>
</div>
<p class="muted"><?= e(__('ui.message.giveaways_intro')) ?></p>

<?php $g = null; $formId = 'new-giveaway'; require __DIR__ . '/form.php'; ?>

<?= View::partial('partials/tabs', ['name' => 'giveaways', 'active' => $tab, 'tabs' => [
    'active'   => sprintf(__('ui.label.giveaways_active'), count($giveaways)),
    'archived' => sprintf(__('ui.label.giveaways_archived'), count($archived)),
]]) ?>

<div data-tab-panel="active"<?= $tab === 'active' ? '' : ' hidden' ?>>
    <?php if ($giveaways === []): ?>
        <section class="card"><p class="empty"><?= e(__($archived === [] ? 'ui.message.giveaways_empty' : 'ui.message.giveaways_none_active')) ?></p></section>
    <?php else: ?>
        <div class="giveaway-list"><?php foreach ($giveaways as $g) { $card($g); } ?></div>
    <?php endif; ?>
</div>

<div data-tab-panel="archived"<?= $tab === 'archived' ? '' : ' hidden' ?>>
    <p class="muted small"><?= e(__('ui.message.giveaways_archived_help')) ?></p>
    <?php if ($archived === []): ?>
        <section class="card"><p class="empty"><?= e(__('ui.message.giveaways_archived_empty')) ?></p></section>
    <?php else: ?>
        <div class="giveaway-list"><?php foreach ($archived as $g) { $card($g); } ?></div>
    <?php endif; ?>
</div>
