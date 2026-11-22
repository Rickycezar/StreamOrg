<?php
/**
 * Administration → Game looks → a code's history: what it gives, how it is
 * used up, and everything that happened to it in order (made, delivered,
 * received, prizes and gifts, won, redeemed, disabled). Streamers never
 * see this; only that their key was redeemed.
 *
 * @var array $code @var list<array{at: string, event: string, who: ?string, detail: ?string}> $history
 * @var array<string, array<string, array>> $looks @var array<string, string> $texts
 */
$items = json_decode((string) $code['items'], true) ?: [];
?>
<p class="muted small"><a href="<?= e(url('/admin/cosmetics?tab=codes')) ?>">← <?= e(__('ui.cosmetics.title')) ?></a></p>
<div class="page-head">
    <h1><?= e(__('ui.cosmetics.history')) ?> <code>••••-••••-<?= e((string) $code['code_hint']) ?></code></h1>
</div>

<section class="card">
    <p>
        <strong><?= e(implode(', ', array_map(static fn (array $i): string => $texts[$looks[$i['kind']][$i['id']]['name'] ?? ''] ?? (string) $i['id'], $items))) ?></strong>
        · <?= e(__('ui.cosmetics.uses')) ?> <?= (int) $code['uses'] ?> / <?= (int) $code['max_uses'] ?>
        <?php if ($code['expires_at'] !== null): ?>· <?= e(__('ui.cosmetics.expires')) ?> <?= e(fmt_datetime($code['expires_at'])) ?><?php endif; ?>
    </p>
    <ol class="cos-history">
        <?php foreach ($history as $event): ?>
            <li>
                <time datetime="<?= e($event['at']) ?>"><?= e(fmt_datetime($event['at'])) ?></time>
                <span><?= e(sprintf(__('ui.cosmetics.event_' . $event['event']), $event['who'] !== null ? '@' . $event['who'] : '—')) ?><?= $event['detail'] !== null ? ' · ' . e($event['detail']) : '' ?></span>
            </li>
        <?php endforeach; ?>
    </ol>
</section>
