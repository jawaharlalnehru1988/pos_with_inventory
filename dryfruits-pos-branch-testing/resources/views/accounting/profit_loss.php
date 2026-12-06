<div class="d-flex justify-content-between align-items-center mb-3"><div><h4 class="mb-0">Profit and Loss</h4><div class="text-muted small">Sales, COGS, expenses and other income from real records.</div></div></div>
<form method="get" action="<?= e(url('profit-loss')) ?>" class="row g-2 mb-3"><input type="hidden" name="r" value="profit-loss"><div class="col-md-3"><input type="date" name="from" class="form-control" value="<?= e($from) ?>"></div><div class="col-md-3"><input type="date" name="to" class="form-control" value="<?= e($to) ?>"></div><div class="col-md-2"><button class="btn btn-primary w-100">Filter</button></div></form>
<div class="card panel"><div class="panel-body"><table class="table mb-0">
<tr><th>Sales</th><td class="text-end"><?= e(money((float)$report['sales'])) ?></td></tr>
<tr><th>Less: Sales Returns</th><td class="text-end"><?= e(money((float)$report['salesRet'])) ?></td></tr>
<tr><th>Less: Cost of Goods Sold</th><td class="text-end"><?= e(money((float)$report['cogs'])) ?></td></tr>
<tr class="table-light"><th>Gross Profit</th><td class="text-end fw-semibold"><?= e(money((float)$report['gross'])) ?></td></tr>
<tr><th>Other Income</th><td class="text-end"><?= e(money((float)$report['otherIncome'])) ?></td></tr>
<tr><th>Expenses</th><td class="text-end"><?= e(money((float)$report['expenses'])) ?></td></tr>
<tr class="table-primary"><th>Net Profit / Loss</th><td class="text-end fw-bold"><?= e(money((float)$report['net'])) ?></td></tr>
</table></div></div>
