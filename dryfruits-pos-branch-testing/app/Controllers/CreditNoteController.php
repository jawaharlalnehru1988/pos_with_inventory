<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\CreditNote;
use Throwable;

final class CreditNoteController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'credit_notes.view');
        $this->view('credit_notes/index', $this->pageData($pdo, 'Credit Notes', 'credit-notes', [
            'rows' => CreditNote::all($pdo),
            'canCreate' => Auth::hasPermission($pdo, 'credit_notes.create'),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'credit_notes.create');
        $this->renderForm($pdo, $this->emptyValues(), []);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'credit_notes.create');

        $values = [
            'customer_id' => (int) $request->input('customer_id', 0),
            'sale_id' => (int) $request->input('sale_id', 0),
            'note_date' => trim((string) $request->input('note_date', date('Y-m-d'))),
            'amount' => trim((string) $request->input('amount', '0')),
            'reason' => trim((string) $request->input('reason', '')),
            'status' => trim((string) $request->input('status', 'draft')),
            'items' => [],
        ];
        $raw = $request->input('items', []);
        if (is_array($raw)) {
            foreach ($raw as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $values['items'][] = [
                    'product_id' => (int) ($row['product_id'] ?? 0),
                    'description' => trim((string) ($row['description'] ?? '')),
                    'quantity' => trim((string) ($row['quantity'] ?? '0')),
                    'amount' => trim((string) ($row['amount'] ?? '0')),
                ];
            }
        }

        $errors = [];
        if ($values['customer_id'] < 1) {
            $errors[] = 'Select a customer.';
        }
        if (!$this->validDate((string) $values['note_date'])) {
            $errors[] = 'Enter a valid note date.';
        }
        if (!is_numeric($values['amount']) || (float) $values['amount'] < 0) {
            $errors[] = 'Amount cannot be negative.';
        }
        if (!in_array($values['status'], ['draft', 'issued'], true)) {
            $errors[] = 'Invalid credit note status.';
        }
        $hasItemAmount = false;
        foreach ($values['items'] as $item) {
            if ((float) $item['amount'] > 0) {
                $hasItemAmount = true;
            }
        }
        if ($values['items'] !== [] && !$hasItemAmount) {
            $errors[] = 'Enter an amount for at least one credit note line.';
        }
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors);
            return;
        }

        try {
            $id = CreditNote::create($pdo, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'credit_notes', (string) $id, 'Credit note created');
            flash('Credit note created successfully.');
            $this->redirect('credit-notes/' . $id);
        } catch (Throwable $exception) {
            $this->renderForm($pdo, $values, ['Credit note could not be saved: ' . $exception->getMessage()]);
        }
    }

    public function show(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'credit_notes.view');
        $id = (int) ($params['id'] ?? 0);
        $note = CreditNote::find($pdo, $id);
        if (!$note) {
            flash('Credit note not found.', 'error');
            $this->redirect('credit-notes');
        }
        $this->view('credit_notes/show', $this->pageData($pdo, 'Credit Note ' . $note['note_no'], 'credit-notes', [
            'note' => $note,
            'items' => CreditNote::items($pdo, $id),
            'canEdit' => Auth::hasPermission($pdo, 'credit_notes.create'),
        ]));
    }

    public function setStatus(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'credit_notes.create');
        $id = (int) ($params['id'] ?? 0);
        $status = trim((string) $request->input('status', ''));
        try {
            CreditNote::setStatus($pdo, $id, $status);
            AuditLog::log($pdo, Auth::id(), 'update', 'credit_notes', (string) $id, 'Status changed to ' . $status);
            flash('Credit note status updated.');
        } catch (Throwable $exception) {
            flash('Credit note status could not be changed: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('credit-notes/' . $id);
    }

    /** @return array<string,mixed> */
    private function emptyValues(): array
    {
        return [
            'customer_id' => '',
            'sale_id' => '',
            'note_date' => date('Y-m-d'),
            'amount' => '0',
            'reason' => '',
            'status' => 'draft',
            'items' => [[
                'product_id' => '',
                'description' => '',
                'quantity' => '0',
                'amount' => '0',
            ]],
        ];
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    private function renderForm(\PDO $pdo, array $values, array $errors): void
    {
        $this->view('credit_notes/form', $this->pageData($pdo, 'New Credit Note', 'credit-notes', [
            'values' => $values,
            'errors' => $errors,
            'customers' => $pdo->query('SELECT id, name, phone, balance FROM customers WHERE status = 1 ORDER BY name')->fetchAll(),
            'sales' => $pdo->query(
                "SELECT id, invoice_no, total FROM sales WHERE deleted_at IS NULL AND status IN ('completed','returned') ORDER BY id DESC LIMIT 200"
            )->fetchAll(),
            'products' => $pdo->query('SELECT id, name, sku FROM products WHERE status = 1 ORDER BY name')->fetchAll(),
        ]));
    }

    private function validDate(string $value): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        return $parsed !== false && $parsed->format('Y-m-d') === $value;
    }
}
