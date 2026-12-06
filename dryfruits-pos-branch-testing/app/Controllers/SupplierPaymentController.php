<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\CashAccount;
use App\Models\Purchase;
use Throwable;

final class SupplierPaymentController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'supplier_payments.view');
        $rows = $pdo->query(
            'SELECT pp.*, p.purchase_no, s.name AS supplier_name
             FROM purchase_payments pp
             JOIN purchases p ON p.id = pp.purchase_id AND p.deleted_at IS NULL
             LEFT JOIN suppliers s ON s.id = p.supplier_id
             ORDER BY pp.payment_date DESC, pp.id DESC'
        )->fetchAll();
        $this->view('supplier_payments/index', $this->pageData($pdo, 'Supplier Payments', 'supplier-payments', [
            'rows' => $rows,
            'canCreate' => Auth::hasPermission($pdo, 'supplier_payments.create'),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'supplier_payments.create');
        $this->renderForm($pdo, $this->emptyValues(), []);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'supplier_payments.create');

        $values = [
            'purchase_id' => (int) $request->input('purchase_id', 0),
            'account_id' => (int) $request->input('account_id', 0),
            'payment_method' => trim((string) $request->input('payment_method', 'cash')),
            'amount' => trim((string) $request->input('amount', '0')),
            'reference_no' => trim((string) $request->input('reference_no', '')),
            'payment_date' => trim((string) $request->input('payment_date', date('Y-m-d'))),
        ];

        $errors = [];
        if ($values['purchase_id'] < 1) {
            $errors[] = 'Select a purchase bill.';
        }
        if (!is_numeric($values['amount']) || (float) $values['amount'] <= 0) {
            $errors[] = 'Enter a payment amount greater than zero.';
        }
        $parsed = \DateTimeImmutable::createFromFormat('Y-m-d', $values['payment_date']);
        if ($parsed === false || $parsed->format('Y-m-d') !== $values['payment_date']) {
            $errors[] = 'Enter a valid payment date.';
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM payment_methods WHERE code = ? AND is_active = 1');
        $stmt->execute([$values['payment_method']]);
        if ((int) $stmt->fetchColumn() === 0) {
            $errors[] = 'Select an active payment method.';
        }
        $purchase = $values['purchase_id'] > 0 ? Purchase::find($pdo, $values['purchase_id']) : null;
        if (!$purchase || $purchase['status'] !== 'received') {
            $errors[] = 'Select a received purchase bill.';
        } elseif ((float) $values['amount'] > (float) $purchase['balance'] + 0.009) {
            $errors[] = 'Payment cannot exceed the outstanding balance of this bill.';
        }
        if ($values['account_id'] > 0) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM cash_accounts WHERE id = ? AND is_active = 1');
            $stmt->execute([$values['account_id']]);
            if ((int) $stmt->fetchColumn() === 0) {
                $errors[] = 'Select an active account.';
            }
        }
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors);
            return;
        }

        try {
            Purchase::addPayment($pdo, $values['purchase_id'], $values, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'create',
                'supplier_payments',
                (string) $values['purchase_id'],
                'Supplier payment of ' . $values['amount'] . ' recorded'
            );
            flash('Supplier payment recorded successfully.');
            $this->redirect('purchases/' . $values['purchase_id']);
        } catch (Throwable $exception) {
            $this->renderForm($pdo, $values, ['Payment could not be saved: ' . $exception->getMessage()]);
        }
    }

    /** @return array<string,mixed> */
    private function emptyValues(): array
    {
        $pdo = $this->db();
        $accountId = (int) ($_GET['account_id'] ?? 0);
        $account = $accountId > 0 ? CashAccount::findUsable($pdo, $accountId) : null;
        $paymentMethod = 'cash';
        if ($account !== null) {
            $type = (string) $account['account_type'];
            $paymentMethod = in_array($type, ['cash', 'upi', 'bank'], true) ? $type : 'cash';
        } else {
            $accountId = 0;
        }
        return [
            'purchase_id' => (int) ($_GET['purchase_id'] ?? 0),
            'account_id' => $accountId,
            'payment_method' => $paymentMethod,
            'amount' => '0',
            'reference_no' => '',
            'payment_date' => date('Y-m-d'),
        ];
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    private function renderForm(\PDO $pdo, array $values, array $errors): void
    {
        $purchases = $pdo->query(
            "SELECT p.id, p.purchase_no, p.total, p.balance, s.name AS supplier_name
             FROM purchases p
             LEFT JOIN suppliers s ON s.id = p.supplier_id
             WHERE p.deleted_at IS NULL AND p.status = 'received' AND p.balance > 0
             ORDER BY p.purchase_date DESC, p.id DESC"
        )->fetchAll();
        $this->view('supplier_payments/form', $this->pageData($pdo, 'New Supplier Payment', 'supplier-payments', [
            'values' => $values,
            'errors' => $errors,
            'purchases' => $purchases,
            'accounts' => array_map(static fn(array $account): array => [
                'id' => $account['id'],
                'name' => $account['name'],
            ], CashAccount::visible($pdo)),
            'methods' => $pdo->query('SELECT code, name FROM payment_methods WHERE is_active = 1 ORDER BY name')->fetchAll(),
        ]));
    }
}
