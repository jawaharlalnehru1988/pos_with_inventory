<?php include __DIR__ . '/_tabs.php'; include __DIR__ . '/../partials/errors.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Edit Batch</h4>
        <div class="text-muted small"><?= e($values['product_name'] ?? '') ?> &middot; <?= e($values['batch_no'] ?? '') ?> &middot; <?= e(number_format((float) ($values['quantity'] ?? 0), 2)) ?> available</div>
    </div>
    <a href="<?= e(url('stock/batches')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e(url('stock/batches/' . $values['id'] . '/edit')) ?>">
    <?= csrf_field() ?>
    <div class="card panel">
        <div class="panel-head"><h6>Batch details</h6></div>
        <div class="panel-body">
            <div class="alert alert-info small">
                <i class="fa-solid fa-circle-info me-2"></i>
                Quantity changes are made through stock adjustments so that every change has a movement and audit record.
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Batch number <span class="text-danger">*</span></label>
                    <input type="text" name="batch_no" class="form-control" required maxlength="80" value="<?= e($values['batch_no'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Location <span class="text-danger">*</span></label>
                    <input type="text" name="location" class="form-control" required maxlength="120" value="<?= e($values['location'] ?? 'Main Store') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Expiry date</label>
                    <input type="date" name="expiry_date" class="form-control datepicker" value="<?= e($values['expiry_date'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <?php foreach (['active', 'expired', 'exhausted', 'damaged', 'negative'] as $status): ?>
                            <option value="<?= e($status) ?>" <?= selected_if($values['status'] ?? 'active', $status) ?>><?= ucfirst(e($status)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
        <div class="panel-body border-top">
            <button type="submit" class="btn btn-primary" data-shortcut-save>
                <i class="fa-solid fa-floppy-disk me-1"></i>Save Batch
            </button>
        </div>
    </div>
</form>
