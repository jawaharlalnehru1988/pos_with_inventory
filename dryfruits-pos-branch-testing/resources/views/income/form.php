<?php include __DIR__ . '/../partials/errors.php'; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">New Income</h4>
    <a href="<?= e(url('income')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
</div>
<div class="card panel"><form method="post" action="<?= e(url($formAction)) ?>"><?= csrf_field() ?>
<div class="panel-body"><div class="row g-3">
    <div class="col-md-3"><label class="form-label">Date <span class="text-danger">*</span></label><input type="date" name="income_date" class="form-control" required value="<?= e($row['income_date'] ?? date('Y-m-d')) ?>"></div>
    <div class="col-md-3"><label class="form-label">Source <span class="text-danger">*</span></label><input type="text" name="source" class="form-control" required value="<?= e($row['source'] ?? '') ?>"></div>
    <div class="col-md-3"><label class="form-label">Amount <span class="text-danger">*</span></label><input type="number" step="0.01" min="0.01" name="amount" class="form-control" required value="<?= e((string)($row['amount'] ?? '')) ?>"></div>
    <div class="col-md-3"><label class="form-label">Payment Method</label><select name="payment_method" class="form-select"><?php foreach (['cash'=>'Cash','upi'=>'UPI','card'=>'Card','bank'=>'Bank Transfer'] as $k=>$v): ?><option value="<?= e($k) ?>" <?= selected_if($row['payment_method'] ?? 'cash', $k) ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label">Cash/Bank Account</label><select name="account_id" class="form-select"><option value="0">None</option><?php foreach ($accounts as $a): ?><option value="<?= (int)$a['id'] ?>" <?= selected_if($row['account_id'] ?? 0, $a['id']) ?>><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label">Customer</label><select name="customer_id" class="form-select"><option value="0">None</option><?php foreach ($customers as $c): ?><option value="<?= (int)$c['id'] ?>" <?= selected_if($row['customer_id'] ?? 0, $c['id']) ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="posted" <?= selected_if($row['status'] ?? 'posted', 'posted') ?>>Posted</option><option value="draft" <?= selected_if($row['status'] ?? 'posted', 'draft') ?>>Draft</option></select></div>
    <div class="col-12"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2"><?= e($row['description'] ?? '') ?></textarea></div>
</div></div>
<div class="panel-head border-top"><button type="submit" class="btn btn-primary" data-shortcut-save><i class="fa-solid fa-floppy-disk me-1"></i>Save Income</button></div>
</form></div>
