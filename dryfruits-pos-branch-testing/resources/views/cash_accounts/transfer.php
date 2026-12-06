<?php include __DIR__ . '/../partials/errors.php'; ?>
<?php
$isDeposit = ($transferType ?? 'deposit') === 'deposit';
$title = $isDeposit ? 'Deposit to Bank' : 'Withdraw to Cash';
$destinationLabel = $isDeposit ? 'Destination bank account' : 'Destination cash account';
$submitLabel = $isDeposit ? 'Deposit to Bank' : 'Withdraw to Cash';
$backRoute = $backRoute ?? ($isDeposit ? 'cash-accounts' : 'bank-accounts');
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0"><?= e($title) ?></h4>
        <div class="text-muted small">Updates both account balances, the cash ledger and the audit trail.</div>
    </div>
    <a href="<?= e(url($backRoute)) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
</div>

<div class="card panel"><form method="post" action="<?= e(url($formAction)) ?>"><?= csrf_field() ?>
<div class="panel-head"><h6>Transfer details</h6></div>
<div class="panel-body"><div class="row g-3">
    <div class="col-md-4">
        <label class="form-label">Source account</label>
        <input type="text" class="form-control" value="<?= e($sourceLabel) ?>" readonly>
        <div class="form-text">Available: <strong><?= e(money((float) $available)) ?></strong></div>
    </div>
    <div class="col-md-4">
        <label class="form-label"><?= e($destinationLabel) ?> <span class="text-danger">*</span></label>
        <select name="account_id" class="form-select" required>
            <option value="0">Select account</option>
            <?php foreach ($destinations as $destination): ?>
                <option value="<?= (int) $destination['id'] ?>" <?= selected_if($values['account_id'] ?? 0, $destination['id']) ?>>
                    <?= e($destination['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label">Amount <span class="text-danger">*</span></label>
        <input type="number" step="0.01" min="0.01" max="<?= e((string) number_format((float) $available, 2, '.', '')) ?>" name="amount" class="form-control" required value="<?= e((string) ($values['amount'] ?? '')) ?>">
    </div>
    <div class="col-md-4">
        <label class="form-label">Transfer date</label>
        <input type="date" name="transfer_date" class="form-control" required value="<?= e((string) ($values['transfer_date'] ?? date('Y-m-d'))) ?>">
    </div>
    <div class="col-md-4">
        <label class="form-label">Reference / cheque no.</label>
        <input type="text" name="reference_no" class="form-control" maxlength="100" value="<?= e((string) ($values['reference_no'] ?? '')) ?>">
    </div>
    <div class="col-md-4">
        <label class="form-label">Narration</label>
        <input type="text" name="description" class="form-control" maxlength="255" value="<?= e((string) ($values['description'] ?? '')) ?>">
    </div>
</div></div>
<div class="panel-head border-top"><button type="submit" class="btn btn-primary" data-shortcut-save><i class="fa-solid fa-arrow-right-arrow-left me-1"></i><?= e($submitLabel) ?></button></div>
</form></div>
