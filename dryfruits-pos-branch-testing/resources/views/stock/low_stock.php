<?php include __DIR__ . '/_tabs.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Low Stock Alerts</h4>
        <div class="text-muted small">Products at or below their minimum stock level, including products with no stock.</div>
    </div>
    <a href="<?= e(url('stock')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Stock Summary
    </a>
</div>

<?php if ($rows === []): ?>
    <div class="alert alert-success"><i class="fa-solid fa-circle-check me-2"></i>No low-stock alerts at this time.</div>
<?php else: ?>
<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Product</th>
                <th>Category</th>
                <th class="text-end">In stock</th>
                <th class="text-end">Minimum</th>
                <th class="text-end">Shortfall</th>
                <th class="text-end">Retail price</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <?php $shortfall = max(0, (float) $row['min_stock'] - (float) $row['stock_qty']); ?>
                <tr>
                    <td><strong><?= e($row['name']) ?></strong><div class="text-muted small"><?= e($row['sku'] ?: 'No SKU') ?></div></td>
                    <td><?= e($row['category_name'] ?: '-') ?></td>
                    <td class="text-end text-danger fw-bold"><?= e(number_format((float) $row['stock_qty'], 2)) ?> <?= e($row['unit_symbol']) ?></td>
                    <td class="text-end"><?= e(number_format((float) $row['min_stock'], 2)) ?></td>
                    <td class="text-end"><?= e(number_format($shortfall, 2)) ?></td>
                    <td class="text-end"><?= e(money((float) $row['retail_price'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
