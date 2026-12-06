<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Permissions - <?= e($role['name']) ?></h4>
        <div class="text-muted small">Select the actions this role is allowed to perform.</div>
    </div>
    <a href="<?= e(url('roles')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back to roles</a>
</div>
<?php if ($isAdministrator): ?>
    <div class="alert alert-info"><i class="fa-solid fa-circle-info me-2"></i>Administrator always has full access, so this permission list is read-only.</div>
<?php endif; ?>
<div class="card panel">
    <?php if ($canEdit): ?>
        <form method="post" action="<?= e(url('roles/' . (int) $role['id'] . '/permissions')) ?>"><?= csrf_field() ?>
    <?php endif; ?>
    <div class="panel-body">
        <?php foreach ($groups as $group => $permissions): ?>
            <div class="mb-4">
                <h6 class="text-uppercase text-muted small border-bottom pb-2 mb-3"><?= e(str_replace('_', ' ', (string) $group)) ?></h6>
                <div class="row g-2">
                    <?php foreach ($permissions as $permission): ?>
                        <?php $checked = in_array((int) $permission['id'], $assigned, true); ?>
                        <div class="col-md-4">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="permissions[]" id="perm<?= (int) $permission['id'] ?>" value="<?= (int) $permission['id'] ?>" <?= $checked ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>>
                                <label class="form-check-label" for="perm<?= (int) $permission['id'] ?>">
                                    <?= e($permission['description'] ?? $permission['name']) ?>
                                    <div class="text-muted small"><?= e($permission['name']) ?></div>
                                </label>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if ($canEdit): ?>
        <div class="panel-head border-top"><button type="submit" class="btn btn-primary" data-shortcut-save><i class="fa-solid fa-floppy-disk me-1"></i>Save Permissions</button></div>
        </form>
    <?php endif; ?>
</div>
