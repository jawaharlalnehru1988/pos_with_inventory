<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\GstinLookupService;
use App\Services\ProductPricingService;
use App\Services\ProductService;
use App\Services\PurchaseImportService;
use App\Services\UnitConversionService;
use App\Services\WhatsAppCloudService;
use Throwable;

final class PurchaseController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.view');
        $this->view('purchases/index', $this->pageData($pdo, 'Purchase History', 'purchase-history', [
            'rows' => Purchase::all($pdo),
            'shop' => $pdo->query('SELECT * FROM shop_settings WHERE id = 1')->fetch() ?: [],
            'canCreate' => Auth::hasPermission($pdo, 'purchases.create'),
            'canWhatsappSend' => Auth::hasPermission($pdo, 'whatsapp.send'),
            'canEdit' => Auth::hasPermission($pdo, 'purchases.edit'),
            'canDelete' => Auth::hasPermission($pdo, 'purchases.edit'),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.create');
        $this->renderForm($pdo, $this->emptyValues(), []);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.create');

        $values = $this->postedValues($request, $pdo);
        $errors = $this->validate($pdo, $values);
        [$attachment, $attachmentError] = $this->handleSupplierBillUpload();
        if ($attachmentError !== '') {
            $errors[] = $attachmentError;
        }
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors);
            return;
        }

        try {
            $values = $this->resolveManualItems($pdo, $values);
            $values = array_merge($values, $attachment);
            $id = Purchase::create($pdo, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'purchases', (string) $id, 'Purchase created');
            $this->sendPurchaseBillSafely($pdo, $id);
            flash('Purchase recorded successfully.');
            $this->redirect('purchases/' . $id);
        } catch (Throwable $exception) {
            $this->deleteSupplierBillFile((string) ($attachment['supplier_bill_path'] ?? ''));
            $this->renderForm($pdo, $values, ['Purchase could not be saved: ' . $exception->getMessage()]);
        }
    }

    /**
     * Backwards-compatible purchase bill endpoint. The shared product service
     * now owns validation, SKU/barcode rules, units and audit logging.
     */
    public function quickItemStore(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.create');
        $productId = (int) $request->input('product_id', 0);
        $this->authorize($pdo, $productId > 0 ? 'products.edit' : 'products.create');

        $payload = ProductService::quickCreate(
            $pdo,
            $_POST,
            Auth::id() ?? 0,
            'purchase',
            Auth::hasPermission($pdo, 'products.create'),
            Auth::hasPermission($pdo, 'products.edit'),
            Auth::hasPermission($pdo, 'settings.edit')
        );
        $this->jsonResponse($payload, ($payload['ok'] ?? false) ? 200 : 422);
    }

    /** AJAX autocomplete for the compact purchase bill. */
    public function productSearch(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.create');
        $this->jsonResponse([
            'items' => ProductService::search($pdo, (string) $request->input('q', ''), 'purchase'),
        ]);
    }

    public function show(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.view');
        $id = (int) ($params['id'] ?? 0);
        $purchase = Purchase::find($pdo, $id);
        if (!$purchase) {
            flash('Purchase not found.', 'error');
            $this->redirect('purchases');
        }
        $this->view('purchases/show', $this->pageData($pdo, 'Purchase ' . $purchase['purchase_no'], 'purchase-history', [
            'purchase' => $purchase,
            'items' => Purchase::items($pdo, $id),
            'payments' => Purchase::payments($pdo, $id),
            'shop' => $pdo->query('SELECT * FROM shop_settings WHERE id = 1')->fetch() ?: [],
            'canEdit' => Auth::hasPermission($pdo, 'purchases.edit'),
            'canWhatsappSend' => Auth::hasPermission($pdo, 'whatsapp.send'),
            'canDelete' => Auth::hasPermission($pdo, 'purchases.edit')
                && in_array($purchase['status'], ['draft', 'received', 'cancelled'], true),
            'canPay' => Auth::hasPermission($pdo, 'supplier_payments.create'),
            'accounts' => $this->activeAccounts($pdo),
        ]));
    }

    public function edit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.edit');
        $id = (int) ($params['id'] ?? 0);
        $purchase = Purchase::find($pdo, $id);
        if (!$purchase || !in_array((string) $purchase['status'], ['draft', 'received'], true)) {
            flash('Only draft or received purchases can be edited.', 'error');
            $this->redirect($id > 0 ? 'purchases/' . $id : 'purchases');
        }
        $this->renderForm($pdo, $this->purchaseFormValues($pdo, $purchase), []);
    }

    public function update(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.edit');
        $id = (int) ($params['id'] ?? 0);
        $purchase = Purchase::find($pdo, $id);
        if (!$purchase || !in_array((string) $purchase['status'], ['draft', 'received'], true)) {
            flash('Only draft or received purchases can be edited.', 'error');
            $this->redirect('purchases/' . $id);
        }

        $values = $this->postedValues($request, $pdo);
        $values['id'] = $id;
        $values['purchase_no'] = (string) $purchase['purchase_no'];
        $errors = $this->validate($pdo, $values);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors);
            return;
        }

        try {
            $values = $this->resolveManualItems($pdo, $values);
            Purchase::updateBill($pdo, $id, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'update', 'purchases', (string) $id, 'Purchase bill updated');
            flash('Purchase bill updated successfully.');
            $this->redirect('purchases/' . $id);
        } catch (Throwable $exception) {
            $this->renderForm($pdo, $values, ['Purchase could not be updated: ' . $exception->getMessage()]);
        }
    }

    public function print(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.view');
        $id = (int) ($params['id'] ?? 0);
        $purchase = Purchase::find($pdo, $id);
        if (!$purchase) {
            http_response_code(404);
            echo 'Purchase not found.';
            return;
        }
        $this->view('purchases/print', [
            'purchase' => $purchase,
            'items' => Purchase::items($pdo, $id),
            'shop' => $pdo->query('SELECT * FROM shop_settings WHERE id = 1')->fetch() ?: [],
            'canWhatsappSend' => Auth::hasPermission($pdo, 'whatsapp.send'),
        ], 'print');
    }

    public function receive(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.edit');
        $id = (int) ($params['id'] ?? 0);
        try {
            Purchase::receive($pdo, $id, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'receive', 'purchases', (string) $id, 'Draft purchase received into stock');
            flash('Purchase received and stock updated.');
        } catch (Throwable $exception) {
            flash('Purchase could not be received: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('purchases/' . $id);
    }

    public function cancel(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.edit');
        $id = (int) ($params['id'] ?? 0);
        $reason = trim((string) $request->input('reason', ''));
        if ($reason === '') {
            flash('Enter a reason for cancelling this purchase.', 'error');
            $this->redirect('purchases/' . $id);
        }
        try {
            Purchase::cancel($pdo, $id, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'cancel', 'purchases', (string) $id, 'Purchase cancelled: ' . $reason);
            flash('Purchase cancelled. Stock and supplier balance were reversed.');
        } catch (Throwable $exception) {
            flash('Purchase could not be cancelled: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('purchases/' . $id);
    }

    public function delete(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.edit');
        $id = (int) ($params['id'] ?? 0);
        $reason = trim((string) $request->input('reason', ''));
        if ($reason === '') {
            flash('Enter a reason for deleting this purchase bill.', 'error');
            $this->redirect('purchases/' . $id);
        }

        try {
            $purchaseNo = Purchase::permanentDelete($pdo, $id, $reason, Auth::id());
            flash('Purchase bill ' . $purchaseNo . ' was permanently deleted. Stock, supplier balance and linked payments were reversed.');
        } catch (Throwable $exception) {
            flash('Purchase bill could not be deleted: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('purchases');
    }

    /** @param array<string,mixed> $purchase @return array<string,mixed> */
    private function purchaseFormValues(\PDO $pdo, array $purchase): array
    {
        $items = [];
        $lineDiscountTotal = 0.0;
        foreach (Purchase::items($pdo, (int) $purchase['id']) as $item) {
            $rate = round((float) ($item['igst_rate'] ?? 0), 2);
            if ($rate <= 0) {
                $rate = round((float) ($item['cgst_rate'] ?? 0) + (float) ($item['sgst_rate'] ?? 0), 2);
            }
            $quantity = (float) ($item['quantity'] ?? 0);
            $unitPrice = (float) ($item['unit_price'] ?? 0);
            $discountPercent = round((float) ($item['discount_percent'] ?? 0), 2);
            $lineDiscountTotal += round($quantity * $unitPrice * $discountPercent / 100, 2);
            // Purchase lines store the ex-GST unit price, so they always reopen
            // in Excl. GST mode; replaying that price reproduces the saved total.
            $items[] = [
                'product_id' => (string) $item['product_id'],
                'name' => (string) ($item['product_name'] ?? ''),
                'sku' => (string) ($item['sku'] ?? ''),
                'barcode' => (string) ($item['barcode'] ?? ''),
                'hsn_code' => (string) ($item['hsn_code'] ?? ''),
                'batch_no' => (string) ($item['batch_no'] ?? ''),
                'expiry_date' => (string) ($item['expiry_date'] ?? ''),
                'quantity' => (string) $quantity,
                'unit_id' => (string) ($item['unit_id'] ?? ''),
                'unit_price' => (string) $unitPrice,
                'discount_percent' => (string) $discountPercent,
                'gst_percent' => (string) $rate,
                'price_inclusive' => '0',
            ];
        }
        $billDiscount = max(0.0, round((float) ($purchase['discount_amount'] ?? 0) - $lineDiscountTotal, 2));

        return [
            'id' => (int) $purchase['id'],
            'purchase_no' => (string) $purchase['purchase_no'],
            'supplier_bill_no' => (string) ($purchase['supplier_bill_no'] ?? ''),
            'supplier_id' => (string) ($purchase['supplier_id'] ?? ''),
            'purchase_date' => (string) ($purchase['purchase_date'] ?? date('Y-m-d')),
            'place_of_supply' => (string) ($purchase['place_of_supply'] ?? ''),
            'gst_applicable' => strtolower((string) ($purchase['gst_mode'] ?? '')) === 'none' ? '0' : '1',
            'bill_discount' => (string) $billDiscount,
            'freight' => (string) ($purchase['freight'] ?? '0'),
            'additional_charges' => (string) ($purchase['additional_charges'] ?? '0'),
            'notes' => (string) ($purchase['notes'] ?? ''),
            'status' => (string) ($purchase['status'] ?? 'received'),
            'items' => $items !== [] ? $items : $this->emptyValues()['items'],
        ];
    }

    /** @return array<string,mixed> */
    private function emptyValues(): array
    {
        return [
            'id' => 0,
            'supplier_bill_no' => '',
            'supplier_id' => '',
            'purchase_date' => date('Y-m-d'),
            'place_of_supply' => (string) settings_get($this->db(), 'shop_state_code', ''),
            'gst_applicable' => '1',
            'bill_discount' => '0',
            'freight' => '0',
            'additional_charges' => '0',
            'notes' => '',
            'status' => 'received',
            'items' => [[
                'product_id' => '',
                'name' => '',
                'sku' => '',
                'barcode' => '',
                'hsn_code' => '',
                'gst_percent' => '0',
                'price_inclusive' => '0',
                'unit_id' => '',
                'batch_no' => '',
                'expiry_date' => '',
                'quantity' => '1',
                'unit_price' => '0',
                'discount_percent' => '0',
            ]],
        ];
    }

    private function postedValues(Request $request, \PDO $pdo): array
    {
        $supplierId = (int) $request->input('supplier_id', 0);
        $place = strtoupper(trim((string) $request->input('place_of_supply', '')));
        if ($supplierId > 0) {
            $supplierState = $this->supplierStateCode($pdo, $supplierId);
            if ($supplierState !== '') {
                $place = $supplierState;
            }
        }
        $gstApplicable = trim((string) $request->input('gst_applicable', '1')) !== '0';
        $gstMode = $gstApplicable ? $this->gstMode($pdo, $supplierId, $place) : 'none';
        $items = [];

        $raw = $request->input('items', []);
        if (is_array($raw)) {
            foreach ($raw as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $items[] = [
                    'product_id' => (string) ($row['product_id'] ?? ''),
                    'unit_id' => (string) ($row['unit_id'] ?? ''),
                    'batch_no' => trim((string) ($row['batch_no'] ?? '')),
                    'expiry_date' => trim((string) ($row['expiry_date'] ?? '')),
                    'quantity' => trim((string) ($row['quantity'] ?? '')),
                    'unit_price' => trim((string) ($row['unit_price'] ?? '')),
                    'discount_percent' => trim((string) ($row['discount_percent'] ?? '0')),
                    'gst_mode' => $gstMode,
                    'name' => trim((string) ($row['name'] ?? '')),
                    'sku' => trim((string) ($row['sku'] ?? '')),
                    'barcode' => trim((string) ($row['barcode'] ?? '')),
                    'hsn_code' => trim((string) ($row['hsn_code'] ?? '')),
                    'gst_percent' => trim((string) ($row['gst_percent'] ?? '0')),
                    'price_inclusive' => trim((string) ($row['price_inclusive'] ?? '0')) === '1' ? '1' : '0',
                ];
            }
        }

        return [
            'id' => 0,
            'supplier_bill_no' => substr(trim((string) $request->input('supplier_bill_no', '')), 0, 100),
            'supplier_id' => $supplierId,
            'purchase_date' => trim((string) $request->input('purchase_date', date('Y-m-d'))),
            'place_of_supply' => $place,
            'gst_applicable' => $gstApplicable ? '1' : '0',
            'gst_mode' => $gstMode,
            'bill_discount' => trim((string) $request->input('bill_discount', '0')),
            'freight' => trim((string) $request->input('freight', '0')),
            'additional_charges' => trim((string) $request->input('additional_charges', '0')),
            'notes' => trim((string) $request->input('notes', '')),
            'status' => trim((string) $request->input('status', 'received')),
            'items' => $items,
        ];
    }

    /** @param array<string,mixed> $values @return array<int,string> */
    private function validate(\PDO $pdo, array $values): array
    {
        $errors = [];
        if ($this->validDate((string) $values['purchase_date']) === false) {
            $errors[] = 'Enter a valid purchase date.';
        }
        if (strlen((string) ($values['supplier_bill_no'] ?? '')) > 100) {
            $errors[] = 'Supplier bill number must be 100 characters or fewer.';
        }
        if ($values['items'] === []) {
            $errors[] = 'Add at least one item to the purchase.';
        }
        foreach (['bill_discount', 'freight', 'additional_charges'] as $field) {
            if (!is_numeric($values[$field]) || (float) $values[$field] < 0) {
                $errors[] = ucfirst(str_replace('_', ' ', $field)) . ' cannot be negative.';
            }
        }
        if (!in_array($values['status'], ['draft', 'received'], true)) {
            $errors[] = 'Invalid purchase status.';
        }
        foreach ($values['items'] as $index => $item) {
            $label = 'Item ' . ($index + 1);
            $name = trim((string) ($item['name'] ?? ''));
            $productId = (int) ($item['product_id'] ?? 0);
            if ($productId < 1 && $name === '') {
                $errors[] = $label . ': enter an item name.';
                continue;
            }
            if ($productId > 0) {
                $unitId = (int) ($item['unit_id'] ?? 0);
                $allowedUnits = array_column(UnitConversionService::productUnits($pdo, $productId), 'unit_id');
                if ($unitId > 0 && !in_array($unitId, array_map('intval', $allowedUnits), true)) {
                    $errors[] = $label . ': select a unit configured for this product.';
                }
            }
            if (!is_numeric($item['quantity']) || (float) $item['quantity'] <= 0) {
                $errors[] = $label . ': quantity must be greater than zero.';
                continue;
            }
            if (!is_numeric($item['unit_price']) || (float) $item['unit_price'] < 0) {
                $errors[] = $label . ': purchase price cannot be negative.';
                continue;
            }
            if (!is_numeric($item['discount_percent'])
                || (float) $item['discount_percent'] < 0
                || (float) $item['discount_percent'] > 100) {
                $errors[] = $label . ': discount must be between 0 and 100.';
                continue;
            }
            if ((string) ($item['expiry_date'] ?? '') !== '' && $this->validDate((string) $item['expiry_date']) === false) {
                $errors[] = $label . ': enter a valid expiry date.';
            }
        }
        return $errors;
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    private function renderForm(\PDO $pdo, array $values, array $errors): void
    {
        $isEdit = (int) ($values['id'] ?? 0) > 0;
        $this->view('purchases/form', $this->pageData($pdo, $isEdit ? 'Edit Purchase' : 'New Purchase', 'purchase-new', [
            'values' => $values,
            'errors' => $errors,
            'suppliers' => $this->supplierOptions($pdo),
            'shopStateCode' => strtoupper(trim((string) settings_get($pdo, 'shop_state_code', ''))),
            'shop' => $pdo->query('SELECT shop_name, gstin, phone FROM shop_settings WHERE id = 1')->fetch() ?: [],
            'gstEnabled' => settings_get($pdo, 'gst_enabled', '1') === '1',
            'roundOff' => settings_get($pdo, 'sale_round_off', '1') === '1',
            'billNumberPreview' => $isEdit
                ? (string) ($values['purchase_no'] ?? '')
                : Sale::nextNumberPreview($pdo, 'purchase', 'purchase_prefix', 'PUR'),
            'products' => Purchase::productOptions($pdo),
            'units' => $pdo->query('SELECT id, name, symbol, conversion_to_base FROM units WHERE status = 1 ORDER BY name')->fetchAll(),
            'quickItemSource' => 'purchase',
            'quickItemModalId' => 'purchaseQuickItemModal',
            'quickItemUrl' => url('purchases/quick-item'),
            'productSearchUrl' => url('purchases/product-search'),
            'quickItemCategories' => $pdo->query('SELECT id, name FROM categories WHERE status = 1 ORDER BY name')->fetchAll(),
            'quickItemBrands' => $pdo->query('SELECT id, name FROM brands WHERE status = 1 ORDER BY name')->fetchAll(),
            'canCreateProducts' => Auth::hasPermission($pdo, 'products.create'),
            'canEditProducts' => Auth::hasPermission($pdo, 'products.edit'),
            'canManageNegativeStock' => Auth::hasPermission($pdo, 'settings.edit'),
            'retailHikePercent' => ProductPricingService::hikePercent($pdo),
        ]));
    }

    /** @return array<int,array<string,mixed>> */
    private function activeAccounts(\PDO $pdo): array
    {
        return $pdo->query('SELECT id, name FROM cash_accounts WHERE is_active = 1 ORDER BY name')->fetchAll();
    }

    private function gstMode(\PDO $pdo, int $supplierId, string $placeOfSupply): string
    {
        $shopState = strtoupper(trim((string) settings_get($pdo, 'shop_state_code', '')));
        $supplierState = $placeOfSupply;
        if ($supplierId > 0) {
            $derived = $this->supplierStateCode($pdo, $supplierId);
            if ($derived !== '') {
                $supplierState = $derived;
            }
        }
        if ($shopState === '' || $supplierState === '') {
            return 'intra';
        }
        return $shopState === $supplierState ? 'intra' : 'inter';
    }

    /** @return array<int,array<string,mixed>> */
    private function supplierOptions(\PDO $pdo): array
    {
        $rows = $pdo->query('SELECT id, name, gstin, state_code FROM suppliers WHERE status = 1 ORDER BY name')->fetchAll();
        foreach ($rows as $index => $row) {
            $rows[$index]['state_code'] = $this->stateCodeFromSupplierRow($row);
        }
        return $rows;
    }

    private function supplierStateCode(\PDO $pdo, int $supplierId): string
    {
        if ($supplierId <= 0) {
            return '';
        }
        $stmt = $pdo->prepare('SELECT gstin, state_code FROM suppliers WHERE id = ? LIMIT 1');
        $stmt->execute([$supplierId]);
        $row = $stmt->fetch();
        return $row ? $this->stateCodeFromSupplierRow($row) : '';
    }

    /** @param array<string,mixed> $row */
    private function stateCodeFromSupplierRow(array $row): string
    {
        $fromGstin = GstinLookupService::stateCodeFromGstin((string) ($row['gstin'] ?? ''));
        if ($fromGstin !== '') {
            return $fromGstin;
        }
        return strtoupper(trim((string) ($row['state_code'] ?? '')));
    }

    private function validDate(string $value): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value));
        return checkdate($month, $day, $year);
    }

    /** @return array{0:array<string,mixed>,1:string} */
    private function handleSupplierBillUpload(): array
    {
        $empty = [
            'supplier_bill_path' => null,
            'supplier_bill_name' => null,
            'supplier_bill_mime' => null,
            'supplier_bill_size' => null,
        ];
        if (!isset($_FILES['supplier_bill']) || (int) ($_FILES['supplier_bill']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [$empty, ''];
        }
        $file = $_FILES['supplier_bill'];
        if ((int) ($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            return [$empty, 'Supplier bill upload failed.'];
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > 10 * 1024 * 1024) {
            return [$empty, 'Supplier bill must be between 1 byte and 10 MB.'];
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        $original = trim((string) ($file['name'] ?? 'supplier-bill'));
        $ext = strtolower((string) pathinfo($original, PATHINFO_EXTENSION));
        $allowed = [
            'pdf' => 'application/pdf',
            'csv' => 'text/csv',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ];
        if (!isset($allowed[$ext])) {
            return [$empty, 'Supplier bill must be a PDF, CSV, XLS, or XLSX file.'];
        }
        $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
        $mime = $finfo ? (string) finfo_file($finfo, $tmp) : (string) ($file['type'] ?? '');
        if ($finfo) {
            finfo_close($finfo);
        }
        $mime = strtolower(trim($mime));
        $okMimes = [$allowed[$ext], 'application/octet-stream', 'text/plain', 'application/zip', 'application/vnd.ms-office'];
        if ($mime !== '' && !in_array($mime, $okMimes, true)) {
            return [$empty, 'Supplier bill file type is not allowed.'];
        }
        $dir = dirname(__DIR__, 2) . '/storage/purchase_bills';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return [$empty, 'Could not create supplier bill storage directory.'];
        }
        $name = 'purchase_bill_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $dest = $dir . '/' . $name;
        if (!@move_uploaded_file($tmp, $dest)) {
            return [$empty, 'Supplier bill could not be saved.'];
        }
        return [[
            'supplier_bill_path' => 'storage/purchase_bills/' . $name,
            'supplier_bill_name' => substr($original, 0, 255),
            'supplier_bill_mime' => $allowed[$ext],
            'supplier_bill_size' => $size,
        ], ''];
    }

    private function deleteSupplierBillFile(string $path): void
    {
        $path = trim(str_replace(['\\', "\0"], ['/', ''], $path));
        if ($path === '' || !str_starts_with($path, 'storage/purchase_bills/')) {
            return;
        }
        $full = dirname(__DIR__, 2) . '/' . $path;
        if (is_file($full)) {
            @unlink($full);
        }
    }


    public function importForm(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.create');
        $this->view('purchases/import', $this->pageData($pdo, 'Import Supplier Bill', 'purchase-new', [
            'errors' => [],
        ]));
    }

    public function importPreview(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.create');
        $errors = [];
        $file = $_FILES['bill_file'] ?? null;
        if (!$file || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { $errors[] = 'Select a supplier bill file to upload.'; }
        $ext = strtolower((string) pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if ($errors === [] && !in_array($ext, ['pdf','csv','xls','xlsx'], true)) { $errors[] = 'Supported formats: PDF, CSV, XLS, XLSX.'; }
        $size = (int) ($file['size'] ?? 0);
        if ($errors === [] && ($size <= 0 || $size > 10 * 1024 * 1024)) { $errors[] = 'Supplier bill must be between 1 byte and 10 MB.'; }
        if ($errors !== []) { $this->view('purchases/import', $this->pageData($pdo, 'Import Supplier Bill', 'purchase-new', ['errors' => $errors])); return; }
        $dir = dirname(__DIR__, 2) . '/storage/purchase_bills/imports';
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        $stored = 'import_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $dest = $dir . '/' . $stored;
        if (!@move_uploaded_file((string) $file['tmp_name'], $dest)) { $this->view('purchases/import', $this->pageData($pdo, 'Import Supplier Bill', 'purchase-new', ['errors' => ['Could not store uploaded file.']])); return; }
        try { $parsed = PurchaseImportService::parse($dest, $ext); }
        catch (\Throwable $e) { @unlink($dest); $this->view('purchases/import', $this->pageData($pdo, 'Import Supplier Bill', 'purchase-new', ['errors' => ['Import failed: ' . $e->getMessage()]])); return; }
        $supplier = $this->matchSupplier($pdo, $parsed['supplier']);
        $items = $this->matchItems($pdo, $parsed['items']);
        $values = $this->emptyValues();
        $values['supplier_bill_no'] = substr((string) ($supplier['bill_no'] ?? ''), 0, 100);
        $values['supplier_id'] = (string) ($supplier['id'] ?? 0);
        $values['notes'] = trim((string) ($values['notes'] ?? '') . ' Imported from supplier bill: ' . (string) ($file['name'] ?? $stored));
        $values['items'] = $items !== [] ? $items : $values['items'];
        $import = ['token'=>bin2hex(random_bytes(16)),'file_path'=>'storage/purchase_bills/imports/'.$stored,'file_name'=>substr((string)($file['name'] ?? $stored),0,255),'file_mime'=>$this->mimeForExt($ext),'file_size'=>$size];
        $_SESSION['purchase_import_' . $import['token']] = $import;
        $this->view('purchases/import_preview', $this->pageData($pdo, 'Preview Imported Purchase', 'purchase-new', ['errors'=>[],'warnings'=>$parsed['warnings'],'supplier'=>$supplier,'supplierInput'=>$parsed['supplier'],'values'=>$values,'import'=>$import,'suppliers'=>$pdo->query('SELECT id, name, gstin, phone, state_code FROM suppliers WHERE status = 1 ORDER BY name')->fetchAll(),'products'=>Purchase::productOptions($pdo),'units'=>$pdo->query('SELECT id, name, symbol FROM units WHERE status = 1 ORDER BY name')->fetchAll(),'shop'=>$pdo->query('SELECT shop_name, gstin, phone FROM shop_settings WHERE id = 1')->fetch() ?: [],'gstEnabled'=>settings_get($pdo,'gst_enabled','1')==='1']));
    }

    public function importConfirm(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.create');
        $token = trim((string) $request->input('import_token', ''));
        $import = $_SESSION['purchase_import_' . $token] ?? null;
        if (!is_array($import)) { flash('Import session expired. Please upload the bill again.', 'error'); $this->redirect('purchases/import'); }
        $values = $this->postedValues($request, $pdo);
        $supplierInput = ['name'=>trim((string)$request->input('supplier_name','')),'phone'=>trim((string)$request->input('supplier_phone','')),'email'=>trim((string)$request->input('supplier_email','')),'address'=>trim((string)$request->input('supplier_address','')),'gstin'=>strtoupper(trim((string)$request->input('supplier_gstin',''))),'state'=>trim((string)$request->input('supplier_state','')),'state_code'=>strtoupper(trim((string)$request->input('supplier_state_code','')))];
        $createMissingSupplier = (string)$request->input('create_missing_supplier','1') === '1';
        $createMissingItems = (string)$request->input('create_missing_items','1') === '1';
        $errors = $this->validate($pdo, $values);
        $pdo->beginTransaction();
        try {
            $supplierId = (int) $values['supplier_id'];
            if ($supplierId < 1) {
                $matched = $this->matchSupplier($pdo, $supplierInput);
                if (!empty($matched['id'])) { $supplierId = (int)$matched['id']; }
                elseif ($createMissingSupplier && $supplierInput['name'] !== '') {
                    $supplierId = Supplier::create($pdo, $supplierInput + ['opening_balance'=>0,'status'=>1,'created_by'=>Auth::id()]);
                    AuditLog::log($pdo, Auth::id(), 'create', 'suppliers', (string)$supplierId, 'Supplier created from purchase import: '.$supplierInput['name']);
                } elseif ($supplierInput['name'] !== '' || $supplierInput['gstin'] !== '') {
                    $errors[] = 'Supplier not matched. Select existing supplier or allow creating missing supplier.';
                }
            }
            $values['supplier_id'] = $supplierId;
            foreach ($values['items'] as $i => &$item) {
                $pid = (int)($item['product_id'] ?? 0);
                $name = trim((string)($item['name'] ?? '')); $sku = trim((string)($item['sku'] ?? '')); $barcode = trim((string)($item['barcode'] ?? ''));
                if ($pid < 1) { $found = $this->findProduct($pdo,$name,$sku,$barcode); if ($found) { $pid = (int)$found['id']; $item['product_id']=(string)$pid; } }
                if ($pid < 1) {
                    if (!$createMissingItems || $name === '') { $errors[] = 'Item '.($i+1).': product not matched.'; continue; }
                    $baseUnitId = (int)($item['unit_id'] ?? 0) ?: (int)($pdo->query('SELECT id FROM units WHERE status=1 ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
                    $newPid = Product::create($pdo, ['name'=>$name,'sku'=>$sku,'barcode'=>$barcode,'category_id'=>0,'brand_id'=>0,'country_origin'=>'India','hsn_code'=>trim((string)($item['hsn_code']??'')),'gst_percent'=>(float)($item['gst_percent']??0),'item_type'=>'product','base_unit_id'=>$baseUnitId,'purchase_price'=>(float)($item['unit_price']??0),'retail_price'=>(float)($item['unit_price']??0),'wholesale_price'=>(float)($item['unit_price']??0),'mrp'=>0,'min_stock'=>0,'description'=>'Created from supplier bill import','image_path'=>null,'allow_negative_stock'=>1,'status'=>1,'created_by'=>Auth::id()]);
                    Product::syncUnits($pdo,$newPid,[['unit_id'=>$baseUnitId,'conversion_factor'=>1,'is_base'=>1,'purchase_price'=>(float)($item['unit_price']??0),'selling_price'=>(float)($item['unit_price']??0),'barcode'=>$barcode,'status'=>1]]);
                    AuditLog::log($pdo, Auth::id(), 'create', 'products', (string)$newPid, 'Product created from purchase import: '.$name);
                    $item['product_id'] = (string)$newPid;
                }
            }
            unset($item);
            if ($errors !== []) { throw new \RuntimeException(implode("\n", $errors)); }
            $filePath = (string)($import['file_path'] ?? ''); $full = dirname(__DIR__,2).'/'.ltrim($filePath,'/');
            $attachment = ['supplier_bill_path'=>null,'supplier_bill_name'=>null,'supplier_bill_mime'=>null,'supplier_bill_size'=>null];
            if ($filePath !== '' && is_file($full)) {
                $destDir = dirname(__DIR__,2).'/storage/purchase_bills'; if(!is_dir($destDir)){@mkdir($destDir,0775,true);}
                $ext=strtolower(pathinfo($full,PATHINFO_EXTENSION)); $finalName='purchase_bill_'.date('Ymd_His').'_'.bin2hex(random_bytes(6)).'.'.$ext; $finalPath=$destDir.'/'.$finalName;
                if(@copy($full,$finalPath)) { $attachment=['supplier_bill_path'=>'storage/purchase_bills/'.$finalName,'supplier_bill_name'=>(string)($import['file_name']??basename($finalPath)),'supplier_bill_mime'=>(string)($import['file_mime']??'application/octet-stream'),'supplier_bill_size'=>(int)($import['file_size']??filesize($finalPath))]; }
            }
            $id = Purchase::create($pdo, array_merge($values,$attachment), Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'purchases', (string)$id, 'Purchase created from supplier bill import');
            $pdo->commit(); unset($_SESSION['purchase_import_'.$token]);
            $this->sendPurchaseBillSafely($pdo, $id);
            flash('Purchase imported. Review totals, GST, and items before final use.');
            $this->redirect('purchases/'.$id);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $this->view('purchases/import_preview', $this->pageData($pdo, 'Preview Imported Purchase', 'purchase-new', ['errors'=>array_merge($errors,[$e->getMessage()]),'warnings'=>[],'supplier'=>$this->matchSupplier($pdo,$supplierInput),'supplierInput'=>$supplierInput,'values'=>$values,'import'=>$import,'suppliers'=>$pdo->query('SELECT id, name, gstin, phone, state_code FROM suppliers WHERE status = 1 ORDER BY name')->fetchAll(),'products'=>Purchase::productOptions($pdo),'units'=>$pdo->query('SELECT id, name, symbol FROM units WHERE status = 1 ORDER BY name')->fetchAll(),'shop'=>$pdo->query('SELECT shop_name, gstin, phone FROM shop_settings WHERE id = 1')->fetch() ?: [],'gstEnabled'=>settings_get($pdo,'gst_enabled','1')==='1']));
        }
    }

    private function sendPurchaseBillSafely(\PDO $pdo, int $purchaseId): void
    {
        try {
            $whatsapp = (new WhatsAppCloudService($pdo))->sendPurchaseBill($purchaseId, Auth::id());
            if (!empty($whatsapp['error'])) {
                AuditLog::log($pdo, Auth::id(), 'whatsapp_auto_failed', 'whatsapp', (string) $purchaseId,
                    'Automatic WhatsApp purchase bill failed: ' . mb_substr((string) $whatsapp['error'], 0, 500));
            }
        } catch (Throwable $exception) {
            AuditLog::log($pdo, Auth::id(), 'whatsapp_auto_failed', 'whatsapp', (string) $purchaseId,
                'Automatic WhatsApp purchase bill error: ' . mb_substr($exception->getMessage(), 0, 500));
        }
    }

    private function matchSupplier(\PDO $pdo, array $supplier): array
    {
        $gstin=strtoupper(trim((string)($supplier['gstin']??''))); $name=trim((string)($supplier['name']??'')); $phone=trim((string)($supplier['phone']??''));
        $row=null; if($gstin!==''){ $row=Supplier::findByGstin($pdo,$gstin); } if(!$row){ $row=Supplier::findByNameOrPhone($pdo,$name,$phone); }
        return $row ?: ['id'=>0,'name'=>$name,'gstin'=>$gstin,'phone'=>$phone,'state'=>(string)($supplier['state']??''),'state_code'=>(string)($supplier['state_code']??''),'address'=>(string)($supplier['address']??''),'email'=>(string)($supplier['email']??'')];
    }

    private function matchItems(\PDO $pdo, array $items): array
    {
        $rows=[]; foreach($items as $item){ $found=$this->findProduct($pdo,(string)($item['name']??''),(string)($item['sku']??''),(string)($item['barcode']??'')); $rows[]=['product_id'=>$found?(string)$found['id']:'','name'=>(string)($item['name']??''),'sku'=>(string)($item['sku']??''),'barcode'=>(string)($item['barcode']??''),'hsn_code'=>(string)($item['hsn_code']??''),'gst_percent'=>(string)($item['gst_percent']??'0'),'unit_id'=>$found?(string)$found['base_unit_id']:'','batch_no'=>(string)($item['batch_no']??''),'expiry_date'=>(string)($item['expiry_date']??''),'quantity'=>(string)($item['quantity']??'1'),'unit_price'=>(string)($item['unit_price']??'0'),'discount_percent'=>(string)($item['discount_percent']??'0'),'matched'=>$found?'1':'0']; } return $rows;
    }

    private function findProduct(\PDO $pdo, string $name, string $sku='', string $barcode=''): ?array
    {
        $sku=trim($sku); $barcode=trim($barcode); $name=trim($name);
        if($barcode!==''){ $row=Product::findByBarcode($pdo,$barcode,0); if($row){return $row;} }
        if($sku!==''){ $row=Product::findBySku($pdo,$sku,0); if($row){return $row;} }
        if($name!==''){ $stmt=$pdo->prepare('SELECT * FROM products WHERE LOWER(name)=LOWER(?) ORDER BY status DESC, id DESC LIMIT 1'); $stmt->execute([$name]); $row=$stmt->fetch(); if($row){return $row;} }
        return null;
    }

    private function mimeForExt(string $ext): string
    {
        return match(strtolower($ext)) {
            'pdf' => 'application/pdf',

            'csv' => 'text/csv',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            default => 'application/octet-stream',
        };
    }

    /** @param array<string,mixed> $values @return array<string,mixed> */
    private function resolveManualItems(\PDO $pdo, array $values): array
    {
        foreach ($values['items'] as $i => &$item) {
            $pid = (int) ($item['product_id'] ?? 0);
            $name = trim((string) ($item['name'] ?? ''));
            $sku = trim((string) ($item['sku'] ?? ''));
            $barcode = trim((string) ($item['barcode'] ?? ''));
            $hsn = trim((string) ($item['hsn_code'] ?? ''));
            $gst = (float) ($item['gst_percent'] ?? 0);
            $unitId = (int) ($item['unit_id'] ?? 0) ?: (int) ($pdo->query('SELECT id FROM units WHERE status=1 ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
            $price = (float) ($item['unit_price'] ?? 0);

            if ($pid < 1 && $name !== '') {
                $found = $this->findProduct($pdo, $name, $sku, $barcode);
                if ($found) { $pid = (int) $found['id']; }
            }

            if ($pid < 1 && $name !== '') {
                $newRetail = ProductPricingService::retail($price, $pdo);
                $newPid = Product::create($pdo, [
                    'name' => $name, 'sku' => $sku, 'barcode' => $barcode, 'category_id' => 0, 'brand_id' => 0,
                    'country_origin' => 'India', 'hsn_code' => $hsn, 'gst_percent' => $gst,
                    'item_type' => 'product', 'base_unit_id' => $unitId, 'purchase_price' => $price,
                    'retail_price' => $newRetail, 'wholesale_price' => $price, 'mrp' => $newRetail, 'min_stock' => 0,
                    'description' => 'Created from manual purchase entry', 'image_path' => null,
                    'allow_negative_stock' => 1, 'status' => 1,
                ], Auth::id());
                Product::syncUnits($pdo, $newPid, [[
                    'unit_id' => $unitId, 'conversion_factor' => 1, 'is_base' => 1,
                    'purchase_price' => $price, 'selling_price' => $newRetail, 'barcode' => $barcode, 'status' => 1,
                ]]);
                AuditLog::log($pdo, Auth::id(), 'create', 'products', (string) $newPid, 'Product created from manual purchase: ' . $name);
                $pid = $newPid;
            }

            if ($pid > 0) {
                $item['product_id'] = (string) $pid;
                // keep product master in sync with latest purchase price/gst/hsn where provided
                $prod = Product::find($pdo, $pid);
                if ($prod) {
                    $updates = [];
                    if ($hsn !== '' && trim((string)($prod['hsn_code'] ?? '')) === '') { $updates['hsn_code'] = $hsn; }
                    if ($gst >= 0 && (float)($prod['gst_percent'] ?? 0) != $gst) { $updates['gst_percent'] = $gst; }
                    if ($updates !== []) {
                        $stmt = $pdo->prepare('UPDATE products SET hsn_code = CASE WHEN ? <> \'\' THEN ? ELSE hsn_code END, gst_percent = ?, updated_at = NOW() WHERE id = ?');
                        $stmt->execute([$hsn, $hsn, $gst, $pid]);
                    }
                    // The GST-inclusive purchase price is applied by
                    // Purchase::applyStock() when the bill is received, so an
                    // edited retail price is not mistaken for an auto value.
                }
            }
        }
        unset($item);
        return $values;
    }    public function downloadAttachment(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.view');
        $id = (int) ($params['id'] ?? 0);
        $purchase = Purchase::find($pdo, $id);
        $path = trim((string) ($purchase['supplier_bill_path'] ?? ''));
        if (!$purchase || $path === '' || !str_starts_with($path, 'storage/purchase_bills/')) {
            http_response_code(404);
            echo 'Attachment not found.';
            return;
        }
        $full = dirname(__DIR__, 2) . '/' . $path;
        if (!is_file($full)) {
            http_response_code(404);
            echo 'Attachment not found.';
            return;
        }
        $name = trim((string) ($purchase['supplier_bill_name'] ?? basename($full)));
        $name = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name) ?: basename($full);
        $mime = (string) ($purchase['supplier_bill_mime'] ?? 'application/octet-stream');
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($full));
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $name) . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($full);
        exit;
    }
}