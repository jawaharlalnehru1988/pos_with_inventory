<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Suppliers</h4>
        <div class="text-muted small">Sources for purchases and supplier outstanding balances.</div>
    </div>
    <a href="<?= e(url('suppliers/create')) ?>" class="btn btn-sm btn-primary">
        <i class="fa-solid fa-plus me-1"></i>New Supplier
    </a>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Name</th>
                <th>Phone</th>
                <th>Email</th>
                <th>GSTIN</th>
                <th class="text-end">Balance</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><strong><?= e($row['name']) ?></strong></td>
                    <td><?= e($row['phone'] ?? '-') ?></td>
                    <td><?= e($row['email'] ?? '-') ?></td>
                    <td><?= e($row['gstin'] ?? '-') ?></td>
                    <td class="text-end <?= (float) $row['balance'] > 0 ? 'text-danger fw-bold' : '' ?>"><?= e(money((float) $row['balance'])) ?></td>
                    <td><?= status_badge($row['status']) ?></td>
                    <td class="text-end">
                        <a href="<?= e(url('suppliers/' . $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary">
                            <i class="fa-solid fa-pen"></i>
                        </a>
                        <form method="post" action="<?= e(url('suppliers/' . $row['id'] . '/delete')) ?>" class="d-inline" data-confirm="Archive supplier &quot;<?= e($row['name']) ?>&quot;?">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-sm btn-outline-secondary" title="Archive">
                                <i class="fa-solid fa-box-archive"></i>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
