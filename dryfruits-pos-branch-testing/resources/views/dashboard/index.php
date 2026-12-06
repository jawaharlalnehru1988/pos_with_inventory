<?php
$chartData = [
    'labels' => array_column($weekly, 'label'),
    'amounts' => array_column($weekly, 'amount'),
    'mix' => [$mix['retail'], $mix['wholesale']],
];

$cards = [
    ['Today Sales', money((float) ($stats['today_sales'] ?? 0)), 'fa-solid fa-cash-register', 'success'],
    ['Today Purchase', money((float) ($stats['today_purchase'] ?? 0)), 'fa-solid fa-truck-ramp-box', 'primary'],
    ['Today Expenses', money((float) ($stats['today_expenses'] ?? 0)), 'fa-solid fa-receipt', 'danger'],
    ['Gross Profit', money((float) ($stats['gross_profit'] ?? 0)), 'fa-solid fa-chart-line', 'success'],
    ['Net Profit', money((float) ($stats['net_profit'] ?? 0)), 'fa-solid fa-sack-dollar', 'primary'],
    ['Total Customers', (int) ($stats['total_customers'] ?? 0), 'fa-solid fa-users', 'info'],
    ['Total Suppliers', (int) ($stats['total_suppliers'] ?? 0), 'fa-solid fa-truck', 'info'],
    ['Low Stock Items', (int) ($stats['low_stock'] ?? 0), 'fa-solid fa-triangle-exclamation', 'warning'],
    ['Negative Stock Items', (int) ($stats['negative_stock'] ?? 0), 'fa-solid fa-circle-minus', 'danger'],
];
$bbSummary = $bestBeforeSummary ?? ['total' => 0, 'expired' => 0];
$bbSettings = $bestBeforeSettings ?? ['enabled' => false, 'days' => 30, 'message' => ''];
$bbTitle = !empty($bbSettings['enabled']) ? 'Best Before Alerts (' . (int) $bbSettings['days'] . 'd)' : 'Best Before Alerts';
$bbValue = (int) ($bbSummary['total'] ?? 0);
if ((int) ($bbSummary['expired'] ?? 0) > 0) {
    $bbValue .= ' / ' . (int) $bbSummary['expired'] . ' expired';
}
if (!$dailyOnly) {
    $cards[] = ['UPI Today', money((float) ($stats['upi_today'] ?? 0)), 'fa-solid fa-mobile-screen', 'success'];
    $cards[] = ['Account Balance', money((float) ($stats['account_balance'] ?? 0)), 'fa-solid fa-building-columns', 'primary'];
    $cards[] = ['Customer Outstanding', money((float) ($stats['customer_outstanding'] ?? 0)), 'fa-solid fa-hand-holding-dollar', 'danger'];
    $cards[] = [$bbTitle, $bbValue, 'fa-solid fa-calendar-day', 'warning'];
}
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0"><?= e($pageTitle) ?></h4>
        <div class="text-muted small">Live figures from MySQL - no demo values</div>
    </div>
    <div class="btn-group">
        <a href="<?= e(url('dashboard')) ?>" class="btn btn-sm btn-outline-secondary <?= !$dailyOnly ? 'active' : '' ?>">Overview</a>
        <a href="<?= e(url('dashboard/daily')) ?>" class="btn btn-sm btn-outline-secondary <?= $dailyOnly ? 'active' : '' ?>">Daily</a>
    </div>
</div>

<div class="row g-3">
    <?php foreach ($cards as $card): ?>
        <div class="col-6 col-lg-3">
            <div class="card stat-card h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="stat-label"><?= e($card[0]) ?></div>
                        <div class="stat-value"><?= e($card[1]) ?></div>
                    </div>
                    <span class="stat-icon bg-<?= e($card[3]) ?>"><i class="<?= e($card[2]) ?>"></i></span>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-3 mt-1">
    <div class="col-lg-8">
        <div class="card panel h-100">
            <div class="panel-head"><h6>Last 7 days sales</h6></div>
            <div class="panel-body"><canvas id="salesChart" height="110"></canvas></div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card panel h-100">
            <div class="panel-head"><h6>Retail vs Wholesale (this month)</h6></div>
            <div class="panel-body"><canvas id="mixChart" height="220"></canvas></div>
        </div>
    </div>
</div>

<div class="row g-3 mt-1">
    <div class="col-lg-6">
        <div class="card panel h-100">
            <div class="panel-head"><h6>Recent sales</h6></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Invoice</th><th>Date</th><th>Type</th><th class="text-end">Total</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php if (!$recentSales): ?><tr><td colspan="5" class="text-muted py-4 text-center">No sales yet.</td></tr><?php endif; ?>
                    <?php foreach ($recentSales as $r): ?>
                        <tr>
                            <td><strong><?= e($r['invoice_no']) ?></strong></td>
                            <td><?= e($r['sale_date']) ?></td>
                            <td><?= e(ucfirst((string) $r['sale_type'])) ?></td>
                            <td class="text-end"><?= e(money((float) $r['total'])) ?></td>
                            <td><span class="badge bg-<?= $r['status'] === 'completed' ? 'success' : 'secondary' ?>"><?= e($r['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card panel h-100">
            <div class="panel-head"><h6>Recent purchases</h6></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Purchase</th><th>Date</th><th class="text-end">Total</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php if (!$recentPurchases): ?><tr><td colspan="4" class="text-muted py-4 text-center">No purchases yet.</td></tr><?php endif; ?>
                    <?php foreach ($recentPurchases as $r): ?>
                        <tr>
                            <td><strong><?= e($r['purchase_no']) ?></strong></td>
                            <td><?= e($r['purchase_date']) ?></td>
                            <td class="text-end"><?= e(money((float) $r['total'])) ?></td>
                            <td><span class="badge bg-secondary"><?= e($r['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mt-1">
    <div class="col-lg-4">
        <div class="card panel h-100">
            <div class="panel-head"><h6>Top selling items</h6></div>
            <ul class="list-group list-group-flush">
                <?php if (!$topProducts): ?><li class="list-group-item text-muted">No sales recorded.</li><?php endif; ?>
                <?php foreach ($topProducts as $p): ?>
                    <li class="list-group-item d-flex justify-content-between">
                        <span><?= e($p['product_name']) ?></span>
                        <strong><?= e(money((float) $p['amount'])) ?></strong>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card panel h-100">
            <div class="panel-head"><h6>Low stock</h6></div>
            <ul class="list-group list-group-flush">
                <?php if (!$lowStock): ?><li class="list-group-item text-muted">All products above minimum stock.</li><?php endif; ?>
                <?php foreach ($lowStock as $p): ?>
                    <li class="list-group-item d-flex justify-content-between">
                        <span><?= e($p['name']) ?></span>
                        <span class="text-danger small"><?= e((string) $p['stock_qty']) ?> / <?= e((string) $p['min_stock']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card panel h-100">
            <div class="panel-head"><h6>Best Before alerts<?= !empty($bbSettings['enabled']) ? ' (' . (int) $bbSettings['days'] . ' days)' : '' ?></h6></div>
            <?php if (!empty($bbSettings['enabled']) && (string) ($bbSettings['message'] ?? '') !== ''): ?>
                <div class="alert alert-warning py-2 px-3 small mb-0 rounded-0 border-0">
                    <i class="fa-solid fa-circle-exclamation me-1"></i><?= e($bbSettings['message']) ?>
                </div>
            <?php endif; ?>
            <ul class="list-group list-group-flush">
                <?php if (!$expiring): ?><li class="list-group-item text-muted">No best-before alerts right now.</li><?php endif; ?>
                <?php foreach ($expiring as $b): ?>
                    <?php $bbClass = ($b['status'] ?? '') === 'expired' ? 'text-danger' : (($b['status'] ?? '') === 'critical' ? 'text-warning' : 'text-secondary'); ?>
                    <li class="list-group-item d-flex justify-content-between">
                        <span><?= e($b['product_name']) ?> <small class="text-muted"><?= e($b['batch_no']) ?></small></span>
                        <span class="<?= $bbClass ?> small">
                            <?= e($b['expiry_date']) ?>
                            <?php if (isset($b['days_left'])): ?>
                                <small>(<?= (int) $b['days_left'] < 0 ? abs((int) $b['days_left']) . 'd overdue' : (int) $b['days_left'] . 'd' ?>)</small>
                            <?php endif; ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>

<?php
$negativeRows = $negativeStock ?? [];
$hasHomeAlerts = $negativeRows !== [] || $expiring !== [];
if ($hasHomeAlerts):
?>
<div class="modal fade" id="homeAlertModal" tabindex="-1" aria-labelledby="homeAlertModalLabel" aria-hidden="true"
     data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-warning-subtle">
                <div>
                    <h5 class="modal-title" id="homeAlertModalLabel">
                        <i class="fa-solid fa-triangle-exclamation me-2"></i>Stock and Best Before alerts
                    </h5>
                    <div class="small text-muted">Review these alerts before you start billing.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php if ($negativeRows !== []): ?>
                    <div class="alert alert-danger py-2 small">
                        <strong>Negative stock:</strong>
                        <?= count($negativeRows) ?> item(s) were sold beyond available stock.
                        <a href="<?= e(url('stock/low-stock')) ?>" class="alert-link">Review stock</a>
                    </div>
                    <div class="table-responsive mb-4">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th>Product</th><th>SKU</th><th class="text-end">Stock</th><th class="text-end">Minimum</th></tr></thead>
                            <tbody>
                            <?php foreach ($negativeRows as $n): ?>
                                <tr>
                                    <td><?= e((string) $n['name']) ?></td>
                                    <td><?= e((string) ($n['sku'] ?? '')) ?></td>
                                    <td class="text-end text-danger fw-bold"><?= e((string) $n['stock_qty']) ?></td>
                                    <td class="text-end"><?= e((string) $n['min_stock']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <?php if ($expiring !== []): ?>
                    <div class="alert alert-warning py-2 small">
                        <strong>Best Before alerts:</strong>
                        <?= count($expiring) ?> item(s) need attention.
                        <?php if ((string) ($bbSettings['message'] ?? '') !== ''): ?><?= e($bbSettings['message']) ?><?php endif; ?>
                        <a href="<?= e(url('stock/expiry')) ?>" class="alert-link">Review batches</a>
                    </div>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($expiring as $b): ?>
                            <?php $bbClass = ($b['status'] ?? '') === 'expired' ? 'text-danger' : (($b['status'] ?? '') === 'critical' ? 'text-warning' : 'text-secondary'); ?>
                            <li class="list-group-item d-flex justify-content-between">
                                <span><?= e($b['product_name']) ?> <small class="text-muted"><?= e($b['batch_no']) ?></small></span>
                                <span class="<?= $bbClass ?> small">
                                    <?= e($b['expiry_date']) ?>
                                    <?php if (isset($b['days_left'])): ?>
                                        <small>(<?= (int) $b['days_left'] < 0 ? abs((int) $b['days_left']) . 'd overdue' : (int) $b['days_left'] . 'd' ?>)</small>
                                    <?php endif; ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <a href="<?= e(url('stock/expiry')) ?>" class="btn btn-primary">Open Expiry Management</a>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalElement = document.getElementById('homeAlertModal');
    if (modalElement && window.bootstrap && window.bootstrap.Modal) {
        new window.bootstrap.Modal(modalElement).show();
    }
});
</script>
<?php endif; ?>
