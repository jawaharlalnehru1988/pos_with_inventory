<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Purchase Orders</h4>
        <div class="text-muted small">Draft supplier orders. Receiving an order creates a purchase bill and updates stock.</div>
    </div>
    <?php if ($canCreate): ?>
        <a href="<?= e(url('purchase-orders/create')) ?>" class="btn btn-primary btn-sm">
            <i class="fa-solid fa-plus me-1"></i>New Purchase Order
        </a>
    <?php endif; ?>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Order</th>
                <th>Order date</th>
                <th>Expected</th>
                <th>Supplier</th>
                <th class="text-end">Total</th>
                <th>Status</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td class="fw-semibold"><?= e($row['order_no']) ?></td>
                    <td><?= e(date('d M Y', strtotime((string) $row['order_date']))) ?></td>
                    <td><?= $row['expected_date'] ? e(date('d M Y', strtotime((string) $row['expected_date']))) : '-' ?></td>
                    <td><?= e(!empty($row['supplier_name']) ? $row['supplier_name'] : 'Walk-in Supplier') ?></td>
                    <td class="text-end"><?= e(money((float) $row['total'])) ?></td>
                    <td><?= status_badge((string) $row['status']) ?></td>
                    <td class="text-end">
                        <a href="<?= e(url('purchase-orders/' . (int) $row['id'])) ?>" class="btn btn-sm btn-outline-primary" title="View">
                            <i class="fa-solid fa-eye"></i>
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">No purchase orders found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
