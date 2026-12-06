<?php include __DIR__ . '/../partials/errors.php'; ?>
<?php
$productData = [];
foreach ($products ?? [] as $product) {
    $productData[(string) $product['id']] = [
        'name' => (string) $product['name'],
        'units' => $product['units'],
    ];
}
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0"><?= !empty($isHub) ? 'Dispatch Branch Stock' : 'Return Stock to Head Office' ?></h4>
        <div class="text-muted small"><?= !empty($isHub) ? 'Hub to branch' : 'Your branch to the head office' ?>. Stock passes through In Transit until the destination receives it.</div>
    </div>
    <a href="<?= e(url('branches/transfers')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
</div>

<form method="post" action="<?= e(url('branches/transfers')) ?>" id="branchTransferForm">
    <?= csrf_field() ?>
    <div class="card panel mb-3">
        <div class="panel-head"><h6 class="mb-0">Transfer details</h6></div>
        <div class="panel-body"><div class="row g-3">
            <div class="col-md-3">
                <label class="form-label">From location <span class="text-danger">*</span></label>
                <select name="from_location_id" id="branchFromLocation" class="form-select" required>
                    <?php foreach ($fromOptions as $location): ?>
                        <option value="<?= (int) $location['id'] ?>" <?= selected_if($values['from_location_id'] ?? 0, $location['id']) ?>>
                            <?= e((string) $location['name']) ?> (<?= e(ucfirst((string) $location['type'])) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">To location <span class="text-danger">*</span></label>
                <select name="to_location_id" class="form-select" required>
                    <option value="">Select destination</option>
                    <?php foreach ($toOptions as $location): ?>
                        <option value="<?= (int) $location['id'] ?>" <?= selected_if($values['to_location_id'] ?? 0, $location['id']) ?>>
                            <?= e((string) $location['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3"><label class="form-label">Transfer date <span class="text-danger">*</span></label>
                <input type="date" name="transfer_date" class="form-control" required value="<?= e((string) ($values['transfer_date'] ?? date('Y-m-d'))) ?>"></div>
            <div class="col-md-3"><label class="form-label">Notes</label>
                <input type="text" name="notes" class="form-control" maxlength="255" value="<?= e((string) ($values['notes'] ?? '')) ?>"></div>
        </div></div>
    </div>

    <div class="card panel">
        <div class="panel-head d-flex justify-content-between align-items-center">
            <h6 class="mb-0">Transfer rows</h6>
            <button type="button" class="btn btn-sm btn-outline-primary" data-add-row-target="#branchTransferRows" data-template="branchTransferRowTemplate">
                <i class="fa-solid fa-plus me-1"></i>Add row
            </button>
        </div>
        <div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th style="min-width:220px">Product</th><th style="min-width:180px">Unit</th><th class="text-end" style="width:160px">Quantity</th><th></th></tr></thead>
            <tbody id="branchTransferRows">
            <?php foreach ($values['rows'] ?? [] as $index => $row): ?>
                <tr class="branch-transfer-row" data-unit="<?= e((string) ($row['unit_id'] ?? '')) ?>">
                    <td><select name="items[<?= e((string) $index) ?>][product_id]" class="form-select form-select-sm js-branch-product" required>
                        <option value="">Select product</option>
                        <?php foreach ($products as $product): ?>
                            <option value="<?= (int) $product['id'] ?>" <?= selected_if($row['product_id'] ?? 0, $product['id']) ?>><?= e((string) $product['name']) ?></option>
                        <?php endforeach; ?>
                    </select></td>
                    <td><select name="items[<?= e((string) $index) ?>][unit_id]" class="form-select form-select-sm js-branch-unit" required><option value="">Select unit</option></select></td>
                    <td><input type="number" step="0.0001" min="0.0001" name="items[<?= e((string) $index) ?>][quantity]" class="form-control form-control-sm text-end" required value="<?= e((string) ($row['quantity'] ?? '')) ?>"></td>
                    <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row><i class="fa-solid fa-xmark"></i></button></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <div class="panel-body border-top"><button type="submit" class="btn btn-primary"><i class="fa-solid fa-truck-arrow-right me-1"></i><?= !empty($isHub) ? 'Dispatch stock' : 'Return stock to head office' ?></button></div>
    </div>
</form>

<template id="branchTransferRowTemplate">
    <tr class="branch-transfer-row">
        <td><select name="items[__INDEX__][product_id]" class="form-select form-select-sm js-branch-product" required>
            <option value="">Select product</option>
            <?php foreach ($products as $product): ?>
                <option value="<?= (int) $product['id'] ?>"><?= e((string) $product['name']) ?></option>
            <?php endforeach; ?>
        </select></td>
        <td><select name="items[__INDEX__][unit_id]" class="form-select form-select-sm js-branch-unit" required><option value="">Select unit</option></select></td>
        <td><input type="number" step="0.0001" min="0.0001" name="items[__INDEX__][quantity]" class="form-control form-control-sm text-end" required></td>
        <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row><i class="fa-solid fa-xmark"></i></button></td>
    </tr>
</template>

<script>
(function () {
    var products = <?= json_encode($productData, $jsonFlags) ?>;
    var tbody = document.getElementById('branchTransferRows');
    if (!tbody) { return; }

    function hydrate(row) {
        var productId = String(row.querySelector('.js-branch-product').value);
        var select = row.querySelector('.js-branch-unit');
        var wanted = row.getAttribute('data-unit') || '';
        select.innerHTML = '<option value="">Select unit</option>';
        var product = products[productId];
        if (product) {
            product.units.forEach(function (unit) {
                var option = document.createElement('option');
                option.value = String(unit.unit_id);
                option.textContent = unit.unit_name + ' (' + unit.unit_symbol + ')';
                select.appendChild(option);
            });
        }
        if (wanted) { select.value = wanted; }
        if (!select.value && product && product.units.length > 0) {
            select.value = String(product.units[0].unit_id);
        }
        row.removeAttribute('data-unit');
    }

    tbody.addEventListener('change', function (event) {
        if (event.target.classList.contains('js-branch-product')) {
            hydrate(event.target.closest('.branch-transfer-row'));
        }
    });
    tbody.addEventListener('click', function (event) {
        if (event.target.closest('[data-remove-row]')) {
            var row = event.target.closest('.branch-transfer-row');
            if (tbody.querySelectorAll('.branch-transfer-row').length > 1) { row.remove(); }
        }
    });
    document.querySelectorAll('.branch-transfer-row').forEach(hydrate);
})();
</script>
