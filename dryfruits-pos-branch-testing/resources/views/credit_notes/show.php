<?php include __DIR__ . '/../partials/errors.php'; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Credit Note <?= e($note['note_no']) ?></h4>
        <div class="text-muted small">
            <?= e(date('d M Y', strtotime((string) $note['note_date']))) ?>
            &middot; <?= e(!empty($note['customer_name']) ? $note['customer_name'] : '-') ?>
            &middot; <?= e($note['invoice_no'] ?: 'No linked invoice') ?>
            &middot; <?= status_badge((string) $note['status']) ?>
        </div>
    </div>
    <a href="<?= e(url('credit-notes')) ?>" class="btn btn-sm btn-outline-secondary">Back</a>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card panel">
            <div class="panel-head"><h6>Credit note lines</h6></div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                    <tr><th>Description</th><th class="text-end">Qty</th><th class="text-end">Amount</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><?= e($item['description']) ?></td>
                            <td class="text-end"><?= e(number_format((float) $item['quantity'], 4, '.', '')) ?></td>
                            <td class="text-end"><?= e(money((float) $item['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($items === []): ?>
                        <tr><td colspan="3" class="text-center text-muted py-4">No detail lines. Flat amount credit note.</td></tr>
                    <?php endif; ?>
                    </tbody>
                    <tfoot>
                    <tr class="table-active"><td colspan="2" class="text-end fw-bold">Total</td><td class="text-end fw-bold"><?= e(money((float) $note['amount'])) ?></td></tr>
                    </tfoot>
                </table>
            </div>
            <?php if (!empty($note['reason'])): ?>
                <div class="panel-body"><strong>Reason:</strong> <?= e($note['reason']) ?></div>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-4">
        <?php if ($canEdit): ?>
            <div class="card panel">
                <div class="panel-head"><h6>Change status</h6></div>
                <div class="panel-body d-grid gap-2">
                    <?php if ($note['status'] !== 'issued'): ?>
                        <form method="post" action="<?= e(url('credit-notes/' . (int) $note['id'] . '/status')) ?>" data-confirm="Issue this credit note? The customer balance will be reduced.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="status" value="issued">
                            <button type="submit" class="btn btn-primary w-100">Issue credit note</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($note['status'] === 'issued'): ?>
                        <form method="post" action="<?= e(url('credit-notes/' . (int) $note['id'] . '/status')) ?>" data-confirm="Cancel this credit note? The customer balance will be restored.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="status" value="cancelled">
                            <button type="submit" class="btn btn-outline-danger w-100">Cancel credit note</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($note['status'] === 'draft'): ?>
                        <form method="post" action="<?= e(url('credit-notes/' . (int) $note['id'] . '/status')) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="status" value="cancelled">
                            <button type="submit" class="btn btn-outline-secondary w-100">Discard draft</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
