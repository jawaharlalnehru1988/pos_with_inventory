<?php include __DIR__ . '/../partials/errors.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><?= $isEdit ? 'Edit Unit' : 'New Unit' ?></h4>
    <a href="<?= e(url('units')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<div class="card panel">
    <form method="post" action="<?= e(url($formAction)) ?>">
        <?= csrf_field() ?>
        <div class="panel-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Unit name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" required maxlength="60" value="<?= e($row['name'] ?? '') ?>" placeholder="500 Gram">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Symbol <span class="text-danger">*</span></label>
                    <input type="text" name="symbol" class="form-control" required maxlength="20" value="<?= e($row['symbol'] ?? '') ?>" placeholder="500g">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Conversion to base <span class="text-danger">*</span></label>
                    <input type="number" step="0.000001" min="0.000001" name="conversion_to_base" class="form-control" required value="<?= e($row['conversion_to_base'] ?? '1') ?>">
                </div>
                <div class="col-md-8">
                    <label class="form-label">Description</label>
                    <input type="text" name="description" class="form-control" maxlength="255" value="<?= e($row['description'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="1" <?= selected_if($row['status'] ?? 1, 1) ?>>Active</option>
                        <option value="0" <?= selected_if($row['status'] ?? 1, 0) ?>>Inactive</option>
                    </select>
                </div>
            </div>
        </div>
        <div class="panel-head border-top">
            <button type="submit" class="btn btn-primary" data-shortcut-save>
                <i class="fa-solid fa-floppy-disk me-1"></i><?= $isEdit ? 'Update Unit' : 'Save Unit' ?>
            </button>
        </div>
    </form>
</div>
