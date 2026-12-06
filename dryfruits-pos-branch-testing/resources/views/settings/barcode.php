<?php $active = 'barcode'; include __DIR__ . '/_tabs.php'; include __DIR__ . '/../partials/errors.php'; ?>

<form method="post" action="<?= e(url('settings/barcode')) ?>">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Barcode generation</h6></div>
                <div class="panel-body">
                    <div class="mb-3">
                        <label class="form-label">Country prefix for auto barcodes <span class="text-danger">*</span></label>
                        <input type="text" name="barcode_prefix" class="form-control" required maxlength="3" pattern="[0-9]{3}" value="<?= e($values['barcode_prefix'] ?? '890') ?>">
                        <div class="form-text">Exactly three digits. Auto barcodes use this prefix, a 9-digit sequence and an EAN-13 check digit.</div>
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Default symbology</label>
                        <select name="barcode_symbology" class="form-select">
                            <?php
                                $symbologies = [
                                    'C128' => 'Code 128 (recommended)',
                                    'C39' => 'Code 39',
                                    'EAN13' => 'EAN-13',
                                    'EAN8' => 'EAN-8',
                                    'UPCA' => 'UPC-A',
                                ];
                            ?>
                            <?php foreach ($symbologies as $key => $label): ?>
                                <option value="<?= e($key) ?>" <?= selected_if($values['barcode_symbology'] ?? 'C128', $key) ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">EAN-13, EAN-8 and UPC-A labels automatically fall back to Code 128 when the barcode has the wrong length.</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Label printing</h6></div>
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Label size (mm) <span class="text-danger">*</span></label>
                            <input type="text" name="barcode_label_size" class="form-control" required maxlength="10" pattern="[0-9]{2,3}x[0-9]{2,3}" value="<?= e($values['barcode_label_size'] ?? '50x25') ?>" placeholder="50x25">
                            <div class="form-text">Use 50x25 for the direct-thermal roll. Printing uses exact page size and zero margins.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Copies per barcode <span class="text-danger">*</span></label>
                            <input type="number" name="barcode_label_copies" class="form-control" required min="1" max="10" value="<?= e($values['barcode_label_copies'] ?? '1') ?>">
                        </div>
                    </div>
                    <div class="form-check form-switch mt-3">
                        <input class="form-check-input" type="checkbox" name="barcode_show_name" value="1" id="showBarcodeName" <?= checked_if($values['barcode_show_name'] ?? '1', '1') ?>>
                        <label class="form-check-label" for="showBarcodeName">Print item name with gram / pack size</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="barcode_show_price" value="1" id="showBarcodePrice" <?= checked_if($values['barcode_show_price'] ?? '1', '1') ?>>
                        <label class="form-check-label" for="showBarcodePrice">Print sale price, discount and offer price</label>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card panel">
        <div class="panel-head border-top">
            <button type="submit" class="btn btn-primary" data-shortcut-save>
                <i class="fa-solid fa-floppy-disk me-1"></i>Save Barcode Settings
            </button>
        </div>
    </div>
</form>
