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
use App\Services\AiBillReaderService;
use App\Services\PurchaseImportService;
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

    public function extractBill(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'purchases.create');

        $file = $_FILES['bill_file'] ?? null;
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $this->jsonResponse(['ok' => false, 'message' => 'Select a supplier bill file (PDF, image, CSV, or Excel) first.'], 422);
        }
        if ((int) ($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $this->jsonResponse(['ok' => false, 'message' => 'File upload failed (error code ' . (int) $file['error'] . ').'], 422);
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > 15 * 1024 * 1024) {
            $this->jsonResponse(['ok' => false, 'message' => 'Supplier bill must be between 1 byte and 15 MB.'], 422);
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');
        $originalName = (string) ($file['name'] ?? 'bill.pdf');
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $tmpName !== '' ? (string) $finfo->file($tmpName) : '';

        $isSpreadsheet = in_array($ext, ['csv', 'xls', 'xlsx'], true);
        $isPdf = $ext === 'pdf' || $mime === 'application/pdf';
        $isImage = in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
            || in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true);

        if (!$isSpreadsheet && !$isPdf && !$isImage) {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Unsupported file format. Upload a PDF, JPG, PNG, WebP, CSV, or Excel file.',
            ], 422);
        }

        try {
            $sourceLabel = 'Spreadsheet';
            $billMeta = [
                'supplier_bill_no' => '',
                'purchase_date' => '',
                'gst_applicable' => '1',
                'bill_discount' => 0.0,
                'freight' => 0.0,
                'additional_charges' => 0.0,
                'notes' => '',
            ];
            $supplierRaw = [
                'name' => '',
                'gstin' => '',
                'phone' => '',
                'address' => '',
                'state' => '',
                'state_code' => '',
            ];
            $rawItems = [];
            $warnings = [];

            if ($isSpreadsheet) {
                $parsed = PurchaseImportService::parse($tmpName, $ext);
                $supplierRaw = array_merge($supplierRaw, $parsed['supplier']);
                $rawItems = $parsed['items'];
                $warnings = $parsed['warnings'];
            } else {
                $ai = new AiBillReaderService($pdo);
                if (!$ai->isConfigured()) {
                    $this->jsonResponse([
                        'ok' => false,
                        'needs_ai_key' => true,
                        'message' => 'AI Bill Reader is not configured yet. Open Settings → AI Bill Reader and save your OpenAI API key (sk-...) to read PDF and image bills automatically.',
                    ], 422);
                }
                $effectiveMime = $isPdf ? 'application/pdf' : (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) ? $mime : 'image/jpeg');
                $extracted = $ai->extractFromFile($tmpName, $originalName, $effectiveMime);
                $sourceLabel = $extracted['model'];
                $supplierRaw = array_merge($supplierRaw, $extracted['supplier']);
                $billMeta = array_merge($billMeta, $extracted['bill']);
                $rawItems = $extracted['items'];
                $warnings = $extracted['warnings'];
            }

            // Match supplier against existing suppliers
            $matchedSupplier = null;
            if (!empty($supplierRaw['gstin'])) {
                $matchedSupplier = Supplier::findByGstin($pdo, (string) $supplierRaw['gstin']);
            }
            if ($matchedSupplier === null && (!empty($supplierRaw['name']) || !empty($supplierRaw['phone']))) {
                $matchedSupplier = Supplier::findByNameOrPhone(
                    $pdo,
                    (string) ($supplierRaw['name'] ?? ''),
                    (string) ($supplierRaw['phone'] ?? '')
                );
            }

            // Load products and units for smart matching
            $products = Purchase::productOptions($pdo);
            $units = $pdo->query('SELECT id, name, symbol, conversion_to_base FROM units WHERE status = 1 ORDER BY id')->fetchAll();

            $matchedItems = [];
            foreach ($rawItems as $item) {
                $itemName = trim((string) ($item['name'] ?? ''));
                if ($itemName === '') {
                    continue;
                }
                $matchedProduct = $this->matchProductOption($itemName, $products);
                $unitId = $this->matchUnitId((string) ($item['unit'] ?? ''), $units, $matchedProduct);

                $matchedItems[] = [
                    'name' => $matchedProduct !== null ? (string) $matchedProduct['name'] : $itemName,
                    'raw_name' => $itemName,
                    'product_id' => $matchedProduct !== null ? (int) $matchedProduct['id'] : 0,
                    'is_new_product' => $matchedProduct === null,
                    'hsn_code' => trim((string) ($item['hsn_code'] ?? '')),
                    'unit_id' => $unitId,
                    'unit_label' => trim((string) ($item['unit'] ?? '')),
                    'quantity' => (float) ($item['quantity'] ?? 1),
                    'unit_price' => (float) ($item['unit_price'] ?? 0),
                    'price_inclusive' => (string) ($item['price_inclusive'] ?? '0') === '1' ? '1' : '0',
                    'discount_percent' => (float) ($item['discount_percent'] ?? 0),
                    'gst_percent' => (string) ($item['gst_percent'] ?? ($matchedProduct['gst_percent'] ?? '0')),
                    'batch_no' => trim((string) ($item['batch_no'] ?? '')),
                    'expiry_date' => trim((string) ($item['expiry_date'] ?? '')),
                ];
            }

            AuditLog::log(
                $pdo,
                Auth::id(),
                'extract',
                'purchases',
                $originalName,
                'Extracted ' . count($matchedItems) . ' purchase item(s) via ' . $sourceLabel
            );

            $this->jsonResponse([
                'ok' => true,
                'message' => 'Extracted ' . count($matchedItems) . ' item(s) using ' . $sourceLabel . '.',
                'data' => [
                    'source' => $sourceLabel,
                    'matched_supplier_id' => $matchedSupplier !== null ? (int) $matchedSupplier['id'] : 0,
                    'matched_supplier_name' => $matchedSupplier !== null ? (string) $matchedSupplier['name'] : '',
                    'supplier' => $supplierRaw,
                    'bill' => $billMeta,
                    'items' => $matchedItems,
                    'warnings' => $warnings,
                ],
            ]);
        } catch (Throwable $e) {
            $this->jsonResponse([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * @param array<int,array<string,mixed>> $products
     * @return array<string,mixed>|null
     */
    private function matchProductOption(string $rawName, array $products): ?array
    {
        $lower = mb_strtolower(trim($rawName));
        $norm = preg_replace('/[^a-z0-9]+/u', '', $lower) ?? '';
        foreach ($products as $p) {
            $pName = mb_strtolower(trim((string) ($p['name'] ?? '')));
            if ($pName === $lower) {
                return $p;
            }
        }
        if ($norm !== '') {
            foreach ($products as $p) {
                $pNorm = preg_replace('/[^a-z0-9]+/u', '', mb_strtolower((string) ($p['name'] ?? ''))) ?? '';
                if ($pNorm !== '' && $pNorm === $norm) {
                    return $p;
                }
            }
        }
        return null;
    }

    /**
     * @param array<int,array<string,mixed>> $units
     * @param array<string,mixed>|null $matchedProduct
     */
    private function matchUnitId(string $rawUnit, array $units, ?array $matchedProduct): int
    {
        $clean = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '', $rawUnit) ?? ''));
        $aliasMap = [
            'kg' => 'kg', 'kgs' => 'kg', 'kilogram' => 'kg', 'kilograms' => 'kg', 'kilo' => 'kg',
            'g' => 'g', 'gm' => 'g', 'gms' => 'g', 'gram' => 'g', 'grams' => 'g',
            '100g' => '100g', '100gm' => '100g', '100gram' => '100g',
            '250g' => '250g', '250gm' => '250g', '250gram' => '250g',
            '500g' => '500g', '500gm' => '500g', '500gram' => '500g',
            '1000g' => '1000g', '1000gm' => '1000g',
            '20g' => '20g', '25g' => '25g', '50g' => '50g',
            'pkt' => 'pkt', 'pack' => 'pkt', 'packet' => 'pkt', 'packets' => 'pkt', 'pouch' => 'pkt',
            'box' => 'box', 'boxes' => 'box', 'ctn' => 'box', 'carton' => 'box', 'tin' => 'box', 'bag' => 'box', 'bags' => 'box',
            'pc' => 'pc', 'pcs' => 'pc', 'nos' => 'pc', 'no' => 'pc', 'piece' => 'pc', 'pieces' => 'pc', 'unit' => 'pc',
        ];
        $targetSymbol = $aliasMap[$clean] ?? $clean;

        if ($targetSymbol !== '') {
            foreach ($units as $u) {
                $sym = strtolower(trim((string) ($u['symbol'] ?? '')));
                $uName = strtolower(trim((string) ($u['name'] ?? '')));
                if ($sym === $targetSymbol || $uName === $targetSymbol) {
                    return (int) $u['id'];
                }
            }
        }

        if ($matchedProduct !== null && !empty($matchedProduct['base_unit_id'])) {
            return (int) $matchedProduct['base_unit_id'];
        }

        // Default to Kilogram (kg) if available for wholesale dry-fruit purchase bills, else first unit
        foreach ($units as $u) {
            if (strtolower((string) ($u['symbol'] ?? '')) === 'kg') {
                return (int) $u['id'];
            }
        }
        return isset($units[0]['id']) ? (int) $units[0]['id'] : 1;
    }
}
