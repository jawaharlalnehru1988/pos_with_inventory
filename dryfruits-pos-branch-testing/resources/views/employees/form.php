<?php include __DIR__ . '/../partials/errors.php'; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><?= $isEdit ? 'Edit Employee' : 'New Employee' ?></h4>
    <a href="<?= e(url('employees')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
</div>
<div class="card panel">
    <form method="post" action="<?= e(url($formAction)) ?>"><?= csrf_field() ?>
        <div class="panel-body"><div class="row g-3">
            <div class="col-md-4"><label class="form-label">Employee code <span class="text-danger">*</span></label><input type="text" name="employee_code" class="form-control" required maxlength="50" value="<?= e($row['employee_code'] ?? '') ?>"></div>
            <div class="col-md-4"><label class="form-label">Name <span class="text-danger">*</span></label><input type="text" name="name" class="form-control" required maxlength="150" value="<?= e($row['name'] ?? '') ?>"></div>
            <div class="col-md-4"><label class="form-label">Linked user account</label>
                <select name="user_id" class="form-select">
                    <option value="0">Not linked</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?= (int) $user['id'] ?>" <?= selected_if($row['user_id'] ?? 0, $user['id']) ?>><?= e($user['name']) ?> (<?= e($user['username']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control" maxlength="30" value="<?= e($row['phone'] ?? '') ?>"></div>
            <div class="col-md-4"><label class="form-label">Email</label><input type="email" name="email" class="form-control" maxlength="150" value="<?= e($row['email'] ?? '') ?>"></div>
            <div class="col-md-4"><label class="form-label">Joining date</label><input type="date" name="joining_date" class="form-control" value="<?= e($row['joining_date'] ?? '') ?>"></div>
            <div class="col-md-4"><label class="form-label">Designation</label><input type="text" name="designation" class="form-control" maxlength="100" value="<?= e($row['designation'] ?? '') ?>"></div>
            <div class="col-md-4"><label class="form-label">Department</label><input type="text" name="department" class="form-control" maxlength="100" value="<?= e($row['department'] ?? '') ?>"></div>
            <div class="col-md-4"><label class="form-label">Monthly salary</label><input type="number" step="0.01" min="0" name="salary_monthly" class="form-control" value="<?= e((string) ($row['salary_monthly'] ?? '0.00')) ?>"></div>
            <div class="col-md-4"><label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="active" <?= selected_if($row['status'] ?? 'active', 'active') ?>>Active</option>
                    <option value="inactive" <?= selected_if($row['status'] ?? 'active', 'inactive') ?>>Inactive</option>
                </select>
            </div>
            <div class="col-12"><label class="form-label">Address</label><textarea name="address" class="form-control" rows="2" maxlength="500"><?= e($row['address'] ?? '') ?></textarea></div>
        </div></div>
        <div class="panel-head border-top"><button type="submit" class="btn btn-primary" data-shortcut-save><i class="fa-solid fa-floppy-disk me-1"></i>Save Employee</button></div>
    </form>
</div>
