<?php
/**
 * Previous and next page of a paged statistics list.
 *
 * @var int $page @var int $total @var int $size @var callable $link (array $change): string
 */
$pages = max(1, (int) ceil($total / $size));
?>
<?php if ($pages > 1): ?>
    <nav class="pager" aria-label="<?= e(__('ui.admin_data.pages')) ?>">
        <?php if ($page > 1): ?><a class="btn small" href="<?= e($link(['page' => $page - 1])) ?>">← <?= e(__('ui.admin_data.previous')) ?></a><?php endif; ?>
        <span class="muted small"><?= e(sprintf(__('ui.admin_data.page_of'), $page, $pages)) ?></span>
        <?php if ($page < $pages): ?><a class="btn small" href="<?= e($link(['page' => $page + 1])) ?>"><?= e(__('ui.admin_data.next')) ?> →</a><?php endif; ?>
    </nav>
<?php endif; ?>
