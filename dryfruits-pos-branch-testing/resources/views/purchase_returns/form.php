<?php include __DIR__ . '/../partials/errors.php'; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">New Purchase Return</h4>
        <div class="text-muted small">Return received goods to the supplier. Stock is deducted and the supplier balance is reduced.</div>
    </div>
    <a href="<?= e(url('purchase-returns')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e(url('purchase-returns')) ?>">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Return details</h6></div>
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Purchase bill</label>
                            <select name="purchase_id" id="returnPurchase" class="form-select" required>
                                <option value="">Select purchase</option>
                                <?php foreach ($purchases as $purchase): ?>
                                    <option value="<?= (int) $purchase['id'] ?>" <?= selected_if($values['purchase_id'] ?? 0, $purchase['id']) ?>>
                                        <?= e($purchase['purchase_no']) ?> &middot; <?= e(date('d M Y', strtotime((string) $purchase['purchase_date']))) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Return date</label>
                            <input type="date" name="return_date" class="form-control" value="<?= e((string) ($values['return_date'] ?? date('Y-m-d'))) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Refund amount</label>
                            <input type="number" step="0.01" min="0" name="refund_amount" class="form-control" value="<?= e((string) ($values['refund_amount'] ?? '0')) ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Reason</label>
                            <input type="text" name="reason" class="form-control" maxlength="255" value="<?= e((string) ($values['reason'] ?? '')) ?>" placeholder="Damaged goods, wrong item, quality issue...">
                        </div>
                    </div>
                </div>
            </div>

            <div class="card panel">
                <div class="panel-head"><h6>Items to return</h6></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                        <tr>
                            <th>Product</th>
                            <th>Batch</th>
                            <th class="text-end">Purchased</th>
                            <th class="text-end">Returnable</th>
                            <th class="text-end">Price</th>
                            <th style="width:14%">Return qty</th>
                        </tr>
                        </thead>
                        <tbody id="returnItemsBody">
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?= e($item['product_name']) ?></td>
                                <td><?= e($item['batch_no'] ?: '-') ?></td>
                                <td class="text-end">-</td>
                                <td class="text-end"><?= e(number_format((float) $item['remaining'], 4, '.', '')) ?></td>
                                <td class="text-end"><?= e(money((float) $item['unit_price'])) ?></td>
                                <td>
                                    <input type="hidden"
                                           name="items[<?= (int) $item['purchase_item_id'] ?>][purchase_item_id]"
                                           value="<?= (int) $item['purchase_item_id'] ?>">
                                    <input type="number" step="0.0001" min="0" max="<?= e((string) $item['remaining']) ?>"
                                           name="items[<?= (int) $item['purchase_item_id'] ?>][quantity]"
                                           class="form-control form-control-sm return-qty" value="0">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($items === []): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">Select a received purchase to see its items.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card panel">
                <div class="panel-head"><h6>Confirm return</h6></div>
                <div class="panel-body">
                    <div class="alert alert-info small mb-3">
                        Only quantities that have not already been returned can be selected. Returns are recorded permanently and audited.
                    </div>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary" data-shortcut-save>
                            <i class="fa-solid fa-rotate-left me-1"></i>Record Purchase Return
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
(function () {
    'use strict';
    var select = document.getElementById('returnPurchase');
    var body = document.getElementById('returnItemsBody');
    if (!select || !body) { return; }
    var endpoint = <?= json_encode(url('purchase-returns/items')) ?>;
    select.addEventListener('change', function () {
        var id = parseInt(select.value, 10) || 0;
        if (!id) {
            body.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">Select a received purchase to see its items.</td></tr>';
            return;
        }
        fetch(endpoint + '?purchase_id=' + encodeURIComponent(id), {headers: {'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var html = '';
                (data.items || []).forEach(function (item) {
                    var remaining = parseFloat(item.remaining) || 0;
                    html += '<tr>'
                        + '<td>' + escapeHtml(item.product_name) + '</td>'
                        + '<td>' + escapeHtml(item.batch_no || '-') + '</td>'
                        + '<td class="text-end">-</td>'
                        + '<td class="text-end">' + remaining.toFixed(4) + '</td>'
                        + '<td class="text-end">' + money(item.unit_price) + '</td>'
                        + '<td>'
                        + '<input type="hidden" name="items[' + item.purchase_item_id + '][purchase_item_id]" value="' + item.purchase_item_id + '">'
                        + '<input type="number" step="0.0001" min="0" max="' + remaining + '" name="items[' + item.purchase_item_id + '][quantity]" class="form-control form-control-sm return-qty" value="0">'
                        + '</td></tr>';
                });
                if (!html) { html = '<tr><td colspan="6" class="text-center text-muted py-4">No returnable items found.</td></tr>'; }
                body.innerHTML = html;
            })
            .catch(function () {});
    });
    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }
    function money(value) {
        return 'Rs ' + (parseFloat(value) || 0).toFixed(2);
    }
})();
</script>
