<?php include __DIR__ . '/../partials/errors.php'; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><?= $isEdit ? 'Edit Location' : 'New Location' ?></h4>
    <a href="<?= e(url('branches/locations')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
</div>
<div class="card panel">
    <form method="post" action="<?= e(url($formAction)) ?>">
        <?= csrf_field() ?>
        <div class="panel-body"><div class="row g-3">
            <div class="col-md-6"><label class="form-label">Name <span class="text-danger">*</span></label>
                <input type="text" name="name" class="form-control" required maxlength="120" value="<?= e((string) ($row['name'] ?? '')) ?>"></div>
            <div class="col-md-3"><label class="form-label">Code <span class="text-danger">*</span></label>
                <input type="text" name="code" class="form-control text-uppercase" required maxlength="30" value="<?= e((string) ($row['code'] ?? '')) ?>"></div>
            <div class="col-md-3"><label class="form-label">Type <span class="text-danger">*</span></label>
                <select name="type" class="form-select">
                    <?php foreach (['branch' => 'Branch', 'hub' => 'Hub', 'internal' => 'Internal'] as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= selected_if($row['type'] ?? 'branch', $value) ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="col-md-6"><label class="form-label">Address</label>
                <input type="text" name="address" class="form-control" maxlength="255" value="<?= e((string) ($row['address'] ?? '')) ?>"></div>
            <div class="col-md-3"><label class="form-label">Phone</label>
                <input type="text" name="phone" class="form-control" maxlength="30" value="<?= e((string) ($row['phone'] ?? '')) ?>"></div>
            <div class="col-md-3"><label class="form-label">GSTIN</label>
                <input type="text" name="gstin" class="form-control" maxlength="20" value="<?= e((string) ($row['gstin'] ?? '')) ?>"></div>
            <div class="col-md-3"><label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="1" <?= selected_if($row['status'] ?? 1, 1) ?>>Active</option>
                    <option value="0" <?= selected_if($row['status'] ?? 1, 0) ?>>Inactive</option>
                </select></div>
        </div></div>
        <div class="panel-body border-top"><button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-1"></i>Save location</button></div>
    </form>
</div>
