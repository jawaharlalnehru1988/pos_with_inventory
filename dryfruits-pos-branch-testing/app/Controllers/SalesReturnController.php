<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Sale;
use App\Models\SalesReturn;
use Throwable;

final class SalesReturnController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'sales_returns.view');
        $this->view('sales_returns/index', $this->pageData($pdo, 'Sales Returns', 'sales-returns', [
            'rows' => SalesReturn::all($pdo),
            'canCreate' => Auth::hasPermission($pdo, 'sales_returns.create'),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'sales_returns.create');
        $this->renderForm($pdo, [
            'sale_id' => (int) $request->input('sale_id', 0),
            'return_date' => date('Y-m-d'),
            'reason' => '',
            'refund_amount' => '0',
            'items' => [],
        ], []);
    }

    public function items(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'sales_returns.create');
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
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['items' => $rows], JSON_UNESCAPED_SLASHES);
        exit;
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'sales_returns.create');

        $values = [
            'sale_id' => (int) $request->input('sale_id', 0),
            'return_date' => trim((string) $request->input('return_date', date('Y-m-d'))),
            'reason' => trim((string) $request->input('reason', '')),
            'refund_amount' => trim((string) $request->input('refund_amount', '0')),
            'items' => [],
        ];
        $raw = $request->input('items', []);
        if (is_array($raw)) {
            foreach ($raw as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $values['items'][] = [
                    'sale_item_id' => (int) ($row['sale_item_id'] ?? 0),
                    'quantity' => trim((string) ($row['quantity'] ?? '0')),
                ];
            }
        }

        $errors = [];
        if ($this->validDate((string) $values['return_date']) === false) {
            $errors[] = 'Enter a valid return date.';
        }
        if (!is_numeric($values['refund_amount']) || (float) $values['refund_amount'] < 0) {
            $errors[] = 'Refund amount cannot be negative.';
        }
        $sale = Sale::find($pdo, $values['sale_id']);
        if (!$sale || !in_array($sale['status'], ['completed', 'returned'], true)) {
            $errors[] = 'Select a completed sale.';
        }
        $hasQty = false;
        foreach ($values['items'] as $item) {
            if ((float) $item['quantity'] > 0) {
                $hasQty = true;
            }
        }
        if (!$hasQty) {
            $errors[] = 'Enter a return quantity for at least one item.';
        }
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors);
            return;
        }

        try {
            $id = SalesReturn::create($pdo, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'sales_returns', (string) $id, 'Sales return recorded');
            flash('Sales return recorded and stock restored.');
            $this->redirect('sales-returns/' . $id);
        } catch (Throwable $exception) {
            $this->renderForm($pdo, $values, ['Return could not be saved: ' . $exception->getMessage()]);
        }
    }

    public function show(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'sales_returns.view');
        $id = (int) ($params['id'] ?? 0);
        $return = SalesReturn::find($pdo, $id);
        if (!$return) {
            flash('Sales return not found.', 'error');
            $this->redirect('sales-returns');
        }
        $this->view('sales_returns/show', $this->pageData($pdo, 'Sales Return ' . $return['return_no'], 'sales-returns', [
            'return' => $return,
            'items' => SalesReturn::items($pdo, $id),
        ]));
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    private function renderForm(\PDO $pdo, array $values, array $errors): void
    {
        $sales = $pdo->query(
            "SELECT id, invoice_no, sale_date, customer_name, total
             FROM sales WHERE deleted_at IS NULL AND status IN ('completed','returned')
             ORDER BY sale_date DESC, id DESC LIMIT 200"
        )->fetchAll();
        $items = [];
        if ((int) $values['sale_id'] > 0) {
            $remaining = SalesReturn::remainingByItem($pdo, (int) $values['sale_id']);
            foreach (Sale::items($pdo, (int) $values['sale_id']) as $item) {
                $items[] = [
                    'sale_item_id' => (int) $item['id'],
                    'product_name' => (string) $item['product_name'],
                    'remaining' => $remaining[(int) $item['id']] ?? 0.0,
                    'unit_price' => (float) $item['unit_price'],
                ];
            }
        }

        $this->view('sales_returns/form', $this->pageData($pdo, 'New Sales Return', 'sales-returns', [
            'values' => $values,
            'errors' => $errors,
            'sales' => $sales,
            'items' => $items,
        ]));
    }

    private function validDate(string $value): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        return $parsed !== false && $parsed->format('Y-m-d') === $value;
    }
}
