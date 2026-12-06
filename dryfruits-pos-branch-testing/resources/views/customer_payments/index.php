<div class="d-flex justify-content-between align-items-center mb-3">
    <div><h4 class="mb-0">Customer Payments</h4><div class="text-muted small">Receipts from customers against outstanding balance.</div></div>
    <?php if ($canCreate): ?><a href="<?= e(url('customer-payments/create')) ?>" class="btn btn-sm btn-primary"><i class="fa-solid fa-plus me-1"></i>Record Payment</a><?php endif; ?>
</div>
<div class="card panel"><div class="table-responsive"><table class="table datatable align-middle mb-0">
<thead><tr><th>Date</th><th>Customer</th><th>Account</th><th>Description</th><th class="text-end">Amount</th></tr></thead>
<tbody><?php foreach ($rows as $row): ?><tr>
<td><?= e(date('d M Y H:i', strtotime((string)$row['transaction_date']))) ?></td>
<td><?= e($row['customer_name'] ?? 'Customer #' . $row['reference_id']) ?></td>
<td><?= e($row['account_name'] ?? '-') ?></td>
<td><?= e($row['description'] ?? '-') ?></td>
<td class="text-end fw-semibold"><?= e(money((float)$row['amount'])) ?></td>
</tr><?php endforeach; ?></tbody></table></div></div>
