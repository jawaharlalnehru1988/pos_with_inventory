<?php include __DIR__ . '/_tabs.php'; ?>
<?php
$totalQty = 0.0;
$totalBulk = 0.0;
$totalPacked = 0.0;
$totalValue = 0.0;
$lowCount = 0;
foreach ($rows as $row) {
    $totalQty += (float) $row['stock_qty'];
    $totalBulk += (float) ($row['bulk_qty'] ?? 0);
    $totalPacked += (float) ($row['packed_qty'] ?? 0);
    $totalValue += (float) $row['stock_value'];
    if ((float) $row['stock_qty'] <= (float) $row['min_stock']) {
        $lowCount++;
    }
}
$packedPackagesHtml = static function (array $packages): string {
    if ($packages === []) {
        return '<span class="text-muted">-</span>';
    }
    $parts = [];
    foreach ($packages as $pack) {
        $label = (string) ($pack['unit_symbol'] ?? '') ?: (string) ($pack['unit_name'] ?? 'Pack');
        $parts[] = '<div><span class="text-muted small">' . e($label) . ':</span> <strong>'
            . e(number_format((float) ($pack['package_count'] ?? 0), 2)) . '</strong> packs</div>';
    }
    return implode('', $parts);
};
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Stock Summary</h4>
        <div class="text-muted small">Live quantities calculated from posted batches and stock movements.</div>
    </div>
    <a href="<?= e(url('stock/opening')) ?>" class="btn btn-sm btn-primary">
        <i class="fa-solid fa-boxes-stacked me-1"></i>Post Opening Stock
    </a>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4"><div class="card panel p-3"><div class="text-muted small">Products with stock records</div><div class="fs-4 fw-bold"><?= count($rows) ?></div></div></div>
    <div class="col-md-4"><div class="card panel p-3"><div class="text-muted small">Total quantity in base units</div><div class="fs-4 fw-bold"><?= e(number_format($totalQty, 2)) ?></div></div></div>
    <div class="col-md-4"><div class="card panel p-3"><div class="text-muted small">Bulk stock (base units)</div><div class="fs-4 fw-bold"><?= e(number_format($totalBulk, 2)) ?></div></div></div>
    <div class="col-md-4"><div class="card panel p-3"><div class="text-muted small">Packed stock (base units)</div><div class="fs-4 fw-bold"><?= e(number_format($totalPacked, 2)) ?></div></div></div>
    <div class="col-md-4"><div class="card panel p-3"><div class="text-muted small">Stock value at purchase rate</div><div class="fs-4 fw-bold"><?= e(money($totalValue)) ?></div></div></div>
</div>

<?php if ($lowCount > 0): ?>
    <div class="alert alert-warning small">
        <i class="fa-solid fa-triangle-exclamation me-2"></i>
        <?= $lowCount ?> product<?= $lowCount === 1 ? '' : 's' ?> at or below the minimum stock level.
        <a href="<?= e(url('stock/low-stock')) ?>" class="alert-link">View alerts</a>
    </div>
<?php endif; ?>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Product</th>
                <th>Base unit</th>
                <th class="text-end">Bulk</th>
                <th class="text-end">Packed</th>
                <th>Packs available</th>
                <th class="text-end">In stock</th>
                <th class="text-end">Minimum</th>
                <th class="text-center">Batches</th>
                <th class="text-center">Locations</th>
                <th class="text-end">Stock value</th>
                <th>Nearest expiry</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <?php $low = (float) $row['stock_qty'] <= (float) $row['min_stock']; ?>
                <tr>
                    <td>
                        <strong><?= e($row['name']) ?></strong>
                        <?php if ($row['sku']): ?><div class="text-muted small">SKU <?= e($row['sku']) ?></div><?php endif; ?>
                    </td>
                    <td><?= e($row['unit_symbol'] ?: $row['unit_name']) ?></td>
                    <td class="text-end"><?= e(number_format((float) ($row['bulk_qty'] ?? 0), 2)) ?></td>
                    <td class="text-end"><?= e(number_format((float) ($row['packed_qty'] ?? 0), 2)) ?></td>
                    <td><?= $packedPackagesHtml($row['packed_packages'] ?? []) ?></td>
                    <td class="text-end <?= $low ? 'text-danger fw-bold' : '' ?>"><?= e(number_format((float) $row['stock_qty'], 2)) ?></td>
                    <td class="text-end"><?= e(number_format((float) $row['min_stock'], 2)) ?></td>
                    <td class="text-center"><?= (int) $row['active_batches'] ?> / <?= (int) $row['batch_count'] ?></td>
                    <td class="text-center"><?= (int) $row['location_count'] ?></td>
                    <td class="text-end"><?= e(money((float) $row['stock_value'])) ?></td>
                    <td><?= $row['nearest_expiry'] ? e($row['nearest_expiry']) : '-' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$transferDetails = $transferDetails ?? [];
$canViewBranchTransfers = $canViewBranchTransfers ?? false;
$transferStatus = static function (array $row): string {
    return (string) ($row['branch_transfer_status'] ?: $row['stock_status'] ?: '');
};
$transferDetailUrl = static function (array $row) use ($canViewBranchTransfers): string {
    if ((int) ($row['branch_transfer_id'] ?? 0) > 0 && $canViewBranchTransfers) {
        return url('branches/transfers/' . (int) $row['branch_transfer_id']);
    }
    return url('stock/transfers/' . (int) ($row['stock_transfer_id'] ?? 0));
};
?>
<div class="card panel mt-3">
    <div class="panel-head d-flex justify-content-between align-items-center gap-2">
        <div>
            <h6 class="mb-0">Recent Stock Transfers</h6>
            <div class="text-muted small">Product-level transfer details involving this location.</div>
        </div>
        <a href="<?= e(url('stock/transfers')) ?>" class="btn btn-sm btn-outline-secondary">
            <i class="fa-solid fa-arrow-right-arrow-left me-1"></i>View all transfers
        </a>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0 stock-transfer-details">
            <thead>
            <tr>
                <th>Reference</th>
                <th>Date</th>
                <th>From / To</th>
                <th>Product</th>
                <th class="text-end">Transfer qty</th>
                <th class="text-end">Base qty</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($transferDetails as $row): ?>
                <?php
                $isBranchTransfer = (int) ($row['branch_transfer_id'] ?? 0) > 0;
                $productName = trim((string) ($row['product_name'] ?? ''));
                ?>
                <tr class="stock-transfer-detail">
                    <td>
                        <strong><?= e((string) ($row['reference_no'] ?? '-')) ?></strong>
                        <?php if ($isBranchTransfer): ?>
                            <div class="text-muted small">Branch transfer &middot; <span class="d-none d-md-inline"><?= e((string) ($row['stock_transfer_no'] ?? '')) ?></span></div>
                        <?php endif; ?>
                    </td>
                    <td><?= e((string) ($row['transfer_date'] ?? '')) ?></td>
                    <td>
                        <?= e((string) ($row['from_location'] ?? '-')) ?>
                        <i class="fa-solid fa-arrow-right mx-1 text-muted small"></i>
                        <?= e((string) ($row['to_location'] ?? '-')) ?>
                    </td>
                    <td>
                        <?php if ($productName !== ''): ?>
                            <strong><?= e($productName) ?></strong>
                            <?php if (!empty($row['sku'])): ?><div class="text-muted small">SKU <?= e((string) $row['sku']) ?></div><?php endif; ?>
                        <?php else: ?>
                            <span class="text-muted">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end"><?= e(number_format((float) ($row['quantity'] ?? 0), 4)) ?></td>
                    <td class="text-end"><?= e(number_format((float) ($row['base_quantity'] ?? 0), 4) . ' ' . (string) ($row['base_unit_symbol'] ?? '')) ?></td>
                    <td><?= status_badge($transferStatus($row)) ?></td>
                    <td class="text-end">
                        <a href="<?= e($transferDetailUrl($row)) ?>" class="btn btn-sm btn-outline-primary" title="View transfer details">
                            <i class="fa-solid fa-eye"></i>
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($transferDetails === []): ?>
                <tr><td colspan="8" class="text-muted">No stock transfers recorded yet.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
