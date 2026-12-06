<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Supplier;
use App\Services\GstinLookupService;
use App\Validators\Validator;
use PDOException;

final class SupplierController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'suppliers.view');
        $this->view('suppliers/index', $this->pageData($pdo, 'Suppliers', 'suppliers', [
            'rows' => Supplier::all($pdo),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'suppliers.create');
        $this->renderForm($pdo, [
            'status' => 1,
            'whatsapp_opt_in' => 1,
            'opening_balance' => 0,
        ], [], 'suppliers', false);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'suppliers.create');
        $values = $this->values($request);
        $validator = $this->validateParty($pdo, $values);

        if ($validator->hasErrors()) {
            $this->renderForm($pdo, $values, $validator->errors(), 'suppliers', false);
            return;
        }

        try {
            $values['created_by'] = Auth::id();
            $id = Supplier::create($pdo, $values);
            AuditLog::log($pdo, Auth::id(), 'create', 'suppliers', (string) $id, 'Supplier created: ' . $values['name']);
            flash('Supplier created successfully.');
            $this->redirect('suppliers');
        } catch (PDOException) {
            $this->renderForm($pdo, $values, ['Supplier could not be saved.'], 'suppliers', false);
        }
    }

    public function edit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'suppliers.edit');
        $row = Supplier::find($pdo, (int) $params['id']);
        if (!$row) {
            $this->redirect('suppliers');
        }
        $this->renderForm($pdo, $row, [], 'suppliers/' . $params['id'] . '/edit', true);
    }

    public function update(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'suppliers.edit');
        $id = (int) $params['id'];
        $existing = Supplier::find($pdo, $id);
        if (!$existing) {
            $this->redirect('suppliers');
        }
        $values = $this->values($request);
        $validator = $this->validateParty($pdo, $values, $id);

        if ($validator->hasErrors()) {
            $this->renderForm($pdo, $values, $validator->errors(), 'suppliers/' . $id . '/edit', true);
            return;
        }

        $delta = (float) $values['opening_balance'] - (float) $existing['opening_balance'];
        try {
            Supplier::update($pdo, $id, $values, $delta);
            AuditLog::log($pdo, Auth::id(), 'update', 'suppliers', (string) $id, 'Supplier updated: ' . $values['name']);
            flash('Supplier updated successfully.');
            $this->redirect('suppliers');
        } catch (PDOException) {
            $this->renderForm($pdo, $values, ['Supplier could not be updated.'], 'suppliers/' . $id . '/edit', true);
        }
    }

    public function delete(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'suppliers.edit');
        $id = (int) $params['id'];
        $supplier = Supplier::find($pdo, $id);
        if (!$supplier) {
            $this->redirect('suppliers');
        }
        Supplier::archive($pdo, $id);
        AuditLog::log($pdo, Auth::id(), 'archive', 'suppliers', (string) $id, 'Supplier archived: ' . $supplier['name']);
        flash('Supplier archived. Existing transactions remain intact.');
        $this->redirect('suppliers');
    }

    public function gstinLookup(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        if (!Auth::hasPermission($pdo, 'suppliers.create') && !Auth::hasPermission($pdo, 'suppliers.edit')) {
            $this->jsonResponse(['ok' => false, 'error' => 'Supplier access is required for GSTIN lookup.'], 403);
            return;
        }

        $gstin = GstinLookupService::normalizeGstin((string) $request->input('gstin', ''));
        if (!GstinLookupService::isValidGstin($gstin)) {
            $this->jsonResponse(['ok' => false, 'error' => 'Enter a valid 15-character GSTIN.'], 422);
            return;
        }

        try {
            $data = (new GstinLookupService($pdo))->lookup($gstin);
            $this->jsonResponse(['ok' => true, 'data' => $data], 200);
        } catch (\Throwable $exception) {
            $this->jsonResponse(['ok' => false, 'error' => $exception->getMessage()], 422);
        }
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
            'city' => trim((string) $request->input('city', '')),
            'pincode' => trim((string) $request->input('pincode', '')),
            'opening_balance' => trim((string) $request->input('opening_balance', '0')),
            'status' => (int) $request->input('status', 1),
        ];
    }

    private function validateParty(\PDO $pdo, array $values, int $excludeId = 0): Validator
    {
        $validator = (new Validator())
            ->required($values, 'name', 'Supplier name')
            ->email((string) $values['email'], 'Email')
            ->numeric((string) $values['opening_balance'], 'Opening balance')
            ->inArray((string) $values['status'], [0, 1], 'Status')
            ->gstin((string) $values['gstin'], 'GSTIN')
            ->regex((string) $values['phone'], '/^[0-9+\-\s]{7,20}$/', 'Phone', 'Phone number is invalid.');

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM suppliers WHERE phone = ? AND id <> ?');
        $stmt->execute([(string) $values['phone'], $excludeId]);
        if ((string) $values['phone'] !== '' && (int) $stmt->fetchColumn() > 0) {
            $validator->add('Phone number is already registered to another supplier.');
        }
        return $validator;
    }

    private function renderForm(\PDO $pdo, array $values, array $errors, string $action, bool $isEdit): void
    {
        $this->view('suppliers/form', $this->pageData($pdo, $isEdit ? 'Edit Supplier' : 'New Supplier', 'suppliers', [
            'row' => $values,
            'errors' => $errors,
            'formAction' => $action,
            'isEdit' => $isEdit,
        ]));
    }
}
