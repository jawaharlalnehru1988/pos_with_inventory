<?php
$active = 'reward-settings';
include __DIR__ . '/_tabs.php';
include __DIR__ . '/../partials/errors.php';
?>
<form method="post" action="<?= e(url('settings/rewards')) ?>">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Reward point rules</h6></div>
                <div class="panel-body">
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="reward_points_enabled" value="1" id="rewardsEnabled"
                               <?= checked_if($values['reward_points_enabled'] ?? '0', '1') ?>>
                        <label class="form-check-label" for="rewardsEnabled">Enable reward points on completed sales</label>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Rupees per 1 point</label>
                            <input type="number" step="0.01" min="0.01" name="reward_points_rate" class="form-control"
                                   value="<?= e((string) ($values['reward_points_rate'] ?? '100')) ?>">
                            <div class="form-text">Example: 100 means ₹100 spent earns 1 point. Paise below the next full slab do not earn a point.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Value of 1 point (₹)</label>
                            <input type="number" step="0.01" min="0" name="reward_point_value" class="form-control"
                                   value="<?= e((string) ($values['reward_point_value'] ?? '1')) ?>">
                            <div class="form-text">Shown when a reward claim is approved. Used for reporting, not posted as a ledger entry.</div>
                        </div>
                    </div>
                    <div class="row g-3 mt-1">
                        <div class="col-md-6">
                            <label class="form-label">Points expire after (days)</label>
                            <input type="number" step="1" min="1" max="3650" name="reward_points_expiry_days" class="form-control"
                                   value="<?= e((string) ($values['reward_points_expiry_days'] ?? '365')) ?>">
                            <div class="form-text">Counted from the sale date. Expired points cannot be claimed.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Claim number prefix</label>
                            <input type="text" name="reward_claim_prefix" class="form-control" maxlength="10"
                                   value="<?= e((string) ($values['reward_claim_prefix'] ?? 'RCL')) ?>" placeholder="RCL">
                            <div class="form-text">2 to 10 letters or numbers, for example RCL.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>How it works</h6></div>
                <div class="panel-body">
                    <ul class="small text-muted mb-0">
                        <li>Points are calculated on the final rounded bill total.</li>
                        <li>Only completed sales with a selected customer earn points.</li>
                        <li>Every sale bill prints the points earned, even when the value is 0.</li>
                        <li>Staff create claims; a Manager or Administrator approves or rejects them.</li>
                        <li>Pending claims reserve their points so they cannot be claimed twice.</li>
                        <li>Cancelling, deleting or editing a sale reverses the original earning.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="card panel mt-3">
        <div class="panel-head border-top">
            <button type="submit" class="btn btn-primary" data-shortcut-save>
                <i class="fa-solid fa-floppy-disk me-1"></i>Save Reward Point Settings
            </button>
        </div>
    </div>
</form>
