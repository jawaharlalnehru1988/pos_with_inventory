<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\CashAccount;
use App\Validators\Validator;
use DateTimeImmutable;
use Throwable;

final class BankAccountController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'accounts.view');
        $this->view('bank_accounts/index', $this->pageData($pdo, 'Bank Accounts', 'bank-accounts', [
            'rows' => BankAccount::visible($pdo),
            'canCreate' => Auth::hasPermission($pdo, 'accounts.manage'),
            'canExpense' => Auth::hasPermission($pdo, 'expenses.create'),
            'canPay' => Auth::hasPermission($pdo, 'supplier_payments.create'),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'accounts.manage');
        $this->renderForm($pdo, ['is_active' => 1, 'opening_balance' => '0.00'], [], false);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'accounts.manage');
        $values = $this->values($request);
        $errors = $this->validate($pdo, $values);
        if ($errors !== []) { $this->renderForm($pdo, $values, $errors, false); return; }
        $id = BankAccount::create($pdo, $values);
        AuditLog::log($pdo, Auth::id(), 'create', 'bank_accounts', (string) $id, 'Bank account created: ' . $values['account_name']);
        flash('Bank account saved.');
        $this->redirect('bank-accounts');
    }

    public function edit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'accounts.manage');
        $row = BankAccount::find($pdo, (int) $params['id']);
        if (!$row) { $this->redirect('bank-accounts'); }
        $this->renderForm($pdo, $row, [], true, (int) $row['id']);
    }

    public function update(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'accounts.manage');
        $id = (int) $params['id'];
        if (!BankAccount::find($pdo, $id)) { $this->redirect('bank-accounts'); }
        $values = $this->values($request);
        $errors = $this->validate($pdo, $values, $id);
        if ($errors !== []) { $this->renderForm($pdo, $values, $errors, true, $id); return; }
        BankAccount::update($pdo, $id, $values);
        AuditLog::log($pdo, Auth::id(), 'update', 'bank_accounts', (string) $id, 'Bank account updated: ' . $values['account_name']);
        flash('Bank account updated.');
        $this->redirect('bank-accounts');
    }

    public function delete(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'accounts.manage');
        $id = (int) $params['id'];
        $row = BankAccount::find($pdo, $id);
        if ($row) {
            BankAccount::delete($pdo, $id);
            AuditLog::log($pdo, Auth::id(), 'delete', 'bank_accounts', (string) $id, 'Bank account deleted');
            flash('Bank account deleted.');
        }
        $this->redirect('bank-accounts');
    }

    public function withdrawForm(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'accounts.manage');
        $bank = BankAccount::findUsable($pdo, (int) $params['id']);
        if (!$bank) {
            flash('Select an active bank account.', 'error');
            $this->redirect('bank-accounts');
        }
        $source = CashAccount::findUsable($pdo, (int) ($bank['cash_account_id'] ?? 0), 'bank');
        if (!$source) {
            flash('This bank account is not linked to an active operational bank account.', 'error');
            $this->redirect('bank-accounts');
        }
        $this->renderTransferForm(
            $pdo,
            $bank,
            $source,
            $this->transferValues($request),
            [],
            'bank-accounts/' . (int) $bank['id'] . '/withdraw'
        );
    }

    public function withdraw(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'accounts.manage');
        $bank = BankAccount::findUsable($pdo, (int) $params['id']);
        if (!$bank) {
            flash('Select an active bank account.', 'error');
            $this->redirect('bank-accounts');
        }
        $source = CashAccount::findUsable($pdo, (int) ($bank['cash_account_id'] ?? 0), 'bank');
        if (!$source) {
            flash('This bank account is not linked to an active operational bank account.', 'error');
            $this->redirect('bank-accounts');
        }
        $values = $this->transferValues($request);
        $errors = $this->validateTransfer($pdo, $source, $values);
        if ($errors !== []) {
            $this->renderTransferForm($pdo, $bank, $source, $values, $errors, 'bank-accounts/' . (int) $bank['id'] . '/withdraw');
            return;
        }
        $referenceId = 'WDL-BANK-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(2)));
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
                'Bank account ' . $bank['account_name'] . ' withdrew ' . $values['amount'] . ' to cash account ' . (int) $values['account_id']
            );
            flash('Bank amount withdrawn to cash.');
            $this->redirect('bank-accounts');
        } catch (Throwable $e) {
            $this->renderTransferForm($pdo, $bank, $source, $values, [$e->getMessage()], 'bank-accounts/' . (int) $bank['id'] . '/withdraw');
        }
    }

    private function values(Request $request): array
    {
        return [
            'account_name' => trim((string) $request->input('account_name', '')),
            'bank_name' => trim((string) $request->input('bank_name', '')),
            'account_number' => trim((string) $request->input('account_number', '')),
            'ifsc' => trim((string) $request->input('ifsc', '')),
            'branch' => trim((string) $request->input('branch', '')),
            'opening_balance' => (float) $request->input('opening_balance', 0),
            'cash_account_id' => (int) $request->input('cash_account_id', 0),
            'is_active' => (int) $request->input('is_active', 1),
        ];
    }

    private function validate(\PDO $pdo, array $values, int $excludeId = 0): array
    {
        $v = (new Validator())->required($values, 'account_name', 'Account name')->required($values, 'bank_name', 'Bank name')->required($values, 'account_number', 'Account number');
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM bank_accounts WHERE account_number = ? AND id <> ?');
        $stmt->execute([$values['account_number'], $excludeId]);
        if ((int) $stmt->fetchColumn() > 0) { $v->add('Account number already exists.'); }
        return $v->errors();
    }

    private function renderForm(\PDO $pdo, array $row, array $errors, bool $isEdit, int $id = 0): void
    {
        $this->view('bank_accounts/form', $this->pageData($pdo, $isEdit ? 'Edit Bank Account' : 'New Bank Account', 'bank-accounts', [
            'row' => $row, 'errors' => $errors, 'isEdit' => $isEdit,
            'cashAccounts' => CashAccount::visible($pdo),
            'formAction' => $isEdit ? 'bank-accounts/' . $id . '/edit' : 'bank-accounts',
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
    private function validateTransfer(\PDO $pdo, array $source, array $values): array
    {
        $v = new Validator();
        if (!is_numeric($values['amount']) || (float) $values['amount'] <= 0) {
            $v->add('Enter an amount greater than zero.');
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $values['transfer_date']);
        if ($parsed === false || $parsed->format('Y-m-d') !== (string) $values['transfer_date']) {
            $v->add('Enter a valid transfer date.');
        }
        $target = CashAccount::findUsable($pdo, (int) $values['account_id'], 'cash');
        if (!$target) {
            $v->add('Select an active cash account.');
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
        array $bank,
        array $source,
        array $values,
        array $errors,
        string $formAction
    ): void {
        $this->view('cash_accounts/transfer', $this->pageData($pdo, 'Withdraw to Cash', 'bank-accounts', [
            'transferType' => 'withdraw',
            'sourceLabel' => (string) $bank['account_name'] . ' / ' . (string) $source['name'],
            'available' => (float) $source['current_balance'],
            'destinations' => CashAccount::activeByType($pdo, 'cash'),
            'values' => $values,
            'errors' => $errors,
            'formAction' => $formAction,
            'backRoute' => 'bank-accounts',
        ]));
    }
}
