<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Branch Locations</h4>
        <div class="text-muted small">Hub, branch and internal stock locations used for transfers and login assignment.</div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('branches')) ?>" class="btn btn-sm btn-outline-secondary">Back</a>
        <a href="<?= e(url('branches/locations/create')) ?>" class="btn btn-sm btn-primary"><i class="fa-solid fa-plus me-1"></i>New location</a>
    </div>
</div>
<div class="card panel"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Name</th><th>Code</th><th>Type</th><th>Address</th><th>Phone</th><th>GSTIN</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <tr>
            <td class="fw-semibold"><?= e((string) $row['name']) ?></td>
            <td><?= e((string) $row['code']) ?></td>
            <td><?= e(ucfirst((string) $row['type'])) ?></td>
            <td><?= e((string) ($row['address'] ?? '-')) ?></td>
            <td><?= e((string) ($row['phone'] ?? '-')) ?></td>
            <td><?= e((string) ($row['gstin'] ?? '-')) ?></td>
            <td><?= status_badge((int) $row['status']) ?></td>
            <td><a href="<?= e(url('branches/locations/' . (int) $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-secondary">Edit</a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div></div>
