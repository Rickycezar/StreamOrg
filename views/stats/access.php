<?php
/**
 * Who else can see the streamer's statistics: moderators let in by
 * Twitch account, with a form to add one and a button to take access away.
 * They see this channel only, signed in with their Twitch as viewers.
 *
 * @var list<array> $moderators @var StatsLinks $links @var list<array> $channels @var int $channel @var int $days
 */
$S = static fn (string $key): string => __('ui.stats_access.' . $key);
?>
<?= View::partial('stats/_nav', ['active' => 'access', 'days' => $days, 'links' => $links, 'channels' => $channels, 'current' => $channel]) ?>

<div class="stats-head">
    <div class="stats-title-block">
        <h1><?= e($S('title')) ?></h1>
        <p class="muted"><?= e($S('intro')) ?></p>
    </div>
</div>

<section class="card stats-card">
    <form method="post" action="<?= e(url('/stats/access')) ?>" class="stats-access-form">
        <?= Csrf::field() ?>
        <label for="stats-access-login"><?= e($S('login_label')) ?></label>
        <div class="stats-access-row">
            <input id="stats-access-login" name="login" type="text" required maxlength="26" autocomplete="off" placeholder="<?= e($S('login_hint')) ?>">
            <button type="submit" class="btn primary"><?= e($S('add')) ?></button>
        </div>
        <p class="muted small"><?= e(sprintf($S('how'), url('/stats'))) ?></p>
    </form>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($S('list')) ?></h2><small class="muted"><?= e(sprintf($S('count'), count($moderators), StatsAccess::MAX)) ?></small></div>
    <?php if ($moderators === []): ?>
        <p class="empty"><?= e($S('none')) ?></p>
    <?php else: ?>
        <ul class="plain-list stats-events">
            <?php foreach ($moderators as $m): ?>
                <li class="stats-access-item">
                    <span><strong><?= e($m['display_name'] ?: $m['twitch_login']) ?></strong> <small class="muted">@<?= e($m['twitch_login']) ?> · <?= e(sprintf($S('since'), fmt_date($m['granted_at']))) ?></small></span>
                    <form method="post" action="<?= e(url('/stats/access/revoke')) ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="twitch_user_id" value="<?= e($m['twitch_user_id']) ?>">
                        <button type="submit" class="btn small danger"><?= e($S('revoke')) ?></button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
