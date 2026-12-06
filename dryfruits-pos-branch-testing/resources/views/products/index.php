<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Products</h4>
        <div class="text-muted small">Dry fruit catalogue with base-unit pricing and pack conversions.</div>
    </div>
    <a href="<?= e(url('products/create')) ?>" class="btn btn-sm btn-primary">
        <i class="fa-solid fa-plus me-1"></i>New Product
    </a>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Product</th>
                <th>Category</th>
                <th>Base unit</th>
                <th>Best before</th>
                <th class="text-end">Retail (incl. GST)</th>
                <th class="text-end">Wholesale (incl. GST)</th>
                <th class="text-end">Stock</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <?php
                $gstFactor = (!empty($gstEnabled) && empty($gstInclusive)) ? 1 + (float) ($row['effective_gst'] ?? $row['gst_percent'] ?? 0) / 100 : 1;
                $offerDiscount = (float) ($row['label_discount_percent'] ?? 0);
                $retailInclGst = round((float) $row['retail_price'] * $gstFactor, 2);
                $offerPrice = round($retailInclGst * (1 - $offerDiscount / 100), 2);
                ?>
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <?php if (!empty($row['image_path'])): ?>
                                <img src="<?= e(asset($row['image_path'])) ?>" alt="" class="rounded" width="36" height="36" style="object-fit:cover">
                            <?php else: ?>
                                <span class="stat-icon bg-light text-secondary" style="width:36px;height:36px">
                                    <i class="fa-solid fa-seedling"></i>
                                </span>
                            <?php endif; ?>
                            <div>
                                <strong><?= e($row['name']) ?></strong>
                                <div class="text-muted small">
                                    <?= e($row['sku'] ?: 'No SKU') ?>
                                    <?php if ($row['barcode']): ?> &middot; <?= e($row['barcode']) ?><?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </td>
                    <td><?= e($row['category_name'] ?? '-') ?></td>
                    <td><?= e($row['unit_symbol'] ?? $row['unit_name'] ?? '-') ?></td>
                    <td><?= e($row['best_before'] ?: '-') ?></td>
                    <td class="text-end" title="Base price <?= e(money((float) $row['retail_price'])) ?>"><?= e(money(round((float) $row['retail_price'] * $gstFactor, 2))) ?></td>
                    <td class="text-end" title="Base price <?= e(money((float) $row['wholesale_price'])) ?>"><?= e(money(round((float) $row['wholesale_price'] * $gstFactor, 2))) ?></td>
                    <td class="text-end <?= (float) $row['stock_qty'] <= (float) $row['min_stock'] ? 'text-danger fw-bold' : '' ?>">
                        <?= e(number_format((float) $row['stock_qty'], 2)) ?>
                    </td>
                    <td><?= status_badge($row['status']) ?></td>
                    <td class="text-end">
                        <?php if (!empty($canWhatsappSend)): ?>
                            <button type="button" class="btn btn-sm btn-outline-success" title="Send offer through WhatsApp Cloud API"
                                    data-bs-toggle="modal" data-bs-target="#whatsappOfferModal" data-wa-offer
                                    data-product-id="<?= (int) $row['id'] ?>"
                                    data-product-name="<?= e($row['name']) ?>"
                                    data-regular="<?= e(number_format($retailInclGst, 2, '.', '')) ?>"
                                    data-offer="<?= e(number_format($offerPrice, 2, '.', '')) ?>">
                                <i class="fa-brands fa-whatsapp"></i>
                            </button>
                        <?php endif; ?>
                        <a href="<?= e(url('products/' . $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-primary">
                            <i class="fa-solid fa-pen"></i>
                        </a>
                        <form method="post" action="<?= e(url('products/' . $row['id'] . '/delete')) ?>" class="d-inline" data-confirm="Delete product &quot;<?= e($row['name']) ?>&quot;? Products with transactions are archived instead.">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete or archive">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (!empty($canWhatsappSend)): ?>
    <div class="modal fade" id="whatsappOfferModal" tabindex="-1" aria-labelledby="whatsappOfferModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="post" id="whatsappOfferForm" action="<?= e(url('whatsapp/send/offer/0')) ?>">
                    <?= csrf_field() ?>
                    <div class="modal-header">
                        <h5 class="modal-title" id="whatsappOfferModalLabel">Send offer on WhatsApp</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-light border small mb-3">
                            Product: <strong id="whatsappOfferProduct">-</strong><br>
                            Regular: <span id="whatsappOfferRegular">-</span> &middot;
                            Offer: <span id="whatsappOfferPrice">-</span>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Customer WhatsApp number</label>
                            <input type="text" name="offer_phone" class="form-control" required maxlength="30" placeholder="9876543210">
                            <div class="form-text">The customer must be opted in to receive WhatsApp messages.</div>
                        </div>
                        <input type="hidden" name="regular_price" id="whatsappOfferRegularInput" value="0">
                        <input type="hidden" name="offer_price" id="whatsappOfferPriceInput" value="0">
                        <div class="small text-muted">Uses the approved offer/test template configured in WhatsApp settings.</div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">
                            <i class="fa-brands fa-whatsapp me-1"></i>Send Offer
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script>
        document.querySelectorAll('[data-wa-offer]').forEach(function (button) {
            button.addEventListener('click', function () {
                var form = document.getElementById('whatsappOfferForm');
                var id = button.getAttribute('data-product-id');
                form.action = <?= json_encode(url('whatsapp/send/offer')) ?> + '/' + id;
                document.getElementById('whatsappOfferProduct').textContent = button.getAttribute('data-product-name');
                document.getElementById('whatsappOfferRegular').textContent = button.getAttribute('data-regular');
                document.getElementById('whatsappOfferPrice').textContent = button.getAttribute('data-offer');
                document.getElementById('whatsappOfferRegularInput').value = button.getAttribute('data-regular');
                document.getElementById('whatsappOfferPriceInput').value = button.getAttribute('data-offer');
            });
        });
    </script>
<?php endif; ?>

