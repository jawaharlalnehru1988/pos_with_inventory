<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Attendance</h4>
        <div class="text-muted small">Daily attendance with check-in, check-out and overtime.</div>
    </div>
    <?php if ($canCreate): ?>
        <a href="<?= e(url('attendance/create')) ?>" class="btn btn-sm btn-primary"><i class="fa-solid fa-plus me-1"></i>Record Attendance</a>
    <?php endif; ?>
</div>
<div class="card panel mb-3"><form method="get" action="<?= e(url('attendance')) ?>" class="panel-body row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small mb-1">Employee</label>
        <select name="employee_id" class="form-select form-select-sm"><option value="">All employees</option>
            <?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>" <?= selected_if($filters['employee_id'], $employee['id']) ?>><?= e($employee['name']) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2"><label class="form-label small mb-1">Status</label>
        <select name="status" class="form-select form-select-sm"><option value="">All statuses</option>
            <?php foreach (['present' => 'Present', 'absent' => 'Absent', 'leave' => 'Leave', 'half_day' => 'Half day'] as $key => $label): ?>
                <option value="<?= e($key) ?>" <?= selected_if($filters['status'], $key) ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2"><label class="form-label small mb-1">From</label><input type="date" name="from" class="form-control form-control-sm" value="<?= e($filters['from']) ?>"></div>
    <div class="col-md-2"><label class="form-label small mb-1">To</label><input type="date" name="to" class="form-control form-control-sm" value="<?= e($filters['to']) ?>"></div>
    <div class="col-md-3 d-flex gap-2"><button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-filter me-1"></i>Filter</button><a href="<?= e(url('attendance')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a></div>
</form></div>
<div class="card panel"><div class="table-responsive"><table class="table datatable align-middle mb-0">
    <thead><tr><th>Date</th><th>Employee</th><th>Status</th><th>Check in</th><th>Check out</th><th class="text-end">Overtime</th><th>Notes</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <tr>
            <td><?= e($row['attendance_date']) ?></td>
            <td class="fw-semibold"><?= e($row['employee_name']) ?><div class="text-muted small"><?= e($row['employee_code']) ?></div></td>
            <td><?= status_badge((string) $row['status']) ?></td>
            <td><?= e($row['check_in'] ?? '-') ?></td>
            <td><?= e($row['check_out'] ?? '-') ?></td>
            <td class="text-end"><?= e(number_format((float) $row['overtime_hours'], 2)) ?></td>
            <td><?= e($row['notes'] ?? '-') ?></td>
            <td class="text-end"><?php if ($canCreate): ?><a href="<?= e(url('attendance/' . (int) $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-pen"></i></a><?php endif; ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div></div>
