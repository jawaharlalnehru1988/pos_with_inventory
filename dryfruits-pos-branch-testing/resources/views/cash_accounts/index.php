<div class="d-flex justify-content-between align-items-center mb-3">
    <div><h4 class="mb-0">Cash / Bank Accounts</h4><div class="text-muted small">Operational money accounts used by sales, purchases, expenses and income.</div></div>
    <?php if ($canCreate): ?><a href="<?= e(url('cash-accounts/create')) ?>" class="btn btn-sm btn-primary"><i class="fa-solid fa-plus me-1"></i>New Account</a><?php endif; ?>
</div>
<div class="card panel"><div class="table-responsive"><table class="table datatable align-middle mb-0">
<thead><tr><th>Name</th><th>Type</th><th>Bank</th><th class="text-end">Opening</th><th class="text-end">Current</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
<tbody><?php foreach ($rows as $row): ?>
    <?php $id = (int) $row['id']; $type = (string) $row['account_type']; ?>
    <tr>
    <td class="fw-semibold"><?= e($row['name']) ?></td><td><?= e(ucfirst($type)) ?></td><td><?= e($row['bank_name'] ?? '-') ?></td>
    <td class="text-end"><?= e(money((float)$row['opening_balance'])) ?></td><td class="text-end fw-semibold"><?= e(money((float)$row['current_balance'])) ?></td>
    <td><?= status_badge((int)$row['is_active']) ?></td>
    <td class="text-end">
        <?php if ($canCreate && $type === 'cash'): ?><a href="<?= e(url('cash-accounts/' . $id . '/deposit')) ?>" class="btn btn-sm btn-outline-success" title="Deposit to bank"><i class="fa-solid fa-arrow-right-arrow-left me-1"></i>Deposit to Bank</a><?php endif; ?>
        <?php if ($canCreate && $type === 'bank'): ?><a href="<?= e(url('cash-accounts/' . $id . '/withdraw')) ?>" class="btn btn-sm btn-outline-warning" title="Withdraw to cash"><i class="fa-solid fa-arrow-right-arrow-left me-1"></i>Withdraw to Cash</a><?php endif; ?>
        <?php if (!empty($canExpense)): ?><a href="<?= e(url('expenses/create?account_id=' . $id)) ?>" class="btn btn-sm btn-outline-secondary" title="Record expense from this account"><i class="fa-solid fa-file-invoice-dollar me-1"></i>Expense</a><?php endif; ?>
        <?php if (!empty($canPay)): ?><a href="<?= e(url('supplier-payments/create?account_id=' . $id)) ?>" class="btn btn-sm btn-outline-info" title="Pay a purchase from this account"><i class="fa-solid fa-hand-h-dollar me-1"></i>Pay Purchase</a><?php endif; ?>
        <?php if ($canCreate): ?><a href="<?= e(url('cash-accounts/' . $id . '/edit')) ?>" class="btn btn-sm btn-outline-primary" title="Edit account"><i class="fa-solid fa-pen"></i></a><?php endif; ?>
    </td>
    </tr>
<?php endforeach; ?></tbody></table></div></div>
