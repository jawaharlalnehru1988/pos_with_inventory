<?php
$shopName = !empty($shop['shop_name']) ? $shop['shop_name'] : 'Dry Fruits Traders';
$nonGst = strtolower((string) ($purchase['gst_mode'] ?? '')) === 'none';
?>
<style>
    .invoice-wrap { max-width: 210mm; margin: 0 auto; font-family: Arial, Helvetica, sans-serif; color: #111; }
    .invoice { padding: 6px 0; }
    .invoice-head { text-align: center; border-bottom: 1px dashed #333; padding-bottom: 6px; margin-bottom: 8px; }
    .invoice-head .shop { font-size: 16px; font-weight: 700; text-transform: uppercase; }
    .invoice-head .legal { font-size: 11px; }
    .invoice-items { width: 100%; border-collapse: collapse; font-size: 11px; margin-top: 8px; }
    .invoice-items th, .invoice-items td { padding: 4px 2px; border-bottom: 1px dotted #999; }
    .invoice-items th { text-align: left; }
    .invoice-totals { width: 100%; font-size: 11px; margin-top: 10px; }
    .invoice-totals td { padding: 2px 0; }
    @media print { .no-print { display: none !important; } body { margin: 0; } }
</style>

<div class="no-print mb-3">
    <button type="button" class="btn btn-primary" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>Print Purchase</button>
    <?php if (!empty($canWhatsappSend)): ?>
        <?php $waType = 'purchase'; $waId = (int) $purchase['id']; $waLabel = 'Cloud Send'; $waClass = 'btn btn-success'; ?>
        <?php include __DIR__ . '/../whatsapp/_cloud_send.php'; ?>
    <?php endif; ?>
    <a href="<?= e(url('purchases/' . (int) $purchase['id'])) ?>" class="btn btn-outline-secondary">Back</a>
</div>

<div class="invoice-wrap">
    <div class="invoice">
        <div class="invoice-head">
            <div class="shop"><?= e($shopName) ?></div>
            <div class="legal">Purchase Bill &middot; <?= e($purchase['purchase_no']) ?></div>
            <div class="legal"><?= e(date('d M Y', strtotime((string) $purchase['purchase_date']))) ?></div>
            <div class="legal">Supplier: <?= e(!empty($purchase['supplier_name']) ? $purchase['supplier_name'] : 'Walk-in Supplier') ?></div>
            <?php if (!empty($purchase['supplier_bill_no'])): ?>
                <div class="legal">Supplier Bill No.: <?= e((string) $purchase['supplier_bill_no']) ?></div>
            <?php endif; ?>
            <?php if ($nonGst): ?><div class="legal">Non-GST Bill</div><?php endif; ?>
            <?php if (!$nonGst && !empty($shop['gstin'])): ?>
                <div class="legal">GSTIN: <?= e($shop['gstin']) ?></div>
            <?php endif; ?>
        </div>

        <table class="invoice-items">
            <thead>
            <tr>
                <th>Item</th>
                <th>Batch</th>
                <th class="text-end">Qty</th>
                <th class="text-end">Price</th>
                <th class="text-end">Disc</th>
                <?php if (!$nonGst): ?><th class="text-end">Tax</th><?php endif; ?>
                <th class="text-end">Total</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><?= e($item['product_name']) ?></td>
                    <td><?= e($item['batch_no'] ?: '-') ?></td>
                    <td class="text-end"><?= e(number_format((float) $item['quantity'], 4, '.', '')) ?></td>
                    <td class="text-end"><?= e(money((float) $item['unit_price'])) ?></td>
                    <td class="text-end"><?= e(money((float) $item['discount_amount'])) ?></td>
                    <?php if (!$nonGst): ?>
                        <td class="text-end"><?= e(money((float) $item['cgst_amount'] + (float) $item['sgst_amount'] + (float) $item['igst_amount'])) ?></td>
                    <?php endif; ?>
                    <td class="text-end"><?= e(money((float) $item['total'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <table class="invoice-totals">
            <tr><td>Subtotal</td><td class="text-end"><?= e(money((float) $purchase['subtotal'])) ?></td></tr>
            <tr><td>Discount</td><td class="text-end"><?= e(money((float) $purchase['discount_amount'])) ?></td></tr>
            <?php if (!$nonGst && ((float) $purchase['cgst_amount'] + (float) $purchase['sgst_amount']) > 0): ?>
                <tr><td>CGST / SGST</td><td class="text-end"><?= e(money((float) $purchase['cgst_amount'] + (float) $purchase['sgst_amount'])) ?></td></tr>
            <?php endif; ?>
            <?php if (!$nonGst && (float) $purchase['igst_amount'] > 0): ?>
                <tr><td>IGST</td><td class="text-end"><?= e(money((float) $purchase['igst_amount'])) ?></td></tr>
            <?php endif; ?>
            <tr><td>Freight and charges</td><td class="text-end"><?= e(money((float) $purchase['freight'] + (float) $purchase['additional_charges'])) ?></td></tr>
            <tr><td>Round off</td><td class="text-end"><?= e(money((float) $purchase['round_off'])) ?></td></tr>
            <tr><td class="fw-bold">Total</td><td class="text-end fw-bold"><?= e(money((float) $purchase['total'])) ?></td></tr>
        </table>
        <div class="invoice-head mt-3"><div class="legal">Thank you for your business!</div></div>
    </div>
</div>
