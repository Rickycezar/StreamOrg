<?php
/**
 * Keys → Given keys: everyone a key was given or promised to, newest
 * first — the key (once decided), the giveaway or direct gift it came
 * from, how they won, when their link was made and when they took the
 * key, and the state. A link not used yet can be copied or withdrawn.
 * Give a key (straight to someone) and New giveaway are on top.
 * A search finds a person's (or a game's) keys; "By person" sums the keys
 * each one took, as direct gifts and as giveaway prizes.
 *
 * @var list<array> $rows @var list<array> $people @var string $q @var string $view
 * @var list<array> $giveRows @var list<array> $giveCustom what the give form offers @var bool $twitchReady @var ?int $fresh
 */
$counts = array_count_values(array_column($rows, 'state'));
$query  = static fn (array $with): string => url('/keys/given' . (($built = http_build_query(array_filter($with + ['q' => $q], static fn ($v): bool => $v !== '' && $v !== null))) !== '' ? '?' . $built : ''));
?>
<div class="page-head">
    <h1><?= e(__('ui.nav.given_keys')) ?></h1>
    <div class="page-actions">
        <?php if ($twitchReady && ($giveRows !== [] || $giveCustom !== [])): ?>
            <button type="button" class="btn primary" data-modal-form="#give-key" data-modal-title="<?= e(__('ui.action.give_key')) ?>"><?= e(__('ui.action.give_key')) ?></button>
        <?php endif; ?>
        <a class="btn" href="<?= e(url('/giveaways#new')) ?>">+ <?= e(__('ui.action.new_giveaway')) ?></a>
    </div>
</div>
<p class="muted"><?= e(__('ui.message.given_keys_intro')) ?></p>

<section class="tiles compact">
    <?php foreach (['waiting', 'claimed', 'expired', 'cancelled'] as $state): ?>
        <div class="tile">
            <span class="tile-value"><?= (int) ($counts[$state] ?? 0) ?></span>
            <span class="tile-label"><?= e(__('ui.label.winner_state_' . $state)) ?></span>
        </div>
    <?php endforeach; ?>
</section>

<form class="card filters" method="get" action="<?= e(url('/keys/given')) ?>" data-filters>
    <?php if ($view === 'people'): ?><input type="hidden" name="view" value="people"><?php endif; ?>
    <?= View::partial('partials/filter_search', ['value' => $q, 'placeholder' => __('ui.label.given_search')]) ?>
    <?= View::partial('partials/filter_actions', ['clear' => '/keys/given' . ($view === 'people' ? '?view=people' : ''), 'active' => $q !== '']) ?>
</form>

<nav class="segmented given-views" aria-label="<?= e(__('ui.label.given_views')) ?>">
    <a href="<?= e($query(['view' => null])) ?>" class="<?= $view === 'list' ? 'active' : '' ?>"<?= $view === 'list' ? ' aria-current="page"' : '' ?>><?= e(__('ui.label.given_view_list')) ?></a>
    <a href="<?= e($query(['view' => 'people'])) ?>" class="<?= $view === 'people' ? 'active' : '' ?>"<?= $view === 'people' ? ' aria-current="page"' : '' ?>><?= e(__('ui.label.given_view_people')) ?> <small class="muted">(<?= count($people) ?>)</small></a>
</nav>

<?php if ($view === 'people'): ?>
<section class="card">
    <?php if ($people === []): ?>
        <p class="empty"><?= e(__($q !== '' ? 'ui.message.given_search_none' : 'ui.message.given_keys_none')) ?></p>
    <?php else: ?>
        <p class="muted small"><?= e(__('ui.message.given_people_hint')) ?></p>
        <div class="table-wrap">
            <table data-sortable>
                <thead>
                <tr>
                    <th data-col="who"><?= e(__('ui.label.beneficiary')) ?></th>
                    <th data-col="direct" class="num"><?= e(__('ui.label.given_direct_keys')) ?></th>
                    <th data-col="prizes" class="num"><?= e(__('ui.label.given_prize_keys')) ?></th>
                    <th data-col="total" class="num"><?= e(__('ui.label.given_total_keys')) ?></th>
                    <th data-col="waiting" class="num"><?= e(__('ui.label.winner_state_waiting')) ?></th>
                    <th data-col="last"><?= e(__('ui.label.given_last')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($people as $p): ?>
                    <tr>
                        <td data-card-title data-col="who" data-label="<?= e(__('ui.label.beneficiary')) ?>">
                            <a href="<?= e(url('/keys/given?q=' . rawurlencode($p['login']))) ?>" title="<?= e(__('ui.label.given_see_keys')) ?>"><strong><?= e($p['name']) ?></strong></a>
                            <small class="muted block">@<?= e($p['login']) ?></small>
                        </td>
                        <td data-col="direct" class="num" data-label="<?= e(__('ui.label.given_direct_keys')) ?>"><?= (int) $p['direct'] ?></td>
                        <td data-col="prizes" class="num" data-label="<?= e(__('ui.label.given_prize_keys')) ?>"><?= (int) $p['prizes'] ?><?php if ($p['custom'] > 0): ?> <small class="muted" title="<?= e(__('ui.label.vault_kind_custom')) ?>">+<?= (int) $p['custom'] ?> <?= Icons::svg('gift') ?></small><?php endif; ?></td>
                        <td data-col="total" class="num" data-label="<?= e(__('ui.label.given_total_keys')) ?>"><strong><?= (int) $p['total'] ?></strong></td>
                        <td data-col="waiting" class="num" data-label="<?= e(__('ui.label.winner_state_waiting')) ?>"><?= $p['waiting'] > 0 ? (int) $p['waiting'] : '<span class="muted">—</span>' ?></td>
                        <td data-col="last" data-sort="<?= e(sort_key($p['last'])) ?>" data-label="<?= e(__('ui.label.given_last')) ?>"><?= e(fmt_date($p['last'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php else: ?>
<section class="card">
    <?php if ($rows === []): ?>
        <p class="empty"><?= e(__($q !== '' ? 'ui.message.given_search_none' : 'ui.message.given_keys_none')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table data-sortable data-table="given_keys">
                <thead>
                <tr>
                    <th class="col-actions"><span class="visually-hidden"><?= e(__('ui.label.actions')) ?></span></th>
                    <th data-col="who"><?= e(__('ui.label.beneficiary')) ?></th>
                    <th data-col="key"><?= e(__('ui.field.key')) ?></th>
                    <th data-col="from"><?= e(__('ui.label.given_from')) ?></th>
                    <th data-col="how"><?= e(__('ui.label.given_how')) ?></th>
                    <th data-col="sent"><?= e(__('ui.label.given_sent')) ?></th>
                    <th data-col="taken"><?= e(__('ui.label.given_taken')) ?></th>
                    <th data-col="state"><?= e(__('ui.field.status')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr class="state-<?= e($r['state']) ?><?= $fresh === (int) $r['winner_id'] ? ' just-added' : '' ?>"<?= $r['key_id'] ? row_art($r['art_path'], $r['art_version']) : '' ?>>
                        <td class="rowactions">
                            <?php if ($r['answer'] !== null): ?>
                                <textarea class="visually-hidden" id="given-answer-<?= (int) $r['winner_id'] ?>" readonly tabindex="-1" aria-hidden="true"><?= e($r['answer']) ?></textarea>
                                <button type="button" class="btn small" data-copy="#given-answer-<?= (int) $r['winner_id'] ?>"><?= icon_label('copy', __('ui.custom_prize.copy_answer')) ?></button>
                            <?php endif; ?>
                            <?php if ($r['link'] !== null): ?>
                                <input type="text" class="visually-hidden" id="given-link-<?= (int) $r['winner_id'] ?>" value="<?= e($r['link']) ?>" readonly tabindex="-1" aria-hidden="true">
                                <button type="button" class="btn small<?= $fresh === (int) $r['winner_id'] ? ' primary' : '' ?>" data-copy="#given-link-<?= (int) $r['winner_id'] ?>"><?= icon_label('link', __('ui.action.copy_link')) ?></button>
                                <form method="post" action="<?= e(url('/keys/given/cancel')) ?>">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="winner_id" value="<?= (int) $r['winner_id'] ?>">
                                    <button type="submit" class="btn small ghost" data-confirm="<?= e(__($r['is_direct'] ? 'ui.message.gift_cancel_confirm' : 'ui.message.winner_cancel_confirm')) ?>"><?= icon_label('undo', __('ui.action.withdraw')) ?></button>
                                </form>
                            <?php endif; ?>
                        </td>
                        <td data-col="who" data-label="<?= e(__('ui.label.beneficiary')) ?>">
                            <a href="https://twitch.tv/<?= e(rawurlencode((string) $r['twitch_login'])) ?>" target="_blank" rel="noopener noreferrer"><strong><?= e((string) ($r['display_name'] ?: $r['twitch_login'])) ?></strong></a>
                            <small class="muted block">@<?= e((string) $r['twitch_login']) ?></small>
                        </td>
                        <td data-card-title data-col="key" data-label="<?= e(__('ui.field.key')) ?>">
                            <?php if ($r['custom_id'] !== null): ?>
                                <div class="cp-row">
                                    <?= View::partial('keys/_custom_look', CustomPrizes::look($r)) ?>
                                    <span>
                                        <?= game_name((string) $r['game_title']) ?>
                                        <small class="muted block"><?= e(__('ui.custom_prize.kind_' . $r['custom_kind'])) ?><?php if ($r['custom_kind'] === 'answer' && $r['state'] === 'claimed' && $r['answer'] === null): ?> · <?= e(__('ui.custom_prize.answer_waiting')) ?><?php endif; ?></small>
                                        <?php if ($r['answer'] !== null): ?>
                                            <span class="given-answer" title="<?= e(sprintf(__('ui.custom_prize.answered_on'), fmt_datetime($r['answered_at'], 'd/m H:i'))) ?>"><?= pii($r['answer']) ?></span>
                                        <?php endif; ?>
                                    </span>
                                </div>
                            <?php elseif ($r['key_id']): ?>
                                <?= game_name((string) $r['game_title']) ?>
                                <small class="muted block"><?= e(code_label('game_platform', $r['platform_code']) . ($r['key_site'] ? ' · ' . code_label('key_platform', $r['key_site']) : '')) ?></small>
                            <?php elseif (!$r['is_direct'] && $r['winner_mode'] === 'pick' && in_array($r['state'], ['waiting', 'expired'], true)): ?>
                                <span class="muted"><?= e(__('ui.label.given_picks')) ?></span>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td data-col="from" data-label="<?= e(__('ui.label.given_from')) ?>">
                            <?php if ($r['is_direct']): ?>
                                <span class="badge"><?= e(__('ui.label.direct_gift')) ?></span>
                            <?php else: ?>
                                <a href="<?= e(url('/giveaways/show?id=' . (int) $r['giveaway_id'])) ?>"><?= e((string) $r['giveaway_title']) ?></a>
                            <?php endif; ?>
                        </td>
                        <td data-col="how" data-label="<?= e(__('ui.label.given_how')) ?>"><?= e(code_label('winner_method', $r['method'])) ?></td>
                        <td data-col="sent" data-sort="<?= e(sort_key($r['sent_at'])) ?>" data-label="<?= e(__('ui.label.given_sent')) ?>"><?= e(fmt_datetime($r['sent_at'])) ?></td>
                        <td data-col="taken" data-sort="<?= e(sort_key($r['claimed_at'])) ?>" data-label="<?= e(__('ui.label.given_taken')) ?>"><?= e($r['claimed_at'] ? fmt_datetime($r['claimed_at']) : '—') ?></td>
                        <td data-col="state" data-label="<?= e(__('ui.field.status')) ?>">
                            <span class="badge winner-<?= e($r['state']) ?>"><?= e(__('ui.label.winner_state_' . $r['state'])) ?></span>
                            <?php if ($r['state'] === 'waiting'): ?><small class="muted block"><?= e(sprintf(__('ui.label.given_until'), fmt_date($r['expires_at']))) ?></small><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($twitchReady): ?>
    <?= View::partial('keys/_give_form', ['rows' => $giveRows, 'custom' => $giveCustom]) ?>
<?php endif; ?>
