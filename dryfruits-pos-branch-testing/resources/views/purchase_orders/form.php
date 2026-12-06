<?php include __DIR__ . '/../partials/errors.php'; ?>
<?php
$productOptions = '';
foreach ($products as $product) {
    $productOptions .= '<option value="' . (int) $product['id'] . '"'
        . ' data-price="' . e((string) $product['purchase_price']) . '"'
        . ' data-unit="' . (int) $product['base_unit_id'] . '">'
        . e($product['name']) . ($product['sku'] ? ' (' . e($product['sku']) . ')' : '')
        . '</option>';
}
$unitOptions = '';
foreach ($units as $unit) {
    $unitOptions .= '<option value="' . (int) $unit['id'] . '">' . e($unit['name']) . '</option>';
}
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">New Purchase Order</h4>
        <div class="text-muted small">Prepare an order. Stock is only affected when the order is received.</div>
    </div>
    <a href="<?= e(url('purchase-orders')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e(url('purchase-orders')) ?>" id="orderForm">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Order details</h6></div>
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label">Supplier</label>
                            <select name="supplier_id" class="form-select">
                                <option value="0">Walk-in Supplier</option>
                                <?php foreach ($suppliers as $supplier): ?>
                                    <option value="<?= (int) $supplier['id'] ?>" <?= selected_if($values['supplier_id'] ?? 0, $supplier['id']) ?>><?= e($supplier['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Order date</label>
                            <input type="date" name="order_date" class="form-control" value="<?= e((string) ($values['order_date'] ?? date('Y-m-d'))) ?>" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Expected date</label>
                            <input type="date" name="expected_date" class="form-control" value="<?= e((string) ($values['expected_date'] ?? '')) ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="draft" <?= selected_if($values['status'] ?? 'draft', 'draft') ?>>Draft</option>
                                <option value="ordered" <?= selected_if($values['status'] ?? '', 'ordered') ?>>Ordered</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card panel">
                <div class="panel-head">
                    <h6>Order items</h6>
                    <button type="button" class="btn btn-sm btn-outline-primary"
                            data-add-row-target="#orderItemsBody" data-template="orderItemTemplate">
                        <i class="fa-solid fa-plus me-1"></i>Add item
                    </button>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                        <tr>
                            <th>Product</th>
                            <th style="width:16%">Unit</th>
                            <th style="width:12%">Qty</th>
                            <th style="width:16%">Price</th>
                            <th class="text-end" style="width:16%">Amount</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody id="orderItemsBody">
                        <?php foreach ($values['items'] ?? [] as $index => $item): ?>
                            <tr class="order-item-row">
                                <td>
                                    <select name="items[<?= e((string) $index) ?>][product_id]" class="form-select form-select-sm o-product" required>
                                        <option value="">Select product</option>
                                        <?php foreach ($products as $product): ?>
                                            <option value="<?= (int) $product['id'] ?>"
                                                    data-price="<?= e((string) $product['purchase_price']) ?>"
                                                    data-unit="<?= (int) $product['base_unit_id'] ?>"
                                                    <?= selected_if($item['product_id'] ?? 0, $product['id']) ?>><?= e($product['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <select name="items[<?= e((string) $index) ?>][unit_id]" class="form-select form-select-sm">
                                        <?php foreach ($units as $unit): ?>
                                            <option value="<?= (int) $unit['id'] ?>" <?= selected_if($item['unit_id'] ?? 0, $unit['id']) ?>><?= e($unit['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input type="number" step="0.0001" min="0.0001" name="items[<?= e((string) $index) ?>][quantity]" class="form-control form-control-sm o-qty" value="<?= e((string) ($item['quantity'] ?? '1')) ?>" required></td>
                                <td><input type="number" step="0.01" min="0" name="items[<?= e((string) $index) ?>][unit_price]" class="form-control form-control-sm o-price" value="<?= e((string) ($item['unit_price'] ?? '0')) ?>" required></td>
                                <td class="o-total text-end fw-semibold">0.00</td>
                                <td><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Order summary</h6></div>
                <div class="panel-body">
                    <table class="table table-sm mb-3">
                        <tr class="table-active"><td class="fw-bold">Order total</td><td class="text-end fw-bold fs-5" id="orderTotal">0.00</td></tr>
                    </table>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="3" maxlength="500"><?= e((string) ($values['notes'] ?? '')) ?></textarea>
                    </div>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary" data-shortcut-save>
                            <i class="fa-solid fa-floppy-disk me-1"></i>Save Purchase Order
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<template id="orderItemTemplate">
    <tr class="order-item-row">
        <td>
            <select name="items[__INDEX__][product_id]" class="form-select form-select-sm o-product" required>
                <option value="">Select product</option>
                <?= $productOptions ?>
            </select>
        </td>
        <td>
            <select name="items[__INDEX__][unit_id]" class="form-select form-select-sm">
                <?= $unitOptions ?>
            </select>
        </td>
        <td><input type="number" step="0.0001" min="0.0001" name="items[__INDEX__][quantity]" class="form-control form-control-sm o-qty" value="1" required></td>
        <td><input type="number" step="0.01" min="0" name="items[__INDEX__][unit_price]" class="form-control form-control-sm o-price" value="0" required></td>
        <td class="o-total text-end fw-semibold">0.00</td>
        <td><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
    </tr>
</template>

<script>
(function () {
    'use strict';
    var form = document.getElementById('orderForm');
    if (!form) { return; }
    function num(el) { return parseFloat(el && el.value) || 0; }
    function refresh() {
        var total = 0;
        form.querySelectorAll('.order-item-row').forEach(function (row) {
            var line = num(row.querySelector('.o-qty')) * num(row.querySelector('.o-price'));
            var cell = row.querySelector('.o-total');
            if (cell) { cell.textContent = line.toFixed(2); }
            total += line;
        });
        document.getElementById('orderTotal').textContent = total.toFixed(2);
    }
    form.addEventListener('input', refresh);
    form.addEventListener('change', function (event) {
        var product = event.target.closest('.o-product');
        if (product) {
            var option = product.options[product.selectedIndex];
            if (option && option.value) {
                var row = product.closest('tr');
                var price = row.querySelector('.o-price');
                if (price && num(price) === 0) { price.value = option.getAttribute('data-price') || '0'; }
                var unit = row.querySelector('select[name$="[unit_id]"]');
                if (unit && option.getAttribute('data-unit')) { unit.value = option.getAttribute('data-unit'); }
            }
        }
        refresh();
    });
    refresh();
})();
</script>
