<?php
$phaseNames = [
    1 => 'Project setup, database, MVC, login, roles, sidebar and dashboard',
    2 => 'Categories, brands, units, products, customers and suppliers',
    3 => 'Opening stock, stock batches, stock movements and barcode management',
    4 => 'Retail POS, wholesale POS, GST, discounts, payments and invoice printing',
    5 => 'Purchases, purchase returns, sales returns and supplier payments',
    6 => 'Expenses, income, cash, bank and accounting',
    7 => 'Reports, charts, export and outstanding balances',
    8 => 'Staff, attendance, permissions, backup, restore and audit logs',
];
$phase = (int) ($module['phase'] ?? 0);
?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card panel">
            <div class="panel-head">
                <h5 class="mb-0"><i class="fa-regular fa-circle-dot me-2"></i><?= e($module['label']) ?></h5>
                <span class="phase-badge phase-badge-lg">PHASE <?= $phase ?></span>
            </div>
            <div class="panel-body">
                <p class="text-muted mb-3">
                    This menu item is part of the approved build roadmap. The database structure for it is already
                    included in the Phase 1 schema; its screens and CRUD operations are scheduled for Phase <?= $phase ?>.
                </p>

                <div class="roadmap-callout">
                    <div class="roadmap-icon"><i class="fa-solid fa-layer-group"></i></div>
                    <div>
                        <strong>Phase <?= $phase ?> scope</strong>
                        <div><?= e($phaseNames[$phase] ?? 'Scheduled in a later phase') ?></div>
                    </div>
                </div>

                <div class="alert alert-info mt-4 mb-0">
                    <i class="fa-solid fa-circle-info me-2"></i>
                    No placeholder values are used for implemented modules. Dashboard figures are read directly from MySQL.
                    Return here after Phase <?= $phase ?> is approved and built to use this module.
                </div>

                <div class="mt-4">
                    <a href="<?= e(url('dashboard')) ?>" class="btn btn-outline-secondary">
                        <i class="fa-solid fa-arrow-left me-2"></i>Back to dashboard
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
