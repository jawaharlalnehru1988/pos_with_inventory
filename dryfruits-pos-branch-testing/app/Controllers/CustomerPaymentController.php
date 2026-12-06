<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\CashAccount;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Validators\Validator;
use Throwable;

final class CustomerPaymentController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'customer_payments.view');
        $this->view('customer_payments/index', $this->pageData($pdo, 'Customer Payments', 'customer-payments', [
            'rows' => CustomerPayment::all($pdo),
            'canCreate' => Auth::hasPermission($pdo, 'customer_payments.create'),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'customer_payments.create');
        $this->renderForm($pdo, ['payment_date' => date('Y-m-d'), 'amount' => ''], []);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'customer_payments.create');
        $values = [
            'customer_id' => (int) $request->input('customer_id', 0),
            'account_id' => (int) $request->input('account_id', 0),
            'amount' => (float) $request->input('amount', 0),
            'payment_date' => trim((string) $request->input('payment_date', date('Y-m-d'))),
            'notes' => trim((string) $request->input('notes', '')),
        ];
        $v = (new Validator())->required($values, 'payment_date', 'Payment date');
        if ($values['customer_id'] < 1) { $v->add('Select a customer.'); }
        if ($values['account_id'] < 1) { $v->add('Select an account.'); }
        if ($values['amount'] <= 0) { $v->add('Amount must be greater than zero.'); }
        if ($v->hasErrors()) { $this->renderForm($pdo, $values, $v->errors()); return; }
        try {
            $id = CustomerPayment::create($pdo, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'customer_payments', (string) $id, 'Customer payment recorded');
            flash('Customer payment recorded.');
            $this->redirect('customer-payments');
        } catch (Throwable $e) {
            $this->renderForm($pdo, $values, [$e->getMessage()]);
        }
    }

    private function renderForm(\PDO $pdo, array $values, array $errors): void
    {
        $this->view('customer_payments/form', $this->pageData($pdo, 'Record Customer Payment', 'customer-payments', [
            'values' => $values, 'errors' => $errors,
            'customers' => Customer::all($pdo),
            'accounts' => CashAccount::active($pdo),
        ]));
    }
}
