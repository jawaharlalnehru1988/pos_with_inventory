<?php $active = 'shop'; include __DIR__ . '/_tabs.php'; include __DIR__ . '/../partials/errors.php'; ?>

<form method="post" action="<?= e(url('settings/shop')) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Business details</h6></div>
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Shop name <span class="text-danger">*</span></label>
                            <input type="text" name="shop_name" class="form-control" required maxlength="180" value="<?= e($row['shop_name'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">GSTIN</label>
                            <input type="text" name="gstin" class="form-control" maxlength="20" value="<?= e($row['gstin'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Legal name</label>
                            <input type="text" name="legal_name" class="form-control" maxlength="180" value="<?= e($row['legal_name'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" class="form-control" maxlength="30" value="<?= e($row['phone'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" maxlength="150" value="<?= e($row['email'] ?? '') ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Address</label>
                            <textarea name="address" class="form-control" rows="2" maxlength="500"><?= e($row['address'] ?? '') ?></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">City</label>
                            <input type="text" name="city" class="form-control" maxlength="100" value="<?= e($row['city'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">State</label>
                            <input type="text" name="state" class="form-control" maxlength="100" value="<?= e($row['state'] ?? '') ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">State code</label>
                            <input type="text" name="state_code" class="form-control" maxlength="10" value="<?= e($row['state_code'] ?? '') ?>" placeholder="KA">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Pincode</label>
                            <input type="text" name="pincode" class="form-control" maxlength="20" value="<?= e($row['pincode'] ?? '') ?>">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card panel mb-3">
                <div class="panel-head"><h6>Logo</h6></div>
                <div class="panel-body text-center">
                    <?php
                    $legacyLogo = trim((string) ($row['logo_path'] ?? ''));
                    $hasLegacyLogo = $legacyLogo !== '' && is_file(dirname(__DIR__, 3) . '/public/assets/' . ltrim($legacyLogo, '/'));
                    ?>
                    <?php if ($hasLegacyLogo): ?>
                        <img src="<?= e(asset($legacyLogo)) ?>" alt="Shop logo" class="img-fluid mb-3" style="max-height:120px;object-fit:contain">
                    <?php else: ?>
                        <div class="roadmap-icon mx-auto mb-3"><i class="fa-regular fa-image"></i></div>
                    <?php endif; ?>
                    <input type="file" name="logo" accept="image/jpeg,image/png,image/gif,image/webp" class="form-control">
                    <div class="form-text">JPG, PNG, GIF or WebP up to 2 MB. Used on printed invoices later.</div>
                </div>
            </div>
            <div class="card panel">
                <div class="panel-head"><h6>Save profile</h6></div>
                <div class="panel-body">
                    <button type="submit" class="btn btn-primary w-100" data-shortcut-save>
                        <i class="fa-solid fa-floppy-disk me-1"></i>Save Shop Profile
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="card panel mt-3">
        <div class="panel-head"><h6>Invoice footer and policy</h6></div>
        <div class="panel-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Invoice footer</label>
                    <textarea name="invoice_footer" class="form-control" rows="3" maxlength="500"><?= e($row['invoice_footer'] ?? '') ?></textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Return policy</label>
                    <textarea name="return_policy" class="form-control" rows="3" maxlength="500"><?= e($row['return_policy'] ?? '') ?></textarea>
                </div>
            </div>
        </div>
    </div>
</form>
