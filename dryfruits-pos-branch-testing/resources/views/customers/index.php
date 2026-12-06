<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Customers</h4>
        <div class="text-muted small">Retail, wholesale and credit customers with negotiated rates.</div>
    </div>
    <a href="<?= e(url('customers/create')) ?>" class="btn btn-sm btn-primary">
        <i class="fa-solid fa-plus me-1"></i>New Customer
    </a>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Name</th>
                <th>Phone</th>
                <th>Type</th>
                <th class="text-end">Credit limit</th>
                <th class="text-end">Balance</th>
                <th class="text-end">Reward points</th>
                <th>Rates</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td>
                        <strong><?= e($row['name']) ?></strong>
                        <?php if ($row['gstin']): ?><div class="text-muted small">GSTIN: <?= e($row['gstin']) ?></div><?php endif; ?>
                    </td>
                    <td><?= e($row['phone'] ?? '-') ?></td>
                    <td><span class="badge bg-light text-dark border"><?= e(ucfirst((string) $row['customer_type'])) ?></span></td>
                    <td class="text-end"><?= e(money((float) $row['credit_limit'])) ?></td>
                    <td class="text-end <?= (float) $row['balance'] > 0 ? 'text-danger fw-bold' : '' ?>"><?= e(money((float) $row['balance'])) ?></td>
                    <td class="text-end"><?= (int) ($row['reward_points'] ?? 0) ?></td>
                    <td><?= (int) $row['price_count'] ?> product rate<?= (int) $row['price_count'] === 1 ? '' : 's' ?></td>
                    <td><?= status_badge($row['status']) ?></td>
                    <td class="text-end">
                        <a href="<?= e(url('customers/' . $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary" title="Edit and manage rates">
                            <i class="fa-solid fa-pen"></i>
                        </a>
                        <form method="post" action="<?= e(url('customers/' . $row['id'] . '/delete')) ?>" class="d-inline" data-confirm="Archive customer &quot;<?= e($row['name']) ?>&quot;?">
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
