<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\CashAccount;
use App\Validators\Validator;
use DateTimeImmutable;
use Throwable;

final class CashAccountController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'accounts.view');
        $this->view('cash_accounts/index', $this->pageData($pdo, 'Cash Accounts', 'cash-accounts', [
            'rows' => CashAccount::visible($pdo),
            'canCreate' => Auth::hasPermission($pdo, 'accounts.manage'),
            'canExpense' => Auth::hasPermission($pdo, 'expenses.create'),
            'canPay' => Auth::hasPermission($pdo, 'supplier_payments.create'),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'accounts.manage');
        $this->renderForm($pdo, ['account_type' => 'cash', 'is_active' => 1, 'opening_balance' => '0.00'], [], false);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'accounts.manage');
        $values = $this->values($request);
        $errors = $this->validate($pdo, $values);
        if ($errors !== []) { $this->renderForm($pdo, $values, $errors, false); return; }
        $id = CashAccount::create($pdo, $values, Auth::id());
        AuditLog::log($pdo, Auth::id(), 'create', 'cash_accounts', (string) $id, 'Cash account created: ' . $values['name']);
        flash('Account saved.');
        $this->redirect('cash-accounts');
    }

    public function edit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'accounts.manage');
        $row = CashAccount::find($pdo, (int) $params['id']);
        if (!$row) { $this->redirect('cash-accounts'); }
        $this->renderForm($pdo, $row, [], true, (int) $row['id']);
    }

    public function update(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'accounts.manage');
        $id = (int) $params['id'];
        if (!CashAccount::find($pdo, $id)) { $this->redirect('cash-accounts'); }
        $values = $this->values($request);
        $errors = $this->validate($pdo, $values, $id);
        if ($errors !== []) { $this->renderForm($pdo, $values, $errors, true, $id); return; }
        try {
            CashAccount::update($pdo, $id, $values);
            AuditLog::log($pdo, Auth::id(), 'update', 'cash_accounts', (string) $id, 'Cash account updated: ' . $values['name']);
            flash('Account updated.');
            $this->redirect('cash-accounts');
        } catch (Throwable $e) {
            $this->renderForm($pdo, $values, [$e->getMessage()], true, $id);
        }
    }

    public function depositForm(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'accounts.manage');
        $source = CashAccount::findUsable($pdo, (int) $params['id'], 'cash');
        if (!$source) {
            flash('Select an active cash account.', 'error');
            $this->redirect('cash-accounts');
        }
        $this->renderTransferForm(
            $pdo,
            'deposit',
            $source,
            $this->transferValues($request),
            [],
            'cash-accounts/' . (int) $source['id'] . '/deposit',
            'cash-accounts'
        );
    }

    public function deposit(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'accounts.manage');
        $source = CashAccount::findUsable($pdo, (int) $params['id'], 'cash');
        if (!$source) {
            flash('Select an active cash account.', 'error');
            $this->redirect('cash-accounts');
        }
        $values = $this->transferValues($request);
        $errors = $this->validateTransfer($pdo, 'deposit', $source, $values);
        if ($errors !== []) {
            $this->renderTransferForm($pdo, 'deposit', $source, $values, $errors, 'cash-accounts/' . (int) $source['id'] . '/deposit', 'cash-accounts');
            return;
        }
        $referenceId = self::nextReference('DEP');
        $description = $values['description'];
        if ($values['reference_no'] !== '') {
            $description = trim($description . ' Ref: ' . $values['reference_no']);
        }
        try {
            CashAccount::transfer(
                $pdo,
                (int) $source['id'],
                (int) $values['account_id'],
                'cash_deposit',
                (float) $values['amount'],
                $referenceId,
                $description,
                Auth::id(),
                $values['transfer_date'] . ' ' . date('H:i:s')
            );
            AuditLog::log(
                $pdo,
                Auth::id(),
                'deposit',
                'cash_transfers',
                $referenceId,
                'Deposited ' . $values['amount'] . ' from ' . $source['name'] . ' to bank account ' . (int) $values['account_id']
            );
            flash('Cash deposited to bank.');
            $this->redirect('cash-accounts');
        } catch (Throwable $e) {
            $this->renderTransferForm($pdo, 'deposit', $source, $values, [$e->getMessage()], 'cash-accounts/' . (int) $source['id'] . '/deposit', 'cash-accounts');
        }
    }

    public function withdrawForm(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'accounts.manage');
        $source = CashAccount::findUsable($pdo, (int) $params['id'], 'bank');
        if (!$source) {
            flash('Select an active bank account.', 'error');
            $this->redirect('cash-accounts');
        }
        $this->renderTransferForm(
            $pdo,
            'withdraw',
            $source,
            $this->transferValues($request),
            [],
            'cash-accounts/' . (int) $source['id'] . '/withdraw',
            'cash-accounts'
        );
    }

    public function withdraw(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'accounts.manage');
        $source = CashAccount::findUsable($pdo, (int) $params['id'], 'bank');
        if (!$source) {
            flash('Select an active bank account.', 'error');
            $this->redirect('cash-accounts');
        }
        $values = $this->transferValues($request);
        $errors = $this->validateTransfer($pdo, 'withdraw', $source, $values);
        if ($errors !== []) {
            $this->renderTransferForm($pdo, 'withdraw', $source, $values, $errors, 'cash-accounts/' . (int) $source['id'] . '/withdraw', 'cash-accounts');
            return;
        }
        $referenceId = self::nextReference('WDL');
        $description = $values['description'];
        if ($values['reference_no'] !== '') {
            $description = trim($description . ' Ref: ' . $values['reference_no']);
        }
        try {
            CashAccount::transfer(
                $pdo,
                (int) $source['id'],
                (int) $values['account_id'],
                'bank_withdrawal',
                (float) $values['amount'],
                $referenceId,
                $description,
                Auth::id(),
                $values['transfer_date'] . ' ' . date('H:i:s')
            );
            AuditLog::log(
                $pdo,
                Auth::id(),
                'withdraw',
                'cash_transfers',
                $referenceId,
                'Withdrew ' . $values['amount'] . ' from bank account ' . $source['name'] . ' to cash account ' . (int) $values['account_id']
            );
            flash('Bank amount withdrawn to cash.');
            $this->redirect('cash-accounts');
        } catch (Throwable $e) {
            $this->renderTransferForm($pdo, 'withdraw', $source, $values, [$e->getMessage()], 'cash-accounts/' . (int) $source['id'] . '/withdraw', 'cash-accounts');
        }
    }

    private function values(Request $request): array
    {
        return [
            'name' => trim((string) $request->input('name', '')),
            'account_type' => trim((string) $request->input('account_type', 'cash')),
            'account_number' => trim((string) $request->input('account_number', '')),
            'bank_name' => trim((string) $request->input('bank_name', '')),
            'branch' => trim((string) $request->input('branch', '')),
            'ifsc' => trim((string) $request->input('ifsc', '')),
            'opening_balance' => (float) $request->input('opening_balance', 0),
            'is_active' => (int) $request->input('is_active', 1),
        ];
    }

    private function validate(\PDO $pdo, array $values, int $excludeId = 0): array
    {
        $v = (new Validator())->required($values, 'name', 'Account name');
        if (!in_array($values['account_type'], ['cash', 'bank', 'upi'], true)) { $v->add('Invalid account type.'); }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM cash_accounts WHERE name = ? AND id <> ?');
        $stmt->execute([$values['name'], $excludeId]);
        if ((int) $stmt->fetchColumn() > 0) { $v->add('Account name already exists.'); }
        return $v->errors();
    }

    private function renderForm(\PDO $pdo, array $row, array $errors, bool $isEdit, int $id = 0): void
    {
        $this->view('cash_accounts/form', $this->pageData($pdo, $isEdit ? 'Edit Account' : 'New Account', 'cash-accounts', [
            'row' => $row, 'errors' => $errors, 'isEdit' => $isEdit,
            'formAction' => $isEdit ? 'cash-accounts/' . $id . '/edit' : 'cash-accounts',
        ]));
    }

    /** @return array<string,mixed> */
    private function transferValues(Request $request): array
    {
        return [
            'account_id' => (int) $request->input('account_id', 0),
            'amount' => trim((string) $request->input('amount', '')),
            'transfer_date' => trim((string) $request->input('transfer_date', date('Y-m-d'))),
            'reference_no' => trim((string) $request->input('reference_no', '')),
            'description' => trim((string) $request->input('description', '')),
        ];
    }

    /** @param array<string,mixed> $values @return array<int,string> */
    private function validateTransfer(\PDO $pdo, string $type, array $source, array $values): array
    {
        $v = new Validator();
        if (!is_numeric($values['amount']) || (float) $values['amount'] <= 0) {
            $v->add('Enter an amount greater than zero.');
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $values['transfer_date']);
        if ($parsed === false || $parsed->format('Y-m-d') !== (string) $values['transfer_date']) {
            $v->add('Enter a valid transfer date.');
        }
        $targetType = $type === 'deposit' ? 'bank' : 'cash';
        $target = CashAccount::findUsable($pdo, (int) $values['account_id'], $targetType);
        if (!$target) {
            $v->add('Select an active ' . $targetType . ' account.');
        } elseif ((int) $target['id'] === (int) $source['id']) {
            $v->add('Source and destination accounts must be different.');
        }
        if (is_numeric($values['amount']) && (float) $values['amount'] > round((float) $source['current_balance'] + 0.009, 2)) {
            $v->add('Amount cannot exceed the source account balance.');
        }
        return $v->errors();
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    private function renderTransferForm(
        \PDO $pdo,
        string $type,
        array $source,
        array $values,
        array $errors,
        string $formAction,
        string $activeMenu
    ): void {
        $title = $type === 'deposit' ? 'Deposit to Bank' : 'Withdraw to Cash';
        $this->view('cash_accounts/transfer', $this->pageData($pdo, $title, $activeMenu, [
            'transferType' => $type,
            'sourceLabel' => (string) $source['name'] . ' (' . ucfirst((string) $source['account_type']) . ')',
            'available' => (float) $source['current_balance'],
            'destinations' => CashAccount::activeByType($pdo, $type === 'deposit' ? 'bank' : 'cash'),
            'values' => $values,
            'errors' => $errors,
            'formAction' => $formAction,
            'backRoute' => $activeMenu,
        ]));
    }

    private static function nextReference(string $prefix): string
    {
        return $prefix . '-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(2)));
    }
}
