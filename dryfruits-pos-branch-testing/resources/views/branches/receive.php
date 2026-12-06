<?php $id = (int) ($transfer['id'] ?? 0); ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Receive <?= e((string) $transfer['transfer_no']) ?></h4>
        <div class="text-muted small">Stock will move from In Transit into <?= e((string) $transfer['to_location']) ?> and become available at that location.</div>
    </div>
    <a href="<?= e(url('branches/transfers/' . $id)) ?>" class="btn btn-sm btn-outline-secondary">Back</a>
</div>

<div class="card panel mb-3">
    <div class="panel-head"><h6 class="mb-0">Items to receive</h6></div>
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
        </tbody>
    </table></div>
</div>

<div class="card panel">
    <form method="post" action="<?= e(url('branches/transfers/' . $id . '/receive')) ?>">
        <?= csrf_field() ?>
        <div class="panel-body d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="text-muted small">Receiving into <strong><?= e((string) $transfer['to_location']) ?></strong>. This action is audited.</div>
            <button type="submit" class="btn btn-success"><i class="fa-solid fa-check me-1"></i>Confirm receipt</button>
        </div>
    </form>
</div>
