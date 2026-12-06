<?php include __DIR__ . '/_tabs.php'; include __DIR__ . '/../partials/errors.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Opening Stock</h4>
        <div class="text-muted small">Post initial quantities by batch. Every row creates a stock batch and an opening movement.</div>
    </div>
</div>

<form method="post" action="<?= e(url('stock/opening')) ?>">
    <?= csrf_field() ?>
    <div class="card panel mb-3">
        <div class="panel-head"><h6>Receipt details</h6></div>
        <div class="panel-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Received date <span class="text-danger">*</span></label>
                    <input type="date" name="received_date" class="form-control datepicker" required value="<?= e($values['received_date'] ?? date('Y-m-d')) ?>">
                </div>
                <div class="col-md-8">
                    <label class="form-label">Location <span class="text-danger">*</span></label>
                    <input type="text" name="location" class="form-control" required maxlength="120" value="<?= e($values['location'] ?? 'Main Store') ?>" placeholder="Main Store, Godown, Shop...">
                </div>
            </div>
        </div>
    </div>

    <div class="card panel">
        <div class="panel-head d-flex justify-content-between align-items-center">
            <h6 class="mb-0">Stock rows</h6>
            <button type="button" class="btn btn-sm btn-outline-primary" data-add-row-target="#openingRows" data-template="openingRowTemplate">
                <i class="fa-solid fa-plus me-1"></i>Add row
            </button>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                <tr>
                    <th style="min-width:220px">Product <span class="text-danger">*</span></th>
                    <th>Batch no <span class="text-danger">*</span></th>
                    <th class="text-end">Quantity <span class="text-danger">*</span></th>
                    <th class="text-end">Purchase rate</th>
                    <th>Expiry date</th>
                    <th></th>
                </tr>
                </thead>
                <tbody id="openingRows">
                <?php foreach ($values['rows'] ?? [] as $index => $row): ?>
                    <tr>
                        <td>
                            <select name="rows[<?= e((string) $index) ?>][product_id]" class="form-select" required>
                                <option value="">Select product</option>
                                <?php foreach ($products as $product): ?>
                                    <option value="<?= (int) $product['id'] ?>" <?= selected_if($row['product_id'] ?? '', $product['id']) ?>>
                                        <?= e($product['name']) ?> (<?= e($product['unit_symbol'] ?: $product['unit_name']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td><input type="text" name="rows[<?= e((string) $index) ?>][batch_no]" class="form-control" required maxlength="80" value="<?= e($row['batch_no'] ?? '') ?>" placeholder="BATCH-001"></td>
                        <td><input type="number" step="0.0001" min="0.0001" name="rows[<?= e((string) $index) ?>][quantity]" class="form-control text-end" required value="<?= e($row['quantity'] ?? '') ?>"></td>
                        <td><input type="number" step="0.01" min="0" name="rows[<?= e((string) $index) ?>][purchase_price]" class="form-control text-end" value="<?= e($row['purchase_price'] ?? '0') ?>"></td>
                        <td><input type="date" name="rows[<?= e((string) $index) ?>][expiry_date]" class="form-control datepicker" value="<?= e($row['expiry_date'] ?? '') ?>"></td>
                        <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row title="Remove row"><i class="fa-solid fa-xmark"></i></button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="panel-body border-top">
            <button type="submit" class="btn btn-primary" data-shortcut-save>
                <i class="fa-solid fa-floppy-disk me-1"></i>Post Opening Stock
            </button>
        </div>
    </div>
</form>

<template id="openingRowTemplate">
    <tr>
        <td>
            <select name="rows[__INDEX__][product_id]" class="form-select" required>
                <option value="">Select product</option>
                <?php foreach ($products as $product): ?>
                    <option value="<?= (int) $product['id'] ?>"><?= e($product['name']) ?> (<?= e($product['unit_symbol'] ?: $product['unit_name']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </td>
        <td><input type="text" name="rows[__INDEX__][batch_no]" class="form-control" required maxlength="80" placeholder="BATCH-001"></td>
        <td><input type="number" step="0.0001" min="0.0001" name="rows[__INDEX__][quantity]" class="form-control text-end" required></td>
        <td><input type="number" step="0.01" min="0" name="rows[__INDEX__][purchase_price]" class="form-control text-end" value="0"></td>
        <td><input type="date" name="rows[__INDEX__][expiry_date]" class="form-control datepicker"></td>
        <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row title="Remove row"><i class="fa-solid fa-xmark"></i></button></td>
    </tr>
</template>
