<div class="d-flex justify-content-between align-items-center mb-3">
    <div><h4 class="mb-0">Income</h4><div class="text-muted small">Record non-sales income.</div></div>
    <?php if ($canCreate): ?><a href="<?= e(url('income/create')) ?>" class="btn btn-sm btn-primary"><i class="fa-solid fa-plus me-1"></i>New Income</a><?php endif; ?>
</div>
<div class="card panel"><div class="table-responsive">
<table class="table datatable align-middle mb-0">
<thead><tr><th>Date</th><th>No.</th><th>Source</th><th>Account</th><th>Customer</th><th class="text-end">Amount</th><th>Status</th><th></th></tr></thead>
<tbody>
<?php foreach ($rows as $row): ?>
<tr>
    <td><?= e(date('d M Y', strtotime((string)$row['income_date']))) ?></td>
    <td class="fw-semibold"><?= e($row['income_no']) ?></td>
    <td><?= e($row['source']) ?></td>
    <td><?= e($row['account_name'] ?? '-') ?></td>
    <td><?= e($row['customer_name'] ?? '-') ?></td>
    <td class="text-end"><?= e(money((float)$row['amount'])) ?></td>
    <td><?= status_badge((string)$row['status']) ?></td>
    <td class="text-end"><?php if (($row['status'] ?? '') !== 'cancelled'): ?><form method="post" action="<?= e(url('income/' . (int)$row['id'] . '/cancel')) ?>" class="d-inline" data-confirm="Cancel this income?"><?= csrf_field() ?><button type="submit" class="btn btn-sm btn-outline-danger">Cancel</button></form><?php endif; ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
