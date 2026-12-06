<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Employees</h4>
        <div class="text-muted small">Staff master records. Employees are deactivated, never hard-deleted, so history is preserved.</div>
    </div>
    <?php if ($canCreate): ?>
        <a href="<?= e(url('employees/create')) ?>" class="btn btn-sm btn-primary"><i class="fa-solid fa-plus me-1"></i>New Employee</a>
    <?php endif; ?>
</div>
<div class="card panel"><div class="table-responsive"><table class="table datatable align-middle mb-0">
    <thead><tr>
        <th>Code</th><th>Name</th><th>Designation</th><th>Department</th><th>Phone</th>
        <th>User</th><th class="text-end">Monthly Salary</th><th>Status</th><th></th>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <tr>
            <td class="fw-semibold"><?= e($row['employee_code']) ?></td>
            <td><?= e($row['name']) ?><?php if (!empty($row['joining_date'])): ?><div class="text-muted small">Joined <?= e($row['joining_date']) ?></div><?php endif; ?></td>
            <td><?= e($row['designation'] ?? '-') ?></td>
            <td><?= e($row['department'] ?? '-') ?></td>
            <td><?= e($row['phone'] ?? '-') ?></td>
            <td><?= e($row['username'] ?? '-') ?></td>
            <td class="text-end"><?= e(money((float) $row['salary_monthly'])) ?></td>
            <td><?= status_badge((string) $row['status']) ?></td>
            <td class="text-end">
                <?php if ($canEdit): ?>
                    <a href="<?= e(url('employees/' . (int) $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                    <form method="post" action="<?= e(url('employees/' . (int) $row['id'] . '/status')) ?>" class="d-inline"><?= csrf_field() ?>
                        <input type="hidden" name="status" value="<?= ($row['status'] ?? 'active') === 'active' ? 'inactive' : 'active' ?>">
                        <button type="submit" class="btn btn-sm btn-outline-secondary" title="Change status">
                            <i class="fa-solid fa-power-off"></i>
                        </button>
                    </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div></div>
