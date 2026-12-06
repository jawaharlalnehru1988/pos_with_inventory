<h4 class="mb-3">Staff login</h4>
<?php if ($error): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>
<form method="post" action="<?= e(url('login')) ?>">
    <?= csrf_field() ?>
    <div class="mb-3">
        <label class="form-label">Username</label>
        <div class="input-group">
            <span class="input-group-text"><i class="fa-solid fa-user"></i></span>
            <input class="form-control" name="username" value="<?= e(old('username', 'admin')) ?>" autocomplete="username" required autofocus>
        </div>
    </div>
    <div class="mb-3">
        <label class="form-label">Password</label>
        <div class="input-group">
            <span class="input-group-text"><i class="fa-solid fa-lock"></i></span>
            <input class="form-control" type="password" name="password" autocomplete="current-password" required>
        </div>
    </div>
    <button class="btn btn-primary w-100" type="submit"><i class="fa-solid fa-right-to-bracket me-2"></i>Log in</button>
</form>
<div class="d-flex justify-content-end mt-2"><a href="<?= e(url('forgot-password')) ?>">Forgot password?</a></div>
<p class="text-muted small mt-3 mb-0">Default login after installation: <strong>admin</strong> / password you set during install.</p>
