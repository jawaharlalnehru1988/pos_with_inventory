<?php include __DIR__ . '/_tabs.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Expiry Management</h4>
        <div class="text-muted small">Batches expiring within the selected window. Expired batches appear first.</div>
    </div>
    <form method="get" action="<?= e(url('stock/expiry')) ?>" class="d-flex align-items-center gap-2">
        <label class="form-label mb-0 small">Within</label>
        <input type="number" name="days" min="1" max="365" class="form-control form-control-sm" style="width:90px" value="<?= (int) $days ?>">
        <label class="form-label mb-0 small">days</label>
        <button type="submit" class="btn btn-sm btn-outline-primary">Apply</button>
    </form>
</div>

<?php
$bbSettings = $bestBeforeSettings ?? ['enabled' => false, 'days' => 30, 'critical_days' => 7, 'message' => ''];
$bbSummary = $bestBeforeSummary ?? ['total' => 0, 'expired' => 0, 'critical' => 0, 'warning' => 0];
if (!empty($bbSettings['enabled'])):
    ?>
    <div class="alert alert-warning py-2 small" role="status">
        <i class="fa-solid fa-circle-exclamation me-1"></i>
        <strong>Best Before alerts:</strong>
        <?= (int) $bbSummary['total'] ?> active (<?= (int) $bbSummary['expired'] ?> expired,
        <?= (int) $bbSummary['critical'] ?> critical within <?= (int) $bbSettings['critical_days'] ?> days).
        <?php if ((string) ($bbSettings['message'] ?? '') !== ''): ?>
            <?= e($bbSettings['message']) ?>
        <?php endif; ?>
        <a href="<?= e(url('settings/best-before')) ?>" class="alert-link ms-1">Customize alerts</a>
    </div>
<?php endif; ?>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Product</th>
                <th>Batch</th>
                <th>Location</th>
                <th>Expiry</th>
                <th>Days remaining</th>
                <th class="text-end">Quantity</th>
                <th class="text-end">Value at risk</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <?php $daysLeft = (int) $row['expiry_days']; ?>
                <tr>
                    <td><strong><?= e($row['product_name']) ?></strong></td>
                    <td><?= e($row['batch_no']) ?></td>
                    <td><?= e($row['location']) ?></td>
                    <td><?= e($row['expiry_date']) ?></td>
                    <td><span class="badge bg-<?= $daysLeft < 0 ? 'danger' : ($daysLeft <= (int) ($bbSettings['critical_days'] ?? 7) ? 'warning' : 'secondary') ?>"><?= $daysLeft < 0 ? abs($daysLeft) . ' days overdue' : $daysLeft . ' days' ?></span></td>
                    <td class="text-end"><?= e(number_format((float) $row['quantity'], 2)) ?> <?= e($row['unit_symbol']) ?></td>
                    <td class="text-end"><?= e(money((float) $row['quantity'] * (float) $row['purchase_price'])) ?></td>
                    <td class="text-end">
                        <a href="<?= e(url_with_query('stock/adjustments/create', ['product_id' => $row['product_id'], 'batch_id' => $row['id']])) ?>" class="btn btn-sm btn-outline-danger" title="Deduct or remove this batch">
                            <i class="fa-solid fa-trash-can me-1"></i>Adjust
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
