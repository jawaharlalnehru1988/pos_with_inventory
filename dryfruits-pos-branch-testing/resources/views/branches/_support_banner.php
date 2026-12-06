<?php
$support = $_SESSION['support_branch'] ?? null;
if (!is_array($support)) {
    return;
}
?>
<div class="alert alert-warning border-0 rounded-0 mb-0 py-2 support-banner">
    <div class="container-fluid d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <i class="fa-solid fa-headset me-2"></i>
            <strong>Remote support mode:</strong> You are operating
            <strong><?= e((string) ($support['location'] ?? '')) ?></strong>.
            Every action is audited against this branch.
        </div>
        <form method="post" action="<?= e(url('branches/support/stop')) ?>"><?= csrf_field() ?>
            <button type="submit" class="btn btn-sm btn-outline-dark"><i class="fa-solid fa-right-from-bracket me-1"></i>Exit support mode</button>
        </form>
    </div>
</div>
