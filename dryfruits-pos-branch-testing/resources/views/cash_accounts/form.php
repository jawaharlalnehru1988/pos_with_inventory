<?php include __DIR__ . '/../partials/errors.php'; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><?= $isEdit ? 'Edit Account' : 'New Account' ?></h4>
    <a href="<?= e(url('cash-accounts')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
</div>
<div class="card panel"><form method="post" action="<?= e(url($formAction)) ?>"><?= csrf_field() ?>
<div class="panel-body"><div class="row g-3">
    <div class="col-md-4"><label class="form-label">Account name <span class="text-danger">*</span></label><input type="text" name="name" class="form-control" required value="<?= e($row['name'] ?? '') ?>"></div>
    <div class="col-md-4"><label class="form-label">Type</label><select name="account_type" class="form-select"><?php foreach (['cash'=>'Cash','bank'=>'Bank','upi'=>'UPI'] as $k=>$v): ?><option value="<?= e($k) ?>" <?= selected_if($row['account_type'] ?? 'cash', $k) ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label">Opening balance</label><input type="number" step="0.01" name="opening_balance" class="form-control" value="<?= e((string)($row['opening_balance'] ?? '0.00')) ?>"></div>
    <div class="col-md-4"><label class="form-label">Bank name</label><input type="text" name="bank_name" class="form-control" value="<?= e($row['bank_name'] ?? '') ?>"></div>
    <div class="col-md-4"><label class="form-label">Account number</label><input type="text" name="account_number" class="form-control" value="<?= e($row['account_number'] ?? '') ?>"></div>
    <div class="col-md-4"><label class="form-label">IFSC</label><input type="text" name="ifsc" class="form-control" value="<?= e($row['ifsc'] ?? '') ?>"></div>
    <div class="col-md-4"><label class="form-label">Branch</label><input type="text" name="branch" class="form-control" value="<?= e($row['branch'] ?? '') ?>"></div>
    <div class="col-md-4"><label class="form-label">Status</label><select name="is_active" class="form-select"><option value="1" <?= selected_if($row['is_active'] ?? 1, 1) ?>>Active</option><option value="0" <?= selected_if($row['is_active'] ?? 1, 0) ?>>Inactive</option></select></div>
</div></div>
<div class="panel-head border-top"><button type="submit" class="btn btn-primary" data-shortcut-save><i class="fa-solid fa-floppy-disk me-1"></i>Save Account</button></div>
</form></div>
