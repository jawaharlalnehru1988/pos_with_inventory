<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Validators\Validator;
use PDOException;

final class BrandController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'brands.view');
        $this->view('brands/index', $this->pageData($pdo, 'Brands', 'brands', [
            'rows' => Brand::all($pdo),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'brands.create');
        $this->renderForm($pdo, [], [], 'brands', false);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'brands.create');
        $values = $this->values($request);

        $validator = (new Validator())
            ->required($values, 'name', 'Brand name')
            ->unique($pdo, 'brands', 'name', (string) $values['name'], 'Brand name')
            ->inArray((string) $values['status'], [0, 1], 'Status');

        if ($validator->hasErrors()) {
            $this->renderForm($pdo, $values, $validator->errors(), 'brands', false);
            return;
        }

        try {
            $values['created_by'] = Auth::id();
            $id = Brand::create($pdo, $values);
            AuditLog::log($pdo, Auth::id(), 'create', 'brands', (string) $id, 'Brand created: ' . $values['name']);
            flash('Brand created successfully.');
            $this->redirect('brands');
        } catch (PDOException) {
            $this->renderForm($pdo, $values, ['Brand could not be saved.'], 'brands', false);
        }
    }

    public function edit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'brands.edit');
        $row = Brand::find($pdo, (int) $params['id']);
        if (!$row) {
            $this->redirect('brands');
        }
        $this->renderForm($pdo, $row, [], 'brands/' . $params['id'] . '/edit', true);
    }

    public function update(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'brands.edit');
        $id = (int) $params['id'];
        if (!Brand::find($pdo, $id)) {
            $this->redirect('brands');
        }
        $values = $this->values($request);

        $validator = (new Validator())
            ->required($values, 'name', 'Brand name')
            ->unique($pdo, 'brands', 'name', (string) $values['name'], 'Brand name', $id)
            ->inArray((string) $values['status'], [0, 1], 'Status');

        if ($validator->hasErrors()) {
            $this->renderForm($pdo, $values, $validator->errors(), 'brands/' . $id . '/edit', true);
            return;
        }

        try {
            Brand::update($pdo, $id, $values);
            AuditLog::log($pdo, Auth::id(), 'update', 'brands', (string) $id, 'Brand updated: ' . $values['name']);
            flash('Brand updated successfully.');
            $this->redirect('brands');
        } catch (PDOException) {
            $this->renderForm($pdo, $values, ['Brand could not be updated.'], 'brands/' . $id . '/edit', true);
        }
    }

    public function delete(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'brands.delete');
        $id = (int) $params['id'];
        $row = Brand::find($pdo, $id);
        if (!$row) {
            $this->redirect('brands');
        }
        if (Brand::usageCount($pdo, $id) > 0) {
            flash('This brand is used by products and cannot be deleted. Set it to inactive instead.', 'error');
            $this->redirect('brands');
        }
        try {
            Brand::delete($pdo, $id);
            AuditLog::log($pdo, Auth::id(), 'delete', 'brands', (string) $id, 'Brand deleted: ' . $row['name']);
            flash('Brand deleted successfully.');
        } catch (PDOException) {
            flash('Brand could not be deleted.', 'error');
        }
        $this->redirect('brands');
    }

    /** @return array<string,mixed> */
    private function values(Request $request): array
    {
        return [
            'name' => trim((string) $request->input('name', '')),
            'description' => trim((string) $request->input('description', '')),
            'status' => (int) $request->input('status', 1),
        ];
    }

    private function renderForm(\PDO $pdo, array $values, array $errors, string $action, bool $isEdit): void
    {
        $this->view('brands/form', $this->pageData($pdo, $isEdit ? 'Edit Brand' : 'New Brand', 'brands', [
            'row' => $values,
            'errors' => $errors,
            'formAction' => $action,
            'isEdit' => $isEdit,
        ]));
    }
}
