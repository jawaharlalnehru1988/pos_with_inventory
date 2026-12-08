<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\CashAccount;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\Supplier;
use Throwable;

final class PurchaseApiController extends ApiController
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'purchases.view');

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'purchases' => Purchase::all($pdo),
                'permissions' => [
                    'create' => Auth::hasPermission($pdo, 'purchases.create'),
                    'edit' => Auth::hasPermission($pdo, 'purchases.edit'),
                    'delete' => Auth::hasPermission($pdo, 'purchases.edit'),
                ],
            ],
        ]);
    }

    public function show(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'purchases.view');

        $id = (int) ($params['id'] ?? 0);
        $purchase = Purchase::find($pdo, $id);
        if (!$purchase) {
            $this->jsonResponse(['ok' => false, 'message' => 'Purchase not found.'], 404);
        }

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'purchase' => $purchase,
                'items' => Purchase::items($pdo, $id),
                'payments' => Purchase::payments($pdo, $id),
            ],
        ]);
    }

    public function init(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'purchases.create');
        $shop = $pdo->query('SELECT shop_name, gstin FROM shop_settings WHERE id = 1')->fetch() ?: [];

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'next_number' => Sale::nextNumberPreview($pdo, 'purchase', 'purchase_prefix', 'PUR'),
                'shop' => $shop,
                'suppliers' => Supplier::all($pdo),
                'products' => Purchase::productOptions($pdo),
                'units' => $pdo->query('SELECT id, name, symbol, conversion_to_base FROM units WHERE status = 1 ORDER BY name')->fetchAll(),
                'shop_state' => strtoupper(trim(settings_get($pdo, 'shop_state_code', 'KA'))),
                'gst_enabled' => settings_get($pdo, 'gst_enabled', '1') === '1',
                'round_off' => settings_get($pdo, 'purchase_round_off', '1') === '1',
            ],
        ]);
    }

    public function store(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'purchases.create');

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
                $this->jsonResponse(['ok' => false, 'message' => 'Each item must have positive quantity and non-negative price.'], 422);
            }
            $items[] = [
                'product_id' => (int) $row['product_id'],
                'unit_id' => (int) ($row['unit_id'] ?? 1),
                'quantity' => $qty,
                'unit_price' => $price,
                'discount_percent' => max(0.0, min(100.0, (float) ($row['discount_percent'] ?? 0))),
                'gst_percent' => (float) ($row['gst_percent'] ?? 0),
                'price_inclusive' => !empty($row['price_inclusive']) ? '1' : '0',
                'batch_no' => trim((string) ($row['batch_no'] ?? '')),
                'expiry_date' => trim((string) ($row['expiry_date'] ?? '')),
            ];
        }
        if ($items === []) {
            $this->jsonResponse(['ok' => false, 'message' => 'Add at least one item to the purchase bill.'], 422);
        }

        $status = in_array((string) ($body['status'] ?? 'received'), ['draft', 'received'], true)
            ? (string) $body['status']
            : 'received';

        $gstApplicable = (string) ($body['gst_applicable'] ?? '1') !== '0';
        $placeOfSupply = trim((string) ($body['place_of_supply'] ?? ''));
        $gstMode = (string) ($body['gst_mode'] ?? '');
        if (!$gstApplicable) {
            $gstMode = 'none';
        } elseif ($gstMode === '') {
            $shopState = strtoupper(trim(settings_get($pdo, 'shop_state_code', 'KA')));
            $gstMode = ($placeOfSupply !== '' && $shopState !== '' && strtoupper($placeOfSupply) !== $shopState) ? 'inter' : 'intra';
        }

        $values = [
            'supplier_id' => (int) ($body['supplier_id'] ?? 0),
            'supplier_bill_no' => trim((string) ($body['supplier_bill_no'] ?? '')),
            'purchase_date' => trim((string) ($body['purchase_date'] ?? date('Y-m-d'))),
            'status' => $status,
            'gst_applicable' => $gstApplicable ? '1' : '0',
            'gst_mode' => $gstMode,
            'place_of_supply' => $placeOfSupply,
            'bill_discount' => max(0.0, (float) ($body['bill_discount'] ?? 0)),
            'freight' => max(0.0, (float) ($body['freight'] ?? 0)),
            'additional_charges' => max(0.0, (float) ($body['additional_charges'] ?? 0)),
            'notes' => trim((string) ($body['notes'] ?? '')),
            'items' => $items,
        ];

        try {
            $id = Purchase::create($pdo, $values, Auth::id());
            $saved = Purchase::find($pdo, $id);
            AuditLog::log($pdo, Auth::id(), 'create', 'purchases', (string) $id, 'Purchase created (React): ' . ($saved['purchase_no'] ?? $id));
            $this->jsonResponse([
                'ok' => true,
                'message' => 'Purchase saved successfully.',
                'data' => $saved,
            ], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Purchase could not be saved: ' . $e->getMessage()], 422);
        }
    }

    public function update(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'purchases.edit');

        $id = (int) ($params['id'] ?? 0);
        $existing = Purchase::find($pdo, $id);
        if (!$existing || !in_array((string) ($existing['status'] ?? ''), ['draft', 'received'], true)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Only draft or received purchases can be edited.'], 422);
        }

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
                $this->jsonResponse(['ok' => false, 'message' => 'Each item must have positive quantity and non-negative price.'], 422);
            }
            $items[] = [
                'product_id' => (int) $row['product_id'],
                'unit_id' => (int) ($row['unit_id'] ?? 1),
                'quantity' => $qty,
                'unit_price' => $price,
                'discount_percent' => max(0.0, min(100.0, (float) ($row['discount_percent'] ?? 0))),
                'gst_percent' => (float) ($row['gst_percent'] ?? 0),
                'price_inclusive' => !empty($row['price_inclusive']) ? '1' : '0',
                'batch_no' => trim((string) ($row['batch_no'] ?? '')),
                'expiry_date' => trim((string) ($row['expiry_date'] ?? '')),
            ];
        }
        if ($items === []) {
            $this->jsonResponse(['ok' => false, 'message' => 'Add at least one item to the purchase bill.'], 422);
        }

        $status = in_array((string) ($body['status'] ?? $existing['status']), ['draft', 'received'], true)
            ? (string) ($body['status'] ?? $existing['status'])
            : 'received';

        $gstApplicable = (string) ($body['gst_applicable'] ?? '1') !== '0';
        $placeOfSupply = trim((string) ($body['place_of_supply'] ?? ''));
        $gstMode = (string) ($body['gst_mode'] ?? '');
        if (!$gstApplicable) {
            $gstMode = 'none';
        } elseif ($gstMode === '') {
            $shopState = strtoupper(trim(settings_get($pdo, 'shop_state_code', 'KA')));
            $gstMode = ($placeOfSupply !== '' && $shopState !== '' && strtoupper($placeOfSupply) !== $shopState) ? 'inter' : 'intra';
        }

        $values = [
            'id' => $id,
            'purchase_no' => (string) $existing['purchase_no'],
            'supplier_id' => (int) ($body['supplier_id'] ?? 0),
            'supplier_bill_no' => trim((string) ($body['supplier_bill_no'] ?? '')),
            'purchase_date' => trim((string) ($body['purchase_date'] ?? date('Y-m-d'))),
            'status' => $status,
            'gst_applicable' => $gstApplicable ? '1' : '0',
            'gst_mode' => $gstMode,
            'place_of_supply' => $placeOfSupply,
            'bill_discount' => max(0.0, (float) ($body['bill_discount'] ?? 0)),
            'freight' => max(0.0, (float) ($body['freight'] ?? 0)),
            'additional_charges' => max(0.0, (float) ($body['additional_charges'] ?? 0)),
            'notes' => trim((string) ($body['notes'] ?? '')),
            'items' => $items,
        ];

        try {
            Purchase::updateBill($pdo, $id, $values, Auth::id());
            $saved = Purchase::find($pdo, $id);
            AuditLog::log($pdo, Auth::id(), 'update', 'purchases', (string) $id, 'Purchase updated (React): ' . ($saved['purchase_no'] ?? $id));
            $this->jsonResponse([
                'ok' => true,
                'message' => 'Purchase updated successfully.',
                'data' => $saved,
            ]);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Purchase could not be updated: ' . $e->getMessage()], 422);
        }
    }

    public function deletePurchase(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'purchases.edit');

        $id = (int) ($params['id'] ?? 0);
        $body = $this->jsonBody();
        $reason = trim((string) ($body['reason'] ?? 'Deleted from purchase list'));
        if ($reason === '') {
            $reason = 'Deleted from purchase list';
        }

        try {
            $purchaseNo = Purchase::permanentDelete($pdo, $id, $reason, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'delete', 'purchases', (string) $id, 'Purchase deleted (React): ' . $purchaseNo);
            $this->jsonResponse([
                'ok' => true,
                'message' => 'Purchase bill ' . $purchaseNo . ' was permanently deleted. Stock, supplier balance and linked payments were reversed.',
            ]);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Purchase bill could not be deleted: ' . $e->getMessage()], 422);
        }
    }

    public function purchaseOrders(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'purchases.view');

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => PurchaseOrder::all($pdo),
                'suppliers' => Supplier::all($pdo),
                'products' => Purchase::productOptions($pdo),
                'units' => $pdo->query('SELECT id, name, symbol, conversion_to_base FROM units WHERE status = 1 ORDER BY name')->fetchAll(),
                'can_create' => Auth::hasPermission($pdo, 'purchases.create'),
                'can_edit' => Auth::hasPermission($pdo, 'purchases.edit'),
            ],
        ]);
    }

    public function showPurchaseOrder(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'purchases.view');

        $id = (int) ($params['id'] ?? 0);
        $order = PurchaseOrder::find($pdo, $id);
        if (!$order) {
            $this->jsonResponse(['ok' => false, 'message' => 'Purchase order not found.'], 404);
        }

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'order' => $order,
                'items' => PurchaseOrder::items($pdo, $id),
            ],
        ]);
    }

    public function createPurchaseOrder(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'purchases.create');

        $body = $this->jsonBody();
        $values = [
            'supplier_id' => (int) ($body['supplier_id'] ?? 0),
            'order_date' => trim((string) ($body['order_date'] ?? date('Y-m-d'))),
            'expected_date' => trim((string) ($body['expected_date'] ?? '')),
            'notes' => trim((string) ($body['notes'] ?? '')),
            'status' => trim((string) ($body['status'] ?? 'draft')),
            'items' => [],
        ];

        $raw = is_array($body['items'] ?? null) ? $body['items'] : [];
        $prodStmt = $pdo->prepare('SELECT name FROM products WHERE id = ? LIMIT 1');
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $productId = (int) ($row['product_id'] ?? 0);
            if ($productId < 1) {
                continue;
            }
            $prodStmt->execute([$productId]);
            $prodName = (string) ($prodStmt->fetchColumn() ?: '');
            $qty = (float) ($row['quantity'] ?? 0);
            $price = (float) ($row['unit_price'] ?? 0);
            if ($prodName === '' || $qty <= 0 || $price < 0) {
                $this->jsonResponse(['ok' => false, 'message' => 'Each item must have a valid product, positive quantity, and non-negative price.'], 422);
            }
            $values['items'][] = [
                'product_id' => $productId,
                'product_name' => $prodName,
                'unit_id' => (int) ($row['unit_id'] ?? 1),
                'quantity' => $qty,
                'unit_price' => $price,
            ];
        }

        if (!in_array($values['status'], ['draft', 'ordered'], true)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Invalid order status.'], 422);
        }
        if ($values['items'] === []) {
            $this->jsonResponse(['ok' => false, 'message' => 'Add at least one item to the order.'], 422);
        }

        try {
            $id = PurchaseOrder::create($pdo, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'purchase_orders', (string) $id, 'Purchase order created (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Purchase order created successfully.', 'id' => $id], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Purchase order could not be saved: ' . $e->getMessage()], 422);
        }
    }

    public function purchaseReturns(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'purchase_returns.view');

        $purchases = $pdo->query(
            "SELECT id, purchase_no, purchase_date FROM purchases WHERE status = 'received' ORDER BY purchase_date DESC, id DESC LIMIT 200"
        )->fetchAll();

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => PurchaseReturn::all($pdo),
                'purchases' => $purchases,
                'can_create' => Auth::hasPermission($pdo, 'purchase_returns.create'),
            ],
        ]);
    }

    public function purchaseReturnItems(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'purchase_returns.create');

        $purchaseId = (int) $request->input('purchase_id', 0);
        $purchase = Purchase::find($pdo, $purchaseId);
        $rows = [];
        if ($purchase && $purchase['status'] === 'received') {
            $remaining = PurchaseReturn::remainingByItem($pdo, $purchaseId);
            foreach (Purchase::items($pdo, $purchaseId) as $item) {
                $rows[] = [
                    'purchase_item_id' => (int) $item['id'],
                    'product_name' => (string) $item['product_name'],
                    'batch_no' => (string) ($item['batch_no'] ?? ''),
                    'quantity' => (float) $item['quantity'],
                    'remaining' => $remaining[(int) $item['id']] ?? 0.0,
                    'unit_price' => (float) $item['unit_price'],
                ];
            }
        }
        $this->jsonResponse(['ok' => true, 'items' => $rows]);
    }

    public function showPurchaseReturn(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'purchase_returns.view');

        $id = (int) ($params['id'] ?? 0);
        $ret = PurchaseReturn::find($pdo, $id);
        if (!$ret) {
            $this->jsonResponse(['ok' => false, 'message' => 'Purchase return not found.'], 404);
        }

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'return' => $ret,
                'items' => PurchaseReturn::items($pdo, $id),
            ],
        ]);
    }

    public function createPurchaseReturn(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'purchase_returns.create');

        $body = $this->jsonBody();
        $purchaseId = (int) ($body['purchase_id'] ?? 0);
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
                'purchase_item_id' => (int) ($row['purchase_item_id'] ?? 0),
                'quantity' => (string) $qty,
            ];
        }

        $purchase = Purchase::find($pdo, $purchaseId);
        if (!$purchase || $purchase['status'] !== 'received' || !$hasQty) {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Select a received purchase and enter a return quantity for at least one item.',
            ], 422);
        }

        try {
            $id = PurchaseReturn::create($pdo, [
                'purchase_id' => $purchaseId,
                'return_date' => trim((string) ($body['return_date'] ?? date('Y-m-d'))),
                'reason' => trim((string) ($body['reason'] ?? '')),
                'refund_amount' => (string) max(0.0, (float) ($body['refund_amount'] ?? 0)),
                'items' => $items,
            ], Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'purchase_returns', (string) $id, 'Purchase return recorded (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Purchase return recorded and stock updated.', 'id' => $id], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Return could not be saved: ' . $e->getMessage()], 422);
        }
    }

    public function supplierPayments(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'supplier_payments.view');

        $rows = $pdo->query(
            'SELECT pp.*, p.purchase_no, s.name AS supplier_name
             FROM purchase_payments pp
             JOIN purchases p ON p.id = pp.purchase_id AND p.deleted_at IS NULL
             LEFT JOIN suppliers s ON s.id = p.supplier_id
             ORDER BY pp.payment_date DESC, pp.id DESC'
        )->fetchAll();

        $purchases = $pdo->query(
            "SELECT p.id, p.purchase_no, p.total, p.balance, s.name AS supplier_name
             FROM purchases p
             LEFT JOIN suppliers s ON s.id = p.supplier_id
             WHERE p.deleted_at IS NULL AND p.status = 'received' AND p.balance > 0
             ORDER BY p.purchase_date DESC, p.id DESC"
        )->fetchAll();

        $accounts = array_map(
            static fn (array $a): array => ['id' => (int) $a['id'], 'name' => (string) $a['name']],
            CashAccount::visible($pdo)
        );

        $methods = $pdo->query('SELECT code, name FROM payment_methods WHERE is_active = 1 ORDER BY name')->fetchAll();

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => $rows,
                'purchases' => $purchases,
                'accounts' => $accounts,
                'methods' => $methods,
                'can_create' => Auth::hasPermission($pdo, 'supplier_payments.create'),
            ],
        ]);
    }

    public function createSupplierPayment(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'supplier_payments.create');

        $body = $this->jsonBody();
        $values = [
            'purchase_id' => (int) ($body['purchase_id'] ?? 0),
            'account_id' => (int) ($body['account_id'] ?? 0),
            'payment_method' => trim((string) ($body['payment_method'] ?? 'cash')),
            'amount' => trim((string) ($body['amount'] ?? '0')),
            'reference_no' => trim((string) ($body['reference_no'] ?? '')),
            'payment_date' => trim((string) ($body['payment_date'] ?? date('Y-m-d'))),
        ];

        $errors = [];
        if ($values['purchase_id'] < 1) {
            $errors[] = 'Select a purchase bill.';
        }
        if (!is_numeric($values['amount']) || (float) $values['amount'] <= 0) {
            $errors[] = 'Enter a payment amount greater than zero.';
        }
        $parsed = \DateTimeImmutable::createFromFormat('Y-m-d', $values['payment_date']);
        if ($parsed === false || $parsed->format('Y-m-d') !== $values['payment_date']) {
            $errors[] = 'Enter a valid payment date.';
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM payment_methods WHERE code = ? AND is_active = 1');
        $stmt->execute([$values['payment_method']]);
        if ((int) $stmt->fetchColumn() === 0) {
            $errors[] = 'Select an active payment method.';
        }
        $purchase = $values['purchase_id'] > 0 ? Purchase::find($pdo, $values['purchase_id']) : null;
        if (!$purchase || $purchase['status'] !== 'received') {
            $errors[] = 'Select a received purchase bill.';
        } elseif ((float) $values['amount'] > (float) $purchase['balance'] + 0.009) {
            $errors[] = 'Payment cannot exceed the outstanding balance of this bill.';
        }
        if ($values['account_id'] > 0) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM cash_accounts WHERE id = ? AND is_active = 1');
            $stmt->execute([$values['account_id']]);
            if ((int) $stmt->fetchColumn() === 0) {
                $errors[] = 'Select an active account.';
            }
        }
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        try {
            Purchase::addPayment($pdo, $values['purchase_id'], $values, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'create',
                'supplier_payments',
                (string) $values['purchase_id'],
                'Supplier payment of ' . $values['amount'] . ' recorded (React)'
            );
            $this->jsonResponse(['ok' => true, 'message' => 'Supplier payment recorded successfully.'], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Payment could not be saved: ' . $e->getMessage()], 422);
        }
    }
}
