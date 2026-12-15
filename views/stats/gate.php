<?php
/**
 * The statistics area when there is no channel to show: a streamer who
 * has not connected Twitch, or a viewer no channel has let in.
 *
 * @var bool $creator
 */
?>
<section class="card stats-card stats-gate">
    <h1><?= e(__('ui.stats.title')) ?></h1>
    <?php if ($creator): ?>
        <p><?= e(__('ui.stats.connect_twitch')) ?></p>
        <a class="btn primary" href="<?= e(url('/profile')) ?>"><?= e(__('ui.stats.connect_button')) ?></a>
    <?php else: ?>
        <p><?= e(__('ui.stats.no_access')) ?></p>
    <?php endif; ?>
</section>
