<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\CashAccount;
use App\Models\Customer;
use App\Models\Income;
use App\Validators\Validator;
use Throwable;

final class IncomeController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'income.view');
        $this->view('income/index', $this->pageData($pdo, 'Income', 'income', [
            'rows' => Income::all($pdo),
            'canCreate' => Auth::hasPermission($pdo, 'income.create'),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'income.create');
        $this->renderForm($pdo, ['income_date' => date('Y-m-d'), 'status' => 'posted', 'payment_method' => 'cash'], [], false);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'income.create');
        $values = $this->values($request);
        $errors = $this->validate($values);
        if ($errors !== []) { $this->renderForm($pdo, $values, $errors, false); return; }
        try {
            $id = Income::create($pdo, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'income', (string) $id, 'Income created: ' . $id);
            flash('Income saved.');
            $this->redirect('income');
        } catch (Throwable $e) {
            $this->renderForm($pdo, $values, [$e->getMessage()], false);
        }
    }

    public function cancel(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'income.create');
        $id = (int) $params['id'];
        try {
            Income::cancel($pdo, $id, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'cancel', 'income', (string) $id, 'Income cancelled');
            flash('Income cancelled.');
        } catch (Throwable $e) {
            flash($e->getMessage(), 'error');
        }
        $this->redirect('income');
    }

    private function values(Request $request): array
    {
        return [
            'income_date' => trim((string) $request->input('income_date', date('Y-m-d'))),
            'source' => trim((string) $request->input('source', '')),
            'amount' => (float) $request->input('amount', 0),
            'payment_method' => trim((string) $request->input('payment_method', 'cash')),
            'account_id' => (int) $request->input('account_id', 0),
            'customer_id' => (int) $request->input('customer_id', 0),
            'description' => trim((string) $request->input('description', '')),
            'status' => trim((string) $request->input('status', 'posted')),
        ];
    }

    private function validate(array $values): array
    {
        $v = (new Validator())->required($values, 'income_date', 'Income date')->required($values, 'source', 'Source');
        if ((float) $values['amount'] <= 0) { $v->add('Amount must be greater than zero.'); }
        if (!in_array($values['status'], ['posted', 'draft'], true)) { $v->add('Invalid status.'); }
        return $v->errors();
    }

    private function renderForm(\PDO $pdo, array $row, array $errors, bool $isEdit): void
    {
        $this->view('income/form', $this->pageData($pdo, 'New Income', 'income', [
            'row' => $row,
            'errors' => $errors,
            'accounts' => CashAccount::active($pdo),
            'customers' => Customer::all($pdo),
            'isEdit' => $isEdit,
            'formAction' => 'income',
        ]));
    }
}
