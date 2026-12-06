<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0">Purchase History</h4>
        <div class="text-muted small">All supplier bills recorded in the system.</div>
    </div>
    <?php if ($canCreate): ?>
        <div class="d-flex gap-2">
            <a href="<?= e(url('purchases/import')) ?>" class="btn btn-outline-primary btn-sm">
                <i class="fa-solid fa-file-import me-1"></i>Import Supplier Bill
            </a>
            <a href="<?= e(url('purchases/create')) ?>" class="btn btn-primary btn-sm">
                <i class="fa-solid fa-plus me-1"></i>New Purchase
            </a>
        </div>
    <?php endif; ?>
</div>

<div class="card panel">
    <div class="table-responsive">
        <table class="table datatable align-middle mb-0">
            <thead>
            <tr>
                <th>Purchase</th>
                <th>Supplier bill no.</th>
                <th>Date</th>
                <th>Supplier</th>
                <th class="text-end">Total</th>
                <th class="text-end">Paid</th>
                <th class="text-end">Balance</th>
                <th>Status</th>
                <th>Payment</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td class="fw-semibold"><?= e($row['purchase_no']) ?></td>
                    <td><?= e((string) ($row['supplier_bill_no'] ?: '-')) ?></td>
                    <td><?= e(date('d M Y', strtotime((string) $row['purchase_date']))) ?></td>
                    <td><?= e(!empty($row['supplier_name']) ? $row['supplier_name'] : 'Walk-in Supplier') ?></td>
                    <td class="text-end"><?= e(money((float) $row['total'])) ?></td>
                    <td class="text-end"><?= e(money((float) $row['paid_amount'])) ?></td>
                    <td class="text-end fw-semibold"><?= e(money((float) $row['balance'])) ?></td>
                    <td><?= status_badge((string) $row['status']) ?></td>
                    <td><?= status_badge((string) $row['payment_status']) ?></td>
                    <td class="text-end">
                        <a href="<?= e(url('purchases/' . (int) $row['id'])) ?>" class="btn btn-sm btn-outline-primary" title="View">
                            <i class="fa-solid fa-eye"></i>
                        </a>
                        <a href="<?= e(url('purchases/' . (int) $row['id'] . '/print')) ?>" class="btn btn-sm btn-outline-secondary" title="Print">
                            <i class="fa-solid fa-print"></i>
                        </a>
                        <?php if (!empty($canWhatsappSend)): ?>
                            <?php $waType = 'purchase'; $waId = (int) $row['id']; $waLabel = ''; $waClass = 'btn btn-sm btn-outline-success'; $waTitle = 'Resend purchase bill through WhatsApp Cloud API'; ?>
                            <?php include __DIR__ . '/../whatsapp/_cloud_send.php'; ?>
                        <?php endif; ?>
                        <?php if (!empty($canEdit) && in_array($row['status'], ['draft', 'received'], true)): ?>
                            <a href="<?= e(url('purchases/' . (int) $row['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-secondary" title="Edit">
                                <i class="fa-solid fa-pen-to-square"></i>
                            </a>
                        <?php endif; ?>
                        <?php if (!empty($canDelete) && in_array($row['status'], ['draft', 'received', 'cancelled'], true)): ?>
                            <form method="post" action="<?= e(url('purchases/' . (int) $row['id'] . '/delete')) ?>" class="d-inline" data-confirm="PERMANENTLY delete purchase bill <?= e((string) $row['purchase_no']) ?>? Stock, supplier balance and linked payments will be reversed. This cannot be undone.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="reason" value="Deleted from purchase list">
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($rows === []): ?>
                <tr><td colspan="10" class="text-center text-muted py-4">No purchases found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
