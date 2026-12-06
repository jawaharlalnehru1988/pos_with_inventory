<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Category;
use App\Validators\Validator;
use PDOException;

final class CategoryController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'categories.view');
        $this->view('categories/index', $this->pageData($pdo, 'Categories', 'categories', [
            'rows' => Category::all($pdo),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'categories.create');
        $this->view('categories/form', $this->pageData($pdo, 'New Category', 'categories', [
            'row' => [],
            'categories' => Category::all($pdo),
            'errors' => [],
            'formAction' => 'categories',
            'isEdit' => false,
        ]));
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'categories.create');

        $values = $this->values($request);
        $validator = (new Validator())
            ->required($values, 'name', 'Category name')
            ->unique($pdo, 'categories', 'name', (string) $values['name'], 'Category name')
            ->numeric((string) $values['label_discount_percent'], 'Category label discount')
            ->inArray((string) $values['status'], [0, 1], 'Status');

        if ((float) $values['label_discount_percent'] > 100) {
            $validator->add('Category label discount cannot exceed 100 percent.');
        }
        if ((int) $values['parent_id'] > 0 && !Category::find($pdo, (int) $values['parent_id'])) {
            $validator->add('Selected parent category does not exist.');
        }

        if ($validator->hasErrors()) {
            $this->renderForm($pdo, $values, $validator->errors(), 'categories', false);
            return;
        }

        try {
            $values['created_by'] = Auth::id();
            $id = Category::create($pdo, $values);
            AuditLog::log($pdo, Auth::id(), 'create', 'categories', (string) $id, 'Category created: ' . $values['name']);
            flash('Category created successfully.');
            $this->redirect('categories');
        } catch (PDOException) {
            $this->renderForm($pdo, $values, ['Category could not be saved. Check the name and parent.'], 'categories', false);
        }
    }

    public function edit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'categories.edit');
        $row = Category::find($pdo, (int) $params['id']);
        if (!$row) {
            $this->redirect('categories');
        }
        $this->renderForm($pdo, $row, [], 'categories/' . $params['id'] . '/edit', true, (int) $row['id']);
    }

    public function update(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'categories.edit');
        $id = (int) $params['id'];
        if (!Category::find($pdo, $id)) {
            $this->redirect('categories');
        }

        $values = $this->values($request);
        $validator = (new Validator())
            ->required($values, 'name', 'Category name')
            ->unique($pdo, 'categories', 'name', (string) $values['name'], 'Category name', $id)
            ->numeric((string) $values['label_discount_percent'], 'Category label discount')
            ->inArray((string) $values['status'], [0, 1], 'Status');

        if ((float) $values['label_discount_percent'] > 100) {
            $validator->add('Category label discount cannot exceed 100 percent.');
        }
        if ((int) $values['parent_id'] === $id) {
            $validator->add('A category cannot be its own parent.');
        }
        if ((int) $values['parent_id'] > 0 && !Category::find($pdo, (int) $values['parent_id'])) {
            $validator->add('Selected parent category does not exist.');
        }

        if ($validator->hasErrors()) {
            $this->renderForm($pdo, $values, $validator->errors(), 'categories/' . $id . '/edit', true, $id);
            return;
        }

        try {
            Category::update($pdo, $id, $values);
            AuditLog::log($pdo, Auth::id(), 'update', 'categories', (string) $id, 'Category updated: ' . $values['name']);
            flash('Category updated successfully.');
            $this->redirect('categories');
        } catch (PDOException) {
            $this->renderForm($pdo, $values, ['Category could not be updated.'], 'categories/' . $id . '/edit', true, $id);
        }
    }

    public function delete(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'categories.delete');
        $id = (int) $params['id'];
        $row = Category::find($pdo, $id);
        if (!$row) {
            $this->redirect('categories');
        }

        if (Category::usageCount($pdo, $id) > 0) {
            flash('This category is used by products or subcategories and cannot be deleted. Set it to inactive instead.', 'error');
            $this->redirect('categories');
        }

        try {
            Category::delete($pdo, $id);
            AuditLog::log($pdo, Auth::id(), 'delete', 'categories', (string) $id, 'Category deleted: ' . $row['name']);
            flash('Category deleted successfully.');
        } catch (PDOException) {
            flash('Category could not be deleted.', 'error');
        }
        $this->redirect('categories');
    }

    /** @return array<string,mixed> */
    private function values(Request $request): array
    {
        return [
            'name' => trim((string) $request->input('name', '')),
            'parent_id' => (int) $request->input('parent_id', 0),
            'description' => trim((string) $request->input('description', '')),
            'label_discount_percent' => trim((string) $request->input('label_discount_percent', '0')),
            'status' => (int) $request->input('status', 1),
        ];
    }

    private function renderForm(\PDO $pdo, array $values, array $errors, string $action, bool $isEdit, int $excludeId = 0): void
    {
        $categories = Category::all($pdo);
        if ($excludeId > 0) {
            $categories = array_values(array_filter($categories, static fn($row) => (int) $row['id'] !== $excludeId));
        }
        $this->view('categories/form', $this->pageData($pdo, $isEdit ? 'Edit Category' : 'New Category', 'categories', [
            'row' => $values,
            'categories' => $categories,
            'errors' => $errors,
            'formAction' => $action,
            'isEdit' => $isEdit,
        ]));
    }
}
