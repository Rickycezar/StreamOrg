<?php
/** @var array $users @var ?array $generated @var array $old @var list<string> $roles
 *  @var list<string> $locales @var list<string> $timezones @var string $defaultTz
 *  @var list<array> $signups accounts waiting for approval @var bool $signupOpen whether the sign-up page is open (e-mail live)
 *  @var bool $autoApprove whether sign-ups need no approval
 *  @var list<array> $viewerLike active streamer accounts with no work of their own (see ViewerLikeAccounts)
 *  @var list<array> $groups accounts that used the same networks (UserInsights::groups) */

$value = static fn (string $key, string $default = ''): string => (string) ($old[$key] ?? $default);
?>
<h1><?= e(__('ui.nav.users')) ?></h1>

<?php if ($generated !== null): ?>
    <section class="card new-password">
        <h2><?= e(sprintf(__('ui.label.user_password_for'), $generated['username'])) ?></h2>
        <p class="muted small"><?= e(__('ui.message.user_password_once')) ?></p>
        <div class="keyfield">
            <input type="text" class="key-field" value="<?= e($generated['password']) ?>" readonly aria-label="<?= e(__('ui.field.password')) ?>">
            <button type="button" class="btn key-copy" title="<?= e(__('ui.action.copy')) ?>"><?= e(__('ui.action.copy')) ?></button>
        </div>
    </section>
<?php endif; ?>

<?php if ($signupOpen || $signups !== []): ?>
<section class="card" id="signups">
    <div class="card-head">
        <h2><?= e(sprintf(__('ui.signup_admin.title'), count($signups))) ?></h2>
        <form method="post" action="<?= e(url('/admin/users/auto-approve')) ?>" class="signup-auto">
            <?= Csrf::field() ?>
            <input type="hidden" name="auto_approve" value="<?= $autoApprove ? '' : '1' ?>">
            <span class="muted small"><?= e(__($autoApprove ? 'ui.signup_admin.auto_on' : 'ui.signup_admin.auto_off')) ?></span>
            <button type="submit" class="btn small"><?= e(__($autoApprove ? 'ui.signup_admin.auto_disable' : 'ui.signup_admin.auto_enable')) ?></button>
        </form>
    </div>
    <p class="muted small"><?= e(__($signupOpen ? 'ui.signup_admin.intro' : 'ui.signup_admin.closed')) ?></p>
    <?php if ($signups === []): ?>
        <p class="empty"><?= e(__('ui.signup_admin.none')) ?></p>
    <?php else: ?>
        <ul class="signup-list">
            <?php foreach ($signups as $s): $confirmed = $s['email_verified_at'] !== null; ?>
                <li>
                    <div>
                        <strong><?= e($s['display_name'] ?: $s['username']) ?></strong> <small class="muted">@<?= e($s['username']) ?></small>
                        <div class="muted small">
                            <?= e($s['email']) ?>
                            <span class="badge <?= $confirmed ? 'ok' : 'warn' ?>"><?= e(__($confirmed ? 'ui.label.email_verified' : 'ui.label.email_unverified')) ?></span>
                            <?php if ($s['channel_handle']): ?> · <a href="https://twitch.tv/<?= e($s['channel_handle']) ?>" target="_blank" rel="noopener noreferrer">twitch.tv/<?= e($s['channel_handle']) ?></a><?php endif; ?>
                            · <?= e(fmt_datetime($s['created_at'], 'd/m H:i')) ?>
                        </div>
                    </div>
                    <div class="card-actions">
                        <form method="post" action="<?= e(url('/admin/users/signup')) ?>">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                            <input type="hidden" name="decision" value="approve">
                            <button type="submit" class="btn small primary" <?= $confirmed ? '' : 'disabled title="' . e(__('ui.signup_admin.needs_confirm')) . '"' ?>><?= e(__('ui.signup_admin.approve')) ?></button>
                        </form>
                        <form method="post" action="<?= e(url('/admin/users/signup')) ?>">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                            <input type="hidden" name="decision" value="decline">
                            <button type="submit" class="btn small ghost" data-confirm="<?= e(sprintf(__('ui.signup_admin.decline_confirm'), $s['username'])) ?>"><?= e(__('ui.signup_admin.decline')) ?></button>
                        </form>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($viewerLike !== []): ?>
<details class="card viewer-like" id="viewer-like">
    <summary><h2><?= e(sprintf(__('ui.viewer_like.title'), count($viewerLike))) ?></h2></summary>
    <p class="muted small"><?= e(__('ui.viewer_like.intro')) ?></p>
    <ul class="signup-list">
        <?php foreach ($viewerLike as $u): ?>
            <li>
                <div>
                    <strong><?= e($u['display_name'] ?: $u['username']) ?></strong> <small class="muted">@<?= e($u['username']) ?></small>
                    <div class="muted small">
                        <?php if ($u['viewer_login']): ?>
                            <span class="badge ok">twitch.tv/<?= e($u['viewer_login']) ?></span>
                        <?php else: ?>
                            <span class="badge off"><?= e(__('ui.viewer_like.no_twitch')) ?></span>
                        <?php endif; ?>
                        · <?= e(sprintf(__('ui.viewer_like.created'), fmt_datetime($u['created_at'], 'd/m/Y'))) ?>
                        · <?= e($u['last_login_at'] ? sprintf(__('ui.viewer_like.last_login'), fmt_datetime($u['last_login_at'], 'd/m/Y')) : __('ui.viewer_like.never')) ?>
                    </div>
                </div>
                <div class="card-actions">
                    <form method="post" action="<?= e(url('/admin/users/to-viewer')) ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                        <button type="submit" class="btn small" data-confirm="<?= e(sprintf(__($u['viewer_login'] ? 'ui.viewer_like.confirm' : 'ui.viewer_like.confirm_no_twitch'), $u['username'])) ?>"><?= e(__('ui.viewer_like.convert')) ?></button>
                    </form>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
</details>
<?php endif; ?>

<section class="card">
    <div class="card-head">
        <h2><?= e(sprintf(__('ui.label.n_users'), count($users))) ?></h2>
        <button type="button" class="btn primary" data-new data-modal-form="#add-user"
                data-modal-title="<?= e(__('ui.action.add_user')) ?>"><?= e(__('ui.action.add_user')) ?></button>
    </div>

    <form id="add-user" method="post" action="<?= e(url('/admin/users')) ?>" class="subform hidden" autocomplete="off">
        <?= Csrf::field() ?>
        <div class="grid">
            <label>
                <span><?= e(__('ui.field.username')) ?></span>
                <input type="text" name="username" value="<?= e($value('username')) ?>" required
                       pattern="[A-Za-z0-9_.\-]{3,32}" maxlength="32" autocomplete="off">
                <small class="muted"><?= e(__('ui.label.username_rules')) ?></small>
            </label>
            <label>
                <span><?= e(__('ui.field.name')) ?></span>
                <input type="text" name="name" value="<?= e($value('name')) ?>" maxlength="80">
            </label>
        </div>
        <div class="grid">
            <label>
                <span><?= e(__('ui.field.email')) ?></span>
                <input type="email" name="email" value="<?= e($value('email')) ?>" required>
            </label>
            <label>
                <span><?= e(__('ui.field.role')) ?></span>
                <select name="role">
                    <?php foreach ($roles as $role): ?>
                        <option value="<?= e($role) ?>" <?= $value('role', 'user') === $role ? 'selected' : '' ?>><?= e(code_label('user_role', $role)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <div class="grid">
            <label>
                <span><?= e(__('ui.field.language')) ?></span>
                <select name="locale">
                    <?php foreach ($locales as $locale): ?>
                        <option value="<?= e($locale) ?>" <?= $value('locale', Lang::locale()) === $locale ? 'selected' : '' ?>><?= e($locale) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span><?= e(__('ui.field.timezone')) ?></span>
                <select name="timezone">
                    <?php foreach ($timezones as $tz): ?>
                        <option value="<?= e($tz) ?>" <?= $value('timezone', $defaultTz) === $tz ? 'selected' : '' ?>><?= e($tz) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <label>
            <span><?= e(__('ui.field.password')) ?></span>
            <input type="password" name="password" minlength="10" autocomplete="new-password">
            <small class="muted"><?= e(__('ui.label.user_password_blank')) ?></small>
        </label>
        <div class="card-actions">
            <button type="submit" class="btn primary"><?= e(__('ui.action.add_user')) ?></button>
            <button type="button" class="btn row-cancel"><?= e(__('ui.action.cancel')) ?></button>
        </div>
    </form>

    <div class="table-wrap">
        <table data-sortable data-table="admin_users">
            <thead>
            <tr>
                <th data-col="username"><?= e(__('ui.field.username')) ?></th>
                <th data-col="email" data-col-off><?= e(__('ui.field.email')) ?></th>
                <th data-col="role"><?= e(__('ui.field.role')) ?></th>
                <th data-col="language" data-col-off><?= e(__('ui.field.language')) ?></th>
                <th data-col="twitch">Twitch</th>
                <th data-col="content" class="num"><?= e(__('ui.user_insights.content')) ?></th>
                <th data-col="keys" class="num"><?= e(__('ui.user_insights.keys')) ?></th>
                <th data-col="giveaways" class="num"><?= e(__('ui.user_insights.giveaways')) ?></th>
                <th data-col="bot"><?= e(__('ui.user_insights.bot')) ?></th>
                <th data-col="networks" class="num" title="<?= e(__('ui.user_insights.networks_hint')) ?>"><?= e(__('ui.user_insights.networks')) ?></th>
                <th data-col="last_active"><?= e(__('ui.field.last_active')) ?></th>
                <th data-col="created" data-col-off><?= e(__('ui.field.created_at')) ?></th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr class="<?= $u['is_active'] ? '' : 'user-inactive' ?>">
                    <td data-col="username" data-card-title class="user-cell" data-label="<?= e(__('ui.field.username')) ?>">
                        <?php $avatarUser = $u; $avatarSize = 'sm'; require dirname(__DIR__) . '/partials/avatar.php'; ?>
                        <a href="<?= e(url('/admin/users/view?id=' . (int) $u['id'])) ?>"><strong><?= e($u['username']) ?></strong></a>
                        <?php if ($u['display_name'] && $u['display_name'] !== $u['username']): ?>
                            <small class="muted"> · <?= e($u['display_name']) ?></small>
                        <?php endif; ?>
                        <?php if ((int) $u['id'] === Auth::id()): ?><span class="badge"><?= e(__('ui.label.you')) ?></span><?php endif; ?>
                        <?php if (!$u['is_active']): ?><span class="badge warn"><?= e(__('ui.label.inactive')) ?></span><?php endif; ?>
                        <?php if ($u['vault_mode'] === 'private'): ?><span class="badge" title="<?= e(__('ui.label.vault_private')) ?>">🔒</span><?php endif; ?>
                    </td>
                    <td data-col="email" data-label="<?= e(__('ui.field.email')) ?>"><?= e($u['email']) ?></td>
                    <td data-col="role" data-label="<?= e(__('ui.field.role')) ?>"><span class="badge <?= $u['role'] === 'admin' ? 'early' : 'off' ?>"><?= e(code_label('user_role', $u['role'])) ?></span></td>
                    <td data-col="language" data-label="<?= e(__('ui.field.language')) ?>"><?= e($u['locale']) ?></td>
                    <td data-col="twitch" data-label="Twitch"><?= $u['twitch_login'] ? e($u['twitch_login']) : '<span class="muted">—</span>' ?></td>
                    <td data-col="content" class="num" data-label="<?= e(__('ui.user_insights.content')) ?>"><?= (int) $u['contents'] ?: '<span class="muted">—</span>' ?></td>
                    <td data-col="keys" class="num" data-label="<?= e(__('ui.user_insights.keys')) ?>" data-sort="<?= (int) $u['keys'] ?>">
                        <?php if ((int) $u['keys'] === 0 && (int) $u['looks'] === 0): ?>
                            <span class="muted">—</span>
                        <?php else: ?>
                            <details class="keys-more">
                                <summary><?= (int) $u['keys'] ?></summary>
                                <ul class="keys-split">
                                    <?php foreach ($u['statuses'] as $status => $n): ?>
                                        <li><?= e(code_label('key_status', (string) $status)) ?> <b><?= (int) $n ?></b></li>
                                    <?php endforeach; ?>
                                    <?php if ($u['looks'] > 0): ?><li class="muted"><?= e(sprintf(__('ui.user_insights.looks_n'), (int) $u['looks'])) ?></li><?php endif; ?>
                                </ul>
                            </details>
                            <small class="muted block keys-origin"><?= e(implode(' · ', array_filter([
                                $u['key_from']['typed'] > 0 ? sprintf(__('ui.user_insights.typed_n'), $u['key_from']['typed']) : null,
                                $u['key_from']['streamers'] > 0 ? sprintf(__('ui.user_insights.streamers_n'), $u['key_from']['streamers']) : null,
                                $u['key_from']['streamorg'] > 0 ? sprintf(__('ui.user_insights.streamorg_n'), $u['key_from']['streamorg']) : null,
                            ]))) ?></small>
                        <?php endif; ?>
                    </td>
                    <td data-col="giveaways" class="num" data-label="<?= e(__('ui.user_insights.giveaways')) ?>"><?= (int) $u['giveaways'] ?: '<span class="muted">—</span>' ?></td>
                    <td data-col="bot" data-label="<?= e(__('ui.user_insights.bot')) ?>"><?= $u['bot'] === null ? '<span class="muted">—</span>' : '<span class="badge ' . ['on' => 'ok', 'off' => 'off', 'blocked' => 'danger'][$u['bot']] . '">' . e(__('ui.user_insights.bot_' . $u['bot'])) . '</span>' ?></td>
                    <td data-col="networks" class="num" data-label="<?= e(__('ui.user_insights.networks')) ?>" data-sort="<?= (int) $u['near'] * 1000 + (int) $u['networks'] ?>">
                        <?= (int) $u['networks'] ?: '<span class="muted">—</span>' ?>
                        <?php if ($u['near'] > 0): ?><a class="badge warn" href="#same-networks" title="<?= e(__('ui.user_insights.near_hint')) ?>"><?= e(sprintf(__('ui.user_insights.near_n'), (int) $u['near'])) ?></a><?php endif; ?>
                    </td>
                    <td data-col="last_active" class="nowrap" data-label="<?= e(__('ui.field.last_active')) ?>" data-sort="<?= e($u['last_seen'] ? sort_key((string) $u['last_seen']) : '') ?>"><?= $u['last_seen'] ? e(fmt_datetime($u['last_seen'])) : '<span class="muted">' . e(__('ui.label.never')) . '</span>' ?></td>
                    <td data-col="created" class="nowrap" data-label="<?= e(__('ui.field.created_at')) ?>" data-sort="<?= e(sort_key((string) $u['created_at'])) ?>"><?= e(fmt_date($u['created_at'])) ?></td>
                    <td class="rowactions">
                        <a class="btn small" href="<?= e(url('/admin/users/view?id=' . (int) $u['id'])) ?>"><?= icon_label('eye', __('ui.action.details')) ?></a>
                        <button type="button" class="btn small" data-modal-form="#edit-user-<?= (int) $u['id'] ?>"
                                data-modal-title="<?= e(sprintf(__('ui.label.edit_user'), $u['username'])) ?>"><?= icon_label('edit', __('ui.action.edit')) ?></button>
                        <button type="button" class="btn small" data-modal-form="#reset-user-<?= (int) $u['id'] ?>"
                                data-modal-title="<?= e(sprintf(__('ui.label.reset_password_for'), $u['username'])) ?>"><?= icon_label('key', __('ui.action.reset_password')) ?></button>
                        <?php if ((int) $u['id'] !== Auth::id()): ?>
                            <button type="button" class="btn small danger-btn" data-modal-form="#delete-user-<?= (int) $u['id'] ?>"
                                    data-modal-title="<?= e(sprintf(__('ui.label.delete_user'), $u['username'])) ?>"><?= icon_label('user-x', __('ui.action.delete')) ?></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card" id="same-networks">
    <div class="card-head"><h2><?= e(__('ui.user_insights.groups_title')) ?> <span class="muted">(<?= count($groups) ?>)</span></h2></div>
    <p class="muted small"><?= e(__('ui.user_insights.groups_help')) ?></p>
    <?php if ($groups === []): ?>
        <p class="empty"><?= e(__('ui.user_insights.groups_none')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table data-sortable data-table="admin_user_groups">
                <thead><tr>
                    <th data-col="accounts"><?= e(__('ui.user_insights.accounts')) ?></th>
                    <th data-col="viewers"><?= e(__('ui.user_insights.viewer_profiles')) ?></th>
                    <th data-col="networks"><?= e(__('ui.user_insights.shared_networks')) ?></th>
                    <th data-col="last"><?= e(__('ui.user_insights.last_used')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($groups as $group): ?>
                    <tr>
                        <td data-col="accounts" data-card-title data-sort="<?= count($group['users']) ?>">
                            <?php foreach ($group['users'] as $member): ?>
                                <a class="badge info" href="<?= e(url('/admin/users/view?id=' . $member['id'])) ?>"><?= e($member['username']) ?><?= $member['handle'] !== '' && $member['handle'] !== $member['username'] ? ' · @' . e($member['handle']) : '' ?></a>
                            <?php endforeach; ?>
                        </td>
                        <td data-col="viewers" data-sort="<?= count($group['viewers']) ?>">
                            <?php foreach ($group['viewers'] as $viewer): ?><span class="badge off">@<?= e($viewer['login']) ?></span> <?php endforeach; ?>
                            <?= $group['viewers'] === [] ? '<span class="muted">—</span>' : '' ?>
                        </td>
                        <td data-col="networks" class="small" data-sort="<?= count($group['networks']) ?>">
                            <?php foreach ($group['networks'] as $net): ?><code><?= e($net['network']) ?></code> <?php endforeach; ?>
                        </td>
                        <td data-col="last" class="nowrap" data-sort="<?= e(sort_key($group['networks'][0]['last'])) ?>"><?= e(fmt_datetime($group['networks'][0]['last'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php foreach ($users as $u):
    $id   = (int) $u['id'];
    $self = $id === Auth::id(); ?>
    <form id="edit-user-<?= $id ?>" method="post" action="<?= e(url('/admin/users/update')) ?>" class="subform hidden" autocomplete="off">
        <?= Csrf::field() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="grid">
            <label>
                <span><?= e(__('ui.field.username')) ?></span>
                <input type="text" value="<?= e($u['username']) ?>" disabled>
            </label>
            <label>
                <span><?= e(__('ui.field.name')) ?></span>
                <input type="text" name="name" value="<?= e((string) $u['display_name']) ?>" maxlength="80">
            </label>
        </div>
        <div class="grid">
            <label>
                <span><?= e(__('ui.field.email')) ?></span>
                <input type="text" name="email" value="<?= e($u['email']) ?>" required>
            </label>
            <label>
                <span><?= e(__('ui.field.role')) ?></span>
                <select name="role" <?= $self ? 'disabled' : '' ?>>
                    <?php foreach ($roles as $role): ?>
                        <option value="<?= e($role) ?>" <?= $u['role'] === $role ? 'selected' : '' ?>><?= e(code_label('user_role', $role)) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($self): ?><input type="hidden" name="role" value="<?= e($u['role']) ?>"><?php endif; ?>
            </label>
        </div>
        <div class="grid">
            <label>
                <span><?= e(__('ui.field.language')) ?></span>
                <select name="locale">
                    <?php foreach ($locales as $locale): ?>
                        <option value="<?= e($locale) ?>" <?= $u['locale'] === $locale ? 'selected' : '' ?>><?= e($locale) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span><?= e(__('ui.field.timezone')) ?></span>
                <select name="timezone">
                    <?php foreach ($timezones as $tz): ?>
                        <option value="<?= e($tz) ?>" <?= $u['timezone'] === $tz ? 'selected' : '' ?>><?= e($tz) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <label class="inline">
            <input type="checkbox" name="is_active" value="1" <?= $u['is_active'] ? 'checked' : '' ?> <?= $self ? 'disabled' : '' ?>>
            <span><?= e(__('ui.field.user_active')) ?></span>
        </label>
        <?php if ($self): ?><input type="hidden" name="is_active" value="1"><?php endif; ?>
        <p class="muted small"><?= e(__($self ? 'ui.message.user_edit_self' : 'ui.message.user_active_hint')) ?></p>
        <div class="card-actions">
            <button type="submit" class="btn primary"><?= e(__('ui.action.save')) ?></button>
            <button type="button" class="btn row-cancel"><?= e(__('ui.action.cancel')) ?></button>
        </div>
    </form>

    <form id="reset-user-<?= $id ?>" method="post" action="<?= e(url('/admin/users/password')) ?>" class="subform hidden" autocomplete="off">
        <?= Csrf::field() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <p class="muted small"><?= e(__('ui.message.user_reset_explain')) ?></p>
        <label>
            <span><?= e(__('ui.field.new_password')) ?></span>
            <input type="password" name="password" minlength="10" autocomplete="new-password">
            <small class="muted"><?= e(__('ui.label.user_password_blank')) ?></small>
        </label>
        <?php if ($u['vault_mode'] === 'private'): ?>
            <div class="flash flash-error"><?= e(__('ui.message.user_reset_private_warning')) ?></div>
            <label class="inline">
                <input type="checkbox" name="accept_loss" value="1" required>
                <span><?= e(__('ui.field.user_reset_accept')) ?></span>
            </label>
        <?php endif; ?>
        <div class="card-actions">
            <button type="submit" class="btn primary"><?= e(__('ui.action.reset_password')) ?></button>
            <button type="button" class="btn row-cancel"><?= e(__('ui.action.cancel')) ?></button>
        </div>
    </form>

    <?php if (!$self): ?>
        <form id="delete-user-<?= $id ?>" method="post" action="<?= e(url('/admin/users/delete')) ?>" class="subform hidden" autocomplete="off">
            <?= Csrf::field() ?>
            <input type="hidden" name="id" value="<?= $id ?>">
            <div class="flash flash-error"><?= e(__('ui.message.user_delete_warning')) ?></div>
            <p class="muted small"><?= e(__('ui.message.user_delete_alternative')) ?></p>
            <label>
                <?php [$typeBefore, $typeAfter] = array_pad(explode('%s', __('ui.field.user_delete_type'), 2), 2, ''); ?>
                <span><?= e($typeBefore) ?><code class="confirm-name"><?= e($u['username']) ?></code><?= e($typeAfter) ?></span>
                <input type="text" name="confirm" required autocomplete="off" spellcheck="false">
            </label>
            <div class="card-actions">
                <button type="submit" class="btn danger-btn"><?= e(__('ui.action.delete_forever')) ?></button>
                <button type="button" class="btn row-cancel"><?= e(__('ui.action.cancel')) ?></button>
            </div>
        </form>
    <?php endif; ?>
<?php endforeach; ?>
