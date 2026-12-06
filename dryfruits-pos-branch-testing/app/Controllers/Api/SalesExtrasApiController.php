<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\CashAccount;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Quotation;
use App\Models\Reward;
use App\Models\Sale;
use App\Models\SalesReturn;
use Throwable;

final class SalesExtrasApiController extends ApiController
{
    public function quotations(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'quotations.view');

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'quotations' => Quotation::all($pdo),
                'customers' => Customer::all($pdo),
                'products' => Sale::productOptions($pdo),
                'permissions' => [
                    'create' => Auth::hasPermission($pdo, 'quotations.create'),
                    'edit' => Auth::hasPermission($pdo, 'quotations.edit'),
                ],
            ],
        ]);
    }

    public function showQuotation(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'quotations.view');

        $id = (int) ($params['id'] ?? 0);
        $quotation = Quotation::find($pdo, $id);
        if (!$quotation) {
            $this->jsonResponse(['ok' => false, 'message' => 'Quotation not found.'], 404);
        }

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'quotation' => $quotation,
                'items' => Quotation::items($pdo, $id),
            ],
        ]);
    }

    public function saveQuotation(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $id = (int) ($params['id'] ?? 0);
        $this->requireApiPermission($pdo, $id > 0 ? 'quotations.edit' : 'quotations.create');

        $body = $this->jsonBody();
        $rawItems = is_array($body['items'] ?? null) ? $body['items'] : [];
        $items = [];
        foreach ($rawItems as $row) {
            if (!is_array($row) || (int) ($row['product_id'] ?? 0) < 1) {
                continue;
            }
            $qty = (float) ($row['quantity'] ?? 0);
            $price = (float) ($row['unit_price'] ?? 0);
            if ($qty <= 0 || $price < 0) {
                $this->jsonResponse(['ok' => false, 'message' => 'Each item needs positive quantity and valid price.'], 422);
            }
            $items[] = [
                'product_id' => (int) $row['product_id'],
                'quantity' => $qty,
                'unit_price' => $price,
                'discount_percent' => max(0.0, min(100.0, (float) ($row['discount_percent'] ?? 0))),
            ];
        }
        if ($items === []) {
            $this->jsonResponse(['ok' => false, 'message' => 'Add at least one product row.'], 422);
        }

        $values = [
            'customer_id' => (int) ($body['customer_id'] ?? 0),
            'quotation_date' => trim((string) ($body['quotation_date'] ?? date('Y-m-d'))),
            'expiry_date' => trim((string) ($body['expiry_date'] ?? '')),
            'notes' => trim((string) ($body['notes'] ?? '')),
            'bill_discount' => max(0.0, (float) ($body['bill_discount'] ?? 0)),
            'items' => $items,
        ];

        try {
            if ($id > 0) {
                Quotation::update($pdo, $id, $values, Auth::id());
                AuditLog::log($pdo, Auth::id(), 'update', 'quotations', (string) $id, 'Quotation updated (React)');
                $this->jsonResponse(['ok' => true, 'message' => 'Quotation updated successfully.', 'id' => $id]);
            }
            $newId = Quotation::create($pdo, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'quotations', (string) $newId, 'Quotation created (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Quotation created successfully.', 'id' => $newId], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function setQuotationStatus(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'quotations.edit');
        $id = (int) ($params['id'] ?? 0);
        $body = $this->jsonBody();
        $status = (string) ($body['status'] ?? '');
        if (!in_array($status, ['draft', 'sent', 'accepted', 'rejected', 'cancelled'], true)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Invalid quotation status.'], 422);
        }
        Quotation::setStatus($pdo, $id, $status);
        AuditLog::log($pdo, Auth::id(), 'status', 'quotations', (string) $id, 'Quotation marked ' . $status . ' (React)');
        $this->jsonResponse(['ok' => true, 'message' => 'Quotation status updated to ' . $status . '.']);
    }

    public function salesReturns(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'sales_returns.view');

        $sales = $pdo->query(
            "SELECT id, invoice_no, sale_date, customer_name, total
             FROM sales WHERE deleted_at IS NULL AND status IN ('completed','returned')
             ORDER BY sale_date DESC, id DESC LIMIT 200"
        )->fetchAll();

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => SalesReturn::all($pdo),
                'sales' => $sales,
                'can_create' => Auth::hasPermission($pdo, 'sales_returns.create'),
            ],
        ]);
    }

    public function salesReturnItems(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'sales_returns.create');

        $saleId = (int) $request->input('sale_id', 0);
        $sale = Sale::find($pdo, $saleId);
        $rows = [];
        if ($sale && in_array($sale['status'], ['completed', 'returned'], true)) {
            $remaining = SalesReturn::remainingByItem($pdo, $saleId);
            foreach (Sale::items($pdo, $saleId) as $item) {
                $rows[] = [
                    'sale_item_id' => (int) $item['id'],
                    'product_name' => (string) $item['product_name'],
                    'quantity' => (float) $item['quantity'],
                    'remaining' => $remaining[(int) $item['id']] ?? 0.0,
                    'unit_price' => (float) $item['unit_price'],
                ];
            }
        }
        $this->jsonResponse(['ok' => true, 'items' => $rows]);
    }

    public function showSalesReturn(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'sales_returns.view');
        $id = (int) ($params['id'] ?? 0);
        $ret = SalesReturn::find($pdo, $id);
        if (!$ret) {
            $this->jsonResponse(['ok' => false, 'message' => 'Sales return not found.'], 404);
        }
        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'return' => $ret,
                'items' => SalesReturn::items($pdo, $id),
            ],
        ]);
    }

    public function createSalesReturn(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'sales_returns.create');

        $body = $this->jsonBody();
        $saleId = (int) ($body['sale_id'] ?? 0);
        $rawItems = is_array($body['items'] ?? null) ? $body['items'] : [];
        $items = [];
        $hasQty = false;
        foreach ($rawItems as $row) {
            if (!is_array($row)) {
                continue;
            }
            $qty = (float) ($row['quantity'] ?? 0);
            if ($qty > 0) {
                $hasQty = true;
            }
            $items[] = [
                'sale_item_id' => (int) ($row['sale_item_id'] ?? 0),
                'quantity' => (string) $qty,
            ];
        }
        if ($saleId < 1 || !$hasQty) {
            $this->jsonResponse(['ok' => false, 'message' => 'Select a completed sale and enter a return quantity for at least one item.'], 422);
        }

        try {
            $id = SalesReturn::create($pdo, [
                'sale_id' => $saleId,
                'return_date' => trim((string) ($body['return_date'] ?? date('Y-m-d'))),
                'reason' => trim((string) ($body['reason'] ?? '')),
                'refund_amount' => (string) max(0.0, (float) ($body['refund_amount'] ?? 0)),
                'items' => $items,
            ], Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'sales_returns', (string) $id, 'Sales return recorded (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Sales return recorded and stock restored.', 'id' => $id], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function creditNotes(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'credit_notes.view');

        $customers = $pdo->query('SELECT id, name, phone, balance FROM customers WHERE status = 1 ORDER BY name')->fetchAll();
        $sales = $pdo->query(
            "SELECT id, invoice_no, total FROM sales WHERE deleted_at IS NULL AND status IN ('completed','returned') ORDER BY id DESC LIMIT 200"
        )->fetchAll();
        $products = $pdo->query('SELECT id, name, sku FROM products WHERE status = 1 ORDER BY name')->fetchAll();

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => CreditNote::all($pdo),
                'customers' => $customers,
                'sales' => $sales,
                'products' => $products,
                'can_create' => Auth::hasPermission($pdo, 'credit_notes.create'),
            ],
        ]);
    }

    public function showCreditNote(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'credit_notes.view');
        $id = (int) ($params['id'] ?? 0);
        $note = CreditNote::find($pdo, $id);
        if (!$note) {
            $this->jsonResponse(['ok' => false, 'message' => 'Credit note not found.'], 404);
        }
        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'note' => $note,
                'items' => CreditNote::items($pdo, $id),
            ],
        ]);
    }

    public function createCreditNote(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'credit_notes.create');

        $body = $this->jsonBody();
        $customerId = (int) ($body['customer_id'] ?? 0);
        $amount = max(0.0, (float) ($body['amount'] ?? 0));
        $status = in_array((string) ($body['status'] ?? 'draft'), ['draft', 'issued'], true)
            ? (string) $body['status']
            : 'draft';

        $items = [];
        $lineTotal = 0.0;
        if (is_array($body['items'] ?? null)) {
            foreach ($body['items'] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $desc = trim((string) ($row['description'] ?? ''));
                $lineAmt = max(0.0, (float) ($row['amount'] ?? 0));
                if ($desc === '' && $lineAmt <= 0) {
                    continue;
                }
                $lineTotal += $lineAmt;
                $items[] = [
                    'product_id' => (int) ($row['product_id'] ?? 0),
                    'description' => $desc !== '' ? $desc : 'Credit line',
                    'quantity' => (string) max(0.0, (float) ($row['quantity'] ?? 0)),
                    'amount' => (string) $lineAmt,
                ];
            }
        }

        if ($customerId < 1) {
            $this->jsonResponse(['ok' => false, 'message' => 'Select a customer.'], 422);
        }
        if ($lineTotal <= 0 && $amount <= 0) {
            $this->jsonResponse(['ok' => false, 'message' => 'Enter a line amount or summary amount greater than zero.'], 422);
        }

        try {
            $id = CreditNote::create($pdo, [
                'customer_id' => $customerId,
                'sale_id' => (int) ($body['sale_id'] ?? 0),
                'note_date' => trim((string) ($body['note_date'] ?? date('Y-m-d'))),
                'amount' => (string) $amount,
                'reason' => trim((string) ($body['reason'] ?? '')),
                'status' => $status,
                'items' => $items,
            ], Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'credit_notes', (string) $id, 'Credit note created (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Credit note created successfully.', 'id' => $id], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function setCreditNoteStatus(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'credit_notes.create');
        $id = (int) ($params['id'] ?? 0);
        $body = $this->jsonBody();
        $status = trim((string) ($body['status'] ?? ''));
        try {
            CreditNote::setStatus($pdo, $id, $status);
            AuditLog::log($pdo, Auth::id(), 'update', 'credit_notes', (string) $id, 'Status changed to ' . $status . ' (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Credit note status updated.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function customerPayments(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'customer_payments.view');

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => CustomerPayment::all($pdo),
                'customers' => Customer::all($pdo),
                'accounts' => CashAccount::active($pdo),
                'can_create' => Auth::hasPermission($pdo, 'customer_payments.create'),
            ],
        ]);
    }

    public function createCustomerPayment(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'customer_payments.create');

        $body = $this->jsonBody();
        $values = [
            'customer_id' => (int) ($body['customer_id'] ?? 0),
            'account_id' => (int) ($body['account_id'] ?? 0),
            'amount' => (float) ($body['amount'] ?? 0),
            'payment_date' => trim((string) ($body['payment_date'] ?? date('Y-m-d'))),
            'notes' => trim((string) ($body['notes'] ?? '')),
        ];

        $errors = [];
        if ($values['payment_date'] === '') {
            $errors[] = 'Payment date is required.';
        }
        if ($values['customer_id'] < 1) {
            $errors[] = 'Select a customer.';
        }
        if ($values['account_id'] < 1) {
            $errors[] = 'Select an account.';
        }
        if ($values['amount'] <= 0) {
            $errors[] = 'Amount must be greater than zero.';
        }
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        try {
            $id = CustomerPayment::create($pdo, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'customer_payments', (string) $id, 'Customer payment recorded (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Customer payment recorded.', 'id' => $id], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function rewardClaims(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'rewards.view');

        $status = trim((string) $request->input('status', ''));
        if (!in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $status = '';
        }

        Reward::syncAllCustomers($pdo);
        $rows = Reward::claims($pdo, $status);
        $pendingCount = 0;
        foreach ($rows as $row) {
            if ((string) ($row['status'] ?? '') === 'pending') {
                $pendingCount++;
            }
        }
        $customers = $pdo->query(
            'SELECT id, name, phone, reward_points FROM customers WHERE status = 1 ORDER BY name'
        )->fetchAll();

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => $rows,
                'status' => $status,
                'pending_count' => $pendingCount,
                'settings' => Reward::settings($pdo),
                'customers' => $customers,
                'can_claim' => Auth::hasPermission($pdo, 'rewards.claim'),
                'can_approve' => Auth::hasPermission($pdo, 'rewards.approve'),
            ],
        ]);
    }

    public function createRewardClaim(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'rewards.claim');

        $body = $this->jsonBody();
        $customerId = (int) ($body['customer_id'] ?? 0);
        $pointsRaw = trim((string) ($body['points'] ?? ''));
        $claimDate = trim((string) ($body['claim_date'] ?? date('Y-m-d')));
        $notes = trim((string) ($body['notes'] ?? ''));

        $errors = [];
        if ($customerId < 1) {
            $errors[] = 'Select a customer.';
        }
        if (!ctype_digit($pointsRaw) || (int) $pointsRaw < 1) {
            $errors[] = 'Points must be a whole number greater than zero.';
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $claimDate, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
        ) {
            $errors[] = 'Enter a valid claim date.';
        }
        if (mb_strlen($notes) > 500) {
            $errors[] = 'Notes must be 500 characters or fewer.';
        }

        $available = $customerId > 0 ? Reward::availablePoints($pdo, $customerId) : 0;
        if ($pointsRaw !== '' && ctype_digit($pointsRaw) && (int) $pointsRaw > $available) {
            $errors[] = 'Only ' . $available . ' point(s) are currently available for this customer.';
        }

        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        try {
            $claimNo = Reward::nextClaimNumber($pdo);
            $claimId = Reward::createClaim($pdo, [
                'claim_no' => $claimNo,
                'customer_id' => $customerId,
                'points' => (int) $pointsRaw,
                'claim_date' => $claimDate,
                'notes' => $notes,
                'created_by' => Auth::id(),
            ]);
            AuditLog::log(
                $pdo,
                Auth::id(),
                'create',
                'rewards',
                (string) $claimId,
                'Reward claim ' . $claimNo . ' created for ' . (int) $pointsRaw . ' point(s) (React)'
            );
            $this->jsonResponse([
                'ok' => true,
                'message' => 'Reward claim ' . $claimNo . ' submitted for approval.',
                'id' => $claimId,
            ], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiAuth();

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'quotations' => Auth::hasPermission($pdo, 'quotations.view') ? Quotation::all($pdo) : [],
                'sales_returns' => Auth::hasPermission($pdo, 'sales_returns.view') ? SalesReturn::all($pdo) : [],
                'credit_notes' => Auth::hasPermission($pdo, 'credit_notes.view') ? CreditNote::all($pdo) : [],
                'customer_payments' => Auth::hasPermission($pdo, 'customer_payments.view') ? CustomerPayment::all($pdo) : [],
                'reward_claims' => Reward::claims($pdo),
                'can_approve_rewards' => Auth::hasPermission($pdo, 'rewards.approve'),
            ],
        ]);
    }

    public function approveReward(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'rewards.approve');
        try {
            $id = (int) ($params['id'] ?? 0);
            Reward::approveClaim($pdo, $id, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'approve', 'rewards', (string) $id, 'Reward claim approved (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Reward claim approved.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function rejectReward(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'rewards.approve');
        try {
            $id = (int) ($params['id'] ?? 0);
            $body = $this->jsonBody();
            $reason = trim((string) ($body['reason'] ?? 'Rejected by manager'));
            Reward::rejectClaim($pdo, $id, Auth::id(), $reason);
            AuditLog::log($pdo, Auth::id(), 'reject', 'rewards', (string) $id, 'Reward claim rejected (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Reward claim rejected.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }
}
