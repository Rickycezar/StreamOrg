<?php
/**
 * The statistics screens of Administration, as tabs: channels, viewers and
 * categories, keeping the period.
 *
 * @var string $active channels|viewers|categories @var int $days
 */
$tabs = [
    'channels'   => ['/admin/channels', __('ui.channel_stats.title')],
    'viewers'    => ['/admin/viewers', __('ui.audience.viewers_title')],
    'categories' => ['/admin/categories', __('ui.categories.title')],
];
?>
<nav class="page-tabs stats-nav" aria-label="<?= e(__('ui.audience.stats_nav')) ?>">
    <?php foreach ($tabs as $key => [$path, $label]): ?>
        <a href="<?= e(url($path . '?days=' . $days)) ?>" class="<?= $active === $key ? 'active' : '' ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
