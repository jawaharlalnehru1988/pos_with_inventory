<?php
/**
 * Shared product creation modal for compact Purchase and POS bill screens.
 * Expects: $quickItemModalId, $quickItemUrl, $quickItemSource, $productSearchUrl,
 * $products, $units, $quickItemCategories, $quickItemBrands,
 * $canCreateProducts, $canEditProducts, $canManageNegativeStock.
 */
$quickHikePercent = (float) ($retailHikePercent ?? 25);
$quickHikeText = rtrim(rtrim(number_format($quickHikePercent, 2, '.', ''), '0'), '.');
$unitOptionHtml = '';
foreach ($units as $unit) {
    $unitOptionHtml .= '<option value="' . (int) $unit['id'] . '" data-conversion-to-base="'
        . e((string) ($unit['conversion_to_base'] ?? '1')) . '">'
        . e((string) $unit['name']) . '</option>';
}
$categoryOptionHtml = '<option value="0">No category</option>';
foreach ($quickItemCategories as $category) {
    $categoryOptionHtml .= '<option value="' . (int) $category['id'] . '">' . e((string) $category['name']) . '</option>';
}
$brandOptionHtml = '<option value="0">No brand</option>';
foreach ($quickItemBrands as $brand) {
    $brandOptionHtml .= '<option value="' . (int) $brand['id'] . '">' . e((string) $brand['name']) . '</option>';
}
$existingOptionHtml = '<option value="0">Create a new item</option>';
foreach ($products as $product) {
    $existingOptionHtml .= '<option value="' . (int) $product['id'] . '"'
        . ' data-name="' . e((string) $product['name']) . '"'
        . ' data-sku="' . e((string) ($product['sku'] ?? '')) . '"'
        . ' data-barcode="' . e((string) ($product['barcode'] ?? '')) . '"'
        . ' data-hsn="' . e((string) ($product['hsn_code'] ?? '')) . '"'
        . ' data-gst="' . e((string) ($product['gst_percent'] ?? '0')) . '"'
        . ' data-base-unit="' . (int) ($product['base_unit_id'] ?? $product['unit_id'] ?? 0) . '"'
        . ' data-purchase-price="' . e((string) ($product['purchase_price'] ?? $product['price'] ?? '0')) . '"'
        . ' data-retail-price="' . e((string) ($product['retail_price'] ?? '0')) . '"'
        . ' data-wholesale-price="' . e((string) ($product['wholesale_price'] ?? '0')) . '"'
        . '>' . e((string) $product['name'])
        . (!empty($product['sku']) ? ' (' . e((string) $product['sku']) . ')' : '') . '</option>';
}
?>
<div class="modal fade" id="<?= e($quickItemModalId) ?>" tabindex="-1" aria-labelledby="quickItemModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable quick-item-modal-dialog">
        <div class="modal-content">
            <div class="modal-header py-2">
                <div>
                    <h6 class="modal-title" id="quickItemModalLabel">Create new item</h6>
                    <div class="text-muted small">Add it to the product master and use it on this bill. Only the name is required.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="quickItemForm" autocomplete="off">
                <div class="modal-body py-3">
                    <div id="quickItemErrors" class="alert alert-danger py-2 d-none" role="alert"></div>
                    <div id="quickItemStatus" class="alert alert-success py-2 d-none" role="status"></div>

                    <div class="row g-2">
                        <?php if (!empty($canEditProducts)): ?>
                            <div class="col-12">
                                <label class="form-label small fw-semibold" for="quickItemExisting">Edit an existing item</label>
                                <select id="quickItemExisting" name="product_id" class="form-select form-select-sm">
                                    <?= $existingOptionHtml ?>
                                </select>
                                <div class="form-text">Select an item to change its prices, units or tiers without leaving the bill.</div>
                            </div>
                        <?php else: ?>
                            <input type="hidden" id="quickItemExisting" name="product_id" value="0">
                        <?php endif; ?>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold" for="quickItemName">Item name <span class="text-danger">*</span></label>
                            <input id="quickItemName" name="name" class="form-control form-control-sm" maxlength="180" required placeholder="e.g. Almond">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="quickItemSku">Item code / SKU</label>
                            <input id="quickItemSku" name="sku" class="form-control form-control-sm" maxlength="80" placeholder="Auto-generated">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="quickItemBarcode">Barcode</label>
                            <input id="quickItemBarcode" name="barcode" class="form-control form-control-sm" maxlength="80" placeholder="Auto-assigned">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="quickItemCategory">Category</label>
                            <select id="quickItemCategory" name="category_id" class="form-select form-select-sm"><?= $categoryOptionHtml ?></select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="quickItemBrand">Brand</label>
                            <select id="quickItemBrand" name="brand_id" class="form-select form-select-sm"><?= $brandOptionHtml ?></select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="quickItemHsn">HSN code</label>
                            <input id="quickItemHsn" name="hsn_code" class="form-control form-control-sm" maxlength="20" placeholder="Optional">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="quickItemType">Item type</label>
                            <input id="quickItemType" name="item_type" class="form-control form-control-sm" maxlength="40" value="product" placeholder="Dry fruit">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="quickItemUnit">Base unit <span class="text-danger">*</span></label>
                            <select id="quickItemUnit" name="base_unit_id" class="form-select form-select-sm" required><?= $unitOptionHtml ?></select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="quickItemPurchasePrice">Purchase price (incl. GST)</label>
                            <input id="quickItemPurchasePrice" name="purchase_price" type="number" step="0.01" min="0" value="0" class="form-control form-control-sm text-end">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="quickItemRetailPrice">Retail (+<?= e($quickHikeText) ?>% default)</label>
                            <input id="quickItemRetailPrice" name="retail_price" type="number" step="0.01" min="0" value="0" class="form-control form-control-sm text-end">
                            <input type="hidden" id="quickItemRetailManual" name="retail_price_manual" value="0">
                            <input type="hidden" id="quickRetailHikePercent" value="<?= e(number_format($quickHikePercent, 2, '.', '')) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="quickItemWholesalePrice">Wholesale selling price</label>
                            <input id="quickItemWholesalePrice" name="wholesale_price" type="number" step="0.01" min="0" value="0" class="form-control form-control-sm text-end">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="quickItemMrp">MRP (= retail)</label>
                            <input id="quickItemMrp" name="mrp" type="number" step="0.01" min="0" value="0" class="form-control form-control-sm text-end" readonly>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="quickItemGst">GST %</label>
                            <input id="quickItemGst" name="gst_percent" type="number" step="0.01" min="0" max="100" value="0" class="form-control form-control-sm text-end">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="quickItemOpening">Opening stock</label>
                            <input id="quickItemOpening" name="opening_stock" type="number" step="0.0001" min="0" value="0" class="form-control form-control-sm text-end">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="quickItemMinStock">Minimum stock</label>
                            <input id="quickItemMinStock" name="min_stock" type="number" step="0.0001" min="0" value="0" class="form-control form-control-sm text-end">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="quickItemStatus">Status</label>
                            <select id="quickItemStatusField" name="status" class="form-select form-select-sm">
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>
                        <?php if (!empty($canManageNegativeStock)): ?>
                            <div class="col-md-3 d-flex align-items-end">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="allow_negative_stock" id="quickItemAllowNegative" value="1">
                                    <label class="form-check-label small" for="quickItemAllowNegative">Allow negative stock</label>
                                </div>
                            </div>
                        <?php endif; ?>
                        <div class="col-12">
                            <label class="form-label small fw-semibold" for="quickItemDescription">Description</label>
                            <textarea id="quickItemDescription" name="description" class="form-control form-control-sm" rows="2" maxlength="1000"></textarea>
                        </div>
                    </div>

                    <hr class="my-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="mb-0 small fw-semibold"><i class="fa-solid fa-arrow-right-arrow-left me-1"></i>Alternative units</h6>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-quick-add="unit"><i class="fa-solid fa-plus me-1"></i>Add unit</button>
                    </div>
                    <div id="quickItemUnits">
                        <div class="row g-1 quick-unit-row mb-1" data-quick-row>
                            <div class="col-3"><select name="units[0][unit_id]" class="form-select form-select-sm"><?= $unitOptionHtml ?></select></div>
                            <div class="col-2"><input name="units[0][conversion_factor]" type="number" step="0.000001" min="0.000001" value="1" class="form-control form-control-sm text-end" placeholder="Factor" aria-label="Conversion factor"></div>
                            <div class="col-2"><input name="units[0][purchase_price]" type="number" step="0.01" min="0" value="0" class="form-control form-control-sm text-end" placeholder="Purchase" aria-label="Unit purchase price"></div>
                            <div class="col-2"><input name="units[0][selling_price]" type="number" step="0.01" min="0" value="0" class="form-control form-control-sm text-end" placeholder="Sale" aria-label="Unit sale price"></div>
                            <div class="col-2"><input name="units[0][barcode]" class="form-control form-control-sm" maxlength="80" placeholder="Barcode" aria-label="Unit barcode"></div>
                            <div class="col-1"><button type="button" class="btn btn-sm btn-outline-danger w-100" data-quick-remove><i class="fa-solid fa-xmark"></i></button></div>
                        </div>
                    </div>
                    <div class="form-text">Choosing a unit fills the conversion and prices from its gram equivalent and the base prices above; every field stays editable. Example: 250 GM = 0.250 KG. Leave the barcode blank to generate one automatically.</div>

                    <div class="d-flex justify-content-between align-items-center mb-2 mt-3">
                        <h6 class="mb-0 small fw-semibold"><i class="fa-solid fa-layer-group me-1"></i>Wholesale quantity tiers</h6>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-quick-add="tier"><i class="fa-solid fa-plus me-1"></i>Add tier</button>
                    </div>
                    <div id="quickItemTiers">
                        <div class="row g-1 quick-tier-row mb-1" data-quick-row>
                            <div class="col-4"><select name="tiers[0][unit_id]" class="form-select form-select-sm"><?= $unitOptionHtml ?></select></div>
                            <div class="col-3"><input name="tiers[0][min_qty]" type="number" step="0.0001" min="0.0001" value="1" class="form-control form-control-sm text-end" placeholder="Min qty" aria-label="Minimum quantity"></div>
                            <div class="col-3"><input name="tiers[0][price]" type="number" step="0.01" min="0" value="0" class="form-control form-control-sm text-end" placeholder="Price" aria-label="Tier price"></div>
                            <div class="col-2"><button type="button" class="btn btn-sm btn-outline-danger w-100" data-quick-remove><i class="fa-solid fa-xmark"></i></button></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-bill-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-bill-primary" id="quickItemSave">
                        <i class="fa-solid fa-check me-1"></i>Save item
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="toast-container position-fixed bottom-0 end-0 p-3">
    <div id="quickItemToast" class="toast align-items-center text-bg-success border-0" role="status" aria-live="polite" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">Item saved.</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    </div>
</div>

<script type="application/json" id="quickItemConfig">
<?= json_encode([
    'source' => $quickItemSource,
    'url' => $quickItemUrl,
    'searchUrl' => $productSearchUrl,
    'detailUrlTemplate' => url('products/{id}/detail'),
    'modalId' => $quickItemModalId,
    'canCreate' => (bool) $canCreateProducts,
    'canEdit' => (bool) $canEditProducts,
    'gstEnabled' => (bool) ($gstEnabled ?? true),
    'gstInclusive' => (bool) ($gstInclusive ?? false),
], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
</script>
