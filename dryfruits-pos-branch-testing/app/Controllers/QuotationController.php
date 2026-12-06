<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Quotation;
use App\Models\Sale;
use Throwable;

final class QuotationController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'quotations.view');
        $this->view('quotations/index', $this->pageData($pdo, 'Quotations', 'quotations', [
            'rows' => Quotation::all($pdo),
            'canCreate' => Auth::hasPermission($pdo, 'quotations.create'),
            'canEdit' => Auth::hasPermission($pdo, 'quotations.edit'),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'quotations.create');
        $this->renderForm($pdo, $this->emptyValues(), []);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'quotations.create');

        $values = $this->postedValues($request);
        $errors = $this->validate($pdo, $values);

        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors);
            return;
        }

        try {
            $id = Quotation::create($pdo, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'quotations', (string) $id, 'Quotation created');
            flash('Quotation created successfully.');
            $this->redirect('quotations/' . $id);
        } catch (Throwable $exception) {
            $this->renderForm($pdo, $values, ['Quotation could not be saved: ' . $exception->getMessage()]);
        }
    }

    public function edit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'quotations.edit');
        $id = (int) ($params['id'] ?? 0);
        $quotation = Quotation::find($pdo, $id);
        if (!$quotation || !in_array($quotation['status'], ['draft', 'sent'], true)) {
            flash('This quotation can no longer be edited.', 'error');
            $this->redirect('quotations');
        }

        $items = [];
        foreach (Quotation::items($pdo, $id) as $item) {
            $items[] = [
                'product_id' => (string) $item['product_id'],
                'quantity' => (string) $item['quantity'],
                'unit_price' => (string) $item['unit_price'],
                'discount_percent' => (string) $item['discount_percent'],
            ];
        }
        $this->renderForm($pdo, [
            'id' => $id,
            'customer_id' => (string) ($quotation['customer_id'] ?? ''),
            'quotation_date' => (string) $quotation['quotation_date'],
            'expiry_date' => (string) ($quotation['expiry_date'] ?? ''),
            'notes' => (string) ($quotation['notes'] ?? ''),
            'bill_discount' => '0',
            'items' => $items !== [] ? $items : $this->emptyValues()['items'],
        ], []);
    }

    public function update(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'quotations.edit');
        $id = (int) ($params['id'] ?? 0);
        $quotation = Quotation::find($pdo, $id);
        if (!$quotation || !in_array($quotation['status'], ['draft', 'sent'], true)) {
            flash('This quotation can no longer be edited.', 'error');
            $this->redirect('quotations');
        }

        $values = $this->postedValues($request);
        $errors = $this->validate($pdo, $values);
        if ($errors !== []) {
            $values['id'] = $id;
            $this->renderForm($pdo, $values, $errors);
            return;
        }

        try {
            Quotation::update($pdo, $id, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'update', 'quotations', (string) $id, 'Quotation updated');
            flash('Quotation updated successfully.');
            $this->redirect('quotations/' . $id);
        } catch (Throwable $exception) {
            $values['id'] = $id;
            $this->renderForm($pdo, $values, ['Quotation could not be updated: ' . $exception->getMessage()]);
        }
    }

    public function show(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'quotations.view');
        $id = (int) ($params['id'] ?? 0);
        $quotation = Quotation::find($pdo, $id);
        if (!$quotation) {
            flash('Quotation not found.', 'error');
            $this->redirect('quotations');
        }
        $shop = $pdo->query('SELECT * FROM shop_settings WHERE id = 1')->fetch() ?: [];
        $this->view('quotations/show', $this->pageData($pdo, 'Quotation ' . $quotation['quotation_no'], 'quotations', [
            'quotation' => $quotation,
            'items' => Quotation::items($pdo, $id),
            'shop' => $shop,
            'canEdit' => Auth::hasPermission($pdo, 'quotations.edit') && in_array($quotation['status'], ['draft', 'sent'], true),
            'canCreateSale' => Auth::hasPermission($pdo, 'pos.create') && $quotation['status'] !== 'converted',
        ]));
    }

    public function print(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'quotations.view');
        $id = (int) ($params['id'] ?? 0);
        $quotation = Quotation::find($pdo, $id);
        if (!$quotation) {
            http_response_code(404);
            echo 'Quotation not found.';
            return;
        }
        $shop = $pdo->query('SELECT * FROM shop_settings WHERE id = 1')->fetch() ?: [];
        $this->view('quotations/print', [
            'quotation' => $quotation,
            'items' => Quotation::items($pdo, $id),
            'shop' => $shop,
        ], 'print');
    }

    public function setStatus(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'quotations.edit');
        $id = (int) ($params['id'] ?? 0);
        $status = trim((string) $request->input('status', ''));
        if (!in_array($status, ['sent', 'accepted', 'rejected', 'cancelled', 'draft'], true)) {
            flash('Invalid quotation status.', 'error');
            $this->redirect('quotations/' . $id);
        }
        Quotation::setStatus($pdo, $id, $status);
        AuditLog::log($pdo, Auth::id(), 'update', 'quotations', (string) $id, 'Status changed to ' . $status);
        flash('Quotation status updated.');
        $this->redirect('quotations/' . $id);
    }

    /** @return array<string,mixed> */
    private function emptyValues(): array
    {
        return [
            'id' => 0,
            'customer_id' => '',
            'quotation_date' => date('Y-m-d'),
            'expiry_date' => date('Y-m-d', strtotime('+7 days')),
            'notes' => '',
            'bill_discount' => '0',
            'items' => [
                ['product_id' => '', 'quantity' => '1', 'unit_price' => '0', 'discount_percent' => '0'],
            ],
        ];
    }

    /** @return array<string,mixed> */
    private function postedValues(Request $request): array
    {
        return [
            'customer_id' => (int) $request->input('customer_id', 0),
            'quotation_date' => trim((string) $request->input('quotation_date', date('Y-m-d'))),
            'expiry_date' => trim((string) $request->input('expiry_date', '')),
            'notes' => trim((string) $request->input('notes', '')),
            'bill_discount' => trim((string) $request->input('bill_discount', '0')),
            'items' => $this->postedRows($request),
        ];
    }

    /** @param array<string,mixed> $values @return array<int,string> */
    private function validate(\PDO $pdo, array $values): array
    {
        $errors = [];
        if ($this->validDate((string) $values['quotation_date']) === false) {
            $errors[] = 'Enter a valid quotation date.';
        }
        if ((string) $values['expiry_date'] !== '' && $this->validDate((string) $values['expiry_date']) === false) {
            $errors[] = 'Enter a valid expiry date.';
        }
        if (!is_numeric($values['bill_discount']) || (float) $values['bill_discount'] < 0) {
            $errors[] = 'Bill discount cannot be negative.';
        }
        if ($values['items'] === []) {
            $errors[] = 'Add at least one item to the quotation.';
        }

        $normalized = [];
        foreach ($values['items'] as $index => $row) {
            $label = 'Item ' . ($index + 1);
            if ((int) $row['product_id'] < 1) {
                $errors[] = $label . ': select a product.';
                continue;
            }
            if (!is_numeric($row['quantity']) || (float) $row['quantity'] <= 0) {
                $errors[] = $label . ': quantity must be greater than zero.';
                continue;
            }
            if (!is_numeric($row['unit_price']) || (float) $row['unit_price'] < 0) {
                $errors[] = $label . ': sale price cannot be negative.';
                continue;
            }
            if (!is_numeric($row['discount_percent']) || (float) $row['discount_percent'] < 0 || (float) $row['discount_percent'] > 100) {
                $errors[] = $label . ': discount must be between 0 and 100.';
                continue;
            }
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE id = ? AND status = 1');
            $stmt->execute([(int) $row['product_id']]);
            if ((int) $stmt->fetchColumn() === 0) {
                $errors[] = $label . ': selected product is unavailable.';
                continue;
            }
            $normalized[] = [
                'product_id' => (int) $row['product_id'],
                'quantity' => (float) $row['quantity'],
                'unit_price' => (float) $row['unit_price'],
                'discount_percent' => (float) $row['discount_percent'],
            ];
        }
        $values['items'] = $normalized;
        return $errors;
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    private function renderForm(\PDO $pdo, array $values, array $errors): void
    {
        $customers = $pdo->query('SELECT id, name, phone, customer_type FROM customers WHERE status = 1 ORDER BY name')->fetchAll();
        $this->view('quotations/form', $this->pageData($pdo, isset($values['id']) && $values['id'] > 0 ? 'Edit Quotation' : 'New Quotation', 'quotations', [
            'values' => $values,
            'errors' => $errors,
            'customers' => $customers,
            'products' => Sale::productOptions($pdo),
        ]));
    }

    /** @return array<int,array<string,string>> */
    private function postedRows(Request $request): array
    {
        $raw = $request->input('items', []);
        if (!is_array($raw)) {
            return [];
        }
        $rows = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rows[] = [
                'product_id' => trim((string) ($row['product_id'] ?? '')),
                'quantity' => trim((string) ($row['quantity'] ?? '')),
                'unit_price' => trim((string) ($row['unit_price'] ?? '')),
                'discount_percent' => trim((string) ($row['discount_percent'] ?? '')),
            ];
        }
        return $rows;
    }

    private function validDate(string $value): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }
        $parsed = date_create_from_format('Y-m-d', $value);
        return $parsed !== false && $parsed->format('Y-m-d') === $value;
    }
}
