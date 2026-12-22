<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Barcode Management</h4>
        <div class="text-muted small">Assign, edit and print barcodes for product base units and additional pack units.</div>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-sm btn-outline-success" id="generateMissingUnitBarcodes"
                data-url="<?= e(url('barcodes/auto-assign-units')) ?>"
                title="Generate unique barcodes for additional units that are still unassigned">
            <i class="fa-solid fa-wand-magic-sparkles me-1"></i>Generate missing
        </button>
        <a href="<?= e(url('barcodes/create')) ?>" class="btn btn-sm btn-primary">
            <i class="fa-solid fa-plus me-1"></i>Assign Barcode
        </a>
        <a href="<?= e(url('settings/barcode')) ?>" class="btn btn-sm btn-outline-secondary">
            <i class="fa-solid fa-gear me-1"></i>Settings
        </a>
    </div>
</div>

<div class="alert alert-info small">
    <i class="fa-solid fa-circle-info me-2"></i>
    <?= (int) $targetCount ?> product or unit targets are available.
    <?php if ((int) $missingUnitCount > 0): ?>
        <strong><?= (int) $missingUnitCount ?> additional unit(s)</strong> still need a barcode.
    <?php else: ?>
        All additional units have a barcode.
    <?php endif; ?>
    Edit any barcode in the table and click Save, or click Auto to generate a unique EAN-13 value using the configured prefix.
    Select multiple rows and set a different label count for each row before printing.
</div>

<form id="barcodeListForm" method="post" action="<?= e(url('barcodes/print')) ?>" target="_blank">
    <?= csrf_field() ?>
    <div class="card panel">
        <div class="panel-head d-flex justify-content-between align-items-center">
            <h6 class="mb-0">Product and unit barcodes</h6>
            <div class="d-flex gap-2 align-items-center">
                <input type="number" id="barcodeBulkCopies" class="form-control form-control-sm" style="width:78px"
                       value="<?= (int) ($defaultCopies ?? 1) ?>" min="1" max="50" aria-label="Label count for all rows">
                <button type="button" class="btn btn-sm btn-outline-secondary" id="applyBarcodeCopies">Apply to all</button>
                <button type="submit" class="btn btn-sm btn-outline-primary">
                    <i class="fa-solid fa-print me-1"></i>Print selected labels
                </button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table datatable align-middle mb-0">
                <thead>
                <tr>
                    <th style="width:36px"><input type="checkbox" id="selectAllBarcodes"></th>
                    <th>Product</th>
                    <th>Unit</th>
                    <th style="min-width:230px">Barcode</th>
                    <th style="width:96px" class="text-end">Labels</th>
                    <th>Scope</th>
                    <th class="text-end">Price</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $rowKey = $row['scope'] . ':' . $row['target_id'];
                    $barcode = trim((string) ($row['barcode'] ?? ''));
                    $effectiveGstRate = !empty($gstEnabled) ? (float) ($row['gst_percent'] ?? 0) : 0;
                    $priceGstFactor = (!empty($gstEnabled) && empty($gstInclusive)) ? 1 + $effectiveGstRate / 100 : 1;
                    ?>
                    <tr>
                        <td>
                            <input type="checkbox" name="ids[]" class="barcode-check" value="<?= e($rowKey) ?>"
                                   <?= $barcode === '' ? 'disabled title="Assign a barcode before printing"' : '' ?>>
                        </td>
                        <td><strong><?= e($row['name']) ?></strong><div class="text-muted small"><?= e($row['sku'] ?: 'No SKU') ?></div></td>
                        <td><?= e($row['unit_name']) ?><?php if ($row['unit_symbol']): ?> (<?= e($row['unit_symbol']) ?>)<?php endif; ?></td>
                        <td>
                            <div class="input-group input-group-sm">
                                <input type="text" class="form-control font-monospace barcode-inline-input"
                                       maxlength="80" value="<?= e($barcode) ?>"
                                       data-target="<?= e($rowKey) ?>"
                                       placeholder="Not assigned"
                                       aria-label="Barcode for <?= e($row['name'] . ' ' . $row['unit_name']) ?>">
                                <button type="button" class="btn btn-outline-primary"
                                        data-barcode-save="custom"
                                        data-target="<?= e($rowKey) ?>"
                                        data-url="<?= e(url('barcodes/save-row')) ?>"
                                        title="Save this barcode">Save</button>
                                <button type="button" class="btn btn-outline-success"
                                        data-barcode-save="auto"
                                        data-target="<?= e($rowKey) ?>"
                                        data-url="<?= e(url('barcodes/save-row')) ?>"
                                        title="Generate a unique barcode">Auto</button>
                            </div>
                            <?php if ($barcode === ''): ?>
                                <div class="form-text text-danger small">Not assigned yet</div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <input type="number" class="form-control form-control-sm barcode-copies text-end"
                                   name="copies[<?= e($rowKey) ?>]"
                                   value="<?= (int) ($defaultCopies ?? 1) ?>" min="1" max="50"
                                   <?= $barcode === '' ? 'disabled' : '' ?>
                                   aria-label="Number of labels for <?= e($barcode !== '' ? $barcode : $row['unit_name']) ?>">
                        </td>
                        <td><?= $row['scope'] === 'product' ? 'Base' : 'Pack unit' ?></td>
                        <td class="text-end"><?= e(money(round((float) $row['retail_price'] * $priceGstFactor, 2))) ?></td>
                        <td><?= status_badge($row['status']) ?></td>
                        <td class="text-end text-nowrap">
                            <?php
                            $packParams = [
                                'product_id' => (int) ($row['product_id'] ?? $row['target_id']),
                                'qty' => (int) ($defaultCopies ?? 1),
                                'barcode_target' => $rowKey,
                            ];
                            if ($row['scope'] === 'unit' && !empty($row['unit_id'])) {
                                $packParams['unit_id'] = (int) $row['unit_id'];
                            }
                            ?>
                            <a href="<?= e(url_with_query('stock/packing/create', $packParams)) ?>"
                               class="btn btn-sm btn-outline-success me-1"
                               title="Stock Packing">
                                <i class="fa-solid fa-boxes-packing"></i>
                            </a>
                            <?php if ($barcode !== ''): ?>
                                <button type="submit"
                                        form="barcodeListForm"
                                        formaction="<?= e(url('barcodes/' . $row['scope'] . '/' . $row['target_id'] . '/clear')) ?>"
                                        formtarget="_self"
                                        class="btn btn-sm btn-outline-danger"
                                        data-confirm="Clear barcode <?= e($barcode) ?>?"
                                        title="Clear barcode">
                                    <i class="fa-solid fa-eraser"></i>
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</form>
