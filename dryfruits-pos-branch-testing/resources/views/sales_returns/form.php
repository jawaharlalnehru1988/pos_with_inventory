<?php include __DIR__ . '/../partials/errors.php'; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">New Sales Return</h4>
        <div class="text-muted small">Return goods from a completed invoice. Stock is restored to its original batch.</div>
    </div>
    <a href="<?= e(url('sales-returns')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e(url('sales-returns')) ?>">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Return details</h6></div>
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Invoice</label>
                            <select name="sale_id" id="returnSale" class="form-select" required>
                                <option value="">Select invoice</option>
                                <?php foreach ($sales as $sale): ?>
                                    <option value="<?= (int) $sale['id'] ?>" <?= selected_if($values['sale_id'] ?? 0, $sale['id']) ?>>
                                        <?= e($sale['invoice_no']) ?> &middot;
                                        <?= e($sale['customer_name'] ?: 'Walk-in Customer') ?> &middot;
                                        <?= e(money((float) $sale['total'])) ?>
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
                            <input type="text" name="reason" class="form-control" maxlength="255" value="<?= e((string) ($values['reason'] ?? '')) ?>" placeholder="Customer changed mind, damaged item, weight mismatch...">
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
                            <th class="text-end">Returnable</th>
                            <th class="text-end">Price</th>
                            <th style="width:18%">Return qty</th>
                        </tr>
                        </thead>
                        <tbody id="saleReturnItemsBody">
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?= e($item['product_name']) ?></td>
                                <td class="text-end"><?= e(number_format((float) $item['remaining'], 4, '.', '')) ?></td>
                                <td class="text-end"><?= e(money((float) $item['unit_price'])) ?></td>
                                <td>
                                    <input type="hidden" name="items[<?= (int) $item['sale_item_id'] ?>][sale_item_id]" value="<?= (int) $item['sale_item_id'] ?>">
                                    <input type="number" step="0.0001" min="0" max="<?= e((string) $item['remaining']) ?>"
                                           name="items[<?= (int) $item['sale_item_id'] ?>][quantity]"
                                           class="form-control form-control-sm return-qty" value="0">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($items === []): ?>
                            <tr><td colspan="4" class="text-center text-muted py-4">Select an invoice to see its items.</td></tr>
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
                        Return quantities cannot exceed the quantity sold minus any previous returns. Each return is audited.
                    </div>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary" data-shortcut-save>
                            <i class="fa-solid fa-rotate-left me-1"></i>Record Sales Return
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
    var select = document.getElementById('returnSale');
    var body = document.getElementById('saleReturnItemsBody');
    if (!select || !body) { return; }
    var endpoint = <?= json_encode(url('sales-returns/items')) ?>;
    select.addEventListener('change', function () {
        var id = parseInt(select.value, 10) || 0;
        if (!id) {
            body.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-4">Select an invoice to see its items.</td></tr>';
            return;
        }
        fetch(endpoint + '?sale_id=' + encodeURIComponent(id), {headers: {'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var html = '';
                (data.items || []).forEach(function (item) {
                    var remaining = parseFloat(item.remaining) || 0;
                    html += '<tr>'
                        + '<td>' + escapeHtml(item.product_name) + '</td>'
                        + '<td class="text-end">' + remaining.toFixed(4) + '</td>'
                        + '<td class="text-end">' + money(item.unit_price) + '</td>'
                        + '<td><input type="hidden" name="items[' + item.sale_item_id + '][sale_item_id]" value="' + item.sale_item_id + '">'
                        + '<input type="number" step="0.0001" min="0" max="' + remaining + '" name="items[' + item.sale_item_id + '][quantity]" class="form-control form-control-sm return-qty" value="0"></td>'
                        + '</tr>';
                });
                if (!html) { html = '<tr><td colspan="4" class="text-center text-muted py-4">No returnable items found.</td></tr>'; }
                body.innerHTML = html;
            })
            .catch(function () {});
    });
    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }
    function money(value) { return 'Rs ' + (parseFloat(value) || 0).toFixed(2); }
})();
</script>
