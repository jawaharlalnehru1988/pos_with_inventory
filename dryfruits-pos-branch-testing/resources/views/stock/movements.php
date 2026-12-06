<?php include __DIR__ . '/_tabs.php'; ?>
<?php $canEdit = $canEdit ?? false; $canDelete = $canDelete ?? false; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Stock Movements</h4>
        <div class="text-muted small">Signed stock ledger. Positive quantities are inward, negative quantities are outward.</div>
    </div>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Date</th>
                <th>Product</th>
                <th>Batch</th>
                <th>Type</th>
                <th class="text-end">Quantity</th>
                <th class="text-end">Balance after</th>
                <th class="text-end">Unit cost</th>
                <th>Reference</th>
                <th>Notes</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <?php $inward = (float) $row['quantity'] > 0; ?>
                <tr>
                    <td><?= e($row['movement_date']) ?></td>
                    <td><strong><?= e($row['product_name']) ?></strong><div class="text-muted small"><?= e($row['sku'] ?: 'No SKU') ?></div></td>
                    <td><?= e($row['batch_no'] ?: '-') ?></td>
                    <td><?= e(str_replace('_', ' ', $row['movement_type'])) ?></td>
                    <td class="text-end fw-bold <?= $inward ? 'text-success' : 'text-danger' ?>"><?= $inward ? '+' : '' ?><?= e(number_format((float) $row['quantity'], 2)) ?></td>
                    <td class="text-end"><?= e(number_format((float) $row['balance_after'], 2)) ?></td>
                    <td class="text-end"><?= e(money((float) $row['unit_cost'])) ?></td>
                    <td><?= $row['reference_type'] ? e($row['reference_type'] . ' #' . $row['reference_id']) : '-' ?></td>
                    <td><?= e($row['notes'] ?: '-') ?></td>
                    <td class="text-end">
                        <?php if ($canEdit): ?>
                            <a href="<?= e(url('stock/movements/' . (int) $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary" title="Edit movement">
                                <i class="fa-solid fa-pen"></i>
                            </a>
                        <?php endif; ?>
                        <?php if ($canDelete): ?>
                            <form method="post" action="<?= e(url('stock/movements/' . (int) $row['id'] . '/delete')) ?>" class="d-inline" data-confirm="Cancel movement #<?= (int) $row['id'] ?>? Its stock effect will be reversed and the original row retained for audit.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="reason" value="Cancelled from movement list">
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Cancel movement">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
