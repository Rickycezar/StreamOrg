<?php
/**
 * The vault's tabs: game keys, StreamOrg looks (only once there are some)
 * and custom prizes, each with its count.
 *
 * @var string $kind games, looks or custom @var array{games:int, looks:int, custom:int} $kinds
 */
$tabs = ['games' => '/keys?status[]=available', 'looks' => '/keys?kind=looks&all=1', 'custom' => '/keys?kind=custom'];
?>
<nav class="segmented vault-kinds" aria-label="<?= e(__('ui.label.vault_kind')) ?>">
    <?php foreach ($tabs as $tab => $href): ?>
        <?php if ($tab === 'looks' && $kinds['looks'] === 0 && $kind !== 'looks') { continue; } ?>
        <a href="<?= e(url($href)) ?>" class="<?= $kind === $tab ? 'active' : '' ?>"<?= $kind === $tab ? ' aria-current="page"' : '' ?>><?= e(__('ui.label.vault_kind_' . $tab)) ?> <small class="muted">(<?= (int) $kinds[$tab] ?>)</small></a>
    <?php endforeach; ?>
</nav>
