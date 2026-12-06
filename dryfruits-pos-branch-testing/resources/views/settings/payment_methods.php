<?php $active = 'payment-methods'; include __DIR__ . '/_tabs.php'; include __DIR__ . '/../partials/errors.php'; ?>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card panel">
            <div class="panel-head"><h6>Payment methods</h6></div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th class="text-center">Reference</th>
                        <th class="text-center">Active</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td><span class="badge bg-light text-dark border"><?= e($row['code']) ?></span></td>
                            <td><?= e($row['name']) ?></td>
                            <td class="text-center"><?= (int) $row['requires_reference'] === 1 ? 'Yes' : 'No' ?></td>
                            <td class="text-center"><?= status_badge((int) $row['is_active'] === 1 ? 'active' : 'inactive') ?></td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-secondary"
                                        data-edit-method='<?= e(json_encode($row)) ?>'>
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card panel">
            <div class="panel-head">
                <h6 id="methodFormTitle">Add payment method</h6>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="methodReset">Reset</button>
            </div>
            <div class="panel-body">
                <form method="post" action="<?= e(url('settings/payment-methods')) ?>" id="methodForm">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">Code <span class="text-danger">*</span></label>
                        <input type="text" name="code" id="methodCode" class="form-control" maxlength="30" required placeholder="e.g. cheques">
                        <div class="form-text">Lowercase letters and digits, used internally for payment records.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="methodName" class="form-control" maxlength="100" required>
                    </div>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="requires_reference" id="methodRef" value="1">
                        <label class="form-check-label" for="methodRef">Requires reference number</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="is_active" id="methodActive" value="1" checked>
                        <label class="form-check-label" for="methodActive">Active</label>
                    </div>
                    <button type="submit" class="btn btn-primary w-100" data-shortcut-save>
                        <i class="fa-solid fa-floppy-disk me-1"></i>Save Method
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';
    var form = document.getElementById('methodForm');
    if (!form) { return; }
    var title = document.getElementById('methodFormTitle');
    var code = document.getElementById('methodCode');
    var name = document.getElementById('methodName');
    var ref = document.getElementById('methodRef');
    var active = document.getElementById('methodActive');

    document.querySelectorAll('[data-edit-method]').forEach(function (button) {
        button.addEventListener('click', function () {
            var row = JSON.parse(button.getAttribute('data-edit-method'));
            form.action = <?= json_encode(url('settings/payment-methods')) ?> + '/' + row.id + '/edit';
            title.textContent = 'Edit payment method';
            code.value = row.code;
            name.value = row.name;
            ref.checked = String(row.requires_reference) === '1';
            active.checked = String(row.is_active) === '1';
            code.focus();
        });
    });

    document.getElementById('methodReset').addEventListener('click', function () {
        form.action = <?= json_encode(url('settings/payment-methods')) ?>;
        title.textContent = 'Add payment method';
        form.reset();
        active.checked = true;
    });
})();
</script>
