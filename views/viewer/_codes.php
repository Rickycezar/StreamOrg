<?php
/**
 * The codes of a prize: one, or several when it was a bundle, each with
 * a small art of its game, its name (and "DLC") and platform above it
 * (see viewer/_code.php).
 *
 * @var list<array{title:string, platform_code:?string, code:?string, content_type?:string, art?:?string, spent?:?array, vault?:bool}> $codes
 */
$several = count($codes) > 1;
?>
<div class="vk-codes">
    <?php foreach ($codes as $c): ?>
        <?= View::partial('viewer/_code', [
            'code'     => $c['code'],
            'platform' => $c['platform_code'],
            'spent'    => $c['spent'] ?? null,
            'vault'    => !empty($c['vault']),
            'label'    => $several
                ? (!array_key_exists('art', $c) ? '' : (!empty($c['art'])
                    ? '<img class="vk-code-art" src="' . e($c['art']) . '" alt="" loading="lazy">'
                    : '<span class="vk-code-art" aria-hidden="true">' . e(mb_strtoupper(mb_substr($c['title'], 0, 1))) . '</span>'))
                  . '<span><strong>' . game_name($c['title'], true) . '</strong>' . (($c['content_type'] ?? '') === 'dlc' ? ' · ' . e(code_label('content_type', 'dlc')) : '') . ' · ' . e(code_label('game_platform', $c['platform_code'])) . '</span>'
                : '',
        ]) ?>
    <?php endforeach; ?>
</div>
