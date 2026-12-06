<?php $active = 'invoice'; include __DIR__ . '/_tabs.php'; include __DIR__ . '/../partials/errors.php'; ?>

<form method="post" action="<?= e(url('settings/invoice')) ?>">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Document number prefixes</h6></div>
                <div class="panel-body">
                    <?php
                    $prefixes = [
                        'invoice_prefix' => 'Sales invoice',
                        'purchase_prefix' => 'Purchase bill',
                        'quotation_prefix' => 'Quotation',
                        'expense_prefix' => 'Expense voucher',
                        'income_prefix' => 'Income voucher',
                    ];
                    ?>
                    <div class="row g-3">
                        <?php foreach ($prefixes as $key => $label): ?>
                            <div class="col-md-6">
                                <label class="form-label"><?= e($label) ?></label>
                                <input type="text" name="<?= e($key) ?>" class="form-control" required maxlength="12" value="<?= e($values[$key] ?? '') ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="form-text mt-2">Numbers are generated safely from `document_sequences` in later phases.</div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Print content</h6></div>
                <div class="panel-body">
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="show_gstin_on_invoice" value="1" id="showGstin" <?= checked_if($values['show_gstin_on_invoice'] ?? '0', '1') ?>>
                        <label class="form-check-label" for="showGstin">Show GSTIN on invoice</label>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Terms printed on invoice</label>
                        <textarea name="invoice_terms" class="form-control" rows="3" maxlength="500"><?= e($values['invoice_terms'] ?? '') ?></textarea>
                    </div>
                    <div>
                        <label class="form-label">Invoice note</label>
                        <textarea name="invoice_note" class="form-control" rows="3" maxlength="500"><?= e($values['invoice_note'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card panel">
        <div class="panel-head border-top">
            <button type="submit" class="btn btn-primary" data-shortcut-save>
                <i class="fa-solid fa-floppy-disk me-1"></i>Save Invoice Settings
            </button>
        </div>
    </div>
</form>
