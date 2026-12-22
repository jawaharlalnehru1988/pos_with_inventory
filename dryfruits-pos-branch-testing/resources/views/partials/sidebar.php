<?php
$groups = config('modules') ?: [];
$brandShop = [];
try {
    if (\App\Core\Database::isInstalled()) {
        $brandShop = \App\Core\Database::connect()->query('SELECT shop_name, logo_path FROM shop_settings WHERE id = 1')->fetch() ?: [];
    }
} catch (\Throwable) {
    $brandShop = [];
}
$brandName = trim((string) ($brandShop['shop_name'] ?? '')) ?: 'Sri Raani Dry Fruits Traders';
$brandLogo = trim((string) ($brandShop['logo_path'] ?? ''));
$hasBrandLogo = $brandLogo !== '' && is_file(dirname(__DIR__, 3) . '/public/assets/' . ltrim($brandLogo, '/'));
?>
<nav class="app-topmenu" id="appTopMenu" aria-label="Main navigation">
    <div class="topmenu-inner">
        <a class="topmenu-brand" href="<?= e(url('dashboard')) ?>">
            <?php if ($hasBrandLogo): ?>
                <span class="brand-mark" style="background:#fff;padding:2px;overflow:hidden"><img src="<?= e(asset($brandLogo)) ?>" alt="<?= e($brandName) ?>" style="width:100%;height:100%;object-fit:contain;display:block"></span>
            <?php else: ?>
                <span class="brand-mark"><i class="fa-solid fa-seedling"></i></span>
            <?php endif; ?>
            <span class="topmenu-brand-text">
                <strong><?= e($brandName) ?></strong>
                <small>Local Business System</small>
            </span>
        </a>

        <div class="sidebar-search topmenu-search">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input type="search" id="menuSearch" class="form-control form-control-sm" placeholder="Search menu..." aria-label="Search menu" autocomplete="off">
        </div>

        <ul class="navbar-nav topmenu-nav flex-row">
            <?php $i = 0; $groupCount = count($groups); foreach ($groups as $group => $items): $i++; ?>
                <?php
                    $groupActive = false;
                    foreach ($items as $item) {
                        if (($activeMenu ?? '') === ($item['slug'] ?? '')) {
                            $groupActive = true;
                            break;
                        }
                    }
                    $menuEnd = $i > $groupCount - 2 ? ' dropdown-menu-end' : '';
                ?>
                <li class="nav-item dropdown nav-group<?= $groupActive ? ' group-active' : '' ?>">
                    <button class="nav-link dropdown-toggle nav-group-title<?= $groupActive ? ' active' : '' ?>" type="button"
                            id="navGroupToggle<?= $i ?>" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                            aria-expanded="false" aria-controls="navGroup<?= $i ?>">
                        <?= e($group) ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-start<?= $menuEnd ?>" id="navGroup<?= $i ?>" aria-labelledby="navGroupToggle<?= $i ?>">
                        <?php foreach ($items as $item): ?>
                            <?php
                                $href = isset($item['route']) ? url($item['route']) : url('roadmap/' . $item['slug']);
                                $active = (($activeMenu ?? '') === $item['slug']) ? ' active' : '';
                                $planned = isset($item['route']) ? '' : ' <span class="phase-badge">P' . (int) $item['phase'] . '</span>';
                            ?>
                            <li>
                                <a href="<?= e($href) ?>" class="dropdown-item nav-link<?= $active ?>" data-menu-search="<?= e(strtolower((string) $item['label'])) ?>">
                                    <span><?= e($item['label']) ?></span><?= $planned ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </li>
            <?php endforeach; ?>
        </ul>

        <div id="menuSearchEmpty" class="sidebar-search-empty topmenu-search-empty d-none">No menu items found.</div>
    </div>
</nav>
