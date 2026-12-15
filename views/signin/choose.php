<?php
/**
 * "Who is signing in?": one card that turns over. The viewer's side
 * (prizes, the battle, their look) faces up; the switch above it, or the
 * corner of the card, flips it to the streamer's side and back. Each
 * side has its own words and its own button, so nobody makes the other
 * kind of account by mistake. The flip is two radio buttons and CSS: it
 * works without scripts, by keyboard, and the side facing away cannot be
 * reached.
 *
 * @var ?array $viewer @var bool $twitch @var bool $signup @var ?array $hero
 */
$ico = static fn (string $name): string => View::partial('signin/_icon', ['name' => $name]);
?>
<div class="who-shell">
    <h1 class="who-title"><?= e(__('ui.signin.title')) ?></h1>

    <div class="who-flip">
        <input type="radio" name="who-side" id="who-side-viewer" class="who-radio" checked>
        <input type="radio" name="who-side" id="who-side-streamer" class="who-radio">

        <div class="who-switch">
            <label for="who-side-viewer"><?= $ico('gift') ?><?= e(__('ui.signin.switch_viewer')) ?></label>
            <label for="who-side-streamer"><?= $ico('key') ?><?= e(__('ui.signin.switch_streamer')) ?></label>
            <span class="who-switch-pill" aria-hidden="true"></span>
        </div>

        <div class="who-scene">
            <div class="who-inner">
                <div class="who-face who-face-front">
                    <?= View::partial('signin/_viewer_card', ['viewer' => $viewer, 'twitch' => $twitch, 'hero' => $hero, 'big' => false]) ?>
                    <label class="who-turn" for="who-side-streamer"><?= e(__('ui.signin.flip_to_streamer')) ?><?= $ico('flip') ?></label>
                </div>

                <div class="who-face who-face-back">
                    <section class="who-card who-streamer" aria-labelledby="who-streamer-title">
                        <div class="who-art" aria-hidden="true">
                            <span class="who-tiles"><?= $ico('key') ?><?= $ico('calendar') ?><?= $ico('bot') ?></span>
                        </div>
                        <h2 id="who-streamer-title"><?= e(__('ui.signin.streamer_heading')) ?></h2>
                        <ul class="who-tags">
                            <li><?= $ico('key') ?><?= e(__('ui.signin.tag_keys')) ?></li>
                            <li><?= $ico('calendar') ?><?= e(__('ui.signin.tag_content')) ?></li>
                            <li><?= $ico('bot') ?><?= e(__('ui.signin.tag_bot')) ?></li>
                        </ul>
                        <a class="lp-btn primary who-go" href="<?= e(url('/login?as=streamer')) ?>" data-turbo="false"><?= e(__('ui.signin.streamer_button')) ?></a>
                        <?php if ($signup): ?>
                            <a class="who-small" href="<?= e(url('/signup')) ?>" data-turbo="false"><?= e(__('ui.signin.streamer_signup')) ?></a>
                        <?php endif; ?>
                    </section>
                    <label class="who-turn" for="who-side-viewer"><?= $ico('flip') ?><?= e(__('ui.signin.flip_to_viewer')) ?></label>
                </div>
            </div>
        </div>
    </div>
</div>
