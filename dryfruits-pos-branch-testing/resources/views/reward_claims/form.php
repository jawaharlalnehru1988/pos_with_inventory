<?php include __DIR__ . '/../partials/errors.php'; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">New Reward Claim</h4>
        <div class="text-muted small">Claims are submitted for Manager or Administrator approval.</div>
    </div>
    <a href="<?= e(url('reward-claims')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Back
    </a>
</div>

<form method="post" action="<?= e(url('reward-claims')) ?>" id="rewardClaimForm">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Claim details</h6></div>
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label class="form-label">Customer <span class="text-danger">*</span></label>
                            <select name="customer_id" id="claimCustomer" class="form-select" required>
                                <option value="0">Select customer</option>
                                <?php foreach ($customers as $customer): ?>
                                    <option value="<?= (int) $customer['id'] ?>"
                                            data-points="<?= (int) $customer['reward_points'] ?>"
                                            <?= selected_if($values['customer_id'] ?? 0, $customer['id']) ?>>
                                        <?= e($customer['name']) ?><?= !empty($customer['phone']) ? ' - ' . e($customer['phone']) : '' ?>
                                        (<?= (int) $customer['reward_points'] ?> pts)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text" id="claimPointsHint">Eligible points appear beside each customer.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Points to claim <span class="text-danger">*</span></label>
                            <input type="number" step="1" min="1" name="points" id="claimPoints" class="form-control" required
                                   value="<?= e((string) ($values['points'] ?? '1')) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Claim date</label>
                            <input type="date" name="claim_date" class="form-control" required
                                   value="<?= e((string) ($values['claim_date'] ?? date('Y-m-d'))) ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Notes</label>
                            <textarea name="notes" class="form-control" rows="3" maxlength="500"
                                      placeholder="Optional note for the approver"><?= e((string) ($values['notes'] ?? '')) ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Rule summary</h6></div>
                <div class="panel-body small text-muted">
                    <div class="d-flex justify-content-between mb-2">
                        <span>Rupees per point</span>
                        <strong class="text-dark"><?= e((string) ($settings['rate'] ?? '100')) ?></strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Value per point</span>
                        <strong class="text-dark"><?= e(money((float) ($settings['value'] ?? 0))) ?></strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Points expire after</span>
                        <strong class="text-dark"><?= (int) ($settings['expiry_days'] ?? 365) ?> days</strong>
                    </div>
                    <hr>
                    <ul class="mb-0">
                        <li>Only unexpired, unclaimed points can be requested.</li>
                        <li>Pending claims reserve their points until approved or rejected.</li>
                        <li>Approval is restricted to Manager and Administrator.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="card panel mt-3">
        <div class="panel-head border-top">
            <button type="submit" class="btn btn-primary" data-shortcut-save>
                <i class="fa-solid fa-paper-plane me-1"></i>Submit Claim
            </button>
        </div>
    </div>
</form>

<script>
(function () {
    'use strict';
    var form = document.getElementById('rewardClaimForm');
    var customer = document.getElementById('claimCustomer');
    var points = document.getElementById('claimPoints');
    var hint = document.getElementById('claimPointsHint');
    if (!form || !customer || !points) { return; }
    function updateLimit() {
        var option = customer.selectedIndex > 0 ? customer.options[customer.selectedIndex] : null;
        var available = option ? parseInt(option.getAttribute('data-points') || '0', 10) : 0;
        if (!isFinite(available)) { available = 0; }
        points.max = String(Math.max(1, available));
        if (hint) {
            hint.textContent = option ? ('Eligible points: ' + available) : 'Eligible points appear beside each customer.';
        }
    }
    customer.addEventListener('change', updateLimit);
    updateLimit();
})();
</script>
