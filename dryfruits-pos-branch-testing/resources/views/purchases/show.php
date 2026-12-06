<?php include __DIR__ . '/../partials/errors.php'; ?>
<?php
$nonGst = strtolower((string) ($purchase['gst_mode'] ?? '')) === 'none';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Purchase <?= e($purchase['purchase_no']) ?></h4>
        <div class="text-muted small">
            <?= e(date('d M Y', strtotime((string) $purchase['purchase_date']))) ?>
            &middot; <?= e(!empty($purchase['supplier_name']) ? $purchase['supplier_name'] : 'Walk-in Supplier') ?>
            <?php if (!empty($purchase['supplier_bill_no'])): ?>
                &middot; Supplier bill no. <?= e((string) $purchase['supplier_bill_no']) ?>
            <?php endif; ?>
            &middot; <?= $nonGst ? 'Non-GST bill' : e(strtoupper((string) ($purchase['gst_mode'] ?? 'intra'))) ?>
            &middot; <?= status_badge((string) $purchase['status']) ?>
            &middot; <?= status_badge((string) $purchase['payment_status']) ?>
        </div>
    </div>
    <div class="d-flex gap-2">
        <?php if ($canEdit && in_array($purchase['status'], ['draft', 'received'], true)): ?>
            <a href="<?= e(url('purchases/' . (int) $purchase['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary">
                <i class="fa-solid fa-pen-to-square me-1"></i>Edit Bill
            </a>
        <?php endif; ?>
        <a href="<?= e(url('purchases/' . (int) $purchase['id'] . '/print')) ?>" class="btn btn-sm btn-outline-secondary">
            <i class="fa-solid fa-print me-1"></i>Print
        </a>
        <?php if (!empty($canWhatsappSend)): ?>
            <?php $waType = 'purchase'; $waId = (int) $purchase['id']; $waLabel = 'Cloud Send'; $waClass = 'btn btn-sm btn-outline-success'; ?>
            <?php include __DIR__ . '/../whatsapp/_cloud_send.php'; ?>
        <?php endif; ?>
        <?php if ($canPay): ?>
            <a href="<?= e(url('supplier-payments/create?purchase_id=' . (int) $purchase['id'])) ?>" class="btn btn-sm btn-primary">
                <i class="fa-solid fa-indian-rupee-sign me-1"></i>Record Payment
            </a>
        <?php endif; ?>
        <a href="<?= e(url('purchases')) ?>" class="btn btn-sm btn-outline-secondary">Back</a>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card panel">
            <div class="panel-head"><h6>Items</h6></div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                    <tr>
                        <th>Product</th>
                        <th>Batch</th>
                        <th>Expiry</th>
                        <th class="text-end">Qty</th>
                        <th class="text-end">Price</th>
                        <th class="text-end">Disc</th>
                        <?php if (!$nonGst): ?><th class="text-end">GST</th><?php endif; ?>
                        <th class="text-end">Total</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><?= e($item['product_name']) ?></td>
                            <td><?= e($item['batch_no'] ?: '-') ?></td>
                            <td><?= $item['expiry_date'] ? e(date('d M Y', strtotime((string) $item['expiry_date']))) : '-' ?></td>
                            <td class="text-end"><?= e(rtrim(rtrim(number_format((float) $item['quantity'], 4, '.', ''), '0'), '.')) ?></td>
                            <td class="text-end"><?= e(money((float) $item['unit_price'])) ?></td>
                            <td class="text-end"><?= e(money((float) $item['discount_amount'])) ?></td>
                            <?php if (!$nonGst): ?>
                                <td class="text-end"><?= e(money((float) $item['cgst_amount'] + (float) $item['sgst_amount'] + (float) $item['igst_amount'])) ?></td>
                            <?php endif; ?>
                            <td class="text-end fw-semibold"><?= e(money((float) $item['total'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($items === []): ?>
                        <tr><td colspan="<?= $nonGst ? 7 : 8 ?>" class="text-center text-muted py-4">No items found.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($payments !== []): ?>
            <div class="card panel mt-3">
                <div class="panel-head"><h6>Payments made</h6></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                        <tr><th>Date</th><th>Method</th><th>Reference</th><th class="text-end">Amount</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($payments as $payment): ?>
                            <tr>
                                <td><?= e(date('d M Y', strtotime((string) $payment['payment_date']))) ?></td>
                                <td><?= e(ucfirst((string) $payment['payment_method'])) ?></td>
                                <td><?= e($payment['reference_no'] ?: '-') ?></td>
                                <td class="text-end"><?= e(money((float) $payment['amount'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="col-lg-4">
        <div class="card panel mb-3">
            <div class="panel-head"><h6>Bill summary</h6></div>
            <div class="panel-body">
                <table class="table table-sm mb-0">
                    <tr><td>Supplier bill no.</td><td class="text-end"><?= e((string) ($purchase['supplier_bill_no'] ?: '-')) ?></td></tr>
                    <tr><td>Subtotal</td><td class="text-end"><?= e(money((float) $purchase['subtotal'])) ?></td></tr>
                    <tr><td>Discount</td><td class="text-end"><?= e(money((float) $purchase['discount_amount'])) ?></td></tr>
                    <tr><td>Taxable</td><td class="text-end"><?= e(money((float) $purchase['taxable_amount'])) ?></td></tr>
                    <?php if (!$nonGst): ?>
                        <tr><td>CGST / SGST</td><td class="text-end"><?= e(money((float) $purchase['cgst_amount'] + (float) $purchase['sgst_amount'])) ?></td></tr>
                        <tr><td>IGST</td><td class="text-end"><?= e(money((float) $purchase['igst_amount'])) ?></td></tr>
                    <?php endif; ?>
                    <tr><td>Freight</td><td class="text-end"><?= e(money((float) $purchase['freight'])) ?></td></tr>
                    <tr><td>Other charges</td><td class="text-end"><?= e(money((float) $purchase['additional_charges'])) ?></td></tr>
                    <tr><td>Round off</td><td class="text-end"><?= e(money((float) $purchase['round_off'])) ?></td></tr>
                    <tr class="table-active"><td class="fw-bold">Total</td><td class="text-end fw-bold fs-5"><?= e(money((float) $purchase['total'])) ?></td></tr>
                    <tr><td>Paid</td><td class="text-end"><?= e(money((float) $purchase['paid_amount'])) ?></td></tr>
                    <tr><td class="fw-bold">Balance</td><td class="text-end fw-bold"><?= e(money((float) $purchase['balance'])) ?></td></tr>
                </table>
                <?php if (!empty($purchase['notes'])): ?>
                    <div class="mt-3"><strong>Notes</strong><div class="text-muted small"><?= e($purchase['notes']) ?></div></div>
                <?php endif; ?>
                <?php if (!empty($purchase['supplier_bill_path'])): ?>
                    <div class="mt-3">
                        <strong>Supplier bill</strong>
                        <div class="small mt-1">
                            <a href="<?= e(url('purchases/' . (int) $purchase['id'] . '/attachment')) ?>" class="text-decoration-none">
                                <i class="fa-solid fa-paperclip me-1"></i><?= e((string) ($purchase['supplier_bill_name'] ?: 'Download attachment')) ?>
                            </a>
                            <?php if (!empty($purchase['supplier_bill_size'])): ?>
                                <span class="text-muted">(<?= e(number_format(((int) $purchase['supplier_bill_size']) / 1024, 1)) ?> KB)</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($canEdit && in_array($purchase['status'], ['draft', 'received'], true)): ?>
            <div class="card panel">
                <div class="panel-head"><h6>Purchase actions</h6></div>
                <div class="panel-body d-grid gap-2">
                    <?php if ($purchase['status'] === 'draft'): ?>
                        <form method="post" action="<?= e(url('purchases/' . (int) $purchase['id'] . '/receive')) ?>" data-confirm="Receive this purchase and add all items to stock?">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fa-solid fa-boxes-stacked me-1"></i>Receive into stock
                            </button>
                        </form>
                    <?php endif; ?>
                    <form method="post" action="<?= e(url('purchases/' . (int) $purchase['id'] . '/cancel')) ?>" data-confirm="Cancel this purchase? Stock and supplier balance will be reversed.">
                        <?= csrf_field() ?>
                        <input type="hidden" name="reason" value="Cancelled from purchase screen">
                        <button type="submit" class="btn btn-outline-danger w-100">
                            <i class="fa-solid fa-ban me-1"></i>Cancel purchase
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($canDelete)): ?>
            <div class="card panel border-danger mt-3">
                <div class="panel-head"><h6 class="text-danger">Delete purchase bill</h6></div>
                <div class="panel-body">
                    <div class="small text-muted mb-2">
                        The bill will be cancelled if needed, then permanently deleted. Stock, the supplier balance and linked cash/bank payments are reversed. This cannot be undone; only the audit entry remains.
                    </div>
                    <form method="post" action="<?= e(url('purchases/' . (int) $purchase['id'] . '/delete')) ?>" data-confirm="PERMANENTLY delete purchase bill <?= e((string) $purchase['purchase_no']) ?>? Stock, supplier balance and linked payments will be reversed. This cannot be undone.">
                        <?= csrf_field() ?>
                        <div class="mb-2">
                            <input type="text" name="reason" class="form-control form-control-sm" placeholder="Deletion reason" required maxlength="255">
                        </div>
                        <button type="submit" class="btn btn-sm btn-danger w-100">
                            <i class="fa-solid fa-trash me-1"></i>Delete Bill Permanently
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
