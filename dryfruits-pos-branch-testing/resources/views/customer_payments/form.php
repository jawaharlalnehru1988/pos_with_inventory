<?php include __DIR__ . '/../partials/errors.php'; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">Record Customer Payment</h4>
    <a href="<?= e(url('customer-payments')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
</div>
<div class="card panel"><form method="post" action="<?= e(url('customer-payments')) ?>"><?= csrf_field() ?>
<div class="panel-body"><div class="row g-3">
    <div class="col-md-4"><label class="form-label">Customer <span class="text-danger">*</span></label><select name="customer_id" class="form-select" required><option value="">Select customer</option><?php foreach ($customers as $c): ?><option value="<?= (int)$c['id'] ?>" <?= selected_if($values['customer_id'] ?? 0, $c['id']) ?>><?= e($c['name']) ?> (<?= e(money((float)$c['balance'])) ?>)</option><?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label">Account <span class="text-danger">*</span></label><select name="account_id" class="form-select" required><option value="">Select account</option><?php foreach ($accounts as $a): ?><option value="<?= (int)$a['id'] ?>" <?= selected_if($values['account_id'] ?? 0, $a['id']) ?>><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label">Payment date <span class="text-danger">*</span></label><input type="date" name="payment_date" class="form-control" required value="<?= e($values['payment_date'] ?? date('Y-m-d')) ?>"></div>
    <div class="col-md-4"><label class="form-label">Amount <span class="text-danger">*</span></label><input type="number" step="0.01" min="0.01" name="amount" class="form-control" required value="<?= e((string)($values['amount'] ?? '')) ?>"></div>
    <div class="col-md-8"><label class="form-label">Notes</label><input type="text" name="notes" class="form-control" value="<?= e($values['notes'] ?? '') ?>"></div>
</div></div>
<div class="panel-head border-top"><button type="submit" class="btn btn-primary" data-shortcut-save><i class="fa-solid fa-floppy-disk me-1"></i>Save Payment</button></div>
</form></div>
