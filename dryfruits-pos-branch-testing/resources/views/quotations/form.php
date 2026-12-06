<?php include __DIR__ . '/../partials/errors.php'; ?>
<?php $isEdit = (int) ($values['id'] ?? 0) > 0; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0"><?= $isEdit ? 'Edit Quotation' : 'New Quotation' ?></h4>
        <div class="text-muted small">Item-level discounts and bill discount are calculated with GST.</div>
    </div>
    <a href="<?= e(url('quotations')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e(url($isEdit ? 'quotations/' . (int) $values['id'] . '/edit' : 'quotations')) ?>">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Quotation details</h6></div>
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Customer</label>
                            <select name="customer_id" class="form-select">
                                <option value="0">Cash Sales</option>
                                <?php foreach ($customers as $customer): ?>
                                    <option value="<?= (int) $customer['id'] ?>" <?= selected_if($values['customer_id'] ?? 0, $customer['id']) ?>>
                                        <?= e($customer['name']) ?><?= $customer['phone'] ? ' - ' . e($customer['phone']) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Quotation date</label>
                            <input type="date" name="quotation_date" class="form-control" value="<?= e((string) ($values['quotation_date'] ?? date('Y-m-d'))) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Expiry date</label>
                            <input type="date" name="expiry_date" class="form-control" value="<?= e((string) ($values['expiry_date'] ?? '')) ?>">
                        </div>
                    </div>
                </div>
            </div>

            <div class="card panel">
                <div class="panel-head">
                    <h6>Items</h6>
                    <button type="button" class="btn btn-sm btn-outline-primary"
                            data-add-row-target="#quotationItemsBody" data-template="quotationItemTemplate">
                        <i class="fa-solid fa-plus me-1"></i>Add item
                    </button>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                        <tr>
                            <th style="width:38%">Product</th>
                            <th style="width:14%">Qty</th>
                            <th style="width:18%">Sale price</th>
                            <th style="width:14%">Disc %</th>
                            <th style="width:16%">Amount</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody id="quotationItemsBody">
                        <?php foreach ($values['items'] ?? [] as $index => $item): ?>
                            <tr class="quotation-item-row">
                                <td>
                                    <select name="items[<?= e((string) $index) ?>][product_id]" class="form-select form-select-sm q-product" required>
                                        <option value="">Select product</option>
                                        <?php foreach ($products as $product): ?>
                                            <option value="<?= (int) $product['id'] ?>"
                                                    data-price="<?= e((string) $product['retail_price']) ?>"
                                                    <?= selected_if($item['product_id'] ?? 0, $product['id']) ?>>
                                                <?= e($product['name']) ?><?= $product['sku'] ? ' (' . e($product['sku']) . ')' : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input type="number" step="0.0001" min="0.0001" name="items[<?= e((string) $index) ?>][quantity]" class="form-control form-control-sm q-qty" value="<?= e((string) ($item['quantity'] ?? '1')) ?>" required></td>
                                <td><input type="number" step="0.01" min="0" name="items[<?= e((string) $index) ?>][unit_price]" class="form-control form-control-sm q-price" value="<?= e((string) ($item['unit_price'] ?? '0')) ?>" required></td>
                                <td><input type="number" step="0.01" min="0" max="100" name="items[<?= e((string) $index) ?>][discount_percent]" class="form-control form-control-sm q-disc" value="<?= e((string) ($item['discount_percent'] ?? '0')) ?>"></td>
                                <td class="q-line-total text-end fw-semibold">0.00</td>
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
                <div class="panel-head"><h6>Totals</h6></div>
                <div class="panel-body">
                    <div class="mb-2">
                        <label class="form-label">Bill discount (amount)</label>
                        <input type="number" step="0.01" min="0" name="bill_discount" id="quotationBillDiscount" class="form-control" value="<?= e((string) ($values['bill_discount'] ?? '0')) ?>">
                    </div>
                    <table class="table table-sm mb-0">
                        <tr><td class="text-muted">Items total</td><td class="text-end" id="quotationSubtotal">0.00</td></tr>
                        <tr class="table-active"><td class="fw-bold">Estimated total</td><td class="text-end fw-bold fs-5" id="quotationTotal">0.00</td></tr>
                    </table>
                    <div class="form-text mt-2">Final total includes GST and is calculated when the quotation is saved.</div>
                </div>
            </div>

            <div class="card panel mb-3">
                <div class="panel-head"><h6>Notes</h6></div>
                <div class="panel-body">
                    <textarea name="notes" class="form-control" rows="3" maxlength="500"><?= e((string) ($values['notes'] ?? '')) ?></textarea>
                </div>
            </div>

            <div class="card panel">
                <div class="panel-body d-grid">
                    <button type="submit" class="btn btn-primary" data-shortcut-save>
                        <i class="fa-solid fa-floppy-disk me-1"></i><?= $isEdit ? 'Update Quotation' : 'Save Quotation' ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<template id="quotationItemTemplate">
    <tr class="quotation-item-row">
        <td>
            <select name="items[__INDEX__][product_id]" class="form-select form-select-sm q-product" required>
                <option value="">Select product</option>
                <?php foreach ($products as $product): ?>
                    <option value="<?= (int) $product['id'] ?>" data-price="<?= e((string) $product['retail_price']) ?>">
                        <?= e($product['name']) ?><?= $product['sku'] ? ' (' . e($product['sku']) . ')' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </td>
        <td><input type="number" step="0.0001" min="0.0001" name="items[__INDEX__][quantity]" class="form-control form-control-sm q-qty" value="1" required></td>
        <td><input type="number" step="0.01" min="0" name="items[__INDEX__][unit_price]" class="form-control form-control-sm q-price" value="0" required></td>
        <td><input type="number" step="0.01" min="0" max="100" name="items[__INDEX__][discount_percent]" class="form-control form-control-sm q-disc" value="0"></td>
        <td class="q-line-total text-end fw-semibold">0.00</td>
        <td><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
    </tr>
</template>

<script>
(function () {
    'use strict';
    var form = document.querySelector('form[action*="quotation"]');
    if (!form) { return; }
    function num(v) { var n = parseFloat(v); return isFinite(n) ? n : 0; }
    function recalc() {
        var subtotal = 0;
        form.querySelectorAll('.quotation-item-row').forEach(function (row) {
            var qty = num(row.querySelector('.q-qty').value);
            var price = num(row.querySelector('.q-price').value);
            var disc = num(row.querySelector('.q-disc').value);
            var gross = Math.round(qty * price * 100) / 100;
            var amount = Math.round(gross * (1 - Math.min(100, Math.max(0, disc)) / 100) * 100) / 100;
            var cell = row.querySelector('.q-line-total');
            if (cell) { cell.textContent = amount.toFixed(2); }
            subtotal += amount;
        });
        var bill = Math.max(0, num(document.getElementById('quotationBillDiscount').value));
        var total = Math.max(0, subtotal - bill);
        document.getElementById('quotationSubtotal').textContent = subtotal.toFixed(2);
        document.getElementById('quotationTotal').textContent = total.toFixed(2);
    }
    form.addEventListener('input', function (e) {
        if (e.target.matches('.q-qty, .q-price, .q-disc, #quotationBillDiscount')) { recalc(); }
    });
    form.addEventListener('change', function (e) {
        if (e.target.matches('.q-product')) {
            var row = e.target.closest('.quotation-item-row');
            var option = e.target.selectedIndex > 0 ? e.target.options[e.target.selectedIndex] : null;
            var price = row.querySelector('.q-price');
            if (option && price && num(price.value) <= 0) { price.value = option.getAttribute('data-price') || '0'; }
            recalc();
        }
    });
    recalc();
})();
</script>
