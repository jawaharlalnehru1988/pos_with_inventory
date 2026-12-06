<h4 class="mb-2">Forgot password</h4>
<p class="text-muted small mb-3">Enter the email address linked to your staff account. We will send a secure reset link if the account is active.</p>
<?php if ($error): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>
<form method="post" action="<?= e(url('forgot-password')) ?>">
    <?= csrf_field() ?>
    <div class="mb-3">
        <label class="form-label">Registered email</label>
        <div class="input-group">
            <span class="input-group-text"><i class="fa-solid fa-envelope"></i></span>
            <input class="form-control" type="email" name="email" value="<?= e($email) ?>" autocomplete="email" maxlength="150" required autofocus>
        </div>
    </div>
    <div class="mb-3">
        <label class="form-label">Security code</label>
        <div class="captcha-frame mb-2" style="display:inline-block;line-height:0"><?= $captcha['svg'] ?></div>
        <input class="form-control text-uppercase" type="text" name="captcha" maxlength="6" autocomplete="off" spellcheck="false" placeholder="Type the code above" required>
        <div class="form-text">Code expires in <?= (int) $captcha['seconds'] ?> seconds.
            <a href="<?= e(url('forgot-password')) ?>">Get a new code</a>
        </div>
    </div>
    <button class="btn btn-primary w-100" type="submit"><i class="fa-solid fa-paper-plane me-2"></i>Send reset link</button>
</form>
<div class="text-center mt-3"><a href="<?= e(url('login')) ?>">Back to login</a></div>
