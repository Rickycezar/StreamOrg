<?php
/**
 * The codes of a prize as tickets (the "ticket" look of viewer/prizes.php):
 * each key has its game's art as a stub on the left, its name and platform
 * on top, and one bar with the code (partly hidden), its eye, copy and,
 * for Steam, GOG and StreamOrg looks, the activation button (a StreamOrg
 * look already redeemed says so instead).
 *
 * @var list<array{title:string, platform_code:?string, code:?string, content_type?:string, art?:?string, vault?:bool}> $codes (vault: sent sealed to the winner's StreamOrg vault)
 */
?>
<div class="vk-tickets">
    <?php foreach ($codes as $c):
        $code   = $c['code'];
        $store  = Giveaways::redeemStore($c['platform_code']);
        $redeem = $code ? Giveaways::redeemUrl($c['platform_code'], $code) : null; ?>
        <div class="vk-ticket" data-vk-code>
            <span class="vk-ticket-stub" aria-hidden="true">
                <?php if (!empty($c['art'])): ?><img src="<?= e($c['art']) ?>" alt="" loading="lazy"><?php else: ?><span><?= e(mb_strtoupper(mb_substr($c['title'], 0, 1))) ?></span><?php endif; ?>
            </span>
            <div class="vk-ticket-main">
                <div class="vk-ticket-name">
                    <strong><?= game_name($c['title'], true) ?></strong>
                    <small><?= e(implode(' · ', array_filter([code_label('game_platform', $c['platform_code']), ($c['content_type'] ?? '') === 'dlc' ? code_label('content_type', 'dlc') : null]))) ?></small>
                </div>
                <?php if ($code): ?>
                    <div class="vk-ticket-bar">
                        <code class="vk-code-text" data-vk-code-text data-full="<?= e($code) ?>" data-masked="<?= e(mask_code($code)) ?>"><?= e(mask_code($code)) ?></code>
                        <button type="button" class="vk-icon" data-vk-code-eye aria-pressed="false" title="<?= e(__('ui.viewer.code_show')) ?>"
                                data-show="<?= e(__('ui.viewer.code_show')) ?>" data-hide="<?= e(__('ui.viewer.code_hide')) ?>">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1.6 12S5.4 5.2 12 5.2 22.4 12 22.4 12 18.6 18.8 12 18.8 1.6 12 1.6 12Z"/><circle cx="12" cy="12" r="3.1"/></svg>
                        </button>
                        <button type="button" class="vk-icon" data-vk-code-copy title="<?= e(__('ui.action.copy')) ?>" data-copied="<?= e(__('ui.viewer.copied')) ?>">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11.5" height="11.5" rx="2.2"/><path d="M5.5 15.5A2 2 0 0 1 3.5 13.5v-8a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2"/></svg>
                        </button>
                        <?php if (!empty($c['spent']['redeemed'])): ?>
                            <span class="vk-ticket-done">✓ <?= e(__('ui.cosmetics.key_redeemed')) ?></span>
                        <?php elseif ($redeem): ?>
                            <a class="vk-ticket-activate is-<?= e(strtolower((string) $store)) ?>" href="<?= e($redeem) ?>" target="_blank" rel="noopener noreferrer" title="<?= e($store === 'StreamOrg' ? __('ui.viewer.activate_streamorg') : sprintf(__('ui.viewer.activate_on'), (string) $store)) ?>">
                                <?php if ($c['platform_code'] === 'streamorg'): ?><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l2.6 6.3L21 9l-5 4.4L17.5 20 12 16.6 6.5 20 8 13.4 3 9l6.4-.7z"/></svg><?php elseif ($c['platform_code'] === 'pc_steam'): ?><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-9.96 9.2l5.36 2.2a2.8 2.8 0 0 1 1.6-.5l2.4-3.47v-.05a3.79 3.79 0 1 1 3.79 3.79h-.09l-3.42 2.44v.13a2.84 2.84 0 0 1-5.62.56L2.3 14.7A10 10 0 1 0 12 2Zm-4.73 15.2-1.23-.51a2.13 2.13 0 1 0 1.17-2.9l1.27.52a1.57 1.57 0 1 1-1.2 2.9Zm9.47-7.98a2.53 2.53 0 1 0-2.53 2.52 2.53 2.53 0 0 0 2.53-2.52Zm-4.42 0a1.9 1.9 0 1 1 1.9 1.9 1.9 1.9 0 0 1-1.9-1.9Z"/></svg><?php else: ?><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg><?php endif; ?>
                                <span><?= e(__('ui.viewer.activate')) ?></span>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <p class="pub-note"><?= e(__(!empty($c['vault']) ? 'ui.viewer.in_vault' : 'ui.message.claim_unreadable')) ?></p>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
