<?php include __DIR__ . '/../partials/errors.php'; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><?= $isEdit ? 'Edit Attendance' : 'Record Attendance' ?></h4>
    <a href="<?= e(url('attendance')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
</div>
<div class="card panel">
    <form method="post" action="<?= e(url($formAction)) ?>"><?= csrf_field() ?>
        <div class="panel-body"><div class="row g-3">
            <div class="col-md-6"><label class="form-label">Employee <span class="text-danger">*</span></label>
                <select name="employee_id" class="form-select" required>
                    <option value="0">Select employee</option>
                    <?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>" <?= selected_if($row['employee_id'] ?? 0, $employee['id']) ?>><?= e($employee['name']) ?> (<?= e($employee['employee_code']) ?>)</option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6"><label class="form-label">Date <span class="text-danger">*</span></label><input type="date" name="attendance_date" class="form-control" required max="<?= e(date('Y-m-d')) ?>" value="<?= e($row['attendance_date'] ?? date('Y-m-d')) ?>"></div>
            <div class="col-md-3"><label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <?php foreach (['present' => 'Present', 'absent' => 'Absent', 'leave' => 'Leave', 'half_day' => 'Half day'] as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= selected_if($row['status'] ?? 'present', $key) ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3"><label class="form-label">Check in</label><input type="time" name="check_in" class="form-control" value="<?= e($row['check_in'] ?? '') ?>"></div>
            <div class="col-md-3"><label class="form-label">Check out</label><input type="time" name="check_out" class="form-control" value="<?= e($row['check_out'] ?? '') ?>"></div>
            <div class="col-md-3"><label class="form-label">Overtime hours</label><input type="number" step="0.25" min="0" name="overtime_hours" class="form-control" value="<?= e((string) ($row['overtime_hours'] ?? '0.00')) ?>"></div>
            <div class="col-12"><label class="form-label">Notes</label><input type="text" name="notes" class="form-control" maxlength="255" value="<?= e($row['notes'] ?? '') ?>"></div>
        </div></div>
        <div class="panel-head border-top"><button type="submit" class="btn btn-primary" data-shortcut-save><i class="fa-solid fa-floppy-disk me-1"></i>Save Attendance</button></div>
    </form>
</div>
