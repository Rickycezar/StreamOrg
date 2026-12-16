<?php
/**
 * One key code on a viewer's page: shown partly hidden (mask_code) with an
 * eye that shows it whole and hides it again, a copy button that copies
 * the whole code, and an activation button for Steam and GOG.
 *
 * @var ?string $code @var ?string $platform @var string $label shown above it (may be empty)
 * @var ?array $spent a StreamOrg look's redeemed state (Cosmetics::keyStates), shown instead of the button
 * @var ?bool $vault the code went sealed to the winner's StreamOrg vault, so it is not here
 */
$spent  = $spent ?? null;
$redeem = $code ? Giveaways::redeemUrl($platform, $code) : null;
?>
<div class="vk-code" data-vk-code>
    <?php if ($label !== ''): ?><small class="vk-code-label"><?= $label ?></small><?php endif; ?>
    <?php if ($code): ?>
        <div class="vk-code-row">
            <code class="vk-code-text" data-vk-code-text data-full="<?= e($code) ?>" data-masked="<?= e(mask_code($code)) ?>"><?= e(mask_code($code)) ?></code>
            <button type="button" class="vk-icon" data-vk-code-eye aria-pressed="false" title="<?= e(__('ui.viewer.code_show')) ?>"
                    data-show="<?= e(__('ui.viewer.code_show')) ?>" data-hide="<?= e(__('ui.viewer.code_hide')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1.6 12S5.4 5.2 12 5.2 22.4 12 22.4 12 18.6 18.8 12 18.8 1.6 12 1.6 12Z"/><circle cx="12" cy="12" r="3.1"/></svg>
            </button>
            <button type="button" class="vk-icon" data-vk-code-copy title="<?= e(__('ui.action.copy')) ?>" data-copied="<?= e(__('ui.viewer.copied')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11.5" height="11.5" rx="2.2"/><path d="M5.5 15.5A2 2 0 0 1 3.5 13.5v-8a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2"/></svg>
            </button>
        </div>
        <?php if (!empty($spent['redeemed'])): ?>
            <span class="vk-ticket-done">✓ <?= e(__('ui.cosmetics.key_redeemed')) ?><?= $spent['at'] ? ' · ' . e(fmt_date($spent['at'])) : '' ?></span>
        <?php elseif ($redeem): ?>
            <a class="vk-activate is-<?= e(strtolower((string) Giveaways::redeemStore($platform))) ?>" href="<?= e($redeem) ?>" target="_blank" rel="noopener noreferrer">
                <?php if ($platform === 'pc_steam'): ?><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-9.96 9.2l5.36 2.2a2.8 2.8 0 0 1 1.6-.5l2.4-3.47v-.05a3.79 3.79 0 1 1 3.79 3.79h-.09l-3.42 2.44v.13a2.84 2.84 0 0 1-5.62.56L2.3 14.7A10 10 0 1 0 12 2Zm-4.73 15.2-1.23-.51a2.13 2.13 0 1 0 1.17-2.9l1.27.52a1.57 1.57 0 1 1-1.2 2.9Zm9.47-7.98a2.53 2.53 0 1 0-2.53 2.52 2.53 2.53 0 0 0 2.53-2.52Zm-4.42 0a1.9 1.9 0 1 1 1.9 1.9 1.9 1.9 0 0 1-1.9-1.9Z"/></svg><?php endif; ?>
                <?= e($platform === 'streamorg' ? __('ui.viewer.activate_streamorg') : sprintf(__('ui.viewer.activate_on'), (string) Giveaways::redeemStore($platform))) ?>
            </a>
        <?php endif; ?>
    <?php else: ?>
        <p class="pub-note"><?= e(__(!empty($vault) ? 'ui.viewer.in_vault' : 'ui.message.claim_unreadable')) ?></p>
    <?php endif; ?>
</div>
