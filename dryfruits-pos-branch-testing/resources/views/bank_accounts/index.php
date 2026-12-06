<div class="d-flex justify-content-between align-items-center mb-3">
    <div><h4 class="mb-0">Bank Accounts</h4><div class="text-muted small">Bank account master records linked to operational accounts for purchases, expenses and withdrawals.</div></div>
    <?php if ($canCreate): ?><a href="<?= e(url('bank-accounts/create')) ?>" class="btn btn-sm btn-primary"><i class="fa-solid fa-plus me-1"></i>New Bank Account</a><?php endif; ?>
</div>
<div class="card panel"><div class="table-responsive"><table class="table datatable align-middle mb-0">
<thead><tr><th>Account</th><th>Bank</th><th>Number</th><th>Linked Cash Account</th><th class="text-end">Current</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
<tbody><?php foreach ($rows as $row): ?>
    <?php $id = (int) $row['id']; $linkedAccountId = (int) ($row['cash_account_id'] ?? 0); ?>
    <tr>
    <td><strong><?= e($row['account_name']) ?></strong></td><td><?= e($row['bank_name']) ?></td><td><?= e($row['account_number']) ?></td><td><?= e($row['cash_account_name'] ?? '-') ?></td>
    <td class="text-end"><?= e(money((float) ($row['effective_balance'] ?? $row['current_balance']))) ?></td><td><?= status_badge((int)$row['is_active']) ?></td>
    <td class="text-end">
        <?php if ($canCreate): ?>
            <?php if ($linkedAccountId > 0): ?>
                <a href="<?= e(url('bank-accounts/' . $id . '/withdraw')) ?>" class="btn btn-sm btn-outline-warning" title="Withdraw to cash"><i class="fa-solid fa-arrow-right-arrow-left me-1"></i>Withdraw to Cash</a>
                <?php if (!empty($canExpense)): ?><a href="<?= e(url('expenses/create?account_id=' . $linkedAccountId)) ?>" class="btn btn-sm btn-outline-secondary" title="Record expense from this bank account"><i class="fa-solid fa-file-invoice-dollar me-1"></i>Expense</a><?php endif; ?>
                <?php if (!empty($canPay)): ?><a href="<?= e(url('supplier-payments/create?account_id=' . $linkedAccountId)) ?>" class="btn btn-sm btn-outline-info" title="Pay a purchase from this bank account"><i class="fa-solid fa-hand-h-dollar me-1"></i>Pay Purchase</a><?php endif; ?>
            <?php else: ?>
                <span class="text-muted small">Link an operational account to enable actions</span>
            <?php endif; ?>
            <a href="<?= e(url('bank-accounts/' . $id . '/edit')) ?>" class="btn btn-sm btn-outline-primary" title="Edit bank account"><i class="fa-solid fa-pen"></i></a>
            <form method="post" action="<?= e(url('bank-accounts/' . $id . '/delete')) ?>" class="d-inline" data-confirm="Delete bank account?"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" title="Delete bank account"><i class="fa-solid fa-trash"></i></button></form>
        <?php endif; ?>
    </td>
    </tr>
<?php endforeach; ?></tbody></table></div></div>
