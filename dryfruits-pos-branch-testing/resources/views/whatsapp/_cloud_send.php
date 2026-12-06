<?php
$waType = (string) ($waType ?? '');
$waId = (int) ($waId ?? 0);
$waLabel = (string) ($waLabel ?? 'Cloud Send');
$waTitle = (string) ($waTitle ?? 'Send through the official WhatsApp Cloud API');
$waClass = (string) ($waClass ?? 'btn btn-sm btn-outline-success');
?>
<form method="post" action="<?= e(url('whatsapp/send/' . $waType . '/' . $waId)) ?>" class="d-inline">
    <?= csrf_field() ?>
    <button type="submit" class="<?= e($waClass) ?>" title="<?= e($waTitle) ?>">
        <i class="fa-brands fa-whatsapp me-1"></i><?= e($waLabel) ?>
    </button>
</form>
