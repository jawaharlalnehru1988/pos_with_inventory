<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Salary</h4>
        <div class="text-muted small">Monthly salary records with net pay, payment status and payment details.</div>
    </div>
    <?php if ($canCreate): ?>
        <a href="<?= e(url('salary/create')) ?>" class="btn btn-sm btn-primary"><i class="fa-solid fa-plus me-1"></i>New Salary Record</a>
    <?php endif; ?>
</div>
<div class="card panel mb-3"><form method="get" action="<?= e(url('salary')) ?>" class="panel-body row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small mb-1">Employee</label>
        <select name="employee_id" class="form-select form-select-sm"><option value="">All employees</option>
            <?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>" <?= selected_if($filters['employee_id'], $employee['id']) ?>><?= e($employee['name']) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2"><label class="form-label small mb-1">Status</label>
        <select name="status" class="form-select form-select-sm"><option value="">All statuses</option>
            <option value="pending" <?= selected_if($filters['status'], 'pending') ?>>Pending</option>
            <option value="paid" <?= selected_if($filters['status'], 'paid') ?>>Paid</option>
        </select>
    </div>
    <div class="col-md-2"><label class="form-label small mb-1">Month from</label><input type="month" name="from" class="form-control form-control-sm" value="<?= e($filters['from']) ?>"></div>
    <div class="col-md-2"><label class="form-label small mb-1">Month to</label><input type="month" name="to" class="form-control form-control-sm" value="<?= e($filters['to']) ?>"></div>
    <div class="col-md-3 d-flex gap-2"><button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-filter me-1"></i>Filter</button><a href="<?= e(url('salary')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a></div>
</form></div>
<div class="card panel"><div class="table-responsive"><table class="table datatable align-middle mb-0">
    <thead><tr><th>Month</th><th>Employee</th><th class="text-end">Basic</th><th class="text-end">Allowance</th><th class="text-end">Deduction</th><th class="text-end">Net</th><th>Paid on</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <tr>
            <td class="fw-semibold"><?= e($row['month_label'] ?? substr((string) $row['month_year'], 0, 7)) ?></td>
            <td><?= e($row['employee_name']) ?><div class="text-muted small"><?= e($row['employee_code']) ?></div></td>
            <td class="text-end"><?= e(money((float) $row['basic'])) ?></td>
            <td class="text-end"><?= e(money((float) $row['allowance'])) ?></td>
            <td class="text-end"><?= e(money((float) $row['deduction'])) ?></td>
            <td class="text-end fw-semibold"><?= e(money((float) $row['net_salary'])) ?></td>
            <td><?= e($row['payment_date'] ?? '-') ?><?php if (!empty($row['payment_method'])): ?><div class="text-muted small"><?= e($row['payment_method']) ?></div><?php endif; ?></td>
            <td><?= status_badge((string) $row['status']) ?></td>
            <td class="text-end">
                <?php if ($canCreate): ?>
                    <a href="<?= e(url('salary/' . (int) $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                    <?php if (($row['status'] ?? 'pending') !== 'paid'): ?>
                        <form method="post" action="<?= e(url('salary/' . (int) $row['id'] . '/pay')) ?>" class="d-inline" onsubmit="return confirm('Mark this salary as paid?');"><?= csrf_field() ?>
                            <input type="hidden" name="payment_date" value="<?= e(date('Y-m-d')) ?>">
                            <input type="hidden" name="payment_method" value="Cash">
                            <button type="submit" class="btn btn-sm btn-outline-success" title="Mark paid"><i class="fa-solid fa-check"></i></button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div></div>
