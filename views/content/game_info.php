<?php
/**
 * The games of a content, as a streamer presents them on stream: each
 * with its artwork, release date, developers, publishers, synopsis, its
 * latest Steam news post and, on demand, its Steam price now.
 *
 * @var list<array<string,mixed>> $games see GameDetails::forContent()
 */
?>
<div class="game-info">
<?php if ($games === []): ?>
    <p class="muted"><?= e(__('ui.game_info.no_games')) ?></p>
<?php endif; ?>
<?php foreach ($games as $game): ?>
    <section class="game-info-game">
        <header class="game-info-head">
            <?php if ($game['art']): ?><img class="game-info-art" src="<?= e($game['art']) ?>" alt="" loading="lazy"><?php endif; ?>
            <div>
                <h3><?= e($game['title']) ?></h3>
                <?php if ($game['store_url']): ?>
                    <a class="small" href="<?= e($game['store_url']) ?>" target="_blank" rel="noopener"><?= e(__($game['steam'] ? 'ui.game_info.steam_page' : 'ui.game_info.source_page')) ?></a>
                <?php endif; ?>
            </div>
        </header>
        <dl class="game-info-facts">
            <?php if ($game['steam']): ?>
                <dt><?= e(__('ui.game_info.price')) ?></dt>
                <dd class="game-info-price" data-game-price-box>
                    <button type="button" class="btn small" data-game-price="<?= (int) $game['id'] ?>"><?= e(__('ui.game_info.price_check')) ?></button>
                    <span data-game-price-text></span>
                </dd>
            <?php endif; ?>
            <dt><?= e(__('ui.field.release_date')) ?></dt>
            <dd>
                <?php if ($game['release_date'] && $game['precision'] === 'day'): ?>
                    <?= e(fmt_date($game['release_date'])) ?>
                <?php elseif ($game['release_date']): ?>
                    <?= e($game['release_raw'] ?: substr((string) $game['release_date'], 0, 4)) ?>
                <?php else: ?>
                    <span class="muted"><?= e(__('ui.label.no_release_date')) ?></span>
                <?php endif; ?>
            </dd>
            <dt><?= e(__('ui.nav.developers')) ?></dt>
            <dd><?= $game['developers'] !== [] ? e(implode(', ', $game['developers'])) : '<span class="muted">—</span>' ?></dd>
            <dt><?= e(__('ui.nav.publishers')) ?></dt>
            <dd><?= $game['publishers'] !== [] ? e(implode(', ', $game['publishers'])) : '<span class="muted">—</span>' ?></dd>
        </dl>
        <h4><?= e(__('ui.game_info.synopsis')) ?></h4>
        <p class="game-info-synopsis"><?= $game['synopsis'] !== null ? e($game['synopsis']) : '<span class="muted">' . e(__('ui.game_info.no_synopsis')) . '</span>' ?></p>
        <?php if ($game['steam']): ?>
            <h4><?= e(__('ui.game_info.news')) ?></h4>
            <?php if (is_array($game['news'])): ?>
                <article class="game-info-news">
                    <a href="<?= e(safe_url($game['news']['url'] ?? '') ?? '#') ?>" target="_blank" rel="noopener"><strong><?= e($game['news']['title'] ?? '') ?></strong></a>
                    <small class="muted"><?= e(fmt_date($game['news']['date'] ?? null)) ?></small>
                    <?php $newsText = (string) ($game['news']['text'] ?? $game['news']['excerpt'] ?? ''); ?>
                    <?php if ($newsText !== ''): ?><pre class="game-info-news-text"><?= e($newsText) ?></pre><?php endif; ?>
                </article>
            <?php else: ?>
                <p class="muted"><?= e(__('ui.game_info.no_news')) ?></p>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
</div>
