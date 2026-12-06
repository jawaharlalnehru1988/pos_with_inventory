<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\BestBefore;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Sale;
use App\Services\ProductPricingService;
use App\Services\ProductService;
use App\Services\UnitConversionService;
use App\Services\WhatsAppCloudService;
use RuntimeException;
use Throwable;

final class PosController extends Controller
{
    /** New POS sales accept only these payment methods; no reference number is needed. */
    private const POS_PAYMENT_METHODS = ['cash', 'upi', 'card'];
    private const EDIT_PAYMENT_METHODS = ['cash', 'upi', 'card', 'bank', 'credit'];

    public function form(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'pos.create');

        $route = $request->route();
        $saleType = str_contains($route, 'wholesale') ? 'wholesale'
            : (str_contains($route, 'retail') ? 'retail' : settings_get($pdo, 'default_sale_type', 'retail'));
        if (!in_array($saleType, ['retail', 'wholesale'], true)) {
            $saleType = 'retail';
        }
        $quotationId = (int) $request->input('quotation_id', 0);

        $values = [
            'sale_id' => 0,
            'quotation_id' => $quotationId,
            'sale_type' => $saleType,
            'gst_applicable' => '1',
            'customer_id' => 0,
            'customer_name' => '',
            'customer_phone' => '',
            'sale_date' => date('Y-m-d H:i:s'),
            'notes' => '',
            'bill_discount' => '0',
            'items' => [['product_id' => '', 'unit_id' => '', 'quantity' => '1', 'unit_price' => '0', 'discount_percent' => '0', 'gst_percent' => '0', 'price_inclusive' => '0']],
            'payments' => [['payment_method' => 'cash', 'account_id' => '1', 'amount' => '', 'reference_no' => '']],
            'hold' => false,
            'pay_later' => false,
        ];

        if ($quotationId > 0) {
            $values = $this->applyQuotation($pdo, $values, $quotationId);
        }

        $this->renderForm($pdo, $values, []);
    }

    public function resume(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'pos.create');
        $saleId = (int) ($params['id'] ?? 0);
        $sale = Sale::find($pdo, $saleId);
        if (!$sale || $sale['status'] !== 'held') {
            flash('That held bill is no longer available.', 'error');
            $this->redirect('hold-bills');
        }

        $this->renderForm($pdo, $this->existingSaleValues($pdo, $sale), [], 'Resume Held Bill');
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'pos.create');

        [$values, $errors] = $this->postedValues($request, $pdo);
        $hold = (bool) $values['hold'];
        $allowCredit = Auth::hasPermission($pdo, 'sales.credit');

        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors);
            return;
        }

        try {
            $customer = Customer::resolveForPos(
                $pdo,
                $values['customer_name'],
                $values['customer_phone'],
                $values['sale_type'],
                Auth::id(),
                $values['customer_id']
            );
            $values['customer_id'] = $customer['id'];
            $values['customer_name'] = $customer['name'];
            $values['customer_phone'] = $customer['phone'];
            $values['customer_state_code'] = $customer['state_code'];

            $saleId = Sale::createFromPos($pdo, $values, Auth::id(), $allowCredit);
            AuditLog::log(
                $pdo,
                Auth::id(),
                $hold ? 'hold' : 'create',
                'sales',
                (string) $saleId,
                ($hold ? 'Held' : 'Completed') . ' ' . $values['sale_type'] . ' bill'
            );
            if ($hold) {
                flash('Bill held successfully. Resume it from Hold Bills when ready.');
                $this->redirect('hold-bills');
            }

            // Deliver the completed bill through Meta's Cloud API. A messaging
            // problem must never undo or delay the saved sale.
            try {
                $whatsapp = (new WhatsAppCloudService($pdo))->sendSaleBill($saleId, Auth::id());
                if (!empty($whatsapp['error'])) {
                    AuditLog::log($pdo, Auth::id(), 'whatsapp_auto_failed', 'whatsapp', (string) $saleId,
                        'Automatic WhatsApp sale bill failed: ' . mb_substr((string) $whatsapp['error'], 0, 500));
                }
            } catch (Throwable $exception) {
                AuditLog::log($pdo, Auth::id(), 'whatsapp_auto_failed', 'whatsapp', (string) $saleId,
                    'Automatic WhatsApp sale bill error: ' . mb_substr($exception->getMessage(), 0, 500));
            }

            flash('Sale completed successfully.');
            $this->redirect('sales/' . $saleId);
        } catch (Throwable $exception) {
            $this->renderForm($pdo, $values, ['Bill could not be saved: ' . $exception->getMessage()]);
        }
    }

    public function deleteHold(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'pos.create');
        $saleId = (int) ($params['id'] ?? 0);
        $sale = Sale::find($pdo, $saleId);
        if ($sale && $sale['status'] === 'held') {
            Sale::deleteHeld($pdo, $saleId, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'delete', 'sales', (string) $saleId, 'Held bill discarded');
            flash('Held bill discarded.');
        } else {
            flash('That held bill is no longer available.', 'error');
        }
        $this->redirect('hold-bills');
    }

    /** Create a product from the POS screen without reloading the bill. */
    public function quickItemStore(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'pos.create');
        $productId = (int) $request->input('product_id', 0);
        $this->authorize($pdo, $productId > 0 ? 'products.edit' : 'products.create');

        $input = $_POST;
        $input['customer_id'] = (int) $request->input('customer_id', 0);
        $input['sale_type'] = (string) $request->input('sale_type', 'retail');
        $payload = ProductService::quickCreate(
            $pdo,
            $input,
            Auth::id() ?? 0,
            'sales',
            Auth::hasPermission($pdo, 'products.create'),
            Auth::hasPermission($pdo, 'products.edit'),
            Auth::hasPermission($pdo, 'settings.edit')
        );
        $this->jsonResponse($payload, ($payload['ok'] ?? false) ? 200 : 422);
    }

    public function productSearch(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'pos.create');
        $this->jsonResponse([
            'items' => ProductService::search(
                $pdo,
                (string) $request->input('q', ''),
                'sales',
                (int) $request->input('customer_id', 0),
                (string) $request->input('sale_type', 'retail')
            ),
        ]);
    }

    public function barcodeLookup(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'pos.create');
        $barcode = trim((string) $request->input('q', ''));
        $saleType = (string) $request->input('sale_type', 'retail');
        if (!in_array($saleType, ['retail', 'wholesale'], true)) {
            $saleType = 'retail';
        }

        header('Content-Type: application/json; charset=utf-8');
        if ($barcode === '') {
            http_response_code(400);
            echo json_encode(['item' => null, 'error' => 'Barcode is required.'], JSON_UNESCAPED_SLASHES);
            exit;
        }

        $item = Sale::findByBarcode($pdo, $barcode, $saleType);
        if (!$item) {
            http_response_code(404);
            echo json_encode(['item' => null, 'error' => 'No active product found for that barcode.'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        echo json_encode(['item' => $item], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function customerLookup(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'pos.create');
        $term = trim((string) $request->input('q', ''));
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['items' => Customer::search($pdo, $term)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** @param array<string,mixed> $values */
    private function applyQuotation(\PDO $pdo, array $values, int $quotationId): array
    {
        $stmt = $pdo->prepare('SELECT * FROM quotations WHERE id = ? LIMIT 1');
        $stmt->execute([$quotationId]);
        $quotation = $stmt->fetch();
        if (!$quotation) {
            return $values;
        }
        $customerId = (int) ($quotation['customer_id'] ?? 0);
        $values['customer_id'] = (string) ($quotation['customer_id'] ?? '');
        $values['customer_name'] = '';
        $values['customer_phone'] = '';
        if ($customerId > 0) {
            $customer = Customer::find($pdo, $customerId);
            $values['customer_name'] = (string) ($customer['name'] ?? '');
            $values['customer_phone'] = (string) ($customer['phone'] ?? '');
            $values['customer_state_code'] = (string) ($customer['state_code'] ?? '');
        }
        $values['notes'] = (string) ($quotation['notes'] ?? '');
        $values['sale_date'] = date('Y-m-d H:i:s');

        $stmt = $pdo->prepare('SELECT * FROM quotation_items WHERE quotation_id = ? ORDER BY id');
        $stmt->execute([$quotationId]);
        $items = [];
        foreach ($stmt->fetchAll() as $item) {
            $items[] = [
                'product_id' => (string) $item['product_id'],
                'unit_id' => '',
                'quantity' => (string) $item['quantity'],
                'unit_price' => (string) $item['unit_price'],
                'discount_percent' => (string) $item['discount_percent'],
                'gst_percent' => '0',
                'price_inclusive' => '0',
            ];
        }
        if ($items !== []) {
            $values['items'] = $items;
        }
        return $values;
    }

    /**
     * Shared validation for POS bills and sale-bill edits.
     *
     * @return array{0:array<string,mixed>,1:array<int,string>}
     */
    public function postedValues(Request $request, \PDO $pdo, bool $editing = false): array
    {
        $hold = !$editing && (int) $request->input('hold', 0) === 1;
        $payLater = !$hold && (int) $request->input('pay_later', 0) === 1;
        $allowedMethods = $editing ? self::EDIT_PAYMENT_METHODS : self::POS_PAYMENT_METHODS;
        $values = [
            'sale_id' => $editing ? 0 : (int) $request->input('sale_id', 0),
            'edit_sale_id' => 0,
            'quotation_id' => $editing ? 0 : (int) $request->input('quotation_id', 0),
            'sale_type' => trim((string) $request->input('sale_type', 'retail')),
            'gst_applicable' => trim((string) $request->input('gst_applicable', '1')) === '0' ? '0' : '1',
            'customer_id' => (int) $request->input('customer_id', 0),
            'customer_name' => trim((string) $request->input('customer_name', '')),
            'customer_phone' => trim((string) $request->input('customer_phone', '')),
            'sale_date' => trim((string) $request->input('sale_date', date('Y-m-d H:i:s'))),
            'notes' => trim((string) $request->input('notes', '')),
            'bill_discount' => trim((string) $request->input('bill_discount', '0')),
            'items' => $this->postedRows($request, 'items', ['product_id', 'unit_id', 'quantity', 'unit_price', 'discount_percent', 'gst_percent', 'price_inclusive']),
            'payments' => $payLater ? [] : $this->postedRows($request, 'payments', ['payment_method', 'account_id', 'amount', 'reference_no']),
            'hold' => $hold,
            'pay_later' => $payLater,
        ];

        $errors = [];
        if ($payLater && !Auth::hasPermission($pdo, 'sales.credit')) {
            $errors[] = 'You do not have permission to create pay-later sales.';
        }
        if ($payLater && (int) $values['customer_id'] < 1) {
            $errors[] = 'Select an existing customer for a pay-later bill.';
        }
        if (!in_array($values['sale_type'], ['retail', 'wholesale'], true)) {
            $errors[] = 'Select a valid sale type.';
        }
        if (strlen($values['customer_name']) > 150) {
            $errors[] = 'Customer name is too long.';
        }
        if (strlen($values['customer_phone']) > 30) {
            $errors[] = 'Mobile number is too long.';
        }
        $phoneDigits = preg_replace('/\D/', '', $values['customer_phone']) ?? '';
        if ($values['customer_phone'] !== '' && ($phoneDigits === '' || strlen($phoneDigits) < 7 || strlen($phoneDigits) > 15)) {
            $errors[] = 'Enter a valid mobile number.';
        }
        $saleDate = $this->normalizeDateTime($values['sale_date']);
        if ($saleDate === null) {
            $errors[] = 'Enter a valid sale date and time.';
        } else {
            $values['sale_date'] = $saleDate;
        }
        if (!is_numeric($values['bill_discount']) || (float) $values['bill_discount'] < 0) {
            $errors[] = 'Bill discount cannot be negative.';
        }
        if ($values['items'] === []) {
            $errors[] = 'Add at least one item to the bill.';
        }

        $methods = [];
        foreach (Sale::paymentMethods($pdo) as $method) {
            $methods[(string) $method['code']] = $method;
        }

        $items = [];
        foreach ($values['items'] as $index => $row) {
            $label = 'Item ' . ($index + 1);
            $itemProductId = (int) $row['product_id'];
            if ($itemProductId < 1) {
                $errors[] = $label . ': select a product.';
                continue;
            }
            $itemUnitId = (int) ($row['unit_id'] ?? 0);
            $allowedUnits = array_column(UnitConversionService::productUnits($pdo, $itemProductId), 'unit_id');
            if ($itemUnitId > 0 && !in_array($itemUnitId, array_map('intval', $allowedUnits), true)) {
                $errors[] = $label . ': select a unit configured for this product.';
            }
            if (!is_numeric($row['quantity']) || (float) $row['quantity'] <= 0) {
                $errors[] = $label . ': quantity must be greater than zero.';
            }
            if (!is_numeric($row['unit_price']) || (float) $row['unit_price'] < 0) {
                $errors[] = $label . ': sale price cannot be negative.';
            }
            if (!is_numeric($row['discount_percent']) || (float) $row['discount_percent'] < 0 || (float) $row['discount_percent'] > 100) {
                $errors[] = $label . ': discount must be between 0 and 100.';
            }
            $gstPercent = trim((string) ($row['gst_percent'] ?? ''));
            if ($gstPercent !== '' && (!is_numeric($gstPercent) || (float) $gstPercent < 0 || (float) $gstPercent > 100)) {
                $errors[] = $label . ': GST must be between 0 and 100.';
            }
            $priceInclusive = trim((string) ($row['price_inclusive'] ?? ''));
            if ($priceInclusive !== '' && !in_array($priceInclusive, ['0', '1'], true)) {
                $errors[] = $label . ': select a valid price mode.';
            }
            $items[] = [
                'product_id' => (int) $row['product_id'],
                'unit_id' => (int) $row['unit_id'],
                'quantity' => (float) $row['quantity'],
                'unit_price' => (float) $row['unit_price'],
                'discount_percent' => (float) $row['discount_percent'],
                'gst_percent' => $gstPercent,
                'price_inclusive' => $priceInclusive,
            ];
        }
        $values['items'] = $items;

        $payments = [];
        $paymentTotal = 0.0;
        foreach ($values['payments'] as $index => $row) {
            $method = (string) $row['payment_method'];
            if ($method === '' && (float) $row['amount'] === 0.0) {
                continue;
            }
            $label = 'Payment ' . ($index + 1);
            if (!in_array($method, $allowedMethods, true) || !isset($methods[$method])) {
                $errors[] = $label . ': ' . ($editing ? 'select a configured payment method' : 'select Cash, UPI or Card') . '.';
                continue;
            }
            if (!is_numeric($row['amount']) || (float) $row['amount'] < 0) {
                $errors[] = $label . ': amount cannot be negative.';
                continue;
            }
            $amount = round((float) $row['amount'], 2);
            $paymentTotal += $amount;
            $payments[] = [
                'payment_method' => $method,
                'account_id' => (int) $row['account_id'],
                'amount' => $amount,
                'reference_no' => $editing ? trim((string) ($row['reference_no'] ?? '')) : '',
            ];
        }
        $values['payments'] = $payments;
        $values['payment_total'] = round($paymentTotal, 2);

        if (!$hold && !$payLater && $payments === []) {
            $errors[] = 'Add at least one payment for a completed bill.';
        }
        if (!$hold && !$payLater && $paymentTotal <= 0) {
            $errors[] = 'Payment amount must be greater than zero.';
        }

        return [$values, $errors];
    }

    /**
     * Builds values for the POS form when resuming a held bill or editing a
     * completed bill. The caller decides which route and hidden id to use.
     *
     * @param array<string,mixed> $sale
     * @return array<string,mixed>
     */
    public function existingSaleValues(\PDO $pdo, array $sale, bool $editing = false): array
    {
        $saleId = (int) $sale['id'];
        $lineDiscountTotal = 0.0;
        $items = [];
        foreach (Sale::items($pdo, $saleId) as $item) {
            $rate = round((float) ($item['igst_rate'] ?? 0), 2);
            if ($rate <= 0) {
                $rate = round((float) ($item['cgst_rate'] ?? 0) + (float) ($item['sgst_rate'] ?? 0), 2);
            }
            $quantity = (float) $item['quantity'];
            $unitPrice = (float) $item['unit_price'];
            $discountPercent = (float) $item['discount_percent'];
            $lineDiscount = round($quantity * $unitPrice * $discountPercent / 100, 2);
            $lineDiscountTotal += $lineDiscount;
            $tax = (float) $item['cgst_amount'] + (float) $item['sgst_amount'] + (float) $item['igst_amount'];
            $net = round($quantity * $unitPrice - (float) $item['discount_amount'], 2);
            $inclusive = $rate > 0
                && strtolower((string) ($sale['gst_mode'] ?? '')) !== 'none'
                && abs($net - (float) ($item['taxable_value'] ?? $net)) > 0.01;
            $items[] = [
                'product_id' => (string) $item['product_id'],
                'unit_id' => (string) ($item['unit_id'] ?? ''),
                'quantity' => (string) $item['quantity'],
                'unit_price' => (string) $item['unit_price'],
                'discount_percent' => (string) $item['discount_percent'],
                'gst_percent' => (string) $rate,
                'price_inclusive' => $inclusive ? '1' : '0',
                'line_total' => round((float) $item['total'] + $tax, 2),
            ];
        }

        $payments = [];
        foreach (Sale::payments($pdo, $saleId) as $payment) {
            $payments[] = [
                'payment_method' => (string) $payment['payment_method'],
                'account_id' => (string) ($payment['account_id'] ?? ''),
                'amount' => (string) $payment['amount'],
                'reference_no' => (string) ($payment['reference_no'] ?? ''),
            ];
        }

        $customerId = (int) ($sale['customer_id'] ?? 0);
        $customerName = trim((string) ($sale['customer_name'] ?? ''));
        $customerPhone = trim((string) ($sale['customer_phone'] ?? ''));
        if ($customerName === '' && $customerPhone === '' && $customerId > 0) {
            $customer = Customer::find($pdo, $customerId);
            $customerName = (string) ($customer['name'] ?? '');
            $customerPhone = (string) ($customer['phone'] ?? '');
        }
        $billDiscount = max(0.0, round((float) ($sale['discount_amount'] ?? 0) - $lineDiscountTotal, 2));

        $values = [
            'sale_id' => $editing ? 0 : $saleId,
            'edit_sale_id' => $editing ? $saleId : 0,
            'invoice_no' => (string) $sale['invoice_no'],
            'quotation_id' => 0,
            'sale_type' => (string) $sale['sale_type'],
            'gst_applicable' => strtolower((string) ($sale['gst_mode'] ?? '')) === 'none' ? '0' : '1',
            'customer_id' => (string) ($sale['customer_id'] ?? ''),
            'customer_name' => $customerName,
            'customer_phone' => $customerPhone,
            'customer_state_code' => (string) ($sale['customer_state_code'] ?? ''),
            'sale_date' => (string) $sale['sale_date'],
            'notes' => (string) ($sale['notes'] ?? ''),
            'bill_discount' => (string) $billDiscount,
            'items' => $items !== [] ? $items : [['product_id' => '', 'unit_id' => '', 'quantity' => '1', 'unit_price' => '0', 'discount_percent' => '0', 'gst_percent' => '0', 'price_inclusive' => '0']],
            'payments' => $payments !== [] ? $payments : [['payment_method' => 'cash', 'account_id' => '1', 'amount' => '', 'reference_no' => '']],
            'hold' => false,
            'pay_later' => (string) ($sale['payment_status'] ?? '') === 'unpaid'
                && (float) ($sale['paid_amount'] ?? 0) <= 0.009
                && (float) ($sale['balance'] ?? 0) > 0
                && (int) ($sale['customer_id'] ?? 0) > 0,
        ];
        if ($editing) {
            $values['payment_total'] = round(array_sum(array_column($payments, 'amount')), 2);
        }
        return $values;
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    public function renderForm(\PDO $pdo, array $values, array $errors, string $title = 'New Sale'): void
    {
        $customers = $pdo->query('SELECT id, name, phone, customer_type, state_code, reward_points FROM customers WHERE status = 1 ORDER BY name')->fetchAll();
        $bestBeforeSettings = BestBefore::settings($pdo);
        $bestBeforeAlerts = BestBefore::byProduct(BestBefore::watch($pdo, $bestBeforeSettings));
        $saleType = (string) ($values['sale_type'] ?? 'retail');
        $this->view('pos/form', $this->pageData($pdo, $title, 'pos', [
            'values' => $values,
            'errors' => $errors,
            'shop' => $pdo->query('SELECT shop_name, gstin, phone FROM shop_settings WHERE id = 1')->fetch() ?: [],
            'billNumberPreview' => (string) ($values['invoice_no'] ?? '') !== ''
                ? (string) $values['invoice_no']
                : Sale::nextNumberPreview($pdo, 'sale', 'invoice_prefix', 'INV'),
            'customers' => $customers,
            'customerLookupUrl' => url('customers/lookup'),
            'barcodeLookupUrl' => url('pos/barcode-lookup'),
            'productSearchUrl' => url('pos/product-search'),
            'products' => Sale::productOptions($pdo),
            'units' => $pdo->query('SELECT id, name, symbol, conversion_to_base FROM units WHERE status = 1 ORDER BY name')->fetchAll(),
            'categoryOptions' => Category::activeOptions($pdo),
            'quickItemSource' => 'sales',
            'quickItemModalId' => 'posQuickItemModal',
            'quickItemUrl' => url('products/quick-item'),
            'quickItemCategories' => Category::activeOptions($pdo),
            'quickItemBrands' => $pdo->query('SELECT id, name FROM brands WHERE status = 1 ORDER BY name')->fetchAll(),
            'canCreateProducts' => Auth::hasPermission($pdo, 'products.create'),
            'canEditProducts' => Auth::hasPermission($pdo, 'products.edit'),
            'canManageNegativeStock' => Auth::hasPermission($pdo, 'settings.edit'),
            'retailHikePercent' => ProductPricingService::hikePercent($pdo),
            'canPayLater' => Auth::hasPermission($pdo, 'sales.credit'),
            'paymentMethods' => array_values(array_filter(
                Sale::paymentMethods($pdo),
                static fn (array $method): bool => in_array(
                    (string) $method['code'],
                    (int) ($values['edit_sale_id'] ?? 0) > 0 ? self::EDIT_PAYMENT_METHODS : self::POS_PAYMENT_METHODS,
                    true
                )
            )),
            'paymentTotal' => (float) ($values['payment_total'] ?? 0),
            'saleType' => $saleType,
            'gstEnabled' => settings_get($pdo, 'gst_enabled', '1') === '1',
            'gstInclusive' => settings_get($pdo, 'gst_inclusive_pricing', '0') === '1',
            'roundOff' => settings_get($pdo, 'sale_round_off', '1') === '1',
            'shopState' => strtoupper(trim(settings_get($pdo, 'shop_state_code', 'KA'))),
            'bestBeforeSettings' => $bestBeforeSettings,
            'bestBeforeAlerts' => $bestBeforeAlerts,
        ]));
    }

    /** @return array<int,array<string,string>> */
    private function postedRows(Request $request, string $key, array $fields): array
    {
        $raw = $request->input($key, []);
        if (!is_array($raw)) {
            return [];
        }
        $rows = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $clean = [];
            foreach ($fields as $field) {
                $clean[$field] = trim((string) ($row[$field] ?? ''));
            }
            $rows[] = $clean;
        }
        return $rows;
    }

    private function normalizeDateTime(string $value): ?string
    {
        $value = str_replace('T', ' ', trim($value));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            $value .= ' 00:00:00';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value) === 1) {
            $value .= ':00';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value) !== 1) {
            return null;
        }
        $parsed = date_create_from_format('Y-m-d H:i:s', $value);
        return $parsed && $parsed->format('Y-m-d H:i:s') === $value ? $value : null;
    }


}
