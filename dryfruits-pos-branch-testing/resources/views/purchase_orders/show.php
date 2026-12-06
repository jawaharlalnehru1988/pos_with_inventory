<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Purchase Order <?= e($order['order_no']) ?></h4>
        <div class="text-muted small">
            <?= e(date('d M Y', strtotime((string) $order['order_date']))) ?>
            &middot; <?= e(!empty($order['supplier_name']) ? $order['supplier_name'] : 'Walk-in Supplier') ?>
            &middot; <?= status_badge((string) $order['status']) ?>
        </div>
    </div>
    <a href="<?= e(url('purchase-orders')) ?>" class="btn btn-sm btn-outline-secondary">Back</a>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card panel">
            <div class="panel-head"><h6>Ordered items</h6></div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                    <tr>
                        <th>Product</th>
                        <th>Unit</th>
                        <th class="text-end">Qty</th>
                        <th class="text-end">Price</th>
                        <th class="text-end">Total</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><?= e($item['product_name']) ?></td>
                            <td><?= e($item['unit_name'] ?: '-') ?></td>
                            <td class="text-end"><?= e(number_format((float) $item['quantity'], 4, '.', '')) ?></td>
                            <td class="text-end"><?= e(money((float) $item['unit_price'])) ?></td>
                            <td class="text-end fw-semibold"><?= e(money((float) $item['total'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                    <tr class="table-active">
                        <td colspan="4" class="text-end fw-bold">Order total</td>
                        <td class="text-end fw-bold"><?= e(money((float) $order['total'])) ?></td>
                    </tr>
                    </tfoot>
                </table>
            </div>
            <?php if (!empty($order['notes'])): ?>
                <div class="panel-body"><strong>Notes:</strong> <?= e($order['notes']) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-4">
        <?php if ($canEdit && !in_array($order['status'], ['received', 'cancelled'], true)): ?>
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Order actions</h6></div>
                <div class="panel-body d-grid gap-2">
                    <?php if ($order['status'] === 'draft'): ?>
                        <form method="post" action="<?= e(url('purchase-orders/' . (int) $order['id'] . '/status')) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="status" value="ordered">
                            <button type="submit" class="btn btn-primary w-100">Mark as ordered</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($order['status'] === 'ordered'): ?>
                        <form method="post" action="<?= e(url('purchase-orders/' . (int) $order['id'] . '/status')) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="status" value="draft">
                            <button type="submit" class="btn btn-outline-secondary w-100">Move back to draft</button>
                        </form>
                    <?php endif; ?>
                    <a href="<?= e(url('purchase-orders/' . (int) $order['id'] . '/receive')) ?>" class="btn btn-success w-100">
                        <i class="fa-solid fa-boxes-stacked me-1"></i>Receive order
                    </a>
                    <form method="post" action="<?= e(url('purchase-orders/' . (int) $order['id'] . '/status')) ?>" data-confirm="Cancel this purchase order?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="status" value="cancelled">
                        <button type="submit" class="btn btn-outline-danger w-100">Cancel order</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
        <div class="card panel">
            <div class="panel-head"><h6>Details</h6></div>
            <div class="panel-body">
                <table class="table table-sm mb-0">
                    <tr><td>Expected date</td><td class="text-end"><?= $order['expected_date'] ? e(date('d M Y', strtotime((string) $order['expected_date']))) : '-' ?></td></tr>
                    <tr><td>Created</td><td class="text-end"><?= e(date('d M Y', strtotime((string) $order['created_at']))) ?></td></tr>
                </table>
            </div>
        </div>
    </div>
</div>
