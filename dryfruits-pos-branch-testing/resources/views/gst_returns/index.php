<?php
$period = (string) ($period ?? date('Y-m'));
$data = $data ?? [];
$gstr1 = $data['gstr1'] ?? [];
$gstr3b = $data['gstr3b'] ?? [];
$preview = $data['preview'] ?? [];
$warnings = $data['warnings'] ?? [];
$canExport = !empty($canExport);

$sum = static function (array $rows, string $key): float {
    $total = 0.0;
    foreach ($rows as $row) {
        $total += (float) ($row[$key] ?? 0);
    }
    return $total;
};
$fp = (string) ($data['fp'] ?? '');
$gstin = (string) ($data['gstin'] ?? '');
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="mb-0">GST Returns</h4>
        <div class="text-muted small">GSTR-1 outward supplies and GSTR-3B summary with purchase ITC, in GSTN offline-utility JSON format.</div>
    </div>
    <form method="get" action="<?= e(url('gst-returns')) ?>" class="d-flex align-items-end gap-2 flex-wrap">
        <div>
            <label class="form-label small mb-1" for="period">Return period</label>
            <input type="month" class="form-control form-control-sm" id="period" name="period" value="<?= e($period) ?>" required>
        </div>
        <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-rotate me-1"></i>Preview</button>
    </form>
</div>

<?php if ($warnings !== []): ?>
    <div class="alert alert-warning small">
        <div class="fw-semibold mb-1">Review before filing</div>
        <ul class="mb-0 ps-3">
            <?php foreach ($warnings as $warning): ?>
                <li><?= e($warning) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="card panel h-100">
            <div class="panel-body">
                <div class="text-muted small">Period / GSTIN</div>
                <div class="fw-semibold"><?= e($fp) ?></div>
                <div class="small text-muted"><?= e($gstin !== '' ? $gstin : 'GSTIN not set') ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card panel h-100">
            <div class="panel-body">
                <div class="text-muted small">Outward taxable value</div>
                <div class="fw-semibold"><?= e(money((float) ($preview['outward']['txval'] ?? 0))) ?></div>
                <div class="small text-muted">GST: <?= e(money((float) ($preview['outward']['camt'] ?? 0) + (float) ($preview['outward']['samt'] ?? 0) + (float) ($preview['outward']['iamt'] ?? 0))) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card panel h-100">
            <div class="panel-body">
                <div class="text-muted small">Net ITC</div>
                <div class="fw-semibold"><?= e(money((float) ($preview['itc_net']['camt'] ?? 0) + (float) ($preview['itc_net']['samt'] ?? 0) + (float) ($preview['itc_net']['iamt'] ?? 0))) ?></div>
                <div class="small text-muted">From received purchases</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card panel h-100">
            <div class="panel-body">
                <div class="text-muted small">Cash payable</div>
                <div class="fw-semibold"><?= e(money((float) ($preview['cash_payable'] ?? 0))) ?></div>
                <div class="small text-muted">After simplified set-off</div>
            </div>
        </div>
    </div>
</div>

<?php if ($canExport): ?>
    <div class="d-flex gap-2 mb-3">
        <a class="btn btn-success btn-sm" href="<?= e(url_with_query('gst-returns/download/gstr1', ['period' => $period])) ?>">
            <i class="fa-solid fa-download me-1"></i>Download GSTR-1 JSON
        </a>
        <a class="btn btn-outline-success btn-sm" href="<?= e(url_with_query('gst-returns/download/gstr3b', ['period' => $period])) ?>">
            <i class="fa-solid fa-download me-1"></i>Download GSTR-3B JSON
        </a>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('settings/shop')) ?>">
            <i class="fa-solid fa-building me-1"></i>Set GSTIN / state
        </a>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-xl-7">
        <div class="card panel mb-3">
            <div class="panel-head"><h6>GSTR-1 — B2B invoices</h6></div>
            <div class="panel-body table-responsive">
                <table class="table table-sm table-striped mb-0">
                    <thead><tr><th>Recipient GSTIN</th><th class="text-end">Invoices</th><th class="text-end">Invoice value</th></tr></thead>
                    <tbody>
                    <?php if (($gstr1['b2b'] ?? []) === []): ?>
                        <tr><td colspan="3" class="text-muted">No B2B invoices in this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($gstr1['b2b'] as $group): ?>
                            <tr>
                                <td><?= e($group['ctin'] ?? '') ?></td>
                                <td class="text-end"><?= count($group['inv'] ?? []) ?></td>
                                <td class="text-end"><?= e(money($sum($group['inv'] ?? [], 'val'))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card panel mb-3">
            <div class="panel-head"><h6>GSTR-1 — B2C large and B2C small</h6></div>
            <div class="panel-body table-responsive">
                <table class="table table-sm table-striped mb-0">
                    <thead><tr><th>Section</th><th>POS</th><th class="text-end">Rate %</th><th class="text-end">Taxable</th><th class="text-end">Tax</th></tr></thead>
                    <tbody>
                    <?php if (($gstr1['b2cl'] ?? []) === [] && ($gstr1['b2cs'] ?? []) === []): ?>
                        <tr><td colspan="5" class="text-muted">No B2C supplies in this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($gstr1['b2cl'] ?? [] as $group): ?>
                            <?php foreach ($group['inv'] ?? [] as $invoice): ?>
                                <tr>
                                    <td>B2CL</td>
                                    <td><?= e($group['pos'] ?? '') ?></td>
                                    <td class="text-end">—</td>
                                    <td class="text-end"><?= e(money((float) ($invoice['val'] ?? 0))) ?></td>
                                    <td class="text-muted small">invoice-wise</td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                        <?php foreach ($gstr1['b2cs'] ?? [] as $row): ?>
                            <tr>
                                <td>B2CS</td>
                                <td><?= e($row['pos'] ?? '') ?></td>
                                <td class="text-end"><?= e((float) ($row['rt'] ?? 0)) ?></td>
                                <td class="text-end"><?= e(money((float) ($row['txval'] ?? 0))) ?></td>
                                <td class="text-end"><?= e(money((float) ($row['camt'] ?? 0) + (float) ($row['samt'] ?? 0) + (float) ($row['iamt'] ?? 0))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card panel mb-3">
            <div class="panel-head"><h6>GSTR-1 — HSN summary</h6></div>
            <div class="panel-body table-responsive" style="max-height:420px;overflow:auto">
                <table class="table table-sm table-striped mb-0">
                    <thead><tr><th>HSN</th><th>Description</th><th>UQC</th><th class="text-end">Qty</th><th class="text-end">Rate %</th><th class="text-end">Taxable</th></tr></thead>
                    <tbody>
                    <?php if (($gstr1['hsn']['data'] ?? []) === []): ?>
                        <tr><td colspan="6" class="text-muted">No HSN rows in this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($gstr1['hsn']['data'] as $row): ?>
                            <tr>
                                <td><?= e($row['hsn_sc'] ?? '') ?></td>
                                <td><?= e($row['desc'] ?? '') ?></td>
                                <td><?= e($row['uqc'] ?? '') ?></td>
                                <td class="text-end"><?= e((float) ($row['qty'] ?? 0)) ?></td>
                                <td class="text-end"><?= e((float) ($row['rt'] ?? 0)) ?></td>
                                <td class="text-end"><?= e(money((float) ($row['txval'] ?? 0))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="card panel mb-3">
            <div class="panel-head"><h6>GSTR-3B — Table 3.1 and ITC</h6></div>
            <div class="panel-body table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Head</th><th class="text-end">Taxable</th><th class="text-end">IGST</th><th class="text-end">CGST</th><th class="text-end">SGST</th></tr></thead>
                    <tbody>
                        <tr>
                            <td>Outward taxable supplies</td>
                            <td class="text-end"><?= e(money((float) ($gstr3b['sup_details']['osup_det']['txval'] ?? 0))) ?></td>
                            <td class="text-end"><?= e(money((float) ($gstr3b['sup_details']['osup_det']['iamt'] ?? 0))) ?></td>
                            <td class="text-end"><?= e(money((float) ($gstr3b['sup_details']['osup_det']['camt'] ?? 0))) ?></td>
                            <td class="text-end"><?= e(money((float) ($gstr3b['sup_details']['osup_det']['samt'] ?? 0))) ?></td>
                        </tr>
                        <tr>
                            <td>ITC available</td>
                            <td class="text-muted">—</td>
                            <td class="text-end"><?= e(money((float) ($gstr3b['itc_elg']['itc_avl'][0]['iamt'] ?? 0))) ?></td>
                            <td class="text-end"><?= e(money((float) ($gstr3b['itc_elg']['itc_avl'][0]['camt'] ?? 0))) ?></td>
                            <td class="text-end"><?= e(money((float) ($gstr3b['itc_elg']['itc_avl'][0]['samt'] ?? 0))) ?></td>
                        </tr>
                        <tr class="fw-semibold">
                            <td>Net ITC</td>
                            <td class="text-muted">—</td>
                            <td class="text-end"><?= e(money((float) ($gstr3b['itc_elg']['itc_net']['iamt'] ?? 0))) ?></td>
                            <td class="text-end"><?= e(money((float) ($gstr3b['itc_elg']['itc_net']['camt'] ?? 0))) ?></td>
                            <td class="text-end"><?= e(money((float) ($gstr3b['itc_elg']['itc_net']['samt'] ?? 0))) ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card panel mb-3">
            <div class="panel-head"><h6>GSTR-3B — Table 6.1 tax payment</h6></div>
            <div class="panel-body table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Head</th><th class="text-end">Tax</th><th class="text-end">Credit</th><th class="text-end">Cash</th></tr></thead>
                    <tbody>
                    <?php foreach (['igst' => 'IGST', 'cgst' => 'CGST', 'sgst' => 'SGST', 'cess' => 'Cess'] as $key => $label): ?>
                        <?php $head = $gstr3b['tx_pmt']['txpd'][0][$key] ?? []; ?>
                        <tr>
                            <td><?= e($label) ?></td>
                            <td class="text-end"><?= e(money((float) ($head['tx'] ?? 0))) ?></td>
                            <td class="text-end"><?= e(money((float) ($head['citc'] ?? 0))) ?></td>
                            <td class="text-end"><?= e(money((float) ($head['csh'] ?? 0))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="form-text mt-2">Set-off is simplified: IGST credit is applied to IGST, then CGST, then SGST. Verify in the portal before payment.</div>
            </div>
        </div>

        <div class="card panel mb-3">
            <div class="panel-head"><h6>JSON preview</h6></div>
            <div class="panel-body">
                <details>
                    <summary class="small">GSTR-1 JSON</summary>
                    <pre class="bg-light p-2 small" style="max-height:260px;overflow:auto"><?= e(substr($gstr1Json, 0, 20000)) ?></pre>
                </details>
                <details class="mt-2">
                    <summary class="small">GSTR-3B JSON</summary>
                    <pre class="bg-light p-2 small" style="max-height:260px;overflow:auto"><?= e(substr($gstr3bJson, 0, 20000)) ?></pre>
                </details>
            </div>
        </div>
    </div>
</div>
