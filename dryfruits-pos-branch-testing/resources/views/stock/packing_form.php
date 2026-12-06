<?php include __DIR__ . '/_tabs.php'; include __DIR__ . '/../partials/errors.php'; ?>

<?php
$productData = [];
foreach ($products ?? [] as $product) {
    $productData[(string) $product['id']] = [
        'name' => (string) $product['name'],
        'base_symbol' => (string) ($product['unit_symbol'] ?? ''),
        'units' => $product['units'],
        'packed_packages' => $product['packed_packages'] ?? [],
    ];
}
$batchData = [];
foreach ($batches ?? [] as $batch) {
    $batchData[] = [
        'id' => (int) $batch['id'],
        'product_id' => (int) $batch['product_id'],
        'batch_no' => (string) $batch['batch_no'],
        'location' => (string) $batch['location'],
        'quantity' => (string) $batch['quantity'],
    ];
}
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0"><?= e($heading ?? 'New Packing') ?></h4>
        <div class="text-muted small">Enter the number of packs made. Example: 10 × 100 g consumes 1 kg from bulk stock and creates 10 sellable packs in Packed Stock.</div>
    </div>
    <a href="<?= e(url('stock/packing')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e($formAction ?? url('stock/packing')) ?>" id="packingForm">
    <?= csrf_field() ?>
    <?php if (!empty($editId)): ?>
        <div class="alert alert-warning small mb-3">
            <i class="fa-solid fa-triangle-exclamation me-1"></i>
            Saving will reverse this packing record, restore the original bulk batches, then repack the corrected quantity.
            Original ledger rows are retained for audit.
        </div>
    <?php endif; ?>
    <div class="card panel mb-3">
        <div class="panel-head"><h6>Packing details</h6></div>
        <div class="panel-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Source bulk location <span class="text-danger">*</span></label>
                    <input type="text" name="from_location" id="packingFromLocation" class="form-control" required maxlength="120" value="<?= e($values['from_location'] ?? 'Main Store') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Packing date <span class="text-danger">*</span></label>
                    <input type="date" name="packing_date" class="form-control datepicker" required value="<?= e($values['packing_date'] ?? date('Y-m-d')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Notes</label>
                    <input type="text" name="notes" class="form-control" maxlength="255" value="<?= e($values['notes'] ?? '') ?>" placeholder="Optional batch/reference note">
                </div>
            </div>
            <div class="form-text">Destination is always <strong>Packed Stock</strong>. Product base stock is reduced by packs × pack size.</div>
        </div>
    </div>

    <div class="card panel">
        <div class="panel-head d-flex justify-content-between align-items-center">
            <h6 class="mb-0">Packing rows</h6>
            <button type="button" class="btn btn-sm btn-outline-primary" data-add-row-target="#packingRows" data-template="packingRowTemplate">
                <i class="fa-solid fa-plus me-1"></i>Add row
            </button>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                <tr>
                    <th style="min-width:220px">Product <span class="text-danger">*</span></th>
                    <th style="min-width:160px">Pack unit <span class="text-danger">*</span></th>
                    <th class="text-end" style="width:140px">Packs made <span class="text-danger">*</span></th>
                    <th style="min-width:210px">Source batch</th>
                    <th>Stock effect</th>
                    <th></th>
                </tr>
                </thead>
                <tbody id="packingRows">
                <?php foreach ($values['rows'] ?? [] as $index => $row): ?>
                    <tr class="packing-row" data-packing-unit="<?= e((string) ($row['unit_id'] ?? '')) ?>" data-packing-batch="<?= e((string) ($row['batch_id'] ?? '')) ?>">
                        <td>
                            <select name="items[<?= e((string) $index) ?>][product_id]" class="form-select form-select-sm js-packing-product" required>
                                <option value="">Select product</option>
                                <?php foreach ($products ?? [] as $product): ?>
                                    <option value="<?= (int) $product['id'] ?>" <?= selected_if($row['product_id'] ?? 0, $product['id']) ?>>
                                        <?= e($product['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <select name="items[<?= e((string) $index) ?>][unit_id]" class="form-select form-select-sm js-packing-unit" required>
                                <option value="">Select pack unit</option>
                            </select>
                        </td>
                        <td><input type="number" step="0.0001" min="0.0001" name="items[<?= e((string) $index) ?>][quantity]" class="form-control form-control-sm text-end js-packing-qty" required value="<?= e($row['quantity'] ?? '') ?>"></td>
                        <td>
                            <select name="items[<?= e((string) $index) ?>][batch_id]" class="form-select form-select-sm js-packing-batch">
                                <option value="">Auto (oldest first)</option>
                            </select>
                        </td>
                        <td class="js-packing-effect text-muted small">-</td>
                        <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row title="Remove row"><i class="fa-solid fa-xmark"></i></button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="panel-body border-top">
            <button type="submit" class="btn btn-primary" data-shortcut-save>
                <i class="fa-solid fa-boxes-packing me-1"></i><?= e($submitLabel ?? 'Record Packing') ?>
            </button>
        </div>
    </div>
</form>

<template id="packingRowTemplate">
    <tr class="packing-row">
        <td>
            <select name="items[__INDEX__][product_id]" class="form-select form-select-sm js-packing-product" required>
                <option value="">Select product</option>
                <?php foreach ($products ?? [] as $product): ?>
                    <option value="<?= (int) $product['id'] ?>"><?= e($product['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </td>
        <td>
            <select name="items[__INDEX__][unit_id]" class="form-select form-select-sm js-packing-unit" required>
                <option value="">Select pack unit</option>
            </select>
        </td>
        <td><input type="number" step="0.0001" min="0.0001" name="items[__INDEX__][quantity]" class="form-control form-control-sm text-end js-packing-qty" required></td>
        <td>
            <select name="items[__INDEX__][batch_id]" class="form-select form-select-sm js-packing-batch">
                <option value="">Auto (oldest first)</option>
            </select>
        </td>
        <td class="js-packing-effect text-muted small">-</td>
        <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row title="Remove row"><i class="fa-solid fa-xmark"></i></button></td>
    </tr>
</template>

<script>
(function () {
    var products = <?= json_encode($productData, $jsonFlags) ?>;
    var batches = <?= json_encode($batchData, $jsonFlags) ?>;
    var tbody = document.getElementById('packingRows');
    var locationInput = document.getElementById('packingFromLocation');
    if (!tbody) { return; }

    function num(value) {
        var parsed = parseFloat(value);
        return isFinite(parsed) ? parsed : 0;
    }
    function currentUnit(row) {
        var product = products[String(row.querySelector('.js-packing-product').value)];
        var unitId = String(row.querySelector('.js-packing-unit').value);
        if (!product) { return null; }
        return product.units.filter(function (unit) { return String(unit.unit_id) === unitId; })[0] || null;
    }
    function existingPacks(product, unit) {
        if (!product || !unit) { return 0; }
        var packed = (product.packed_packages || {})[String(unit.unit_id)] || {};
        return num(packed.package_count || 0);
    }
    function fillUnits(row, keepUnitId) {
        var select = row.querySelector('.js-packing-unit');
        var product = products[String(row.querySelector('.js-packing-product').value)];
        select.innerHTML = '<option value="">Select pack unit</option>';
        if (!product) { return; }
        product.units.forEach(function (unit) {
            var option = document.createElement('option');
            option.value = String(unit.unit_id);
            option.textContent = unit.unit_name + ' (' + unit.unit_symbol + ') · '
                + Number(unit.conversion_factor).toFixed(unit.conversion_factor < 1 ? 3 : 0) + ' ' + product.base_symbol;
            option.setAttribute('data-conversion', String(unit.conversion_factor));
            select.appendChild(option);
        });
        if (keepUnitId) { select.value = String(keepUnitId); }
    }
    function fillBatches(row, keepBatchId) {
        var select = row.querySelector('.js-packing-batch');
        var productId = String(row.querySelector('.js-packing-product').value);
        select.innerHTML = '<option value="">Auto (oldest first)</option>';
        batches.filter(function (batch) { return String(batch.product_id) === productId; }).forEach(function (batch) {
            var option = document.createElement('option');
            option.value = String(batch.id);
            option.textContent = batch.batch_no + ' (' + batch.location + ')';
            option.setAttribute('data-available', String(batch.quantity));
            select.appendChild(option);
        });
        if (keepBatchId) { select.value = String(keepBatchId); }
    }
    function updateEffect(row) {
        var cell = row.querySelector('.js-packing-effect');
        var product = products[String(row.querySelector('.js-packing-product').value)];
        var unit = currentUnit(row);
        if (!product || !unit) { cell.textContent = '-'; return; }
        var factor = Math.max(0.000001, num(unit.conversion_factor));
        var selectedBatchId = String(row.querySelector('.js-packing-batch').value);
        var baseQty;
        if (selectedBatchId !== '') {
            var selected = batches.filter(function (batch) { return String(batch.id) === selectedBatchId; })[0];
            baseQty = selected ? num(selected.quantity) : 0;
        } else {
            var location = locationInput ? locationInput.value.trim().toLowerCase() : '';
            baseQty = batches.filter(function (batch) {
                return String(batch.product_id) === String(row.querySelector('.js-packing-product').value)
                    && batch.location.trim().toLowerCase() === location;
            }).reduce(function (sum, batch) { return sum + num(batch.quantity); }, 0);
        }
        var packs = num(row.querySelector('.js-packing-qty').value);
        var needed = packs * factor;
        var availablePacks = baseQty / factor;
        var readyPacks = existingPacks(product, unit);
        var text = readyPacks.toFixed(2) + ' ' + unit.unit_symbol + ' already packed · '
            + availablePacks.toFixed(2) + ' possible';
        if (needed > 0) { text += ' · uses ' + needed.toFixed(4) + ' ' + product.base_symbol; }
        cell.textContent = text;
    }
    function initRow(row, preserve) {
        var productSelect = row.querySelector('.js-packing-product');
        var unitSelect = row.querySelector('.js-packing-unit');
        var batchSelect = row.querySelector('.js-packing-batch');
        var qtyInput = row.querySelector('.js-packing-qty');
        var keepUnit = preserve ? unitSelect.value : (row.dataset.packingUnit || '');
        var keepBatch = preserve ? batchSelect.value : (row.dataset.packingBatch || '');
        fillUnits(row, keepUnit);
        fillBatches(row, keepBatch);
        updateEffect(row);
        productSelect.addEventListener('change', function () {
            row.dataset.packingUnit = '';
            row.dataset.packingBatch = '';
            fillUnits(row, '');
            fillBatches(row, '');
            updateEffect(row);
        });
        unitSelect.addEventListener('change', function () {
            row.dataset.packingUnit = unitSelect.value;
            updateEffect(row);
        });
        batchSelect.addEventListener('change', function () {
            row.dataset.packingBatch = batchSelect.value;
            updateEffect(row);
        });
        qtyInput.addEventListener('input', function () { updateEffect(row); });
    }

    Array.prototype.forEach.call(tbody.querySelectorAll('.packing-row'), function (row) { initRow(row, false); });
    tbody.addEventListener('row:added', function (event) {
        var row = event.detail && event.detail.row;
        if (row && row.classList.contains('packing-row')) { initRow(row, false); }
    });
    if (locationInput) {
        locationInput.addEventListener('input', function () {
            Array.prototype.forEach.call(tbody.querySelectorAll('.packing-row'), updateEffect);
        });
    }
})();
</script>
