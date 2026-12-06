<?php include __DIR__ . '/../partials/errors.php'; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><?= $isEdit ? 'Edit Role' : 'New Role' ?></h4>
    <a href="<?= e(url('roles')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
</div>
<div class="card panel">
    <form method="post" action="<?= e(url($formAction)) ?>"><?= csrf_field() ?>
        <div class="panel-body"><div class="row g-3">
            <div class="col-md-5"><label class="form-label">Role name <span class="text-danger">*</span></label><input type="text" name="name" class="form-control" required maxlength="50" value="<?= e($row['name'] ?? '') ?>"></div>
            <div class="col-md-7"><label class="form-label">Description</label><input type="text" name="description" class="form-control" maxlength="255" value="<?= e($row['description'] ?? '') ?>"></div>
        </div></div>
        <div class="panel-head border-top"><button type="submit" class="btn btn-primary" data-shortcut-save><i class="fa-solid fa-floppy-disk me-1"></i>Save Role</button></div>
    </form>
</div>
