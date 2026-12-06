<?php $id = (int) ($location['id'] ?? 0); ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div><h4 class="mb-0"><?= e((string) $location['name']) ?> Accounts</h4>
        <div class="text-muted small">Cash/bank accounts tagged with this branch and branch-tagged transactions.</div></div>
    <a href="<?= e(url('branches/' . $id)) ?>" class="btn btn-sm btn-outline-secondary">Back to overview</a>
</div>

<div class="row g-3 mb-3">
    <?php foreach ([
        ['Sales', '₹' . number_format((float) $summary['sales_total'], 2)],
        ['Purchases', '₹' . number_format((float) $summary['purchase_total'], 2)],
        ['Receivable', '₹' . number_format((float) $summary['receivable'], 2)],
        ['Payable', '₹' . number_format((float) $summary['payable'], 2)],
    ] as $card): ?>
        <div class="col-md-3"><div class="card panel"><div class="panel-body">
            <div class="text-muted small"><?= e($card[0]) ?></div><div class="fs-6 fw-semibold"><?= e($card[1]) ?></div>
        </div></div></div>
    <?php endforeach; ?>
</div>

<div class="card panel mb-3">
    <div class="panel-head"><h6 class="mb-0">Cash and bank accounts</h6></div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>Source</th><th>Account</th><th>Bank</th><th>Branch tag</th><th class="text-end">Opening</th><th class="text-end">Current</th></tr></thead>
        <tbody>
        <?php foreach ($accounts as $row): ?>
            <tr>
                <td><?= e(ucfirst((string) $row['source'])) ?></td>
                <td><?= e((string) ($row['account_name'] ?? '-')) ?></td>
                <td><?= e((string) ($row['bank_name'] ?? '-')) ?></td>
                <td><?= e((string) ($row['branch'] ?? '-')) ?></td>
                <td class="text-end">₹<?= e(number_format((float) $row['opening_balance'], 2)) ?></td>
                <td class="text-end">₹<?= e(number_format((float) $row['current_balance'], 2)) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($accounts === []): ?><tr><td colspan="6" class="text-muted">No cash or bank account is tagged with this branch name yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>

<div class="card panel">
    <div class="panel-head"><h6 class="mb-0">Branch transactions</h6></div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>Date</th><th>Type</th><th>Number</th><th>Party / description</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($transactions as $row): ?>
            <tr><td><?= e((string) $row['txn_date']) ?></td><td><?= e((string) $row['type']) ?></td>
                <td><?= e((string) $row['number']) ?></td><td><?= e((string) $row['party']) ?></td>
                <td class="text-end">₹<?= e(number_format((float) $row['amount'], 2)) ?></td><td><?= e((string) $row['status']) ?></td></tr>
        <?php endforeach; ?>
        <?php if ($transactions === []): ?><tr><td colspan="6" class="text-muted">No transactions recorded for this branch yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
