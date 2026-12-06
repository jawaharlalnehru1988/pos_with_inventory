<?php $id = (int) ($location['id'] ?? 0); ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div><h4 class="mb-0"><?= e((string) $location['name']) ?> Stock</h4>
        <div class="text-muted small">Live batches held at this branch location.</div></div>
    <a href="<?= e(url('branches/' . $id)) ?>" class="btn btn-sm btn-outline-secondary">Back to overview</a>
</div>
<div class="card panel"><div class="table-responsive"><table class="table datatable align-middle mb-0">
    <thead><tr><th>Product</th><th>SKU</th><th>Batch</th><th>Location</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">Value</th><th>Expiry</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <tr>
            <td class="fw-semibold"><?= e((string) $row['product_name']) ?></td>
            <td><?= e((string) ($row['sku'] ?? '-')) ?></td>
            <td><?= e((string) $row['batch_no']) ?></td>
            <td><?= e((string) $row['location']) ?></td>
            <td class="text-end"><?= e(number_format((float) $row['quantity'], 4)) ?> <?= e((string) ($row['unit_symbol'] ?? '')) ?></td>
            <td class="text-end">₹<?= e(number_format((float) $row['purchase_price'], 2)) ?></td>
            <td class="text-end">₹<?= e(number_format((float) $row['quantity'] * (float) $row['purchase_price'], 2)) ?></td>
            <td><?= e((string) ($row['expiry_date'] ?? '-')) ?></td>
            <td><?= status_badge((string) $row['status']) ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if ($rows === []): ?><tr><td colspan="9" class="text-muted">No stock batches at this branch.</td></tr><?php endif; ?>
    </tbody>
</table></div></div>
