<?php include __DIR__ . '/_tabs.php'; include __DIR__ . '/../partials/errors.php'; ?>

<?php
$productData = [];
foreach ($products ?? [] as $product) {
    $productData[(string) $product['id']] = [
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
        'pack_unit_id' => (int) ($batch['pack_unit_id'] ?? 0),
        'pack_unit_name' => (string) ($batch['pack_unit_name'] ?? ''),
    ];
}
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0"><?= e($heading ?? 'Record Wastage') ?></h4>
        <div class="text-muted small">Record damaged, spoiled or wasted stock in the unit you counted. The system converts it to base stock and posts a wastage movement.</div>
    </div>
    <a href="<?= e(url('stock/wastage')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e($formAction ?? url('stock/wastage')) ?>" id="wastageForm" class="js-wastage-form">
    <?= csrf_field() ?>
    <?php if (!empty($editId)): ?>
        <div class="alert alert-warning small mb-3">
            <i class="fa-solid fa-triangle-exclamation me-1"></i>
            Saving reverses this wastage record and applies the corrected quantity. Original ledger rows are retained for audit.
        </div>
    <?php endif; ?>
    <div class="card panel">
        <div class="panel-head"><h6>Wastage details</h6></div>
        <div class="panel-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Product <span class="text-danger">*</span></label>
                    <select name="product_id" id="wastageProduct" class="form-select" required>
                        <option value="">Select product</option>
                        <?php foreach ($products ?? [] as $product): ?>
                            <option value="<?= (int) $product['id'] ?>" <?= selected_if($values['product_id'] ?? 0, $product['id']) ?>>
                                <?= e($product['name']) ?> (stock <?= e(number_format((float) $product['stock_qty'], 2)) ?> <?= e($product['unit_symbol'] ?: $product['unit_name']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Batch <span class="text-danger">*</span></label>
                    <select name="batch_id" id="wastageBatch" class="form-select" required>
                        <option value="">Select batch</option>
                        <?php foreach ($batches ?? [] as $batch): ?>
                            <option value="<?= (int) $batch['id'] ?>"
                                    data-product="<?= (int) $batch['product_id'] ?>"
                                    data-available="<?= e((string) $batch['quantity']) ?>"
                                    data-pack-unit="<?= (int) ($batch['pack_unit_id'] ?? 0) ?>"
                                    <?= selected_if($values['batch_id'] ?? 0, $batch['id']) ?>>
                                <?= e($batch['product_name']) ?> &middot; <?= e($batch['batch_no']) ?>
                                &middot; <?= e(number_format((float) $batch['quantity'], 2)) ?>
                                &middot; <?= e($batch['location']) ?>
                                <?php if (!empty($batch['pack_unit_name'])): ?>
                                    &middot; <?= e($batch['pack_unit_name']) ?> packs
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Unit counted <span class="text-danger">*</span></label>
                    <select name="unit_id" id="wastageUnit" class="form-select" required>
                        <option value="">Select unit</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Wastage quantity <span class="text-danger">*</span></label>
                    <input type="number" step="0.0001" min="0.0001" name="quantity" id="wastageQuantity" class="form-control" required value="<?= e($values['quantity'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Wastage date <span class="text-danger">*</span></label>
                    <input type="date" name="adjustment_date" class="form-control datepicker" required value="<?= e($values['adjustment_date'] ?? date('Y-m-d')) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Reason <span class="text-danger">*</span></label>
                    <input type="text" name="reason" class="form-control" required maxlength="255" value="<?= e($values['reason'] ?? '') ?>" placeholder="Spoilage, broken packs, moisture damage...">
                </div>
                <div class="col-12">
                    <div class="form-text" id="wastageEffect">Select a unit and quantity to see the base-stock deduction.</div>
                </div>
            </div>
        </div>
        <div class="panel-body border-top">
            <button type="submit" class="btn btn-primary" data-shortcut-save>
                <i class="fa-solid fa-triangle-exclamation me-1"></i><?= e($submitLabel ?? 'Record Wastage') ?>
            </button>
        </div>
    </div>
</form>

<script>
(function () {
    var products = <?= json_encode($productData, $jsonFlags) ?>;
    var productSelect = document.getElementById('wastageProduct');
    var unitSelect = document.getElementById('wastageUnit');
    var batchSelect = document.getElementById('wastageBatch');
    var qtyInput = document.getElementById('wastageQuantity');
    var effect = document.getElementById('wastageEffect');
    if (!productSelect || !unitSelect) { return; }

    function num(value) {
        var parsed = parseFloat(value);
        return isFinite(parsed) ? parsed : 0;
    }
    function selectedUnit() {
        var product = products[String(productSelect.value)];
        var unitId = String(unitSelect.value);
        if (!product) { return null; }
        return product.units.filter(function (unit) { return String(unit.unit_id) === unitId; })[0] || null;
    }
    function packedCount(product, unit) {
        if (!product || !unit) { return 0; }
        var packed = (product.packed_packages || {})[String(unit.unit_id)] || {};
        return num(packed.package_count || 0);
    }
    function filterBatches(keepBatchId) {
        var current = batchSelect.value;
        var wanted = keepBatchId || (current && batchSelect.options[batchSelect.selectedIndex]
            && batchSelect.options[batchSelect.selectedIndex].dataset.product === String(productSelect.value) ? current : '');
        Array.prototype.forEach.call(batchSelect.options, function (option, index) {
            if (index === 0) { option.hidden = false; return; }
            option.hidden = option.dataset.product !== String(productSelect.value);
        });
        if (wanted && Array.prototype.some.call(batchSelect.options, function (option) {
            return option.value === wanted && !option.hidden;
        })) {
            batchSelect.value = wanted;
        } else {
            batchSelect.value = '';
        }
        updateEffect();
    }
    function fillUnits(keepUnitId) {
        var product = products[String(productSelect.value)];
        unitSelect.innerHTML = '<option value="">Select unit</option>';
        if (!product) { updateEffect(); return; }
        product.units.forEach(function (unit) {
            var option = document.createElement('option');
            option.value = String(unit.unit_id);
            option.textContent = unit.unit_name + ' (' + unit.unit_symbol + ')';
            option.setAttribute('data-conversion', String(unit.conversion_factor));
            unitSelect.appendChild(option);
        });
        if (keepUnitId) { unitSelect.value = String(keepUnitId); }
        updateEffect();
    }
    function updateEffect() {
        if (!effect) { return; }
        var product = products[String(productSelect.value)];
        var unit = selectedUnit();
        var selected = batchSelect && batchSelect.value
            ? batchSelect.options[batchSelect.selectedIndex] : null;
        if (!product || !unit) {
            effect.textContent = 'Select a unit and quantity to see the base-stock deduction.';
            return;
        }
        var factor = Math.max(0.000001, num(unit && unit.conversion_factor));
        var qty = num(qtyInput ? qtyInput.value : 0);
        var base = qty * factor;
        var text = qty.toFixed(2) + ' ' + unit.unit_symbol + ' = ' + base.toFixed(4) + ' ' + product.base_symbol + ' base stock';
        text += ' · ' + packedCount(product, unit).toFixed(2) + ' ' + unit.unit_symbol + ' packs available';
        if (selected && num(selected.dataset.packUnit) > 0 && String(selected.dataset.packUnit) !== String(unitSelect.value)) {
            text += ' · choose the batch pack unit or a bulk batch';
        }
        effect.textContent = text;
    }

    fillUnits(<?= (int) ($values['unit_id'] ?? 0) ?>);
    filterBatches(<?= (int) ($values['batch_id'] ?? 0) ?>);
    productSelect.addEventListener('change', function () { fillUnits(''); filterBatches(''); });
    unitSelect.addEventListener('change', updateEffect);
    if (batchSelect) { batchSelect.addEventListener('change', updateEffect); }
    if (qtyInput) { qtyInput.addEventListener('input', updateEffect); }
})();
</script>
