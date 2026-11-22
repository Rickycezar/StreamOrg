<?php
/**
 * The viewer's public page settings: whether it is on (and its link to
 * share), where to choose the scene (the game profile, where the heroes
 * stand in it too), and a background image of their own, placed and zoomed
 * in a preview before it is saved.
 *
 * @var array $viewer @var ?array $background ViewerBackgrounds::of()
 */
$public = !empty($viewer['public_profile']);
$link   = rtrim(public_base_url(Lang::locale()), '/') . url('/player?u=' . rawurlencode((string) $viewer['twitch_login']));
?>
<section class="vk-page pp-edit">
    <header class="vk-hero">
        <span class="pub-avatar">
            <?php if (!empty($viewer['avatar_url'])): ?><img src="<?= e($viewer['avatar_url']) ?>" alt="" referrerpolicy="no-referrer"><?php else: ?><span><?= e(mb_strtoupper(mb_substr((string) $viewer['twitch_login'], 0, 1))) ?></span><?php endif; ?>
        </span>
        <div>
            <span class="lp-eyebrow">@<?= e((string) $viewer['twitch_login']) ?></span>
            <h1><?= e(__('ui.viewer_public.title')) ?></h1>
        </div>
    </header>
    <?php $active = 'public'; require __DIR__ . '/_nav.php'; ?>

    <form class="vk-panel" method="post" action="<?= e(url('/me/game/public')) ?>">
        <?= Csrf::field() ?>
        <input type="hidden" name="back" value="public">
        <input type="hidden" name="public" value="<?= $public ? '0' : '1' ?>">
        <h2><?= e(__('ui.viewer_game.public_title')) ?></h2>
        <p class="vk-help"><?= e(__($public ? 'ui.viewer_game.public_on' : 'ui.viewer_game.public_off')) ?></p>
        <?php if ($public): ?>
            <div class="pp-share">
                <input type="text" value="<?= e($link) ?>" readonly aria-label="<?= e(__('ui.viewer_public.link')) ?>" data-pp-link>
                <button type="button" class="lp-btn ghost small" data-pp-copy data-copied="<?= e(__('ui.viewer.copied')) ?>"><?= e(__('ui.action.copy')) ?></button>
                <a class="lp-btn ghost small" href="<?= e($link) ?>" target="_blank" rel="noopener"><?= e(__('ui.viewer_public.open')) ?> ↗</a>
            </div>
        <?php endif; ?>
        <button type="submit" class="lp-btn <?= $public ? 'ghost' : 'primary' ?> small"><?= e(__($public ? 'ui.viewer_game.public_disable' : 'ui.viewer_game.public_enable')) ?></button>
    </form>

    <div class="vk-panel">
        <h2><?= e(__('ui.viewer_public.scene_title')) ?></h2>
        <p class="vk-help"><?= e(__('ui.viewer_public.scene_moved')) ?></p>
        <a class="lp-btn ghost small" href="<?= e(url('/me/game#scenes')) ?>"><?= e(__('ui.viewer.nav_game')) ?> →</a>
    </div>

    <form class="vk-panel" id="background" method="post" action="<?= e(url('/me/public/background')) ?>" enctype="multipart/form-data" data-pp-editor
          data-x="<?= e((string) ($background['x'] ?? 50)) ?>" data-y="<?= e((string) ($background['y'] ?? 50)) ?>" data-zoom="<?= e((string) ($background['zoom'] ?? 1)) ?>">
        <?= Csrf::field() ?>
        <h2><?= e(__('ui.viewer_public.background_title')) ?></h2>
        <p class="vk-help"><?= e(sprintf(__('ui.viewer_public.background_help'), ViewerBackgrounds::MAX_BYTES / 1024 / 1024)) ?></p>

        <div class="pp-frame" data-pp-frame<?= $background === null ? ' hidden' : '' ?>>
            <img src="<?= e((string) ($background['url'] ?? '')) ?>" alt="" data-pp-image draggable="false">
            <div class="pp-frame-sample" aria-hidden="true">
                <span class="pub-avatar"><span><?= e(mb_strtoupper(mb_substr((string) $viewer['twitch_login'], 0, 1))) ?></span></span>
                <strong><?= e(ViewerAccounts::nameOf($viewer)) ?></strong>
            </div>
            <span class="pp-frame-hint"><?= e(__('ui.viewer_public.drag_hint')) ?></span>
        </div>

        <label class="pp-zoom"<?= $background === null ? ' hidden' : '' ?> data-pp-zoom-row>
            <span><?= e(__('ui.viewer_public.zoom')) ?></span>
            <input type="range" min="1" max="4" step="0.01" value="<?= e((string) ($background['zoom'] ?? 1)) ?>" data-pp-zoom>
        </label>

        <input type="hidden" name="x" value="<?= e((string) ($background['x'] ?? 50)) ?>" data-pp-x>
        <input type="hidden" name="y" value="<?= e((string) ($background['y'] ?? 50)) ?>" data-pp-y>
        <input type="hidden" name="zoom" value="<?= e((string) ($background['zoom'] ?? 1)) ?>" data-pp-z>

        <div class="vk-actions">
            <label class="lp-btn ghost small pp-file">
                <input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif" data-pp-file>
                <?= e(__($background === null ? 'ui.viewer_public.choose' : 'ui.viewer_public.replace')) ?>
            </label>
            <button type="submit" class="lp-btn primary small" data-pp-save<?= $background === null ? ' hidden' : '' ?>><?= e(__('ui.viewer_public.save_background')) ?></button>
            <?php if ($background !== null): ?>
                <button type="submit" class="lp-btn ghost small" name="remove" value="1" data-confirm="<?= e(__('ui.viewer_public.remove_confirm')) ?>"><?= e(__('ui.viewer_public.remove')) ?></button>
            <?php endif; ?>
        </div>
    </form>
</section>
