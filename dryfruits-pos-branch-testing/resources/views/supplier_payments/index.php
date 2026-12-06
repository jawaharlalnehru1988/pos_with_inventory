<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Supplier Payments</h4>
        <div class="text-muted small">Payments made against received purchase bills.</div>
    </div>
    <?php if ($canCreate): ?>
        <a href="<?= e(url('supplier-payments/create')) ?>" class="btn btn-primary btn-sm">
            <i class="fa-solid fa-plus me-1"></i>Record Payment
        </a>
    <?php endif; ?>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Date</th>
                <th>Purchase</th>
                <th>Supplier</th>
                <th>Method</th>
                <th>Reference</th>
                <th class="text-end">Amount</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><?= e(date('d M Y', strtotime((string) $row['payment_date']))) ?></td>
                    <td class="fw-semibold">
                        <a href="<?= e(url('purchases/' . (int) $row['purchase_id'])) ?>"><?= e($row['purchase_no']) ?></a>
                    </td>
                    <td><?= e(!empty($row['supplier_name']) ? $row['supplier_name'] : 'Walk-in Supplier') ?></td>
                    <td><?= e(ucfirst((string) $row['payment_method'])) ?></td>
                    <td><?= e($row['reference_no'] ?: '-') ?></td>
                    <td class="text-end fw-semibold"><?= e(money((float) $row['amount'])) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">No supplier payments found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
