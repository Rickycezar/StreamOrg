<?php
/**
 * "My prizes": the keys a viewer (or a creator, through their Twitch) won
 * and the prizes still waiting for them, as cards of the same size with
 * the games' art. A search box, a claimed / pending choice and a chip per
 * channel narrow them down. A claimed card opens into a dialog with its
 * codes (partly hidden, each with its own eye, copy and activation); a
 * pending card leads to its claim page. A custom prize shows its picture
 * and kind, and its dialog holds its secret, instructions or question
 * (viewer/_custom_prize). $keyLook picks how the codes
 * look in the dialog: 'ticket' (viewer/_tickets.php) or 'plain'
 * (viewer/_codes.php).
 *
 * @var array $viewer @var array $prizes @var array $pending @var bool $creator
 */
$items = [];

foreach ($prizes as $p) {
    if ($p['custom_id'] !== null) {
        $items[] = [
            'state'    => 'claimed',
            'channel'  => (string) ($p['streamer_name'] ?: $p['streamer_username']),
            'games'    => [['game_id' => 0, 'title' => (string) $p['game_title'], 'custom' => CustomPrizes::look($p)]],
            'title'    => (string) $p['game_title'],
            'origin'   => !empty($p['is_direct']) ? __('ui.label.direct_gift') : (string) $p['title'],
            'platform' => null,
            'kind'     => __('ui.custom_prize.kind_' . $p['custom_kind']),
            'date'     => sprintf(__('ui.viewer.claimed_on'), fmt_date($p['claimed_at'])),
            'warn'     => $p['custom_kind'] === 'answer' && $p['answered_at'] === null ? __('ui.viewer.answer_needed') : null,
            'codes'    => [],
            'custom'   => [
                'kind' => $p['custom_kind'], 'text' => $p['code'], 'description' => $p['custom_description'], 'answer' => $p['answer'],
                'answeredAt' => $p['answered_at'], 'token' => $p['token'], 'streamer' => (string) ($p['streamer_name'] ?: $p['streamer_username']),
            ],
        ];
        continue;
    }

    $codes = array_merge([['key_id' => (int) $p['key_id'], 'game_id' => (int) $p['game_id'], 'title' => $p['key_title'], 'platform_code' => $p['platform_code'], 'code' => $p['code']]], $p['extras'] ?? []);
    $codes = array_map(static fn (array $c): array => $c + ['vault' => $p['sent_to_vault_at'] !== null], $codes);
    $items[] = [
        'state'    => 'claimed',
        'channel'  => (string) ($p['streamer_name'] ?: $p['streamer_username']),
        'games'    => $codes,
        'title'    => (string) $p['game_title'],
        'origin'   => !empty($p['is_direct']) ? __('ui.label.direct_gift') : (string) $p['title'],
        'platform' => $p['platform_code'],
        'date'     => sprintf(__('ui.viewer.claimed_on'), fmt_date($p['claimed_at'])),
        'warn'     => $p['redeem_by'] ? (expiry_warning($p['redeem_by']) ?? sprintf(__('ui.label.redeem_by_date'), fmt_date($p['redeem_by']))) : null,
        'codes'    => $codes,
    ];
}

foreach ($pending as $w) {
    $origin  = !empty($w['is_direct']) ? __('ui.label.direct_gift') : (string) $w['title'];
    $w['games'] = array_map(static fn (array $game): array => empty($game['custom'])
        ? array_diff_key($game, ['custom' => true])
        : ['game_id' => 0, 'title' => (string) $game['title'], 'custom' => CustomPrizes::look($game)], $w['games']);
    $items[] = [
        'state'    => 'pending',
        'channel'  => (string) $w['streamer'],
        'games'    => $w['games'],
        'title'    => $w['games'] === [] ? $origin : $w['games'][0]['title'] . (count($w['games']) > 1 ? ' + ' . (count($w['games']) - 1) : ''),
        'origin'   => $w['games'] === [] ? __('ui.viewer.pick_prize') : $origin,
        'platform' => $w['platform_code'],
        'date'     => sprintf(__('ui.viewer.claim_until'), fmt_datetime($w['expires_at'], 'd/m H:i')),
        'warn'     => strtotime((string) $w['expires_at']) - time() < 2 * 86400 ? __('ui.viewer.ends_soon') : null,
        'link'     => $w['token'] ? url('/claim?t=' . rawurlencode($w['token'])) : null,
    ];
}

$pendingFirst = static fn (array $a, array $b): int => ($a['state'] === 'pending' ? 0 : 1) <=> ($b['state'] === 'pending' ? 0 : 1);
usort($items, $pendingFirst);

$channels = [];

foreach ($items as $item) {
    $channels[$item['channel']] = ($channels[$item['channel']] ?? 0) + 1;
}

ksort($channels, SORT_NATURAL | SORT_FLAG_CASE);
$ranked = $channels;
uksort($ranked, static fn (string $a, string $b): int => [$channels[$b], strtolower($a)] <=> [$channels[$a], strtolower($b)]);
$manyChannels = count($channels) > 8;
$chips = $manyChannels ? array_slice($ranked, 0, 6, true) : $ranked;
$gameIds = [];

foreach ($items as $item) {
    array_push($gameIds, ...array_map('intval', array_column($item['games'], 'game_id')));
}

$spent = Cosmetics::keyStates(array_merge(...array_map(static fn (array $i): array => array_column($i['codes'] ?? [], 'key_id'), $items)));
$art   = GameImages::artFor(Database::connection(), $gameIds);
$keyLook = 'ticket';
$thumb   = GameImages::artFor(Database::connection(), $gameIds, $keyLook === 'ticket' ? ['portrait', 'capsule', 'header'] : ['capsule', 'header']);
$urlOf = static fn (?array $a): ?string => $a === null ? null : GameImages::publicUrl($a['path'], $a['updated_at']);
$count = ['claimed' => count($prizes), 'pending' => count($pending)];
?>
<section class="vk-page is-wide">
    <header class="vk-hero">
        <span class="pub-avatar">
            <?php if ($pic = Avatars::viewerUrl($viewer)): ?><img src="<?= e($pic) ?>" alt="" referrerpolicy="no-referrer"><?php else: ?><span><?= e(mb_strtoupper(mb_substr((string) $viewer['twitch_login'], 0, 1))) ?></span><?php endif; ?>
        </span>
        <div>
            <span class="lp-eyebrow">@<?= e((string) $viewer['twitch_login']) ?></span>
            <h1><?= e(__('ui.viewer.prizes_title')) ?></h1>
        </div>
    </header>
    <?php $active = 'prizes'; require __DIR__ . '/_nav.php'; ?>

    <?php if ($items === []): ?>
        <div class="pub-state tone-muted">
            <span class="pub-state-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 11h16v10H4zM2 7h20v4H2zM12 7v14M12 7c-2-4-6-4-6-1.5S9 7 12 7zM12 7c2-4 6-4 6-1.5S15 7 12 7z"/></svg></span>
            <h2><?= e(__('ui.viewer.no_prizes_title')) ?></h2>
            <p><?= e(__('ui.viewer.no_prizes')) ?></p>
        </div>
    <?php else: ?>
        <div class="vk-toolbar" data-vk-filters>
            <label class="vk-search">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="search" data-vk-search placeholder="<?= e(__('ui.viewer.search_placeholder')) ?>" aria-label="<?= e(__('ui.viewer.search_label')) ?>" autocomplete="off">
            </label>
            <div class="vk-states" role="radiogroup" aria-label="<?= e(__('ui.viewer.state_label')) ?>">
                <?php foreach (['' => 'state_all', 'claimed' => 'state_claimed', 'pending' => 'state_pending'] as $state => $label): ?>
                    <label>
                        <input type="radio" name="vk-state" value="<?= $state ?>" data-vk-state<?= $state === '' ? ' checked' : '' ?>>
                        <span><?= e(__('ui.viewer.' . $label)) ?> <em><?= $state === '' ? count($items) : $count[$state] ?></em></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if (count($channels) > 1): ?>
            <div class="vk-channels" data-vk-channels role="tablist" aria-label="<?= e(__('ui.viewer.by_channel')) ?>">
                <button type="button" class="on" data-channel="" role="tab" aria-selected="true"><?= e(__('ui.viewer.all_channels')) ?> <span><?= count($items) ?></span></button>
                <?php $i = 0; foreach ($chips as $channel => $n): ?>
                    <button type="button" data-channel="<?= e($channel) ?>" role="tab" aria-selected="false"<?= $i++ >= 2 ? ' class="vk-chip-extra"' : '' ?>>@<?= e($channel) ?> <span><?= $n ?></span></button>
                <?php endforeach; ?>
                <?php if (count($channels) > 2): ?>
                    <div class="vk-more<?= $manyChannels ? '' : ' is-mobile-only' ?>">
                        <button type="button" class="vk-more-btn" data-vk-more aria-expanded="false" aria-controls="vk-channel-list">
                            <?php if ($manyChannels): ?><span class="vk-more-wide"><?= e(sprintf(__('ui.viewer.more_channels'), count($channels) - count($chips))) ?></span><?php endif; ?>
                            <span class="vk-more-narrow"><?= e(sprintf(__('ui.viewer.more_channels'), count($channels) - 2)) ?></span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                        </button>
                        <div class="vk-channel-pop" id="vk-channel-list" data-vk-channel-pop hidden>
                            <input type="search" data-vk-channel-search placeholder="<?= e(__('ui.viewer.channel_search')) ?>" aria-label="<?= e(__('ui.viewer.channel_search')) ?>" autocomplete="off">
                            <div class="vk-channel-list" role="listbox" aria-label="<?= e(__('ui.viewer.by_channel')) ?>">
                                <?php foreach ($channels as $channel => $n): ?>
                                    <button type="button" role="option" data-vk-pick="<?= e($channel) ?>">@<?= e($channel) ?> <span><?= $n ?></span></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="vk-grid">
            <?php foreach ($items as $item):
                $search = implode(' ', [...array_column($item['games'], 'title'), $item['title'], $item['channel'], $item['origin'], code_label('game_platform', $item['platform'])]);
                $claimed = $item['state'] === 'claimed';
                $tag = $claimed ? 'article' : ($item['link'] ? 'a' : 'article'); ?>
                <<?= $tag ?> class="vk-card is-<?= $item['state'] ?>" data-channel="<?= e($item['channel']) ?>" data-state="<?= $item['state'] ?>" data-search="<?= e($search) ?>"
                    <?php if ($claimed): ?>data-vk-open tabindex="0" role="button" aria-haspopup="dialog"<?php elseif ($item['link']): ?>href="<?= e($item['link']) ?>"<?php endif; ?>>
                    <?= View::partial('viewer/_cover', ['games' => $item['games'] ?: [['game_id' => 0, 'title' => $item['title']]], 'art' => $art, 'urlOf' => $urlOf, 'channel' => $item['channel']]) ?>
                    <div class="vk-card-body">
                        <h3><?= game_name((string) preg_replace('/ \+ (\d+)$/', "\u{00A0}+\u{00A0}$1", $item['title'])) ?></h3>
                        <p class="vk-meta">
                            <?php if ($item['platform']): ?><span><?= e(code_label('game_platform', $item['platform'])) ?></span><?php endif; ?>
                            <?php if (!empty($item['kind'])): ?><span><?= e($item['kind']) ?></span><?php endif; ?>
                            <span><?= e($item['origin']) ?></span>
                        </p>
                        <p class="vk-meta">
                            <span><?= e($item['date']) ?></span>
                            <?php if ($item['warn']): ?><span class="vk-warn"><?= e($item['warn']) ?></span><?php endif; ?>
                        </p>
                        <div class="vk-card-foot">
                            <?php if ($claimed && isset($item['custom'])): ?>
                                <span class="vk-keys-count"><?= e($item['kind']) ?></span>
                                <span class="vk-card-cta"><?= e(__('ui.viewer.open_prize')) ?> →</span>
                            <?php elseif ($claimed): ?>
                                <span class="vk-keys-count"><?= e(sprintf(__(count($item['codes']) === 1 ? 'ui.viewer.keys_one' : 'ui.viewer.keys_many'), count($item['codes']))) ?></span>
                                <span class="vk-card-cta"><?= e(__('ui.viewer.open_keys')) ?> →</span>
                            <?php else: ?>
                                <span class="vk-badge-pending"><?= e(__('ui.viewer.pending_badge')) ?></span>
                                <?php if ($item['link']): ?><span class="lp-btn primary small"><?= e(__('ui.viewer.claim_now')) ?></span><?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if ($claimed && isset($item['custom'])): ?>
                        <template data-vk-keys>
                            <?= View::partial('viewer/_custom_prize', $item['custom']) ?>
                        </template>
                    <?php elseif ($claimed): ?>
                        <template data-vk-keys>
                            <?= View::partial($keyLook === 'ticket' ? 'viewer/_tickets' : 'viewer/_codes', ['codes' => array_map(
                                static fn (array $c): array => $c + ['art' => $urlOf($thumb[(int) $c['game_id']] ?? null), 'spent' => $spent[(int) ($c['key_id'] ?? 0)] ?? null],
                                $item['codes']
                            )]) ?>
                        </template>
                    <?php endif; ?>
                </<?= $tag ?>>
            <?php endforeach; ?>
        </div>
        <p class="vk-empty" data-vk-empty hidden><?= e(__('ui.viewer.no_match')) ?></p>

        <dialog class="vk-modal" data-vk-modal aria-labelledby="vk-modal-title">
            <button type="button" class="vk-modal-close" data-vk-close aria-label="<?= e(__('ui.action.close')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
            <div class="vk-modal-art" data-vk-modal-art></div>
            <div class="vk-modal-body">
                <div data-vk-modal-head></div>
                <div class="vk-modal-keys" data-vk-modal-keys><div></div></div>
            </div>
        </dialog>
    <?php endif; ?>
</section>
