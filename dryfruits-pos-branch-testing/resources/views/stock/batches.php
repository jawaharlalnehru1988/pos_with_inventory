<?php include __DIR__ . '/_tabs.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Batch Management</h4>
        <div class="text-muted small">Track batch numbers, locations, expiry dates and remaining quantities.</div>
    </div>
    <a href="<?= e(url('stock/expiry')) ?>" class="btn btn-sm btn-outline-warning">
        <i class="fa-solid fa-clock me-1"></i>Expiry Management
    </a>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Product</th>
                <th>Batch no</th>
                <th>Location</th>
                <th>Received</th>
                <th>Expiry</th>
                <th class="text-end">Quantity</th>
                <th class="text-end">Value</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <?php
                    $expiryDays = $row['expiry_days'] === null ? null : (int) $row['expiry_days'];
                    $expiryClass = $expiryDays !== null && $expiryDays < 0 ? 'text-danger fw-bold'
                        : ($expiryDays !== null && $expiryDays <= 30 ? 'text-warning fw-bold' : '');
                ?>
                <tr>
                    <td><strong><?= e($row['product_name']) ?></strong><div class="text-muted small"><?= e($row['sku'] ?: 'No SKU') ?></div></td>
                    <td><?= e($row['batch_no']) ?></td>
                    <td><?= e($row['location']) ?></td>
                    <td><?= e($row['received_date']) ?></td>
                    <td class="<?= $expiryClass ?>"><?= $row['expiry_date'] ? e($row['expiry_date']) : '-' ?></td>
                    <td class="text-end"><?= e(number_format((float) $row['quantity'], 2)) ?> <?= e($row['unit_symbol']) ?></td>
                    <td class="text-end"><?= e(money((float) $row['quantity'] * (float) $row['purchase_price'])) ?></td>
                    <td><?= status_badge($row['display_status']) ?></td>
                    <td class="text-end">
                        <a href="<?= e(url('stock/batches/' . $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary" title="Edit batch">
                            <i class="fa-solid fa-pen"></i>
                        </a>
                        <a href="<?= e(url_with_query('stock/adjustments/create', ['product_id' => $row['product_id'], 'batch_id' => $row['id']])) ?>" class="btn btn-sm btn-outline-secondary" title="Adjust this batch">
                            <i class="fa-solid fa-sliders"></i>
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
