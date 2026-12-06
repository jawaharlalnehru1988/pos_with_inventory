<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Quotations</h4>
        <div class="text-muted small">Prepare quotation estimates and convert accepted ones into sales.</div>
    </div>
    <?php if ($canCreate): ?>
        <a href="<?= e(url('quotations/create')) ?>" class="btn btn-primary btn-sm">
            <i class="fa-solid fa-plus me-1"></i>New Quotation
        </a>
    <?php endif; ?>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Quotation</th>
                <th>Date</th>
                <th>Expiry</th>
                <th>Customer</th>
                <th class="text-end">Total</th>
                <th>Status</th>
                <th>Converted invoice</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td class="fw-semibold"><?= e($row['quotation_no']) ?></td>
                    <td><?= e(date('d M Y', strtotime((string) $row['quotation_date']))) ?></td>
                    <td><?= $row['expiry_date'] ? e(date('d M Y', strtotime((string) $row['expiry_date']))) : '-' ?></td>
                    <td><?= e(!empty($row['customer_name']) ? $row['customer_name'] : 'Cash Sales') ?></td>
                    <td class="text-end"><?= e(money((float) $row['total'])) ?></td>
                    <td><?= status_badge((string) $row['status']) ?></td>
                    <td><?= e($row['sale_invoice_no'] ?? '-') ?></td>
                    <td class="text-end">
                        <a href="<?= e(url('quotations/' . (int) $row['id'])) ?>" class="btn btn-sm btn-outline-primary" title="View">
                            <i class="fa-solid fa-eye"></i>
                        </a>
                        <?php if ($canEdit && in_array($row['status'], ['draft', 'sent'], true)): ?>
                            <a href="<?= e(url('quotations/' . (int) $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-secondary" title="Edit">
                                <i class="fa-solid fa-pen"></i>
                            </a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">No quotations found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
