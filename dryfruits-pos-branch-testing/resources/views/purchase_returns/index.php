<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Purchase Returns</h4>
        <div class="text-muted small">Return goods to suppliers. Stock and supplier balances are updated automatically.</div>
    </div>
    <?php if ($canCreate): ?>
        <a href="<?= e(url('purchase-returns/create')) ?>" class="btn btn-primary btn-sm">
            <i class="fa-solid fa-plus me-1"></i>New Purchase Return
        </a>
    <?php endif; ?>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Return</th>
                <th>Date</th>
                <th>Purchase</th>
                <th>Supplier</th>
                <th>Reason</th>
                <th class="text-end">Total</th>
                <th class="text-end">Refund</th>
                <th>Status</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td class="fw-semibold"><?= e($row['return_no']) ?></td>
                    <td><?= e(date('d M Y', strtotime((string) $row['return_date']))) ?></td>
                    <td><?= e($row['purchase_no']) ?></td>
                    <td><?= e(!empty($row['supplier_name']) ? $row['supplier_name'] : '-') ?></td>
                    <td><?= e($row['reason'] ?: '-') ?></td>
                    <td class="text-end"><?= e(money((float) $row['total'])) ?></td>
                    <td class="text-end"><?= e(money((float) $row['refund_amount'])) ?></td>
                    <td><?= status_badge((string) $row['status']) ?></td>
                    <td class="text-end">
                        <a href="<?= e(url('purchase-returns/' . (int) $row['id'])) ?>" class="btn btn-sm btn-outline-primary" title="View">
                            <i class="fa-solid fa-eye"></i>
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?>
                <tr><td colspan="9" class="text-center text-muted py-4">No purchase returns found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
