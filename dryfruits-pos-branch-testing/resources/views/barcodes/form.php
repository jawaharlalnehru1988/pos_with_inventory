<?php include __DIR__ . '/../partials/errors.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Assign Barcode</h4>
        <div class="text-muted small">Set a unique barcode on a product base unit or an individual pack unit.</div>
    </div>
    <a href="<?= e(url('barcodes')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e(url('barcodes')) ?>">
    <?= csrf_field() ?>
    <div class="card panel">
        <div class="panel-head"><h6>Barcode details</h6></div>
        <div class="panel-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Product or unit <span class="text-danger">*</span></label>
                    <select name="target" id="barcodeTarget" class="form-select" required>
                        <option value="">Select target</option>
                        <?php foreach ($targets as $target): ?>
                            <?php
                                $value = $target['scope'] . ':' . $target['target_id'];
                                $current = trim((string) ($target['current_barcode'] ?? ''));
                            ?>
                            <option value="<?= e($value) ?>" data-current="<?= e($current) ?>" <?= selected_if($values['target'] ?? '', $value) ?>>
                                <?= e($target['name']) ?> &middot; <?= e($target['unit_label']) ?>
                                &middot; <?= $current !== '' ? 'Assigned' : 'Not assigned' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div id="barcodeCurrent" class="form-text">Select a target to see its current barcode.</div>
                    <div class="form-text">Base unit barcodes are also shown on the product screen. Pack units can have their own barcode.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label d-block">Barcode source</label>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="barcode_mode" id="barcodeModeAuto" value="auto" <?= checked_if($values['barcode_mode'] ?? 'auto', 'auto') ?>>
                        <label class="form-check-label" for="barcodeModeAuto">Auto assign</label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="barcode_mode" id="barcodeModeCustom" value="custom" <?= checked_if($values['barcode_mode'] ?? '', 'custom') ?>>
                        <label class="form-check-label" for="barcodeModeCustom">Custom barcode</label>
                    </div>
                    <div id="barcodeAutoHint" class="form-text">Generates a unique EAN-13 value using the prefix in Barcode Settings.</div>
                    <div id="barcodeCustomWrap" class="mt-2">
                        <input type="text" id="barcodeCustom" name="barcode" class="form-control" maxlength="80" value="<?= e($values['barcode'] ?? '') ?>" placeholder="Enter barcode value">
                        <div class="form-text">Use the value already printed on your labels or packaging.</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="panel-body border-top">
            <button type="submit" class="btn btn-primary" data-shortcut-save>
                <i class="fa-solid fa-barcode me-1"></i>Assign Barcode
            </button>
        </div>
    </div>
</form>
