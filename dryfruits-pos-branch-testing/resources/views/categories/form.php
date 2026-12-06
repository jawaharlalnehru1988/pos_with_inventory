<?php include __DIR__ . '/../partials/errors.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><?= $isEdit ? 'Edit Category' : 'New Category' ?></h4>
    <a href="<?= e(url('categories')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<div class="card panel">
    <form method="post" action="<?= e(url($formAction)) ?>">
        <?= csrf_field() ?>
        <div class="panel-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Category name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" required maxlength="120" value="<?= e($row['name'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Parent category</label>
                    <select name="parent_id" class="form-select">
                        <option value="0">None - top level</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= (int) $category['id'] ?>" <?= selected_if($row['parent_id'] ?? 0, $category['id']) ?>>
                                <?= e($category['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="3" maxlength="500"><?= e($row['description'] ?? '') ?></textarea>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Category discount % for barcode labels</label>
                    <input type="number" step="0.01" min="0" max="100" name="label_discount_percent" class="form-control" value="<?= e($row['label_discount_percent'] ?? '0') ?>">
                    <div class="form-text">Used for products in this category that have no item discount.</div>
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
                <i class="fa-solid fa-floppy-disk me-1"></i><?= $isEdit ? 'Update Category' : 'Save Category' ?>
            </button>
        </div>
    </form>
</div>
