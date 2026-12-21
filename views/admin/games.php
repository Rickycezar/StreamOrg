<?php
/**
 * Administration → Games: the shared catalogue, adding games, their Twitch
 * categories, and the actions on many games at once (GameUpkeep: release
 * dates, artwork, games added by hand, Twitch categories; hashtags), each
 * run in steps with a progress bar.
 *
 * @var array $games @var bool $twitchReady @var bool $steamReady @var array<string, int> $actions GameUpkeep::counts()
 * @var int $manual games added by hand @var bool $manualOnly whether only those are listed
 * @var list<array{id:int, title:string, suggest:string, sites:string, used:list<array{tag:string, uses:int}>}> $tagless games with keys from a site that asks for the hashtag, and none set
 */
?>
<h1><?= e(__('ui.nav.games')) ?></h1>
<p class="muted">
    <?= e(__('ui.message.games_intro')) ?>
    <a href="<?= e(url('/admin/import')) ?>"><?= e(__('ui.action.import_instead')) ?></a>
</p>

<?php
$A = static fn (string $key): string => __('ui.game_actions.' . $key);
$suite = [
    'dates'      => $steamReady && $actions['dates'] > 0,
    'artwork'    => $steamReady && $actions['artwork'] > 0,
    'convert'    => $steamReady && $actions['convert'] > 0,
    'categories' => $twitchReady && $actions['categories'] > 0,
];
?>
<section class="card game-actions" data-game-actions data-changed-label="<?= e($A('changed')) ?>" data-failed-label="<?= e($A('failed')) ?>" data-gone-label="<?= e($A('gone')) ?>">
    <div class="card-head"><h2><?= e($A('title')) ?></h2></div>
    <p class="muted small"><?= e($A('intro')) ?></p>
    <div class="action-suite">
        <?php foreach ($suite as $key => $ready): ?>
            <div class="action-item">
                <div>
                    <strong><?= e($A($key)) ?></strong>
                    <small class="muted block"><?= e($A($key . '_hint')) ?></small>
                    <small class="muted block"><?= e($actions[$key] === 1 ? $A('games_count_one') : sprintf($A('games_count'), StatsView::num($actions[$key]))) ?></small>
                </div>
                <button type="button" class="btn" data-game-action="<?= e($key) ?>"<?= $ready ? '' : ' disabled' ?>><?= e($A('run')) ?></button>
            </div>
        <?php endforeach; ?>
        <div class="action-item">
            <div>
                <strong><?= e(__('ui.game_hashtags.title')) ?></strong>
                <small class="muted block"><?= e($A('hashtags_hint')) ?></small>
                <small class="muted block"><?= e(count($tagless) === 1 ? $A('games_count_one') : sprintf($A('games_count'), StatsView::num(count($tagless)))) ?></small>
            </div>
            <button type="button" class="btn" data-modal-form="#add-hashtags" data-modal-title="<?= e(__('ui.game_hashtags.title')) ?>"<?= $tagless === [] ? ' disabled' : '' ?>><?= e($A('open')) ?></button>
        </div>
    </div>
    <div class="followers-progress" data-game-action-progress hidden>
        <div class="followers-progress-track"><div class="followers-progress-fill" data-game-action-fill></div></div>
        <p class="small" data-game-action-text aria-live="polite"></p>
        <div class="game-action-result small" data-game-action-result></div>
    </div>
</section>

<section class="card">
    <div class="card-head">
        <h2><?= e(__('ui.nav.games')) ?> (<?= count($games) ?>)</h2>
        <div class="card-actions">
            <?php if ($manual > 0 || $manualOnly): ?>
                <a class="btn<?= $manualOnly ? ' primary' : '' ?>" href="<?= e(url($manualOnly ? '/admin/games' : '/admin/games?source=manual')) ?>">
                    <?= e(sprintf(__('ui.action.show_manual_games'), $manual)) ?>
                </a>
            <?php endif; ?>
            <button type="button" class="btn primary" data-modal-form="#add-game"
                    data-modal-title="<?= e(__('ui.action.create')) ?>"><?= e(__('ui.action.create')) ?></button>
        </div>
    </div>

<form id="add-game" method="post" action="<?= e(url('/admin/games')) ?>" class="subform hidden">
        <?= Csrf::field() ?>
        <?php if ($twitchReady): ?>
            <label>
                <span><?= e(__('ui.field.twitch_category')) ?></span>
                <select name="category_id" data-picker="categories" data-placeholder="<?= e(__('ui.label.picker_search')) ?>">
                    <option value=""></option>
                </select>
            </label>
            <p class="muted small"><?= e(__('ui.message.add_game_admin_hint')) ?></p>
        <?php endif; ?>
        <div class="grid">
            <label>
                <span><?= e(__('ui.field.title')) ?></span>
                <input type="text" name="title" maxlength="<?= GameCatalog::TITLE_MAX ?>" <?= $twitchReady ? '' : 'required' ?>>
            </label>
            <label>
                <span><?= e(__('ui.nav.publishers')) ?></span>
                <select name="publisher_id" data-picker="publishers">
                    <option value=""></option>
                </select>
            </label>
            <label>
                <span><?= e(__('ui.nav.developers')) ?></span>
                <select name="developer_id" data-picker="developers">
                    <option value=""></option>
                </select>
            </label>
            <label>
                <span><?= e(__('ui.field.release_date')) ?></span>
                <input type="date" name="release_date">
            </label>
            <label>
                <span><?= e(__('ui.field.store_url')) ?></span>
                <input type="url" name="store_url" placeholder="https://">
            </label>
        </div>
        <label>
            <span><?= e(__('ui.field.description')) ?></span>
            <textarea name="description" rows="2"></textarea>
        </label>
        <button type="submit" class="btn primary"><?= e(__('ui.action.save')) ?></button>
    </form>

    <?php if ($games === []): ?>
        <p class="empty"><?= e(__('ui.message.empty_list')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th><?= e(__('ui.field.title')) ?></th>
                <th><?= e(__('ui.nav.publishers')) ?></th>
                <th><?= e(__('ui.nav.developers')) ?></th>
                <th><?= e(__('ui.field.release_date')) ?></th>
                <th><?= e(__('ui.field.source')) ?></th>
                <th><?= e(__('ui.field.twitch_category')) ?></th>
                <th><?= e(__('ui.field.game_hashtag')) ?></th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($games as $game): ?>
                <tr<?= row_art($game['art_path'], $game['art_version']) ?>>
                    <td data-card-title data-label="<?= e(__('ui.field.title')) ?>">
                        <?php if (safe_url($game['store_url'])): ?>
                            <a href="<?= e(safe_url($game['store_url'])) ?>" target="_blank" rel="noopener noreferrer"><?= game_name($game['title']) ?></a>
                        <?php else: ?>
                            <?= game_name($game['title']) ?>
                        <?php endif; ?>
                    </td>
                    <td data-label="<?= e(__('ui.nav.publishers')) ?>"><?= e($game['publisher_name'] ?: '—') ?></td>
                    <td data-label="<?= e(__('ui.nav.developers')) ?>"><?= e($game['developer_name'] ?: '—') ?></td>
                    <td data-label="<?= e(__('ui.field.release_date')) ?>"><?= e(fmt_date($game['release_date'])) ?></td>
                    <td data-label="<?= e(__('ui.field.source')) ?>"><?= $game['source_provider'] ? e(code_label('api_provider', $game['source_provider'])) : '<span class="badge warn">' . e(__('ui.label.by_hand')) . '</span>' ?></td>
                    <td data-label="<?= e(__('ui.field.twitch_category')) ?>">
                        <?php if ($game['twitch_category_source'] === TwitchCategories::DEFAULT_SOURCE): ?>
                            <span class="badge" title="<?= e(__('ui.message.twitch_category_default_hint')) ?>"><?= e($game['twitch_category_name']) ?> · <?= e(__('ui.label.default')) ?></span>
                        <?php else: ?>
                            <span class="badge twitch-cat"><?= e($game['twitch_category_name']) ?></span>
                        <?php endif; ?>
                    </td>
                    <td data-label="<?= e(__('ui.field.game_hashtag')) ?>">
                        <?php if ($game['hashtag']): ?>
                            <code><?= e($game['hashtag']) ?></code>
                        <?php else: ?>
                            <?php $guess = GameHashtag::suggest((string) $game['title']); ?>
                            <form method="post" action="<?= e(url('/admin/games/hashtag')) ?>" class="hashtag-confirm">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="game_id" value="<?= (int) $game['id'] ?>">
                                <input type="hidden" name="hashtag" value="<?= e($guess) ?>">
                                <span class="muted" title="<?= e(__('ui.label.hashtag_guess_hint')) ?>"><?= e($guess) ?> · <?= e(__('ui.label.guess')) ?></span>
                                <button type="submit" class="btn small" title="<?= e(__('ui.label.hashtag_confirm_hint')) ?>"><?= e(__('ui.action.confirm')) ?></button>
                            </form>
                        <?php endif; ?>
                    </td>
                    <td class="rowactions">
                        <?php $gameId = (string) (int) $game['id']; ?>
                        <?php if ($steamReady && !$game['source_provider']): ?>
                            <button type="button" class="btn small primary" data-modal-form="#steam-game" data-modal-title="<?= e($game['title']) ?>"
                                    data-fill="<?= e(json_encode([
                                        'fields' => ['game_id' => $gameId],
                                        'attrs'  => ['[name=ref]' => ['data-query' => trim((string) preg_replace('/\s*\((?:19|20)\d{2}\)\s*$/', '', (string) $game['title']))]],
                                    ], JSON_UNESCAPED_UNICODE)) ?>"><?= icon_label('search', __('ui.action.find_on_steam')) ?></button>
                        <?php endif; ?>
                        <?php if ($twitchReady): ?>
                            <button type="button" class="btn small" data-modal-form="#category-game" data-modal-title="<?= e($game['title']) ?>"
                                    data-fill="<?= e(json_encode([
                                        'fields'  => ['game_id' => $gameId],
                                        'options' => ['category_id' => $game['twitch_category_source'] !== TwitchCategories::DEFAULT_SOURCE && $game['twitch_category_id']
                                            ? [['value' => (string) $game['twitch_category_id'], 'text' => (string) $game['twitch_category_name']]] : []],
                                    ], JSON_UNESCAPED_UNICODE)) ?>"><?= icon_label('twitch', __('ui.field.twitch_category')) ?></button>
                        <?php endif; ?>
                        <?php $guess = GameHashtag::suggest((string) $game['title']); ?>
                        <button type="button" class="btn small" data-modal-form="#hashtag-game" data-modal-title="<?= e($game['title']) ?>"
                                data-fill="<?= e(json_encode([
                                    'fields' => ['game_id' => $gameId, 'hashtag' => (string) ($game['hashtag'] ?? '')],
                                    'attrs'  => ['[name=hashtag]' => ['placeholder' => $guess]],
                                    'text'   => ['[data-hashtag-guess]' => sprintf(__('ui.label.hashtag_guess'), $guess)],
                                ], JSON_UNESCAPED_UNICODE)) ?>"><?= icon_label('hash', __('ui.field.game_hashtag')) ?></button>
                        <button type="button" class="btn small danger-btn row-delete"
                                data-endpoint="/admin/catalogue/delete" data-kind="game"
                                data-id="<?= (int) $game['id'] ?>" data-label="<?= e($game['title']) ?>">
                            <?= icon_label('trash', __('ui.action.delete')) ?>
                        </button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($steamReady): ?>
    <form id="steam-game" method="post" action="<?= e(url('/admin/games/steam')) ?>" class="subform hidden">
        <?= Csrf::field() ?>
        <input type="hidden" name="game_id" value="">
        <p class="muted small"><?= e(__('ui.message.find_on_steam_explain')) ?></p>
        <label>
            <span><?= e(__('ui.label.steam_game')) ?></span>
            <select name="ref" required data-picker="steam" data-placeholder="<?= e(__('ui.label.picker_search')) ?>" data-query="">
                <option value=""></option>
            </select>
        </label>
        <div class="card-actions">
            <button type="submit" class="btn primary"><?= e(__('ui.action.use_steam_game')) ?></button>
            <button type="button" class="btn row-cancel"><?= e(__('ui.action.cancel')) ?></button>
        </div>
    </form>
<?php endif; ?>

<?php if ($twitchReady): ?>
    <form id="category-game" method="post" action="<?= e(url('/admin/games/category')) ?>" class="subform hidden">
        <?= Csrf::field() ?>
        <input type="hidden" name="game_id" value="">
        <p class="muted small"><?= e(__('ui.message.twitch_category_explain')) ?></p>
        <label>
            <span><?= e(__('ui.field.twitch_category')) ?></span>
            <select name="category_id" data-picker="categories" data-placeholder="<?= e(__('ui.label.picker_search')) ?>">
                <option value=""></option>
            </select>
        </label>
        <div class="card-actions">
            <button type="submit" class="btn primary"><?= e(__('ui.action.save')) ?></button>
            <button type="submit" name="find" value="1" class="btn"><?= e(__('ui.action.find_automatically')) ?></button>
            <button type="button" class="btn row-cancel"><?= e(__('ui.action.cancel')) ?></button>
        </div>
    </form>
<?php endif; ?>

<form id="hashtag-game" method="post" action="<?= e(url('/admin/games/hashtag')) ?>" class="subform hidden">
    <?= Csrf::field() ?>
    <input type="hidden" name="game_id" value="">
    <p class="muted small"><?= e(__('ui.message.game_hashtag_explain')) ?></p>
    <label>
        <span><?= e(__('ui.field.game_hashtag')) ?></span>
        <input type="text" name="hashtag" value="" placeholder=""
               maxlength="81" pattern="#?[A-Za-z0-9_]{1,80}" autocomplete="off" spellcheck="false">
        <small class="muted" data-hashtag-guess></small>
    </label>
    <div class="card-actions">
        <button type="submit" class="btn primary"><?= e(__('ui.action.save')) ?></button>
        <button type="button" class="btn" data-fill-from-placeholder><?= e(__('ui.action.use_guess')) ?></button>
        <button type="button" class="btn row-cancel"><?= e(__('ui.action.cancel')) ?></button>
    </div>
</form>

<?php if ($tagless !== []): ?>
<form id="add-hashtags" method="post" action="<?= e(url('/admin/games/hashtags')) ?>" class="subform hidden" autocomplete="off" data-pick-form>
    <?= Csrf::field() ?>
    <p class="muted small"><?= e(__('ui.game_hashtags.help')) ?></p>
    <div class="table-wrap">
        <table class="table hashtag-batch">
            <thead><tr>
                <th class="pick-cell"><input type="checkbox" data-pick-all aria-label="<?= e(__('ui.game_hashtags.pick_all')) ?>" title="<?= e(__('ui.game_hashtags.pick_all')) ?>"></th>
                <th><?= e(__('ui.field.title')) ?></th>
                <th><?= e(__('ui.field.game_hashtag')) ?></th>
                <th><?= e(__('ui.game_hashtags.sites')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($tagless as $row): ?>
                <tr data-pick-row>
                    <td class="pick-cell"><input type="checkbox" name="pick[]" value="<?= (int) $row['id'] ?>" data-pick
                                                 aria-label="<?= e(sprintf(__('ui.game_hashtags.pick'), $row['title'])) ?>"></td>
                    <td><?= game_name($row['title']) ?></td>
                    <td><input type="text" name="hashtags[<?= (int) $row['id'] ?>]" value="<?= e($row['suggest']) ?>"
                               maxlength="81" data-pattern="#?[A-Za-z0-9_]{1,80}" spellcheck="false"
                               aria-label="<?= e(sprintf(__('ui.game_hashtags.for'), $row['title'])) ?>">
                        <?php if ($row['used'] !== []): ?>
                            <div class="hashtag-used">
                                <span class="muted small"><?= e(__('ui.game_hashtags.used')) ?></span>
                                <?php foreach ($row['used'] as $used): ?>
                                    <button type="button" class="chip" data-hashtag-use="<?= e($used['tag']) ?>"
                                            title="<?= e(sprintf(__('ui.game_hashtags.used_times'), $used['uses'])) ?>"><?= e($used['tag']) ?></button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td class="muted small"><?= e($row['sites']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="card-actions">
        <button type="submit" class="btn primary" data-pick-submit disabled><?= e(__('ui.game_hashtags.save')) ?> <span data-pick-count></span></button>
        <button type="button" class="btn row-cancel"><?= e(__('ui.action.cancel')) ?></button>
    </div>
</form>
<?php endif; ?>
