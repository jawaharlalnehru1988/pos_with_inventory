<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\CashAccount;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Supplier;
use App\Validators\Validator;
use Throwable;

final class ExpenseController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'expenses.view');
        $this->view('expenses/index', $this->pageData($pdo, 'Expenses', 'expenses', [
            'rows' => Expense::all($pdo),
            'canCreate' => Auth::hasPermission($pdo, 'expenses.create'),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'expenses.create');
        $values = ['expense_date' => date('Y-m-d'), 'status' => 'posted', 'payment_method' => 'cash', 'account_id' => 0];
        $accountId = (int) $request->input('account_id', 0);
        $account = $accountId > 0 ? CashAccount::findUsable($pdo, $accountId) : null;
        if ($account !== null) {
            $values['account_id'] = $accountId;
            $type = (string) $account['account_type'];
            $values['payment_method'] = in_array($type, ['cash', 'upi', 'bank'], true) ? $type : 'cash';
        }
        $this->renderForm($pdo, $values, [], false);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'expenses.create');
        $values = $this->values($request);
        $errors = $this->validate($values);
        if ($errors !== []) { $this->renderForm($pdo, $values, $errors, false); return; }
        try {
            $id = Expense::create($pdo, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'expenses', (string) $id, 'Expense created: ' . $id);
            flash('Expense saved.');
            $this->redirect('expenses');
        } catch (Throwable $e) {
            $this->renderForm($pdo, $values, [$e->getMessage()], false);
        }
    }

    public function cancel(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'expenses.edit');
        $id = (int) $params['id'];
        try {
            Expense::cancel($pdo, $id, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'cancel', 'expenses', (string) $id, 'Expense cancelled');
            flash('Expense cancelled.');
        } catch (Throwable $e) {
            flash($e->getMessage(), 'error');
        }
        $this->redirect('expenses');
    }

    private function values(Request $request): array
    {
        return [
            'expense_date' => trim((string) $request->input('expense_date', date('Y-m-d'))),
            'category_id' => (int) $request->input('category_id', 0),
            'amount' => (float) $request->input('amount', 0),
            'gst_amount' => (float) $request->input('gst_amount', 0),
            'payment_method' => trim((string) $request->input('payment_method', 'cash')),
            'account_id' => (int) $request->input('account_id', 0),
            'supplier_id' => (int) $request->input('supplier_id', 0),
            'description' => trim((string) $request->input('description', '')),
            'status' => trim((string) $request->input('status', 'posted')),
        ];
    }

    private function validate(array $values): array
    {
        $v = (new Validator())->required($values, 'expense_date', 'Expense date');
        if ((float) $values['amount'] <= 0) { $v->add('Amount must be greater than zero.'); }
        if ((float) $values['gst_amount'] < 0) { $v->add('GST amount cannot be negative.'); }
        if (!in_array($values['status'], ['posted', 'draft'], true)) { $v->add('Invalid status.'); }
        return $v->errors();
    }

    private function renderForm(\PDO $pdo, array $row, array $errors, bool $isEdit): void
    {
        $this->view('expenses/form', $this->pageData($pdo, $isEdit ? 'Edit Expense' : 'New Expense', 'expenses', [
            'row' => $row,
            'errors' => $errors,
            'categories' => ExpenseCategory::active($pdo),
            'accounts' => CashAccount::visible($pdo),
            'suppliers' => Supplier::all($pdo),
            'isEdit' => $isEdit,
            'formAction' => 'expenses',
        ]));
    }
}
