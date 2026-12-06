<?php include __DIR__ . '/../partials/errors.php'; ?>
<?php $id = (int) ($location['id'] ?? 0); ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Remote Support - <?= e((string) $location['name']) ?></h4>
        <div class="text-muted small">Head office staff can temporarily operate this branch. Every action is recorded with your user and the branch.</div>
    </div>
    <a href="<?= e(url('branches')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
</div>

<div class="row justify-content-center">
    <div class="col-lg-7">
        <div class="card panel">
            <div class="panel-head"><h6 class="mb-0">Start a support session</h6></div>
            <form method="post" action="<?= e(url('branches/' . $id . '/support')) ?>">
                <?= csrf_field() ?>
                <div class="panel-body">
                    <div class="alert alert-warning small">
                        <i class="fa-solid fa-shield-halved me-1"></i>
                        While support mode is active, sensitive settings, backups and location changes are blocked.
                        Use this only to help branch staff with their daily workflow.
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Reason for remote support <span class="text-danger">*</span></label>
                        <textarea name="reason" class="form-control" rows="3" maxlength="255" required placeholder="Example: helping the branch reconcile a transfer and complete billing"><?= e((string) ($reason ?? '')) ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-warning"><i class="fa-solid fa-headset me-1"></i>Enter support mode</button>
                </div>
            </form>
        </div>
    </div>
</div>
