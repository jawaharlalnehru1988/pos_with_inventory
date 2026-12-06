<?php include __DIR__ . '/../partials/errors.php';
$hikePercent = (float) ($retailHikePercent ?? 25);
$hikeFactor = 1 + ($hikePercent / 100);
$hikeText = rtrim(rtrim(number_format($hikePercent, 2, '.', ''), '0'), '.');
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><?= $isEdit ? 'Edit Product' : 'New Product' ?></h4>
    <a href="<?= e(url('products')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e(url($formAction)) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <?php if (!empty($row['image_path'])): ?>
        <input type="hidden" name="existing_image_path" value="<?= e($row['image_path']) ?>">
    <?php endif; ?>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Basic details</h6></div>
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Product name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" required maxlength="180" value="<?= e($row['name'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">SKU</label>
                            <input type="text" name="sku" class="form-control" maxlength="80" value="<?= e($row['sku'] ?? '') ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label d-block">Base barcode</label>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="barcode_mode" id="barcodeModeAuto" value="auto" <?= checked_if($barcodeMode ?? 'auto', 'auto') ?>>
                                <label class="form-check-label" for="barcodeModeAuto">Auto assign</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="barcode_mode" id="barcodeModeCustom" value="custom" <?= checked_if($barcodeMode ?? 'auto', 'custom') ?>>
                                <label class="form-check-label" for="barcodeModeCustom">Custom barcode</label>
                            </div>
                            <div id="barcodeAutoHint" class="form-text">A unique EAN-13 barcode is generated automatically when the product is saved.</div>
                            <div id="barcodeCustomWrap" class="mt-2">
                                <input type="text" id="barcodeCustom" name="barcode" class="form-control" maxlength="80" placeholder="Enter barcode value" value="<?= e($row['barcode'] ?? '') ?>">
                                <div class="form-text">Use the value already printed on your labels or packaging.</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Category</label>
                            <select name="category_id" class="form-select">
                                <option value="0">None</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?= (int) $category['id'] ?>" <?= selected_if($row['category_id'] ?? 0, $category['id']) ?>>
                                        <?= e($category['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Brand</label>
                            <select name="brand_id" class="form-select">
                                <option value="0">None</option>
                                <?php foreach ($brands as $brand): ?>
                                    <option value="<?= (int) $brand['id'] ?>" <?= selected_if($row['brand_id'] ?? 0, $brand['id']) ?>>
                                        <?= e($brand['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Country of origin</label>
                            <input type="text" name="country_origin" class="form-control" maxlength="100" value="<?= e($row['country_origin'] ?? '') ?>" placeholder="India">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">HSN code</label>
                            <input type="text" name="hsn_code" class="form-control" maxlength="20" value="<?= e($row['hsn_code'] ?? '') ?>" placeholder="0802">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Item type</label>
                            <input type="text" name="item_type" class="form-control" maxlength="40"
                                   value="<?= e($row['item_type'] ?? 'product') ?>" placeholder="Dry fruit, packet, spice...">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Best before</label>
                            <input type="date" name="best_before" class="form-control" value="<?= e($row['best_before'] ?? '') ?>">
                            <div class="form-text">Printed on barcode labels. Leave blank if not applicable.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Alert days for this item</label>
                            <input type="number" name="best_before_alert_days" class="form-control" min="1" max="365"
                                   value="<?= e((string) ($row['best_before_alert_days'] ?? '')) ?>" placeholder="Use global setting">
                            <div class="form-text">Blank uses the global window in Best Before Alerts settings.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">GST percent</label>
                            <input type="number" step="0.01" min="0" max="100" name="gst_percent" class="form-control" value="<?= e($row['gst_percent'] ?? '5') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="1" <?= selected_if($row['status'] ?? 1, 1) ?>>Active</option>
                                <option value="0" <?= selected_if($row['status'] ?? 1, 0) ?>>Inactive</option>
                            </select>
                        </div>
                        <?php if (!empty($canManageNegativeStock)): ?>
                            <div class="col-md-4">
                                <input type="hidden" name="allow_negative_stock" value="0">
                                <div class="form-check mt-4">
                                    <input class="form-check-input" type="checkbox" name="allow_negative_stock" id="allowNegativeStock" value="1"
                                           <?= checked_if($row['allow_negative_stock'] ?? 1, 1) ?>>
                                    <label class="form-check-label" for="allowNegativeStock">Allow negative stock</label>
                                    <div class="form-text">Items created from a sale need this before they can be oversold.</div>
                                </div>
                            </div>
                        <?php endif; ?>
                        <div class="col-12">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="2" maxlength="1000"><?= e($row['description'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card panel mb-3">
                <div class="panel-head">
                    <h6>Base unit and prices</h6>
                    <span class="text-muted small">Prices below are per selected base unit</span>
                </div>
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Base unit <span class="text-danger">*</span></label>
                            <select name="base_unit_id" class="form-select" required>
                                <?php foreach ($units as $unit): ?>
                                    <option value="<?= (int) $unit['id'] ?>" data-conversion-to-base="<?= e($unit['conversion_to_base'] ?? '1') ?>" <?= selected_if($row['base_unit_id'] ?? 1, $unit['id']) ?>>
                                        <?= e($unit['name']) ?> (<?= e($unit['symbol']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Stock is stored and valued in this unit. For loose Almond stock, use Kilogram; 7.75 in stock means 7.75 kg.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Purchase price (incl. GST)</label>
                            <input type="number" step="0.01" min="0" name="purchase_price" class="form-control" value="<?= e($row['purchase_price'] ?? '0') ?>">
                            <div class="form-text">Enter the GST-inclusive price for 1 kg. Retail and MRP are calculated from it.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Retail price (+<?= e($hikeText) ?>% default)</label>
                            <input type="number" step="0.01" min="0" name="retail_price" class="form-control" value="<?= e($row['retail_price'] ?? '0') ?>">
                            <?php
                            $retailManual = (int) ($row['retail_price_manual'] ?? 0) === 1
                                || abs((float) ($row['retail_price'] ?? 0) - round((float) ($row['purchase_price'] ?? 0) * $hikeFactor, 0)) > 0.01;
                            ?>
                            <input type="hidden" name="retail_price_manual" value="<?= $retailManual ? '1' : '0' ?>">
                            <input type="hidden" id="retailHikePercent" value="<?= e(number_format($hikePercent, 2, '.', '')) ?>">
                            <div class="form-text">Auto-fills at purchase price + <?= e($hikeText) ?>%, but you can edit it.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Wholesale price</label>
                            <input type="number" step="0.01" min="0" name="wholesale_price" class="form-control" value="<?= e($row['wholesale_price'] ?? '0') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">MRP (= retail)</label>
                            <input type="number" step="0.01" min="0" name="mrp" class="form-control" value="<?= e($row['mrp'] ?? '0') ?>" readonly>
                            <div class="form-text">Always the same as the retail price.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Item discount % for barcode labels</label>
                            <input type="number" step="0.01" min="0" max="100" name="label_discount_percent" class="form-control" value="<?= e($row['label_discount_percent'] ?? '0') ?>">
                            <div class="form-text">Overrides category discount when greater than zero.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Minimum stock</label>
                            <input type="number" step="0.0001" min="0" name="min_stock" class="form-control" value="<?= e($row['min_stock'] ?? '0') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Maximum stock</label>
                            <input type="number" step="0.0001" min="0" name="max_stock" class="form-control" value="<?= e($row['max_stock'] ?? '0') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Current stock</label>
                            <input type="text" class="form-control" value="<?= e(number_format((float) ($row['stock_qty'] ?? 0), 4)) ?>" readonly>
                            <div class="form-text">Stock is changed through stock movements in Phase 3.</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card panel">
                <div class="panel-head">
                    <h6>Additional units / pack conversions</h6>
                    <button type="button" class="btn btn-sm btn-outline-primary"
                            data-add-row-target="#unitRowsBody" data-template="unitRowTemplate">
                        <i class="fa-solid fa-plus me-1"></i>Add unit
                    </button>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                        <tr>
                            <th style="width:22%">Unit</th>
                            <th style="width:19%">Conversion to base</th>
                            <th style="width:17%">Purchase price</th>
                            <th style="width:17%">Selling price</th>
                            <th style="width:17%">Barcode</th>
                            <th>Active</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody id="unitRowsBody">
                        <?php foreach ($unitRows as $index => $unitRow): ?>
                            <tr class="repeat-row">
                                <td>
                                    <select name="units[<?= $index ?>][unit_id]" class="form-select form-select-sm" required>
                                        <?php foreach ($units as $unit): ?>
                                            <option value="<?= (int) $unit['id'] ?>" data-conversion-to-base="<?= e($unit['conversion_to_base'] ?? '1') ?>" <?= selected_if($unitRow['unit_id'] ?? 0, $unit['id']) ?>>
                                                <?= e($unit['name']) ?> (<?= e($unit['symbol']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input type="number" step="0.000001" min="0.000001" required name="units[<?= $index ?>][conversion_factor]" class="form-control form-control-sm" value="<?= e($unitRow['conversion_factor'] ?? '1') ?>"></td>
                                <td><input type="number" step="0.01" min="0" name="units[<?= $index ?>][purchase_price]" class="form-control form-control-sm" value="<?= e($unitRow['purchase_price'] ?? '0') ?>"></td>
                                <td><input type="number" step="0.01" min="0" name="units[<?= $index ?>][selling_price]" class="form-control form-control-sm" value="<?= e($unitRow['selling_price'] ?? '0') ?>"></td>
                                <td><input type="text" maxlength="80" name="units[<?= $index ?>][barcode]" class="form-control form-control-sm" value="<?= e($unitRow['barcode'] ?? '') ?>"></td>
                                <td class="text-center">
                                    <input type="hidden" name="units[<?= $index ?>][status]" value="0">
                                    <input type="checkbox" class="form-check-input" name="units[<?= $index ?>][status]" value="1" <?= checked_if($unitRow['status'] ?? 1, 1) ?>>
                                </td>
                                <td><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="panel-body pt-2 text-muted small">
                    <strong>Base unit</strong> is how stock is held. <strong>Additional units</strong> are the packs you sell or transfer.
                    Conversion means “how many base units are in one pack”. With Almond base unit Kilogram:
                    100g pack = <strong>0.1</strong> kg, 250g pack = <strong>0.25</strong> kg, 500g pack = <strong>0.5</strong> kg.
                    Pack selling prices are calculated from the retail price only and rounded to the nearest rupee:
                    100g = retail/10, 50g = retail/20+5, 25g = retail/40+5,
                    20g = retail/50+5, 250g = (100g−2)×2.5, 500g = (100g−6)×5 and 1kg = retail−6%.
                    Choosing a pack unit fills the conversion and purchase cost from its gram equivalent; every field stays editable.
                    Leave a unit barcode blank to have a unique one generated automatically when the product is saved.
                    POS and stock transfer will use these unit prices automatically. The base unit row is created from the prices above.
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Product image</h6></div>
                <div class="panel-body text-center">
                    <?php if (!empty($row['image_path'])): ?>
                        <img src="<?= e(asset($row['image_path'])) ?>" alt="Product image" class="img-fluid rounded mb-3" style="max-height:180px;object-fit:contain">
                    <?php else: ?>
                        <div class="roadmap-icon mx-auto mb-3"><i class="fa-regular fa-image"></i></div>
                    <?php endif; ?>
                    <input type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp" class="form-control">
                    <div class="form-text">JPG, PNG, GIF or WebP up to 2 MB.</div>
                </div>
            </div>

            <div class="card panel">
                <div class="panel-head"><h6>Save product</h6></div>
                <div class="panel-body">
                    <button type="submit" class="btn btn-primary w-100" data-shortcut-save>
                        <i class="fa-solid fa-floppy-disk me-1"></i><?= $isEdit ? 'Update Product' : 'Save Product' ?>
                    </button>
                    <div class="text-muted small mt-3">
                        Stock quantities are never edited here. They will be maintained through purchase, opening stock and stock movement screens.
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<template id="unitRowTemplate">
    <tr class="repeat-row">
        <td>
            <select name="units[__INDEX__][unit_id]" class="form-select form-select-sm" required>
                <?php foreach ($units as $unit): ?>
                    <option value="<?= (int) $unit['id'] ?>" data-conversion-to-base="<?= e($unit['conversion_to_base'] ?? '1') ?>"><?= e($unit['name']) ?> (<?= e($unit['symbol']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </td>
        <td><input type="number" step="0.000001" min="0.000001" required name="units[__INDEX__][conversion_factor]" class="form-control form-control-sm" value="1"></td>
        <td><input type="number" step="0.01" min="0" name="units[__INDEX__][purchase_price]" class="form-control form-control-sm" value="0"></td>
        <td><input type="number" step="0.01" min="0" name="units[__INDEX__][selling_price]" class="form-control form-control-sm" value="0"></td>
        <td><input type="text" maxlength="80" name="units[__INDEX__][barcode]" class="form-control form-control-sm"></td>
        <td class="text-center"><input type="hidden" name="units[__INDEX__][status]" value="0"><input type="checkbox" class="form-check-input" name="units[__INDEX__][status]" value="1" checked></td>
        <td><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
    </tr>
</template>
