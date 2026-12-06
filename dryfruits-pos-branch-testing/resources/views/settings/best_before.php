<?php
$active = 'best-before-alerts';
include __DIR__ . '/_tabs.php';
include __DIR__ . '/../partials/errors.php';

$summary = $summary ?? ['total' => 0, 'expired' => 0, 'critical' => 0, 'warning' => 0];
?>
<form method="post" action="<?= e(url('settings/best-before')) ?>">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Alert rules</h6></div>
                <div class="panel-body">
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="best_before_alert_enabled" value="1" id="bbEnabled"
                               <?= checked_if($values['best_before_alert_enabled'] ?? '0', '1') ?>>
                        <label class="form-check-label" for="bbEnabled">Enable best-before alerts</label>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Alert window (days)</label>
                            <input type="number" name="best_before_alert_days" class="form-control" min="1" max="365"
                                   value="<?= e((string) ($values['best_before_alert_days'] ?? '30')) ?>">
                            <div class="form-text">Warn when an item reaches best-before or batch expiry within this many days.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Critical window (days)</label>
                            <input type="number" name="best_before_critical_days" class="form-control" min="0" max="365"
                                   value="<?= e((string) ($values['best_before_critical_days'] ?? '7')) ?>">
                            <div class="form-text">Items within this window are shown in red. Must not exceed the alert window.</div>
                        </div>
                    </div>
                    <div class="row g-3 mt-1">
                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="best_before_alert_pos" value="1" id="bbPos"
                                       <?= checked_if($values['best_before_alert_pos'] ?? '0', '1') ?>>
                                <label class="form-check-label" for="bbPos">Show warnings on the POS screen</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="best_before_include_expired" value="1" id="bbExpired"
                                       <?= checked_if($values['best_before_include_expired'] ?? '0', '1') ?>>
                                <label class="form-check-label" for="bbExpired">Include already expired items</label>
                            </div>
                        </div>
                    </div>
                    <div class="mt-3">
                        <label class="form-label">Custom alert message</label>
                        <input type="text" name="best_before_alert_message" class="form-control" maxlength="255"
                               value="<?= e((string) ($values['best_before_alert_message'] ?? '')) ?>"
                               placeholder="Example: Check stock before billing.">
                        <div class="form-text">Shown with dashboard, expiry and POS alerts. Leave blank for the default wording.</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Current alerts</h6></div>
                <div class="panel-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted small">All active alerts</span>
                        <strong><?= (int) $summary['total'] ?></strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-danger small">Expired</span>
                        <strong><?= (int) $summary['expired'] ?></strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-warning small">Critical</span>
                        <strong><?= (int) $summary['critical'] ?></strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-secondary small">Approaching</span>
                        <strong><?= (int) $summary['warning'] ?></strong>
                    </div>
                    <hr>
                    <ul class="small text-muted mb-0">
                        <li>Batch expiry dates take priority over the product best-before label date.</li>
                        <li>Set a different window for one product on its product form; blank uses this global window.</li>
                        <li>Expired items stay visible unless you switch them off above.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="card panel mt-3">
        <div class="panel-head border-top">
            <button type="submit" class="btn btn-primary" data-shortcut-save>
                <i class="fa-solid fa-floppy-disk me-1"></i>Save Best Before Alert Settings
            </button>
        </div>
    </div>
</form>
