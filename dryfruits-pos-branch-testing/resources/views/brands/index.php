<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Brands</h4>
        <div class="text-muted small">Manage product brands and suppliers' labels.</div>
    </div>
    <a href="<?= e(url('brands/create')) ?>" class="btn btn-sm btn-primary">
        <i class="fa-solid fa-plus me-1"></i>New Brand
    </a>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Name</th>
                <th>Description</th>
                <th>Products</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><strong><?= e($row['name']) ?></strong></td>
                    <td class="text-muted small"><?= e($row['description'] ?? '-') ?></td>
                    <td><?= (int) $row['product_count'] ?></td>
                    <td><?= status_badge($row['status']) ?></td>
                    <td class="text-end">
                        <a href="<?= e(url('brands/' . $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary">
                            <i class="fa-solid fa-pen"></i>
                        </a>
                        <form method="post" action="<?= e(url('brands/' . $row['id'] . '/delete')) ?>" class="d-inline" data-confirm="Delete brand &quot;<?= e($row['name']) ?>&quot;?">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
