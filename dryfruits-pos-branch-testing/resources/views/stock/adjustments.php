<?php include __DIR__ . '/_tabs.php'; ?>
<?php $canEdit = $canEdit ?? false; $canDelete = $canDelete ?? false; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Stock Adjustments</h4>
        <div class="text-muted small">Audited quantity corrections posted to batches and stock movements.</div>
    </div>
    <a href="<?= e(url('stock/adjustments/create')) ?>" class="btn btn-sm btn-primary">
        <i class="fa-solid fa-plus me-1"></i>New Adjustment
    </a>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Adjustment no</th>
                <th>Date</th>
                <th>Product</th>
                <th>Batch</th>
                <th>Type</th>
                <th class="text-end">Quantity</th>
                <th class="text-end">Base stock</th>
                <th>Reason</th>
                <th>User</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><strong><?= e($row['adjustment_no']) ?></strong></td>
                    <td><?= e($row['adjustment_date']) ?></td>
                    <td><?= e($row['product_name']) ?></td>
                    <td><?= e($row['batch_no'] ?: '-') ?></td>
                    <td><span class="badge bg-<?= $row['adjustment_type'] === 'add' ? 'success' : 'danger' ?>"><?= $row['adjustment_type'] === 'add' ? 'Add' : 'Deduct' ?></span></td>
                    <td class="text-end"><?= e(number_format((float) $row['quantity'], 2)) ?></td>
                    <td class="text-end"><?= e(number_format((float) $row['base_quantity'], 4)) ?></td>
                    <td><?= e($row['reason']) ?></td>
                    <td><?= e($row['user_name'] ?: 'System') ?></td>
                    <td class="text-end">
                        <?php if ($canEdit): ?>
                            <a href="<?= e(url('stock/adjustments/' . (int) $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary" title="Edit adjustment">
                                <i class="fa-solid fa-pen"></i>
                            </a>
                        <?php endif; ?>
                        <?php if ($canDelete): ?>
                            <form method="post" action="<?= e(url('stock/adjustments/' . (int) $row['id'] . '/delete')) ?>" class="d-inline" data-confirm="Cancel adjustment &quot;<?= e($row['adjustment_no']) ?>&quot;? Its stock effect will be reversed and the record hidden from normal screens.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="reason" value="Cancelled from adjustment list">
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Cancel adjustment">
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
