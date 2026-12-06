<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Expense Categories</h4>
        <div class="text-muted small">Categorise shop expenses for reports and controls.</div>
    </div>
    <?php if ($canCreate): ?>
        <a href="<?= e(url('expense-categories/create')) ?>" class="btn btn-sm btn-primary"><i class="fa-solid fa-plus me-1"></i>New Category</a>
    <?php endif; ?>
</div>
<div class="card panel"><div class="table-responsive">
<table class="table datatable align-middle mb-0">
<thead><tr><th>Name</th><th>Parent</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
<tbody>
<?php foreach ($rows as $row): ?>
<tr>
    <td><strong><?= e($row['name']) ?></strong></td>
    <td><?= e($row['parent_name'] ?? '-') ?></td>
    <td><?= status_badge((int) $row['is_active']) ?></td>
    <td class="text-end">
        <a href="<?= e(url('expense-categories/' . (int) $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-pen"></i></a>
        <form method="post" action="<?= e(url('expense-categories/' . (int) $row['id'] . '/delete')) ?>" class="d-inline" data-confirm="Delete this expense category?">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
        </form>
    </td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
