<style>
    .quotation-wrap { max-width: 210mm; margin: 0 auto; font-family: Arial, Helvetica, sans-serif; color: #111; }
    .quotation { padding: 14px 0; }
    .q-head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #8a4b18; padding-bottom: 10px; margin-bottom: 10px; }
    .q-head .shop { font-size: 20px; font-weight: 700; text-transform: uppercase; color: #8a4b18; }
    .q-head .addr { font-size: 11px; line-height: 1.4; margin-top: 4px; }
    .q-head .title { font-size: 24px; font-weight: 700; }
    .q-meta { width: 100%; font-size: 12px; margin-bottom: 14px; border-collapse: collapse; }
    .q-meta td { padding: 3px 0; vertical-align: top; width: 50%; }
    .q-items { width: 100%; border-collapse: collapse; font-size: 12px; }
    .q-items th { background: #f5efe8; border: 1px solid #ddd; padding: 6px; text-align: left; }
    .q-items td { border: 1px solid #ddd; padding: 5px 6px; vertical-align: top; }
    .q-items .r { text-align: right; white-space: nowrap; }
    .q-totals { width: 45%; margin-left: auto; margin-top: 12px; font-size: 12px; border-collapse: collapse; }
    .q-totals td { padding: 4px 0; }
    .q-totals .r { text-align: right; }
    .q-totals .grand { font-size: 15px; font-weight: 700; border-top: 2px solid #333; }
    .q-note { margin-top: 18px; font-size: 11px; }
    @media print { body { margin: 0; } .no-print { display: none; } }
</style>

<div class="no-print" style="max-width:210mm;margin:0 auto 12px">
    <button type="button" onclick="window.print()" class="btn btn-primary btn-sm">
        <i class="fa-solid fa-print me-1"></i>Print Quotation
    </button>
    <a href="<?= e(url('quotations/' . (int) $quotation['id'])) ?>" class="btn btn-outline-secondary btn-sm">Back</a>
</div>

<div class="quotation-wrap">
    <div class="quotation">
        <div class="q-head">
            <div>
                <div class="shop"><?= e($shop['shop_name'] ?? 'Dry Fruits Traders') ?></div>
                <?php if (!empty($shop['legal_name'])): ?><div class="addr"><?= e($shop['legal_name']) ?></div><?php endif; ?>
                <?php if (!empty($shop['gstin'])): ?><div class="addr">GSTIN: <?= e($shop['gstin']) ?></div><?php endif; ?>
                <div class="addr">
                    <?= e(trim((string) ($shop['address'] ?? ''))) ?><?= !empty($shop['city']) ? ', ' . e($shop['city']) : '' ?>
                    <?= !empty($shop['state']) ? ' - ' . e($shop['state']) : '' ?><?= !empty($shop['pincode']) ? ' ' . e($shop['pincode']) : '' ?>
                    <?php if (!empty($shop['phone'])): ?><br>Ph: <?= e($shop['phone']) ?><?php endif; ?>
                </div>
            </div>
            <div class="title">QUOTATION</div>
        </div>

        <table class="q-meta">
            <tr>
                <td><strong>Quotation No:</strong> <?= e($quotation['quotation_no']) ?></td>
                <td><strong>Date:</strong> <?= e(date('d/m/Y', strtotime((string) $quotation['quotation_date']))) ?></td>
            </tr>
            <tr>
                <td><strong>Customer:</strong> <?= e(!empty($quotation['customer_name']) ? $quotation['customer_name'] : 'Cash Sales') ?></td>
                <td><strong>Valid until:</strong> <?= $quotation['expiry_date'] ? e(date('d/m/Y', strtotime((string) $quotation['expiry_date']))) : '-' ?></td>
            </tr>
        </table>

        <table class="q-items">
            <thead>
            <tr>
                <th style="width:40%">Item</th>
                <th>HSN</th>
                <th class="r">Qty</th>
                <th class="r">Rate</th>
                <th class="r">Disc</th>
                <th class="r">Tax</th>
                <th class="r">Amount</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td>
                        <strong><?= e($item['product_name']) ?></strong>
                        <div style="font-size:10px;color:#555"><?= e($item['unit_name'] ?? '') ?></div>
                    </td>
                    <td><?= e($item['hsn_code'] ?? '-') ?></td>
                    <td class="r"><?= e(rtrim(rtrim(number_format((float) $item['quantity'], 4, '.', ''), '0'), '.')) ?></td>
                    <td class="r"><?= e(money((float) $item['unit_price'])) ?></td>
                    <td class="r"><?= e(money((float) $item['discount_amount'])) ?></td>
                    <td class="r"><?= e(money((float) $item['tax_amount'])) ?></td>
                    <td class="r"><?= e(money((float) $item['total'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <table class="q-totals">
            <tr><td>Subtotal</td><td class="r"><?= e(money((float) $quotation['subtotal'])) ?></td></tr>
            <?php if ((float) $quotation['discount_amount'] > 0): ?>
                <tr><td>Discount</td><td class="r">- <?= e(money((float) $quotation['discount_amount'])) ?></td></tr>
            <?php endif; ?>
            <tr><td>CGST</td><td class="r"><?= e(money((float) $quotation['cgst_amount'])) ?></td></tr>
            <tr><td>SGST</td><td class="r"><?= e(money((float) $quotation['sgst_amount'])) ?></td></tr>
            <?php if ((float) $quotation['igst_amount'] > 0): ?>
                <tr><td>IGST</td><td class="r"><?= e(money((float) $quotation['igst_amount'])) ?></td></tr>
            <?php endif; ?>
            <tr class="grand"><td>TOTAL</td><td class="r"><?= e(money((float) $quotation['total'])) ?></td></tr>
        </table>

        <?php if ($quotation['notes']): ?>
            <div class="q-note"><strong>Notes:</strong> <?= e($quotation['notes']) ?></div>
        <?php endif; ?>
        <?php if (!empty($shop['invoice_footer'])): ?>
            <div class="q-note"><?= e($shop['invoice_footer']) ?></div>
        <?php endif; ?>
    </div>
</div>
