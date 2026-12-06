<?php $toType = (string) ($transfer['to_type'] ?? ''); ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0"><?= e((string) $transfer['transfer_no']) ?></h4>
        <div class="text-muted small"><?= e((string) $transfer['from_location']) ?> &rarr; <?= e((string) $transfer['to_location']) ?>
            &middot; <?= $toType === 'hub' ? 'Branch return to head office' : ($toType === 'branch' ? 'Hub dispatch to branch' : 'Branch transfer') ?>
            &middot; <?= e((string) $transfer['transfer_date']) ?></div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('branches/transfers')) ?>" class="btn btn-sm btn-outline-secondary">Back</a>
        <?php if (!empty($canReceive)): ?>
            <a href="<?= e(url('branches/transfers/' . (int) $transfer['id'] . '/receive')) ?>" class="btn btn-sm btn-primary"><i class="fa-solid fa-box-open me-1"></i>Receive stock</a>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-3"><div class="card panel"><div class="panel-body"><div class="text-muted small">Status</div><div class="fs-6 fw-semibold"><?= status_badge((string) $transfer['status']) ?></div></div></div></div>
    <div class="col-md-3"><div class="card panel"><div class="panel-body"><div class="text-muted small">Dispatch stock transfer</div><div class="fs-6 fw-semibold"><?= e((string) ($transfer['dispatch_no'] ?? '-')) ?></div></div></div></div>
    <div class="col-md-3"><div class="card panel"><div class="panel-body"><div class="text-muted small">Created by</div><div class="fs-6 fw-semibold"><?= e((string) ($transfer['created_by_name'] ?? '-')) ?></div></div></div></div>
    <div class="col-md-3"><div class="card panel"><div class="panel-body"><div class="text-muted small">Received at</div><div class="fs-6 fw-semibold"><?= e((string) ($transfer['received_at'] ?? '-')) ?></div></div></div></div>
</div>

<?php if (!empty($transfer['notes'])): ?>
    <div class="alert alert-light small border">Notes: <?= e((string) $transfer['notes']) ?></div>
<?php endif; ?>

<div class="card panel">
    <div class="panel-head"><h6 class="mb-0">Transfer items</h6></div>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Product</th><th>SKU</th><th>Unit</th><th class="text-end">Quantity</th><th class="text-end">Base quantity</th></tr></thead>
        <tbody>
        <?php foreach ($items as $row): ?>
            <tr>
                <td class="fw-semibold"><?= e((string) $row['product_name']) ?></td>
                <td><?= e((string) ($row['sku'] ?? '-')) ?></td>
                <td><?= e((string) ($row['unit_name'] ?? '')) ?></td>
                <td class="text-end"><?= e(number_format((float) $row['quantity'], 4)) ?></td>
                <td class="text-end"><?= e(number_format((float) $row['base_quantity'], 4)) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($items === []): ?><tr><td colspan="5" class="text-muted">No items found on this transfer.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>

<?php if ((string) $transfer['status'] === 'dispatched'): ?>
<div class="card panel mt-3">
    <form method="post" action="<?= e(url('branches/transfers/' . (int) $transfer['id'] . '/cancel')) ?>">
        <?= csrf_field() ?>
        <div class="panel-body d-flex flex-wrap align-items-center gap-2">
            <input type="text" name="reason" class="form-control" style="max-width:360px" placeholder="Cancellation reason" value="Branch transfer cancelled">
            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-rotate-left me-1"></i>Cancel transfer and return stock to sender</button>
        </div>
    </form>
</div>
<?php endif; ?>
