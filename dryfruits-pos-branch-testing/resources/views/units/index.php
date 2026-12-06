<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Units</h4>
        <div class="text-muted small">Weight, pack and piece units used by products.</div>
    </div>
    <a href="<?= e(url('units/create')) ?>" class="btn btn-sm btn-primary">
        <i class="fa-solid fa-plus me-1"></i>New Unit
    </a>
</div>

<div class="alert alert-info small">
    <i class="fa-solid fa-circle-info me-2"></i>
    <strong>conversion to base</strong> tells the system how many base units (normally grams) one unit represents.
    Product-specific pack conversions are entered on the product form.
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Unit</th>
                <th>Symbol</th>
                <th class="text-end">Conversion to base</th>
                <th>Used by</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><strong><?= e($row['name']) ?></strong></td>
                    <td><?= e($row['symbol']) ?></td>
                    <td class="text-end"><?= e(rtrim(rtrim((string) $row['conversion_to_base'], '0'), '.')) ?></td>
                    <td><?= (int) $row['usage_count'] ?></td>
                    <td><?= status_badge($row['status']) ?></td>
                    <td class="text-end">
                        <a href="<?= e(url('units/' . $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary">
                            <i class="fa-solid fa-pen"></i>
                        </a>
                        <form method="post" action="<?= e(url('units/' . $row['id'] . '/delete')) ?>" class="d-inline" data-confirm="Delete unit &quot;<?= e($row['name']) ?>&quot;?">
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
