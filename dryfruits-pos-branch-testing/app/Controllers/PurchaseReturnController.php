<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use Throwable;

final class PurchaseReturnController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'purchase_returns.view');
        $this->view('purchase_returns/index', $this->pageData($pdo, 'Purchase Returns', 'purchase-returns', [
            'rows' => PurchaseReturn::all($pdo),
            'canCreate' => Auth::hasPermission($pdo, 'purchase_returns.create'),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'purchase_returns.create');
        $this->renderForm($pdo, [
            'purchase_id' => (int) $request->input('purchase_id', 0),
            'return_date' => date('Y-m-d'),
            'reason' => '',
            'refund_amount' => '0',
            'items' => [],
        ], []);
    }

    public function items(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'purchase_returns.create');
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
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['items' => $rows], JSON_UNESCAPED_SLASHES);
        exit;
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'purchase_returns.create');

        $values = [
            'purchase_id' => (int) $request->input('purchase_id', 0),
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
                    'purchase_item_id' => (int) ($row['purchase_item_id'] ?? 0),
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
        $purchase = Purchase::find($pdo, $values['purchase_id']);
        if (!$purchase || $purchase['status'] !== 'received') {
            $errors[] = 'Select a received purchase.';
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
            $id = PurchaseReturn::create($pdo, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'purchase_returns', (string) $id, 'Purchase return recorded');
            flash('Purchase return recorded and stock updated.');
            $this->redirect('purchase-returns/' . $id);
        } catch (Throwable $exception) {
            $this->renderForm($pdo, $values, ['Return could not be saved: ' . $exception->getMessage()]);
        }
    }

    public function show(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'purchase_returns.view');
        $id = (int) ($params['id'] ?? 0);
        $return = PurchaseReturn::find($pdo, $id);
        if (!$return) {
            flash('Purchase return not found.', 'error');
            $this->redirect('purchase-returns');
        }
        $this->view('purchase_returns/show', $this->pageData($pdo, 'Purchase Return ' . $return['return_no'], 'purchase-returns', [
            'return' => $return,
            'items' => PurchaseReturn::items($pdo, $id),
        ]));
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    private function renderForm(\PDO $pdo, array $values, array $errors): void
    {
        $purchases = $pdo->query(
            "SELECT id, purchase_no, purchase_date FROM purchases WHERE deleted_at IS NULL AND status = 'received' ORDER BY purchase_date DESC, id DESC"
        )->fetchAll();
        $items = [];
        if ((int) $values['purchase_id'] > 0) {
            $remaining = PurchaseReturn::remainingByItem($pdo, (int) $values['purchase_id']);
            foreach (Purchase::items($pdo, (int) $values['purchase_id']) as $item) {
                $items[] = [
                    'purchase_item_id' => (int) $item['id'],
                    'product_name' => (string) $item['product_name'],
                    'batch_no' => (string) ($item['batch_no'] ?? ''),
                    'remaining' => $remaining[(int) $item['id']] ?? 0.0,
                    'unit_price' => (float) $item['unit_price'],
                ];
            }
        }

        $this->view('purchase_returns/form', $this->pageData($pdo, 'New Purchase Return', 'purchase-returns', [
            'values' => $values,
            'errors' => $errors,
            'purchases' => $purchases,
            'items' => $items,
        ]));
    }

    private function validDate(string $value): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        return $parsed !== false && $parsed->format('Y-m-d') === $value;
    }
}
