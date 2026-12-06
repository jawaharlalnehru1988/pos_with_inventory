<?php include __DIR__ . '/../partials/errors.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><?= $isEdit ? 'Edit Supplier' : 'New Supplier' ?></h4>
    <a href="<?= e(url('suppliers')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e(url($formAction)) ?>">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card panel">
                <div class="panel-head"><h6>Supplier details</h6></div>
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
                                <input class="form-check-input" type="checkbox" name="whatsapp_opt_in" value="1" id="supplierWhatsappOptIn"
                                       <?= checked_if($row['whatsapp_opt_in'] ?? 1, 1) ?>>
                                <label class="form-check-label small" for="supplierWhatsappOptIn">Opted in for bills</label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">GSTIN</label>
                            <div class="input-group">
                                <input type="text" name="gstin" id="supplierGstin" class="form-control" maxlength="20" value="<?= e($row['gstin'] ?? '') ?>">
                                <button type="button" class="btn btn-outline-primary" id="supplierGstinFetch">
                                    <i class="fa-solid fa-magnifying-glass me-1"></i>Fetch address
                                </button>
                            </div>
                            <div class="form-text" id="supplierGstinStatus" role="status"></div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" maxlength="150" value="<?= e($row['email'] ?? '') ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">State</label>
                            <input type="text" name="state" id="supplierState" class="form-control" maxlength="100" value="<?= e($row['state'] ?? '') ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">State code</label>
                            <input type="text" name="state_code" id="supplierStateCode" class="form-control" maxlength="10" value="<?= e($row['state_code'] ?? '') ?>" placeholder="33">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">City</label>
                            <input type="text" name="city" id="supplierCity" class="form-control" maxlength="120" value="<?= e($row['city'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Pincode</label>
                            <input type="text" name="pincode" id="supplierPincode" class="form-control" maxlength="20" value="<?= e($row['pincode'] ?? '') ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Address</label>
                            <textarea name="address" id="supplierAddress" class="form-control" rows="3" maxlength="500"><?= e($row['address'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Account</h6></div>
                <div class="panel-body">
                    <div class="stat-label">Current balance</div>
                    <div class="stat-value"><?= e(money((float) ($row['balance'] ?? 0))) ?></div>
                    <div class="mt-3">
                        <label class="form-label">Opening balance</label>
                        <input type="number" step="0.01" min="0" name="opening_balance" class="form-control" value="<?= e($row['opening_balance'] ?? '0') ?>">
                    </div>
                    <div class="mt-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="1" <?= selected_if($row['status'] ?? 1, 1) ?>>Active</option>
                            <option value="0" <?= selected_if($row['status'] ?? 1, 0) ?>>Inactive</option>
                        </select>
                    </div>
                    <div class="text-muted small mt-2">Transaction balances cannot be edited directly here.</div>
                </div>
            </div>
            <div class="card panel">
                <div class="panel-head"><h6>Save supplier</h6></div>
                <div class="panel-body">
                    <button type="submit" class="btn btn-primary w-100" data-shortcut-save>
                        <i class="fa-solid fa-floppy-disk me-1"></i><?= $isEdit ? 'Update Supplier' : 'Save Supplier' ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
(function () {
    const button = document.getElementById('supplierGstinFetch');
    if (!button) {
        return;
    }
    const gstinInput = document.getElementById('supplierGstin');
    const status = document.getElementById('supplierGstinStatus');
    const nameInput = document.querySelector('input[name="name"]');
    const addressInput = document.getElementById('supplierAddress');
    const cityInput = document.getElementById('supplierCity');
    const pincodeInput = document.getElementById('supplierPincode');
    const stateInput = document.getElementById('supplierState');
    const stateCodeInput = document.getElementById('supplierStateCode');
    const csrfInput = document.querySelector('input[name="csrf_token"]');
    const endpoint = <?= json_encode(url('suppliers/gstin-lookup'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>;

    function setStatus(message, isError) {
        status.textContent = message;
        status.className = 'form-text ' + (isError ? 'text-danger' : 'text-success');
    }

    function fillFields(data) {
        const gstin = String(data.gstin || gstinInput.value).toUpperCase().replace(/[\s-]+/g, '');
        gstinInput.value = gstin;
        if (nameInput && nameInput.value.trim() === '' && data.name) {
            nameInput.value = data.name;
        }
        if (addressInput) {
            addressInput.value = data.address || '';
        }
        if (cityInput) {
            cityInput.value = data.city || '';
        }
        if (pincodeInput) {
            pincodeInput.value = data.pincode || '';
        }
        if (stateInput) {
            stateInput.value = data.state || '';
        }
        if (stateCodeInput) {
            stateCodeInput.value = data.state_code || (gstin.length >= 2 ? gstin.slice(0, 2) : '');
        }
    }

    button.addEventListener('click', async function () {
        const gstin = gstinInput.value.trim().toUpperCase().replace(/[\s-]+/g, '');
        if (gstin === '') {
            setStatus('Enter a GSTIN first.', true);
            return;
        }
        const body = new FormData();
        body.append('gstin', gstin);
        if (csrfInput) {
            body.append('csrf_token', csrfInput.value);
        }
        button.disabled = true;
        setStatus('Fetching address…', false);
        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                body: body,
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
            });
            let payload = {};
            try {
                payload = await response.json();
            } catch (error) {
                payload = {};
            }
            if (!response.ok || !payload.ok || !payload.data) {
                const errors = Array.isArray(payload.errors) ? payload.errors.join(' ') : '';
                setStatus(payload.error || payload.message || errors || 'GSTIN lookup failed.', true);
                return;
            }
            fillFields(payload.data);
            setStatus('Address fetched. Review and save the supplier.', false);
        } catch (error) {
            setStatus('GSTIN lookup could not be reached.', true);
        } finally {
            button.disabled = false;
        }
    });
})();
</script>
