<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Product;
use App\Validators\Validator;
use PDOException;

final class CustomerController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'customers.view');
        $this->view('customers/index', $this->pageData($pdo, 'Customers', 'customers', [
            'rows' => Customer::all($pdo),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'customers.create');
        $this->renderForm($pdo, [
            'status' => 1,
            'whatsapp_opt_in' => 1,
            'customer_type' => 'retail',
            'credit_limit' => 0,
            'opening_balance' => 0,
            '_price_rows' => [],
        ], [], 'customers', false);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'customers.create');

        $values = $this->values($request);
        $values['_price_rows'] = $this->postedPriceRows($request);
        [$priceRows, $priceErrors] = $this->validatePriceRows($pdo, $values['_price_rows']);

        $errors = array_merge($this->validateParty($pdo, $values)->errors(), $priceErrors);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors, 'customers', false);
            return;
        }

        try {
            $values['created_by'] = Auth::id();
            $id = Customer::create($pdo, $values);
            Customer::syncPrices($pdo, $id, $priceRows);
            AuditLog::log($pdo, Auth::id(), 'create', 'customers', (string) $id, 'Customer created: ' . $values['name']);
            flash('Customer created successfully.');
            $this->redirect('customers');
        } catch (PDOException) {
            $this->renderForm($pdo, $values, ['Customer could not be saved. Check the negotiated price rows.'], 'customers', false);
        }
    }

    public function edit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'customers.edit');
        $id = (int) $params['id'];
        $customer = Customer::find($pdo, $id);
        if (!$customer) {
            $this->redirect('customers');
        }
        $customer['_price_rows'] = Customer::prices($pdo, $id);
        $this->renderForm($pdo, $customer, [], 'customers/' . $id . '/edit', true, $id);
    }

    public function update(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'customers.edit');
        $id = (int) $params['id'];
        $existing = Customer::find($pdo, $id);
        if (!$existing) {
            $this->redirect('customers');
        }

        $values = $this->values($request);
        $values['_price_rows'] = $this->postedPriceRows($request);
        [$priceRows, $priceErrors] = $this->validatePriceRows($pdo, $values['_price_rows']);

        $errors = array_merge($this->validateParty($pdo, $values, $id)->errors(), $priceErrors);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors, 'customers/' . $id . '/edit', true, $id);
            return;
        }

        $delta = (float) $values['opening_balance'] - (float) $existing['opening_balance'];
        try {
            Customer::update($pdo, $id, $values, $delta);
            Customer::syncPrices($pdo, $id, $priceRows);
            AuditLog::log($pdo, Auth::id(), 'update', 'customers', (string) $id, 'Customer updated: ' . $values['name']);
            flash('Customer and negotiated prices updated successfully.');
            $this->redirect('customers');
        } catch (PDOException) {
            $this->renderForm($pdo, $values, ['Customer could not be updated. Check the negotiated price rows.'], 'customers/' . $id . '/edit', true, $id);
        }
    }

    public function delete(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'customers.edit');
        $id = (int) $params['id'];
        $customer = Customer::find($pdo, $id);
        if (!$customer) {
            $this->redirect('customers');
        }
        Customer::archive($pdo, $id);
        AuditLog::log($pdo, Auth::id(), 'archive', 'customers', (string) $id, 'Customer archived: ' . $customer['name']);
        flash('Customer archived. Existing transactions remain intact.');
        $this->redirect('customers');
    }

    /** @return array<string,mixed> */
    private function values(Request $request): array
    {
        return [
            'name' => trim((string) $request->input('name', '')),
            'phone' => trim((string) $request->input('phone', '')),
            'whatsapp_opt_in' => (int) $request->input('whatsapp_opt_in', 1),
            'email' => trim((string) $request->input('email', '')),
            'address' => trim((string) $request->input('address', '')),
            'gstin' => trim((string) $request->input('gstin', '')),
            'state' => trim((string) $request->input('state', '')),
            'state_code' => strtoupper(trim((string) $request->input('state_code', ''))),
            'customer_type' => (string) $request->input('customer_type', 'retail'),
            'credit_limit' => trim((string) $request->input('credit_limit', '0')),
            'opening_balance' => trim((string) $request->input('opening_balance', '0')),
            'status' => (int) $request->input('status', 1),
        ];
    }

    private function validateParty(\PDO $pdo, array $values, int $excludeId = 0): Validator
    {
        $validator = (new Validator())
            ->required($values, 'name', 'Customer name')
            ->inArray((string) $values['customer_type'], ['retail', 'wholesale', 'both'], 'Customer type')
            ->email((string) $values['email'], 'Email')
            ->numeric((string) $values['credit_limit'], 'Credit limit')
            ->numeric((string) $values['opening_balance'], 'Opening balance')
            ->inArray((string) $values['status'], [0, 1], 'Status')
            ->gstin((string) $values['gstin'], 'GSTIN')
            ->regex((string) $values['phone'], '/^[0-9+\-\s]{7,20}$/', 'Phone', 'Phone number is invalid.');

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE phone = ? AND id <> ?');
        $stmt->execute([(string) $values['phone'], $excludeId]);
        if ((string) $values['phone'] !== '' && (int) $stmt->fetchColumn() > 0) {
            $validator->add('Phone number is already registered to another customer.');
        }
        return $validator;
    }

    /** @return array<int,array<string,mixed>> */
    private function postedPriceRows(Request $request): array
    {
        $raw = $request->input('prices', []);
        if (!is_array($raw)) {
            return [];
        }
        $rows = [];
        foreach ($raw as $row) {
            if (!is_array($row) || (int) ($row['product_id'] ?? 0) < 1) {
                continue;
            }
            $rows[] = [
                'product_id' => (int) $row['product_id'],
                'min_qty' => trim((string) ($row['min_qty'] ?? '0')),
                'price' => trim((string) ($row['price'] ?? '0')),
                'effective_from' => (string) ($row['effective_from'] ?? ''),
                'effective_to' => (string) ($row['effective_to'] ?? ''),
                'status' => (int) ($row['status'] ?? 1),
            ];
        }
        return $rows;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array{0:array<int,array<string,mixed>>,1:array<int,string>}
     */
    private function validatePriceRows(\PDO $pdo, array $rows): array
    {
        $clean = [];
        $errors = [];
        $seen = [];

        foreach ($rows as $index => $row) {
            $label = 'Price row ' . ($index + 1);
            $validator = (new Validator())
                ->numeric((string) $row['min_qty'], $label . ' minimum quantity')
                ->numeric((string) $row['price'], $label . ' price', 0.01)
                ->date((string) $row['effective_from'], $label . ' effective from')
                ->date((string) $row['effective_to'], $label . ' effective to', false)
                ->inArray((string) $row['status'], [0, 1], $label . ' status');

            $product = Product::find($pdo, (int) $row['product_id']);
            if (!$product) {
                $validator->add($label . ': selected product does not exist.');
            }
            if ((string) $row['effective_to'] !== '' && (string) $row['effective_from'] !== ''
                && (string) $row['effective_to'] < (string) $row['effective_from']) {
                $validator->add($label . ': effective to date cannot be before effective from date.');
            }

            $key = (int) $row['product_id'] . '|' . $row['effective_from'] . '|' . $row['min_qty'];
            if (isset($seen[$key])) {
                $validator->add($label . ': duplicate product, date and minimum quantity combination.');
            }
            $seen[$key] = true;

            $errors = array_merge($errors, $validator->errors());
            $clean[] = $row;
        }

        return [$clean, $errors];
    }

    private function renderForm(\PDO $pdo, array $values, array $errors, string $action, bool $isEdit, int $excludeId = 0): void
    {
        $stmt = $pdo->query('SELECT id, name, sku FROM products WHERE status = 1 ORDER BY name');
        $this->view('customers/form', $this->pageData($pdo, $isEdit ? 'Edit Customer' : 'New Customer', 'customers', [
            'row' => $values,
            'errors' => $errors,
            'products' => $stmt->fetchAll(),
            'priceRows' => $values['_price_rows'] ?? [],
            'formAction' => $action,
            'isEdit' => $isEdit,
            'excludeId' => $excludeId,
        ]));
    }
}
