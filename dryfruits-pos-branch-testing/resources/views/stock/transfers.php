<?php include __DIR__ . '/_tabs.php'; ?>
<?php $canEdit = $canEdit ?? false; $canDelete = $canDelete ?? false; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Stock Transfers</h4>
        <div class="text-muted small">Move batch quantities between locations with paired inward and outward movements.</div>
    </div>
    <a href="<?= e(url('stock/transfers/create')) ?>" class="btn btn-sm btn-primary">
        <i class="fa-solid fa-arrow-right-arrow-left me-1"></i>New Transfer
    </a>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Transfer no</th>
                <th>Date</th>
                <th>From</th>
                <th>To</th>
                <th class="text-center">Items</th>
                <th class="text-end">Quantity</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><strong><?= e($row['transfer_no']) ?></strong></td>
                    <td><?= e($row['transfer_date']) ?></td>
                    <td><?= e($row['from_location']) ?></td>
                    <td><?= e($row['to_location']) ?></td>
                    <td class="text-center"><?= (int) $row['item_count'] ?></td>
                    <td class="text-end"><?= e(number_format((float) $row['total_quantity'], 2)) ?></td>
                    <td><?= status_badge($row['status']) ?></td>
                    <td class="text-end">
                        <a href="<?= e(url('stock/transfers/' . $row['id'])) ?>" class="btn btn-sm btn-outline-primary" title="View transfer">
                            <i class="fa-solid fa-eye"></i>
                        </a>
                        <?php if ($canEdit): ?>
                            <a href="<?= e(url('stock/transfers/' . (int) $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-secondary" title="Edit transfer">
                                <i class="fa-solid fa-pen"></i>
                            </a>
                        <?php endif; ?>
                        <?php if ($canDelete): ?>
                            <form method="post" action="<?= e(url('stock/transfers/' . (int) $row['id'] . '/delete')) ?>" class="d-inline" data-confirm="Cancel transfer &quot;<?= e($row['transfer_no']) ?>&quot;? Source and destination stock will be restored and the record hidden from normal screens.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="reason" value="Cancelled from transfer list">
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Cancel transfer">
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
