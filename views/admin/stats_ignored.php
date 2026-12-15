<?php
/**
 * Administration → Ignored accounts: the list every channel's viewer
 * statistics leave out, a form to add more, and a way to count one again.
 *
 * @var list<array> $accounts
 */
?>
<h1><?= e(__('ui.stats_ignored.title')) ?></h1>
<p class="muted"><?= e(__('ui.stats_ignored.intro')) ?></p>

<form class="card" method="post" action="<?= e(url('/admin/stats-ignored')) ?>">
    <?= Csrf::field() ?>
    <h2><?= e(__('ui.stats_ignored.add_title')) ?></h2>
    <label>
        <span><?= e(__('ui.stats_ignored.logins')) ?></span>
        <textarea name="logins" rows="3" required spellcheck="false" placeholder="nightbot&#10;streamelements"></textarea>
    </label>
    <label>
        <span><?= e(__('ui.stats_ignored.note')) ?> <small class="muted"><?= e(__('ui.label.optional')) ?></small></span>
        <input type="text" name="note" maxlength="200">
    </label>
    <div class="card-actions"><button type="submit" class="btn primary"><?= e(__('ui.stats_ignored.add')) ?></button></div>
</form>

<section class="card">
    <h2><?= e(__('ui.stats_ignored.list_title')) ?> (<?= count($accounts) ?>)</h2>
    <?php if ($accounts === []): ?>
        <p class="empty"><?= e(__('ui.stats_ignored.empty')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr>
                    <th><?= e(__('ui.stats_ignored.login')) ?></th>
                    <th><?= e(__('ui.stats_ignored.note')) ?></th>
                    <th><?= e(__('ui.stats_ignored.since')) ?></th>
                    <th></th>
                </tr></thead>
                <tbody>
                <?php foreach ($accounts as $a): ?>
                    <tr>
                        <td><a href="https://www.twitch.tv/<?= e(rawurlencode((string) $a['login'])) ?>" target="_blank" rel="noopener noreferrer">@<?= e((string) $a['login']) ?></a></td>
                        <td class="muted"><?= e((string) ($a['note'] ?? '')) ?></td>
                        <td class="muted small"><?= e(fmt_date($a['created_at'])) ?><?= $a['created_by_name'] !== null ? ' · ' . e((string) $a['created_by_name']) : '' ?></td>
                        <td class="actions">
                            <form method="post" action="<?= e(url('/admin/stats-ignored/remove')) ?>">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="login" value="<?= e((string) $a['login']) ?>">
                                <button type="submit" class="btn small ghost" data-confirm="<?= e(sprintf(__('ui.stats_ignored.remove_confirm'), (string) $a['login'])) ?>"><?= e(__('ui.stats_ignored.remove')) ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
