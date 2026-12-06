<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Backup and Restore</h4>
        <div class="text-muted small">Local database backups include every table and row. Restore replaces the current database.</div>
    </div>
    <?php if ($canCreate): ?>
        <form method="post" action="<?= e(url('backup')) ?>" class="d-flex gap-2"><?= csrf_field() ?>
            <input type="text" name="notes" class="form-control form-control-sm" placeholder="Backup note (optional)" maxlength="255">
            <button type="submit" class="btn btn-sm btn-primary"><i class="fa-solid fa-database me-1"></i>Create Backup</button>
        </form>
    <?php endif; ?>
</div>
<div class="alert alert-warning small">
    <i class="fa-solid fa-triangle-exclamation me-2"></i>
    Restoring is destructive: current data is replaced by the selected backup. Download a fresh backup before restoring.
    Automatic backups: <strong><?= $autoBackup ? 'On' : 'Off' ?></strong>. Retention: <strong><?= (int) $retentionDays ?> days</strong> for automatic backups.
</div>
<?php if ($canRestore): ?>
    <div class="card panel mb-3">
        <div class="card-header py-2"><strong><i class="fa-solid fa-file-arrow-up me-1"></i>Upload a Downloaded Backup</strong></div>
        <div class="card-body">
            <form method="post" action="<?= e(url('backup/upload')) ?>" enctype="multipart/form-data" class="row g-2 align-items-end"><?= csrf_field() ?>
                <div class="col-md-4">
                    <label class="form-label small mb-1" for="backup_file">Backup SQL file</label>
                    <input class="form-control form-control-sm" type="file" id="backup_file" name="backup_file" accept=".sql,text/plain" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small mb-1" for="expected_checksum">Expected SHA-256 <span class="text-muted">(optional)</span></label>
                    <input class="form-control form-control-sm" type="text" id="expected_checksum" name="expected_checksum" maxlength="64" placeholder="Copy from the backup list">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1" for="upload_notes">Note <span class="text-muted">(optional)</span></label>
                    <input class="form-control form-control-sm" type="text" id="upload_notes" name="notes" maxlength="255" placeholder="e.g. Off-site copy">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-sm btn-outline-primary w-100"><i class="fa-solid fa-upload me-1"></i>Upload for Restore</button>
                </div>
            </form>
            <div class="form-text mt-2">The file is stored in <code>storage/backups/</code>, checksum-verified and added to the list. Use the Restore button on its row afterwards. Leave the checksum blank to calculate it from the uploaded file.</div>
        </div>
    </div>
<?php endif; ?>
<div class="card panel"><div class="table-responsive"><table class="table datatable align-middle mb-0">
    <thead><tr><th>File</th><th>Type</th><th>Status</th><th class="text-end">Size</th><th>Checksum</th><th>Created by</th><th>Created</th><th>Restored</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <tr>
            <td class="fw-semibold"><div><?= e($row['filename']) ?></div><?php if (!empty($row['notes'])): ?><div class="text-muted small"><?= e($row['notes']) ?></div><?php endif; ?></td>
            <td><?= e(ucfirst((string) $row['backup_type'])) ?></td>
            <td><?= status_badge((string) $row['status']) ?></td>
            <td class="text-end"><?= e(number_format((float) $row['size_bytes'] / 1024, 1)) ?> KB</td>
            <td><code><?= e(mb_substr((string) ($row['checksum'] ?? '-'), 0, 12)) ?></code></td>
            <td><?= e($row['created_by_name'] ?? 'System') ?></td>
            <td><?= e($row['created_at']) ?></td>
            <td><?= e($row['restored_at'] ?? '-') ?></td>
            <td class="text-end">
                <?php if ($canDownload): ?><a href="<?= e(url('backup/' . (int) $row['id'] . '/download')) ?>" class="btn btn-sm btn-outline-primary" title="Download"><i class="fa-solid fa-download"></i></a><?php endif; ?>
                <?php if ($canRestore): ?>
                    <form method="post" action="<?= e(url('backup/' . (int) $row['id'] . '/restore')) ?>" class="d-inline" onsubmit="return confirm('Replace the current database with this backup? This cannot be undone.');"><?= csrf_field() ?>
                        <input type="hidden" name="confirm" value="yes">
                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Restore"><i class="fa-solid fa-rotate-left"></i></button>
                    </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div></div>
