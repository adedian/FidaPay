<?php
/** Isi sidebar. @var array $groups hasil nav_groups() — dipakai layout & GET /api/nav (pembaruan langsung saat pengaturan fitur berubah). */
?>
<?php foreach ($groups as $group): ?>
    <?php if ($group['label'] !== null): ?><div class="nav-label"><?= e($group['label']) ?></div><?php endif; ?>
    <?php foreach ($group['items'] as $item): ?>
        <?php if (isset($item['children'])): $subId = 'nav-sub-' . $item['id']; ?>
            <div class="nav-group<?= $item['active'] ? ' is-open has-active' : '' ?>" data-nav-group="<?= e($item['id']) ?>">
                <button type="button" class="nav-link nav-parent" data-nav-toggle aria-expanded="<?= $item['active'] ? 'true' : 'false' ?>" aria-controls="<?= e($subId) ?>">
                    <?= icon($item['icon']) ?><span><?= e($item['label']) ?></span><?= icon('chevron-down', 'nav-chevron') ?>
                </button>
                <div class="nav-sub" id="<?= e($subId) ?>">
                    <div class="nav-sub-inner">
                        <?php foreach ($item['children'] as $child): ?>
                            <?php if ($child['ready']): ?>
                                <a class="nav-link nav-child" href="<?= e(url($child['path'])) ?>"<?= $child['active'] ? ' aria-current="page"' : '' ?>>
                                    <?= icon($child['icon']) ?><span><?= e($child['label']) ?></span>
                                </a>
                            <?php else: ?>
                                <span class="nav-link nav-child" aria-disabled="true" title="Belum tersedia">
                                    <?= icon($child['icon']) ?><span><?= e($child['label']) ?></span><span class="nav-soon">Segera</span>
                                </span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php elseif ($item['ready']): ?>
            <a class="nav-link" href="<?= e(url($item['path'])) ?>"<?= $item['active'] ? ' aria-current="page"' : '' ?>>
                <?= icon($item['icon']) ?><span><?= e($item['label']) ?></span>
            </a>
        <?php else: ?>
            <span class="nav-link" aria-disabled="true" title="Belum tersedia">
                <?= icon($item['icon']) ?><span><?= e($item['label']) ?></span><span class="nav-soon">Segera</span>
            </span>
        <?php endif; ?>
    <?php endforeach; ?>
<?php endforeach; ?>
