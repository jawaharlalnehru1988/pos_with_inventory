<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Audit Logs</h4>
        <div class="text-muted small">Most recent 1,000 actions. Sensitive changes are recorded with user, IP and browser details.</div>
    </div>
</div>
<div class="card panel mb-3"><form method="get" action="<?= e(url('audit-logs')) ?>" class="panel-body row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small mb-1">User</label>
        <select name="user_id" class="form-select form-select-sm"><option value="">All users</option>
            <?php foreach ($users as $user): ?><option value="<?= (int) $user['id'] ?>" <?= selected_if($filters['user_id'], $user['id']) ?>><?= e($user['name']) ?> (<?= e($user['username']) ?>)</option><?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2"><label class="form-label small mb-1">Action</label>
        <select name="action" class="form-select form-select-sm"><option value="">All actions</option>
            <?php foreach ($actions as $action): ?><option value="<?= e($action) ?>" <?= selected_if($filters['action'], $action) ?>><?= e($action) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2"><label class="form-label small mb-1">Module</label>
        <select name="module" class="form-select form-select-sm"><option value="">All modules</option>
            <?php foreach ($modules as $module): ?><option value="<?= e($module) ?>" <?= selected_if($filters['module'], $module) ?>><?= e($module) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2"><label class="form-label small mb-1">From</label><input type="date" name="from" class="form-control form-control-sm" value="<?= e($filters['from']) ?>"></div>
    <div class="col-md-2"><label class="form-label small mb-1">To</label><input type="date" name="to" class="form-control form-control-sm" value="<?= e($filters['to']) ?>"></div>
    <div class="col-md-1"><button class="btn btn-sm btn-primary w-100" type="submit" title="Filter"><i class="fa-solid fa-filter"></i></button></div>
</form></div>
<div class="card panel"><div class="table-responsive"><table class="table datatable align-middle mb-0">
    <thead><tr><th>ID</th><th>When</th><th>User</th><th>Action</th><th>Module</th><th>Reference</th><th>Details</th><th>IP</th><th>Browser</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <tr>
            <td><?= (int) $row['id'] ?></td>
            <td><?= e($row['created_at']) ?></td>
            <td><?= e($row['user_name'] ?? $row['username'] ?? 'System') ?></td>
            <td><span class="badge bg-secondary"><?= e($row['action']) ?></span></td>
            <td><?= e($row['module']) ?></td>
            <td><?= e($row['reference_id'] ?? '-') ?></td>
            <td><?= e(mb_substr((string) ($row['details'] ?? '-'), 0, 120)) ?></td>
            <td><?= e($row['ip_address'] ?? '-') ?></td>
            <td><?= e(mb_substr((string) ($row['user_agent'] ?? '-'), 0, 60)) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div></div>
