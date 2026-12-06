<?php $active = 'printer'; include __DIR__ . '/_tabs.php'; include __DIR__ . '/../partials/errors.php'; ?>

<form method="post" action="<?= e(url('settings/printer')) ?>">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Invoice print format</h6></div>
                <div class="panel-body">
                    <div class="mb-3">
                        <label class="form-label">Format</label>
                        <select name="invoice_print_format" class="form-select">
                            <option value="thermal" <?= selected_if($values['invoice_print_format'] ?? 'thermal', 'thermal') ?>>Thermal receipt</option>
                            <option value="a4" <?= selected_if($values['invoice_print_format'] ?? '', 'a4') ?>>A4 paper</option>
                        </select>
                        <div class="form-text">Thermal is recommended for counter billing with a receipt printer.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Thermal paper size</label>
                        <select name="thermal_paper_size" class="form-select">
                            <option value="80mm" <?= selected_if($values['thermal_paper_size'] ?? '80mm', '80mm') ?>>80 mm</option>
                            <option value="58mm" <?= selected_if($values['thermal_paper_size'] ?? '', '58mm') ?>>58 mm</option>
                            <option value="a4" <?= selected_if($values['thermal_paper_size'] ?? '', 'a4') ?>>A4</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Invoice copies</label>
                        <input type="number" name="invoice_print_copies" class="form-control" min="1" max="3" value="<?= e((string) ($values['invoice_print_copies'] ?? '1')) ?>">
                        <div class="form-text">Number of copies printed with each invoice (1 to 3).</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Thermal invoice right margin (mm)</label>
                        <input type="number" name="invoice_right_margin_mm" class="form-control" min="0" max="20" step="0.5" value="<?= e((string) ($values['invoice_right_margin_mm'] ?? '5')) ?>">
                        <div class="form-text">Extra blank space on the right of thermal receipts (0 to 20 mm). A4 invoices are unchanged.</div>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="invoice_show_logo" value="1" id="invoiceShowLogo" <?= checked_if($values['invoice_show_logo'] ?? '0', '1') ?>>
                        <label class="form-check-label" for="invoiceShowLogo">Show shop logo on printed invoices</label>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card panel">
                <div class="panel-head"><h6>Printer notes</h6></div>
                <div class="panel-body">
                    <p class="small text-muted">
                        Use the browser print dialog to send invoices to the configured printer. Choose the receipt printer
                        as the destination and disable headers/footers for thermal paper.
                    </p>
                    <ul class="small text-muted mb-0">
                        <li>Set the paper size to 80 mm or 58 mm in the printer driver for thermal receipts.</li>
                        <li>Barcode labels use the separate 50 x 25 mm profile in Barcode Settings.</li>
                        <li>Invoice content such as GSTIN, terms and footer is managed in Invoice Settings and Shop Profile.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="card panel mt-3">
        <div class="panel-head border-top">
            <button type="submit" class="btn btn-primary" data-shortcut-save>
                <i class="fa-solid fa-floppy-disk me-1"></i>Save Printer Settings
            </button>
        </div>
    </div>
</form>
