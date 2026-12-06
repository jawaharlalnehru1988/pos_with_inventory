<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Unit;
use App\Validators\Validator;
use PDOException;

final class UnitController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'units.view');
        $this->view('units/index', $this->pageData($pdo, 'Units', 'units', [
            'rows' => Unit::all($pdo),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'units.create');
        $this->renderForm($pdo, [], [], 'units', false);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'units.create');
        $values = $this->values($request);

        $validator = (new Validator())
            ->required($values, 'name', 'Unit name')
            ->required($values, 'symbol', 'Symbol')
            ->numeric((string) $values['conversion_to_base'], 'Conversion to base unit', 0.000001)
            ->unique($pdo, 'units', 'name', (string) $values['name'], 'Unit name')
            ->unique($pdo, 'units', 'symbol', (string) $values['symbol'], 'Symbol')
            ->inArray((string) $values['status'], [0, 1], 'Status');

        if ($validator->hasErrors()) {
            $this->renderForm($pdo, $values, $validator->errors(), 'units', false);
            return;
        }

        try {
            $id = Unit::create($pdo, $values);
            AuditLog::log($pdo, Auth::id(), 'create', 'units', (string) $id, 'Unit created: ' . $values['name']);
            flash('Unit created successfully.');
            $this->redirect('units');
        } catch (PDOException) {
            $this->renderForm($pdo, $values, ['Unit could not be saved.'], 'units', false);
        }
    }

    public function edit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'units.edit');
        $row = Unit::find($pdo, (int) $params['id']);
        if (!$row) {
            $this->redirect('units');
        }
        $this->renderForm($pdo, $row, [], 'units/' . $params['id'] . '/edit', true);
    }

    public function update(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'units.edit');
        $id = (int) $params['id'];
        if (!Unit::find($pdo, $id)) {
            $this->redirect('units');
        }
        $values = $this->values($request);

        $validator = (new Validator())
            ->required($values, 'name', 'Unit name')
            ->required($values, 'symbol', 'Symbol')
            ->numeric((string) $values['conversion_to_base'], 'Conversion to base unit', 0.000001)
            ->unique($pdo, 'units', 'name', (string) $values['name'], 'Unit name', $id)
            ->unique($pdo, 'units', 'symbol', (string) $values['symbol'], 'Symbol', $id)
            ->inArray((string) $values['status'], [0, 1], 'Status');

        if ($validator->hasErrors()) {
            $this->renderForm($pdo, $values, $validator->errors(), 'units/' . $id . '/edit', true);
            return;
        }

        try {
            Unit::update($pdo, $id, $values);
            AuditLog::log($pdo, Auth::id(), 'update', 'units', (string) $id, 'Unit updated: ' . $values['name']);
            flash('Unit updated successfully.');
            $this->redirect('units');
        } catch (PDOException) {
            $this->renderForm($pdo, $values, ['Unit could not be updated.'], 'units/' . $id . '/edit', true);
        }
    }

    public function delete(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'units.delete');
        $id = (int) $params['id'];
        $row = Unit::find($pdo, $id);
        if (!$row) {
            $this->redirect('units');
        }
        if (Unit::usageCount($pdo, $id) > 0) {
            flash('This unit is used by products or product conversions and cannot be deleted. Set it to inactive instead.', 'error');
            $this->redirect('units');
        }
        try {
            Unit::delete($pdo, $id);
            AuditLog::log($pdo, Auth::id(), 'delete', 'units', (string) $id, 'Unit deleted: ' . $row['name']);
            flash('Unit deleted successfully.');
        } catch (PDOException) {
            flash('Unit could not be deleted.', 'error');
        }
        $this->redirect('units');
    }

    /** @return array<string,mixed> */
    private function values(Request $request): array
    {
        return [
            'name' => trim((string) $request->input('name', '')),
            'symbol' => trim((string) $request->input('symbol', '')),
            'conversion_to_base' => trim((string) $request->input('conversion_to_base', '1')),
            'description' => trim((string) $request->input('description', '')),
            'status' => (int) $request->input('status', 1),
        ];
    }

    private function renderForm(\PDO $pdo, array $values, array $errors, string $action, bool $isEdit): void
    {
        $this->view('units/form', $this->pageData($pdo, $isEdit ? 'Edit Unit' : 'New Unit', 'units', [
            'row' => $values,
            'errors' => $errors,
            'formAction' => $action,
            'isEdit' => $isEdit,
        ]));
    }
}
