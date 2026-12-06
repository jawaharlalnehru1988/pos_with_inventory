<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Branch Stock Transfers</h4>
        <div class="text-muted small">Hub dispatch to a branch, or branch return to the hub, through audited In Transit stock.</div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('branches')) ?>" class="btn btn-sm btn-outline-secondary">Branches</a>
        <?php if ($canDispatch): ?>
            <a href="<?= e(url('branches/transfers/create')) ?>" class="btn btn-sm btn-primary"><i class="fa-solid fa-plus me-1"></i>New transfer</a>
        <?php endif; ?>
    </div>
</div>
<div class="card panel"><div class="table-responsive"><table class="table datatable align-middle mb-0">
    <thead><tr><th>Transfer no.</th><th>Direction</th><th>From</th><th>To</th><th>Date</th><th>Status</th><th>Created by</th><th>Received</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <?php $toType = (string) ($row['to_type'] ?? ''); ?>
        <tr>
            <td class="fw-semibold"><?= e((string) $row['transfer_no']) ?></td>
            <td><?= $toType === 'hub' ? 'Branch &rarr; Hub' : ($toType === 'branch' ? 'Hub &rarr; Branch' : '-') ?></td>
            <td><?= e((string) $row['from_location']) ?></td>
            <td><?= e((string) $row['to_location']) ?></td>
            <td><?= e((string) $row['transfer_date']) ?></td>
            <td><?= status_badge((string) $row['status']) ?></td>
            <td><?= e((string) ($row['created_by_name'] ?? '-')) ?></td>
            <td><?= !empty($row['received_at']) ? e((string) $row['received_at']) : '-' ?></td>
            <td><a href="<?= e(url('branches/transfers/' . (int) $row['id'])) ?>" class="btn btn-sm btn-outline-secondary">View</a></td>
        </tr>
    <?php endforeach; ?>
    <?php if ($rows === []): ?><tr><td colspan="9" class="text-muted">No branch transfers recorded yet.</td></tr><?php endif; ?>
    </tbody>
</table></div></div>
