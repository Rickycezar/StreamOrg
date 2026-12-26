<?php
/**
 * Profile → Appearance: light or dark, text size, and the theme in two
 * steps, a style and then one of its colours. Every choice previews at
 * once (app.js) and is kept on saving.
 *
 * @var array $user @var array<string, array<string, array{0:string, 1:string}>> $groups @var list<string> $modes
 */

$current = Themes::forUser($user);
$family  = Themes::isFamily((string) $user['theme']) ? (string) $user['theme'] : Themes::DEFAULT_FAMILY;
?>
<form method="post" action="<?= e(url('/profile/appearance')) ?>" class="card appearance" data-appearance>
    <?= Csrf::field() ?>

    <h2><?= e(__('ui.label.theme_mode')) ?></h2>
    <p class="muted small"><?= e(__('ui.message.theme_mode_explain')) ?></p>
    <div class="segmented" role="radiogroup" aria-label="<?= e(__('ui.label.theme_mode')) ?>">
        <?php foreach ($modes as $mode): ?>
            <label class="segment">
                <input type="radio" name="theme_mode" value="<?= e($mode) ?>" <?= $current['mode'] === $mode ? 'checked' : '' ?>>
                <span><?= e(__('ui.label.mode_' . $mode)) ?></span>
            </label>
        <?php endforeach; ?>
    </div>

    <h2 class="appearance-themes"><?= e(__('ui.label.text_size')) ?></h2>
    <p class="muted small"><?= e(__('ui.message.text_size_explain')) ?></p>
    <div class="segmented" role="radiogroup" aria-label="<?= e(__('ui.label.text_size')) ?>">
        <?php foreach (Themes::TEXT_SIZES as $size => $percent): ?>
            <label class="segment">
                <input type="radio" name="text_size" value="<?= e($size) ?>" <?= Themes::textSize($user) === $size ? 'checked' : '' ?>>
                <span><?= e(__('ui.label.text_size_' . $size)) ?> <small class="muted"><?= e(StatsView::num($percent, 'dec')) ?>%</small></span>
            </label>
        <?php endforeach; ?>
    </div>

    <h2 class="appearance-themes"><?= e(__('ui.theme_group.style')) ?></h2>
    <?php
    $style = Themes::style($family);
    $pair  = static function (array $variants): string {
        $html = '';
        foreach ($variants as $variant) {
            $html .= '<span class="theme-swatch theme-' . e($variant) . '"><span class="sw-bar"></span><span class="sw-body"><span class="sw-line"></span><span class="sw-line short"></span><span class="sw-accent"></span></span></span>';
        }
        return '<span class="theme-pair" aria-hidden="true">' . $html . '</span>';
    };
    ?>
    <p class="muted small"><?= e(__('ui.theme_group.style_explain')) ?></p>
    <div class="themes styles" role="radiogroup" aria-label="<?= e(__('ui.theme_group.style')) ?>">
        <?php foreach ($groups as $group => $families): ?>
            <label class="theme-option">
                <input type="radio" name="style" value="<?= e($group) ?>" data-theme-style <?= $style === $group ? 'checked' : '' ?>>
                <?= $pair(reset($families)) ?>
                <span class="theme-name"><?= e(__('ui.theme_group.' . $group)) ?></span>
                <span class="theme-hint"><?= e(__('ui.theme_group.' . $group . '_hint')) ?></span>
                <span class="theme-count"><?= e(sprintf(__('ui.theme_group.count'), count($families))) ?></span>
            </label>
        <?php endforeach; ?>
    </div>

    <h2 class="appearance-themes"><?= e(__('ui.theme_group.colours')) ?></h2>
    <?php foreach ($groups as $group => $families): ?>
        <div class="theme-panel<?= $style === $group ? ' open' : '' ?>" data-theme-colours="<?= e($group) ?>">
            <div class="themes colours" role="radiogroup" aria-label="<?= e(__('ui.theme_group.colours') . ': ' . __('ui.theme_group.' . $group)) ?>">
                <?php foreach ($families as $name => $variants): ?>
                    <label class="theme-option">
                        <input type="radio" name="theme" value="<?= e($name) ?>" <?= $family === $name ? 'checked' : '' ?>
                               data-light="<?= e($variants[0]) ?>" data-dark="<?= e($variants[1]) ?>">
                        <?= $pair($variants) ?>
                        <span class="theme-name"><?= e(code_label('theme', $name)) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>

    <button type="submit" class="btn primary"><?= e(__('ui.action.save')) ?></button>
</form>
