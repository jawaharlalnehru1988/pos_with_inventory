<?php include __DIR__ . '/_tabs.php'; include __DIR__ . '/../partials/errors.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Edit Stock Movement</h4>
        <div class="text-muted small">Correct a signed ledger entry. The original effect is reversed safely and retained for audit.</div>
    </div>
    <a href="<?= e(url('stock/movements')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e($formAction ?? url('stock/movements')) ?>">
    <?= csrf_field() ?>
    <div class="alert alert-warning small mb-3">
        <i class="fa-solid fa-triangle-exclamation me-1"></i>
        Saving cancels the original movement, posts a reversal entry, then applies the corrected movement.
        If later stock activity makes the reversal unsafe, the correction is rejected with no partial changes.
    </div>
    <div class="card panel">
        <div class="panel-head"><h6>Movement details</h6></div>
        <div class="panel-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Product <span class="text-danger">*</span></label>
                    <select name="product_id" id="movementProduct" class="form-select" required>
                        <option value="">Select product</option>
                        <?php foreach ($products as $product): ?>
                            <option value="<?= (int) $product['id'] ?>" <?= selected_if($values['product_id'] ?? 0, $product['id']) ?>>
                                <?= e($product['name']) ?> (stock <?= e(number_format((float) $product['stock_qty'], 2)) ?> <?= e($product['unit_symbol'] ?: $product['unit_name']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Batch <span class="text-danger">*</span></label>
                    <select name="batch_id" id="movementBatch" class="form-select" required>
                        <option value="">Select batch</option>
                        <?php foreach ($batches as $batch): ?>
                            <option value="<?= (int) $batch['id'] ?>"
                                    data-product="<?= (int) $batch['product_id'] ?>"
                                    <?= selected_if($values['batch_id'] ?? 0, $batch['id']) ?>>
                                <?= e($batch['product_name']) ?> &middot; <?= e($batch['batch_no']) ?>
                                &middot; <?= e(number_format((float) $batch['quantity'], 2)) ?> on hand
                                &middot; <?= e($batch['location']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Movement type <span class="text-danger">*</span></label>
                    <select name="movement_type" class="form-select" required>
                        <?php foreach ($movementTypes as $type => $label): ?>
                            <option value="<?= e($type) ?>" <?= selected_if($values['movement_type'] ?? '', $type) ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Quantity <span class="text-danger">*</span></label>
                    <input type="number" step="0.0001" min="0.0001" name="quantity" class="form-control" required value="<?= e($values['quantity'] ?? '') ?>">
                    <div class="form-text">Enter a positive number; the selected type decides inward or outward.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Movement date <span class="text-danger">*</span></label>
                    <input type="date" name="movement_date" class="form-control datepicker" required value="<?= e($values['movement_date'] ?? date('Y-m-d')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Unit cost</label>
                    <input type="number" step="0.01" min="0" name="unit_cost" class="form-control" value="<?= e($values['unit_cost'] ?? '0') ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Notes</label>
                    <input type="text" name="notes" class="form-control" maxlength="255" value="<?= e($values['notes'] ?? '') ?>" placeholder="Correction reference">
                </div>
            </div>
        </div>
        <div class="panel-body border-top">
            <button type="submit" class="btn btn-primary" data-shortcut-save>
                <i class="fa-solid fa-floppy-disk me-1"></i>Save Correction
            </button>
        </div>
    </div>
</form>

<script>
(function () {
    var product = document.getElementById('movementProduct');
    var batch = document.getElementById('movementBatch');
    if (!product || !batch) { return; }
    function sync() {
        var productId = product.value;
        var selected = batch.value;
        Array.prototype.forEach.call(batch.options, function (option) {
            if (!option.value) { return; }
            var show = !productId || option.dataset.product === productId;
            option.hidden = !show;
            option.disabled = !show;
        });
        if (selected && batch.options[batch.selectedIndex] && batch.options[batch.selectedIndex].disabled) {
            batch.value = '';
        }
    }
    product.addEventListener('change', sync);
    sync();
})();
</script>
