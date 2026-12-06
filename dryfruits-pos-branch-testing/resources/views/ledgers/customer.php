<div class="d-flex justify-content-between align-items-center mb-3"><div><h4 class="mb-0">Customer Ledger</h4><div class="text-muted small">Sales, receipts, returns and credit notes.</div></div></div>
<div class="card panel mb-3"><div class="panel-body"><form method="get" action="<?= e(url('customer-ledger')) ?>" class="row g-2 align-items-end">
<input type="hidden" name="r" value="customer-ledger">
<div class="col-md-3"><label class="form-label">Customer</label><select name="customer_id" class="form-select"><option value="0">All customers</option><?php foreach ($customers as $c): ?><option value="<?= (int)$c['id'] ?>" <?= selected_if($customerId, $c['id']) ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
<div class="col-md-2"><label class="form-label">Financial year</label><select name="financial_year_id" class="form-select"><?php foreach ($years as $year): ?><option value="<?= (int)$year['id'] ?>" <?= selected_if($financialYearId, $year['id']) ?>><?= e($year['label']) ?></option><?php endforeach; ?></select></div>
<div class="col-md-2"><label class="form-label">From</label><input type="date" name="from" class="form-control" value="<?= e($from) ?>"></div>
<div class="col-md-2"><label class="form-label">To</label><input type="date" name="to" class="form-control" value="<?= e($to) ?>"></div>
<div class="col-md-2"><button class="btn btn-primary w-100">Filter</button></div>
</form></div></div>
<div class="card panel"><div class="table-responsive"><table class="table datatable align-middle mb-0">
<thead><tr><th>Date</th><th>Type</th><th>Reference</th><th>Party</th><th class="text-end">Debit</th><th class="text-end">Credit</th></tr></thead>
<tbody><?php foreach ($rows as $r): ?><tr>
<td><?= e($r['entry_date'] ? date('d M Y', strtotime((string)$r['entry_date'])) : '-') ?></td>
<td><?= e($r['entry_type']) ?></td><td><?= e($r['reference']) ?></td><td><?= e($r['party'] ?? '-') ?></td>
<td class="text-end"><?= (float)$r['debit'] > 0 ? e(money((float)$r['debit'])) : '-' ?></td>
<td class="text-end"><?= (float)$r['credit'] > 0 ? e(money((float)$r['credit'])) : '-' ?></td>
</tr><?php endforeach; ?></tbody></table></div></div>
