<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use Throwable;

final class PurchaseOrderController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.view');
        $this->view('purchase_orders/index', $this->pageData($pdo, 'Purchase Orders', 'purchase-orders', [
            'rows' => PurchaseOrder::all($pdo),
            'canCreate' => Auth::hasPermission($pdo, 'purchases.create'),
            'canEdit' => Auth::hasPermission($pdo, 'purchases.edit'),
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

        $values = [
            'supplier_id' => (int) $request->input('supplier_id', 0),
            'order_date' => trim((string) $request->input('order_date', date('Y-m-d'))),
            'expected_date' => trim((string) $request->input('expected_date', '')),
            'notes' => trim((string) $request->input('notes', '')),
            'status' => trim((string) $request->input('status', 'draft')),
            'items' => [],
        ];
        $raw = $request->input('items', []);
        if (is_array($raw)) {
            foreach ($raw as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $productId = (int) ($row['product_id'] ?? 0);
                $row['product_name'] = $productId > 0 ? $this->productName($pdo, $productId) : '';
                $values['items'][] = $row;
            }
        }

        $errors = [];
        if (!$this->validDate((string) $values['order_date'])) {
            $errors[] = 'Enter a valid order date.';
        }
        if ((string) $values['expected_date'] !== '' && !$this->validDate((string) $values['expected_date'])) {
            $errors[] = 'Enter a valid expected date.';
        }
        if (!in_array($values['status'], ['draft', 'ordered'], true)) {
            $errors[] = 'Invalid order status.';
        }
        if ($values['items'] === []) {
            $errors[] = 'Add at least one item to the order.';
        }
        foreach ($values['items'] as $index => $item) {
            $label = 'Item ' . ($index + 1);
            if ((int) ($item['product_id'] ?? 0) < 1) {
                $errors[] = $label . ': select a product.';
                continue;
            }
            if ($item['product_name'] === '') {
                $errors[] = $label . ': selected product is unavailable.';
                continue;
            }
            if (!is_numeric($item['quantity'] ?? '') || (float) $item['quantity'] <= 0) {
                $errors[] = $label . ': quantity must be greater than zero.';
                continue;
            }
            if (!is_numeric($item['unit_price'] ?? '') || (float) $item['unit_price'] < 0) {
                $errors[] = $label . ': price cannot be negative.';
            }
        }
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors);
            return;
        }

        try {
            $id = PurchaseOrder::create($pdo, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'purchase_orders', (string) $id, 'Purchase order created');
            flash('Purchase order created successfully.');
            $this->redirect('purchase-orders/' . $id);
        } catch (Throwable $exception) {
            $this->renderForm($pdo, $values, ['Purchase order could not be saved: ' . $exception->getMessage()]);
        }
    }

    public function show(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.view');
        $id = (int) ($params['id'] ?? 0);
        $order = PurchaseOrder::find($pdo, $id);
        if (!$order) {
            flash('Purchase order not found.', 'error');
            $this->redirect('purchase-orders');
        }
        $this->view('purchase_orders/show', $this->pageData($pdo, 'Purchase Order ' . $order['order_no'], 'purchase-orders', [
            'order' => $order,
            'items' => PurchaseOrder::items($pdo, $id),
            'canEdit' => Auth::hasPermission($pdo, 'purchases.edit'),
        ]));
    }

    public function setStatus(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.edit');
        $id = (int) ($params['id'] ?? 0);
        $status = trim((string) $request->input('status', ''));
        try {
            PurchaseOrder::setStatus($pdo, $id, $status);
            AuditLog::log($pdo, Auth::id(), 'update', 'purchase_orders', (string) $id, 'Status changed to ' . $status);
            flash('Purchase order status updated.');
        } catch (Throwable $exception) {
            flash('Status could not be changed: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('purchase-orders/' . $id);
    }

    public function receiveForm(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.create');
        $id = (int) ($params['id'] ?? 0);
        $order = PurchaseOrder::find($pdo, $id);
        if (!$order || in_array($order['status'], ['received', 'cancelled'], true)) {
            flash('This purchase order cannot be received.', 'error');
            $this->redirect('purchase-orders/' . $id);
        }
        $this->view('purchase_orders/receive', $this->pageData($pdo, 'Receive ' . $order['order_no'], 'purchase-orders', [
            'order' => $order,
            'items' => PurchaseOrder::items($pdo, $id),
            'purchase_date' => date('Y-m-d'),
            'place_of_supply' => (string) settings_get($pdo, 'shop_state_code', ''),
        ]));
    }

    public function receiveStore(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'purchases.create');
        $id = (int) ($params['id'] ?? 0);
        try {
            $purchaseId = PurchaseOrder::receive($pdo, $id, $_POST, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'receive', 'purchase_orders', (string) $id, 'Purchase order received as purchase ' . $purchaseId);
            flash('Purchase order received. Stock has been updated.');
            $this->redirect('purchases/' . $purchaseId);
        } catch (Throwable $exception) {
            flash('Purchase order could not be received: ' . $exception->getMessage(), 'error');
            $this->redirect('purchase-orders/' . $id);
        }
    }

    /** @return array<string,mixed> */
    private function emptyValues(): array
    {
        return [
            'supplier_id' => '',
            'order_date' => date('Y-m-d'),
            'expected_date' => '',
            'notes' => '',
            'status' => 'draft',
            'items' => [[
                'product_id' => '',
                'unit_id' => '',
                'quantity' => '1',
                'unit_price' => '0',
            ]],
        ];
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    private function renderForm(\PDO $pdo, array $values, array $errors): void
    {
        $this->view('purchase_orders/form', $this->pageData($pdo, 'New Purchase Order', 'purchase-orders', [
            'values' => $values,
            'errors' => $errors,
            'suppliers' => $pdo->query('SELECT id, name FROM suppliers WHERE status = 1 ORDER BY name')->fetchAll(),
            'products' => Purchase::productOptions($pdo),
            'units' => $pdo->query('SELECT id, name, symbol FROM units WHERE status = 1 ORDER BY name')->fetchAll(),
        ]));
    }

    private function productName(\PDO $pdo, int $productId): string
    {
        $stmt = $pdo->prepare('SELECT name FROM products WHERE id = ? AND status = 1 LIMIT 1');
        $stmt->execute([$productId]);
        return (string) $stmt->fetchColumn();
    }

    private function validDate(string $value): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        return $parsed !== false && $parsed->format('Y-m-d') === $value;
    }
}
