<?php
/**
 * The viewer area's code page, and checking a code before redeeming it: whether it is valid (or already
 * redeemed, expired, disabled, unknown) and what it holds, each look with
 * its art, what it is, and whether the viewer already has it; finales can
 * be previewed. Redeeming is the confirm button below; without a viewer
 * profile it is signing in with Twitch first. A creator's own vault key
 * is checked by its id, its code never in the address.
 *
 * @var ?string $code @var ?int $keyId @var string $state @var int $wait @var ?string $game
 * @var list<array{kind: string, id: string, look: array, art: ?string, owned: bool}> $items
 * @var array<string, string> $texts @var ?array $viewer @var array<string, string> $look
 * @var ?string $preview @var string $signIn @var bool $twitchOff
 */
$kinds = ['hero' => __('ui.cosmetics.kind_hero'), 'effect' => __('ui.cosmetics.kind_effect'), 'finale' => __('ui.cosmetics.kind_finale'), 'scene' => __('ui.cosmetics.kind_scene')];
$tones = ['valid' => 'ok', 'nothing' => 'warn', 'key_unavailable' => 'warn', 'used_by_you' => 'info', 'used_up' => 'warn', 'expired' => 'warn', 'disabled' => 'warn', 'invalid' => 'warn', 'throttled' => 'warn', 'empty' => 'info'];
?>
<section class="vk-page gp-redeem-page">
    <header class="vk-hero">
        <?php if ($viewer !== null): ?>
            <span class="pub-avatar">
                <?php if (!empty($viewer['avatar_url'])): ?><img src="<?= e($viewer['avatar_url']) ?>" alt="" referrerpolicy="no-referrer"><?php else: ?><span><?= e(mb_strtoupper(mb_substr((string) $viewer['twitch_login'], 0, 1))) ?></span><?php endif; ?>
            </span>
        <?php endif; ?>
        <div>
            <span class="lp-eyebrow"><?= $viewer !== null ? '@' . e((string) $viewer['twitch_login']) : 'StreamOrg' ?></span>
            <h1><?= e(__('ui.viewer_game.redeem_title')) ?></h1>
        </div>
    </header>
    <?php if ($viewer !== null): $active = 'redeem'; require __DIR__ . '/_nav.php'; endif; ?>

    <form class="vk-panel" method="get" action="<?= e(url('/me/game/redeem')) ?>" autocomplete="off">
        <p class="vk-help"><?= e(__('ui.viewer_game.redeem_help')) ?></p>
        <div class="gp-redeem">
            <input type="text" name="code" maxlength="40" placeholder="XXXX-XXXX-XXXX" value="<?= e((string) ($code ?? '')) ?>" aria-label="<?= e(__('ui.viewer_game.redeem_title')) ?>" required>
            <button type="submit" class="lp-btn ghost small"><?= e(__('ui.viewer_game.check')) ?></button>
        </div>
    </form>

    <?php if ($state !== 'empty'): ?>
        <div class="vk-panel gp-check is-<?= $tones[$state] ?? 'warn' ?>">
            <p class="gp-check-state"><?= e($state === 'throttled' ? AuthThrottle::message($wait) : __('ui.viewer_game.state_' . $state)) ?></p>

            <?php if ($items !== []): ?>
                <h2><?= e(__('ui.viewer_game.holds')) ?></h2>
                <div class="gp-check-items">
                    <?php foreach ($items as $item): $hint = $item['look']['description'] !== null ? ($texts[$item['look']['description']] ?? null) : null; ?>
                        <article class="gp-check-item">
                            <?php if ($item['art'] !== null): ?><img src="<?= e($item['art']) ?>" alt=""><?php endif; ?>
                            <div>
                                <span class="gp-check-kind"><?= e($kinds[$item['kind']] ?? $item['kind']) ?></span>
                                <h3><?= e($texts[$item['look']['name']] ?? $item['id']) ?></h3>
                                <?php if ($hint !== null): ?><p class="vk-help"><?= e($hint) ?></p><?php endif; ?>
                                <?php if ($item['owned']): ?><span class="vk-ok gp-check-owned"><?= e(__('ui.viewer_game.already_owned')) ?></span><?php endif; ?>
                                <?php if ($item['kind'] === 'finale' && $preview !== null): ?>
                                    <?php
                                    $side = $item['look']['sides'][0] ?? null;
                                    if ($side === null) {
                                        $only = $item['look']['heroes'][0] ?? null;
                                        $pools = GameProfiles::catalog((string) $game) ?? [];
                                        $side = $only !== null && !in_array($only, array_column($pools['melee'] ?? [], 'id'), true) && in_array($only, array_column($pools['ranged'] ?? [], 'id'), true) ? 'ranged' : 'melee';
                                    }
                                    ?>
                                    <button type="button" class="gp-preview-btn" data-gp-preview="<?= e($item['id']) ?>" data-game="<?= e((string) $game) ?>" data-side="<?= e($side) ?>"
                                            data-hero="<?= e($item['look']['heroes'][0] ?? ($look[$side] ?? '')) ?>">▶ <?= e(__('ui.viewer_game.preview')) ?></button>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($state === 'valid'): ?>
                <?php if ($viewer !== null): ?>
                    <form method="post" action="<?= e(url('/me/game/redeem')) ?>" class="gp-check-confirm">
                        <?= Csrf::field() ?>
                        <?php if ($keyId !== null): ?><input type="hidden" name="key" value="<?= (int) $keyId ?>"><?php else: ?><input type="hidden" name="code" value="<?= e((string) $code) ?>"><?php endif; ?>
                        <p class="vk-help"><?= e(sprintf(__('ui.viewer_game.confirm_for'), '@' . $viewer['twitch_login'])) ?></p>
                        <button type="submit" class="lp-btn primary"><?= e(__('ui.viewer_game.confirm_redeem')) ?></button>
                    </form>
                <?php elseif ($twitchOff): ?>
                    <p class="vk-help"><?= e(__('ui.viewer_game.connect_twitch')) ?></p>
                    <a class="lp-btn ghost small" href="<?= e(url('/profile')) ?>"><?= e(__('ui.viewer_account.creator_open')) ?></a>
                <?php else: ?>
                    <p class="vk-help"><?= e(__('ui.viewer_game.sign_in_to_redeem')) ?></p>
                    <a class="btn twitch-signin lp-btn" href="<?= e(url($signIn)) ?>" data-turbo="false"><?= e(__('ui.viewer.sign_in_twitch')) ?></a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($preview !== null): ?>
        <dialog class="gp-preview" data-gp-preview-dialog data-game="<?= e((string) $game) ?>" data-url="<?= e($preview) ?>" data-name="<?= e((string) ($viewer['twitch_login'] ?? '')) ?>" aria-label="<?= e(__('ui.viewer_game.preview')) ?>">
            <button type="button" class="vk-modal-close" data-gp-preview-close aria-label="<?= e(__('ui.action.close')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
            <iframe title="<?= e(__('ui.viewer_game.preview')) ?>" sandbox="allow-scripts allow-same-origin" allow="autoplay"></iframe>
        </dialog>
    <?php endif; ?>
</section>
