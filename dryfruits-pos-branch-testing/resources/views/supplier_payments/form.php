<?php include __DIR__ . '/../partials/errors.php'; ?>
<?php
$purchaseSelected = (int) ($values['purchase_id'] ?? 0);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Record Supplier Payment</h4>
        <div class="text-muted small">Payments reduce the outstanding bill balance and the supplier ledger balance.</div>
    </div>
    <a href="<?= e(url('supplier-payments')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e(url('supplier-payments')) ?>">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card panel">
                <div class="panel-head"><h6>Payment details</h6></div>
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Purchase bill</label>
                            <select name="purchase_id" id="paymentPurchase" class="form-select" required>
                                <option value="">Select bill with outstanding balance</option>
                                <?php foreach ($purchases as $purchase): ?>
                                    <option value="<?= (int) $purchase['id'] ?>"
                                            data-balance="<?= e((string) $purchase['balance']) ?>"
                                            <?= selected_if($purchaseSelected, $purchase['id']) ?>>
                                        <?= e($purchase['purchase_no']) ?> &middot;
                                        <?= e(!empty($purchase['supplier_name']) ? $purchase['supplier_name'] : 'Walk-in Supplier') ?> &middot;
                                        Due <?= e(money((float) $purchase['balance'])) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Payment date</label>
                            <input type="date" name="payment_date" class="form-control" value="<?= e((string) ($values['payment_date'] ?? date('Y-m-d'))) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Payment method</label>
                            <select name="payment_method" class="form-select">
                                <?php foreach ($methods as $method): ?>
                                    <option value="<?= e($method['code']) ?>" <?= selected_if($values['payment_method'] ?? 'cash', $method['code']) ?>>
                                        <?= e($method['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Amount</label>
                            <input type="number" step="0.01" min="0.01" name="amount" id="paymentAmount" class="form-control" value="<?= e((string) ($values['amount'] ?? '0')) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Account (optional)</label>
                            <select name="account_id" class="form-select">
                                <option value="0">No account</option>
                                <?php foreach ($accounts as $account): ?>
                                    <option value="<?= (int) $account['id'] ?>" <?= selected_if($values['account_id'] ?? 0, $account['id']) ?>><?= e($account['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Reference (optional)</label>
                            <input type="text" name="reference_no" class="form-control" maxlength="100" value="<?= e((string) ($values['reference_no'] ?? '')) ?>">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card panel">
                <div class="panel-head"><h6>Outstanding balance</h6></div>
                <div class="panel-body">
                    <div class="display-6 fw-bold" id="paymentBalance">Rs 0.00</div>
                    <div class="form-text mb-3">The amount cannot exceed the outstanding balance of the selected bill.</div>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary" data-shortcut-save>
                            <i class="fa-solid fa-indian-rupee-sign me-1"></i>Save Payment
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
(function () {
    'use strict';
    var select = document.getElementById('paymentPurchase');
    var display = document.getElementById('paymentBalance');
    var amount = document.getElementById('paymentAmount');
    if (!select || !display) { return; }
    function refresh() {
        var option = select.options[select.selectedIndex];
        var balance = option && option.value ? (parseFloat(option.getAttribute('data-balance')) || 0) : 0;
        display.textContent = 'Rs ' + balance.toFixed(2);
        if (amount) { amount.max = balance.toFixed(2); }
    }
    select.addEventListener('change', refresh);
    refresh();
})();
</script>
