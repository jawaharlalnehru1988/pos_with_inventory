<?php $active = 'email'; include __DIR__ . '/_tabs.php'; include __DIR__ . '/../partials/errors.php'; ?>

<form method="post" action="<?= e(url('settings/email')) ?>">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Delivery settings</h6></div>
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Transport</label>
                            <select name="mail_transport" class="form-select">
                                <option value="smtp" <?= ($values['mail_transport'] ?? 'smtp') === 'smtp' ? 'selected' : '' ?>>SMTP</option>
                                <option value="log" <?= ($values['mail_transport'] ?? '') === 'log' ? 'selected' : '' ?>>Log only (testing)</option>
                            </select>
                            <div class="form-text">Use “Log only” to test without sending real email.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">From email</label>
                            <input type="email" name="mail_from_address" class="form-control" maxlength="150" value="<?= e($values['mail_from_address'] ?? '') ?>" placeholder="no-reply@example.com">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">From name</label>
                            <input type="text" name="mail_from_name" class="form-control" maxlength="120" value="<?= e($values['mail_from_name'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">SMTP host</label>
                            <input type="text" name="mail_smtp_host" class="form-control" maxlength="180" value="<?= e($values['mail_smtp_host'] ?? '') ?>" placeholder="smtp.example.com">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">SMTP port</label>
                            <input type="number" name="mail_smtp_port" class="form-control" min="1" max="65535" value="<?= e($values['mail_smtp_port'] ?? '587') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Security</label>
                            <select name="mail_smtp_security" class="form-select">
                                <?php foreach (['tls' => 'STARTTLS', 'ssl' => 'SSL/TLS', 'none' => 'None'] as $key => $label): ?>
                                    <option value="<?= e($key) ?>" <?= ($values['mail_smtp_security'] ?? 'tls') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">SMTP username</label>
                            <input type="text" name="mail_smtp_username" class="form-control" maxlength="150" autocomplete="off" value="<?= e($values['mail_smtp_username'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">SMTP password</label>
                            <input type="password" name="mail_smtp_password" class="form-control" maxlength="255" autocomplete="new-password" placeholder="Leave blank to keep current password">
                            <div class="form-text">Stored encrypted in the database.</div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Authentication</label>
                            <select name="mail_smtp_auth" class="form-select">
                                <option value="1" <?= ($values['mail_smtp_auth'] ?? '1') === '1' ? 'selected' : '' ?>>Required</option>
                                <option value="0" <?= ($values['mail_smtp_auth'] ?? '') === '0' ? 'selected' : '' ?>>None</option>
                            </select>
                        </div>
                        <div class="col-md-9">
                            <label class="form-label">Public application URL</label>
                            <input type="url" name="app_public_url" class="form-control" maxlength="255" value="<?= e($values['app_public_url'] ?? '') ?>" placeholder="https://example.com/dryfruits-pos/public">
                            <div class="form-text">Used in emailed reset links. Leave blank to use the current browser host.</div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Link lifetime (minutes)</label>
                            <input type="number" name="password_reset_ttl" class="form-control" min="5" max="120" value="<?= e($values['password_reset_ttl'] ?? '30') ?>">
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Reset requirements</h6></div>
                <div class="panel-body small text-muted">
                    <p class="mb-2">Staff must have an email address saved in User Management. Forgot-password requests are protected by a CAPTCHA and limits.</p>
                    <p class="mb-0">Reset links expire, are single-use, and are recorded in the audit log.</p>
                </div>
            </div>
            <div class="card panel">
                <div class="panel-head"><h6>Save settings</h6></div>
                <div class="panel-body">
                    <button type="submit" class="btn btn-primary w-100"><i class="fa-solid fa-floppy-disk me-1"></i>Save Email Settings</button>
                </div>
            </div>
        </div>
    </div>
</form>

<div class="card panel mt-3">
    <div class="panel-head"><h6>Send test email</h6></div>
    <div class="panel-body">
        <form method="post" action="<?= e(url('settings/email/test')) ?>" class="row g-2 align-items-end">
            <?= csrf_field() ?>
            <div class="col-md-6 col-lg-4">
                <label class="form-label">Recipient email</label>
                <input type="email" name="test_email" class="form-control" maxlength="150" required>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-outline-primary"><i class="fa-solid fa-paper-plane me-1"></i>Send test</button>
            </div>
        </form>
    </div>
</div>
