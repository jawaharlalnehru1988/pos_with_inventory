<?php
$active = 'whatsapp';
$statuses = ['', 'queued', 'sent', 'delivered', 'read', 'failed'];
$types = ['' => 'All messages', 'sale' => 'Sale bills', 'purchase' => 'Purchase bills', 'offer' => 'Offers', 'test' => 'Tests'];
$badgeClass = static function (string $status): string {
    return match ($status) {
        'delivered', 'read' => 'success',
        'sent' => 'primary',
        'failed' => 'danger',
        default => 'secondary',
    };
};
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="mb-0">WhatsApp Delivery Logs</h4>
        <div class="text-muted small">Cloud API attempts, Meta message IDs and webhook status updates.</div>
    </div>
    <a href="<?= e(url('whatsapp/settings')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-gear me-1"></i>Settings
    </a>
</div>

<form method="get" action="<?= e(url('whatsapp/logs')) ?>" class="card panel mb-3">
    <div class="panel-body row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
                <?php foreach ($statuses as $option): ?>
                    <option value="<?= e($option) ?>" <?= selected_if((string) ($status ?? ''), $option) ?>>
                        <?= $option === '' ? 'All statuses' : e(ucfirst($option)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">Message type</label>
            <select name="reference_type" class="form-select">
                <?php foreach ($types as $value => $label): ?>
                    <option value="<?= e((string) $value) ?>" <?= selected_if((string) ($referenceType ?? ''), (string) $value) ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-primary w-100">Filter</button>
        </div>
    </div>
</form>

<div class="card panel">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
            <tr>
                <th>Sent at</th>
                <th>Type</th>
                <th>Recipient</th>
                <th>Template</th>
                <th>Status</th>
                <th>Meta message ID</th>
                <th>Sent by</th>
                <th>Details</th>
            </tr>
            </thead>
            <tbody>
            <?php if ($rows === []): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">No WhatsApp messages found.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?= e(date('d M Y, h:i A', strtotime((string) $row['sent_at']))) ?></td>
                        <td><?= e(ucfirst((string) $row['reference_type'])) ?></td>
                        <td><?= e((string) $row['recipient']) ?></td>
                        <td><?= e((string) $row['template_name']) ?></td>
                        <td><span class="badge bg-<?= $badgeClass((string) $row['status']) ?>"><?= e(ucfirst((string) $row['status'])) ?></span></td>
                        <td><?= $row['message_id'] ? e((string) $row['message_id']) : '-' ?></td>
                        <td><?= e((string) ($row['user_name'] ?? 'System')) ?></td>
                        <td>
                            <?php if (!empty($row['error_message'])): ?>
                                <span class="text-danger small" title="<?= e((string) $row['error_message']) ?>">
                                    <?= e(mb_substr((string) $row['error_message'], 0, 80)) ?>
                                </span>
                            <?php else: ?>
                                <span class="text-muted small">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
