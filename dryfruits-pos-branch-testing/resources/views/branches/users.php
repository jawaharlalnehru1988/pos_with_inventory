<?php $id = (int) ($location['id'] ?? 0); ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div><h4 class="mb-0"><?= e((string) $location['name']) ?> Users</h4>
        <div class="text-muted small">Login accounts assigned to this branch.</div></div>
    <div class="d-flex gap-2">
        <?php if (!empty($canManage)): ?><a href="<?= e(url('users/create')) ?>" class="btn btn-sm btn-primary">New branch user</a><?php endif; ?>
        <a href="<?= e(url('branches/' . $id)) ?>" class="btn btn-sm btn-outline-secondary">Back</a>
    </div>
</div>
<div class="card panel"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Responsibility</th><th>Status</th><th>Last login</th></tr></thead>
    <tbody>
    <?php
    $responsibilities = [
        'Branch Admin' => 'Branch staff, billing, stock receipt and review',
        'Branch Billing' => 'POS billing, printing and customer payments',
        'Branch Inventory' => 'Products, stock, batches and purchase entry',
        'Branch Accountant' => 'Branch accounts, ledgers, expenses and reports',
    ];
    ?>
    <?php foreach ($rows as $row): ?>
        <tr>
            <td class="fw-semibold"><?= e((string) $row['name']) ?></td>
            <td><?= e((string) $row['username']) ?></td>
            <td><?= e((string) $row['role_name']) ?></td>
            <td class="text-muted small"><?= e($responsibilities[(string) $row['role_name']] ?? 'Configured role permissions') ?></td>
            <td><?= status_badge((int) $row['status']) ?></td>
            <td><?= e((string) ($row['last_login_at'] ?? 'Never')) ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if ($rows === []): ?><tr><td colspan="6" class="text-muted">No users are assigned to this branch.</td></tr><?php endif; ?>
    </tbody>
</table></div></div>
