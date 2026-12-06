<?php include __DIR__ . '/_tabs.php'; ?>
<?php $canEdit = $canEdit ?? false; $canDelete = $canDelete ?? false; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Stock Wastage</h4>
        <div class="text-muted small">Spoilage, damage and loss recorded in the counted unit and posted as base-stock reductions.</div>
    </div>
    <a href="<?= e(url('stock/wastage/create')) ?>" class="btn btn-sm btn-primary">
        <i class="fa-solid fa-triangle-exclamation me-1"></i>Record Wastage
    </a>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Wastage no</th>
                <th>Date</th>
                <th>Product</th>
                <th>Batch</th>
                <th class="text-end">Counted</th>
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
                    <td>
                        <?= e($row['batch_no'] ?: '-') ?>
                        <?php if ($row['batch_location']): ?>
                            <div class="text-muted small"><?= e($row['batch_location']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?= e(number_format((float) $row['quantity'], 2)) ?>
                        <?= e($row['selected_unit_symbol'] ?: $row['selected_unit_name']) ?>
                    </td>
                    <td class="text-end">
                        <?= e(number_format((float) $row['base_quantity'], 4)) ?>
                        <div class="text-muted small">factor <?= e(number_format((float) $row['conversion_factor'], 4)) ?></div>
                    </td>
                    <td><?= e($row['reason']) ?></td>
                    <td><?= e($row['user_name'] ?: 'System') ?></td>
                    <td class="text-end">
                        <?php if ($canEdit): ?>
                            <a href="<?= e(url('stock/wastage/' . (int) $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary" title="Edit wastage">
                                <i class="fa-solid fa-pen"></i>
                            </a>
                        <?php endif; ?>
                        <?php if ($canDelete): ?>
                            <form method="post" action="<?= e(url('stock/wastage/' . (int) $row['id'] . '/delete')) ?>" class="d-inline" data-confirm="Cancel wastage &quot;<?= e($row['adjustment_no']) ?>&quot;? Stock will be restored and the record hidden from normal screens.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="reason" value="Cancelled from wastage list">
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Cancel wastage">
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
