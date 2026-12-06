<?php
$id = (int) ($location['id'] ?? 0);
$name = (string) ($location['name'] ?? 'Branch');
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0"><?= e($name) ?> Overview</h4>
        <div class="text-muted small">
            <?= e(ucfirst((string) ($location['type'] ?? 'branch'))) ?>
            &middot; Code <?= e((string) ($location['code'] ?? '-')) ?>
            <?php if (!empty($location['phone'])): ?>&middot; <?= e((string) $location['phone']) ?><?php endif; ?>
        </div>
    </div>
    <a href="<?= e(url('branches')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Branches</a>
</div>

<?php if (!empty($support)): ?>
<div class="alert alert-warning small"><i class="fa-solid fa-headset me-1"></i>
    <?= e((string) $support['hub_user_name']) ?> is currently operating this branch remotely since <?= e((string) $support['started_at']) ?>.
</div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <?php foreach ([
        ['Stock value', '₹' . number_format((float) $summary['stock_value'], 2), 'primary'],
        ['Active batches', (string) $summary['stock_batches'], 'secondary'],
        ['Sales', '₹' . number_format((float) $summary['sales_total'], 2), 'success'],
        ['Purchases', '₹' . number_format((float) $summary['purchase_total'], 2), 'info'],
        ['Receivable', '₹' . number_format((float) $summary['receivable'], 2), 'warning'],
        ['Payable', '₹' . number_format((float) $summary['payable'], 2), 'danger'],
    ] as $card): ?>
        <div class="col-md-4"><div class="card panel"><div class="panel-body">
            <div class="text-muted small"><?= e($card[0]) ?></div>
            <div class="fs-5 fw-semibold"><?= e($card[1]) ?></div>
        </div></div></div>
    <?php endforeach; ?>
</div>

<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="<?= e(url('branches/' . $id . '/stock')) ?>" class="btn btn-sm btn-outline-primary">Review stock</a>
    <a href="<?= e(url('branches/' . $id . '/accounts')) ?>" class="btn btn-sm btn-outline-info">Review accounts</a>
    <a href="<?= e(url('branches/' . $id . '/users')) ?>" class="btn btn-sm btn-outline-dark">Branch users</a>
    <a href="<?= e(url('branches/transfers')) ?>" class="btn btn-sm btn-outline-success">Stock transfers</a>
</div>

<div class="card panel mb-3">
    <div class="panel-head"><h6 class="mb-0">Recent transactions</h6></div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>Date</th><th>Type</th><th>Number</th><th>Party / description</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($transactions as $row): ?>
            <tr>
                <td><?= e((string) $row['txn_date']) ?></td>
                <td><?= e((string) $row['type']) ?></td>
                <td><?= e((string) $row['number']) ?></td>
                <td><?= e((string) $row['party']) ?></td>
                <td class="text-end">₹<?= e(number_format((float) $row['amount'], 2)) ?></td>
                <td><?= e((string) $row['status']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($transactions === []): ?><tr><td colspan="6" class="text-muted">No transactions recorded for this branch yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>

<div class="card panel">
    <div class="panel-head"><h6 class="mb-0">Recent branch transfers</h6></div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>No.</th><th>From</th><th>To</th><th>Date</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach (array_slice($transfers, 0, 10) as $row): ?>
            <tr>
                <td><?= e((string) $row['transfer_no']) ?></td>
                <td><?= e((string) $row['from_location']) ?></td>
                <td><?= e((string) $row['to_location']) ?></td>
                <td><?= e((string) $row['transfer_date']) ?></td>
                <td><?= status_badge((string) $row['status']) ?></td>
                <td><a href="<?= e(url('branches/transfers/' . (int) $row['id'])) ?>" class="btn btn-sm btn-outline-secondary">View</a></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($transfers === []): ?><tr><td colspan="6" class="text-muted">No branch transfers yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
