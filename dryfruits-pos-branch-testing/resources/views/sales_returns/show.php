<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Sales Return <?= e($return['return_no']) ?></h4>
        <div class="text-muted small">
            <?= e(date('d M Y', strtotime((string) $return['return_date']))) ?>
            &middot; <?= e($return['invoice_no']) ?>
            &middot; <?= e(!empty($return['customer_name']) ? $return['customer_name'] : 'Walk-in Customer') ?>
            &middot; <?= status_badge((string) $return['status']) ?>
        </div>
    </div>
    <a href="<?= e(url('sales-returns')) ?>" class="btn btn-sm btn-outline-secondary">Back</a>
</div>

<div class="card panel">
    <div class="panel-head"><h6>Returned items</h6></div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
            <tr>
                <th>Product</th>
                <th class="text-end">Qty</th>
                <th class="text-end">Base qty</th>
                <th class="text-end">Price</th>
                <th class="text-end">Tax</th>
                <th class="text-end">Total</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><?= e($item['product_name']) ?></td>
                    <td class="text-end"><?= e(number_format((float) $item['quantity'], 4, '.', '')) ?></td>
                    <td class="text-end"><?= e(number_format((float) $item['base_quantity'], 4, '.', '')) ?></td>
                    <td class="text-end"><?= e(money((float) $item['unit_price'])) ?></td>
                    <td class="text-end"><?= e(money((float) $item['tax_amount'])) ?></td>
                    <td class="text-end fw-semibold"><?= e(money((float) $item['total'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
            <tr class="table-active">
                <td colspan="5" class="text-end fw-bold">Return total</td>
                <td class="text-end fw-bold"><?= e(money((float) $return['total'])) ?></td>
            </tr>
            <tr>
                <td colspan="5" class="text-end">Refund recorded</td>
                <td class="text-end"><?= e(money((float) $return['refund_amount'])) ?></td>
            </tr>
            </tfoot>
        </table>
    </div>
    <?php if (!empty($return['reason'])): ?>
        <div class="panel-body"><strong>Reason:</strong> <?= e($return['reason']) ?></div>
    <?php endif; ?>
</div>
