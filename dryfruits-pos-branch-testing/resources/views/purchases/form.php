<?php include __DIR__ . '/../partials/errors.php'; ?>
<?php
$shopName = (string) ($shop['shop_name'] ?? 'Sri Raani Dry Fruits Traders');
$quickNewItemButtonHtml = !empty($canCreateProducts)
    ? '<button type="button" class="btn btn-sm btn-outline-secondary p-new-item" data-new-item title="Create new item" aria-label="Create new item"><i class="fa-solid fa-plus"></i></button>'
    : '';
$productOptionsHtml = static function ($selectedProductId) use ($products): string {
    $html = '<option value="">Select product</option>';
    foreach ($products as $product) {
        $html .= '<option value="' . (int) $product['id'] . '"'
            . ' data-price="' . e((string) $product['purchase_price']) . '"'
            . ' data-purchase-price="' . e((string) $product['purchase_price']) . '"'
            . ' data-retail-price="' . e((string) ($product['retail_price'] ?? '0')) . '"'
            . ' data-wholesale-price="' . e((string) ($product['wholesale_price'] ?? '0')) . '"'
            . ' data-sku="' . e((string) ($product['sku'] ?? '')) . '"'
            . ' data-barcode="' . e((string) ($product['barcode'] ?? '')) . '"'
            . ' data-stock="0"'
            . ' data-unit="' . (int) $product['base_unit_id'] . '"'
            . ' data-gst="' . e((string) $product['gst_percent']) . '"'
            . selected_if($selectedProductId, $product['id']) . '>'
            . e($product['name']) . ($product['sku'] ? ' (' . e($product['sku']) . ')' : '')
            . '</option>';
    }
    return $html;
};
$unitOptions = '';
foreach ($units as $unit) {
    $unitOptions .= '<option value="' . (int) $unit['id'] . '">' . e($unit['name']) . '</option>';
}
?>

<div class="bill-entry">
    <div class="bill-entry-shell">
        <div class="bill-entry-topbar">
            <span><i class="fa-solid fa-store me-1"></i><strong><?= e($shopName) ?></strong></span>
            <span id="purchaseBillTypeLabel">
                <?php if ((string) ($values['gst_applicable'] ?? '1') === '0' || empty($gstEnabled)): ?>
                    <i class="fa-solid fa-file-invoice me-1"></i>Non-GST bill
                <?php elseif (!empty($shop['gstin'])): ?>
                    <i class="fa-solid fa-file-invoice me-1"></i>GSTIN <?= e((string) $shop['gstin']) ?>
                <?php else: ?>
                    <i class="fa-solid fa-file-invoice me-1"></i>GST bill
                <?php endif; ?>
            </span>
        </div>

        <div class="bill-entry-head">
            <div class="bill-brand">
                <span class="bill-brand-mark">SR</span>
                <div>
                    <strong>Purchase Bill</strong>
                    <small><?= (int) ($values['id'] ?? 0) > 0 ? 'Edit purchase entry' : 'New purchase entry' ?></small>
                </div>
            </div>
            <div class="bill-doc-title">
                <small>Purchase</small>
                <strong># <?= e((string) ($billNumberPreview ?? '')) ?></strong>
            </div>
            <div class="bill-head-actions">
                <label class="visually-hidden" for="purchaseGstApplicable">GST billing</label>
                <select id="purchaseGstApplicable" class="form-select form-select-sm w-auto"
                        aria-label="GST billing">
                    <option value="1" <?= selected_if($values['gst_applicable'] ?? '1', 1) ?>>GST bill</option>
                    <option value="0" <?= selected_if($values['gst_applicable'] ?? '1', 0) ?>>Non-GST bill</option>
                </select>
                <span class="badge text-bg-light border d-none d-md-inline-block">Ctrl+S to save</span>
                <a href="<?= e(url('purchases')) ?>" class="btn btn-sm btn-bill-secondary">
                    <i class="fa-solid fa-arrow-left me-1"></i>Purchase list
                </a>
            </div>
        </div>

        <form method="post" action="<?= (int) ($values['id'] ?? 0) > 0 ? e(url('purchases/' . (int) $values['id'] . '/edit')) : e(url('purchases')) ?>" id="purchaseForm" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="gst_applicable" id="purchaseGstApplicableValue" value="<?= e((string) ($values['gst_applicable'] ?? '1')) ?>">

            <div class="bill-meta-grid">
                <div class="bill-field">
                    <label for="purchaseSupplier">Purchase party</label>
                    <select name="supplier_id" id="purchaseSupplier" class="form-select">
                        <option value="0">Walk-in Supplier</option>
                        <?php foreach ($suppliers as $supplier): ?>
                            <option value="<?= (int) $supplier['id'] ?>"
                                    data-supplier-state="<?= e((string) ($supplier['state_code'] ?? '')) ?>"
                                    data-supplier-gstin="<?= e((string) ($supplier['gstin'] ?? '')) ?>"
                                    <?= selected_if($values['supplier_id'] ?? 0, $supplier['id']) ?>>
                                <?= e($supplier['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="bill-field">
                    <label for="purchaseSupplierBillNo">Supplier bill no.</label>
                    <input type="text" name="supplier_bill_no" id="purchaseSupplierBillNo" class="form-control" maxlength="100"
                           placeholder="Supplier's own bill/invoice number" value="<?= e((string) ($values['supplier_bill_no'] ?? '')) ?>">
                </div>
                <div class="bill-field">
                    <label for="purchaseDate">Bill date</label>
                    <input type="date" name="purchase_date" id="purchaseDate" class="form-control"
                           value="<?= e((string) ($values['purchase_date'] ?? date('Y-m-d'))) ?>" required>
                </div>
                <div class="bill-field">
                    <label for="purchaseState">State of supply</label>
                    <input type="text" name="place_of_supply" id="purchaseState" class="form-control" maxlength="10"
                           placeholder="33" value="<?= e((string) ($values['place_of_supply'] ?? '')) ?>">
                    <div class="form-text">Filled from the selected supplier's GSTIN state.</div>
                </div>
                <div class="bill-field">
                    <label for="purchaseStatus">Bill status</label>
                    <select name="status" id="purchaseStatus" class="form-select">
                        <option value="received" <?= selected_if($values['status'] ?? 'received', 'received') ?>>Received</option>
                        <option value="draft" <?= selected_if($values['status'] ?? '', 'draft') ?>>Draft</option>
                    </select>
                </div>
            </div>

            <div class="bill-grid">
                <div class="bill-main">
                    <div class="bill-section-head">
                        <h6><i class="fa-solid fa-boxes-stacked me-1"></i>Item details
                            <span id="purchaseQuickItemStatus" class="small text-success ms-2" role="status"></span>
                        </h6>
                        <div class="d-flex gap-2 align-items-center">
                            <?php if (!empty($canCreateProducts)): ?>
                            <?php endif; ?>
                            <button type="button" class="btn btn-bill-add"
                                    data-add-row-target="#purchaseItemsBody" data-template="purchaseItemTemplate">
                                <i class="fa-solid fa-plus me-1"></i>Add row
                            </button>
                        </div>
                    </div>

                    <div class="bill-items-wrap">
                        <table class="table bill-items-table align-middle mb-0">
                            <thead>
                            <tr>
                                <th style="width:32%">Item</th>
                                <th class="text-end" style="width:7%">Qty</th>
                                <th class="text-end" style="width:10%">Price</th>
                                <th style="width:8%">Unit</th>
                                <th class="text-end" style="width:7%">Disc%</th>
                                <th style="width:8%">GST%</th>
                                <th style="width:10%">Mode</th>
                                <th class="text-end" style="width:12%">Amount</th>
                                <th style="width:4%"></th>
                            </tr>
                            </thead>
                            <tbody id="purchaseItemsBody">
                            <?php foreach ($values['items'] ?? [] as $index => $item): ?>
                                <tr class="purchase-item-row">
                                    <td class="bill-product-cell">
                                        <div class="bill-product-field">
                                            <input type="text" name="items[<?= e((string) $index) ?>][name]" class="form-control form-control-sm bill-product-search p-name"
                                                   placeholder="Search or type item name" aria-label="Item name" autocomplete="off" required
                                                   value="<?= e((string) ($item['name'] ?? ($item['product_name'] ?? ''))) ?>">
                                            <div class="bill-product-suggestions" role="listbox" hidden></div>
                                            <select name="items[<?= e((string) $index) ?>][product_id]" class="form-select form-select-sm p-product d-none"
                                                    aria-hidden="true" tabindex="-1">
                                                <?= $productOptionsHtml($item['product_id'] ?? 0) ?>
                                            </select>
                                            <?= $quickNewItemButtonHtml ?>
                                            <input type="hidden" name="items[<?= e((string) $index) ?>][sku]" class="p-sku" value="<?= e((string) ($item['sku'] ?? '')) ?>">
                                            <input type="hidden" name="items[<?= e((string) $index) ?>][barcode]" class="p-barcode" value="<?= e((string) ($item['barcode'] ?? '')) ?>">
                                            <input type="hidden" name="items[<?= e((string) $index) ?>][hsn_code]" class="p-hsn" value="<?= e((string) ($item['hsn_code'] ?? '')) ?>">
                                        </div>
                                        <div class="bill-subfields">
                                            <input type="text" name="items[<?= e((string) $index) ?>][batch_no]" class="form-control form-control-sm"
                                                   placeholder="Batch no." value="<?= e((string) ($item['batch_no'] ?? '')) ?>">
                                            <input type="date" name="items[<?= e((string) $index) ?>][expiry_date]" class="form-control form-control-sm"
                                                   aria-label="Best before" value="<?= e((string) ($item['expiry_date'] ?? '')) ?>">
                                        </div>
                                    </td>
                                    <td><input type="number" step="0.0001" min="0.0001" name="items[<?= e((string) $index) ?>][quantity]" class="form-control form-control-sm p-qty text-end" value="<?= e((string) ($item['quantity'] ?? '1')) ?>" required></td>
                                    <td><input type="number" step="0.01" min="0" name="items[<?= e((string) $index) ?>][unit_price]" class="form-control form-control-sm p-price text-end" value="<?= e((string) ($item['unit_price'] ?? '0')) ?>" required></td>
                                    <td>
                                        <select name="items[<?= e((string) $index) ?>][unit_id]" class="form-select form-select-sm p-unit">
                                            <?php foreach ($units as $unit): ?>
                                                <option value="<?= (int) $unit['id'] ?>" <?= selected_if($item['unit_id'] ?? 0, $unit['id']) ?>><?= e($unit['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td><input type="number" step="0.01" min="0" max="100" name="items[<?= e((string) $index) ?>][discount_percent]" class="form-control form-control-sm p-disc text-end" value="<?= e((string) ($item['discount_percent'] ?? '0')) ?>"></td>
                                    <td>
                                        <?php $gSel = (string)($item['gst_percent'] ?? '0'); ?>
                                        <select name="items[<?= e((string) $index) ?>][gst_percent]" class="form-select form-select-sm p-gst">
                                            <?php foreach (['0','5','12','18','28'] as $g): ?>
                                                <option value="<?= $g ?>" <?= $gSel===$g?'selected':'' ?>><?= $g ?>%</option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="small text-muted p-gst-split"></div>
                                    </td>
                                    <td>
                                        <?php $mSel = (string)($item['price_inclusive'] ?? '0'); ?>
                                        <select name="items[<?= e((string) $index) ?>][price_inclusive]" class="form-select form-select-sm p-mode">
                                            <option value="0" <?= $mSel==='0'?'selected':'' ?>>Excl. GST</option>
                                            <option value="1" <?= $mSel==='1'?'selected':'' ?>>Incl. GST</option>
                                        </select>
                                    </td>
                                    <td class="p-line-total bill-line-total">0.00</td>
                                    <td><button type="button" class="btn btn-sm btn-outline-danger bill-remove-btn" data-remove-row title="Remove row"><i class="fa-solid fa-xmark"></i></button></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="bill-strip">
                        <i class="fa-solid fa-circle-info"></i> Type item name, unit, qty and price. Missing products are created/updated automatically when you save purchase.
                        Batch and best-before details apply to stock when the bill status is <strong>Received</strong>.
                    </div>

                    <div class="bill-terms">
                        <label for="purchaseTerms">Terms &amp; conditions / Notes</label>
                        <textarea name="notes" id="purchaseTerms" class="form-control" rows="2" maxlength="500"
                                  placeholder="Payment terms, delivery instructions or supplier notes"><?= e((string) ($values['notes'] ?? '')) ?></textarea>
                        <?php if ((int) ($values['id'] ?? 0) === 0): ?>
                        <div class="mt-2 border rounded p-2 bg-light-subtle">
                            <label for="supplierBill" class="form-label small mb-1 fw-semibold">Supplier bill (PDF, CSV, Excel)</label>
                            <input type="file" name="supplier_bill" id="supplierBill" class="form-control form-control-sm"
                                   accept=".pdf,.csv,.xls,.xlsx,application/pdf,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
                            <div class="form-text">To auto-fill supplier/items/GST from the bill, click <strong>Extract &amp; Review</strong>. "Save Purchase" only attaches the file; it does not extract details.</div>
                            <div class="mt-2 d-flex gap-2 flex-wrap">
                                <button type="submit" class="btn btn-sm btn-outline-primary"
                                        formaction="<?= e(url('purchases/import/preview')) ?>"
                                        formmethod="post" formenctype="multipart/form-data"
                                        formnovalidate
                                        onclick="var f=document.getElementById('supplierBill'); if(!f||!f.files.length){ alert('Select a supplier bill file first.'); return false; } f.name='bill_file';">
                                    <i class="fa-solid fa-wand-magic-sparkles me-1"></i>Extract &amp; Review
                                </button>
                                <span class="small text-muted align-self-center">Extract opens editable preview before creating purchase.</span>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <aside class="bill-side">
                    <div class="bill-side-box">
                        <div class="bill-side-title"><i class="fa-solid fa-calculator me-1"></i>Charges</div>
                        <div class="bill-charge-grid">
                            <div>
                                <label class="form-label" for="purchaseBillDiscount">Bill discount</label>
                                <input type="number" step="0.01" min="0" name="bill_discount" id="purchaseBillDiscount" class="form-control" value="<?= e((string) ($values['bill_discount'] ?? '0')) ?>">
                            </div>
                            <div>
                                <label class="form-label" for="purchaseFreight">Freight</label>
                                <input type="number" step="0.01" min="0" name="freight" id="purchaseFreight" class="form-control" value="<?= e((string) ($values['freight'] ?? '0')) ?>">
                            </div>
                            <div>
                                <label class="form-label" for="purchaseCharges">Other charges</label>
                                <input type="number" step="0.01" min="0" name="additional_charges" id="purchaseCharges" class="form-control" value="<?= e((string) ($values['additional_charges'] ?? '0')) ?>">
                            </div>
                        </div>
                    </div>

                    <div class="bill-side-box">
                        <div class="bill-side-title"><i class="fa-solid fa-sack-dollar me-1"></i>Totals</div>
                        <div class="bill-total-row"><span>Items total</span><span id="purchaseSubtotal">0.00</span></div>
                        <div class="bill-total-row"><span>Freight &amp; charges</span><span id="purchaseExtra">0.00</span></div>
                        <div class="bill-total-row"><span>Round off</span><span id="purchaseRoundOff">0.00</span></div>
                        <div class="bill-total-grand"><span>Estimated total</span><strong id="purchaseTotal">0.00</strong></div>
                        <div class="bill-hint mt-2" id="purchaseTaxHint"><?= (string) ($values['gst_applicable'] ?? '1') === '0' || empty($gstEnabled) ? 'Non-GST bill: no tax is added. Round-off is calculated when the purchase is saved.' : 'Excl. GST: GST is added to the purchase price. Incl. GST: change GST% to replace the price, then GST is kept inside the amount. Round-off is calculated when the purchase is saved.' ?></div>
                    </div>

                    <div class="bill-actions">
                        <button type="submit" class="btn btn-bill-primary btn-lg" data-shortcut-save>
                            <i class="fa-solid fa-floppy-disk me-1"></i><?= (int) ($values['id'] ?? 0) > 0 ? 'Update Purchase' : 'Save Purchase' ?>
                        </button>
                    </div>
                </aside>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../partials/item_quick_modal.php'; ?>

<template id="purchaseItemTemplate">
    <tr class="purchase-item-row">
        <td class="bill-product-cell">
            <div class="bill-product-field">
                <input type="text" name="items[__INDEX__][name]" class="form-control form-control-sm bill-product-search p-name"
                       placeholder="Search or type item name" aria-label="Item name" autocomplete="off" required>
                <div class="bill-product-suggestions" role="listbox" hidden></div>
                <select name="items[__INDEX__][product_id]" class="form-select form-select-sm p-product d-none"
                        aria-hidden="true" tabindex="-1">
                    <?= $productOptionsHtml(0) ?>
                </select>
                <?= $quickNewItemButtonHtml ?>
                <input type="hidden" name="items[__INDEX__][sku]" class="p-sku" value="">
                <input type="hidden" name="items[__INDEX__][barcode]" class="p-barcode" value="">
                <input type="hidden" name="items[__INDEX__][hsn_code]" class="p-hsn" value="">
            </div>
            <div class="bill-subfields">
                <input type="text" name="items[__INDEX__][batch_no]" class="form-control form-control-sm" placeholder="Batch no.">
                <input type="date" name="items[__INDEX__][expiry_date]" class="form-control form-control-sm" aria-label="Best before">
            </div>
        </td>
        <td><input type="number" step="0.0001" min="0.0001" name="items[__INDEX__][quantity]" class="form-control form-control-sm p-qty text-end" value="1" required></td>
        <td><input type="number" step="0.01" min="0" name="items[__INDEX__][unit_price]" class="form-control form-control-sm p-price text-end" value="0" required></td>
        <td>
            <select name="items[__INDEX__][unit_id]" class="form-select form-select-sm p-unit">
                <?= $unitOptions ?>
            </select>
        </td>
        <td><input type="number" step="0.01" min="0" max="100" name="items[__INDEX__][discount_percent]" class="form-control form-control-sm p-disc text-end" value="0"></td>
        <td><select name="items[__INDEX__][gst_percent]" class="form-select form-select-sm p-gst"><option value="0">0%</option><option value="5">5%</option><option value="12">12%</option><option value="18">18%</option><option value="28">28%</option></select><div class="small text-muted p-gst-split"></div></td>
        <td><select name="items[__INDEX__][price_inclusive]" class="form-select form-select-sm p-mode"><option value="0" selected>Excl. GST</option><option value="1">Incl. GST</option></select></td>
        <td class="p-line-total bill-line-total">0.00</td>
        <td><button type="button" class="btn btn-sm btn-outline-danger bill-remove-btn" data-remove-row title="Remove row"><i class="fa-solid fa-xmark"></i></button></td>
    </tr>
</template>

<script>
(function () {
    'use strict';
    var form = document.getElementById('purchaseForm');
    if (!form) { return; }
    var gstEnabled = <?= json_encode((bool) ($gstEnabled ?? true)) ?>;
    var roundOffEnabled = <?= json_encode((bool) ($roundOff ?? true)) ?>;
    var shopGstin = <?= json_encode((string) ($shop['gstin'] ?? '')) ?>;
    var gstApplicableSelect = document.getElementById('purchaseGstApplicable');
    var gstApplicableValue = document.getElementById('purchaseGstApplicableValue');
    var billTypeLabel = document.getElementById('purchaseBillTypeLabel');
    var taxHint = document.getElementById('purchaseTaxHint');

    function num(el) { return parseFloat(el && el.value ? el.value : (typeof el==='number'?el:0)) || 0; }
    function round2(value) { return Math.round((parseFloat(value) || 0) * 100) / 100; }
    function roundBill(value) {
        var cents = Math.round((parseFloat(value) || 0) * 100);
        var rupees = Math.floor(cents / 100);
        var paise = cents - (rupees * 100);
        return rupees + (paise >= 50 ? 1 : 0);
    }
    function elNum(row, sel) { var el=row.querySelector(sel); return parseFloat(el?el.value:0)||0; }
    function gstApplicable() { return !(gstApplicableSelect && gstApplicableSelect.value === '0'); }
    function rowGst(row) { return gstApplicable() ? elNum(row, '.p-gst') : 0; }
    function isInclusive(row) {
        var mode = row ? row.querySelector('.p-mode') : null;
        return gstApplicable() && !!mode && mode.value === '1';
    }
    function netFromDisplay(display, gst, inclusive) {
        var value = Math.max(0, parseFloat(display) || 0);
        return inclusive && gst > -100 ? value * 100 / (100 + gst) : value;
    }
    function displayFromNet(net, gst, inclusive) {
        return Math.max(0, parseFloat(net) || 0) * (inclusive ? (100 + gst) / 100 : 1);
    }
    function setBaseFromPrice(row) {
        if (!row) { return; }
        var input = row.querySelector('.p-price');
        if (!input) { return; }
        row.dataset.basePrice = netFromDisplay(num(input), rowGst(row), isInclusive(row)).toFixed(6);
    }
    function replacePriceFromBase(row) {
        if (!row) { return; }
        var input = row.querySelector('.p-price');
        var base = parseFloat(row.dataset.basePrice || '0');
        if (!input || !isFinite(base)) { return; }
        input.value = displayFromNet(base, rowGst(row), isInclusive(row)).toFixed(2);
        input.dataset.autoPrice = '0';
    }
    function syncBillTypeLabel() {
        if (billTypeLabel) {
            if (!gstEnabled || !gstApplicable()) billTypeLabel.textContent = 'Non-GST bill';
            else if (shopGstin !== '') billTypeLabel.textContent = 'GSTIN ' + shopGstin;
            else billTypeLabel.textContent = 'GST bill';
        }
        if (taxHint) {
            taxHint.textContent = (!gstEnabled || !gstApplicable())
                ? 'Non-GST bill: no tax is added.'
                : 'Excl. GST adds GST to the purchase price. Incl. GST recalculates the price when GST% changes; CGST/SGST or IGST is decided on save.';
        }
        if (gstApplicableValue) gstApplicableValue.value = gstApplicable() ? '1' : '0';
        form.querySelectorAll('.p-gst,.p-mode').forEach(function(el){ el.disabled = !gstApplicable(); });
    }
    function refresh() {
        var subtotal = 0, taxTotal = 0;
        form.querySelectorAll('.purchase-item-row').forEach(function (row) {
            var qty = elNum(row,'.p-qty');
            var price = elNum(row,'.p-price');
            var disc = Math.min(100, Math.max(0, elNum(row,'.p-disc')));
            var gstPct = rowGst(row);
            var inclusive = isInclusive(row);
            var gross = qty * price;
            var afterDisc = gross * (1 - disc / 100);
            var taxable = afterDisc, tax = 0;
            if (gstPct > 0 && afterDisc > 0) {
                if (inclusive) { taxable = afterDisc * 100 / (100 + gstPct); tax = afterDisc - taxable; }
                else { taxable = afterDisc; tax = taxable * gstPct / 100; }
            }
            var lineTotal = taxable + tax;
            var cell = row.querySelector('.p-line-total');
            if (cell) cell.textContent = lineTotal.toFixed(2);
            var split = row.querySelector('.p-gst-split');
            if (split) split.textContent = gstPct > 0 ? ('CGST '+(gstPct/2)+'% + SGST '+(gstPct/2)+'%') : '';
            subtotal += taxable; taxTotal += tax;
        });
        var billDiscount = num(document.getElementById('purchaseBillDiscount'));
        var freight = num(document.getElementById('purchaseFreight'));
        var charges = num(document.getElementById('purchaseCharges'));
        var beforeRound = round2(Math.max(0, subtotal - Math.min(billDiscount, subtotal)) + taxTotal + freight + charges);
        var roundedTotal = roundBill(beforeRound);
        var roundOff = roundOffEnabled ? round2(roundedTotal - beforeRound) : 0;
        var total = roundOffEnabled ? roundedTotal : beforeRound;
        var subEl=document.getElementById('purchaseSubtotal'); if(subEl) subEl.textContent = subtotal.toFixed(2);
        var taxEl=document.getElementById('purchaseTax'); if(taxEl) taxEl.textContent = taxTotal.toFixed(2);
        var extraEl=document.getElementById('purchaseExtra'); if(extraEl) extraEl.textContent = (freight + charges).toFixed(2);
        var roundEl=document.getElementById('purchaseRoundOff'); if(roundEl) roundEl.textContent = roundOff.toFixed(2);
        var totalEl=document.getElementById('purchaseTotal'); if(totalEl) totalEl.textContent = total.toFixed(2);
    }
    form.addEventListener('input', function (event) {
        if (event.target.matches('.p-price')) {
            setBaseFromPrice(event.target.closest('.purchase-item-row'));
        }
        refresh();
    });
    form.addEventListener('change', function (event) {
        var target = event.target;
        var row = target.closest ? target.closest('.purchase-item-row') : null;
        if (target.matches('.p-gst')) {
            if (row && event.isTrusted && isInclusive(row)) {
                replacePriceFromBase(row);
            } else {
                setBaseFromPrice(row);
            }
        } else if (target.matches('.p-mode')) {
            if (row && event.isTrusted) {
                var oldInclusive = target.dataset.prevInclusive === '1';
                var newInclusive = target.value === '1';
                if (oldInclusive !== newInclusive) {
                    var base = parseFloat(row.dataset.basePrice || '0');
                    var priceInput = row.querySelector('.p-price');
                    if (priceInput && isFinite(base)) {
                        priceInput.value = displayFromNet(base, rowGst(row), newInclusive).toFixed(2);
                        priceInput.dataset.autoPrice = '0';
                    }
                }
                target.dataset.prevInclusive = newInclusive ? '1' : '0';
                setBaseFromPrice(row);
            } else {
                setBaseFromPrice(row);
            }
        } else if (target.matches('.p-price')) {
            setBaseFromPrice(row);
        }
        refresh();
    });
    if (gstApplicableSelect) gstApplicableSelect.addEventListener('change', function(){
        syncBillTypeLabel();
        form.querySelectorAll('.p-mode').forEach(function(mode){ mode.dataset.prevInclusive = mode.value === '1' ? '1' : '0'; });
        form.querySelectorAll('.purchase-item-row').forEach(setBaseFromPrice);
        refresh();
    });
    form.querySelectorAll('.p-mode').forEach(function(mode){ mode.dataset.prevInclusive = mode.value === '1' ? '1' : '0'; });
    form.querySelectorAll('.purchase-item-row').forEach(setBaseFromPrice);
    syncBillTypeLabel();
    refresh();
})();
</script>

<script>
(function () {
    const supplierSelect = document.getElementById('purchaseSupplier');
    const stateInput = document.getElementById('purchaseState');
    if (!supplierSelect || !stateInput) {
        return;
    }
    const shopState = <?= json_encode((string) ($shopStateCode ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    function stateFromGstin(gstin) {
        const clean = String(gstin || '').toUpperCase().replace(/[\s-]+/g, '');
        return /^\d{2}[A-Z]{5}/.test(clean) ? clean.slice(0, 2) : '';
    }

    function applySupplierState() {
        const option = supplierSelect.options[supplierSelect.selectedIndex];
        if (supplierSelect.value !== '0' && supplierSelect.value !== '' && option) {
            const state = option.dataset.supplierState || stateFromGstin(option.dataset.supplierGstin);
            if (state) {
                stateInput.value = state;
                return;
            }
        }
        stateInput.value = shopState;
    }

    supplierSelect.addEventListener('change', applySupplierState);
    applySupplierState();
})();
</script>
