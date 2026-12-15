<?php
/**
 * Administration → Maintenance: the lock itself (with the viewer area
 * open or not and a message), the addresses that are never locked out
 * (with the one in use now), and the way-in address.
 *
 * @var bool $on @var bool $viewers @var list<string> $ips @var string $message
 * @var string $wayIn @var ?string $myIp @var bool $mine whether this request's address is on the list
 */
?>
<h1><?= e(__('ui.maintenance.title')) ?></h1>

<form method="post" action="<?= e(url('/admin/maintenance')) ?>">
    <?= Csrf::field() ?>
    <section class="card maint-card<?= $on ? ' is-on' : '' ?>">
        <div class="card-head">
            <h2><?= e(__('ui.maintenance.lock_title')) ?></h2>
            <span class="badge <?= $on ? 'warn' : 'ok' ?>"><?= e(__($on ? 'ui.maintenance.state_on' : 'ui.maintenance.state_off')) ?></span>
        </div>
        <p class="muted small"><?= e(__('ui.maintenance.lock_help')) ?></p>
        <label class="inline">
            <input type="checkbox" name="on" value="1" <?= $on ? 'checked' : '' ?>>
            <span><?= e(__('ui.maintenance.on_label')) ?></span>
        </label>
        <label class="inline">
            <input type="checkbox" name="viewers" value="1" <?= $viewers ? 'checked' : '' ?>>
            <span><?= e(__('ui.maintenance.viewers_label')) ?></span>
        </label>
        <label>
            <span><?= e(__('ui.maintenance.message_label')) ?> <small class="muted"><?= e(__('ui.label.optional')) ?></small></span>
            <textarea name="message" rows="2" maxlength="500" placeholder="<?= e(__('ui.maintenance.default_text')) ?>"><?= e($message) ?></textarea>
        </label>
    </section>

    <section class="card">
        <h2><?= e(__('ui.maintenance.ips_title')) ?></h2>
        <p class="muted small"><?= e(__('ui.maintenance.ips_help')) ?></p>
        <label>
            <span><?= e(__('ui.maintenance.ips_label')) ?></span>
            <textarea name="ips" rows="3" placeholder="203.0.113.7&#10;2001:db8::/48" spellcheck="false"><?= e(implode("\n", $ips)) ?></textarea>
        </label>
        <?php if ($myIp !== null): ?>
            <p class="small maint-mine">
                <?= e(sprintf(__('ui.maintenance.your_ip'), $myIp)) ?>
                <?php if ($mine): ?>
                    <span class="badge ok"><?= e(__('ui.maintenance.your_ip_listed')) ?></span>
                <?php else: ?>
                    <button type="submit" name="add_mine" value="1" class="btn small"><?= e(__('ui.maintenance.add_mine')) ?></button>
                <?php endif; ?>
            </p>
        <?php endif; ?>
    </section>

    <p><button type="submit" class="btn primary"><?= e(__('ui.action.save')) ?></button></p>
</form>

<section class="card">
    <h2><?= e(__('ui.maintenance.way_title')) ?></h2>
    <p class="muted small"><?= e(__('ui.maintenance.way_help')) ?></p>
    <p><code class="maint-way"><?= e($wayIn) ?></code></p>
    <p class="muted small"><?= e(__('ui.maintenance.cli_help')) ?> <code>php bin/maintenance.php off</code></p>
</section>
