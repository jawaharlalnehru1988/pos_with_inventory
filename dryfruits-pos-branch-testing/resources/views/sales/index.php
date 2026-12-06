<?php
$base = $saleType !== '' ? 'sales/' . $saleType : 'sales';
$title = $title ?? 'Sale Invoices';
$filters = $filters ?? [
    'period' => 'month', 'from' => '', 'to' => '', 'user_id' => 0,
    'sale_type' => $saleType, 'status' => $status, 'payment_status' => $paymentStatus ?? '',
];
$summary = $summary ?? ['total' => 0, 'received' => 0, 'balance' => 0, 'points' => 0, 'count' => 0];
$users = $users ?? [];
$shopName = $shopName ?? 'Dry Fruits POS';
?>
<div class="sales-history-page">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h4 class="mb-0"><?= e($title) ?></h4>
            <div class="text-muted small">Completed invoices, reward points and payment status in one place.</div>
        </div>
        <?php if (!empty($canCreate)): ?>
            <a href="<?= e(url('pos')) ?>" class="btn btn-sm btn-primary">
                <i class="fa-solid fa-plus me-1"></i>Add sale
            </a>
        <?php endif; ?>
    </div>

    <div class="card panel sales-filter-card mb-3">
        <div class="panel-body">
            <form method="get" action="<?= e(url($base)) ?>" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label mb-1">Filter by</label>
                    <select name="period" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="custom" <?= selected_if($filters['period'], 'custom') ?>>Custom</option>
                        <option value="today" <?= selected_if($filters['period'], 'today') ?>>Today</option>
                        <option value="last7" <?= selected_if($filters['period'], 'last7') ?>>Last 7 days</option>
                        <option value="month" <?= selected_if($filters['period'], 'month') ?>>This month</option>
                        <option value="all" <?= selected_if($filters['period'], 'all') ?>>All dates</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1">From</label>
                    <input type="date" name="from" class="form-control form-control-sm" value="<?= e($filters['from']) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1">To</label>
                    <input type="date" name="to" class="form-control form-control-sm" value="<?= e($filters['to']) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1">Shop</label>
                    <select class="form-select form-select-sm" disabled>
                        <option selected><?= e($shopName) ?></option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1">User</label>
                    <select name="user_id" class="form-select form-select-sm">
                        <option value="0"><?= selected_if((string) $filters['user_id'], '0') ?>All Users</option>
                        <?php foreach ($users as $user): ?>
                            <option value="<?= (int) $user['id'] ?>" <?= selected_if((string) $filters['user_id'], (string) $user['id']) ?>>
                                <?= e($user['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-auto">
                    <button type="submit" class="btn btn-sm btn-outline-primary w-100">
                        <i class="fa-solid fa-magnifying-glass me-1"></i>Apply
                    </button>
                </div>

                <details class="sales-more-filters col-12">
                    <summary>More filters</summary>
                    <div class="row g-2 mt-2">
                        <?php if ($saleType === ''): ?>
                            <div class="col-md-3">
                                <label class="form-label mb-1">Sale type</label>
                                <select name="sale_type" class="form-select form-select-sm">
                                    <option value="" <?= selected_if($saleType, '') ?>>All types</option>
                                    <option value="retail" <?= selected_if($saleType, 'retail') ?>>Retail</option>
                                    <option value="wholesale" <?= selected_if($saleType, 'wholesale') ?>>Wholesale</option>
                                </select>
                            </div>
                        <?php else: ?>
                            <input type="hidden" name="sale_type" value="<?= e($saleType) ?>">
                        <?php endif; ?>
                        <div class="col-md-3">
                            <label class="form-label mb-1">Status</label>
                            <select name="status" class="form-select form-select-sm">
                                <option value="completed" <?= selected_if($status, 'completed') ?>>Completed</option>
                                <option value="cancelled" <?= selected_if($status, 'cancelled') ?>>Cancelled</option>
                                <option value="held" <?= selected_if($status, 'held') ?>>Held</option>
                                <option value="" <?= selected_if($status, '') ?>>All</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label mb-1">Payment</label>
                            <select name="payment_status" class="form-select form-select-sm">
                                <option value="" <?= selected_if($paymentStatus ?? '', '') ?>>All payments</option>
                                <option value="credit" <?= selected_if($paymentStatus ?? '', 'credit') ?>>Pay later (unpaid/partial)</option>
                                <option value="paid" <?= selected_if($paymentStatus ?? '', 'paid') ?>>Paid</option>
                                <option value="unpaid" <?= selected_if($paymentStatus ?? '', 'unpaid') ?>>Unpaid</option>
                                <option value="partial" <?= selected_if($paymentStatus ?? '', 'partial') ?>>Partial</option>
                            </select>
                        </div>
                    </div>
                </details>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <div class="sales-stat-card sales-stat-sales">
                <div class="sales-stat-label">Total Sales Amount</div>
                <div class="sales-stat-value"><?= e(money((float) $summary['total'])) ?></div>
                <div class="sales-stat-meta">
                    <span>Received: <strong><?= e(money((float) $summary['received'])) ?></strong></span>
                    <span class="sales-stat-divider">|</span>
                    <span>Balance: <strong><?= e(money((float) $summary['balance'])) ?></strong></span>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="sales-stat-card sales-stat-reward">
                <div class="sales-stat-label">Total Loyalty Points Rewarded</div>
                <div class="sales-stat-value"><?= e(number_format((float) $summary['points'], 2)) ?></div>
                <div class="sales-stat-meta">
                    <span>Total Discount Redeemed: <strong><?= e(money((float) ($redeemedValue ?? 0))) ?></strong></span>
                </div>
            </div>
        </div>
    </div>

    <div class="card panel sales-transactions">
        <div class="sales-transactions-head d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0">Transactions</h5>
                <div class="text-muted small"><?= (int) $summary['count'] ?> invoice<?= (int) $summary['count'] === 1 ? '' : 's' ?> in the selected period</div>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" id="exportSalesCsv">
                    <i class="fa-solid fa-file-csv me-1"></i>Export CSV
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">
                    <i class="fa-solid fa-print me-1"></i>Print
                </button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table datatable sales-history-table align-middle mb-0">
                <thead>
                <tr>
                    <th>Date</th>
                    <th>Invoice no.</th>
                    <th>Party Name</th>
                    <th>Transaction</th>
                    <th>Payment Type</th>
                    <th class="text-end">Amount</th>
                    <th class="text-end">Balance</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $creditRow = in_array((string) $row['payment_status'], ['unpaid', 'partial'], true);
                    ?>
                    <tr<?= $creditRow ? ' class="table-warning"' : '' ?>>
                        <td class="text-nowrap"><?= e(date('d/m/Y', strtotime((string) $row['sale_date']))) ?></td>
                        <td class="fw-semibold text-nowrap"><?= e($row['invoice_no']) ?></td>
                        <td>
                            <div><?= e((string) ($row['customer_name'] ?: 'Cash Sale')) ?></div>
                            <div class="small text-muted">
                                <?= e(ucfirst((string) $row['sale_type'])) ?>
                                <?php if (!empty($row['customer_phone'])): ?> &middot; <?= e($row['customer_phone']) ?><?php endif; ?>
                            </div>
                        </td>
                        <td><span class="badge bg-light text-dark border">Sale</span></td>
                        <td><?= e((string) ($row['payment_type'] ?: '-')) ?></td>
                        <td class="text-end fw-semibold"><?= e(money((float) $row['total'])) ?></td>
                        <td class="text-end"><?= e(money((float) $row['balance'])) ?></td>
                        <td>
                            <?= payment_status_badge((string) $row['payment_status']) ?>
                            <?php if ((string) $row['status'] !== 'completed'): ?>
                                <div class="small mt-1"><?= status_badge((string) $row['status']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <div class="sales-row-actions">
                                <a href="<?= e(url('sales/' . (int) $row['id'])) ?>" class="btn btn-sm btn-outline-primary" title="View">
                                    <i class="fa-solid fa-eye"></i>
                                </a>
                                <?php if (!empty($canPrint)): ?>
                                    <a href="<?= e(url('sales/' . (int) $row['id'] . '/print')) ?>" class="btn btn-sm btn-outline-secondary" title="Print" target="_blank">
                                        <i class="fa-solid fa-print"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if (!empty($canWhatsappSend)): ?>
                                    <?php $waType = 'sale'; $waId = (int) $row['id']; $waLabel = ''; $waClass = 'btn btn-sm btn-outline-success'; $waTitle = 'Resend sale bill through WhatsApp Cloud API'; ?>
                                    <?php include __DIR__ . '/../whatsapp/_cloud_send.php'; ?>
                                <?php endif; ?>
                                <?php if (!empty($canEdit) && $row['status'] === 'completed'): ?>
                                    <a href="<?= e(url('sales/' . (int) $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-secondary" title="Edit">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if (!empty($canDelete) && in_array($row['status'], ['completed', 'cancelled'], true)): ?>
                                    <form method="post" action="<?= e(url('sales/' . (int) $row['id'] . '/delete')) ?>" class="d-inline" data-confirm="Delete this sale bill? It will be hidden from normal screens.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="reason" value="Deleted from sales list">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($rows === []): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">No sales found for the selected filters.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
(function () {
    var button = document.getElementById('exportSalesCsv');
    if (!button) { return; }
    button.addEventListener('click', function () {
        var table = document.querySelector('.sales-history-table');
        if (!table) { return; }
        var header = Array.prototype.slice.call(table.querySelectorAll('thead th')).map(function (cell) {
            return cell.textContent.trim();
        });
        var rows = Array.prototype.slice.call(table.querySelectorAll('tbody tr'))
            .filter(function (row) { return row.cells.length > 1; })
            .map(function (row) {
                return Array.prototype.slice.call(row.cells).map(function (cell) {
                    return cell.textContent.replace(/\s+/g, ' ').trim();
                });
            });
        var lines = [header].concat(rows).map(function (cells) {
            return cells.map(function (value) {
                return '"' + String(value).replace(/"/g, '""') + '"';
            }).join(',');
        });
        var blob = new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
        var link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'sales-history.csv';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(link.href);
    });
})();
</script>
