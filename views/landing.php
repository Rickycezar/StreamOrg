<?php
/**
 * Public landing page. A full document of its own (not wrapped in the app
 * layout): visitors have no menu, and the page must work without app.js.
 * Always dark, whatever theme a signed-in user picked for the app.
 *
 * @var bool    $signedIn
 * @var ?array  $viewer  a signed-in viewer (only when no streamer is signed in): greeted by name
 * @var string  $email   the contact address (footer, and the way in while sign-up is closed)
 * @var bool    $signup  whether streamers can sign up (e-mail is live and nobody is signed in)
 * @var bool    $autoApprove whether sign-ups need no approval
 * @var ?string $mailto  "write to us", only for visitors while sign-up is closed
 * @var list<array{title:string, url:string}> $art  catalogue box art for the illustrations
 * @var list<array{name:string, quote:string, detail:?string, avatar:?string, url:?string, rating:int}> $testimonials
 */

$asset = static fn (string $path): string => url($path) . '?v=' . (@filemtime(dirname(__DIR__) . '/public' . $path) ?: 0);
$enter = $signedIn ? url('/dashboard') : url('/login');

$icon = static function (string $path, string $class = '', float $stroke = 1.8): string {
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . $stroke
        . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . e($path) . '"/></svg>';
};

$I = [
    'twitch'   => 'M4 3h16v11l-4 4h-4l-3 3v-3H4zM10 8v4M15 8v4',
    'gamepad'  => 'M6 12h4M8 10v4M15 13h.01M18 11h.01M17.3 5H6.7a4 4 0 0 0-3.98 3.59L2 15.6a2.5 2.5 0 0 0 4.3 2L8 16h8l1.7 1.6a2.5 2.5 0 0 0 4.3-2l-.72-7A4 4 0 0 0 17.3 5z',
    'calendar' => 'M4 6h16v14H4zM4 10h16M9 3v4M15 3v4M8 14h3v3H8z',
    'lock'     => 'M7 11V8a5 5 0 0 1 10 0v3M5 11h14v10H5zM12 15v2',
    'alert'    => 'M12 3l9 16H3zM12 10v4M12 17h.01',
    'users'    => 'M9 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM17 11a3 3 0 1 0 0-6M3 20c0-3 3-5 6-5s6 2 6 5M15 15c3 0 6 2 6 5',
    'mail'     => 'M3 6h18v12H3zM3 7l9 6 9-6',
    'arrow'    => 'M5 12h14M13 6l6 6-6 6',
    'send'     => 'M22 2L11 13M22 2l-7 20-4-9-9-4z',
    'check'    => 'M9 12l2 2 4-4M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z',
    'clock'    => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l3 2',
    'left'     => 'M15 18l-6-6 6-6',
    'right'    => 'M9 18l6-6-6-6',
    'user'     => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c0-4 4-6 8-6s8 2 8 6',
    'plus'     => 'M12 5v14M5 12h14',
    'cursor'   => 'M5 3l14 8-6 2-2 6z',
    'gift'     => 'M4 11h16v10H4zM2 7h20v4H2zM12 7v14M12 7c-2-4-6-4-6-1.5S9 7 12 7zM12 7c2-4 6-4 6-1.5S15 7 12 7z',
    'chat'     => 'M4 4h16v12H8l-4 4zM8 9h8M8 12h5',
    'screen'   => 'M3 5h18v12H3zM8 21h8M12 17v4M7 9l3 2-3 2',
    'pulse'    => 'M3 12h4l3-8 4 16 3-8h4',
    'sword'    => 'M14.5 3H21v6.5L10 20.5 3.5 14zM5 19l-2 2M7.5 16.5l-3-3M16 8l-6 6',
    'star'     => 'M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z',
    'key'      => 'M14 10a4 4 0 1 0-3.5 4L9 15.5V18H6.5v2.5H4v-2.6l6-6A4 4 0 0 0 14 10zM15.5 8.5h.01',
];

$features = [
    ['battle',  'sword',    'pink'],
    ['vault',   'lock',     'blue'],
    ['planner', 'calendar', 'violet'],
    ['catalog', 'gamepad',  'green'],
    ['twitch',  'twitch',   'twitch'],
    ['embargo', 'alert',    'orange'],
    ['giveaways', 'gift',   'orange'],
    ['bot',     'chat',     'twitch'],
    ['overlays', 'screen',  'violet'],
    ['events',  'pulse',    'green'],
];

$viewerButton = '<a class="lp-btn viewer" href="' . e(url($viewer !== null ? '/prizes' : '/login?as=viewer')) . '" data-turbo="false">' . $icon($I['gift'], 'lp-btn-icon', 2)
    . e($viewer !== null ? sprintf(__('ui.login.viewer_continue'), $viewer['display_name'] ?: $viewer['twitch_login']) : __('ui.landing.viewers_button')) . '</a>';

$today   = new DateTimeImmutable('today');
$weekday = [7, 1, 2, 3, 4, 5, 6];
$calFrom = $today->modify('-' . ((int) $today->format('w') + 7) . ' days');
$events  = [-8 => ['19:00', 'ui.landing.mock_launch', 'blue'], -1 => ['16:00', 'ui.landing.mock_review', 'green'], 5 => ['20:00', 'ui.landing.mock_live', 'violet']];
$gameTag = [
    ['check', 'ui.landing.mock_key_received', 'blue', null],
    ['check', 'ui.landing.mock_in_review', 'green', null],
    ['clock', 'ui.landing.mock_embargo', 'amber', $today->modify('+14 days')->format(local_date_format('d/m'))],
];

[$noteBefore, $noteAfter] = array_pad(explode('%s', __('ui.landing.contact_note'), 2), 2, '');
$battle = url('/sorteio-batalha');

$initials = static function (string $name): string {
    preg_match_all('/\p{Lu}|\b\p{L}/u', $name, $m);
    return mb_strtoupper(implode('', array_slice($m[0], 0, 2))) ?: '?';
};
?>
<!DOCTYPE html>
<html lang="<?= e(Lang::locale()) ?>" data-theme="dark">
<head>
    <?= View::partial('partials/landing_head', ['title' => __('ui.app_name') . ' · ' . __('ui.landing.tagline'), 'description' => __('ui.landing.lead'), 'path' => '/', 'asset' => $asset]) ?>
</head>
<body class="landing">

<header class="landing-bar">
    <a class="brand" href="<?= e(url('/')) ?>">
        <?php require __DIR__ . '/partials/logo.php'; ?>
        <span class="brand-word">Stream<b>Org</b></span>
    </a>
    <div class="landing-bar-actions">
        <?php if (!$signedIn) { require __DIR__ . '/partials/language_switch.php'; } ?>
        <?php if ($viewer !== null): ?>
            <a class="lp-btn viewer small" href="<?= e(url('/prizes')) ?>" data-turbo="false"><?= $icon($I['gift'], 'lp-btn-icon', 2) ?><?= e(sprintf(__('ui.login.viewer_continue'), $viewer['display_name'] ?: $viewer['twitch_login'])) ?></a>
        <?php elseif (!$signedIn): ?>
            <a class="lp-bar-link lp-bar-viewer" href="<?= e(url('/login?as=viewer')) ?>" data-turbo="false"><?= $icon($I['gift'], 'lp-bar-icon', 2) ?><?= e(__('ui.landing.header_viewers')) ?></a>
        <?php endif; ?>
        <a class="lp-btn ghost small<?= $signedIn ? '' : ' lp-phone-hide' ?>" href="<?= e($viewer !== null ? url('/login?as=streamer') : $enter) ?>" data-turbo="false">
            <?= e(__($signedIn ? 'ui.landing.open_app' : ($viewer !== null ? 'ui.signin.streamer_button' : 'ui.landing.sign_in'))) ?>
        </a>
        <?php if ($signup && $viewer === null): ?>
            <a class="lp-btn primary small lp-bar-signup" href="<?= e(url('/signup')) ?>" data-turbo="false"><?= e(__('ui.landing.header_signup')) ?></a>
        <?php endif; ?>
    </div>
</header>

<main class="landing-main">
    <section class="lp-hero">
        <div class="lp-copy">
            <a class="lp-badge" href="<?= e($battle) ?>"><?= e(__('ui.landing.badge')) ?> →</a>
            <h1><?= e(__('ui.landing.headline')) ?> <span class="lp-gradient"><?= e(__('ui.landing.headline_accent')) ?></span></h1>
            <p class="lp-lead"><?= e(__('ui.landing.lead')) ?></p>

            <div class="lp-actions">
                <?php if ($signedIn): ?>
                    <a class="lp-btn primary" href="<?= e($enter) ?>" data-turbo="false"><?= $icon($I['arrow'], 'lp-btn-icon', 2.2) ?><?= e(__('ui.landing.open_app')) ?></a>
                <?php elseif ($signup): ?>
                    <a class="lp-btn primary" href="<?= e(url('/signup')) ?>" data-turbo="false"><?= $icon($I['arrow'], 'lp-btn-icon', 2.2) ?><?= e(__('ui.landing.signup')) ?></a>
                    <?= $viewerButton ?>
                    <a class="lp-btn ghost" href="<?= e($enter) ?>" data-turbo="false"><?= e(__('ui.landing.sign_in')) ?></a>
                <?php else: ?>
                    <a class="lp-btn primary" href="<?= e($enter) ?>" data-turbo="false"><?= $icon($I['arrow'], 'lp-btn-icon', 2.2) ?><?= e(__('ui.landing.sign_in')) ?></a>
                    <?= $viewerButton ?>
                    <?php if ($mailto !== null): ?><a class="lp-btn ghost" href="<?= e($mailto) ?>"><?= e(__('ui.landing.contact_us')) ?></a><?php endif; ?>
                <?php endif; ?>
            </div>

            <?php if ($signup): ?>
                <p class="lp-note">
                    <?= $icon($I['mail'], 'lp-note-icon') ?>
                    <span><?= e(__($autoApprove ? 'ui.landing.signup_note_open' : 'ui.landing.signup_note_approval')) ?></span>
                </p>
            <?php elseif ($mailto !== null): ?>
                <p class="lp-note">
                    <?= $icon($I['mail'], 'lp-note-icon') ?>
                    <span><?= e($noteBefore) ?><a href="<?= e($mailto) ?>"><?= e($email) ?></a><?= e($noteAfter) ?></span>
                </p>
            <?php endif; ?>
            <?php if (!$signedIn): ?>
                <p class="lp-note">
                    <?= $icon($I['gift'], 'lp-note-icon') ?>
                    <span><?= e(__('ui.landing.viewer_text')) ?>
                        <a href="<?= e(url('/me/game/redeem')) ?>" data-turbo="false"><?= e(__('ui.landing.code_link')) ?></a></span>
                </p>
            <?php endif; ?>
        </div>

        <div class="lp-stage" aria-hidden="true">
            <div class="lp-mock">
                <div class="lp-mock-bar"><span></span><span></span><span></span></div>
                <div class="lp-mock-body">
                    <div class="lp-cal">
                        <div class="lp-cal-head">
                            <b><?= e(__('ui.landing.mock_calendar')) ?></b>
                            <span><?= e(ucfirst(__('ui.month.' . $today->format('n')))) ?> <?= e($today->format('Y')) ?></span>
                        </div>
                        <div class="lp-cal-grid">
                            <?php foreach ($weekday as $d): ?>
                                <span class="lp-cal-dow"><?= e(__('ui.weekday_short.' . $d)) ?></span>
                            <?php endforeach; ?>
                            <?php for ($c = 0; $c < 21; $c++): $date = $calFrom->modify('+' . $c . ' days'); $off = (int) $today->diff($date)->format('%r%a'); ?>
                                <span class="lp-cal-day<?= $off === 0 ? ' today' : '' ?>">
                                    <i><?= (int) $date->format('j') ?></i>
                                    <?php if (isset($events[$off])): [$time, $label, $tone] = $events[$off]; ?>
                                        <b class="lp-chip <?= $tone ?>"><?= e($time) ?><small><?= e(__($label)) ?></small></b>
                                    <?php endif; ?>
                                </span>
                            <?php endfor; ?>
                        </div>
                    </div>
                    <div class="lp-games">
                        <b class="lp-games-head"><?= e(__('ui.landing.mock_games')) ?></b>
                        <?php foreach ($gameTag as $i => [$tagIcon, $tagLabel, $tone, $arg]): $game = $art[$i] ?? null; ?>
                            <div class="lp-game">
                                <?php if ($game !== null): ?>
                                    <img src="<?= e($game['url']) ?>" alt="" loading="lazy">
                                <?php else: ?>
                                    <span class="lp-art-empty"></span>
                                <?php endif; ?>
                                <span class="lp-game-text">
                                    <span class="lp-game-title"><?= e($game['title'] ?? '') ?></span>
                                    <span class="lp-tag <?= $tone ?>"><?= $icon($I[$tagIcon], '', 2.2) ?><?= e($arg === null ? __($tagLabel) : sprintf(__($tagLabel), $arg)) ?></span>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <span class="lp-float twitch"><?= $icon($I['twitch']) ?></span>
            <span class="lp-float pad"><?= $icon($I['gamepad']) ?></span>
            <span class="lp-float cal"><?= $icon($I['calendar']) ?></span>
        </div>
    </section>

    <section class="lp-banner">
        <div class="lp-banner-copy">
            <span class="lp-eyebrow"><?= e(__('ui.landing.banner_eyebrow')) ?></span>
            <h2><?= e(__('ui.landing.banner_title')) ?></h2>
            <p><?= e(__('ui.landing.banner_text')) ?></p>
        </div>
        <div class="lp-folders" aria-hidden="true">
            <span class="lp-folder back"></span>
            <span class="lp-paper"></span>
            <span class="lp-folder front"><?= $icon($I['gamepad']) ?></span>
            <span class="lp-folder-badge"><?= $icon($I['calendar']) ?></span>
        </div>
    </section>

    <section class="lp-features">
        <?php foreach ($features as [$key, $iconName, $tone]): ?>
            <article class="lp-feature tone-<?= $tone ?><?= $key === 'battle' ? ' lp-feature-battle' : '' ?>">
                <header>
                    <span class="lp-icon"><?= $icon($I[$iconName]) ?></span>
                    <h3><?= e(__('ui.landing.feature_' . $key . '_title')) ?></h3>
                </header>
                <p><?= e(__('ui.landing.feature_' . $key . '_text')) ?></p>
                <?php if ($key === 'battle'): ?>
                    <a class="lp-feature-link" href="<?= e($battle) ?>"><?= e(__('ui.landing.feature_battle_link')) ?> →</a>
                <?php endif; ?>
                <div class="lp-mini mini-<?= $key ?>" aria-hidden="true">
                    <?php if ($key === 'vault'): ?>
                        <span class="lp-mini-tile"><?= $icon($I['lock']) ?></span>
                        <span class="lp-mini-code">•••• •••• ••••</span>
                    <?php elseif ($key === 'planner'): ?>
                        <div class="lp-mini-week">
                            <?php foreach ([1, 2, 3, 4, 5, 6] as $d): ?><span><?= e(__('ui.weekday_short.' . $d)) ?></span><?php endforeach; ?>
                            <?php for ($c = 0; $c < 12; $c++): ?><i class="<?= [1 => 'blue', 2 => 'green', 9 => 'violet wide'][$c] ?? '' ?>"></i><?php endfor; ?>
                        </div>
                        <?= $icon($I['cursor'], 'lp-mini-cursor', 1.6) ?>
                    <?php elseif ($key === 'catalog'): ?>
                        <div class="lp-fan">
                            <?php for ($c = 0; $c < 5; $c++): $game = $art[($c + 2) % max(count($art), 1)] ?? null; ?>
                                <?php if ($game !== null): ?>
                                    <img src="<?= e($game['url']) ?>" alt="" loading="lazy" class="f<?= $c ?>">
                                <?php else: ?>
                                    <span class="lp-art-empty f<?= $c ?>"></span>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                    <?php elseif ($key === 'twitch'): ?>
                        <span class="lp-mini-tile"><?= $icon($I['twitch']) ?></span>
                        <span class="lp-mini-form">
                            <span><?= e(__('ui.field.title')) ?><i></i></span>
                            <span><?= e(__('ui.label.twitch_category')) ?><i></i></span>
                            <span><?= e(__('ui.label.twitch_tags')) ?><i></i></span>
                            <b><?= $icon($I['send'], '', 2) ?><?= e(__('ui.action.twitch_send')) ?></b>
                        </span>
                    <?php elseif ($key === 'embargo'): ?>
                        <span class="lp-mini-alert">
                            <?= $icon($I['alert'], '', 2) ?>
                            <span><b><?= e(__('ui.landing.mini_embargo')) ?></b><i></i><i class="short"></i></span>
                        </span>
                    <?php elseif ($key === 'bot'): ?>
                        <span class="lp-mini-chat">
                            <span class="viewer"><b><?= e(__('ui.landing.mini_bot_viewer')) ?></b> <?= e(__('ui.landing.mini_bot_command')) ?></span>
                            <span class="bot"><b>StreamOrg</b> <?= e(__('ui.landing.mini_bot_reply')) ?></span>
                        </span>
                    <?php elseif ($key === 'overlays'): ?>
                        <span class="lp-mini-screen">
                            <span class="lp-mini-toast"><?= $icon($I['users'], '', 2) ?><span><b><?= e(__('ui.landing.mini_overlay_title')) ?></b><?= e(__('ui.landing.mini_overlay_text')) ?></span></span>
                        </span>
                    <?php elseif ($key === 'events'): ?>
                        <span class="lp-mini-events">
                            <?php foreach (['follow' => 'blue', 'resub' => 'green', 'cheer' => 'amber'] as $type => $tone): ?>
                                <span><b class="<?= $tone ?>"><?= e(__('ui.channel_event.' . $type)) ?></b><i></i></span>
                            <?php endforeach; ?>
                        </span>
                    <?php elseif ($key === 'battle'): ?>
                        <iframe class="lp-mini-battle" src="<?= e(url('/games/boss-draw/preview.html?' . http_build_query(['finale' => 'sword', 'hero' => 'dwarf', 'scene' => 'graveyard', 'lang' => Lang::locale(), 'loop' => 1, 'mute' => 1, 'replay' => 0]))) ?>"
                                title="" loading="lazy" tabindex="-1" sandbox="allow-scripts allow-same-origin"></iframe>
                    <?php else: ?>
                        <span class="lp-mini-tile"><?= $icon($I['gift']) ?></span>
                        <span class="lp-mini-claim">
                            <b><?= e(__('ui.landing.mini_prize')) ?></b>
                            <span><i></i><?= $icon($I['twitch'], '', 2) ?></span>
                        </span>
                        <span class="lp-avatar add"><?= $icon($I['users'], '', 2) ?></span>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </section>

    <section class="lp-viewers">
        <div class="lp-viewers-copy">
            <span class="lp-eyebrow"><?= e(__('ui.landing.viewers_eyebrow')) ?></span>
            <h2><?= e(__('ui.landing.viewers_title')) ?></h2>
            <p><?= e(__('ui.landing.viewers_text')) ?></p>
            <ul class="lp-viewers-list">
                <?php foreach (['prizes' => 'gift', 'hero' => 'sword', 'codes' => 'key', 'page' => 'star', 'password' => 'lock'] as $item => $itemIcon): ?>
                    <li><span class="lp-icon"><?= $icon($I[$itemIcon]) ?></span><span><?= e(__('ui.landing.viewers_' . $item)) ?></span></li>
                <?php endforeach; ?>
            </ul>
            <div class="lp-actions">
                <a class="lp-btn primary" href="<?= e(url('/login?as=viewer')) ?>" data-turbo="false"><?= $icon($I['arrow'], 'lp-btn-icon', 2.2) ?><?= e(__('ui.landing.viewers_button')) ?></a>
                <a class="lp-btn ghost" href="<?= e(url('/me/game/redeem')) ?>" data-turbo="false"><?= e(__('ui.landing.code_link')) ?></a>
            </div>
        </div>
        <div class="lp-viewers-art" aria-hidden="true">
            <iframe src="<?= e(url('/games/boss-draw/preview.html?' . http_build_query(['finale' => 'classic', 'hero' => 'adventurer', 'scene' => 'royal', 'lang' => Lang::locale(), 'loop' => 1, 'side' => 'ranged', 'mute' => 1, 'replay' => 0]))) ?>"
                    title="" loading="lazy" tabindex="-1" sandbox="allow-scripts allow-same-origin"></iframe>
        </div>
    </section>

    <?php if ($testimonials !== []): ?>
    <section class="lp-testimonials" data-carousel>
        <span class="lp-eyebrow"><?= e(__('ui.landing.testimonials_eyebrow')) ?></span>
        <h2><?= e(__('ui.landing.testimonials_title')) ?></h2>
        <p class="lp-sub"><?= e(__('ui.landing.testimonials_text')) ?></p>

        <div class="lp-carousel">
            <?php if (count($testimonials) > 1): ?>
                <button type="button" class="lp-arrow prev" data-carousel-prev aria-label="<?= e(__('ui.landing.testimonials_prev')) ?>"><?= $icon($I['left'], '', 2.2) ?></button>
            <?php endif; ?>
            <div class="lp-track" data-carousel-track>
                <?php foreach ($testimonials as $t): ?>
                    <figure class="lp-quote">
                        <?php if ($t['avatar']): ?>
                            <img class="lp-quote-avatar" src="<?= e($t['avatar']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
                        <?php else: ?>
                            <span class="lp-quote-avatar initials"><?= e($initials($t['name'])) ?></span>
                        <?php endif; ?>
                        <div>
                            <span class="lp-stars" aria-label="<?= (int) $t['rating'] ?>/5"><?= str_repeat('★', $t['rating']) ?><span><?= str_repeat('★', 5 - $t['rating']) ?></span></span>
                            <blockquote>“<?= e($t['quote']) ?>”</blockquote>
                            <figcaption>
                                <?php if ($t['url']): ?>
                                    <a href="<?= e($t['url']) ?>" target="_blank" rel="noopener nofollow"><?= e($t['name']) ?></a>
                                <?php else: ?>
                                    <b><?= e($t['name']) ?></b>
                                <?php endif; ?>
                                <?php if ($t['detail']): ?>
                                    <small><?= $icon($I['twitch']) ?><?= e($t['detail']) ?></small>
                                <?php endif; ?>
                            </figcaption>
                        </div>
                    </figure>
                <?php endforeach; ?>
            </div>
            <?php if (count($testimonials) > 1): ?>
                <button type="button" class="lp-arrow next" data-carousel-next aria-label="<?= e(__('ui.landing.testimonials_next')) ?>"><?= $icon($I['right'], '', 2.2) ?></button>
            <?php endif; ?>
        </div>

        <?php if (count($testimonials) > 1): ?>
            <div class="lp-dots" data-carousel-dots>
                <?php foreach ($testimonials as $i => $t): ?>
                    <button type="button" aria-label="<?= e(sprintf(__('ui.landing.testimonials_goto'), $i + 1)) ?>"<?= $i === 0 ? ' aria-current="true"' : '' ?>></button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($signup || $mailto !== null): ?>
    <section class="lp-cta">
        <div class="lp-envelope" aria-hidden="true">
            <span class="lp-letter"><i></i><i></i><i class="short"></i></span>
            <span class="lp-env-back"></span>
            <span class="lp-env-front"></span>
        </div>
        <div class="lp-cta-copy">
            <span class="lp-eyebrow"><?= e(__('ui.landing.cta_title')) ?></span>
            <?php if ($signup): ?>
                <h2><?= e(__('ui.landing.signup_heading')) ?></h2>
                <p><?= e(__($autoApprove ? 'ui.landing.signup_sub_open' : 'ui.landing.signup_sub_approval')) ?></p>
                <a class="lp-btn primary" href="<?= e(url('/signup')) ?>" data-turbo="false"><?= $icon($I['arrow'], 'lp-btn-icon', 2.2) ?><?= e(__('ui.landing.signup')) ?></a>
            <?php else: ?>
                <h2><?= e(__('ui.landing.contact_heading')) ?></h2>
                <p><?= e(__('ui.landing.contact_sub')) ?></p>
                <a class="lp-btn primary" href="<?= e($mailto) ?>"><?= $icon($I['mail'], 'lp-btn-icon') ?><?= e(__('ui.landing.contact_us')) ?></a>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>
</main>

<footer class="lp-footer">
    <a class="brand" href="<?= e(url('/')) ?>">
        <?php require __DIR__ . '/partials/logo.php'; ?>
        <span class="brand-word">Stream<b>Org</b></span>
    </a>
    <span>© <?= date('Y') ?> StreamOrg · <a href="<?= e(url('/privacy')) ?>" data-turbo="false"><?= e(__('ui.privacy.title')) ?></a>
        · <a href="<?= e(url('/login?as=viewer')) ?>" data-turbo="false"><?= e(__('ui.landing.footer_viewers')) ?></a>
        · <a href="<?= e($battle) ?>"><?= e(__('ui.landing.footer_battle')) ?></a>
        · <a href="https://github.com/Rickycezar/StreamOrg" target="_blank" rel="noopener" class="lp-footer-github"><svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M6.766 11.328c-2.063-.25-3.516-1.734-3.516-3.656 0-.781.281-1.625.75-2.188-.203-.515-.172-1.609.063-2.062.625-.078 1.468.25 1.968.703.594-.187 1.219-.281 1.985-.281.765 0 1.39.094 1.953.265.484-.437 1.344-.765 1.969-.687.218.422.25 1.515.046 2.047.5.593.766 1.39.766 2.203 0 1.922-1.453 3.375-3.547 3.64.531.344.89 1.094.89 1.954v1.625c0 .468.391.734.86.547C13.781 14.359 16 11.53 16 8.03 16 3.61 12.406 0 7.984 0 3.563 0 0 3.61 0 8.031a7.88 7.88 0 0 0 5.172 7.422c.422.156.828-.125.828-.547v-1.25c-.219.094-.5.156-.75.156-1.031 0-1.64-.562-2.078-1.609-.172-.422-.36-.672-.719-.719-.187-.015-.25-.093-.25-.187 0-.188.313-.328.625-.328.453 0 .844.281 1.25.86.313.452.64.655 1.031.655s.641-.14 1-.5c.266-.265.47-.5.657-.656"/></svg>GitHub</a></span>
    <?php if ($email !== ''): ?>
        <a class="lp-footer-mail" href="mailto:<?= e($email) ?>"><?= $icon($I['mail']) ?><?= e($email) ?></a>
    <?php else: ?>
        <span></span>
    <?php endif; ?>
</footer>

</body>
</html>
