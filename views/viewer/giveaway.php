<?php
/**
 * A giveaway's public prize page (the link the chat bot gives): a banner
 * of the prizes' art behind the streamer and the giveaway's name, where
 * it stands and how many games are in play, how to enter by chat, its
 * rules, and the prizes as cards of the game's own art (backdrop, logo,
 * box art), with its platform, developer, year and a few words about it;
 * in the order the streamer put them in (several keys of the same game
 * are one card, "3 keys", where its first key is), a bundle lists the
 * games it includes, and the first prize still in play is featured. The
 * prizes already won follow, quieter, with the winner's name, and a way
 * to the viewer's own prizes. A custom prize shows its picture or icon,
 * kind and description. Never a key code, nor a custom prize's text.
 *
 * @var array $giveaway @var list<array> $prizes @var array<int, array<string, string>> $art the games' art by id
 * @var ?string $join the chat command that enters it, when it takes entries now
 */
$g        = $giveaway;
$streamer = $g['streamer_name'] ?: $g['streamer_username'];
$avatar   = Avatars::url(['avatar_path' => $g['avatar_path'], 'avatar_updated_at' => $g['avatar_updated_at']]);

$groups = [];
foreach ($prizes as $p) {
    if ($p['winner_name'] !== null) {
        continue;
    }
    $key = ($p['custom_id'] !== null ? 'c' . $p['custom_id'] : $p['game_id']) . '|' . $p['platform_code'] . '|' . implode(',', array_column($p['extras'], 'game_id'));
    $groups[$key] = ($groups[$key] ?? ['prize' => $p, 'count' => 0]);
    $groups[$key]['count']++;
}
$open = array_values($groups);
$won  = array_values(array_filter($prizes, static fn (array $p): bool => $p['winner_name'] !== null));

$status = match ($g['status']) {
    'open'    => $g['ends_at'] ? sprintf(__('ui.viewer.giveaway_open_until'), fmt_datetime($g['ends_at'])) : __('ui.viewer.giveaway_open'),
    'planned' => $g['starts_at'] ? sprintf(__('ui.viewer.giveaway_starts'), fmt_datetime($g['starts_at'])) : __('ui.viewer.giveaway_soon'),
    'closed'  => __('ui.viewer.giveaway_closed'),
    default   => __('ui.viewer.giveaway_finished'),
};

$banner = [];
foreach ($prizes as $p) {
    $src = $art[(int) $p['game_id']]['backdrop'] ?? $art[(int) $p['game_id']]['wide'] ?? null;
    if ($src !== null && !in_array($src, $banner, true)) {
        $banner[] = $src;
    }
}
$banner = array_slice($banner, 0, 6);
$keys   = array_sum(array_column($open, 'count'));

$card = static function (array $p, int $count, bool $featured) use ($art): void {
    $custom   = $p['custom_id'] !== null ? CustomPrizes::look($p) : null;
    $a        = $custom === null ? ($art[(int) $p['game_id']] ?? []) : array_filter(['backdrop' => $custom['image']]);
    $backdrop = $a['backdrop'] ?? $a['wide'] ?? null;
    $year     = $p['release_date'] ? substr((string) $p['release_date'], 0, 4) : null;
    $meta     = array_filter([$p['developer'] ?? null, $year]);
    $about    = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) ($p['description'] ?? ''))));
    $won      = $p['winner_name'] !== null; ?>
    <article class="gw-card<?= $won ? ' is-won' : '' ?><?= $featured ? ' is-featured' : '' ?><?= $backdrop === null ? ' no-art' : '' ?>">
        <?php if ($backdrop !== null): ?><img class="gw-backdrop" src="<?= e($backdrop) ?>" alt="" loading="lazy"><?php endif; ?>
        <span class="gw-shade" aria-hidden="true"></span>
        <div class="gw-top">
            <span class="gw-chip"><?= e($custom !== null ? __('ui.custom_prize.kind_' . $p['custom_kind']) : code_label('game_platform', $p['platform_code'])) ?></span>
            <?php if ($count > 1): ?><span class="gw-chip gw-count"><?= e(sprintf(__('ui.viewer.prize_keys'), $count)) ?></span><?php endif; ?>
            <?php if ($featured): ?><span class="gw-chip gw-star"><?= e(__('ui.viewer.prize_featured')) ?></span><?php endif; ?>
        </div>
        <div class="gw-content">
            <?php if ($custom !== null): ?>
                <?= View::partial('keys/_custom_look', $custom + ['class' => 'gw-box gw-custom']) ?>
            <?php elseif (isset($a['box'])): ?><img class="gw-box" src="<?= e($a['box']) ?>" alt="" loading="lazy"><?php endif; ?>
            <div class="gw-info">
                <?php if (isset($a['logo'])): ?>
                    <img class="gw-logo" src="<?= e($a['logo']) ?>" alt="<?= e((string) $p['base_title']) ?>" loading="lazy">
                <?php else: ?>
                    <h3 class="gw-title"><?= game_name((string) $p['base_title']) ?></h3>
                <?php endif; ?>
                <?php if ($meta !== []): ?><span class="gw-meta"><?= e(implode(' · ', $meta)) ?></span><?php endif; ?>
                <?php if ($about !== '' && !$won): ?><p class="gw-about"<?= $custom === null ? ' lang="en"' : '' ?>><?= e($about) ?></p><?php endif; ?>
                <?php if ($p['extras'] !== []): ?>
                    <div class="gw-bundle">
                        <span class="gw-bundle-label"><?= e(sprintf(__('ui.viewer.prize_includes'), count($p['extras']))) ?></span>
                        <ul>
                            <?php foreach ($p['extras'] as $x): $xa = $art[$x['game_id']]['wide'] ?? $art[$x['game_id']]['backdrop'] ?? null; ?>
                                <li><?php if ($xa !== null): ?><img src="<?= e($xa) ?>" alt="" loading="lazy"><?php endif; ?><span><?= game_name($x['title']) ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <?php if ($won): ?>
                    <span class="gw-winner"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0zM7 6H4a3 3 0 0 0 3 4M17 6h3a3 3 0 0 1-3 4"/></svg><?= e(sprintf(__('ui.viewer.won_by'), $p['winner_name'])) ?></span>
                    <?php if ($p['claimed_at']): ?><small class="gw-meta"><?= e(sprintf(__('ui.viewer.claimed_on'), fmt_date($p['claimed_at']))) ?></small><?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </article>
<?php };
?>
<section class="pub-prizes-page pub-giveaway">
    <header class="gw-hero">
        <?php if ($banner !== []): ?>
            <div class="gw-hero-art" aria-hidden="true">
                <?php foreach ($banner as $i => $src): ?><img src="<?= e($src) ?>" alt="" style="--i: <?= (int) $i ?>"><?php endforeach; ?>
            </div>
        <?php endif; ?>
        <div class="gw-hero-copy">
            <span class="pub-avatar">
                <?php if ($avatar): ?><img src="<?= e($avatar) ?>" alt=""><?php else: ?><span><?= e(mb_strtoupper(mb_substr($streamer, 0, 1))) ?></span><?php endif; ?>
            </span>
            <span class="lp-eyebrow"><?= e(sprintf(__('ui.viewer.giveaway_by'), $streamer)) ?></span>
            <h1><?= e($g['title']) ?></h1>
            <p class="pub-lead"><?= e($status) ?></p>
            <?php if ($keys > 0): ?><span class="gw-stat"><?= e(sprintf(__(array_filter(array_column(array_column($open, 'prize'), 'custom_id')) !== [] ? 'ui.viewer.prizes_in_play_any' : 'ui.viewer.prizes_in_play'), $keys)) ?></span><?php endif; ?>
        </div>
    </header>

    <?php if ($join !== null): ?>
        <div class="pub-card pub-join">
            <span class="lp-eyebrow"><?= e(__('ui.viewer.how_to_enter')) ?></span>
            <p><?= e(__('ui.viewer.type_in_chat')) ?></p>
            <code class="pub-join-command"><?= e($join) ?></code>
            <?php if (!empty($g['twitch_login'])): ?>
                <a class="lp-btn pub-twitch small" href="https://www.twitch.tv/<?= e(rawurlencode((string) $g['twitch_login'])) ?>" target="_blank" rel="noopener noreferrer"><?= e(sprintf(__('ui.viewer.open_chat'), $streamer)) ?> ↗</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <p class="gw-mine">
        <span><?= e(__('ui.viewer.giveaway_mine')) ?></span>
        <a class="lp-btn viewer small" href="<?= e(url('/prizes')) ?>" data-turbo="false"><?= e(__('ui.viewer.giveaway_mine_button')) ?></a>
    </p>

    <?php if (!empty($g['rules_note'])): ?>
        <details class="pub-rules">
            <summary><?= e(__('ui.viewer.rules')) ?></summary>
            <p><?= nl2br(e((string) $g['rules_note'])) ?></p>
        </details>
    <?php endif; ?>

    <?php if ($prizes === []): ?>
        <div class="pub-state tone-muted">
            <span class="pub-state-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 11h16v10H4zM2 7h20v4H2zM12 7v14M12 7c-2-4-6-4-6-1.5S9 7 12 7zM12 7c2-4 6-4 6-1.5S15 7 12 7z"/></svg></span>
            <h2><?= e(__('ui.viewer.no_prizes_yet_title')) ?></h2>
            <p><?= e(__('ui.viewer.no_prizes_yet')) ?></p>
        </div>
    <?php endif; ?>

    <?php if ($open !== []): ?>
        <h2 class="pub-group"><?= e(sprintf(__('ui.viewer.prizes_to_win'), $keys)) ?></h2>
        <div class="gw-grid">
            <?php foreach ($open as $i => $group) { $card($group['prize'], $group['count'], $i === 0 && count($open) > 2); } ?>
        </div>
    <?php endif; ?>

    <?php if ($won !== []): ?>
        <h2 class="pub-group"><?= e(sprintf(__('ui.viewer.prizes_won'), count($won))) ?></h2>
        <div class="gw-grid is-won">
            <?php foreach ($won as $p) { $card($p, 1, false); } ?>
        </div>
    <?php endif; ?>
</section>
