<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">User Management</h4>
        <div class="text-muted small">Login accounts and role assignments. Passwords are stored as secure hashes.</div>
    </div>
    <?php if ($canCreate): ?><a href="<?= e(url('users/create')) ?>" class="btn btn-sm btn-primary"><i class="fa-solid fa-plus me-1"></i>New User</a><?php endif; ?>
</div>
<div class="card panel"><div class="table-responsive"><table class="table datatable align-middle mb-0">
    <thead><tr><th>Name</th><th>Username</th><th>Branch</th><th>Email</th><th>Phone</th><th>Role</th><th>Status</th><th>Active logins</th><th>Last login</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <tr>
            <td class="fw-semibold"><?= e($row['name']) ?></td>
            <td><?= e($row['username']) ?></td>
            <td><?= e($row['location_name'] ?? 'Head office') ?></td>
            <td><?= e($row['email'] ?? '-') ?></td>
            <td><?= e($row['phone'] ?? '-') ?></td>
            <td><?= e($row['role_name']) ?></td>
            <td><?= status_badge((int) $row['status']) ?></td>
            <td>
                <span class="badge text-bg-secondary"><?= (int) ($activeCounts[(int) $row['id']] ?? 0) ?></span>
                <?php if ((int) ($row['allow_multiple_logins'] ?? 0) === 1): ?>
                    <span class="badge text-bg-info">Multi-login approved</span>
                <?php endif; ?>
            </td>
            <td><?= e($row['last_login_at'] ?? 'Never') ?></td>
            <td class="text-end">
                <?php if ($canEdit): ?>
                    <a href="<?= e(url('users/' . (int) $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                    <?php if ((int) $row['id'] !== (int) (\App\Core\Auth::id() ?? 0)): ?>
                        <form method="post" action="<?= e(url('users/' . (int) $row['id'] . '/status')) ?>" class="d-inline" onsubmit="return confirm('Change this user status?');"><?= csrf_field() ?>
                            <input type="hidden" name="status" value="<?= (int) $row['status'] === 1 ? 0 : 1 ?>">
                            <button type="submit" class="btn btn-sm btn-outline-secondary" title="Change status"><i class="fa-solid fa-power-off"></i></button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div></div>
