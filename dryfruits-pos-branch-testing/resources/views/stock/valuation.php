<?php include __DIR__ . '/_tabs.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Stock Valuation</h4>
        <div class="text-muted small">Valued at actual batch purchase rates, not selling prices.</div>
    </div>
</div>

<div class="card panel mb-3">
    <div class="panel-body d-flex justify-content-between align-items-center">
        <div>
            <div class="text-muted small">Total stock value</div>
            <div class="fs-3 fw-bold text-success"><?= e(money($total)) ?></div>
        </div>
        <i class="fa-solid fa-coins fa-2x text-warning"></i>
    </div>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Product</th>
                <th>Category</th>
                <th class="text-end">Quantity</th>
                <th class="text-end">Average cost</th>
                <th class="text-end">Stock value</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><strong><?= e($row['name']) ?></strong><div class="text-muted small"><?= e($row['sku'] ?: 'No SKU') ?></div></td>
                    <td><?= e($row['category_name'] ?: '-') ?></td>
                    <td class="text-end"><?= e(number_format((float) $row['stock_qty'], 2)) ?> <?= e($row['unit_symbol']) ?></td>
                    <td class="text-end"><?= e(money((float) $row['avg_cost'])) ?></td>
                    <td class="text-end fw-bold"><?= e(money((float) $row['stock_value'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
