<?php
/**
 * A viewer's public profile (/player?u=login, only when they turned it on),
 * as a player card: their background image faded behind everything (else
 * their scene, blurred), their name and highlights, each hero in its own
 * square of their scene with the effect they wear and the finale of that
 * side (previewable), and the characters they own with how each is had.
 * Effects and finales they own but do not use are not shown.
 *
 * @var array $viewer
 * @var list<array{name: string, catalog: array, owned: array, settings: array, look: array<string, string>, texts: array<string, string>, sprites: array, finalePreview: ?string}> $games
 */
$locale     = Lang::locale();
$background = ViewerBackgrounds::of($viewer);
$first      = $games[0] ?? null;
$scene      = null;

if ($first !== null) {
    foreach ($first['catalog']['scenes'] as $item) {
        if ($item['id'] === ($first['look']['scene'] ?? null)) {
            $scene = GameProfiles::sceneSquare($first['name'], $item, 'melee');
        }
    }
}

$link = rtrim(public_base_url($locale), '/') . url('/player?u=' . rawurlencode((string) $viewer['twitch_login']));
?>
<div class="pp-bg" aria-hidden="true">
    <?php if ($background !== null): ?>
        <img src="<?= e($background['url']) ?>" alt="" style="object-position: <?= sprintf('%.2F%% %.2F%%', $background['x'], $background['y']) ?>; transform-origin: <?= sprintf('%.2F%% %.2F%%', $background['x'], $background['y']) ?>; transform: scale(<?= sprintf('%.2F', $background['zoom']) ?>)">
    <?php elseif ($scene !== null): ?>
        <img src="<?= e($scene['url']) ?>" alt="" class="is-scene">
    <?php endif; ?>
</div>

<section class="vk-page is-wide pp-page">
    <header class="pp-head">
        <span class="pp-avatar">
            <?php if (!empty($viewer['avatar_url'])): ?><img src="<?= e($viewer['avatar_url']) ?>" alt="" referrerpolicy="no-referrer"><?php else: ?><span><?= e(mb_strtoupper(mb_substr((string) $viewer['twitch_login'], 0, 1))) ?></span><?php endif; ?>
        </span>
        <div class="pp-who">
            <span class="pp-kicker"><?= e(__('ui.viewer_public.player')) ?></span>
            <h1><?= e(ViewerAccounts::nameOf($viewer)) ?></h1>
            <a class="pp-handle" href="https://twitch.tv/<?= e(rawurlencode((string) $viewer['twitch_login'])) ?>" target="_blank" rel="noopener noreferrer">twitch.tv/<?= e((string) $viewer['twitch_login']) ?></a>
        </div>
        <div class="pp-share pp-share-head">
            <input type="text" value="<?= e($link) ?>" readonly hidden data-pp-link>
            <button type="button" class="lp-btn ghost small" data-pp-copy data-copied="<?= e(__('ui.viewer.copied')) ?>"><svg class="pp-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/></svg> <?= e(__('ui.viewer_public.share')) ?></button>
        </div>
    </header>

    <?php foreach ($games as $game):
        $name    = $game['name'];
        $heroes  = $game['sprites']['heroes'];
        $effects = $game['sprites']['effects'];
        $look    = $game['look'];
        $label   = static fn (string $key, string $id): string => $game['texts'][$key] ?? $id;
        $byId    = static function (string $slot, ?string $id) use ($game): ?array {
            foreach ($game['catalog'][$slot] as $item) {
                if ($item['id'] === $id) {
                    return $item;
                }
            }

            return null;
        };
        $owned = [];

        foreach (GameProfiles::SIDES as $side) {
            foreach ($game['catalog'][$side] as $item) {
                if (isset($game['owned']['hero'][$item['id']])) {
                    $owned[$item['id']] = $item;
                }
            }
        }

        $effect     = $byId('effects', $look['effect'] ?? null);
        $sceneItem  = $byId('scenes', $look['scene'] ?? null); ?>
        <ul class="pp-stats">
            <li><strong><?= count($owned) ?></strong><span><?= e(__('ui.viewer_game.characters')) ?></span></li>
            <li><strong><?= e($effect !== null ? $label($effect['name'], $effect['id']) : '—') ?></strong><span><?= e(__('ui.viewer_game.pick_effect')) ?></span></li>
            <li><strong><?= e($sceneItem !== null ? $label($sceneItem['name'], $sceneItem['id']) : '—') ?></strong><span><?= e(__('ui.viewer_public.scene_title')) ?></span></li>
            <li><strong><?= e(fmt_date($viewer['created_at'])) ?></strong><span><?= e(__('ui.viewer_public.since')) ?></span></li>
        </ul>

        <div class="pp-duo">
            <?php foreach (GameProfiles::SIDES as $side): $hero = $byId($side, $look[$side] ?? null); $finale = $byId('finales', $look['finale_' . $side] ?? null); ?>
                <article class="pp-card">
                    <span class="pp-side"><?= e($game['texts']['side.' . $side] ?? $side) ?></span>
                    <?= View::partial('viewer/_square', [
                        'square' => GameProfiles::sceneSquare($name, $sceneItem, $side),
                        'hero'   => $hero !== null ? ($heroes[$hero['id']] ?? null) : null,
                        'side'   => $side,
                        'effect' => $effect !== null ? ($effects[$effect['id']] ?? null) : null,
                    ]) ?>
                    <div class="pp-card-foot">
                        <h2><?= e($hero !== null ? $label($hero['name'], $hero['id']) : '—') ?></h2>
                        <?php if ($finale !== null): ?>
                            <span class="pp-finale"><?php if ($finale['preview'] !== null): ?><img class="pp-finale-icon" src="<?= e(url('/games/' . $name . '/' . $finale['preview'])) ?>" alt=""><?php else: ?><svg class="pp-ico" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg><?php endif; ?> <?= e($label($finale['name'], $finale['id'])) ?>
                                <?php if ($game['finalePreview'] !== null && $hero !== null): ?>
                                    <button type="button" class="pp-play" data-gp-preview="<?= e($finale['id']) ?>" data-game="<?= e($name) ?>" data-side="<?= $side ?>" data-hero="<?= e($hero['id']) ?>" aria-label="<?= e(__('ui.viewer_game.preview')) ?>"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5.5v13l11-6.5z"/></svg></button>
                                <?php endif; ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <section class="pp-collection">
            <h2><?= e(__('ui.viewer_public.collection')) ?> <span><?= count($owned) ?></span></h2>
            <div class="pp-chars">
                <?php foreach ($owned as $id => $item): $condition = Cosmetics::condition($game['settings']['hero:' . $id] ?? null, $locale); ?>
                    <div class="pp-char<?= in_array($id, [$look['melee'] ?? null, $look['ranged'] ?? null], true) ? ' is-current' : '' ?>">
                        <span class="pp-char-art"><?php if (isset($heroes[$id])): ?><?= View::partial('viewer/_sprite', ['sprite' => $heroes[$id], 'side' => null]) ?><?php endif; ?></span>
                        <strong><?= e($label($item['name'], $id)) ?></strong>
                        <small><?= e($condition ?? __('ui.viewer_game.everybody_has')) ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <?php if ($game['finalePreview'] !== null): ?>
            <dialog class="gp-preview" data-gp-preview-dialog data-game="<?= e($name) ?>" data-url="<?= e($game['finalePreview']) ?>" data-name="<?= e((string) $viewer['twitch_login']) ?>" aria-label="<?= e(__('ui.viewer_game.preview')) ?>">
                <button type="button" class="vk-modal-close" data-gp-preview-close aria-label="<?= e(__('ui.action.close')) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                </button>
                <iframe title="<?= e(__('ui.viewer_game.preview')) ?>" sandbox="allow-scripts allow-same-origin" allow="autoplay"></iframe>
            </dialog>
        <?php endif; ?>
    <?php endforeach; ?>

    <p class="pp-cta"><?= e(__('ui.viewer_public.cta')) ?> <a href="<?= e(url('/login?as=viewer')) ?>"><?= e(__('ui.viewer_public.cta_link')) ?></a></p>
</section>
