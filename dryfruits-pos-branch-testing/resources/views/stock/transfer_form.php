<?php include __DIR__ . '/_tabs.php'; include __DIR__ . '/../partials/errors.php'; ?>

<?php
$productData = [];
foreach ($products ?? [] as $product) {
    $productData[(string) $product['id']] = [
        'name' => (string) $product['name'],
        'base_symbol' => (string) $product['unit_symbol'],
        'units' => $product['units'],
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
        <h4 class="mb-0"><?= e($heading ?? 'New Stock Transfer') ?></h4>
        <div class="text-muted small">Choose Almond, then pick 100g / 250g / 500g as the unit. Enter the number of packs; the equivalent kilograms are deducted from the source batch. Example: 10 × 250g deducts 2.5 kg.</div>
    </div>
    <a href="<?= e(url('stock/transfers')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e($formAction ?? url('stock/transfers')) ?>" id="transferForm">
    <?= csrf_field() ?>
    <?php if (!empty($editId)): ?>
        <div class="alert alert-warning small mb-3">
            <i class="fa-solid fa-triangle-exclamation me-1"></i>
            Saving will restore the original source batches, reverse the original destination batches, then post this corrected transfer.
            The original ledger rows are retained for audit.
        </div>
    <?php endif; ?>
    <div class="card panel mb-3">
        <div class="panel-head"><h6>Transfer details</h6></div>
        <div class="panel-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">From location <span class="text-danger">*</span></label>
                    <select name="from_location" id="transferFromLocation" class="form-select" required>
                        <?php
                        $fromValue = (string) ($values['from_location'] ?? 'Main Store');
                        $seenFrom = false;
                        foreach ($locations ?? [] as $location):
                            $name = (string) $location['name'];
                            if ($name === $fromValue) { $seenFrom = true; }
                        ?>
                            <option value="<?= e($name) ?>" <?= selected_if($fromValue, $name) ?>>
                                <?= e($name) ?> (<?= e(ucfirst((string) $location['type'])) ?>)
                            </option>
                        <?php endforeach; ?>
                        <?php if (!$seenFrom && $fromValue !== ''): ?>
                            <option value="<?= e($fromValue) ?>" selected><?= e($fromValue) ?> (legacy)</option>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">To location <span class="text-danger">*</span></label>
                    <select name="to_location" class="form-select" required>
                        <option value="">Select destination</option>
                        <?php
                        $toValue = (string) ($values['to_location'] ?? '');
                        $seenTo = false;
                        foreach ($locations ?? [] as $location):
                            $name = (string) $location['name'];
                            if ($name === $toValue) { $seenTo = true; }
                        ?>
                            <option value="<?= e($name) ?>" <?= selected_if($toValue, $name) ?>>
                                <?= e($name) ?> (<?= e(ucfirst((string) $location['type'])) ?>)
                            </option>
                        <?php endforeach; ?>
                        <?php if (!$seenTo && $toValue !== ''): ?>
                            <option value="<?= e($toValue) ?>" selected><?= e($toValue) ?> (legacy)</option>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Transfer date <span class="text-danger">*</span></label>
                    <input type="date" name="transfer_date" class="form-control datepicker" required value="<?= e($values['transfer_date'] ?? date('Y-m-d')) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Notes</label>
                    <input type="text" name="notes" class="form-control" maxlength="255" value="<?= e($values['notes'] ?? '') ?>" placeholder="Optional reference">
                </div>
            </div>
        </div>
    </div>

    <div class="card panel">
        <div class="panel-head d-flex justify-content-between align-items-center">
            <h6 class="mb-0">Transfer rows</h6>
            <button type="button" class="btn btn-sm btn-outline-primary" data-add-row-target="#transferRows" data-template="transferRowTemplate">
                <i class="fa-solid fa-plus me-1"></i>Add row
            </button>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                <tr>
                    <th style="min-width:220px">Product <span class="text-danger">*</span></th>
                    <th style="min-width:150px">Unit <span class="text-danger">*</span></th>
                    <th class="text-end" style="width:150px">Quantity <span class="text-danger">*</span></th>
                    <th style="min-width:210px">Source batch</th>
                    <th>Available</th>
                    <th></th>
                </tr>
                </thead>
                <tbody id="transferRows">
                <?php foreach ($values['rows'] ?? [] as $index => $row): ?>
                    <tr class="transfer-row" data-transfer-unit="<?= e((string) ($row['unit_id'] ?? '')) ?>" data-transfer-batch="<?= e((string) ($row['batch_id'] ?? '')) ?>">
                        <td>
                            <select name="items[<?= e((string) $index) ?>][product_id]" class="form-select form-select-sm js-transfer-product" required>
                                <option value="">Select product</option>
                                <?php foreach ($products ?? [] as $product): ?>
                                    <option value="<?= (int) $product['id'] ?>" <?= selected_if($row['product_id'] ?? 0, $product['id']) ?>>
                                        <?= e($product['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <select name="items[<?= e((string) $index) ?>][unit_id]" class="form-select form-select-sm js-transfer-unit" required>
                                <option value="">Select unit</option>
                            </select>
                        </td>
                        <td><input type="number" step="0.0001" min="0.0001" name="items[<?= e((string) $index) ?>][quantity]" class="form-control form-control-sm text-end js-transfer-qty" required value="<?= e($row['quantity'] ?? '') ?>"></td>
                        <td>
                            <select name="items[<?= e((string) $index) ?>][batch_id]" class="form-select form-select-sm js-transfer-batch">
                                <option value="">Auto (oldest first)</option>
                            </select>
                        </td>
                        <td class="js-transfer-available text-muted small">-</td>
                        <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row title="Remove row"><i class="fa-solid fa-xmark"></i></button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="panel-body border-top">
            <button type="submit" class="btn btn-primary" data-shortcut-save>
                <i class="fa-solid fa-arrow-right-arrow-left me-1"></i><?= e($submitLabel ?? 'Complete Transfer') ?>
            </button>
        </div>
    </div>
</form>

<template id="transferRowTemplate">
    <tr class="transfer-row">
        <td>
            <select name="items[__INDEX__][product_id]" class="form-select form-select-sm js-transfer-product" required>
                <option value="">Select product</option>
                <?php foreach ($products ?? [] as $product): ?>
                    <option value="<?= (int) $product['id'] ?>"><?= e($product['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </td>
        <td>
            <select name="items[__INDEX__][unit_id]" class="form-select form-select-sm js-transfer-unit" required>
                <option value="">Select unit</option>
            </select>
        </td>
        <td><input type="number" step="0.0001" min="0.0001" name="items[__INDEX__][quantity]" class="form-control form-control-sm text-end js-transfer-qty" required></td>
        <td>
            <select name="items[__INDEX__][batch_id]" class="form-select form-select-sm js-transfer-batch">
                <option value="">Auto (oldest first)</option>
            </select>
        </td>
        <td class="js-transfer-available text-muted small">-</td>
        <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row title="Remove row"><i class="fa-solid fa-xmark"></i></button></td>
    </tr>
</template>

<script>
(function () {
    var products = <?= json_encode($productData, $jsonFlags) ?>;
    var batches = <?= json_encode($batchData, $jsonFlags) ?>;
    var tbody = document.getElementById('transferRows');
    var locationInput = document.getElementById('transferFromLocation');
    if (!tbody) { return; }

    function num(value) {
        var parsed = parseFloat(value);
        return isFinite(parsed) ? parsed : 0;
    }
    function factorFor(unit) { return Math.max(0.000001, num(unit && unit.conversion_factor)); }
    function currentUnit(row) {
        var product = products[String(row.querySelector('.js-transfer-product').value)];
        var unitId = String(row.querySelector('.js-transfer-unit').value);
        if (!product) { return null; }
        var found = product.units.filter(function (unit) { return String(unit.unit_id) === unitId; })[0];
        return found || product.units[0] || null;
    }
    function fillUnits(row, keepUnitId) {
        var select = row.querySelector('.js-transfer-unit');
        var product = products[String(row.querySelector('.js-transfer-product').value)];
        select.innerHTML = '<option value="">Select unit</option>';
        if (!product) { return; }
        product.units.forEach(function (unit) {
            var option = document.createElement('option');
            option.value = String(unit.unit_id);
            option.textContent = unit.unit_name + ' (' + unit.unit_symbol + ') · '
                + Number(unit.conversion_factor).toFixed(unit.conversion_factor < 1 ? 3 : 0) + ' ' + product.base_symbol;
            option.setAttribute('data-conversion', String(unit.conversion_factor));
            select.appendChild(option);
        });
        var wanted = keepUnitId || (product.units[0] ? String(product.units[0].unit_id) : '');
        select.value = wanted;
        if (!select.value && product.units.length > 0) { select.value = String(product.units[0].unit_id); }
    }
    function fillBatches(row, keepBatchId) {
        var select = row.querySelector('.js-transfer-batch');
        var productId = String(row.querySelector('.js-transfer-product').value);
        select.innerHTML = '<option value="">Auto (oldest first)</option>';
        batches.filter(function (batch) { return String(batch.product_id) === productId; }).forEach(function (batch) {
            var option = document.createElement('option');
            option.value = String(batch.id);
            option.textContent = batch.batch_no + ' (' + batch.location + ')';
            option.setAttribute('data-available', String(batch.quantity));
            select.appendChild(option);
        });
        select.value = keepBatchId || '';
    }
    function updateAvailable(row) {
        var cell = row.querySelector('.js-transfer-available');
        var product = products[String(row.querySelector('.js-transfer-product').value)];
        var unit = currentUnit(row);
        if (!product || !unit) { cell.textContent = '-'; return; }
        var factor = factorFor(unit);
        var selectedBatchId = String(row.querySelector('.js-transfer-batch').value);
        var baseQty;
        if (selectedBatchId !== '') {
            var selected = batches.filter(function (batch) { return String(batch.id) === selectedBatchId; })[0];
            baseQty = selected ? num(selected.quantity) : 0;
        } else {
            var location = locationInput ? locationInput.value.trim().toLowerCase() : '';
            baseQty = batches.filter(function (batch) {
                return String(batch.product_id) === String(row.querySelector('.js-transfer-product').value)
                    && batch.location.trim().toLowerCase() === location;
            }).reduce(function (sum, batch) { return sum + num(batch.quantity); }, 0);
        }
        var availableUnits = baseQty / factor;
        var entered = num(row.querySelector('.js-transfer-qty').value);
        var baseNeeded = entered * factor;
        var text = availableUnits.toFixed(2) + ' ' + unit.unit_symbol + ' available';
        if (baseNeeded > 0) { text += ' · ' + baseNeeded.toFixed(4) + ' ' + product.base_symbol + ' to deduct'; }
        cell.textContent = text;
    }
    function initRow(row, preserve) {
        var productSelect = row.querySelector('.js-transfer-product');
        var unitSelect = row.querySelector('.js-transfer-unit');
        var batchSelect = row.querySelector('.js-transfer-batch');
        var qtyInput = row.querySelector('.js-transfer-qty');
        var keepUnit = preserve ? unitSelect.value : (row.dataset.transferUnit || '');
        var keepBatch = preserve ? batchSelect.value : (row.dataset.transferBatch || '');
        fillUnits(row, keepUnit);
        fillBatches(row, keepBatch);
        updateAvailable(row);
        productSelect.addEventListener('change', function () {
            row.dataset.transferUnit = '';
            row.dataset.transferBatch = '';
            fillUnits(row, '');
            fillBatches(row, '');
            updateAvailable(row);
        });
        unitSelect.addEventListener('change', function () { row.dataset.transferUnit = unitSelect.value; updateAvailable(row); });
        batchSelect.addEventListener('change', function () { row.dataset.transferBatch = batchSelect.value; updateAvailable(row); });
        qtyInput.addEventListener('input', function () { updateAvailable(row); });
    }

    Array.prototype.forEach.call(tbody.querySelectorAll('.transfer-row'), function (row) {
        initRow(row, false);
    });
    tbody.addEventListener('row:added', function (event) {
        var row = event.detail && event.detail.row;
        if (row && row.classList.contains('transfer-row')) { initRow(row, false); }
    });
    if (locationInput) {
        locationInput.addEventListener('input', function () {
            Array.prototype.forEach.call(tbody.querySelectorAll('.transfer-row'), updateAvailable);
        });
    }
})();
</script>
