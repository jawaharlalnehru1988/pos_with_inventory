<?php
use App\Core\Auth;
$user = Auth::user() ?: [];
$section = module_section((string) ($activeMenu ?? ''));
$lowStockCount = (int) ($notificationCount ?? 0);
$creditSaleCount = (int) ($creditSaleCount ?? 0);
$notificationCount = $lowStockCount + $creditSaleCount;
$bellBadgeClass = $creditSaleCount > 0 ? 'bg-warning text-dark' : 'bg-danger';
?>
<header class="app-header">
    <div class="header-left">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><?= e($section) ?></li>
                <li class="breadcrumb-item active" aria-current="page"><?= e($pageTitle ?? 'Page') ?></li>
            </ol>
        </nav>
    </div>

    <div class="header-right">
        <div class="dropdown">
            <button class="btn btn-sm icon-btn position-relative" type="button" data-bs-toggle="dropdown" aria-label="Notifications">
                <i class="fa-regular fa-bell"></i>
                <?php if ($notificationCount > 0): ?>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill notification-badge <?= $bellBadgeClass ?>"><?= $notificationCount ?></span>
                <?php endif; ?>
            </button>
            <ul class="dropdown-menu dropdown-menu-end notification-menu">
                <li><h6 class="dropdown-header">Notifications</h6></li>
                <li>
                    <a class="dropdown-item" href="<?= e(url('stock/low-stock')) ?>">
                        <i class="fa-solid fa-triangle-exclamation text-warning me-2"></i>
                        <span class="badge bg-danger"><?= $lowStockCount ?></span>
                        product<?= $lowStockCount === 1 ? '' : 's' ?> at or below minimum stock
                    </a>
                </li>
                <?php if ($creditSaleCount > 0): ?>
                    <li>
                        <a class="dropdown-item" href="<?= e(url('sales?status=completed&payment_status=credit')) ?>">
                            <i class="fa-regular fa-clock text-warning me-2"></i>
                            <span class="badge bg-warning text-dark"><?= $creditSaleCount ?></span>
                            pay-later bill<?= $creditSaleCount === 1 ? '' : 's' ?> awaiting payment
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
        <button type="button" class="btn btn-sm icon-btn" id="themeToggle" aria-label="Toggle theme">
            <i class="fa-solid fa-moon"></i>
        </button>
        <div class="dropdown">
            <button class="btn btn-sm user-chip dropdown-toggle" type="button" data-bs-toggle="dropdown">
                <span class="avatar"><?= e(strtoupper(substr((string) ($user['name'] ?? 'U'), 0, 1))) ?></span>
                <span class="d-none d-md-inline"><?= e($user['name'] ?? 'User') ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><span class="dropdown-item-text small text-muted">Role: <?= e($user['role_name'] ?? '-') ?></span></li>
                <li>
                    <a class="dropdown-item" href="<?= e(url('account/change-password')) ?>">
                        <i class="fa-solid fa-key me-2"></i>Change Password
                    </a>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <form method="post" action="<?= e(url('logout')) ?>">
                        <?= csrf_field() ?>
                        <button class="dropdown-item text-danger" type="submit"><i class="fa-solid fa-right-from-bracket me-2"></i>Logout</button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</header>
