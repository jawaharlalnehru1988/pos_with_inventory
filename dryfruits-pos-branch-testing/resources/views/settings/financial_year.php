<?php
$active = 'financial-year';
include __DIR__ . '/_tabs.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Financial Year</h4>
        <div class="text-muted small">Indian financial year: 1 April to 31 March. Closing balances become the next year's opening balances.</div>
    </div>
</div>

<?php if ($errors !== []): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card panel h-100"><div class="panel-body">
            <h5 class="mb-3">Current financial year</h5>
            <div class="d-flex justify-content-between border-bottom py-2"><span class="text-muted">Year</span><strong><?= e($current['label']) ?></strong></div>
            <div class="d-flex justify-content-between border-bottom py-2"><span class="text-muted">From</span><strong><?= e(date('d M Y', strtotime((string) $current['start_date']))) ?></strong></div>
            <div class="d-flex justify-content-between py-2"><span class="text-muted">To</span><strong><?= e(date('d M Y', strtotime((string) $current['end_date']))) ?></strong></div>
        </div></div>
    </div>
    <div class="col-lg-6">
        <div class="card panel h-100"><div class="panel-body">
            <h5 class="mb-3">Next financial year</h5>
            <div class="d-flex justify-content-between border-bottom py-2"><span class="text-muted">Year</span><strong class="text-primary"><?= e($next['label']) ?></strong></div>
            <div class="d-flex justify-content-between border-bottom py-2"><span class="text-muted">From</span><strong><?= e(date('d M Y', strtotime($next['start_date']))) ?></strong></div>
            <div class="d-flex justify-content-between py-2"><span class="text-muted">To</span><strong><?= e(date('d M Y', strtotime($next['end_date']))) ?></strong></div>
        </div></div>
    </div>
</div>

<div class="card panel mt-3"><div class="panel-body">
    <h5 class="mb-2">Balances that will be carried forward</h5>
    <div class="text-muted small mb-3">The outstanding balance of every record becomes its opening balance in <?= e($next['label']) ?>. Past transactions stay in history; nothing is deleted or copied.</div>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Ledger</th><th class="text-end">Records</th><th class="text-end">Opening balance to carry</th></tr></thead>
        <tbody>
        <?php foreach ($previewRows as $row): ?>
            <tr>
                <td><?= e($row['label']) ?></td>
                <td class="text-end"><?= (int) $row['count'] ?></td>
                <td class="text-end fw-semibold"><?= e(money((float) $row['total'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div></div>

<div class="card panel mt-3 border-warning"><div class="panel-body">
    <h5 class="mb-2"><i class="fa-solid fa-triangle-exclamation text-warning me-2"></i>Start <?= e($next['label']) ?></h5>
    <p class="text-muted small mb-3">
        This action is audited and should be done once at year end. It updates the opening balance of all customers,
        suppliers, cash/bank accounts and ledger accounts. The active financial year changes immediately.
    </p>
    <form method="post" action="<?= e(url('settings/financial-year/change')) ?>" data-confirm="Start financial year <?= e($next['label']) ?> and carry all closing balances forward?">
        <?= csrf_field() ?>
        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" value="1" id="confirm_financial_year" name="confirm" required>
            <label class="form-check-label" for="confirm_financial_year">I understand that closing balances will become the opening balances of <?= e($next['label']) ?>.</label>
        </div>
        <button type="submit" class="btn btn-warning"><i class="fa-solid fa-arrow-right me-1"></i>Change to <?= e($next['label']) ?></button>
    </form>
</div></div>

<div class="card panel mt-3"><div class="panel-body">
    <h5 class="mb-3">Financial year history</h5>
    <div class="table-responsive"><table class="table datatable align-middle mb-0">
        <thead><tr><th>Year</th><th>From</th><th>To</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($years as $year): ?>
            <tr>
                <td class="fw-semibold"><?= e($year['label']) ?></td>
                <td><?= e(date('d M Y', strtotime((string) $year['start_date']))) ?></td>
                <td><?= e(date('d M Y', strtotime((string) $year['end_date']))) ?></td>
                <td>
                    <?php if ($year['status'] === 'active'): ?>
                        <span class="badge bg-success">Active</span>
                    <?php else: ?>
                        <span class="badge bg-secondary">Closed</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div></div>
