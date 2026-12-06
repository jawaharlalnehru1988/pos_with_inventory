<?php include __DIR__ . '/../partials/errors.php'; ?>
<?php
$productOptions = '';
foreach ($products as $product) {
    $productOptions .= '<option value="' . (int) $product['id'] . '">' . e($product['name'])
        . ($product['sku'] ? ' (' . e($product['sku']) . ')' : '') . '</option>';
}
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">New Credit Note</h4>
        <div class="text-muted small">Issue a credit note against a customer. Issued notes reduce the customer balance.</div>
    </div>
    <a href="<?= e(url('credit-notes')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e(url('credit-notes')) ?>" id="creditNoteForm">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Credit note details</h6></div>
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label">Customer</label>
                            <select name="customer_id" class="form-select" required>
                                <option value="">Select customer</option>
                                <?php foreach ($customers as $customer): ?>
                                    <option value="<?= (int) $customer['id'] ?>" <?= selected_if($values['customer_id'] ?? 0, $customer['id']) ?>>
                                        <?= e($customer['name']) ?><?= $customer['phone'] ? ' &middot; ' . e($customer['phone']) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Invoice (optional)</label>
                            <select name="sale_id" class="form-select">
                                <option value="">Not linked</option>
                                <?php foreach ($sales as $sale): ?>
                                    <option value="<?= (int) $sale['id'] ?>" <?= selected_if($values['sale_id'] ?? 0, $sale['id']) ?>>
                                        <?= e($sale['invoice_no']) ?> &middot; <?= e(money((float) $sale['total'])) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Note date</label>
                            <input type="date" name="note_date" class="form-control" value="<?= e((string) ($values['note_date'] ?? date('Y-m-d'))) ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Reason</label>
                            <input type="text" name="reason" class="form-control" maxlength="255" value="<?= e((string) ($values['reason'] ?? '')) ?>" placeholder="Price adjustment, damage allowance...">
                        </div>
                    </div>
                </div>
            </div>

            <div class="card panel">
                <div class="panel-head">
                    <h6>Note lines</h6>
                    <button type="button" class="btn btn-sm btn-outline-primary"
                            data-add-row-target="#creditNoteItems" data-template="creditNoteTemplate">
                        <i class="fa-solid fa-plus me-1"></i>Add line
                    </button>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                        <tr>
                            <th>Description</th>
                            <th style="width:18%">Product (optional)</th>
                            <th style="width:10%">Qty</th>
                            <th style="width:14%">Amount</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody id="creditNoteItems">
                        <?php foreach ($values['items'] ?? [] as $index => $item): ?>
                            <tr>
                                <td><input type="text" name="items[<?= e((string) $index) ?>][description]" class="form-control form-control-sm cn-desc" value="<?= e((string) ($item['description'] ?? '')) ?>" required></td>
                                <td>
                                    <select name="items[<?= e((string) $index) ?>][product_id]" class="form-select form-select-sm">
                                        <option value="">None</option>
                                        <?php foreach ($products as $product): ?>
                                            <option value="<?= (int) $product['id'] ?>" <?= selected_if($item['product_id'] ?? 0, $product['id']) ?>><?= e($product['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input type="number" step="0.0001" min="0" name="items[<?= e((string) $index) ?>][quantity]" class="form-control form-control-sm" value="<?= e((string) ($item['quantity'] ?? '0')) ?>"></td>
                                <td><input type="number" step="0.01" min="0" name="items[<?= e((string) $index) ?>][amount]" class="form-control form-control-sm cn-amount" value="<?= e((string) ($item['amount'] ?? '0')) ?>"></td>
                                <td><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card panel">
                <div class="panel-head"><h6>Credit note summary</h6></div>
                <div class="panel-body">
                    <div class="mb-3">
                        <label class="form-label">Amount (used when no lines are entered)</label>
                        <input type="number" step="0.01" min="0" name="amount" id="cnAmount" class="form-control" value="<?= e((string) ($values['amount'] ?? '0')) ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="draft" <?= selected_if($values['status'] ?? 'draft', 'draft') ?>>Draft (no balance change)</option>
                            <option value="issued" <?= selected_if($values['status'] ?? '', 'issued') ?>>Issued (reduce customer balance)</option>
                        </select>
                    </div>
                    <table class="table table-sm mb-3">
                        <tr class="table-active"><td class="fw-bold">Total</td><td class="text-end fw-bold fs-5" id="cnTotal">0.00</td></tr>
                    </table>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary" data-shortcut-save>
                            <i class="fa-solid fa-floppy-disk me-1"></i>Save Credit Note
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<template id="creditNoteTemplate">
    <tr>
        <td><input type="text" name="items[__INDEX__][description]" class="form-control form-control-sm cn-desc" required></td>
        <td>
            <select name="items[__INDEX__][product_id]" class="form-select form-select-sm">
                <option value="">None</option>
                <?= $productOptions ?>
            </select>
        </td>
        <td><input type="number" step="0.0001" min="0" name="items[__INDEX__][quantity]" class="form-control form-control-sm" value="0"></td>
        <td><input type="number" step="0.01" min="0" name="items[__INDEX__][amount]" class="form-control form-control-sm cn-amount" value="0"></td>
        <td><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
    </tr>
</template>

<script>
(function () {
    'use strict';
    var form = document.getElementById('creditNoteForm');
    if (!form) { return; }
    function refresh() {
        var total = 0;
        form.querySelectorAll('.cn-amount').forEach(function (input) { total += parseFloat(input.value) || 0; });
        if (total <= 0) { total = parseFloat(document.getElementById('cnAmount').value) || 0; }
        document.getElementById('cnTotal').textContent = total.toFixed(2);
    }
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    refresh();
})();
</script>
