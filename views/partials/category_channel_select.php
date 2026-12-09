<?php
/**
 * The channel choice of the category screens: every channel, or one.
 *
 * @var list<array> $switcher @var ?int $channel @var callable $link (?int $channel): string
 */
?>
<label class="visually-hidden" for="channel-switch"><?= e(__('ui.channel_stats.switch_channel')) ?></label>
<select id="channel-switch" data-channel-switch>
    <option value="<?= e($link(null)) ?>"><?= e(__('ui.categories.all_channels')) ?></option>
    <?php foreach ($switcher as $sw): ?>
        <option value="<?= e($link($sw['user_id'])) ?>" <?= $sw['user_id'] === $channel ? 'selected' : '' ?>><?= e($sw['name'] . ' (' . $sw['twitch_login'] . ')') ?></option>
    <?php endforeach; ?>
</select>
