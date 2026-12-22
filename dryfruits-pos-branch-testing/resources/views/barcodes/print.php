<style>
    @page { size: <?= (int) $labelWidth ?>mm <?= (int) $labelHeight ?>mm; margin: 0; }
    html, body { margin: 0; padding: 0; }
    .p3-labels { display:flex; flex-wrap:wrap; gap:4mm; margin:0; padding:0; }
    .p3-label { border:1px solid #ddd; box-sizing:border-box; display:flex; flex-direction:column; align-items:center; justify-content:center; text-align:center; overflow:hidden; padding:0.8mm; }
    .p3-company { width:100%; font-size:6pt; font-weight:700; line-height:1.1; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .p3-item { width:100%; font-size:6.5pt; font-weight:700; line-height:1.15; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .p3-art { width:100%; display:flex; justify-content:center; overflow:hidden; line-height:1; }
    .p3-art svg { max-width:100%; height:auto; }
    .p3-code { font-family:monospace; font-size:7pt; font-weight:700; letter-spacing:.5px; line-height:1.1; }
    .p3-price { font-size:6.5pt; line-height:1.2; }
    .p3-offer { font-size:6.5pt; font-weight:700; line-height:1.2; }
    .p3-best { font-size:6.5pt; font-weight:700; line-height:1; white-space:nowrap; }

    /* Full-bleed profile for 50mm x 25mm direct-thermal rolls: no margins or padding. */
    .p3-label--thermal { justify-content:flex-start; gap:0.1mm; padding:1.2mm 0 0; }
    .p3-label--thermal .p3-company { font-size:7pt; line-height:1; }
    .p3-label--thermal .p3-item { font-size:8pt; line-height:1; }
    .p3-label--thermal .p3-art { height:7.5mm; align-items:center; }
    .p3-label--thermal .p3-art svg { max-height:7.5mm; width:auto; max-width:100%; }
    .p3-label--thermal .p3-code { font-size:8pt; line-height:1; letter-spacing:.7px; }
    .p3-label--thermal .p3-price,
    .p3-label--thermal .p3-offer { font-size:8pt; line-height:1; white-space:nowrap; }
    .p3-label--thermal .p3-best { font-size:6pt; line-height:1; }

    /* Best-before labels use a slightly shorter barcode so all text still fits 25mm. */
    .p3-label--best .p3-art { height:6mm; }
    .p3-label--best .p3-art svg { max-height:6mm; }

    @media print {
        html, body { margin: 0 !important; padding: 0 !important; }
        .no-print { display:none !important; }
        .p3-labels { gap: 0; margin: 0; padding: 0; }
        .p3-label { border: 0; padding: 0; break-inside: avoid; page-break-inside: avoid; }
        .p3-label--thermal { gap: 0.1mm; padding: 1.2mm 0 0; }
    }
</style>

<div class="no-print">
    <button type="button" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>Print labels</button>
    <a href="<?= e(url('barcodes')) ?>" style="margin-left:8px;color:#8a4b18">Back to barcodes</a>
    <p class="text-muted small" style="margin-top:8px"><?= count($labels) ?> barcode(s) &middot; <?= (int) $totalLabels ?> label(s) &middot; <?= (int) $labelWidth ?>x<?= (int) $labelHeight ?> mm</p>
</div>

<?php if ($labels === []): ?>
    <p>No barcodes were selected.</p>
<?php else: ?>
    <div class="p3-labels">
        <?php foreach ($labels as $label): ?>
            <?php for ($copy = 0; $copy < (int) $label['copies']; $copy++): ?>
                <div class="p3-label<?= $labelWidth === 50 && $labelHeight === 25 ? ' p3-label--thermal' : '' ?><?= $label['best_before'] !== '' ? ' p3-label--best' : '' ?>" style="width:<?= (int) $labelWidth ?>mm;height:<?= (int) $labelHeight ?>mm">
                    <div class="p3-company"><?= e($label['company']) ?></div>
                    <?php if ($settings['barcode_show_name'] === '1'): ?>
                        <div class="p3-item"><?= e($label['item_name']) ?></div>
                    <?php endif; ?>
                    <div class="p3-art"><?= $label['svg'] ?></div>
                    <div class="p3-code"><?= e($label['row']['barcode']) ?></div>
                    <?php if ($settings['barcode_show_price'] === '1'): ?>
                        <?php
                            $discountText = rtrim(rtrim(number_format((float) $label['discount_percent'], 2), '0'), '.');
                        ?>
                        <div class="p3-price">Sale Price Rs <?= e(number_format((float) $label['sale_price'], 0)) ?></div>
                        <?php if ((float) $label['discount_percent'] > 0 && $label['offer_price'] !== null): ?>
                            <div class="p3-offer">Discount <?= e($discountText) ?>% &middot; Offer Price Rs <?= e(number_format((float) $label['offer_price'], 0)) ?></div>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($label['best_before'] !== ''): ?>
                        <div class="p3-best">Best before <?= e($label['best_before']) ?></div>
                    <?php endif; ?>
                </div>
            <?php endfor; ?>
        <?php endforeach; ?>
    </div>
    <?php if (!empty($_GET['autoprint'])): ?>
        <script>
            window.addEventListener('load', function () {
                setTimeout(function () {
                    window.print();
                }, 150);
            });
        </script>
    <?php endif; ?>
<?php endif; ?>
