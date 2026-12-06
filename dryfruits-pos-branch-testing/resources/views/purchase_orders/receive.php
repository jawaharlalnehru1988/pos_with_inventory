<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Receive <?= e($order['order_no']) ?></h4>
        <div class="text-muted small">Enter batch and expiry details. A purchase bill is created and stock is updated.</div>
    </div>
    <a href="<?= e(url('purchase-orders/' . (int) $order['id'])) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e(url('purchase-orders/' . (int) $order['id'] . '/receive')) ?>">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Receipt details</h6></div>
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Supplier</label>
                            <input class="form-control" value="<?= e(!empty($order['supplier_name']) ? $order['supplier_name'] : 'Walk-in Supplier') ?>" disabled>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Purchase date</label>
                            <input type="date" name="purchase_date" class="form-control" value="<?= e($purchase_date) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Place of supply</label>
                            <input type="text" name="place_of_supply" class="form-control" maxlength="10" value="<?= e($place_of_supply) ?>">
                        </div>
                    </div>
                </div>
            </div>

            <div class="card panel">
                <div class="panel-head"><h6>Ordered items</h6></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                        <tr>
                            <th>Product</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Price</th>
                            <th style="width:20%">Batch no.</th>
                            <th style="width:20%">Expiry date</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?= e($item['product_name']) ?></td>
                                <td class="text-end"><?= e(number_format((float) $item['quantity'], 4, '.', '')) ?></td>
                                <td class="text-end"><?= e(money((float) $item['unit_price'])) ?></td>
                                <td><input type="text" name="batch_no_<?= (int) $item['id'] ?>" class="form-control form-control-sm" maxlength="80"></td>
                                <td><input type="date" name="expiry_date_<?= (int) $item['id'] ?>" class="form-control form-control-sm"></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card panel">
                <div class="panel-head"><h6>Confirm receipt</h6></div>
                <div class="panel-body">
                    <div class="alert alert-info small">The order total is <?= e(money((float) $order['total'])) ?>. All items will be added to stock immediately.</div>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-success" data-confirm="Receive this order and add all items to stock?">
                            <i class="fa-solid fa-check me-1"></i>Receive into stock
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>
