<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Credit Notes</h4>
        <div class="text-muted small">Customer credit notes reduce the customer's outstanding balance when issued.</div>
    </div>
    <?php if ($canCreate): ?>
        <a href="<?= e(url('credit-notes/create')) ?>" class="btn btn-primary btn-sm">
            <i class="fa-solid fa-plus me-1"></i>New Credit Note
        </a>
    <?php endif; ?>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Credit note</th>
                <th>Date</th>
                <th>Customer</th>
                <th>Invoice</th>
                <th>Reason</th>
                <th class="text-end">Amount</th>
                <th>Status</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td class="fw-semibold"><?= e($row['note_no']) ?></td>
                    <td><?= e(date('d M Y', strtotime((string) $row['note_date']))) ?></td>
                    <td><?= e(!empty($row['customer_name']) ? $row['customer_name'] : '-') ?></td>
                    <td><?= e($row['invoice_no'] ?: '-') ?></td>
                    <td><?= e($row['reason'] ?: '-') ?></td>
                    <td class="text-end fw-semibold"><?= e(money((float) $row['amount'])) ?></td>
                    <td><?= status_badge((string) $row['status']) ?></td>
                    <td class="text-end">
                        <a href="<?= e(url('credit-notes/' . (int) $row['id'])) ?>" class="btn btn-sm btn-outline-primary" title="View">
                            <i class="fa-solid fa-eye"></i>
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">No credit notes found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
