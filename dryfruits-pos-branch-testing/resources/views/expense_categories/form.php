<?php include __DIR__ . '/../partials/errors.php'; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><?= $isEdit ? 'Edit Expense Category' : 'New Expense Category' ?></h4>
    <a href="<?= e(url('expense-categories')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
</div>
<div class="card panel"><form method="post" action="<?= e(url($formAction)) ?>"><?= csrf_field() ?>
<div class="panel-body"><div class="row g-3">
    <div class="col-md-6"><label class="form-label">Name <span class="text-danger">*</span></label><input type="text" name="name" class="form-control" required maxlength="120" value="<?= e($row['name'] ?? '') ?>"></div>
    <div class="col-md-6"><label class="form-label">Parent category</label><select name="parent_id" class="form-select"><option value="0">None</option><?php foreach ($parents as $p): ?><option value="<?= (int) $p['id'] ?>" <?= selected_if($row['parent_id'] ?? 0, $p['id']) ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label">Status</label><select name="is_active" class="form-select"><option value="1" <?= selected_if($row['is_active'] ?? 1, 1) ?>>Active</option><option value="0" <?= selected_if($row['is_active'] ?? 1, 0) ?>>Inactive</option></select></div>
</div></div>
<div class="panel-head border-top"><button type="submit" class="btn btn-primary" data-shortcut-save><i class="fa-solid fa-floppy-disk me-1"></i><?= $isEdit ? 'Update' : 'Save' ?></button></div>
</form></div>
