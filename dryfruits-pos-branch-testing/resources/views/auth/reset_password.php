<h4 class="mb-2">Choose a new password</h4>
<p class="text-muted small mb-3">Use at least 8 characters. The link can only be used once.</p>
<?php if ($error): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>
<form method="post" action="<?= e(url('reset-password')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <div class="mb-3">
        <label class="form-label">New password</label>
        <input class="form-control" type="password" name="password" autocomplete="new-password" minlength="8" required autofocus>
    </div>
    <div class="mb-3">
        <label class="form-label">Confirm password</label>
        <input class="form-control" type="password" name="password_confirmation" autocomplete="new-password" minlength="8" required>
    </div>
    <div class="mb-3">
        <label class="form-label">Security code</label>
        <div class="captcha-frame mb-2" style="display:inline-block;line-height:0"><?= $captcha['svg'] ?></div>
        <input class="form-control text-uppercase" type="text" name="captcha" maxlength="6" autocomplete="off" spellcheck="false" placeholder="Type the code above" required>
        <div class="form-text">Code expires in <?= (int) $captcha['seconds'] ?> seconds.
            <a href="<?= e(url_with_query('reset-password', ['token' => $token])) ?>">Get a new code</a>
        </div>
    </div>
    <button class="btn btn-primary w-100" type="submit"><i class="fa-solid fa-key me-2"></i>Reset password</button>
</form>
<div class="text-center mt-3"><a href="<?= e(url('login')) ?>">Back to login</a></div>
