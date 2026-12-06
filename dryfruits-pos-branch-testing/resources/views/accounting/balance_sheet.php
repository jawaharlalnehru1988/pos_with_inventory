<div class="d-flex justify-content-between align-items-center mb-3"><div><h4 class="mb-0">Balance Sheet</h4><div class="text-muted small">Current balances from cash, receivables, inventory and payables.</div></div></div>
<div class="row g-3">
<div class="col-md-6"><div class="card panel"><div class="panel-head"><h6 class="mb-0">Assets</h6></div><div class="panel-body"><table class="table mb-0">
<tr><th>Cash / Bank / UPI</th><td class="text-end"><?= e(money((float)$report['cash'])) ?></td></tr>
<tr><th>Accounts Receivable</th><td class="text-end"><?= e(money((float)$report['receivable'])) ?></td></tr>
<tr><th>Inventory Value</th><td class="text-end"><?= e(money((float)$report['inventory'])) ?></td></tr>
<tr class="table-light"><th>Total Assets</th><td class="text-end fw-semibold"><?= e(money((float)$report['assets'])) ?></td></tr>
</table></div></div></div>
<div class="col-md-6"><div class="card panel"><div class="panel-head"><h6 class="mb-0">Liabilities & Equity</h6></div><div class="panel-body"><table class="table mb-0">
<tr><th>Accounts Payable</th><td class="text-end"><?= e(money((float)$report['payable'])) ?></td></tr>
<tr class="table-light"><th>Total Liabilities</th><td class="text-end fw-semibold"><?= e(money((float)$report['liabilities'])) ?></td></tr>
<tr><th>Equity / Net Position</th><td class="text-end"><?= e(money((float)$report['equity'])) ?></td></tr>
<tr class="table-primary"><th>Total</th><td class="text-end fw-bold"><?= e(money((float)$report['liabilities'] + (float)$report['equity'])) ?></td></tr>
</table></div></div></div>
</div>
