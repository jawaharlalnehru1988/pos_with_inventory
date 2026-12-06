<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\ExpenseCategory;
use App\Validators\Validator;
use PDOException;

final class ExpenseCategoryController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'expenses.view');
        $this->view('expense_categories/index', $this->pageData($pdo, 'Expense Categories', 'expense-categories', [
            'rows' => ExpenseCategory::all($pdo),
            'canCreate' => Auth::hasPermission($pdo, 'expenses.create'),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'expenses.create');
        $this->renderForm($pdo, ['is_active' => 1, 'parent_id' => 0], [], false);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'expenses.create');
        $values = $this->values($request);
        $errors = $this->validate($pdo, $values);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors, false);
            return;
        }
        $id = ExpenseCategory::create($pdo, $values);
        AuditLog::log($pdo, Auth::id(), 'create', 'expense_categories', (string) $id, 'Expense category created: ' . $values['name']);
        flash('Expense category created.');
        $this->redirect('expense-categories');
    }

    public function edit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'expenses.edit');
        $row = ExpenseCategory::find($pdo, (int) $params['id']);
        if (!$row) { $this->redirect('expense-categories'); }
        $this->renderForm($pdo, $row, [], true, (int) $row['id']);
    }

    public function update(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'expenses.edit');
        $id = (int) $params['id'];
        $row = ExpenseCategory::find($pdo, $id);
        if (!$row) { $this->redirect('expense-categories'); }
        $values = $this->values($request);
        $errors = $this->validate($pdo, $values, $id);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors, true, $id);
            return;
        }
        ExpenseCategory::update($pdo, $id, $values);
        AuditLog::log($pdo, Auth::id(), 'update', 'expense_categories', (string) $id, 'Expense category updated: ' . $values['name']);
        flash('Expense category updated.');
        $this->redirect('expense-categories');
    }

    public function delete(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'expenses.edit');
        $id = (int) $params['id'];
        $row = ExpenseCategory::find($pdo, $id);
        if (!$row) { $this->redirect('expense-categories'); }
        if (ExpenseCategory::usageCount($pdo, $id) > 0) {
            flash('Category is in use and cannot be deleted.', 'error');
            $this->redirect('expense-categories');
        }
        ExpenseCategory::delete($pdo, $id);
        AuditLog::log($pdo, Auth::id(), 'delete', 'expense_categories', (string) $id, 'Expense category deleted: ' . $row['name']);
        flash('Expense category deleted.');
        $this->redirect('expense-categories');
    }

    private function values(Request $request): array
    {
        return [
            'name' => trim((string) $request->input('name', '')),
            'parent_id' => (int) $request->input('parent_id', 0),
            'is_active' => (int) $request->input('is_active', 1),
        ];
    }

    private function validate(\PDO $pdo, array $values, int $excludeId = 0): array
    {
        $v = (new Validator())->required($values, 'name', 'Category name');
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM expense_categories WHERE name = ? AND id <> ?');
        $stmt->execute([$values['name'], $excludeId]);
        if ((int) $stmt->fetchColumn() > 0) { $v->add('Category name already exists.'); }
        if (!empty($values['parent_id']) && (int) $values['parent_id'] === $excludeId) { $v->add('Category cannot be its own parent.'); }
        return $v->errors();
    }

    private function renderForm(\PDO $pdo, array $row, array $errors, bool $isEdit, int $excludeId = 0): void
    {
        $parents = ExpenseCategory::all($pdo);
        if ($excludeId > 0) {
            $parents = array_values(array_filter($parents, static fn($r) => (int) $r['id'] !== $excludeId));
        }
        $this->view('expense_categories/form', $this->pageData($pdo, $isEdit ? 'Edit Expense Category' : 'New Expense Category', 'expense-categories', [
            'row' => $row,
            'parents' => $parents,
            'errors' => $errors,
            'formAction' => $isEdit ? 'expense-categories/' . $excludeId . '/edit' : 'expense-categories',
            'isEdit' => $isEdit,
        ]));
    }
}
