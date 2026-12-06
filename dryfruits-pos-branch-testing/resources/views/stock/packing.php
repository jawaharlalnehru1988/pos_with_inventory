<?php include __DIR__ . '/_tabs.php'; ?>
<?php $canEdit = $canEdit ?? false; $canDelete = $canDelete ?? false; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Stock Packing</h4>
        <div class="text-muted small">Convert bulk stock into sellable packs. Packed stock is consumed by POS before bulk stock for the same unit.</div>
    </div>
    <a href="<?= e(url('stock/packing/create')) ?>" class="btn btn-sm btn-primary">
        <i class="fa-solid fa-boxes-packing me-1"></i>New Packing
    </a>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Packing no</th>
                <th>Date</th>
                <th>From</th>
                <th class="text-center">Lines</th>
                <th class="text-end">Packs</th>
                <th class="text-end">Base stock</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><strong><?= e($row['transfer_no']) ?></strong></td>
                    <td><?= e($row['transfer_date']) ?></td>
                    <td><?= e($row['from_location']) ?> &rarr; Packed Stock</td>
                    <td class="text-center"><?= (int) $row['item_count'] ?></td>
                    <td class="text-end"><?= e(number_format((float) $row['total_quantity'], 2)) ?></td>
                    <td class="text-end"><?= e(number_format((float) $row['total_base_quantity'], 4)) ?></td>
                    <td><?= status_badge($row['status']) ?></td>
                    <td class="text-end">
                        <a href="<?= e(url('stock/packing/' . (int) $row['id'])) ?>" class="btn btn-sm btn-outline-primary" title="View packing">
                            <i class="fa-solid fa-eye"></i>
                        </a>
                        <?php if ($canEdit): ?>
                            <a href="<?= e(url('stock/packing/' . (int) $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-secondary" title="Edit packing">
                                <i class="fa-solid fa-pen"></i>
                            </a>
                        <?php endif; ?>
                        <?php if ($canDelete): ?>
                            <form method="post" action="<?= e(url('stock/packing/' . (int) $row['id'] . '/delete')) ?>" class="d-inline" data-confirm="Cancel packing &quot;<?= e($row['transfer_no']) ?>&quot;? Packed stock will be reversed and bulk stock restored.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="reason" value="Cancelled from packing list">
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Cancel packing">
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
