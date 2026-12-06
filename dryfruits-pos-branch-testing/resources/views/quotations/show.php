<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="mb-0">Quotation <?= e($quotation['quotation_no']) ?></h4>
        <div class="text-muted small">
            <?= e(date('d M Y', strtotime((string) $quotation['quotation_date']))) ?>
            &middot; <?= status_badge((string) $quotation['status']) ?>
        </div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e(url('quotations')) ?>" class="btn btn-sm btn-outline-secondary">
            <i class="fa-solid fa-arrow-left me-1"></i>Back
        </a>
        <a href="<?= e(url('quotations/' . (int) $quotation['id'] . '/print')) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
            <i class="fa-solid fa-print me-1"></i>Print
        </a>
        <?php if ($canEdit): ?>
            <a href="<?= e(url('quotations/' . (int) $quotation['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-secondary">
                <i class="fa-solid fa-pen me-1"></i>Edit
            </a>
        <?php endif; ?>
        <?php if ($canCreateSale): ?>
            <a href="<?= e(url('pos?quotation_id=' . (int) $quotation['id'])) ?>" class="btn btn-sm btn-primary">
                <i class="fa-solid fa-file-invoice me-1"></i>Convert to Sale
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card panel mb-3">
            <div class="panel-head"><h6>Quotation details</h6></div>
            <div class="panel-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="text-muted small">Customer</div>
                        <div class="fw-semibold"><?= e(!empty($quotation['customer_name']) ? $quotation['customer_name'] : 'Cash Sales') ?></div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted small">Quotation date</div>
                        <div class="fw-semibold"><?= e(date('d M Y', strtotime((string) $quotation['quotation_date']))) ?></div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted small">Expiry date</div>
                        <div class="fw-semibold"><?= $quotation['expiry_date'] ? e(date('d M Y', strtotime((string) $quotation['expiry_date']))) : '-' ?></div>
                    </div>
                    <?php if ($quotation['sale_invoice_no']): ?>
                        <div class="col-12">
                            <div class="text-muted small">Converted to invoice</div>
                            <a href="<?= e(url('sales')) ?>"><?= e($quotation['sale_invoice_no']) ?></a>
                        </div>
                    <?php endif; ?>
                    <?php if ($quotation['notes']): ?>
                        <div class="col-12">
                            <div class="text-muted small">Notes</div>
                            <div><?= e($quotation['notes']) ?></div>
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
                        <th>HSN</th>
                        <th class="text-end">Qty</th>
                        <th class="text-end">Price</th>
                        <th class="text-end">Disc</th>
                        <th class="text-end">Tax</th>
                        <th class="text-end">Total</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($item['product_name']) ?></div>
                                <div class="small text-muted"><?= e($item['unit_name'] ?? '') ?></div>
                            </td>
                            <td><?= e($item['hsn_code'] ?? '-') ?></td>
                            <td class="text-end"><?= e(rtrim(rtrim(number_format((float) $item['quantity'], 4, '.', ''), '0'), '.')) ?></td>
                            <td class="text-end"><?= e(money((float) $item['unit_price'])) ?></td>
                            <td class="text-end"><?= e(money((float) $item['discount_amount'])) ?></td>
                            <td class="text-end"><?= e(money((float) $item['tax_amount'])) ?></td>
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
            <div class="panel-head"><h6>Totals</h6></div>
            <div class="panel-body">
                <table class="table table-sm mb-0">
                    <tr><td class="text-muted">Subtotal</td><td class="text-end"><?= e(money((float) $quotation['subtotal'])) ?></td></tr>
                    <tr><td class="text-muted">Discount</td><td class="text-end"><?= e(money((float) $quotation['discount_amount'])) ?></td></tr>
                    <tr><td class="text-muted">Taxable</td><td class="text-end"><?= e(money((float) $quotation['taxable_amount'])) ?></td></tr>
                    <tr><td class="text-muted">CGST</td><td class="text-end"><?= e(money((float) $quotation['cgst_amount'])) ?></td></tr>
                    <tr><td class="text-muted">SGST</td><td class="text-end"><?= e(money((float) $quotation['sgst_amount'])) ?></td></tr>
                    <tr><td class="text-muted">IGST</td><td class="text-end"><?= e(money((float) $quotation['igst_amount'])) ?></td></tr>
                    <tr class="table-active"><td class="fw-bold">Total</td><td class="text-end fw-bold fs-5"><?= e(money((float) $quotation['total'])) ?></td></tr>
                </table>
            </div>
        </div>

        <?php if ($canEdit && !in_array($quotation['status'], ['converted', 'cancelled'], true)): ?>
            <div class="card panel">
                <div class="panel-head"><h6>Update status</h6></div>
                <div class="panel-body">
                    <form method="post" action="<?= e(url('quotations/' . (int) $quotation['id'] . '/status')) ?>">
                        <?= csrf_field() ?>
                        <div class="input-group">
                            <select name="status" class="form-select form-select-sm">
                                <?php foreach (['draft', 'sent', 'accepted', 'rejected', 'cancelled'] as $option): ?>
                                    <option value="<?= e($option) ?>" <?= selected_if($quotation['status'], $option) ?>><?= e(ucfirst($option)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-sm btn-outline-primary">Save</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
