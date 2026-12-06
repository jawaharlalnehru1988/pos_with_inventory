<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Hold Bills</h4>
        <div class="text-muted small">Bills saved without posting stock or payments. Resume to complete, or discard to remove.</div>
    </div>
    <a href="<?= e(url('pos')) ?>" class="btn btn-primary btn-sm">
        <i class="fa-solid fa-plus me-1"></i>New Sale
    </a>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Invoice</th>
                <th>Held at</th>
                <th>Customer</th>
                <th>Type</th>
                <th class="text-end">Total</th>
                <th>User</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td class="fw-semibold"><?= e($row['invoice_no']) ?></td>
                    <td><?= e(date('d M Y, h:i A', strtotime((string) $row['sale_date']))) ?></td>
                    <td>
                        <div><?= e(!empty($row['customer_name']) ? $row['customer_name'] : 'Cash Sales') ?></div>
                        <?php if (!empty($row['customer_phone'])): ?>
                            <div class="small text-muted"><?= e($row['customer_phone']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge bg-light text-dark border"><?= e(ucfirst((string) $row['sale_type'])) ?></span></td>
                    <td class="text-end"><?= e(money((float) $row['total'])) ?></td>
                    <td><?= e($row['user_name'] ?? '-') ?></td>
                    <td class="text-end">
                        <a href="<?= e(url('pos/' . (int) $row['id'] . '/resume')) ?>" class="btn btn-sm btn-outline-primary" title="Resume">
                            <i class="fa-solid fa-play me-1"></i>Resume
                        </a>
                        <form method="post" action="<?= e(url('pos/' . (int) $row['id'] . '/delete-hold')) ?>" class="d-inline" data-confirm="Discard this held bill? This cannot be undone.">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Discard">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">No held bills.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
