<?php include __DIR__ . '/../partials/errors.php'; ?>
<?php
$shopName = (string) ($shop['shop_name'] ?? 'Sri Raani Dry Fruits Traders');
$saleLabel = $saleType === 'wholesale' ? 'Wholesale sale' : 'Retail sale';
$quickNewItemButtonHtml = !empty($canCreateProducts)
    ? '<button type="button" class="btn btn-sm btn-outline-secondary p-new-item" data-new-item title="Create new item" aria-label="Create new item"><i class="fa-solid fa-plus"></i></button>'
    : '';
$gstRates = ['0', '5', '12', '18', '28'];
$gstOptionsHtml = static function ($selected) use ($gstRates): string {
    $html = '';
    foreach ($gstRates as $rate) {
        $html .= '<option value="' . $rate . '"' . ((float) $selected === (float) $rate ? ' selected' : '') . '>' . $rate . '%</option>';
    }
    return $html;
};
// Blank rows start as Excl. GST; selecting a product replaces this with the
// product-based default (GST product -> Incl. GST, GST 0 product -> Excl. GST).
$defaultPriceMode = '0';
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$unitOptionsHtml = static function (array $product, $selectedUnitId) use ($jsonFlags): string {
    $units = $product['units'] ?? [];
    if ($units === []) {
        $unitId = (string) ($product['unit_id'] ?? '');
        return '<option value="' . e($unitId) . '"' . selected_if($selectedUnitId, $unitId) . '>'
            . e((string) ($product['unit_name'] ?? 'Base unit')) . '</option>';
    }

    $baseSymbol = (string) ($product['unit_symbol'] ?? '');
    $html = '';
    foreach ($units as $unit) {
        $unitId = (string) ($unit['unit_id'] ?? '');
        $factor = (string) ($unit['conversion_factor'] ?? '1.000000');
        $shortFactor = rtrim(rtrim($factor, '0'), '.');
        if ($shortFactor === '') { $shortFactor = '1'; }
        $label = e((string) ($unit['unit_name'] ?? 'Unit'));
        if (!empty($unit['unit_symbol']) && $unit['unit_symbol'] !== ($unit['unit_name'] ?? '')) {
            $label .= ' (' . e((string) $unit['unit_symbol']) . ')';
        }
        $label .= ' &middot; ' . e($shortFactor) . ($baseSymbol !== '' ? ' ' . e($baseSymbol) : '');
        $packs = (string) ($unit['available_packs'] ?? '0.0000');
        if ((float) $packs > 0) {
            $shortPacks = rtrim(rtrim(number_format((float) $packs, 2, '.', ''), '0'), '.');
            $label .= ' &middot; ' . e($shortPacks) . ' packs ready';
        }
        $html .= '<option value="' . e($unitId) . '"'
            . ' data-conversion="' . e($factor) . '"'
            . ' data-packs="' . e($packs) . '"'
            . ' data-purchase-price="' . e((string) ($unit['purchase_price'] ?? '0')) . '"'
            . ' data-selling-price="' . e((string) ($unit['selling_price'] ?? '0')) . '"'
            . ' data-wholesale-price="' . e((string) ($unit['wholesale_price'] ?? '0')) . '"'
            . ' data-barcode="' . e((string) ($unit['barcode'] ?? '')) . '"'
            . selected_if($selectedUnitId, $unitId) . '>' . $label . '</option>';
    }
    return $html;
};
?>

<div class="bill-entry">
    <div class="bill-entry-shell">
        <div class="bill-entry-topbar">
            <span><i class="fa-solid fa-store me-1"></i><strong><?= e($shopName) ?></strong></span>
            <span id="posBillTypeLabel">
                <?php if (!empty($shop['gstin'])): ?>
                    <i class="fa-solid fa-file-invoice me-1"></i>GSTIN <?= e((string) $shop['gstin']) ?>
                <?php else: ?>
                    <i class="fa-solid fa-cash-register me-1"></i>GST bill
                <?php endif; ?>
            </span>
        </div>

        <div class="bill-entry-head">
            <div class="bill-brand">
                <span class="bill-brand-mark">SR</span>
                <div>
                    <strong>Sale Bill</strong>
                    <small><?= e($saleLabel) ?></small>
                </div>
            </div>
            <div class="bill-doc-title">
                <small>Sale bill</small>
                <strong># <?= e((string) ($billNumberPreview ?? '')) ?></strong>
            </div>
            <div class="bill-head-actions">
                <label class="visually-hidden" for="posGstApplicable">GST billing</label>
                <select id="posGstApplicable" class="form-select form-select-sm w-auto"
                        aria-label="GST billing">
                    <option value="1" <?= selected_if($values['gst_applicable'] ?? '1', 1) ?>>GST bill</option>
                    <option value="0" <?= selected_if($values['gst_applicable'] ?? '1', 0) ?>>Non-GST bill</option>
                </select>
                <div class="btn-group btn-group-sm" role="group" aria-label="Sale type">
                    <a href="<?= e(url('pos/retail')) ?>" class="btn btn-bill-secondary <?= $saleType === 'retail' ? 'active' : '' ?>">Retail</a>
                    <a href="<?= e(url('pos/wholesale')) ?>" class="btn btn-bill-secondary <?= $saleType === 'wholesale' ? 'active' : '' ?>">Wholesale</a>
                </div>
                <a href="<?= e(url('sales')) ?>" class="btn btn-sm btn-bill-secondary">
                    <i class="fa-solid fa-arrow-left me-1"></i>Sales
                </a>
            </div>
        </div>

        <?php $editingBill = (int) ($values['edit_sale_id'] ?? 0) > 0; ?>
        <form method="post" action="<?= $editingBill ? e(url('sales/' . (int) $values['edit_sale_id'] . '/edit')) : e(url('pos')) ?>" id="posForm">
            <?= csrf_field() ?>
            <input type="hidden" name="gst_applicable" id="posGstApplicableValue" value="<?= e((string) ($values['gst_applicable'] ?? '1')) ?>">
            <input type="hidden" name="sale_id" value="<?= (int) ($values['sale_id'] ?? 0) ?>">
            <input type="hidden" name="edit_sale_id" value="<?= (int) ($values['edit_sale_id'] ?? 0) ?>">
            <input type="hidden" name="quotation_id" value="<?= (int) ($values['quotation_id'] ?? 0) ?>">
            <input type="hidden" name="sale_type" value="<?= e($saleType) ?>">
            <input type="hidden" name="hold" id="posHold" value="0">

            <?php if ($editingBill && !empty($values['invoice_no'])): ?>
                <div class="alert alert-info py-2 small m-0 rounded-0 border-0 border-bottom">
                    <i class="fa-solid fa-pen-to-square me-1"></i>Editing completed bill
                    <strong><?= e($values['invoice_no']) ?></strong>. Saving will reverse the original stock and payment effects and post the corrected bill.
                </div>
            <?php elseif ((int) ($values['sale_id'] ?? 0) > 0 && !empty($values['invoice_no'])): ?>
                <div class="alert alert-info py-2 small m-0 rounded-0 border-0 border-bottom">
                    <i class="fa-solid fa-rotate-left me-1"></i>Resuming held bill
                    <strong><?= e($values['invoice_no']) ?></strong>. Saving this bill will complete it.
                </div>
            <?php endif; ?>

            <?php
            $bbSettings = $bestBeforeSettings ?? ['enabled' => false, 'pos' => false, 'message' => '', 'days' => 30];
            $bbAlerts = $bestBeforeAlerts ?? [];
            if (!empty($bbSettings['enabled']) && !empty($bbSettings['pos']) && $bbAlerts !== []):
                ?>
                <div class="alert alert-warning py-2 small m-0 rounded-0 border-0 border-bottom" role="status">
                    <i class="fa-solid fa-calendar-day me-1"></i>
                    <strong>Best Before alert:</strong>
                    <?= count($bbAlerts) ?> item(s) have a best-before or batch expiry date within the configured window.
                    <?php if ((string) ($bbSettings['message'] ?? '') !== ''): ?><?= e($bbSettings['message']) ?><?php endif; ?>
                    <a href="<?= e(url('stock/expiry')) ?>" class="alert-link ms-1">Review batches</a>
                </div>
            <?php endif; ?>

            <div class="bill-meta-grid">
                <div class="bill-field position-relative">
                    <label for="posCustomerName">Customer / Party</label>
                    <input type="text" name="customer_name" id="posCustomerName" class="form-control"
                           maxlength="150" autocomplete="off" placeholder="Name or mobile number (blank = Cash Sales)"
                           value="<?= e((string) ($values['customer_name'] ?? '')) ?>">
                    <div id="posCustomerResults" class="list-group position-absolute top-100 start-0 w-100 shadow-sm"
                         style="z-index:1080; display:none;"></div>
                    <input type="hidden" name="customer_id" id="posCustomerId" value="<?= e((string) ($values['customer_id'] ?? 0)) ?>">
                    <input type="hidden" id="posCustomerStateCode" value="<?= e((string) ($values['customer_state_code'] ?? '')) ?>">
                </div>
                <div class="bill-field">
                    <label for="posCustomerPhone">Mobile number</label>
                    <input type="tel" name="customer_phone" id="posCustomerPhone" class="form-control"
                           maxlength="30" autocomplete="off" placeholder="10-digit mobile number"
                           value="<?= e((string) ($values['customer_phone'] ?? '')) ?>">
                    <div id="posCustomerHint" class="small text-muted mt-1">Cash Sales</div>
                </div>
                <div class="bill-field">
                    <label for="posSaleDate">Bill date &amp; time</label>
                    <input type="datetime-local" name="sale_date" id="posSaleDate" class="form-control"
                           value="<?= e(str_replace(' ', 'T', (string) ($values['sale_date'] ?? date('Y-m-d H:i:s')))) ?>" required>
                </div>
                <div class="bill-field">
                    <label for="posStateDisplay">State of supply</label>
                    <div id="posStateDisplay" class="bill-readonly">
                        <?= e(strtoupper(trim((string) ($values['customer_state_code'] ?? ''))) ?: strtoupper(trim((string) $shopState))) ?>
                    </div>
                </div>
            </div>

            <div class="bill-grid">
                <div class="bill-main">
                    <div class="bill-section-head">
                        <h6><i class="fa-solid fa-boxes-stacked me-1"></i>Item details
                            <span id="posQuickItemStatus" class="small ms-2" role="status"></span>
                        </h6>
                        <div class="d-flex gap-2 align-items-center">
                            <?php if (!empty($canCreateProducts)): ?>
                                <button type="button" class="btn btn-bill-add" data-new-item>
                                    <i class="fa-solid fa-circle-plus me-1"></i>New item
                                </button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-bill-add"
                                    data-add-row-target="#posItemsBody" data-template="posItemTemplate">
                                <i class="fa-solid fa-plus me-1"></i>Add row
                            </button>
                        </div>
                    </div>

                    <div class="bill-scanbar">
                        <label for="posBarcode"><i class="fa-solid fa-barcode me-1"></i>Barcode scanner</label>
                        <input type="text" id="posBarcode" class="form-control"
                               placeholder="Scan or type barcode, then press Enter" autocomplete="off"
                               autocapitalize="off" spellcheck="false" inputmode="text">
                    </div>
                    <div class="bill-strip flex-wrap">
                        <span id="posBarcodeStatus" class="small text-muted" aria-live="polite">
                            Click the barcode field once, then scan.
                        </span>
                        <span id="posBestBeforeStatus" class="small text-muted" aria-live="polite"></span>
                        <span id="posStockStatus" class="small text-muted" aria-live="polite"></span>
                    </div>

                    <details class="bill-discount-panel">
                        <summary><i class="fa-solid fa-percent me-1"></i>Category-wise discount</summary>
                        <div class="row g-2 align-items-end">
                            <div class="col-md-4">
                                <label for="posCategoryDiscountCategory">Category</label>
                                <select id="posCategoryDiscountCategory" class="form-select form-select-sm">
                                    <option value="">Select category</option>
                                    <?php foreach ($categoryOptions ?? [] as $category): ?>
                                        <?php $categoryDiscount = round((float) ($category['label_discount_percent'] ?? 0), 2); ?>
                                        <option value="<?= (int) $category['id'] ?>"
                                                data-discount="<?= e((string) $categoryDiscount) ?>"
                                                data-name="<?= e((string) $category['name']) ?>">
                                            <?= e((string) $category['name']) ?><?= $categoryDiscount > 0 ? ' (' . e((string) $categoryDiscount) . '%)' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label for="posCategoryDiscountPercent">Discount %</label>
                                <input type="number" id="posCategoryDiscountPercent" class="form-control form-control-sm"
                                       min="0" max="100" step="0.01" value="0">
                            </div>
                            <div class="col-md-3 d-flex gap-1">
                                <button type="button" id="posApplyCategoryDiscount" class="btn btn-sm btn-bill-primary">Apply</button>
                                <button type="button" id="posResetCategoryDiscount" class="btn btn-sm btn-bill-secondary">Reset</button>
                            </div>
                            <div class="col-12">
                                <div id="posCategoryDiscountStatus" class="small text-muted" aria-live="polite">
                                    Select a category to apply its configured discount to matching items on this bill.
                                </div>
                            </div>
                        </div>
                    </details>

                    <div class="bill-items-wrap">
                        <table class="table bill-items-table align-middle mb-0">
                            <thead>
                            <tr>
                                <th style="width:28%">Item</th>
                                <th class="text-end" style="width:7%">Qty</th>
                                <th class="text-end" style="width:10%">Price</th>
                                <th style="width:9%">Unit</th>
                                <th class="text-end" style="width:8%">Disc %</th>
                                <th style="width:8%">GST%</th>
                                <th style="width:10%">Mode</th>
                                <th class="text-end" style="width:16%">Amount</th>
                                <th style="width:4%"></th>
                            </tr>
                            </thead>
                            <tbody id="posItemsBody">
                            <?php foreach ($values['items'] ?? [] as $index => $item): ?>
                                <tr class="pos-item-row">
                                    <td>
                                        <div class="bill-product-field">
                                            <input type="text" class="form-control form-control-sm bill-product-search"
                                                   placeholder="Search or scan item" aria-label="Search item" autocomplete="off">
                                            <div class="bill-product-suggestions" role="listbox" hidden></div>
                                            <select name="items[<?= e((string) $index) ?>][product_id]" class="form-select form-select-sm pos-product" required>
                                                <option value="">Select product</option>
                                                <?php foreach ($products as $product): ?>
                                                    <?php $optionPrice = (float) ($saleType === 'wholesale' ? ($product['wholesale_price_incl_gst'] ?? $product['wholesale_price']) : ($product['retail_price_incl_gst'] ?? $product['retail_price'])); ?>
                                                    <option value="<?= (int) $product['id'] ?>"
                                                            data-price-r="<?= e((string) $product['retail_price']) ?>" data-price-r-gst="<?= e((string) ($product['retail_price_incl_gst'] ?? $product['retail_price'])) ?>"
                                                            data-price-w="<?= e((string) $product['wholesale_price']) ?>" data-price-w-gst="<?= e((string) ($product['wholesale_price_incl_gst'] ?? $product['wholesale_price'])) ?>"
                                                            data-gst="<?= e((string) ($product['effective_gst'] ?? $product['gst_percent'])) ?>"
                                                            data-stock="<?= e((string) $product['stock_qty']) ?>"
                                                            data-disc="<?= e((string) ((float) ($product['item_discount_percent'] ?? 0) > 0 ? $product['item_discount_percent'] : ($product['category_discount_percent'] ?? 0))) ?>"
                                                            data-unit-id="<?= (int) $product['unit_id'] ?>" data-category-id="<?= (int) ($product['category_id'] ?? 0) ?>" data-category-name="<?= e((string) ($product['category_name'] ?? '')) ?>" data-category-discount="<?= e((string) ($product['category_discount_percent'] ?? 0)) ?>" data-item-discount="<?= e((string) ($product['item_discount_percent'] ?? 0)) ?>"
                                                            data-conversion="<?= e((string) ($product['units'][0]['conversion_factor'] ?? '1.000000')) ?>"
                                                            data-units="<?= e((string) json_encode($product['units'] ?? [], $jsonFlags)) ?>"
                                                            data-packed-counts="<?= e((string) json_encode($product['packed_packages'] ?? [], $jsonFlags)) ?>"
                                                            <?= selected_if($item['product_id'] ?? 0, $product['id']) ?>>
                                                        <?= e($product['name']) ?><?= $product['sku'] ? ' (' . e($product['sku']) . ')' : '' ?> - Rs <?= e(money($optionPrice)) ?><?= !empty($gstEnabled) && (float) ($product['effective_gst'] ?? $product['gst_percent'] ?? 0) > 0 ? ' (incl. GST)' : '' ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <?= $quickNewItemButtonHtml ?>
                                        </div>
                                    </td>
                                    <td><input type="number" step="0.0001" min="0.0001" name="items[<?= e((string) $index) ?>][quantity]" class="form-control form-control-sm pos-qty text-end" value="<?= e((string) ($item['quantity'] ?? '1')) ?>" required></td>
                                    <td><input type="number" step="0.01" min="0" name="items[<?= e((string) $index) ?>][unit_price]" class="form-control form-control-sm pos-price text-end" value="<?= e((string) ($item['unit_price'] ?? '0')) ?>" required></td>
                                    <td>
                                        <select name="items[<?= e((string) $index) ?>][unit_id]" class="form-select form-select-sm pos-unit">
                                            <?php foreach ($products as $product): ?>
                                                <?php if ((int) ($item['product_id'] ?? 0) === (int) $product['id']): ?>
                                                    <?= $unitOptionsHtml($product, $item['unit_id'] ?? 0) ?>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td><input type="number" step="0.01" min="0" max="100" name="items[<?= e((string) $index) ?>][discount_percent]" class="form-control form-control-sm pos-disc text-end" value="<?= e((string) ($item['discount_percent'] ?? '0')) ?>"></td>
                                    <td>
                                        <select name="items[<?= e((string) $index) ?>][gst_percent]" class="form-select form-select-sm pos-gst">
                                            <?= $gstOptionsHtml($item['gst_percent'] ?? 0) ?>
                                        </select>
                                        <div class="small text-muted pos-gst-split"></div>
                                    </td>
                                    <td>
                                        <?php $rowPriceMode = (string) ($item['price_inclusive'] ?? $defaultPriceMode); ?>
                                        <select name="items[<?= e((string) $index) ?>][price_inclusive]" class="form-select form-select-sm pos-mode">
                                            <option value="1" <?= selected_if($rowPriceMode, '1') ?>>Incl. GST</option>
                                            <option value="0" <?= selected_if($rowPriceMode, '0') ?>>Excl. GST</option>
                                        </select>
                                    </td>
                                    <td class="pos-line-total bill-line-total">0.00</td>
                                    <td><button type="button" class="btn btn-sm btn-outline-danger bill-remove-btn" data-remove-row title="Remove row"><i class="fa-solid fa-xmark"></i></button></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="bill-strip">
                        <i class="fa-solid fa-circle-info"></i>
                        Item discount is the automatic default. Category discount can be applied from the section above; any row can still be edited.
                    </div>

                    <div class="bill-terms">
                        <label for="posTerms">Terms &amp; conditions / Notes</label>
                        <textarea name="notes" id="posTerms" class="form-control" rows="2" maxlength="500"
                                  placeholder="Delivery instructions or bill remarks"><?= e((string) ($values['notes'] ?? '')) ?></textarea>
                    </div>
                </div>

                <aside class="bill-side">
                    <div class="bill-side-box">
                        <div class="bill-side-title"><i class="fa-solid fa-calculator me-1"></i>Totals</div>
                        <div class="mb-2">
                            <label class="form-label" for="posBillDiscount">Bill discount (amount)</label>
                            <input type="number" step="0.01" min="0" name="bill_discount" id="posBillDiscount" class="form-control" value="<?= e((string) ($values['bill_discount'] ?? '0')) ?>">
                        </div>
                        <div class="bill-total-row"><span>Subtotal</span><span id="posSubtotal">0.00</span></div>
                        <div class="bill-total-row"><span>Discount</span><span id="posDiscount">0.00</span></div>
                        <div class="bill-total-row"><span>Taxable</span><span id="posTaxable">0.00</span></div>
                        <div class="bill-total-row"><span>GST</span><span id="posTax">0.00</span></div>
                        <div class="bill-total-row"><span>Round off</span><span id="posRoundOff">0.00</span></div>
                        <div class="bill-total-grand"><span>Invoice total</span><strong id="posTotal">0.00</strong></div>
                        <div class="bill-hint mt-2" id="posTaxHint">GST is calculated from each item's GST% and price mode. CGST/SGST or IGST is decided on save.</div>
                    </div>

                    <div class="bill-side-box">
                        <?php if (!empty($canPayLater)): ?>
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="pay_later" value="1" id="posPayLater"
                                       <?= checked_if($values['pay_later'] ?? false, true) ?>>
                                <label class="form-check-label small fw-semibold" for="posPayLater">
                                    Pay later (customer credit)
                                </label>
                                <div class="form-text mt-0">Choose an existing customer. No payment is recorded now and the full total is added to their balance.</div>
                            </div>
                        <?php endif; ?>
                        <div data-pos-payment-section>
                        <div class="bill-side-title">
                            <span><i class="fa-solid fa-credit-card me-1"></i>Payment type</span>
                            <button type="button" class="btn btn-sm btn-link p-0 text-decoration-none"
                                    data-add-row-target="#posPaymentsBody" data-template="posPaymentTemplate">
                                <i class="fa-solid fa-plus me-1"></i>Add
                            </button>
                        </div>
                        <div class="table-responsive">
                            <table class="table bill-pay-table mb-0">
                                <thead>
                                <tr>
                                    <th>Method</th>
                                    <th>Account</th>
                                    <th class="text-end">Amount</th>
                                    <th></th>
                                </tr>
                                </thead>
                                <tbody id="posPaymentsBody">
                                <?php foreach ($values['payments'] ?? [] as $index => $payment): ?>
                                    <tr class="pos-payment-row">
                                        <td>
                                            <select name="payments[<?= e((string) $index) ?>][payment_method]" class="form-select form-select-sm pos-payment-method" required>
                                                <?php foreach ($paymentMethods as $method): ?>
                                                    <option value="<?= e($method['code']) ?>"
                                                            data-account="<?= e((string) ($method['suggested_account_id'] ?? '')) ?>"
                                                            <?= selected_if($payment['payment_method'] ?? 'cash', $method['code']) ?>>
                                                        <?= e($method['name']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                        <td>
                                            <select name="payments[<?= e((string) $index) ?>][account_id]" class="form-select form-select-sm">
                                                <option value="0">None</option>
                                                <option value="1" <?= selected_if($payment['account_id'] ?? 1, 1) ?>>Cash Counter</option>
                                                <option value="2" <?= selected_if($payment['account_id'] ?? 0, 2) ?>>UPI Collections</option>
                                                <option value="3" <?= selected_if($payment['account_id'] ?? 0, 3) ?>>HDFC Bank Current</option>
                                            </select>
                                        </td>
                                        <td><input type="number" step="0.01" min="0" name="payments[<?= e((string) $index) ?>][amount]" class="form-control form-control-sm pos-pay-amount text-end" data-pos-payment-auto="1" value="<?= e((string) ($payment['amount'] ?? '')) ?>" placeholder="0.00"></td>
                                        <td><button type="button" class="btn btn-sm btn-outline-danger bill-remove-btn" data-remove-row title="Remove row"><i class="fa-solid fa-xmark"></i></button></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="bill-hint mt-2">Cash, UPI and Card only. No reference number needed.</div>
                        <div class="d-flex justify-content-between align-items-center mt-2">
                            <span class="small text-muted">Paid: <span id="posPaid" class="fw-semibold">0.00</span></span>
                            <button type="button" class="btn btn-sm btn-bill-secondary" id="posFillPayment">Fill total</button>
                        </div>
                        </div>
                        <div class="alert alert-warning py-2 small mt-2 mb-0 d-none" id="posPayLaterNotice">
                            <i class="fa-regular fa-clock me-1"></i>Pay-later bill: payment will be collected later and highlighted in notifications.
                        </div>
                    </div>

                    <div class="bill-side-box" id="posCashCalculator">
                        <div class="bill-side-title">
                            <span><i class="fa-solid fa-calculator me-1"></i>Cash settlement</span>
                        </div>
                        <div class="bill-total-row"><span>Remaining Amount</span><span id="posCalcBill">0.00</span></div>
                        <div class="mb-2">
                            <label class="form-label" for="posCashGiven">Received</label>
                            <input type="number" step="0.01" min="0" id="posCashGiven"
                                   class="form-control form-control-sm text-end" placeholder="0.00" inputmode="decimal">
                        </div>
                        <div class="bill-total-grand"><span>Balance (return)</span><strong id="posChangeDue">0.00</strong></div>
                        <div class="pos-calc-pad mt-2" aria-label="Cash calculator keypad">
                            <button type="button" class="btn btn-sm btn-bill-secondary pos-calc-key" data-calc-key="1">1</button>
                            <button type="button" class="btn btn-sm btn-bill-secondary pos-calc-key" data-calc-key="2">2</button>
                            <button type="button" class="btn btn-sm btn-bill-secondary pos-calc-key" data-calc-key="3">3</button>
                            <button type="button" class="btn btn-sm btn-bill-secondary pos-calc-key" data-calc-key="4">4</button>
                            <button type="button" class="btn btn-sm btn-bill-secondary pos-calc-key" data-calc-key="5">5</button>
                            <button type="button" class="btn btn-sm btn-bill-secondary pos-calc-key" data-calc-key="6">6</button>
                            <button type="button" class="btn btn-sm btn-bill-secondary pos-calc-key" data-calc-key="7">7</button>
                            <button type="button" class="btn btn-sm btn-bill-secondary pos-calc-key" data-calc-key="8">8</button>
                            <button type="button" class="btn btn-sm btn-bill-secondary pos-calc-key" data-calc-key="9">9</button>
                            <button type="button" class="btn btn-sm btn-bill-secondary pos-calc-key" data-calc-key=".">.</button>
                            <button type="button" class="btn btn-sm btn-bill-secondary pos-calc-key" data-calc-key="0">0</button>
                            <button type="button" class="btn btn-sm btn-bill-secondary pos-calc-key" data-calc-key="back" aria-label="Backspace">&larr;</button>
                            <button type="button" class="btn btn-sm btn-bill-secondary pos-calc-key pos-calc-key-wide" data-calc-key="clear">Clear</button>
                        </div>
                        <div class="bill-hint mt-2" id="posChangeHint">Enter the cash received from the customer.</div>
                    </div>

                    <div class="bill-actions">
                        <button type="submit" class="btn btn-bill-primary btn-lg" id="posComplete" data-shortcut-save>
                            <i class="fa-solid fa-check me-1"></i><?= $editingBill ? 'Update Sale' : 'Complete Sale' ?>
                        </button>
                        <?php if (!$editingBill): ?>
                            <button type="submit" class="btn btn-bill-secondary" id="posHold">
                                <i class="fa-regular fa-clock me-1"></i>Hold Bill
                            </button>
                        <?php endif; ?>
                    </div>
                </aside>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../partials/item_quick_modal.php'; ?>

<template id="posItemTemplate">
    <tr class="pos-item-row">
        <td>
            <div class="bill-product-field">
                <input type="text" class="form-control form-control-sm bill-product-search"
                       placeholder="Search or scan item" aria-label="Search item" autocomplete="off">
                <div class="bill-product-suggestions" role="listbox" hidden></div>
                <select name="items[__INDEX__][product_id]" class="form-select form-select-sm pos-product" required>
                    <option value="">Select product</option>
                    <?php foreach ($products as $product): ?>
                        <?php $optionPrice = (float) ($saleType === 'wholesale' ? ($product['wholesale_price_incl_gst'] ?? $product['wholesale_price']) : ($product['retail_price_incl_gst'] ?? $product['retail_price'])); ?>
                        <option value="<?= (int) $product['id'] ?>"
                                data-price-r="<?= e((string) $product['retail_price']) ?>" data-price-r-gst="<?= e((string) ($product['retail_price_incl_gst'] ?? $product['retail_price'])) ?>"
                                data-price-w="<?= e((string) $product['wholesale_price']) ?>" data-price-w-gst="<?= e((string) ($product['wholesale_price_incl_gst'] ?? $product['wholesale_price'])) ?>"
                                data-gst="<?= e((string) ($product['effective_gst'] ?? $product['gst_percent'])) ?>"
                                data-stock="<?= e((string) $product['stock_qty']) ?>"
                                data-disc="<?= e((string) ((float) ($product['item_discount_percent'] ?? 0) > 0 ? $product['item_discount_percent'] : ($product['category_discount_percent'] ?? 0))) ?>"
                                data-unit-id="<?= (int) $product['unit_id'] ?>" data-category-id="<?= (int) ($product['category_id'] ?? 0) ?>" data-category-name="<?= e((string) ($product['category_name'] ?? '')) ?>" data-category-discount="<?= e((string) ($product['category_discount_percent'] ?? 0)) ?>" data-item-discount="<?= e((string) ($product['item_discount_percent'] ?? 0)) ?>"
                                data-conversion="<?= e((string) ($product['units'][0]['conversion_factor'] ?? '1.000000')) ?>"
                                data-units="<?= e((string) json_encode($product['units'] ?? [], $jsonFlags)) ?>"
                                data-packed-counts="<?= e((string) json_encode($product['packed_packages'] ?? [], $jsonFlags)) ?>">
                            <?= e($product['name']) ?><?= $product['sku'] ? ' (' . e($product['sku']) . ')' : '' ?> - Rs <?= e(money($optionPrice)) ?><?= !empty($gstEnabled) && (float) ($product['effective_gst'] ?? $product['gst_percent'] ?? 0) > 0 ? ' (incl. GST)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= $quickNewItemButtonHtml ?>
            </div>
        </td>
        <td><input type="number" step="0.0001" min="0.0001" name="items[__INDEX__][quantity]" class="form-control form-control-sm pos-qty text-end" value="1" required></td>
        <td><input type="number" step="0.01" min="0" name="items[__INDEX__][unit_price]" class="form-control form-control-sm pos-price text-end" value="0" required></td>
        <td>
            <select name="items[__INDEX__][unit_id]" class="form-select form-select-sm pos-unit">
                <option value="">Base unit</option>
            </select>
        </td>
        <td><input type="number" step="0.01" min="0" max="100" name="items[__INDEX__][discount_percent]" class="form-control form-control-sm pos-disc text-end" value="0"></td>
        <td><select name="items[__INDEX__][gst_percent]" class="form-select form-select-sm pos-gst"><?= $gstOptionsHtml(0) ?></select><div class="small text-muted pos-gst-split"></div></td>
        <td><select name="items[__INDEX__][price_inclusive]" class="form-select form-select-sm pos-mode"><option value="1" <?= selected_if($defaultPriceMode, '1') ?>>Incl. GST</option><option value="0" <?= selected_if($defaultPriceMode, '0') ?>>Excl. GST</option></select></td>
        <td class="pos-line-total bill-line-total">0.00</td>
        <td><button type="button" class="btn btn-sm btn-outline-danger bill-remove-btn" data-remove-row title="Remove row"><i class="fa-solid fa-xmark"></i></button></td>
    </tr>
</template>

<template id="posPaymentTemplate">
    <tr class="pos-payment-row">
        <td>
            <select name="payments[__INDEX__][payment_method]" class="form-select form-select-sm pos-payment-method" required>
                <?php foreach ($paymentMethods as $method): ?>
                    <option value="<?= e($method['code']) ?>" data-account="<?= e((string) ($method['suggested_account_id'] ?? '')) ?>">
                        <?= e($method['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </td>
        <td>
            <select name="payments[__INDEX__][account_id]" class="form-select form-select-sm">
                <option value="0">None</option>
                <option value="1">Cash Counter</option>
                <option value="2">UPI Collections</option>
                <option value="3">HDFC Bank Current</option>
            </select>
        </td>
        <td><input type="number" step="0.01" min="0" name="payments[__INDEX__][amount]" class="form-control form-control-sm pos-pay-amount text-end" data-pos-payment-auto="1" value="0"></td>
        <td><button type="button" class="btn btn-sm btn-outline-danger bill-remove-btn" data-remove-row title="Remove row"><i class="fa-solid fa-xmark"></i></button></td>
    </tr>
</template>

<script>
(function () {
    'use strict';
    var form = document.getElementById('posForm');
    if (!form) { return; }

    var saleType = <?= json_encode($saleType) ?>;
    var gstEnabled = <?= json_encode((bool) $gstEnabled) ?>;
    var roundOffEnabled = <?= json_encode((bool) $roundOff) ?>;
    var shopState = <?= json_encode((string) $shopState) ?>;
    var shopGstin = <?= json_encode((string) ($shop['gstin'] ?? '')) ?>;
    var gstApplicableSelect = document.getElementById('posGstApplicable');
    var gstApplicableValue = document.getElementById('posGstApplicableValue');
    var billTypeLabel = document.getElementById('posBillTypeLabel');
    var taxHint = document.getElementById('posTaxHint');
    var customerLookupUrl = <?= json_encode((string) ($customerLookupUrl ?? url('customers/lookup')), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var barcodeLookupUrl = <?= json_encode((string) ($barcodeLookupUrl ?? url('pos/barcode-lookup')), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var bestBeforeAlerts = <?= json_encode($bestBeforeAlerts ?? [], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var bestBeforeSettings = <?= json_encode($bestBeforeSettings ?? ['enabled' => false, 'pos' => false, 'message' => ''], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var knownCustomers = <?= json_encode($customers ?? [], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    var categorySelect = document.getElementById('posCategoryDiscountCategory');
    var categoryPercentInput = document.getElementById('posCategoryDiscountPercent');
    var categoryStatus = document.getElementById('posCategoryDiscountStatus');
    var paymentAutofill = true;
    var cashGivenInput = document.getElementById('posCashGiven');
    var calcBill = document.getElementById('posCalcBill');
    var calcReturn = document.getElementById('posChangeDue');
    var calcHint = document.getElementById('posChangeHint');
    var payLaterInput = document.getElementById('posPayLater');
    var payLaterNotice = document.getElementById('posPayLaterNotice');

    function updatePayLaterUi() {
        var on = !!(payLaterInput && payLaterInput.checked);
        var section = payLaterInput ? payLaterInput.closest('.bill-side-box').querySelector('[data-pos-payment-section]') : null;
        if (section) { section.classList.toggle('d-none', on); }
        if (payLaterNotice) { payLaterNotice.classList.toggle('d-none', !on); }
    }
    if (payLaterInput) {
        payLaterInput.addEventListener('change', updatePayLaterUi);
        updatePayLaterUi();
    }

    var customerNameInput = document.getElementById('posCustomerName');
    var customerPhoneInput = document.getElementById('posCustomerPhone');
    var customerIdInput = document.getElementById('posCustomerId');
    var customerStateInput = document.getElementById('posCustomerStateCode');
    var customerResults = document.getElementById('posCustomerResults');
    var customerHint = document.getElementById('posCustomerHint');
    var stateDisplay = document.getElementById('posStateDisplay');
    var customerSearchTimer = null;

    function num(value) {
        var n = parseFloat(value);
        return isFinite(n) ? n : 0;
    }
    function money(value) {
        return round2(value).toFixed(2);
    }

    function round2(value) {
        return Math.round(num(value) * 100) / 100;
    }

    // 50 paise or more rounds up to the next rupee; below 50 paise drops.
    function roundBill(value) {
        var cents = Math.round(num(value) * 100);
        var rupees = Math.floor(cents / 100);
        var paise = cents - (rupees * 100);
        return rupees + (paise >= 50 ? 1 : 0);
    }

    function setGstSelect(select, rate) {
        if (!select) { return; }
        var value = round2(rate);
        var match = Array.prototype.filter.call(select.options, function (option) {
            return Math.abs(num(option.value) - value) < 0.000001;
        })[0];
        if (!match && value > 0) {
            match = document.createElement('option');
            match.value = String(value);
            match.textContent = value + '%';
            select.appendChild(match);
        }
        select.value = match ? match.value : '0';
    }

    function rowGstRate(row) {
        if (!gstEnabled || !gstApplicable()) { return 0; }
        var select = row.querySelector('.pos-gst');
        return Math.min(100, Math.max(0, num(select ? select.value : 0)));
    }

    function rowPriceInclusive(row) {
        if (!gstEnabled || !gstApplicable()) { return false; }
        var select = row.querySelector('.pos-mode');
        return !select || select.value !== '0';
    }

    function updateGstSplit(row, rate) {
        var split = row.querySelector('.pos-gst-split');
        if (!split) { return; }
        if (!gstEnabled || !gstApplicable() || rate <= 0) {
            split.textContent = '';
            return;
        }
        if (gstMode() === 'inter') {
            split.textContent = 'IGST ' + rate + '%';
        } else {
            var half = round2(rate / 2);
            split.textContent = 'CGST ' + half + '% + SGST ' + half + '%';
        }
    }

    function gstApplicable() {
        return !(gstApplicableSelect && gstApplicableSelect.value === '0');
    }

    function syncBillTypeLabel() {
        if (!billTypeLabel) { return; }
        if (!gstEnabled || !gstApplicable()) {
            billTypeLabel.textContent = 'Non-GST bill';
        } else if (shopGstin !== '') {
            billTypeLabel.textContent = 'GSTIN ' + shopGstin;
        } else {
            billTypeLabel.textContent = 'GST bill';
        }
        if (taxHint) {
            taxHint.textContent = (!gstEnabled || !gstApplicable())
                ? 'Non-GST bill: no tax is added. Item GST and price mode are ignored.'
                : 'GST is calculated from each item\'s GST% and price mode. CGST/SGST or IGST is decided on save.';
        }
        if (gstApplicableValue) {
            gstApplicableValue.value = gstApplicable() ? '1' : '0';
        }
        form.querySelectorAll('.pos-gst, .pos-mode').forEach(function (control) {
            control.disabled = !gstEnabled || !gstApplicable();
        });
    }

    function selectedCategoryOption() {
        if (!categorySelect || categorySelect.selectedIndex <= 0) { return null; }
        return categorySelect.options[categorySelect.selectedIndex];
    }

    function setCategoryDiscountStatus(text, isError) {
        if (!categoryStatus) { return; }
        categoryStatus.textContent = text;
        categoryStatus.className = 'small ' + (isError ? 'text-danger' : 'text-muted');
    }

    function applyCategoryDiscount(useConfiguredDefault) {
        var option = selectedCategoryOption();
        if (!option) {
            setCategoryDiscountStatus('Select a category first.', true);
            return;
        }
        var categoryId = parseInt(option.value, 10) || 0;
        var categoryName = option.getAttribute('data-name') || option.textContent || 'this category';
        var configured = num(option.getAttribute('data-discount'));
        var discount = useConfiguredDefault
            ? configured
            : num(categoryPercentInput ? categoryPercentInput.value : 0);
        discount = Math.min(100, Math.max(0, Math.round(discount * 100) / 100));
        if (categoryPercentInput && !useConfiguredDefault) {
            categoryPercentInput.value = String(discount);
        }

        var updated = 0;
        form.querySelectorAll('.pos-item-row').forEach(function (row) {
            var productSelect = row.querySelector('.pos-product');
            var productOption = productSelect && productSelect.selectedIndex > 0
                ? productSelect.options[productSelect.selectedIndex]
                : null;
            if (!productOption) { return; }
            if ((parseInt(productOption.getAttribute('data-category-id') || '0', 10) || 0) !== categoryId) { return; }
            var discInput = row.querySelector('.pos-disc');
            if (discInput) {
                discInput.value = String(discount);
                updated++;
            }
        });

        recalc();
        if (updated === 0) {
            setCategoryDiscountStatus('No items from ' + categoryName + ' are on this bill.');
            return;
        }
        setCategoryDiscountStatus(
            (useConfiguredDefault ? 'Reset ' : 'Applied ')
            + discount + '% to ' + updated + ' ' + categoryName + ' item(s).'
        );
    }

    function applyAutoPayment(total) {
        if (!paymentAutofill) { return; }
        var first = form.querySelector('.pos-pay-amount');
        if (!first) { return; }
        first.value = money(total);
    }

    function updateCashCalculator(total) {
        var bill = num(total);
        var given = Math.max(0, round2(num(cashGivenInput ? cashGivenInput.value : 0)));
        var change = round2(given - bill);
        if (calcBill) { calcBill.textContent = money(bill); }
        if (calcReturn) {
            calcReturn.textContent = money(change);
            calcReturn.className = change < -0.005 ? 'text-danger' : (change > 0.005 ? 'text-success' : '');
        }
        if (!calcHint) { return; }
        if (given <= 0) {
            calcHint.textContent = 'Enter the cash received from the customer.';
            calcHint.className = 'bill-hint mt-2';
        } else if (change < -0.005) {
            calcHint.textContent = 'Customer is short by ' + money(Math.abs(change)) + '.';
            calcHint.className = 'bill-hint mt-2 text-danger';
        } else if (change > 0.005) {
            calcHint.textContent = 'Return ' + money(change) + ' to the customer.';
            calcHint.className = 'bill-hint mt-2 text-success';
        } else {
            calcHint.textContent = 'Exact amount. No change due.';
            calcHint.className = 'bill-hint mt-2 text-muted';
        }
    }

    function gstMode() {
        var state = customerStateInput ? (customerStateInput.value || '') : '';
        if (!gstEnabled || !gstApplicable()) { return 'none'; }
        if (state && shopState && state !== shopState) { return 'inter'; }
        return 'intra';
    }

    function customerValue(input) {
        return input ? String(input.value || '').trim() : '';
    }

    function updateStateDisplay() {
        if (!stateDisplay) { return; }
        var state = customerStateInput ? String(customerStateInput.value || '').trim() : '';
        stateDisplay.textContent = state || shopState || '-';
    }

    function updateCustomerHint() {
        if (!customerHint) { return; }
        var name = customerValue(customerNameInput);
        var phone = customerValue(customerPhoneInput);
        var id = customerIdInput ? parseInt(customerIdInput.value, 10) : 0;
        if (name === '' || name.toLowerCase() === 'cash sales') {
            customerHint.textContent = 'Cash Sales';
        } else if ((!isFinite(id) || id < 1) && customerIdInput) {
            customerIdInput.value = '0';
            if (customerStateInput) { customerStateInput.value = ''; }
            customerHint.textContent = phone !== ''
                ? 'New customer will be saved with this mobile number.'
                : 'New customer will be saved for future reward points.';
        } else {
            customerHint.textContent = id > 0 ? 'Saved customer selected.' : 'New customer will be saved.';
        }
        updateStateDisplay();
    }

    function hideCustomerResults() {
        if (customerResults) { customerResults.style.display = 'none'; }
    }

    function showCustomerResults(items) {
        if (!customerResults) { return; }
        customerResults.innerHTML = '';
        var list = Array.isArray(items) ? items.slice(0, 8) : [];
        if (list.length === 0) {
            hideCustomerResults();
            return;
        }
        list.forEach(function (customer) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'list-group-item list-group-item-action small';
            var label = String(customer.name || '');
            if (customer.phone) { label += ' - ' + customer.phone; }
            if (customer.reward_points) { label += ' (' + customer.reward_points + ' pts)'; }
            button.textContent = label;
            button.addEventListener('click', function () {
                if (customerNameInput) { customerNameInput.value = String(customer.name || ''); }
                if (customerPhoneInput) { customerPhoneInput.value = String(customer.phone || ''); }
                if (customerIdInput) { customerIdInput.value = String(customer.id || 0); }
                if (customerStateInput) { customerStateInput.value = String(customer.state_code || ''); }
                hideCustomerResults();
                updateCustomerHint();
                recalc();
            });
            customerResults.appendChild(button);
        });
        customerResults.style.display = 'block';
    }

    function localCustomerMatches(term) {
        var needle = term.toLowerCase();
        return knownCustomers.filter(function (customer) {
            return String(customer.name || '').toLowerCase().indexOf(needle) !== -1
                || String(customer.phone || '').indexOf(needle) !== -1;
        });
    }

    function searchCustomers() {
        var term = customerValue(customerNameInput) || customerValue(customerPhoneInput);
        if (term.length < 2) {
            hideCustomerResults();
            return;
        }
        showCustomerResults(localCustomerMatches(term));
        if (!customerLookupUrl) { return; }
        var separator = customerLookupUrl.indexOf('?') === -1 ? '?' : '&';
        fetch(customerLookupUrl + separator + 'q=' + encodeURIComponent(term), { credentials: 'same-origin' })
            .then(function (response) { return response.ok ? response.json() : { items: [] }; })
            .then(function (data) {
                var current = customerValue(customerNameInput) || customerValue(customerPhoneInput);
                if (current === term) { showCustomerResults((data && data.items) || []); }
            })
            .catch(function () {});
    }

    function scheduleCustomerSearch() {
        if (customerIdInput) { customerIdInput.value = '0'; }
        if (customerStateInput) { customerStateInput.value = ''; }
        updateCustomerHint();
        recalc();
        if (customerSearchTimer !== null) { clearTimeout(customerSearchTimer); }
        customerSearchTimer = setTimeout(searchCustomers, 180);
    }

    if (customerNameInput) { customerNameInput.addEventListener('input', scheduleCustomerSearch); }
    if (customerPhoneInput) { customerPhoneInput.addEventListener('input', scheduleCustomerSearch); }
    document.addEventListener('click', function (event) {
        if (!customerResults) { return; }
        if (event.target === customerNameInput || event.target === customerPhoneInput || customerResults.contains(event.target)) {
            return;
        }
        hideCustomerResults();
    });

    var barcodeInput = document.getElementById('posBarcode');
    var barcodeStatus = document.getElementById('posBarcodeStatus');
    var barcodeBusy = false;

    function setBarcodeStatus(message, isError) {
        if (!barcodeStatus) { return; }
        barcodeStatus.textContent = message;
        barcodeStatus.classList.toggle('text-danger', !!isError);
        barcodeStatus.classList.toggle('text-success', !isError && message.indexOf('Added') === 0);
    }

    function showBestBefore(productId) {
        var box = document.getElementById('posBestBeforeStatus');
        if (!box) { return; }
        var alertItem = bestBeforeAlerts[String(productId)];
        if (!alertItem || !bestBeforeSettings.enabled || !bestBeforeSettings.pos) {
            box.textContent = '';
            box.className = 'small text-muted';
            return;
        }

        var days = Number(alertItem.days_left || 0);
        var when = days < 0 ? Math.abs(days) + ' day(s) overdue' : days + ' day(s) left';
        var status = String(alertItem.status || 'warning').toUpperCase();
        var text = 'Best Before ' + status + ': ' + alertItem.product_name
            + ' - ' + (alertItem.batch_no || alertItem.source_label || 'Label date')
            + ' on ' + alertItem.alert_date + ' (' + when + ').';
        if (bestBeforeSettings.message) {
            text += ' ' + bestBeforeSettings.message;
        }
        box.textContent = text;
        box.className = 'small ' + (alertItem.status === 'expired' ? 'text-danger' : 'text-warning');
    }

    function availableForRow(row, option) {
        if (!option) { return 0; }
        var stock = num(option.getAttribute('data-stock'));
        var unitSelect = row.querySelector('.pos-unit');
        var unitOption = unitSelect && unitSelect.selectedIndex >= 0
            ? unitSelect.options[unitSelect.selectedIndex]
            : null;
        var rawConversion = unitOption
            ? unitOption.getAttribute('data-conversion')
            : option.getAttribute('data-conversion');
        var conversion = rawConversion !== null && num(rawConversion) > 0 ? num(rawConversion) : 1;
        return stock / conversion;
    }

    function packedForRow(row, option, unitOption) {
        if (!option || !unitOption) { return 0; }
        var raw = unitOption.getAttribute('data-packs');
        if (raw !== null && raw !== '') { return num(raw); }
        try {
            var counts = JSON.parse(option.getAttribute('data-packed-counts') || '{}');
            var entry = counts[String(unitOption.value)] || counts[unitOption.value] || null;
            if (!entry) { return 0; }
            return num(entry.package_count !== undefined ? entry.package_count : (entry.quantity || 0));
        } catch (error) {
            return 0;
        }
    }

    function updateStockStatus() {
        var box = document.getElementById('posStockStatus');
        if (!box) { return; }
        var warnings = [];
        var summaries = [];
        form.querySelectorAll('.pos-item-row').forEach(function (row) {
            var select = row.querySelector('.pos-product');
            var option = select && select.selectedIndex > 0 ? select.options[select.selectedIndex] : null;
            if (!option) { return; }
            var unitSelect = row.querySelector('.pos-unit');
            var unitOption = unitSelect && unitSelect.selectedIndex >= 0
                ? unitSelect.options[unitSelect.selectedIndex]
                : null;
            var name = String(option.textContent || '').split(' (')[0];
            var qty = num(row.querySelector('.pos-qty') ? row.querySelector('.pos-qty').value : 0);
            var available = availableForRow(row, option);
            var packed = packedForRow(row, option, unitOption);
            var packNote = '';
            if (unitOption && unitOption.value && unitOption.value !== String(option.getAttribute('data-unit-id'))) {
                var unitLabel = String(unitOption.textContent || '').split(' · ')[0].split(' - ')[0].trim();
                packNote = ' · ' + packed.toFixed(2) + ' ' + unitLabel + ' packs ready';
            }
            summaries.push(name + ': available ' + available.toFixed(2) + packNote);
            if (qty > available + 0.0001) {
                warnings.push(name + ': need ' + qty + ', available ' + available.toFixed(2)
                    + packNote + ' (negative stock will be recorded)');
            }
        });
        box.textContent = warnings.length ? 'Negative stock warning - ' + warnings.join(' ') : summaries.join(' ');
        box.className = warnings.length ? 'small text-danger' : 'small text-muted';
    }

    function findScanRow(item) {
        var rows = form.querySelectorAll('.pos-item-row');
        var i;
        for (i = 0; i < rows.length; i++) {
            var productSelect = rows[i].querySelector('.pos-product');
            var unitSelect = rows[i].querySelector('.pos-unit');
            if (!productSelect || productSelect.value !== String(item.product_id)) { continue; }
            var currentUnit = unitSelect ? String(unitSelect.value || '') : '';
            if (currentUnit === '' || currentUnit === String(item.unit_id)) {
                return { row: rows[i], matched: true };
            }
        }
        for (i = 0; i < rows.length; i++) {
            var blankSelect = rows[i].querySelector('.pos-product');
            if (blankSelect && blankSelect.value === '') {
                return { row: rows[i], matched: false };
            }
        }
        return null;
    }

    function ensureScanOption(select, item) {
        var value = String(item.product_id);
        var options = Array.prototype.slice.call(select.options);
        var option = options.filter(function (candidate) { return candidate.value === value; })[0];
        if (!option) {
            option = document.createElement('option');
            select.appendChild(option);
        }
        option.value = value;
        option.textContent = item.name + (item.sku ? ' (' + item.sku + ')' : '');
        option.setAttribute('data-price-r', String(item.retail_price !== undefined && item.retail_price !== null ? item.retail_price : item.default_price));
        option.setAttribute('data-price-w', String(item.wholesale_price !== undefined && item.wholesale_price !== null ? item.wholesale_price : item.default_price));
        option.setAttribute('data-gst', String(item.effective_gst));
        option.setAttribute('data-stock', String(item.stock_qty));
        option.setAttribute('data-disc', String(item.discount_percent));
        option.setAttribute('data-unit-id', String(item.unit_id));
        option.setAttribute('data-category-id', String(item.category_id || 0));
        option.setAttribute('data-category-name', String(item.category_name || ''));
        option.setAttribute('data-category-discount', String(item.category_discount_percent || 0));
        option.setAttribute('data-item-discount', String(item.item_discount_percent !== undefined ? item.item_discount_percent : item.discount_percent));
        option.setAttribute('data-conversion', String(item.conversion_factor));
        option.setAttribute('data-packed-counts', JSON.stringify(item.packed_packages || {}));
        return option;
    }

    function fillScanRow(row, item) {
        var productSelect = row.querySelector('.pos-product');
        if (!productSelect) { return false; }
        if (window.ItemPicker && typeof window.ItemPicker.applyDetail === 'function') {
            window.ItemPicker.applyDetail(row, item, item.unit_id);
        } else {
            ensureScanOption(productSelect, item);
            productSelect.value = String(item.product_id);
            var fallbackUnit = row.querySelector('.pos-unit');
            if (fallbackUnit) {
                fallbackUnit.innerHTML = '';
                var fallbackOption = document.createElement('option');
                fallbackOption.value = String(item.unit_id);
                fallbackOption.textContent = item.unit_name || 'Base unit';
                fallbackOption.setAttribute('data-conversion', String(item.conversion_factor));
                fallbackOption.setAttribute('data-packs', String(item.packed_available_qty || 0));
                fallbackUnit.appendChild(fallbackOption);
            }
            var fallbackPrice = row.querySelector('.pos-price');
            if (fallbackPrice) { fallbackPrice.value = num(item.default_price).toFixed(2); }
            var fallbackDiscount = row.querySelector('.pos-disc');
            if (fallbackDiscount) { fallbackDiscount.value = num(item.discount_percent).toFixed(2); }
        }
        var quantityInput = row.querySelector('.pos-qty');
        if (quantityInput) { quantityInput.value = '1'; }
        return true;
    }

    function scanBarcode() {
        if (!barcodeInput || barcodeBusy) { return; }
        var code = String(barcodeInput.value || '').trim();
        if (code === '') {
            setBarcodeStatus('Scan or type a barcode first.', true);
            barcodeInput.focus();
            return;
        }

        barcodeBusy = true;
        setBarcodeStatus('Looking up barcode...', false);
        var separator = barcodeLookupUrl.indexOf('?') >= 0 ? '&' : '?';
        fetch(barcodeLookupUrl + separator + 'q=' + encodeURIComponent(code)
                + '&sale_type=' + encodeURIComponent(saleType), { credentials: 'same-origin' })
            .then(function (response) {
                if (response.status === 404) {
                    throw new Error('No active product found for that barcode.');
                }
                if (!response.ok) {
                    throw new Error('Barcode lookup failed. Please try again.');
                }
                return response.json();
            })
            .then(function (data) {
                var item = data && data.item;
                if (!item) {
                    throw new Error((data && data.error) || 'No product found for that barcode.');
                }

                var available = num(item.available_qty);
                var found = findScanRow(item);
                var row = found ? found.row : null;
                var incrementExisting = !!(found && found.matched);
                if (!row) {
                    var addButton = form.querySelector('[data-add-row-target="#posItemsBody"]');
                    if (addButton) { addButton.click(); }
                    var itemsBody = document.getElementById('posItemsBody');
                    row = itemsBody ? itemsBody.lastElementChild : null;
                    incrementExisting = false;
                }
                if (!row) {
                    throw new Error('Could not create a bill row.');
                }

                var quantityInput = row.querySelector('.pos-qty');
                if (incrementExisting) {
                    var nextQty = num(quantityInput ? quantityInput.value : 0) + 1;
                    if (quantityInput) {
                        quantityInput.value = String(Math.round(nextQty * 10000) / 10000);
                    }
                } else if (!fillScanRow(row, item)) {
                    throw new Error('Could not add the scanned product.');
                }

                recalc();
                showBestBefore(item.product_id);
                var lineQty = num(quantityInput ? quantityInput.value : 1);
                var stockNote = lineQty > available + 0.0001
                    ? ' - negative stock warning (available ' + available + ')'
                    : '';
                var packedAvailable = num(item.packed_available_qty);
                var packedNote = packedAvailable > 0
                    ? ' - ' + packedAvailable.toFixed(2) + ' packed ' + (item.unit_name || '') + ' packs ready'
                    : '';
                setBarcodeStatus('Added: ' + item.name + ' (' + code + ') - qty ' + lineQty + ' '
                    + (item.unit_name || '') + stockNote + packedNote, false);
                barcodeInput.value = '';
                barcodeInput.focus();
                barcodeInput.select();
            })
            .catch(function (error) {
                setBarcodeStatus(error.message || 'Barcode lookup failed.', true);
                barcodeInput.focus();
                barcodeInput.select();
            })
            .then(function () {
                barcodeBusy = false;
            });
    }

    if (barcodeInput) {
        barcodeInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' || event.keyCode === 13) {
                event.preventDefault();
                scanBarcode();
            }
        });
        barcodeInput.addEventListener('click', function () { barcodeInput.select(); });
    }

    function recalc() {
        var rows = form.querySelectorAll('.pos-item-row');
        var lines = [];
        var subtotal = 0;
        var lineDiscount = 0;
        var taxableBefore = 0;

        rows.forEach(function (row) {
            var qty = num(row.querySelector('.pos-qty') ? row.querySelector('.pos-qty').value : 0);
            var price = num(row.querySelector('.pos-price') ? row.querySelector('.pos-price').value : 0);
            var disc = num(row.querySelector('.pos-disc') ? row.querySelector('.pos-disc').value : 0);
            var gross = round2(price * qty);
            var discount = round2(gross * Math.min(100, Math.max(0, disc)) / 100);
            var base = round2(gross - discount);
            subtotal = round2(subtotal + gross);
            lineDiscount = round2(lineDiscount + discount);
            taxableBefore = round2(taxableBefore + base);
            lines.push({
                row: row,
                base: base,
                rate: rowGstRate(row),
                inclusive: rowPriceInclusive(row)
            });
        });

        var billDiscount = Math.min(Math.max(0, num(document.getElementById('posBillDiscount').value)), taxableBefore);
        var mode = gstMode();
        var taxableTotal = 0;
        var taxTotal = 0;

        lines.forEach(function (line) {
            var share = taxableBefore > 0 ? line.base * (billDiscount / taxableBefore) : 0;
            line.net = round2(line.base - share);
            if (line.rate <= 0 || mode === 'none') {
                line.taxable = line.net;
                line.tax = 0;
            } else if (line.inclusive) {
                line.taxable = round2(line.net / (1 + line.rate / 100));
                line.tax = round2(line.net - line.taxable);
            } else {
                line.taxable = line.net;
                line.tax = round2(line.net * line.rate / 100);
            }
            taxableTotal = round2(taxableTotal + line.taxable);
            taxTotal = round2(taxTotal + line.tax);
            updateGstSplit(line.row, line.rate);
        });

        var beforeRound = round2(taxableTotal + taxTotal);
        var roundedTotal = roundBill(beforeRound);
        var roundOff = roundOffEnabled ? round2(roundedTotal - beforeRound) : 0;
        var total = roundOffEnabled ? roundedTotal : beforeRound;

        lines.forEach(function (line) {
            var cell = line.row.querySelector('.pos-line-total');
            if (cell) { cell.textContent = money(round2(line.taxable + line.tax)); }
        });

        document.getElementById('posSubtotal').textContent = money(subtotal);
        document.getElementById('posDiscount').textContent = money(lineDiscount + billDiscount);
        document.getElementById('posTaxable').textContent = money(taxableTotal);
        document.getElementById('posTax').textContent = money(taxTotal);
        document.getElementById('posRoundOff').textContent = money(roundOff);
        document.getElementById('posTotal').textContent = money(total);
        form.dataset.total = money(total);
        applyAutoPayment(total);
        updateCashCalculator(total);

        var paid = 0;
        form.querySelectorAll('.pos-pay-amount').forEach(function (input) { paid += num(input.value); });
        document.getElementById('posPaid').textContent = money(paid);
        updateStockStatus();
    }

    function onProductChange(row, applyDefaults) {
        var select = row.querySelector('.pos-product');
        var option = select && select.selectedIndex > 0 ? select.options[select.selectedIndex] : null;
        if (!option) { return; }
        var price = option.getAttribute(saleType === 'wholesale' ? 'data-price-w' : 'data-price-r');
        var priceInput = row.querySelector('.pos-price');
        if (priceInput && num(priceInput.value) <= 0) { priceInput.value = price || '0'; }
        if (applyDefaults) {
            var discInput = row.querySelector('.pos-disc');
            if (discInput) { discInput.value = option.getAttribute('data-disc') || '0'; }
        }
        if (applyDefaults || row.dataset.posTaxReady !== '1') {
            var productRate = num(option.getAttribute('data-gst') || 0);
            setGstSelect(row.querySelector('.pos-gst'), productRate);
            var modeSelect = row.querySelector('.pos-mode');
            if (modeSelect) { modeSelect.value = productRate > 0 ? '1' : '0'; }
            row.dataset.posTaxReady = '1';
        }
        var unitSelect = row.querySelector('.pos-unit');
        if (unitSelect && unitSelect.options.length <= 1) {
            var unitId = option.getAttribute('data-unit-id');
            var name = option.textContent.split(' (')[0];
            var opt = document.createElement('option');
            opt.value = unitId || '';
            opt.textContent = name;
            unitSelect.appendChild(opt);
        }
        showBestBefore(option.value);
        recalc();
    }

    form.addEventListener('change', function (event) {
        if (event.target === categorySelect) {
            var option = selectedCategoryOption();
            if (categoryPercentInput) {
                categoryPercentInput.value = option ? (option.getAttribute('data-discount') || '0') : '0';
            }
            setCategoryDiscountStatus(option
                ? 'Configured discount loaded. Choose Apply to items or enter a different percentage.'
                : 'Select a category to apply its configured discount to matching items on this bill.');
        } else if (event.target.matches('.pos-product')) {
            onProductChange(event.target.closest('.pos-item-row'), true);
        } else if (event.target.matches('.pos-unit, .pos-gst, .pos-mode')) {
            recalc();
        } else if (event.target.matches('#posBillDiscount')) {
            recalc();
        }
    });

    if (gstApplicableSelect) {
        gstApplicableSelect.addEventListener('change', function () {
            syncBillTypeLabel();
            recalc();
        });
    }
    form.addEventListener('input', function (event) {
        if (event.target.matches('.pos-pay-amount')) {
            paymentAutofill = false;
        }
        if (event.target === cashGivenInput) {
            updateCashCalculator(num(form.dataset.total));
        }
        if (event.target.matches('.pos-qty, .pos-price, .pos-disc, .pos-gst, .pos-mode, .pos-pay-amount, #posBillDiscount')) {
            recalc();
        }
    });
    form.addEventListener('click', function (event) {
        var calcKey = event.target.closest('[data-calc-key]');
        if (calcKey && cashGivenInput) {
            var key = calcKey.getAttribute('data-calc-key');
            var current = String(cashGivenInput.value || '');
            if (key === 'clear') {
                current = '';
            } else if (key === 'back') {
                current = current.slice(0, -1);
            } else if (key === '.') {
                if (current.indexOf('.') === -1) {
                    current = (current === '' ? '0' : current) + '.';
                }
            } else {
                current = current === '0' ? key : current + key;
            }
            cashGivenInput.value = current;
            updateCashCalculator(num(form.dataset.total));
            return;
        }
        if (event.target.closest('#posApplyCategoryDiscount')) {
            applyCategoryDiscount(false);
        }
        if (event.target.closest('#posResetCategoryDiscount')) {
            applyCategoryDiscount(true);
        }
        if (event.target.closest('#posFillPayment')) {
            var first = form.querySelector('.pos-pay-amount');
            if (first) { first.value = form.dataset.total || '0'; }
            paymentAutofill = true;
            recalc();
        }
        if (event.target.closest('#posHold')) {
            document.getElementById('posHold').value = '1';
            var amountInputs = form.querySelectorAll('.pos-pay-amount');
            amountInputs.forEach(function (input) { input.removeAttribute('required'); });
        }
        if (event.target.closest('#posComplete')) {
            document.getElementById('posHold').value = '0';
        }
    });
    form.addEventListener('submit', function (event) {
        if (document.getElementById('posHold').value === '1') { return; }
        var total = num(form.dataset.total);
        var paid = 0;
        form.querySelectorAll('.pos-pay-amount').forEach(function (input) { paid += num(input.value); });
        if (Math.abs(total - paid) > 0.01) {
            if (!window.confirm('Payment total (' + money(paid) + ') does not match invoice total (' + money(total) + '). The bill will be rejected unless you adjust it. Continue anyway?')) {
                event.preventDefault();
            }
        }
    });

    if (customerIdInput && customerStateInput && !customerStateInput.value) {
        var selectedId = parseInt(customerIdInput.value, 10);
        for (var i = 0; i < knownCustomers.length; i++) {
            if (parseInt(knownCustomers[i].id, 10) === selectedId) {
                customerStateInput.value = String(knownCustomers[i].state_code || '');
                break;
            }
        }
    }
    updateCustomerHint();
    syncBillTypeLabel();
    form.querySelectorAll('.pos-item-row').forEach(function (row) { onProductChange(row, false); });
    recalc();

    var itemsBody = document.getElementById('posItemsBody');
    form.querySelectorAll('.pos-item-row').forEach(function (row) { row.dataset.posDefaultsReady = '1'; });
    if (itemsBody) {
        itemsBody.addEventListener('row:added', function (event) {
            var row = event.detail && event.detail.row;
            if (!row) { return; }
            var rows = form.querySelectorAll('.pos-item-row');
            var previous = rows.length > 1 ? rows[rows.length - 2] : null;
            var previousGst = previous ? previous.querySelector('.pos-gst') : null;
            var previousMode = previous ? previous.querySelector('.pos-mode') : null;
            var gst = row.querySelector('.pos-gst');
            var mode = row.querySelector('.pos-mode');
            if (gst && previousGst) { gst.value = previousGst.value; }
            if (mode && previousMode) { mode.value = previousMode.value; }
            row.dataset.posDefaultsReady = '1';
            syncBillTypeLabel();
            recalc();
        });
    }
})();
</script>
