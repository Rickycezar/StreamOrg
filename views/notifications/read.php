<?php
/**
 * A long notification opened from the bell, in a window: its whole
 * formatted text, when it was sent, and its link as a button.
 *
 * @var array $item
 */
?>
<div class="note-read">
    <div class="note-body rich"><?= NoteFormat::html((string) $item['body']) ?></div>
    <div class="note-read-foot">
        <time datetime="<?= e($item['created_at']) ?>"><?= e(fmt_datetime($item['created_at'])) ?></time>
        <?php if (!empty($item['link_url'])): ?>
            <a class="btn primary" href="<?= e(url('/notifications/open?id=' . (int) $item['id'])) ?>"
               <?= str_starts_with((string) $item['link_url'], '/') ? '' : 'data-turbo="false" target="_blank" rel="noopener noreferrer"' ?>><?= e(__('ui.action.open_notification_link')) ?></a>
        <?php endif; ?>
    </div>
</div>
