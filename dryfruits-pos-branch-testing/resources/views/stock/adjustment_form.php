<?php include __DIR__ . '/_tabs.php'; include __DIR__ . '/../partials/errors.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0"><?= e($heading ?? 'New Stock Adjustment') ?></h4>
        <div class="text-muted small">Select a batch, then add or deduct a quantity with a recorded reason.</div>
    </div>
    <a href="<?= e(url('stock/adjustments')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e($formAction ?? url('stock/adjustments')) ?>">
    <?= csrf_field() ?>
    <?php if (!empty($editId)): ?>
        <div class="alert alert-warning small mb-3">
            <i class="fa-solid fa-triangle-exclamation me-1"></i>
            Saving will reverse this adjustment's original stock effect, then apply the corrected quantity.
            The original ledger row is retained for audit.
        </div>
    <?php endif; ?>
    <div class="card panel">
        <div class="panel-head"><h6>Adjustment details</h6></div>
        <div class="panel-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Product <span class="text-danger">*</span></label>
                    <select name="product_id" id="adjustProduct" class="form-select" required>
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
                    <select name="batch_id" id="adjustBatch" class="form-select" required>
                        <option value="">Select batch</option>
                        <?php foreach ($batches as $batch): ?>
                            <option value="<?= (int) $batch['id'] ?>"
                                    data-product="<?= (int) $batch['product_id'] ?>"
                                    data-available="<?= e((string) $batch['quantity']) ?>"
                                    <?= selected_if($values['batch_id'] ?? 0, $batch['id']) ?>>
                                <?= e($batch['product_name']) ?> &middot; <?= e($batch['batch_no']) ?>
                                &middot; <?= e(number_format((float) $batch['quantity'], 2)) ?> available
                                &middot; <?= e($batch['location']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text" id="adjustBatchHint">Available quantity is shown on each batch.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Adjustment type <span class="text-danger">*</span></label>
                    <select name="adjustment_type" class="form-select" required>
                        <option value="deduct" <?= selected_if($values['adjustment_type'] ?? 'deduct', 'deduct') ?>>Deduct stock</option>
                        <option value="add" <?= selected_if($values['adjustment_type'] ?? '', 'add') ?>>Add stock</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Quantity <span class="text-danger">*</span></label>
                    <input type="number" step="0.0001" min="0.0001" name="quantity" id="adjustQuantity" class="form-control" required value="<?= e($values['quantity'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Adjustment date <span class="text-danger">*</span></label>
                    <input type="date" name="adjustment_date" class="form-control datepicker" required value="<?= e($values['adjustment_date'] ?? date('Y-m-d')) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Reason <span class="text-danger">*</span></label>
                    <input type="text" name="reason" class="form-control" required maxlength="255" value="<?= e($values['reason'] ?? '') ?>" placeholder="Damage, weight correction, physical count...">
                </div>
            </div>
        </div>
        <div class="panel-body border-top">
            <button type="submit" class="btn btn-primary" data-shortcut-save>
                <i class="fa-solid fa-floppy-disk me-1"></i><?= e($submitLabel ?? 'Save Adjustment') ?>
            </button>
        </div>
    </div>
</form>
