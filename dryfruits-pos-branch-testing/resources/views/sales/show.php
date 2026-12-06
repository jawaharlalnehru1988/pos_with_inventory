<?php
$nonGst = strtolower((string) ($sale['gst_mode'] ?? '')) === 'none';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="mb-0">Sale <?= e($sale['invoice_no']) ?></h4>
        <div class="text-muted small">
            <?= e(date('d M Y, h:i A', strtotime((string) $sale['sale_date']))) ?>
            &middot; <?= e(ucfirst((string) $sale['sale_type'])) ?>
            &middot; <?= $nonGst ? 'Non-GST bill' : e(strtoupper((string) $sale['gst_mode'])) ?>
            &middot; <?= status_badge((string) $sale['status']) ?>
        </div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('sales')) ?>" class="btn btn-sm btn-outline-secondary">
            <i class="fa-solid fa-arrow-left me-1"></i>Back
        </a>
        <?php if (!empty($canEdit)): ?>
            <a href="<?= e(url('sales/' . (int) $sale['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary">
                <i class="fa-solid fa-pen-to-square me-1"></i>Edit Bill
            </a>
        <?php endif; ?>
        <?php if ($canPrint): ?>
            <a href="<?= e(url('sales/' . (int) $sale['id'] . '/print')) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                <i class="fa-solid fa-print me-1"></i>Print Invoice
            </a>
        <?php endif; ?>
        <?php if (!empty($canWhatsappSend)): ?>
            <?php $waType = 'sale'; $waId = (int) $sale['id']; $waLabel = 'Cloud Send'; $waClass = 'btn btn-sm btn-outline-success'; ?>
            <?php include __DIR__ . '/../whatsapp/_cloud_send.php'; ?>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card panel mb-3">
            <div class="panel-head"><h6>Customer &amp; billing</h6></div>
            <div class="panel-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="text-muted small">Customer</div>
                        <div class="fw-semibold"><?= e(!empty($sale['customer_name']) ? $sale['customer_name'] : 'Cash Sales') ?></div>
                        <?php if (!empty($sale['customer_phone'])): ?><div class="small text-muted"><?= e($sale['customer_phone']) ?></div><?php endif; ?>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Bill type<?= $nonGst ? '' : ' / place of supply' ?></div>
                        <div class="fw-semibold"><?= $nonGst ? 'Non-GST' : e(strtoupper((string) $sale['gst_mode'])) ?><?= $nonGst ? '' : ' / ' . e($sale['place_of_supply'] ?? '-') ?></div>
                    </div>
                    <?php if ($sale['notes']): ?>
                        <div class="col-12">
                            <div class="text-muted small">Notes</div>
                            <div><?= e($sale['notes']) ?></div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="card panel">
            <div class="panel-head"><h6>Items</h6></div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                    <tr>
                        <th>Product</th>
                        <?php if (!$nonGst): ?><th>HSN</th><?php endif; ?>
                        <th class="text-end">Qty</th>
                        <th class="text-end">Price</th>
                        <th class="text-end">Disc</th>
                        <th class="text-end">Taxable</th>
                        <?php if (!$nonGst): ?><th class="text-end">GST</th><?php endif; ?>
                        <th class="text-end">Total</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $item): ?>
                        <?php $tax = (float) $item['cgst_amount'] + (float) $item['sgst_amount'] + (float) $item['igst_amount']; ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($item['product_name']) ?></div>
                                <div class="small text-muted"><?= e($item['unit_name'] ?? '') ?><?= $item['batch_no'] ? ' &middot; Batch ' . e($item['batch_no']) : '' ?></div>
                            </td>
                            <?php if (!$nonGst): ?><td><?= e($item['hsn_code'] ?? '-') ?></td><?php endif; ?>
                            <td class="text-end"><?= e(rtrim(rtrim(number_format((float) $item['quantity'], 4, '.', ''), '0'), '.')) ?></td>
                            <td class="text-end"><?= e(money((float) $item['unit_price'])) ?></td>
                            <td class="text-end"><?= e(money((float) $item['discount_amount'])) ?></td>
                            <td class="text-end"><?= e(money((float) $item['taxable_value'])) ?></td>
                            <?php if (!$nonGst): ?><td class="text-end"><?= e(money($tax)) ?></td><?php endif; ?>
                            <td class="text-end fw-semibold"><?= e(money((float) $item['total'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card panel mb-3">
            <div class="panel-head"><h6>Bill summary</h6></div>
            <div class="panel-body">
                <table class="table table-sm mb-0">
                    <tr><td class="text-muted">Subtotal</td><td class="text-end"><?= e(money((float) $sale['subtotal'])) ?></td></tr>
                    <tr><td class="text-muted">Discount</td><td class="text-end"><?= e(money((float) $sale['discount_amount'])) ?></td></tr>
                    <tr><td class="text-muted">Taxable</td><td class="text-end"><?= e(money((float) $sale['taxable_amount'])) ?></td></tr>
                    <?php if (!$nonGst): ?>
                        <tr><td class="text-muted">CGST</td><td class="text-end"><?= e(money((float) $sale['cgst_amount'])) ?></td></tr>
                        <tr><td class="text-muted">SGST</td><td class="text-end"><?= e(money((float) $sale['sgst_amount'])) ?></td></tr>
                        <tr><td class="text-muted">IGST</td><td class="text-end"><?= e(money((float) $sale['igst_amount'])) ?></td></tr>
                    <?php endif; ?>
                    <tr><td class="text-muted">Round off</td><td class="text-end"><?= e(money((float) $sale['round_off'])) ?></td></tr>
                    <tr class="table-active"><td class="fw-bold">Total</td><td class="text-end fw-bold fs-5"><?= e(money((float) $sale['total'])) ?></td></tr>
                    <tr><td class="text-muted">Paid</td><td class="text-end"><?= e(money((float) $sale['paid_amount'])) ?></td></tr>
                    <tr><td class="text-muted">Balance</td><td class="text-end"><?= e(money((float) $sale['balance'])) ?></td></tr>
                    <tr><td class="text-muted">Reward points earned</td><td class="text-end fw-semibold"><?= (int) ($sale['reward_points_earned'] ?? 0) ?></td></tr>
                </table>
            </div>
        </div>

        <div class="card panel mb-3">
            <div class="panel-head"><h6>Payments</h6></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Method</th><th>Reference</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                    <?php foreach ($payments as $payment): ?>
                        <tr>
                            <td><?= e(ucfirst((string) $payment['payment_method'])) ?></td>
                            <td><?= e($payment['reference_no'] ?? '-') ?></td>
                            <td class="text-end"><?= e(money((float) $payment['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($payments === []): ?>
                        <tr><td colspan="3" class="text-center text-muted">No payments recorded.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($canCancel): ?>
            <div class="card panel border-danger">
                <div class="panel-head"><h6 class="text-danger">Cancel sale</h6></div>
                <div class="panel-body">
                    <form method="post" action="<?= e(url('sales/' . (int) $sale['id'] . '/cancel')) ?>" data-confirm="Cancel this sale? Stock and payments will be reversed.">
                        <?= csrf_field() ?>
                        <div class="mb-2">
                            <input type="text" name="reason" class="form-control form-control-sm" placeholder="Cancellation reason" required maxlength="255">
                        </div>
                        <button type="submit" class="btn btn-sm btn-outline-danger w-100">
                            <i class="fa-solid fa-ban me-1"></i>Cancel Sale
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($canDelete)): ?>
            <div class="card panel border-danger">
                <div class="panel-head"><h6 class="text-danger">Delete sale bill</h6></div>
                <div class="panel-body">
                    <div class="small text-muted mb-2">
                        The bill will be cancelled if needed, then hidden from lists, reports and printing.
                        The record and audit trail are kept.
                    </div>
                    <form method="post" action="<?= e(url('sales/' . (int) $sale['id'] . '/delete')) ?>" data-confirm="Delete this sale bill? It will be hidden from normal screens and cannot be restored from this screen.">
                        <?= csrf_field() ?>
                        <div class="mb-2">
                            <input type="text" name="reason" class="form-control form-control-sm" placeholder="Deletion reason" required maxlength="255">
                        </div>
                        <button type="submit" class="btn btn-sm btn-danger w-100">
                            <i class="fa-solid fa-trash me-1"></i>Delete Bill
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
