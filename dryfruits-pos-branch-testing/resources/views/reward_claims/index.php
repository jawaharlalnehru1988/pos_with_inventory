<?php include __DIR__ . '/../partials/errors.php'; ?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="mb-0">Reward Claims</h4>
        <div class="text-muted small">Customer claims are created by staff and approved by a Manager or Administrator.</div>
    </div>
    <?php if (!empty($canClaim)): ?>
        <a href="<?= e(url('reward-claims/create')) ?>" class="btn btn-sm btn-primary">
            <i class="fa-solid fa-plus me-1"></i>New Claim
        </a>
    <?php endif; ?>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="card panel"><div class="panel-body">
            <div class="text-muted small">Pending claims</div>
            <div class="fs-4 fw-bold"><?= (int) $pendingCount ?></div>
        </div></div>
    </div>
    <div class="col-md-4">
        <div class="card panel"><div class="panel-body">
            <div class="text-muted small">Value per point</div>
            <div class="fs-4 fw-bold"><?= e(money((float) ($settings['value'] ?? 0))) ?></div>
        </div></div>
    </div>
    <div class="col-md-4">
        <div class="card panel"><div class="panel-body">
            <div class="text-muted small">Expiry window</div>
            <div class="fs-4 fw-bold"><?= (int) ($settings['expiry_days'] ?? 365) ?> days</div>
        </div></div>
    </div>
</div>

<div class="card panel mb-3">
    <div class="panel-body">
        <form method="get" action="<?= e(url('reward-claims')) ?>" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All claims</option>
                    <option value="pending" <?= selected_if($status, 'pending') ?>>Pending</option>
                    <option value="approved" <?= selected_if($status, 'approved') ?>>Approved</option>
                    <option value="rejected" <?= selected_if($status, 'rejected') ?>>Rejected</option>
                </select>
            </div>
            <div class="col-md-auto"><button type="submit" class="btn btn-sm btn-outline-primary">Apply</button></div>
        </form>
    </div>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Claim no.</th>
                <th>Date</th>
                <th>Customer</th>
                <th class="text-end">Points</th>
                <th class="text-end">Value</th>
                <th>Status</th>
                <th>Notes</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <?php
                $statusClass = (string) $row['status'] === 'approved' ? 'success'
                    : ((string) $row['status'] === 'rejected' ? 'danger' : 'warning');
                ?>
                <tr>
                    <td class="fw-semibold"><?= e($row['claim_no']) ?></td>
                    <td><?= e(date('d M Y', strtotime((string) $row['claim_date']))) ?></td>
                    <td>
                        <div><?= e($row['customer_name']) ?></div>
                        <?php if (!empty($row['customer_phone'])): ?><div class="small text-muted"><?= e($row['customer_phone']) ?></div><?php endif; ?>
                    </td>
                    <td class="text-end fw-semibold"><?= (int) $row['points'] ?></td>
                    <td class="text-end"><?= e(money((int) $row['points'] * (float) ($settings['value'] ?? 0))) ?></td>
                    <td><span class="badge bg-<?= e($statusClass) ?><?= $statusClass === 'warning' ? ' text-dark' : '' ?>"><?= e(ucfirst((string) $row['status'])) ?></span></td>
                    <td class="small text-muted"><?= e($row['notes'] ?? '-') ?></td>
                    <td class="text-end">
                        <?php if (!empty($canApprove) && (string) $row['status'] === 'pending'): ?>
                            <form method="post" action="<?= e(url('reward-claims/' . (int) $row['id'] . '/approve')) ?>" class="d-inline" data-confirm="Approve this reward claim?">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-sm btn-outline-success" title="Approve"><i class="fa-solid fa-check"></i></button>
                            </form>
                            <form method="post" action="<?= e(url('reward-claims/' . (int) $row['id'] . '/reject')) ?>" class="d-inline" data-confirm="Reject this reward claim?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="reason" value="Rejected by approver">
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Reject"><i class="fa-solid fa-xmark"></i></button>
                            </form>
                        <?php else: ?>
                            <span class="text-muted small"><?= !empty($row['approved_by_name']) ? e($row['approved_by_name']) : '-' ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">No reward claims found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
