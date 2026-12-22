<?php
$format = (string) ($format ?? 'thermal');
$copies = max(1, min(3, (int) ($copies ?? 1)));
$isEmbed = (string) ($_GET['embed'] ?? '') === '1';
$customerName = !empty($sale['customer_name']) ? $sale['customer_name'] : 'Cash Sales';
$logoPath = trim((string) ($shop['logo_path'] ?? ''));
$hasLogoFile = $logoPath !== '' && is_file(dirname(__DIR__, 3) . '/public/assets/' . ltrim($logoPath, '/'));
$nonGst = strtolower((string) ($sale['gst_mode'] ?? '')) === 'none';
$rightMarginMm = $format === 'a4'
    ? 0.0
    : max(0.0, min(20.0, (float) ($invoice_right_margin_mm ?? 5)));
$rightMarginCss = rtrim(rtrim(number_format($rightMarginMm, 1, '.', ''), '0'), '.');
if ($rightMarginCss === '') { $rightMarginCss = '0'; }
?>
<style>
    <?php if ($format !== 'a4'): ?>
    @page { margin: 0; }
    <?php endif; ?>
    .invoice-wrap { max-width: <?= $format === 'a4' ? '210mm' : '80mm' ?>; margin: 0 auto; font-family: Arial, Helvetica, sans-serif; color: #111; }
    .invoice { padding: 6px <?= $rightMarginCss ?>mm 6px 0; }
    .invoice-head { text-align: center; border-bottom: 1px dashed #333; padding-bottom: 6px; margin-bottom: 8px; }
    .invoice-head .logo { max-height: 46px; max-width: 120px; display: block; margin: 0 auto 4px; }
    .invoice-head .shop { font-size: 16px; font-weight: 700; text-transform: uppercase; }
    .invoice-head .legal { font-size: 11px; }
    .invoice-head .addr { font-size: 10px; line-height: 1.35; margin-top: 3px; }
    .invoice-meta { width: 100%; font-size: 10px; margin-bottom: 6px; border-collapse: collapse; }
    .invoice-meta td { padding: 1px 0; vertical-align: top; }
    .invoice-meta .right { text-align: right; }
    .invoice-items { width: 100%; border-collapse: collapse; font-size: 10px; }
    .invoice-items th { border-top: 1px dashed #333; border-bottom: 1px dashed #333; padding: 4px 2px; text-align: left; }
    .invoice-items td { padding: 3px 2px; border-bottom: 1px dotted #ccc; vertical-align: top; }
    .invoice-items .r { text-align: right; white-space: nowrap; }
    .invoice-items .item-name { font-weight: 600; }
    .invoice-items .sub { font-size: 9px; color: #555; }
    .invoice-items .sub .unit { font-weight: 700; color: #333; }
    .totals { width: 100%; font-size: 10px; margin-top: 6px; border-collapse: collapse; }
    .totals td { padding: 2px 0; }
    .totals .r { text-align: right; }
    .totals .grand { font-size: 13px; font-weight: 700; border-top: 1px dashed #333; }
    .payments { margin-top: 6px; font-size: 10px; border-top: 1px dashed #333; padding-top: 5px; }
    .payments table { width: 100%; border-collapse: collapse; }
    .payments td { padding: 1px 0; }
    .payments .r { text-align: right; }
    .invoice-note { margin-top: 8px; font-size: 10px; border-top: 1px dashed #333; padding-top: 6px; }
    .invoice-note div { margin-bottom: 3px; }
    .thankyou { text-align: center; margin-top: 10px; font-size: 11px; font-weight: 600; }
    .you-save { text-align: center; margin-top: 5px; font-size: 11px; font-weight: 700; color: #0a7d3e; }
    @media print {
        body { margin: 0; }
        .invoice-wrap { max-width: none; }
        .invoice { page-break-after: always; }
        .invoice:last-child { page-break-after: auto; }
    }
</style>

<?php if (!$isEmbed): ?>
<div class="no-print" style="max-width:<?= $format === 'a4' ? '210mm' : '80mm' ?>;margin:0 auto 12px">
    <button type="button" onclick="window.print()" class="btn btn-primary btn-sm">
        <i class="fa-solid fa-print me-1"></i>Print Invoice
    </button>
    <?php if (!empty($canWhatsappSend)): ?>
        <?php $waType = 'sale'; $waId = (int) $sale['id']; $waLabel = 'Cloud Send'; $waClass = 'btn btn-success btn-sm'; ?>
        <?php include __DIR__ . '/../whatsapp/_cloud_send.php'; ?>
    <?php endif; ?>
    <a href="<?= e(url('sales')) ?>" class="btn btn-outline-secondary btn-sm">Back to sales</a>
</div>
<?php endif; ?>

<div class="invoice-wrap">
<?php for ($copy = 0; $copy < $copies; $copy++): ?>
    <div class="invoice">
        <div class="invoice-head">
            <?php if ($hasLogoFile && ($invoice_show_logo ?? true)): ?>
                <img class="logo" src="<?= e(asset($logoPath)) ?>" alt="Logo">
            <?php endif; ?>
            <div class="shop"><?= e($shop['shop_name'] ?? 'Dry Fruits Traders') ?></div>
            <?php if (!empty($shop['legal_name'])): ?><div class="legal"><?= e($shop['legal_name']) ?></div><?php endif; ?>
            <?php if ($nonGst): ?><div class="legal">Non-GST Bill</div><?php endif; ?>
            <?php if (!$nonGst && !empty($shop['gstin']) && ($showGstin ?? true)): ?><div class="legal">GSTIN: <?= e($shop['gstin']) ?></div><?php endif; ?>
            <div class="addr">
                <?= e(trim((string) ($shop['address'] ?? ''))) ?><?= !empty($shop['city']) ? ', ' . e($shop['city']) : '' ?>
                <?= !empty($shop['state']) ? ' - ' . e($shop['state']) : '' ?><?= !empty($shop['pincode']) ? ' ' . e($shop['pincode']) : '' ?>
                <?php if (!empty($shop['phone'])): ?><br>Ph: <?= e($shop['phone']) ?><?php endif; ?>
            </div>
        </div>

        <table class="invoice-meta">
            <tr>
                <td><strong>Invoice:</strong> <?= e($sale['invoice_no']) ?></td>
                <td class="right"><strong>Date:</strong> <?= e(date('d/m/Y h:i A', strtotime((string) $sale['sale_date']))) ?></td>
            </tr>
            <tr>
                <td>
                    <strong>Customer:</strong> <?= e($customerName) ?>
                    <?php if (!empty($sale['customer_phone'])): ?>
                        <br><strong>Phone:</strong> <?= e($sale['customer_phone']) ?>
                    <?php endif; ?>
                </td>
                <td class="right"><strong>Type:</strong> <?= e(ucfirst((string) $sale['sale_type'])) ?></td>
            </tr>
            <?php if (!$nonGst && !empty($sale['customer_gstin'])): ?>
                <tr><td colspan="2"><strong>Customer GSTIN:</strong> <?= e($sale['customer_gstin']) ?></td></tr>
            <?php endif; ?>
            <?php if (!$nonGst && !empty($sale['place_of_supply'])): ?>
                <tr><td colspan="2"><strong>Place of supply:</strong> <?= e($sale['place_of_supply']) ?></td></tr>
            <?php endif; ?>
        </table>

        <table class="invoice-items">
            <thead>
            <tr>
                <th style="width:44%">Item</th>
                <th class="r">Qty</th>
                <th class="r">Rate</th>
                <th class="r">Amt</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($items as $item): ?>
                <?php $taxRate = (float) $item['cgst_rate'] + (float) $item['sgst_rate'] + (float) $item['igst_rate']; ?>
                <tr>
                    <td>
                        <div class="item-name"><?= e($item['product_name']) ?></div>
                        <div class="sub">
                            <?php if (!empty($item['unit_name'])): ?><span class="unit"><?= e($item['unit_name']) ?></span><?php endif; ?>
                            <?php if (!$nonGst && $item['hsn_code']): ?> &middot; HSN <?= e($item['hsn_code']) ?><?php endif; ?>
                            <?php if (!$nonGst && $taxRate > 0): ?> &middot; GST <?= e(rtrim(rtrim(number_format($taxRate, 2, '.', ''), '0'), '.')) ?>%<?php endif; ?>
                        </div>
                    </td>
                    <td class="r"><?= e(rtrim(rtrim(number_format((float) $item['quantity'], 4, '.', ''), '0'), '.')) ?></td>
                    <td class="r"><?= e(money((float) $item['unit_price'])) ?></td>
                    <td class="r"><?= e(money((float) $item['total'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <table class="totals">
            <tr><td>Subtotal</td><td class="r"><?= e(money((float) $sale['subtotal'])) ?></td></tr>
            <?php if ((float) $sale['discount_amount'] > 0): ?>
                <tr><td>Discount</td><td class="r">- <?= e(money((float) $sale['discount_amount'])) ?></td></tr>
            <?php endif; ?>
            <?php if (!$nonGst && (float) $sale['cgst_amount'] > 0): ?><tr><td>CGST</td><td class="r"><?= e(money((float) $sale['cgst_amount'])) ?></td></tr><?php endif; ?>
            <?php if (!$nonGst && (float) $sale['sgst_amount'] > 0): ?><tr><td>SGST</td><td class="r"><?= e(money((float) $sale['sgst_amount'])) ?></td></tr><?php endif; ?>
            <?php if (!$nonGst && (float) $sale['igst_amount'] > 0): ?><tr><td>IGST</td><td class="r"><?= e(money((float) $sale['igst_amount'])) ?></td></tr><?php endif; ?>
            <?php if ((float) $sale['round_off'] != 0): ?><tr><td>Round off</td><td class="r"><?= e(money((float) $sale['round_off'])) ?></td></tr><?php endif; ?>
            <tr class="grand"><td>TOTAL</td><td class="r"><?= e(money((float) $sale['total'])) ?></td></tr>
            <tr><td>Reward points earned</td><td class="r"><?= (int) ($sale['reward_points_earned'] ?? 0) ?></td></tr>
        </table>

        <?php if ($payments !== []): ?>
            <div class="payments">
                <table>
                    <?php foreach ($payments as $payment): ?>
                        <tr>
                            <td><?= e(ucfirst((string) $payment['payment_method'])) ?><?= $payment['reference_no'] ? ' (' . e($payment['reference_no']) . ')' : '' ?></td>
                            <td class="r"><?= e(money((float) $payment['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr><td><strong>Paid</strong></td><td class="r"><strong><?= e(money((float) $sale['paid_amount'])) ?></strong></td></tr>
                    <?php if ((float) $sale['balance'] > 0): ?>
                        <tr><td><strong>Balance</strong></td><td class="r"><strong><?= e(money((float) $sale['balance'])) ?></strong></td></tr>
                    <?php endif; ?>
                </table>
            </div>
        <?php endif; ?>

        <?php if (!empty($terms) || !empty($note) || !empty($shop['invoice_footer'])): ?>
            <div class="invoice-note">
                <?php if (!empty($note)): ?><div><?= e($note) ?></div><?php endif; ?>
                <?php if (!empty($terms)): ?><div><?= e($terms) ?></div><?php endif; ?>
                <?php if (!empty($shop['invoice_footer'])): ?><div><?= e($shop['invoice_footer']) ?></div><?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="thankyou">Thank you for your business!</div>
        <?php if ((float) $sale['discount_amount'] > 0): ?>
            <div class="you-save">You Save: <?= e(money((float) $sale['discount_amount'])) ?></div>
        <?php endif; ?>
    </div>
<?php endfor; ?>
</div>
