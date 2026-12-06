<?php include __DIR__ . '/_tabs.php'; ?>
<?php
$canEdit = $canEdit ?? false;
$canDelete = $canDelete ?? false;
$isPacking = !empty($isPacking);
$listUrl = $isPacking ? 'stock/packing' : 'stock/transfers';
$editUrl = $isPacking ? 'stock/packing/' . (int) $transfer['id'] . '/edit' : 'stock/transfers/' . (int) $transfer['id'] . '/edit';
$deleteUrl = $isPacking ? 'stock/packing/' . (int) $transfer['id'] . '/delete' : 'stock/transfers/' . (int) $transfer['id'] . '/delete';
$label = $isPacking ? 'packing' : 'transfer';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0"><?= e($transfer['transfer_no']) ?></h4>
        <div class="text-muted small"><?= $isPacking ? 'Completed stock packing record.' : 'Completed stock transfer record.' ?></div>
    </div>
    <div class="d-flex gap-2">
        <?php if ($canEdit): ?>
            <a href="<?= e(url($editUrl)) ?>" class="btn btn-sm btn-outline-primary">
                <i class="fa-solid fa-pen me-1"></i>Edit <?= $label ?>
            </a>
        <?php endif; ?>
        <?php if ($canDelete): ?>
            <form method="post" action="<?= e(url($deleteUrl)) ?>" data-confirm="Cancel <?= $label ?> &quot;<?= e($transfer['transfer_no']) ?>&quot;? Source and destination stock will be restored and the record hidden from normal screens.">
                <?= csrf_field() ?>
                <input type="hidden" name="reason" value="Cancelled from <?= $label ?> detail">
                <button type="submit" class="btn btn-sm btn-outline-danger">
                    <i class="fa-solid fa-trash me-1"></i>Cancel <?= $label ?>
                </button>
            </form>
        <?php endif; ?>
        <a href="<?= e(url($listUrl)) ?>" class="btn btn-sm btn-outline-secondary">
            <i class="fa-solid fa-arrow-left me-1"></i>Back
        </a>
    </div>
</div>

<div class="card panel mb-3">
    <div class="panel-body">
        <div class="row g-3">
            <div class="col-md-3"><div class="text-muted small">Date</div><strong><?= e($transfer['transfer_date']) ?></strong></div>
            <div class="col-md-3"><div class="text-muted small">From</div><strong><?= e($transfer['from_location']) ?></strong></div>
            <div class="col-md-3"><div class="text-muted small">To</div><strong><?= e($transfer['to_location']) ?></strong></div>
            <div class="col-md-3"><div class="text-muted small">Status</div><?= status_badge($transfer['status']) ?></div>
            <?php if ($transfer['notes']): ?><div class="col-12"><div class="text-muted small">Notes</div><?= e($transfer['notes']) ?></div><?php endif; ?>
        </div>
    </div>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
            <tr>
                <th>Product</th>
                <th>Batch</th>
                <th>Source location</th>
                <th class="text-end"><?= $isPacking ? 'Packs made' : 'Transferred' ?></th>
                <th class="text-end">Base stock used</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><strong><?= e($item['product_name']) ?></strong><div class="text-muted small"><?= e($item['sku'] ?: 'No SKU') ?></div></td>
                    <td>
                        <?= e($item['batch_no'] ?: '-') ?>
                        <?php if (!empty($item['allocation_summary'])): ?>
                            <div class="text-muted small">From: <?= e($item['allocation_summary']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?= e($item['source_location'] ?: '-') ?></td>
                    <td class="text-end"><?= e(number_format((float) $item['quantity'], 2)) ?> <?= e($item['unit_symbol']) ?></td>
                    <td class="text-end">
                        <?php if ((float) ($item['base_quantity'] ?? 0) > 0): ?>
                            <?= e(number_format((float) $item['base_quantity'], 4)) ?> <?= e($item['base_unit_symbol']) ?>
                            <div class="text-muted small">factor <?= e(number_format((float) $item['conversion_factor'], 4)) ?></div>
                        <?php else: ?>
                            <span class="text-muted">-</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
