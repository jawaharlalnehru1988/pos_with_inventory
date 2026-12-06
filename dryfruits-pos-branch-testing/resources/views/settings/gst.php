<?php
$active = 'gst';
include __DIR__ . '/_tabs.php';
include __DIR__ . '/../partials/errors.php';
$isTaxEdit = !empty($editing['id']);
$taxFormAction = $isTaxEdit ? 'settings/tax-rates/' . (int) $editing['id'] . '/edit' : 'settings/tax-rates';
?>

<form method="post" action="<?= e(url('settings/gst')) ?>">
    <?= csrf_field() ?>
    <div class="card panel mb-3">
        <div class="panel-head"><h6>GST behaviour</h6></div>
        <div class="panel-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="gst_enabled" value="1" id="gstEnabled" <?= checked_if($values['gst_enabled'] ?? '0', '1') ?>>
                        <label class="form-check-label" for="gstEnabled">Enable GST calculations</label>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="gst_inclusive_pricing" value="1" id="gstInclusive" <?= checked_if($values['gst_inclusive_pricing'] ?? '0', '1') ?>>
                        <label class="form-check-label" for="gstInclusive">Prices entered are GST inclusive</label>
                    </div>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Retail hike %</label>
                    <input type="number" step="0.01" min="0" max="1000" name="retail_hike_percent" class="form-control" value="<?= e($values['retail_hike_percent'] ?? '25') ?>">
                    <div class="form-text">Auto retail = inclusive purchase × (1 + this %).</div>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Shop state code</label>
                    <input type="text" name="shop_state_code" class="form-control" maxlength="10" value="<?= e($values['shop_state_code'] ?? '') ?>" placeholder="KA">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100" data-shortcut-save>Save GST settings</button>
                </div>
            </div>
        </div>
    </div>

    <div class="card panel mb-3">
        <div class="panel-head"><h6>GSTIN address lookup for suppliers</h6></div>
        <div class="panel-body">
            <div class="row g-3">
                <div class="col-md-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="gstin_lookup_enabled" value="1" id="gstinLookupEnabled" <?= checked_if($values['gstin_lookup_enabled'] ?? '0', '1') ?>>
                        <label class="form-check-label" for="gstinLookupEnabled">Fetch supplier address from GSTIN</label>
                    </div>
                    <div class="form-text">Used only on supplier forms. The saved API key is encrypted in the database.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Provider URL</label>
                    <input type="text" name="gstin_lookup_url" class="form-control" id="gstinLookupUrl"
                           value="<?= e($values['gstin_lookup_url'] ?? '') ?>"
                           placeholder="https://api.example.com/gstin/{gstin}">
                    <div class="form-text">Must be HTTPS and contain <code>{gstin}</code>. The response may be any common JSON shape.</div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Auth header</label>
                    <input type="text" name="gstin_lookup_auth_header" class="form-control" maxlength="64"
                           value="<?= e($values['gstin_lookup_auth_header'] ?? 'Authorization') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Auth prefix</label>
                    <input type="text" name="gstin_lookup_auth_prefix" class="form-control" maxlength="40"
                           value="<?= e($values['gstin_lookup_auth_prefix'] ?? 'Bearer') ?>" placeholder="Bearer, Token, None or blank">
                </div>
                <div class="col-md-6">
                    <label class="form-label">API key</label>
                    <input type="text" name="gstin_lookup_api_key" class="form-control" autocomplete="new-password"
                           value="<?= e($values['gstin_lookup_api_key'] ?? '') ?>" placeholder="Enter a new key to replace the saved key">
                    <div class="form-text">Saved keys are shown masked. Leave unchanged to keep the current key.</div>
                </div>
                <div class="col-md-6">
                    <div class="form-check mt-4">
                        <input class="form-check-input" type="checkbox" name="clear_gstin_lookup_api_key" value="1" id="clearGstinLookupKey">
                        <label class="form-check-label" for="clearGstinLookupKey">Clear saved API key</label>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card panel">
            <div class="panel-head"><h6>HSN and tax rate master</h6></div>
            <div class="table-responsive">
                <table class="table datatable align-middle mb-0">
                    <thead>
                    <tr>
                        <th>HSN</th>
                        <th>Description</th>
                        <th class="text-end">GST %</th>
                        <th class="text-end">CGST</th>
                        <th class="text-end">SGST</th>
                        <th class="text-end">IGST</th>
                        <th>From</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($taxRows as $tax): ?>
                        <tr>
                            <td><strong><?= e($tax['hsn_code']) ?></strong></td>
                            <td class="small"><?= e($tax['description'] ?? '-') ?></td>
                            <td class="text-end"><?= e((string) $tax['gst_percent']) ?></td>
                            <td class="text-end"><?= e((string) $tax['cgst_percent']) ?></td>
                            <td class="text-end"><?= e((string) $tax['sgst_percent']) ?></td>
                            <td class="text-end"><?= e((string) $tax['igst_percent']) ?></td>
                            <td><?= e($tax['effective_from']) ?></td>
                            <td><?= status_badge($tax['status']) ?></td>
                            <td class="text-end">
                                <a href="<?= e(url('settings/tax-rates/' . $tax['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                    <i class="fa-solid fa-pen"></i>
                                </a>
                                <form method="post" action="<?= e(url('settings/tax-rates/' . $tax['id'] . '/delete')) ?>" class="d-inline" data-confirm="Delete tax rate for HSN <?= e($tax['hsn_code']) ?>?">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card panel">
            <div class="panel-head">
                <h6><?= $isTaxEdit ? 'Edit Tax Rate' : 'Add Tax Rate' ?></h6>
                <?php if ($isTaxEdit): ?>
                    <a href="<?= e(url('settings/gst')) ?>" class="btn btn-sm btn-outline-secondary">Cancel edit</a>
                <?php endif; ?>
            </div>
            <form method="post" action="<?= e(url($taxFormAction)) ?>">
                <?= csrf_field() ?>
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">HSN code <span class="text-danger">*</span></label>
                            <input type="text" name="hsn_code" class="form-control" required maxlength="20" value="<?= e($editing['hsn_code'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Effective from</label>
                            <input type="date" name="effective_from" class="form-control" required value="<?= e($editing['effective_from'] ?? date('Y-m-d')) ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Description</label>
                            <input type="text" name="description" class="form-control" maxlength="180" value="<?= e($editing['description'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">GST %</label>
                            <input type="number" step="0.01" min="0" name="gst_percent" class="form-control" value="<?= e($editing['gst_percent'] ?? '5') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">CGST %</label>
                            <input type="number" step="0.01" min="0" name="cgst_percent" class="form-control" value="<?= e($editing['cgst_percent'] ?? '2.5') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">SGST %</label>
                            <input type="number" step="0.01" min="0" name="sgst_percent" class="form-control" value="<?= e($editing['sgst_percent'] ?? '2.5') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">IGST %</label>
                            <input type="number" step="0.01" min="0" name="igst_percent" class="form-control" value="<?= e($editing['igst_percent'] ?? '5') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="1" <?= selected_if($editing['status'] ?? 1, 1) ?>>Active</option>
                                <option value="0" <?= selected_if($editing['status'] ?? 1, 0) ?>>Inactive</option>
                            </select>
                        </div>
                        <div class="col-md-6 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fa-solid fa-floppy-disk me-1"></i><?= $isTaxEdit ? 'Update Tax Rate' : 'Add Tax Rate' ?>
                            </button>
                        </div>
                    </div>
                    <div class="form-text mt-2">CGST + SGST must equal GST, and IGST must equal GST.</div>
                </div>
            </form>
        </div>
    </div>
</div>
