<?php include __DIR__ . '/../partials/errors.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><?= $isEdit ? 'Edit Customer' : 'New Customer' ?></h4>
    <a href="<?= e(url('customers')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e(url($formAction)) ?>">
    <?= csrf_field() ?>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Customer details</h6></div>
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" required maxlength="150" value="<?= e($row['name'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" class="form-control" maxlength="30" value="<?= e($row['phone'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">WhatsApp</label>
                            <div class="form-check mt-2">
                                <input type="hidden" name="whatsapp_opt_in" value="0">
                                <input class="form-check-input" type="checkbox" name="whatsapp_opt_in" value="1" id="customerWhatsappOptIn"
                                       <?= checked_if($row['whatsapp_opt_in'] ?? 1, 1) ?>>
                                <label class="form-check-label small" for="customerWhatsappOptIn">Opted in for bills</label>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Customer type</label>
                            <select name="customer_type" class="form-select">
                                <option value="retail" <?= selected_if($row['customer_type'] ?? 'retail', 'retail') ?>>Retail</option>
                                <option value="wholesale" <?= selected_if($row['customer_type'] ?? '', 'wholesale') ?>>Wholesale</option>
                                <option value="both" <?= selected_if($row['customer_type'] ?? '', 'both') ?>>Both</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" maxlength="150" value="<?= e($row['email'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">GSTIN</label>
                            <input type="text" name="gstin" class="form-control" maxlength="20" value="<?= e($row['gstin'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">State code</label>
                            <input type="text" name="state_code" class="form-control" maxlength="10" value="<?= e($row['state_code'] ?? '') ?>" placeholder="KA">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">State</label>
                            <input type="text" name="state" class="form-control" maxlength="100" value="<?= e($row['state'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Credit limit</label>
                            <input type="number" step="0.01" min="0" name="credit_limit" class="form-control" value="<?= e($row['credit_limit'] ?? '0') ?>">
                        </div>
                        <?php if ($isEdit): ?>
                            <div class="col-md-6">
                                <label class="form-label">Reward points</label>
                                <input type="text" class="form-control" value="<?= (int) ($row['reward_points'] ?? 0) ?>" readonly>
                                <div class="form-text">Updated by the reward-points module when it is enabled.</div>
                            </div>
                        <?php endif; ?>
                        <div class="col-12">
                            <label class="form-label">Address</label>
                            <textarea name="address" class="form-control" rows="2" maxlength="500"><?= e($row['address'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card panel">
                <div class="panel-head">
                    <h6>Negotiated product rates</h6>
                    <button type="button" class="btn btn-sm btn-outline-primary"
                            data-add-row-target="#priceRowsBody" data-template="priceRowTemplate">
                        <i class="fa-solid fa-plus me-1"></i>Add rate
                    </button>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                        <tr>
                            <th>Product</th>
                            <th>Min qty</th>
                            <th>Special price</th>
                            <th>From</th>
                            <th>To</th>
                            <th>Active</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody id="priceRowsBody">
                        <?php foreach ($priceRows as $index => $price): ?>
                            <tr class="repeat-row">
                                <td>
                                    <select name="prices[<?= $index ?>][product_id]" class="form-select form-select-sm" required>
                                        <?php foreach ($products as $product): ?>
                                            <option value="<?= (int) $product['id'] ?>" <?= selected_if($price['product_id'] ?? 0, $product['id']) ?>>
                                                <?= e($product['name']) ?><?= $product['sku'] ? ' - ' . e($product['sku']) : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input type="number" step="0.0001" min="0" required name="prices[<?= $index ?>][min_qty]" class="form-control form-control-sm" value="<?= e($price['min_qty'] ?? '0') ?>"></td>
                                <td><input type="number" step="0.01" min="0.01" required name="prices[<?= $index ?>][price]" class="form-control form-control-sm" value="<?= e($price['price'] ?? '0') ?>"></td>
                                <td><input type="date" required name="prices[<?= $index ?>][effective_from]" class="form-control form-control-sm" value="<?= e($price['effective_from'] ?? date('Y-m-d')) ?>"></td>
                                <td><input type="date" name="prices[<?= $index ?>][effective_to]" class="form-control form-control-sm" value="<?= e($price['effective_to'] ?? '') ?>"></td>
                                <td class="text-center">
                                    <input type="hidden" name="prices[<?= $index ?>][status]" value="0">
                                    <input type="checkbox" class="form-check-input" name="prices[<?= $index ?>][status]" value="1" <?= checked_if($price['status'] ?? 1, 1) ?>>
                                </td>
                                <td><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="panel-body pt-2 text-muted small">
                    These rates can be applied by the POS in Phase 4. A rate is selected by product, minimum quantity and date range.
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Account snapshot</h6></div>
                <div class="panel-body">
                    <div class="stat-label">Current balance</div>
                    <div class="stat-value"><?= e(money((float) ($row['balance'] ?? 0))) ?></div>
                    <?php if ($isEdit): ?>
                        <div class="text-muted small mt-2">Opening balance changes adjust this balance. Transaction entries are never edited here.</div>
                    <?php endif; ?>
                    <?php if (!$isEdit): ?>
                        <div class="mt-3">
                            <label class="form-label">Opening balance</label>
                            <input type="number" step="0.01" min="0" name="opening_balance" class="form-control" value="<?= e($row['opening_balance'] ?? '0') ?>">
                        </div>
                    <?php else: ?>
                        <div class="mt-3">
                            <label class="form-label">Opening balance</label>
                            <input type="number" step="0.01" min="0" name="opening_balance" class="form-control" value="<?= e($row['opening_balance'] ?? '0') ?>">
                        </div>
                    <?php endif; ?>
                    <div class="mt-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="1" <?= selected_if($row['status'] ?? 1, 1) ?>>Active</option>
                            <option value="0" <?= selected_if($row['status'] ?? 1, 0) ?>>Inactive</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="card panel">
                <div class="panel-head"><h6>Save customer</h6></div>
                <div class="panel-body">
                    <button type="submit" class="btn btn-primary w-100" data-shortcut-save>
                        <i class="fa-solid fa-floppy-disk me-1"></i><?= $isEdit ? 'Update Customer' : 'Save Customer' ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<template id="priceRowTemplate">
    <tr class="repeat-row">
        <td>
            <select name="prices[__INDEX__][product_id]" class="form-select form-select-sm" required>
                <?php foreach ($products as $product): ?>
                    <option value="<?= (int) $product['id'] ?>"><?= e($product['name']) ?><?= $product['sku'] ? ' - ' . e($product['sku']) : '' ?></option>
                <?php endforeach; ?>
            </select>
        </td>
        <td><input type="number" step="0.0001" min="0" required name="prices[__INDEX__][min_qty]" class="form-control form-control-sm" value="0"></td>
        <td><input type="number" step="0.01" min="0.01" required name="prices[__INDEX__][price]" class="form-control form-control-sm" value="0"></td>
        <td><input type="date" required name="prices[__INDEX__][effective_from]" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></td>
        <td><input type="date" name="prices[__INDEX__][effective_to]" class="form-control form-control-sm"></td>
        <td class="text-center"><input type="hidden" name="prices[__INDEX__][status]" value="0"><input type="checkbox" class="form-check-input" name="prices[__INDEX__][status]" value="1" checked></td>
        <td><button type="button" class="btn btn-sm btn-outline-danger" data-remove-row title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
    </tr>
</template>
