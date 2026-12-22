<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\BestBefore;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Sale;
use App\Services\ProductPricingService;
use App\Services\ProductService;
use App\Services\WhatsAppCloudService;
use Throwable;

final class PosApiController extends ApiController
{
    private const POS_PAYMENT_METHODS = ['cash', 'upi', 'card'];

    public function init(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'pos.create');

        $saleType = (string) $request->input('sale_type', settings_get($pdo, 'default_sale_type', 'retail'));
        if (!in_array($saleType, ['retail', 'wholesale'], true)) {
            $saleType = 'retail';
        }

        $customers = $pdo->query('SELECT id, name, phone, customer_type, state_code, reward_points FROM customers WHERE status = 1 ORDER BY name')->fetchAll();
        $paymentMethods = array_values(array_filter(
            Sale::paymentMethods($pdo),
            static fn (array $m): bool => in_array((string) $m['code'], self::POS_PAYMENT_METHODS, true)
        ));
        $bestBeforeSettings = BestBefore::settings($pdo);
        $bestBeforeAlerts = BestBefore::byProduct(BestBefore::watch($pdo, $bestBeforeSettings));

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'bill_number_preview' => Sale::nextNumberPreview($pdo, 'sale', 'invoice_prefix', 'INV'),
                'sale_type' => $saleType,
                'shop' => $pdo->query('SELECT shop_name, gstin, phone, address FROM shop_settings WHERE id = 1')->fetch() ?: [],
                'shop_state' => strtoupper(trim(settings_get($pdo, 'shop_state_code', 'KA'))),
                'gst_enabled' => settings_get($pdo, 'gst_enabled', '1') === '1',
                'gst_inclusive' => settings_get($pdo, 'gst_inclusive_pricing', '0') === '1',
                'round_off' => settings_get($pdo, 'sale_round_off', '1') === '1',
                'retail_hike_percent' => ProductPricingService::hikePercent($pdo),
                'can_pay_later' => Auth::hasPermission($pdo, 'sales.credit'),
                'customers' => $customers,
                'products' => Sale::productOptions($pdo),
                'units' => $pdo->query('SELECT id, name, symbol, conversion_to_base FROM units WHERE status = 1 ORDER BY name')->fetchAll(),
                'categories' => Category::activeOptions($pdo),
                'payment_methods' => $paymentMethods,
                'best_before_alerts' => $bestBeforeAlerts,
            ],
        ]);
    }

    public function search(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'pos.create');
        $this->jsonResponse([
            'ok' => true,
            'items' => ProductService::search(
                $pdo,
                (string) $request->input('q', ''),
                'sales',
                (int) $request->input('customer_id', 0),
                (string) $request->input('sale_type', 'retail')
            ),
        ]);
    }

    public function barcode(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'pos.create');

        $barcode = trim((string) $request->input('q', ''));
        $saleType = (string) $request->input('sale_type', 'retail');
        if (!in_array($saleType, ['retail', 'wholesale'], true)) {
            $saleType = 'retail';
        }
        if ($barcode === '') {
            $this->jsonResponse(['ok' => false, 'item' => null, 'message' => 'Barcode is required.'], 400);
        }

        $item = Sale::findByBarcode($pdo, $barcode, $saleType);
        if (!$item) {
            $this->jsonResponse(['ok' => false, 'item' => null, 'message' => 'No active product found for that barcode.'], 404);
        }

        $this->jsonResponse(['ok' => true, 'item' => $item]);
    }

    public function customers(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'pos.create');
        $this->jsonResponse([
            'ok' => true,
            'items' => Customer::search($pdo, trim((string) $request->input('q', ''))),
        ]);
    }

    public function store(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $body = $this->jsonBody();
        $editSaleId = max(0, (int) ($body['edit_sale_id'] ?? 0));
        $this->requireApiPermission($pdo, $editSaleId > 0 ? 'sales.edit' : 'pos.create');

        $existingSale = null;
        if ($editSaleId > 0) {
            $existingSale = Sale::find($pdo, $editSaleId);
            if (!$existingSale || (string) ($existingSale['status'] ?? '') !== 'completed') {
                $this->jsonResponse(['ok' => false, 'message' => 'Only completed sales can be edited.'], 422);
            }
            $returnStmt = $pdo->prepare("SELECT COUNT(*) FROM sales_returns WHERE sale_id = ? AND status <> 'cancelled'");
            $returnStmt->execute([$editSaleId]);
            if ((int) $returnStmt->fetchColumn() > 0) {
                $this->jsonResponse(['ok' => false, 'message' => 'A sale with returns cannot be edited.'], 422);
            }
        }

        $hold = $editSaleId > 0 ? false : !empty($body['hold']);
        $payLater = !$hold && !empty($body['pay_later']);
        $allowCredit = Auth::hasPermission($pdo, 'sales.credit');

        $errors = [];
        if ($payLater && !$allowCredit) {
            $errors[] = 'You do not have permission to create pay-later sales.';
        }
        $customerId = (int) ($body['customer_id'] ?? 0);
        if ($payLater && $customerId < 1) {
            $errors[] = 'Select an existing customer for a pay-later bill.';
        }

        $saleType = in_array((string) ($body['sale_type'] ?? 'retail'), ['retail', 'wholesale'], true)
            ? (string) $body['sale_type']
            : 'retail';

        $rawItems = is_array($body['items'] ?? null) ? $body['items'] : [];
        $items = [];
        foreach ($rawItems as $index => $row) {
            if (!is_array($row)) {
                continue;
            }
            $pid = (int) ($row['product_id'] ?? 0);
            if ($pid < 1) {
                continue;
            }
            $qty = (float) ($row['quantity'] ?? 0);
            $price = (float) ($row['unit_price'] ?? 0);
            $disc = (float) ($row['discount_percent'] ?? 0);
            if ($qty <= 0) {
                $errors[] = 'Item ' . ($index + 1) . ': quantity must be greater than zero.';
            }
            if ($price < 0) {
                $errors[] = 'Item ' . ($index + 1) . ': price cannot be negative.';
            }
            $items[] = [
                'product_id' => $pid,
                'unit_id' => (int) ($row['unit_id'] ?? 0),
                'quantity' => $qty,
                'unit_price' => $price,
                'discount_percent' => max(0.0, min(100.0, $disc)),
                'gst_percent' => (string) ($row['gst_percent'] ?? '0'),
                'price_inclusive' => !empty($row['price_inclusive']) ? '1' : '0',
            ];
        }
        if ($items === []) {
            $errors[] = 'Add at least one item to the bill.';
        }

        $rawPayments = $payLater ? [] : (is_array($body['payments'] ?? null) ? $body['payments'] : []);
        $payments = [];
        $paymentTotal = 0.0;
        foreach ($rawPayments as $index => $row) {
            if (!is_array($row)) {
                continue;
            }
            $method = trim((string) ($row['payment_method'] ?? ''));
            $amount = round((float) ($row['amount'] ?? 0), 2);
            if ($method === '' && $amount === 0.0) {
                continue;
            }
            if (!in_array($method, self::POS_PAYMENT_METHODS, true)) {
                $errors[] = 'Payment ' . ($index + 1) . ': select Cash, UPI or Card.';
                continue;
            }
            if ($amount < 0) {
                $errors[] = 'Payment ' . ($index + 1) . ': amount cannot be negative.';
                continue;
            }
            $paymentTotal += $amount;
            $payments[] = [
                'payment_method' => $method,
                'account_id' => (int) ($row['account_id'] ?? 1),
                'amount' => $amount,
                'reference_no' => '',
            ];
        }
        if (!$hold && !$payLater && $paymentTotal <= 0) {
            $errors[] = 'Payment amount must be greater than zero.';
        }

        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        $values = [
            'sale_id' => (int) ($body['sale_id'] ?? 0),
            'edit_sale_id' => $editSaleId,
            'invoice_no' => $existingSale ? (string) ($existingSale['invoice_no'] ?? '') : '',
            'quotation_id' => (int) ($body['quotation_id'] ?? 0),
            'sale_type' => $saleType,
            'gst_applicable' => isset($body['gst_applicable']) && (string) $body['gst_applicable'] === '0' ? '0' : '1',
            'customer_id' => $customerId,
            'customer_name' => trim((string) ($body['customer_name'] ?? '')),
            'customer_phone' => trim((string) ($body['customer_phone'] ?? '')),
            'sale_date' => trim((string) ($body['sale_date'] ?? date('Y-m-d H:i:s'))),
            'notes' => trim((string) ($body['notes'] ?? '')),
            'bill_discount' => (string) round(max(0.0, (float) ($body['bill_discount'] ?? 0)), 2),
            'items' => $items,
            'payments' => $payments,
            'payment_total' => round($paymentTotal, 2),
            'hold' => $hold,
            'pay_later' => $payLater,
        ];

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
                $editSaleId > 0 ? 'update' : ($hold ? 'hold' : 'create'),
                'sales',
                (string) $saleId,
                ($editSaleId > 0 ? 'Updated' : ($hold ? 'Held' : 'Completed')) . ' ' . $values['sale_type'] . ' bill (React)'
            );

            if (!$hold && $editSaleId === 0) {
                try {
                    (new WhatsAppCloudService($pdo))->sendSaleBill($saleId, Auth::id());
                } catch (Throwable) {
                    // Never fail a completed sale on messaging error.
                }
            }

            $saved = Sale::find($pdo, $saleId);
            $this->jsonResponse([
                'ok' => true,
                'message' => $editSaleId > 0
                    ? 'Sale bill updated successfully.'
                    : ($hold ? 'Bill held successfully.' : 'Sale completed successfully.'),
                'data' => [
                    'sale_id' => $saleId,
                    'invoice_no' => (string) ($saved['invoice_no'] ?? ''),
                    'customer_name' => (string) ($saved['customer_name'] ?? 'Cash Sales'),
                    'customer_phone' => (string) ($saved['customer_phone'] ?? ''),
                    'grand_total' => (float) ($saved['total'] ?? 0),
                    'hold' => $hold,
                    'edited' => $editSaleId > 0,
                    'print_url' => url('sales/' . $saleId . '/print'),
                    'detail_url' => url('sales/' . $saleId),
                ],
            ], $editSaleId > 0 ? 200 : 201);
        } catch (Throwable $e) {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Bill could not be saved: ' . $e->getMessage(),
            ], 422);
        }
    }
}
