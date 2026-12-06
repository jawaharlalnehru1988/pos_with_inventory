<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Roles and Permissions</h4>
        <div class="text-muted small">Control what each role can see and do. Permission changes take effect on the next page load.</div>
    </div>
    <?php if ($canEdit): ?><a href="<?= e(url('roles/create')) ?>" class="btn btn-sm btn-primary"><i class="fa-solid fa-plus me-1"></i>New Role</a><?php endif; ?>
</div>
<div class="card panel"><div class="table-responsive"><table class="table datatable align-middle mb-0">
    <thead><tr><th>Role</th><th>Description</th><th class="text-end">Permissions</th><th class="text-end">Users</th><th>Type</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <tr>
            <td class="fw-semibold"><?= e($row['name']) ?></td>
            <td><?= e($row['description'] ?? '-') ?></td>
            <td class="text-end"><?= (int) $row['permission_count'] ?></td>
            <td class="text-end"><?= (int) $row['user_count'] ?></td>
            <td><?= (int) $row['is_system'] === 1 ? '<span class="badge bg-secondary">System</span>' : '<span class="badge bg-info text-dark">Custom</span>' ?></td>
            <td class="text-end">
                <a href="<?= e(url('roles/' . (int) $row['id'] . '/permissions')) ?>" class="btn btn-sm btn-outline-primary" title="Permissions"><i class="fa-solid fa-key"></i></a>
                <?php if ($canEdit): ?><a href="<?= e(url('roles/' . (int) $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-secondary" title="Edit"><i class="fa-solid fa-pen"></i></a><?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div></div>
