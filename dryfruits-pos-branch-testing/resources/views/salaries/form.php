<?php include __DIR__ . '/../partials/errors.php'; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><?= $isEdit ? 'Edit Salary Record' : 'New Salary Record' ?></h4>
    <a href="<?= e(url('salary')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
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
            <div class="col-md-6"><label class="form-label">Salary month <span class="text-danger">*</span></label><input type="month" name="month_year" class="form-control" required value="<?= e($row['month_label'] ?? date('Y-m')) ?>"></div>
            <div class="col-md-4"><label class="form-label">Basic</label><input type="number" step="0.01" min="0" name="basic" class="form-control" value="<?= e((string) ($row['basic'] ?? '0.00')) ?>"></div>
            <div class="col-md-4"><label class="form-label">Allowance</label><input type="number" step="0.01" min="0" name="allowance" class="form-control" value="<?= e((string) ($row['allowance'] ?? '0.00')) ?>"></div>
            <div class="col-md-4"><label class="form-label">Deduction</label><input type="number" step="0.01" min="0" name="deduction" class="form-control" value="<?= e((string) ($row['deduction'] ?? '0.00')) ?>"></div>
            <div class="col-md-4"><label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="pending" <?= selected_if($row['status'] ?? 'pending', 'pending') ?>>Pending</option>
                    <option value="paid" <?= selected_if($row['status'] ?? 'pending', 'paid') ?>>Paid</option>
                </select>
            </div>
            <div class="col-md-4"><label class="form-label">Payment date</label><input type="date" name="payment_date" class="form-control" value="<?= e($row['payment_date'] ?? '') ?>"></div>
            <div class="col-md-4"><label class="form-label">Payment method</label><input type="text" name="payment_method" class="form-control" maxlength="30" value="<?= e($row['payment_method'] ?? '') ?>"></div>
        </div></div>
        <div class="panel-head border-top"><button type="submit" class="btn btn-primary" data-shortcut-save><i class="fa-solid fa-floppy-disk me-1"></i>Save Salary</button></div>
    </form>
</div>
