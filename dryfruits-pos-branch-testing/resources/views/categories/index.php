<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Categories</h4>
        <div class="text-muted small">Organise products into groups and parent groups.</div>
    </div>
    <a href="<?= e(url('categories/create')) ?>" class="btn btn-sm btn-primary">
        <i class="fa-solid fa-plus me-1"></i>New Category
    </a>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Name</th>
                <th>Parent</th>
                <th>Products</th>
                <th>Label discount</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><strong><?= e($row['name']) ?></strong></td>
                    <td><?= e($row['parent_name'] ?? '-') ?></td>
                    <td><?= (int) $row['product_count'] ?></td>
                    <td><?= e(rtrim(rtrim(number_format((float) ($row['label_discount_percent'] ?? 0), 2), '0'), '.')) ?>%</td>
                    <td><?= status_badge($row['status']) ?></td>
                    <td class="text-end">
                        <a href="<?= e(url('categories/' . $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary">
                            <i class="fa-solid fa-pen"></i>
                        </a>
                        <form method="post" action="<?= e(url('categories/' . $row['id'] . '/delete')) ?>" class="d-inline" data-confirm="Delete category &quot;<?= e($row['name']) ?>&quot;?">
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
