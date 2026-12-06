<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Ledger;
use App\Models\Supplier;
use App\Services\FinancialYearService;
use App\Validators\Validator;

final class PartyApiController extends ApiController
{
    public function customers(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'customers.view');
        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'customers' => Customer::all($pdo),
                'permissions' => [
                    'create' => Auth::hasPermission($pdo, 'customers.create'),
                    'edit' => Auth::hasPermission($pdo, 'customers.edit'),
                ],
            ],
        ]);
    }

    public function saveCustomer(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $id = (int) ($params['id'] ?? 0);
        $this->requireApiPermission($pdo, $id > 0 ? 'customers.edit' : 'customers.create');

        $body = $this->jsonBody();
        $type = in_array((string) ($body['customer_type'] ?? 'retail'), ['retail', 'wholesale', 'both'], true)
            ? (string) $body['customer_type']
            : 'retail';

        $data = [
            'name' => trim((string) ($body['name'] ?? '')),
            'phone' => trim((string) ($body['phone'] ?? '')),
            'email' => trim((string) ($body['email'] ?? '')),
            'address' => trim((string) ($body['address'] ?? '')),
            'gstin' => strtoupper(trim((string) ($body['gstin'] ?? ''))),
            'state' => trim((string) ($body['state'] ?? '')),
            'state_code' => strtoupper(trim((string) ($body['state_code'] ?? ''))),
            'customer_type' => $type,
            'credit_limit' => max(0.0, (float) ($body['credit_limit'] ?? 0)),
            'opening_balance' => (float) ($body['opening_balance'] ?? 0),
            'status' => isset($body['status']) ? ((int) $body['status'] ? 1 : 0) : 1,
            'whatsapp_opt_in' => isset($body['whatsapp_opt_in']) ? ((int) $body['whatsapp_opt_in'] ? 1 : 0) : 1,
            'created_by' => Auth::id(),
        ];

        $validator = (new Validator())->required($data, 'name', 'Customer name');
        if ($validator->errors() !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $validator->errors()[0]], 422);
        }

        if ($id > 0) {
            $existing = Customer::find($pdo, $id);
            if (!$existing) {
                $this->jsonResponse(['ok' => false, 'message' => 'Customer not found.'], 404);
            }
            $delta = $data['opening_balance'] - (float) ($existing['opening_balance'] ?? 0);
            Customer::update($pdo, $id, $data, $delta);
            AuditLog::log($pdo, Auth::id(), 'update', 'customers', (string) $id, 'Customer updated (React): ' . $data['name']);
            $this->jsonResponse(['ok' => true, 'message' => 'Customer updated.']);
        }

        $newId = Customer::create($pdo, $data);
        AuditLog::log($pdo, Auth::id(), 'create', 'customers', (string) $newId, 'Customer created (React): ' . $data['name']);
        $this->jsonResponse(['ok' => true, 'message' => 'Customer created.', 'id' => $newId], 201);
    }

    public function archiveCustomer(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'customers.edit');
        $id = (int) ($params['id'] ?? 0);
        Customer::archive($pdo, $id);
        AuditLog::log($pdo, Auth::id(), 'archive', 'customers', (string) $id, 'Customer archived (React)');
        $this->jsonResponse(['ok' => true, 'message' => 'Customer archived.']);
    }

    public function suppliers(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'suppliers.view');
        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'suppliers' => Supplier::all($pdo),
                'permissions' => [
                    'create' => Auth::hasPermission($pdo, 'suppliers.create'),
                    'edit' => Auth::hasPermission($pdo, 'suppliers.edit'),
                ],
            ],
        ]);
    }

    public function saveSupplier(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $id = (int) ($params['id'] ?? 0);
        $this->requireApiPermission($pdo, $id > 0 ? 'suppliers.edit' : 'suppliers.create');

        $body = $this->jsonBody();
        $data = [
            'name' => trim((string) ($body['name'] ?? '')),
            'phone' => trim((string) ($body['phone'] ?? '')),
            'email' => trim((string) ($body['email'] ?? '')),
            'address' => trim((string) ($body['address'] ?? '')),
            'gstin' => strtoupper(trim((string) ($body['gstin'] ?? ''))),
            'state' => trim((string) ($body['state'] ?? '')),
            'state_code' => strtoupper(trim((string) ($body['state_code'] ?? ''))),
            'city' => trim((string) ($body['city'] ?? '')),
            'pincode' => trim((string) ($body['pincode'] ?? '')),
            'opening_balance' => (float) ($body['opening_balance'] ?? 0),
            'status' => isset($body['status']) ? ((int) $body['status'] ? 1 : 0) : 1,
            'whatsapp_opt_in' => isset($body['whatsapp_opt_in']) ? ((int) $body['whatsapp_opt_in'] ? 1 : 0) : 1,
            'created_by' => Auth::id(),
        ];

        $validator = (new Validator())->required($data, 'name', 'Supplier name');
        if ($validator->errors() !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $validator->errors()[0]], 422);
        }

        if ($id > 0) {
            $existing = Supplier::find($pdo, $id);
            if (!$existing) {
                $this->jsonResponse(['ok' => false, 'message' => 'Supplier not found.'], 404);
            }
            $delta = $data['opening_balance'] - (float) ($existing['opening_balance'] ?? 0);
            Supplier::update($pdo, $id, $data, $delta);
            AuditLog::log($pdo, Auth::id(), 'update', 'suppliers', (string) $id, 'Supplier updated (React): ' . $data['name']);
            $this->jsonResponse(['ok' => true, 'message' => 'Supplier updated.']);
        }

        $newId = Supplier::create($pdo, $data);
        AuditLog::log($pdo, Auth::id(), 'create', 'suppliers', (string) $newId, 'Supplier created (React): ' . $data['name']);
        $this->jsonResponse(['ok' => true, 'message' => 'Supplier created.', 'id' => $newId], 201);
    }

    public function archiveSupplier(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'suppliers.edit');
        $id = (int) ($params['id'] ?? 0);
        Supplier::archive($pdo, $id);
        AuditLog::log($pdo, Auth::id(), 'archive', 'suppliers', (string) $id, 'Supplier archived (React)');
        $this->jsonResponse(['ok' => true, 'message' => 'Supplier archived.']);
    }

    public function customerLedger(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'reports.view');

        $customerId = (int) $request->input('customer_id', 0);
        $service = new FinancialYearService();
        $requestedYear = (int) $request->input('financial_year_id', 0);
        $financialYear = $requestedYear > 0 ? ($service->find($pdo, $requestedYear) ?: $service->current($pdo)) : $service->current($pdo);

        $from = trim((string) $request->input('from', ''));
        $to = trim((string) $request->input('to', ''));
        if ($from === '' && $to === '') {
            $from = (string) $financialYear['start_date'];
            $to = (string) $financialYear['end_date'];
        }

        $rows = Ledger::customerLedger($pdo, $customerId, $from, $to, (int) $financialYear['id']);

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => $rows,
                'customers' => Customer::all($pdo),
                'years' => $service->years($pdo),
                'customer_id' => $customerId,
                'financial_year_id' => (int) $financialYear['id'],
                'from' => $from,
                'to' => $to,
            ],
        ]);
    }

    public function supplierLedger(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'reports.view');

        $supplierId = (int) $request->input('supplier_id', 0);
        $service = new FinancialYearService();
        $requestedYear = (int) $request->input('financial_year_id', 0);
        $financialYear = $requestedYear > 0 ? ($service->find($pdo, $requestedYear) ?: $service->current($pdo)) : $service->current($pdo);

        $from = trim((string) $request->input('from', ''));
        $to = trim((string) $request->input('to', ''));
        if ($from === '' && $to === '') {
            $from = (string) $financialYear['start_date'];
            $to = (string) $financialYear['end_date'];
        }

        $rows = Ledger::supplierLedger($pdo, $supplierId, $from, $to, (int) $financialYear['id']);

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => $rows,
                'suppliers' => Supplier::all($pdo),
                'years' => $service->years($pdo),
                'supplier_id' => $supplierId,
                'financial_year_id' => (int) $financialYear['id'],
                'from' => $from,
                'to' => $to,
            ],
        ]);
    }
}
