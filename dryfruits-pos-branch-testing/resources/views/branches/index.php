<?php include __DIR__ . '/../partials/errors.php'; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Branch Operations</h4>
        <div class="text-muted small">
            Head office hub, branch stock, accounts, staff and audited remote support.
        </div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('branches/transfers')) ?>" class="btn btn-sm btn-primary"><i class="fa-solid fa-truck-arrow-right me-1"></i>Stock Transfers</a>
        <?php if (!empty($isHub) && !empty($canEditLocations)): ?>
            <a href="<?= e(url('branches/locations')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-location-dot me-1"></i>Locations</a>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3">
<?php foreach ($rows as $row): ?>
    <?php $id = (int) $row['id']; ?>
    <div class="col-xl-4 col-lg-6">
        <div class="card panel h-100">
            <div class="panel-head d-flex justify-content-between align-items-center">
                <h6 class="mb-0"><?= e($row['name']) ?></h6>
                <span class="badge bg-light text-dark"><?= e(strtoupper((string) $row['code'])) ?></span>
            </div>
            <div class="panel-body">
                <div class="row g-2 small">
                    <div class="col-6"><span class="text-muted">Stock value</span><div class="fw-semibold">₹<?= e(number_format((float) $row['stock_value'], 2)) ?></div></div>
                    <div class="col-6"><span class="text-muted">Active batches</span><div class="fw-semibold"><?= (int) $row['active_batches'] ?></div></div>
                    <div class="col-6"><span class="text-muted">Sales</span><div class="fw-semibold">₹<?= e(number_format((float) $row['sales_total'], 2)) ?></div></div>
                    <div class="col-6"><span class="text-muted">Active users</span><div class="fw-semibold"><?= (int) $row['active_users'] ?></div></div>
                    <div class="col-6"><span class="text-muted">Receivable</span><div class="fw-semibold text-warning">₹<?= e(number_format((float) $row['receivable'], 2)) ?></div></div>
                    <div class="col-6"><span class="text-muted">Payable</span><div class="fw-semibold text-danger">₹<?= e(number_format((float) $row['payable'], 2)) ?></div></div>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <a href="<?= e(url('branches/' . $id)) ?>" class="btn btn-sm btn-outline-primary">Overview</a>
                    <a href="<?= e(url('branches/' . $id . '/stock')) ?>" class="btn btn-sm btn-outline-secondary">Stock</a>
                    <a href="<?= e(url('branches/' . $id . '/accounts')) ?>" class="btn btn-sm btn-outline-info">Accounts</a>
                    <a href="<?= e(url('branches/' . $id . '/users')) ?>" class="btn btn-sm btn-outline-dark">Users</a>
                    <?php if (!empty($isHub)): ?>
                        <a href="<?= e(url('branches/' . $id . '/support')) ?>" class="btn btn-sm btn-outline-warning"><i class="fa-solid fa-headset me-1"></i>Remote support</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>
<?php if ($rows === []): ?>
    <div class="col-12"><div class="alert alert-info">No active branches found. Add one from Locations.</div></div>
<?php endif; ?>
</div>

<?php if (!empty($isHub) && !empty($sessions)): ?>
<div class="card panel mt-3">
    <div class="panel-head"><h6 class="mb-0">Remote support history</h6></div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>Branch</th><th>Hub user</th><th>Reason</th><th>Started</th><th>Ended</th></tr></thead>
        <tbody>
        <?php $active = array_filter($sessions, static fn($s): bool => empty($s['ended_at'])); ?>
        <?php foreach ($active as $row): ?>
            <tr class="table-warning">
                <td><?= e($row['location']) ?></td><td><?= e($row['hub_user_name']) ?></td>
                <td><?= e($row['reason']) ?></td><td><?= e($row['started_at']) ?></td><td class="fw-semibold">Active</td>
            </tr>
        <?php endforeach; ?>
        <?php foreach (array_slice($sessions, 0, 20) as $row): ?>
            <?php if (!empty($row['ended_at'])): ?>
                <tr><td><?= e($row['location']) ?></td><td><?= e($row['hub_user_name']) ?></td>
                    <td><?= e($row['reason']) ?></td><td><?= e($row['started_at']) ?></td><td><?= e($row['ended_at']) ?></td></tr>
            <?php endif; ?>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div>
<?php endif; ?>
