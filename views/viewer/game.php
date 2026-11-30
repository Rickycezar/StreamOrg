<?php
/**
 * A viewer's game profile: how they look in each hosted game that offers
 * looks. A stage shows their heroes moving on the game's own ground (with
 * the chosen effect around them; "attack" plays their attacks), and a
 * picker per slot (melee hero, ranged hero, effect, victory finale) shows
 * every option the viewer owns animated (a finale per side, only those
 * that fit the side's hero; a hero that brings a finale of their own shows
 * that one instead of a choice); a change shows on the stage at once and
 * is kept with "Save".
 * Without animation data the still previews stand in.
 *
 * @var array $viewer
 * @var list<array{name: string, catalog: array, owned: array, look: array<string, string>, chosen: array<string, string>, texts: array<string, string>, sprites: array{heroes: array, effects: array}, finalePreview: ?string}> $games
 */
$effectLayer = static fn (array $effect, ?array $hero): string => View::partial('viewer/_effect', ['effect' => $effect, 'hero' => $hero]);
?>
<section class="vk-page is-wide gp-page">
    <header class="vk-hero">
        <span class="pub-avatar">
            <?php if (!empty($viewer['avatar_url'])): ?><img src="<?= e($viewer['avatar_url']) ?>" alt="" referrerpolicy="no-referrer"><?php else: ?><span><?= e(mb_strtoupper(mb_substr((string) $viewer['twitch_login'], 0, 1))) ?></span><?php endif; ?>
        </span>
        <div>
            <span class="lp-eyebrow">@<?= e((string) $viewer['twitch_login']) ?></span>
            <h1><?= e(__('ui.viewer.nav_game')) ?></h1>
        </div>
    </header>
    <?php $active = 'game'; require __DIR__ . '/_nav.php'; ?>

    <?php if ($games === []): ?>
        <div class="vk-panel"><p class="vk-help"><?= e(__('ui.viewer_game.none')) ?></p></div>
    <?php endif; ?>

    <?php foreach ($games as $game):
        $name    = $game['name'];
        $catalog = $game['catalog'];
        $heroes  = $game['sprites']['heroes'];
        $effects = $game['sprites']['effects'];
        $owned   = $game['owned'];
        $mine    = static fn (string $slot): array => array_values(array_filter($catalog[$slot], static fn (array $item): bool => isset($owned[Cosmetics::KINDS[$slot]][$item['id']])));
        $effects = array_intersect_key($effects, $owned['effect']);
        $label   = static fn (array $item): string => $game['texts'][$item['name']] ?? $item['id'];
        $hint    = static fn (array $item): ?string => $item['description'] !== null ? ($game['texts'][$item['description']] ?? null) : null;
        $preview = static fn (array $item): ?string => $item['preview'] !== null ? url('/games/' . $name . '/' . $item['preview']) : null; ?>
        <form class="gp-game" id="<?= e($name) ?>" method="post" action="<?= e(url('/me/game')) ?>" data-gp-game>
            <?= Csrf::field() ?>
            <input type="hidden" name="game" value="<?= e($name) ?>">

            <div class="gp-head">
                <div>
                    <h2><?= e(__('ui.viewer_game.game_' . str_replace('-', '_', $name))) ?></h2>
                    <p class="vk-help"><?= e(__('ui.viewer_game.where')) ?></p>
                </div>
            </div>

            <div class="gp-layout">
                <?php $sceneOf = static function (?string $id) use ($catalog): ?array {
                    foreach ($catalog['scenes'] as $scene) {
                        if ($scene['id'] === $id) {
                            return $scene;
                        }
                    }

                    return null;
                }; ?>
                <div class="gp-stage is-squares" data-gp-stage>
                    <?php foreach (['melee', 'ranged'] as $side): $current = $game['look'][$side] ?? null; $square = GameProfiles::sceneSquare($name, $sceneOf($game['look']['scene'] ?? null), $side); ?>
                        <div class="pp-square" data-gp-spot="<?= $side ?>" data-gp-square="<?= $side ?>" style="<?= $square !== null ? GameProfiles::squareStyle($square) : '' ?>">
                            <span class="pp-feet" data-gp-actor>
                                <?php foreach ($mine($side) as $item): ?>
                                    <span class="gp-actor-look" data-gp-look="<?= e($item['id']) ?>"<?= $item['id'] === $current ? '' : ' hidden' ?>>
                                        <?php if (isset($heroes[$item['id']])): ?>
                                            <?= View::partial('viewer/_sprite', ['sprite' => $heroes[$item['id']], 'side' => $side]) ?>
                                        <?php elseif ($preview($item) !== null): ?>
                                            <img class="gp-still" src="<?= e($preview($item)) ?>" alt="">
                                        <?php endif; ?>
                                        <?php foreach ($effects as $effectId => $effect): ?>
                                            <span class="gp-effect" data-gp-effect="<?= e($effectId) ?>"<?= ($game['look']['effect'] ?? null) === $effectId ? '' : ' hidden' ?>><?= $effectLayer($effect, $heroes[$item['id']] ?? null) ?></span>
                                        <?php endforeach; ?>
                                    </span>
                                <?php endforeach; ?>
                            </span>
                            <span class="pp-square-label"><span class="gp-side"><?= e($game['texts']['side.' . $side] ?? $side) ?></span></span>
                        </div>
                    <?php endforeach; ?>
                    <button type="button" class="gp-attack" data-gp-attack>⚔ <?= e(__('ui.viewer_game.attack')) ?></button>
                </div>

                <div class="gp-picker">
                    <div class="gp-tabs" role="tablist">
                        <?php foreach (['melee' => 'pick_melee', 'ranged' => 'pick_ranged', 'effects' => 'pick_effect', 'scenes' => 'pick_scene'] as $slot => $key): ?>
                            <button type="button" role="tab" data-gp-tab="<?= $slot ?>" aria-selected="<?= $slot === 'melee' ? 'true' : 'false' ?>"><?= e(__('ui.viewer_game.' . $key)) ?></button>
                        <?php endforeach; ?>
                    </div>

                    <?php foreach (['melee', 'ranged'] as $side): ?>
                        <fieldset class="gp-panel" data-gp-panel="<?= $side ?>">
                            <legend><?= e(__('ui.viewer_game.pick_' . $side)) ?></legend>
                            <p class="vk-help"><?= e(__('ui.viewer_game.side_help')) ?></p>
                            <div class="gp-options">
                                <?php foreach ($mine($side) as $item): ?>
                                    <label class="gp-option" data-gp-option>
                                        <input type="radio" name="<?= $side ?>" value="<?= e($item['id']) ?>"<?= $item['finale'] !== null ? ' data-own-finale="' . e($item['finale']) . '"' : '' ?><?= ($game['look'][$side] ?? null) === $item['id'] ? ' checked' : '' ?>>
                                        <span class="gp-option-art">
                                            <?php if (isset($heroes[$item['id']])): ?>
                                                <?= View::partial('viewer/_sprite', ['sprite' => $heroes[$item['id']], 'side' => $side]) ?>
                                            <?php elseif ($preview($item) !== null): ?>
                                                <img class="gp-still" src="<?= e($preview($item)) ?>" alt="">
                                            <?php endif; ?>
                                        </span>
                                        <span class="gp-option-name"><?= e($label($item)) ?></span>
                                        <?php if ($item['default']): ?><span class="gp-default"><?= e(__('ui.viewer_game.default_tag')) ?></span><?php endif; ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>

                            <h3 class="gp-sub"><?= e(__('ui.viewer_game.finale_' . $side)) ?></h3>
                            <p class="vk-help"><?= e(__('ui.viewer_game.finale_help')) ?></p>
                            <?php
                            $ownNow = GameProfiles::heroFinale($name, $side, $game['look'][$side] ?? null);
                            $owns   = [];
                            foreach ($mine($side) as $hero) {
                                if ($hero['finale'] !== null) {
                                    $owns[$hero['finale']][] = $hero['id'];
                                }
                            }
                            ?>
                            <div class="gp-options" data-gp-finales="<?= $side ?>">
                                <?php foreach ($owns as $finaleId => $withHeroes): $item = array_values(array_filter($game['catalog']['finales'], static fn (array $f): bool => $f['id'] === $finaleId))[0] ?? null; if ($item === null) { continue; } ?>
                                    <div class="gp-option is-wide gp-own-finale" data-gp-own-finale="<?= e($finaleId) ?>" data-heroes="<?= e(implode(',', $withHeroes)) ?>"<?= $ownNow === $finaleId ? '' : ' hidden' ?>>
                                        <span class="gp-option-label">
                                            <span class="gp-option-art gp-option-finale" aria-hidden="true">
                                                <?php if ($preview($item) !== null): ?><img class="gp-finale-icon" src="<?= e($preview($item)) ?>" alt=""><?php else: ?><svg viewBox="0 0 24 24" fill="currentColor"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg><?php endif; ?>
                                            </span>
                                            <span class="gp-option-name"><?= e($label($item)) ?></span>
                                            <?php if ($hint($item) !== null): ?><span class="gp-option-hint"><?= e($hint($item)) ?></span><?php endif; ?>
                                            <span class="gp-option-hint gp-only"><?= e(__('ui.viewer_game.own_finale')) ?></span>
                                        </span>
                                        <?php if ($game['finalePreview'] !== null): ?>
                                            <button type="button" class="gp-preview-btn" data-gp-preview="<?= e($item['id']) ?>" data-game="<?= e($name) ?>" data-side="<?= $side ?>">▶ <?= e(__('ui.viewer_game.preview')) ?></button>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                                <?php foreach ($mine('finales') as $item): if (in_array($item['id'], array_keys($owns), true) && $item['heroes'] !== null && array_diff($item['heroes'], array_merge(...array_values($owns))) === []) { continue; } $fits = $ownNow === null && GameProfiles::finaleFits($item, $side, $game['look'][$side] ?? null); ?>
                                    <div class="gp-option is-wide" data-gp-option data-gp-finale data-sides="<?= e(implode(',', $item['sides'] ?? [])) ?>" data-heroes="<?= e(implode(',', $item['heroes'] ?? [])) ?>"<?= $item['default'] ? ' data-default' : '' ?><?= $fits ? '' : ' hidden' ?>>
                                        <label class="gp-option-label">
                                        <input type="radio" name="finale_<?= $side ?>" value="<?= e($item['id']) ?>"<?= ($game['look']['finale_' . $side] ?? null) === $item['id'] ? ' checked' : '' ?>>
                                        <span class="gp-option-art gp-option-finale" aria-hidden="true">
                                            <?php if ($preview($item) !== null): ?>
                                                <img class="gp-finale-icon" src="<?= e($preview($item)) ?>" alt="">
                                            <?php else: ?>
                                                <svg viewBox="0 0 24 24" fill="currentColor"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg>
                                            <?php endif; ?>
                                        </span>
                                        <span class="gp-option-name"><?= e($label($item)) ?></span>
                                        <?php if ($hint($item) !== null): ?><span class="gp-option-hint"><?= e($hint($item)) ?></span><?php endif; ?>
                                        <?php if ($item['heroes'] !== null): ?><span class="gp-option-hint gp-only"><?= e(sprintf(__('ui.viewer_game.only_with'), implode(', ', array_map(static fn (string $h): string => $label(['id' => $h, 'name' => 'cosmetic.hero.' . $h]), $item['heroes'])))) ?></span><?php endif; ?>
                                        </label>
                                        <?php if ($game['finalePreview'] !== null): ?>
                                            <button type="button" class="gp-preview-btn" data-gp-preview="<?= e($item['id']) ?>" data-game="<?= e($name) ?>" data-side="<?= $side ?>">▶ <?= e(__('ui.viewer_game.preview')) ?></button>
                                        <?php endif; ?>
                                        <?php if ($item['default']): ?><span class="gp-default"><?= e(__('ui.viewer_game.default_tag')) ?></span><?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>

                    <fieldset class="gp-panel" data-gp-panel="effects">
                        <legend><?= e(__('ui.viewer_game.pick_effect')) ?></legend>
                        <p class="vk-help"><?= e(__('ui.viewer_game.effect_help')) ?></p>
                        <div class="gp-options">
                            <label class="gp-option" data-gp-option>
                                <input type="radio" name="effect" value=""<?= empty($game['look']['effect']) ? ' checked' : '' ?>>
                                <span class="gp-option-art gp-option-none" aria-hidden="true">∅</span>
                                <span class="gp-option-name"><?= e(__('ui.viewer_game.no_effect')) ?></span>
                                <span class="gp-default"><?= e(__('ui.viewer_game.default_tag')) ?></span>
                            </label>
                            <?php foreach ($mine('effects') as $item): ?>
                                <label class="gp-option" data-gp-option>
                                    <input type="radio" name="effect" value="<?= e($item['id']) ?>"<?= ($game['look']['effect'] ?? null) === $item['id'] ? ' checked' : '' ?>>
                                    <span class="gp-option-art is-effect">
                                        <?php $model = $heroes[GameProfiles::defaults($name)['melee'] ?? ''] ?? null; ?>
                                        <?php if ($model !== null): ?><?= View::partial('viewer/_sprite', ['sprite' => $model, 'side' => null]) ?><?php endif; ?>
                                        <?php if (isset($effects[$item['id']])): ?><span class="gp-effect"><?= $effectLayer($effects[$item['id']], $model) ?></span><?php endif; ?>
                                    </span>
                                    <span class="gp-option-name"><?= e($label($item)) ?></span>
                                    <?php if ($hint($item) !== null): ?><span class="gp-option-hint"><?= e($hint($item)) ?></span><?php endif; ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($mine('effects') === []): ?><p class="vk-help gp-soon"><?= e(__('ui.viewer_game.no_effects_yet')) ?></p><?php endif; ?>
                    </fieldset>

                    <fieldset class="gp-panel" data-gp-panel="scenes" id="scenes">
                        <legend><?= e(__('ui.viewer_game.pick_scene')) ?></legend>
                        <p class="vk-help"><?= e(__('ui.viewer_game.scene_help')) ?></p>
                        <div class="gp-options gp-scenes">
                            <?php foreach ($mine('scenes') as $item):
                                $squares = array_map(static fn (string $side): ?array => GameProfiles::sceneSquare($name, $item, $side), ['melee' => 'melee', 'ranged' => 'ranged']); ?>
                                <label class="gp-option is-wide" data-gp-option
                                       data-melee="<?= $squares['melee'] !== null ? GameProfiles::squareStyle($squares['melee']) : '' ?>"
                                       data-ranged="<?= $squares['ranged'] !== null ? GameProfiles::squareStyle($squares['ranged']) : '' ?>">
                                    <input type="radio" name="scene" value="<?= e($item['id']) ?>"<?= ($game['look']['scene'] ?? null) === $item['id'] ? ' checked' : '' ?>>
                                    <span class="gp-scene-pair">
                                        <?php foreach ($squares as $square): ?>
                                            <?= View::partial('viewer/_square', ['square' => $square, 'hero' => null, 'side' => null, 'effect' => null]) ?>
                                        <?php endforeach; ?>
                                    </span>
                                    <span class="gp-option-name"><?= e($label($item)) ?></span>
                                    <?php if ($item['default']): ?><span class="gp-default"><?= e(__('ui.viewer_game.default_tag')) ?></span><?php endif; ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                </div>
            </div>

            <div class="gp-save" data-gp-save>
                <span class="gp-save-note"><?= e(__('ui.viewer_game.unsaved')) ?></span>
                <span class="vk-actions">
                    <?php if ($game['chosen'] !== []): ?>
                        <button type="submit" class="lp-btn ghost small" name="reset" value="1"><?= e(__('ui.viewer_game.reset')) ?></button>
                    <?php endif; ?>
                    <button type="submit" class="lp-btn primary small"><?= e(__('ui.viewer_game.save')) ?></button>
                </span>
            </div>
        </form>
        <?php if ($game['finalePreview'] !== null): ?>
            <dialog class="gp-preview" data-gp-preview-dialog data-game="<?= e($name) ?>" data-url="<?= e($game['finalePreview']) ?>" data-name="<?= e((string) $viewer['twitch_login']) ?>" aria-label="<?= e(__('ui.viewer_game.preview')) ?>">
                <button type="button" class="vk-modal-close" data-gp-preview-close aria-label="<?= e(__('ui.action.close')) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                </button>
                <iframe title="<?= e(__('ui.viewer_game.preview')) ?>" sandbox="allow-scripts allow-same-origin" allow="autoplay"></iframe>
            </dialog>
        <?php endif; ?>
    <?php endforeach; ?>
</section>
