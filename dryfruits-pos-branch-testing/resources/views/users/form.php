<?php include __DIR__ . '/../partials/errors.php'; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><?= $isEdit ? 'Edit User' : 'New User' ?></h4>
    <a href="<?= e(url('users')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
</div>
<div class="card panel">
    <form method="post" action="<?= e(url($formAction)) ?>"><?= csrf_field() ?>
        <div class="panel-body"><div class="row g-3">
            <div class="col-md-6"><label class="form-label">Name <span class="text-danger">*</span></label><input type="text" name="name" class="form-control" required maxlength="150" value="<?= e($row['name'] ?? '') ?>"></div>
            <div class="col-md-6"><label class="form-label">Username <span class="text-danger">*</span></label><input type="text" name="username" class="form-control" required maxlength="50" value="<?= e($row['username'] ?? '') ?>"></div>
            <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control" maxlength="150" value="<?= e($row['email'] ?? '') ?>"></div>
            <div class="col-md-6"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control" maxlength="30" value="<?= e($row['phone'] ?? '') ?>"></div>
            <div class="col-md-4"><label class="form-label">Role <span class="text-danger">*</span></label>
                <select name="role_id" class="form-select" required>
                    <option value="0">Select role</option>
                    <?php foreach ($roles as $role): ?><option value="<?= (int) $role['id'] ?>" <?= selected_if($row['role_id'] ?? 0, $role['id']) ?>><?= e($role['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4"><label class="form-label">Branch / Location</label>
                <?php if (!empty($canChooseLocation)): ?>
                    <select name="location_id" class="form-select">
                        <option value="0">Head office (all branches)</option>
                        <?php foreach ($locations as $location): ?>
                            <option value="<?= (int) $location['id'] ?>" <?= selected_if($row['location_id'] ?? 0, $location['id']) ?>>
                                <?= e($location['name']) ?> (<?= e(ucfirst((string) $location['type'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <input type="hidden" name="location_id" value="<?= (int) ($row['location_id'] ?? 0) ?>">
                    <input type="text" class="form-control" value="<?= e($row['location_name'] ?? \App\Core\Auth::locationName()) ?>" readonly>
                    <div class="form-text">Branch users are fixed to their assigned branch.</div>
                <?php endif; ?>
            </div>
            <div class="col-md-4"><label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="1" <?= selected_if($row['status'] ?? 1, 1) ?>>Active</option>
                    <option value="0" <?= selected_if($row['status'] ?? 1, 0) ?>>Inactive</option>
                </select>
            </div>
            <?php if (($row['role_name'] ?? '') === 'Administrator' && empty($row['location_id'])): ?>
                <div class="col-md-4">
                    <label class="form-label">Simultaneous logins</label>
                    <div class="form-control-plaintext fw-semibold">Always allowed (main shop owner)</div>
                </div>
            <?php elseif (!empty($canApproveMultiLogin)): ?>
                <div class="col-md-4">
                    <label class="form-label">Simultaneous logins</label>
                    <div class="form-check form-switch mt-2">
                        <input class="form-check-input" type="checkbox" name="allow_multiple_logins" value="1" id="allowMultipleLogins" <?= checked_if($row['allow_multiple_logins'] ?? 0, 1) ?>>
                        <label class="form-check-label" for="allowMultipleLogins">Allow multiple logins</label>
                    </div>
                    <div class="form-text">Only the main administrator can approve this. Hub Administrator accounts are always allowed.</div>
                </div>
            <?php endif; ?>
            <div class="col-md-4"><label class="form-label">Password <?= $isEdit ? '<span class="text-muted small">(blank = keep current)</span>' : '<span class="text-danger">*</span>' ?></label><input type="password" name="password" class="form-control" maxlength="255" <?= $isEdit ? '' : 'required' ?> autocomplete="new-password"></div>
        </div></div>
        <div class="panel-head border-top"><button type="submit" class="btn btn-primary" data-shortcut-save><i class="fa-solid fa-floppy-disk me-1"></i>Save User</button></div>
    </form>
</div>
