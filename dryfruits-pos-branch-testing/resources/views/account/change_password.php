<?php include __DIR__ . '/../partials/errors.php'; ?>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card panel">
            <div class="panel-head"><h6>Change your password</h6></div>
            <div class="panel-body">
                <p class="text-muted small">Use at least 8 characters. This changes the password for your own account only.</p>
                <form method="post" action="<?= e(url('account/change-password')) ?>">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label" for="current_password">Current password</label>
                        <input class="form-control" id="current_password" type="password" name="current_password" autocomplete="current-password" required autofocus>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="new_password">New password</label>
                        <input class="form-control" id="new_password" type="password" name="new_password" autocomplete="new-password" minlength="8" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="new_password_confirmation">Confirm new password</label>
                        <input class="form-control" id="new_password_confirmation" type="password" name="new_password_confirmation" autocomplete="new-password" minlength="8" required>
                    </div>
                    <button class="btn btn-primary" type="submit"><i class="fa-solid fa-key me-2"></i>Change password</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card panel">
            <div class="panel-head"><h6>Password tips</h6></div>
            <div class="panel-body small text-muted">
                <ul class="mb-0 ps-3">
                    <li>Use at least 8 characters with a mix of letters, numbers and symbols.</li>
                    <li>Do not reuse your current password.</li>
                    <li>Update saved passwords in your browser or password manager after changing it.</li>
                </ul>
            </div>
        </div>
    </div>
</div>
