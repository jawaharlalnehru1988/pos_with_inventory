<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\CashAccount;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Income;
use App\Models\Supplier;
use Throwable;

final class FinanceApiController extends ApiController
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiAuth();

        $canExpenses = Auth::hasPermission($pdo, 'expenses.view');
        $canIncome = Auth::hasPermission($pdo, 'income.view');
        if (!$canExpenses && !$canIncome) {
            $this->jsonResponse(['ok' => false, 'message' => 'Permission denied.'], 403);
        }

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'expenses' => $canExpenses ? Expense::all($pdo) : [],
                'income' => $canIncome ? Income::all($pdo) : [],
                'expense_categories' => ExpenseCategory::all($pdo),
                'cash_accounts' => CashAccount::visible($pdo),
                'suppliers' => Supplier::all($pdo),
                'customers' => Customer::all($pdo),
                'permissions' => [
                    'expenses_create' => Auth::hasPermission($pdo, 'expenses.create'),
                    'expenses_edit' => Auth::hasPermission($pdo, 'expenses.edit'),
                    'income_create' => Auth::hasPermission($pdo, 'income.create'),
                    'accounts_manage' => Auth::hasPermission($pdo, 'accounts.manage'),
                ],
            ],
        ]);
    }

    public function createExpense(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'expenses.create');

        $body = $this->jsonBody();
        try {
            $id = Expense::create($pdo, [
                'expense_date' => trim((string) ($body['expense_date'] ?? date('Y-m-d'))),
                'category_id' => (int) ($body['category_id'] ?? 0),
                'amount' => (float) ($body['amount'] ?? 0),
                'gst_amount' => (float) ($body['gst_amount'] ?? 0),
                'payment_method' => trim((string) ($body['payment_method'] ?? 'cash')),
                'account_id' => (int) ($body['account_id'] ?? 1),
                'description' => trim((string) ($body['description'] ?? '')),
            ], Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'expenses', (string) $id, 'Expense recorded (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Expense recorded.', 'id' => $id], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function cancelExpense(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'expenses.edit');
        try {
            $id = (int) ($params['id'] ?? 0);
            Expense::cancel($pdo, $id, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'cancel', 'expenses', (string) $id, 'Expense cancelled (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Expense cancelled.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function createIncome(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'income.create');

        $body = $this->jsonBody();
        $source = trim((string) ($body['source'] ?? ''));
        if ($source === '') {
            $this->jsonResponse(['ok' => false, 'message' => 'Income source is required.'], 422);
        }
        try {
            $id = Income::create($pdo, [
                'income_date' => trim((string) ($body['income_date'] ?? date('Y-m-d'))),
                'source' => $source,
                'amount' => (float) ($body['amount'] ?? 0),
                'payment_method' => trim((string) ($body['payment_method'] ?? 'cash')),
                'account_id' => (int) ($body['account_id'] ?? 1),
                'description' => trim((string) ($body['description'] ?? '')),
            ], Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'income', (string) $id, 'Income recorded (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Income recorded.', 'id' => $id], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function cancelIncome(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'income.create');
        try {
            $id = (int) ($params['id'] ?? 0);
            Income::cancel($pdo, $id, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'cancel', 'income', (string) $id, 'Income cancelled (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Income cancelled.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function saveExpenseCategory(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'expenses.create');

        $id = (int) ($params['id'] ?? 0);
        $body = $this->jsonBody();
        $name = trim((string) ($body['name'] ?? ''));
        if ($name === '') {
            $this->jsonResponse(['ok' => false, 'message' => 'Category name is required.'], 422);
        }
        $values = [
            'name' => $name,
            'parent_id' => ((int) ($body['parent_id'] ?? 0)) > 0 ? (int) $body['parent_id'] : null,
            'description' => trim((string) ($body['description'] ?? '')),
            'is_active' => isset($body['is_active']) ? ((int) $body['is_active'] ? 1 : 0) : 1,
        ];

        try {
            if ($id > 0) {
                ExpenseCategory::update($pdo, $id, $values);
                AuditLog::log($pdo, Auth::id(), 'update', 'expense_categories', (string) $id, 'Expense category updated (React): ' . $name);
                $this->jsonResponse(['ok' => true, 'message' => 'Expense category updated.']);
            }
            $newId = ExpenseCategory::create($pdo, $values);
            AuditLog::log($pdo, Auth::id(), 'create', 'expense_categories', (string) $newId, 'Expense category created (React): ' . $name);
            $this->jsonResponse(['ok' => true, 'message' => 'Expense category created.', 'id' => $newId], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function deleteExpenseCategory(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'expenses.create');

        $id = (int) ($params['id'] ?? 0);
        if (ExpenseCategory::usageCount($pdo, $id) > 0) {
            $this->jsonResponse(['ok' => false, 'message' => 'Category is used by expenses and cannot be deleted.'], 422);
        }
        ExpenseCategory::delete($pdo, $id);
        AuditLog::log($pdo, Auth::id(), 'delete', 'expense_categories', (string) $id, 'Expense category deleted (React)');
        $this->jsonResponse(['ok' => true, 'message' => 'Expense category deleted.']);
    }

    public function saveCashAccount(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'accounts.manage');

        $id = (int) ($params['id'] ?? 0);
        $body = $this->jsonBody();
        $name = trim((string) ($body['name'] ?? ''));
        if ($name === '') {
            $this->jsonResponse(['ok' => false, 'message' => 'Account name is required.'], 422);
        }
        $type = in_array((string) ($body['account_type'] ?? 'cash'), ['cash', 'bank', 'upi', 'card'], true)
            ? (string) $body['account_type']
            : 'cash';
        $values = [
            'name' => $name,
            'account_type' => $type,
            'bank_name' => trim((string) ($body['bank_name'] ?? '')),
            'account_number' => trim((string) ($body['account_number'] ?? '')),
            'opening_balance' => (float) ($body['opening_balance'] ?? 0),
            'is_active' => isset($body['is_active']) ? ((int) $body['is_active'] ? 1 : 0) : 1,
        ];

        try {
            if ($id > 0) {
                CashAccount::update($pdo, $id, $values);
                AuditLog::log($pdo, Auth::id(), 'update', 'cash_accounts', (string) $id, 'Cash account updated (React): ' . $name);
                $this->jsonResponse(['ok' => true, 'message' => 'Account updated.']);
            }
            $newId = CashAccount::create($pdo, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'cash_accounts', (string) $newId, 'Cash account created (React): ' . $name);
            $this->jsonResponse(['ok' => true, 'message' => 'Account created.', 'id' => $newId], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function depositCashAccount(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'accounts.manage');

        $sourceId = (int) ($params['id'] ?? 0);
        $body = $this->jsonBody();
        $targetId = (int) ($body['account_id'] ?? 0);
        $amount = (float) ($body['amount'] ?? 0);
        $date = trim((string) ($body['transfer_date'] ?? date('Y-m-d')));
        $description = trim((string) ($body['description'] ?? 'Cash deposit to bank'));

        if ($sourceId < 1 || $targetId < 1 || $amount <= 0) {
            $this->jsonResponse(['ok' => false, 'message' => 'Destination bank account and positive amount are required.'], 422);
        }

        try {
            $ref = 'DEP-' . date('YmdHis');
            CashAccount::transfer($pdo, $sourceId, $targetId, 'cash_deposit', $amount, $ref, $description, Auth::id(), $date . ' ' . date('H:i:s'));
            AuditLog::log($pdo, Auth::id(), 'deposit', 'cash_transfers', $ref, "Deposited {$amount} (React)");
            $this->jsonResponse(['ok' => true, 'message' => 'Cash deposited to bank.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function withdrawCashAccount(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'accounts.manage');

        $sourceId = (int) ($params['id'] ?? 0);
        $body = $this->jsonBody();
        $targetId = (int) ($body['account_id'] ?? 0);
        $amount = (float) ($body['amount'] ?? 0);
        $date = trim((string) ($body['transfer_date'] ?? date('Y-m-d')));
        $description = trim((string) ($body['description'] ?? 'Bank withdrawal to cash'));

        if ($sourceId < 1 || $targetId < 1 || $amount <= 0) {
            $this->jsonResponse(['ok' => false, 'message' => 'Destination cash account and positive amount are required.'], 422);
        }

        try {
            $ref = 'WDL-' . date('YmdHis');
            CashAccount::transfer($pdo, $sourceId, $targetId, 'bank_withdrawal', $amount, $ref, $description, Auth::id(), $date . ' ' . date('H:i:s'));
            AuditLog::log($pdo, Auth::id(), 'withdraw', 'cash_transfers', $ref, "Withdrew {$amount} (React)");
            $this->jsonResponse(['ok' => true, 'message' => 'Withdrawn to cash account.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function saveBankAccount(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'accounts.manage');

        $id = (int) ($params['id'] ?? 0);
        $body = $this->jsonBody();
        $accountName = trim((string) ($body['account_name'] ?? ''));
        $bankName = trim((string) ($body['bank_name'] ?? ''));
        if ($accountName === '' || $bankName === '') {
            $this->jsonResponse(['ok' => false, 'message' => 'Account name and bank name are required.'], 422);
        }
        $values = [
            'account_name' => $accountName,
            'bank_name' => $bankName,
            'account_number' => trim((string) ($body['account_number'] ?? '')),
            'ifsc_code' => strtoupper(trim((string) ($body['ifsc_code'] ?? ''))),
            'branch_name' => trim((string) ($body['branch_name'] ?? '')),
            'upi_id' => trim((string) ($body['upi_id'] ?? '')),
            'cash_account_id' => ((int) ($body['cash_account_id'] ?? 0)) > 0 ? (int) $body['cash_account_id'] : null,
            'opening_balance' => (float) ($body['opening_balance'] ?? 0),
            'is_active' => isset($body['is_active']) ? ((int) $body['is_active'] ? 1 : 0) : 1,
        ];

        try {
            if ($id > 0) {
                BankAccount::update($pdo, $id, $values);
                AuditLog::log($pdo, Auth::id(), 'update', 'bank_accounts', (string) $id, 'Bank account updated (React): ' . $accountName);
                $this->jsonResponse(['ok' => true, 'message' => 'Bank account updated.']);
            }
            $newId = BankAccount::create($pdo, $values);
            AuditLog::log($pdo, Auth::id(), 'create', 'bank_accounts', (string) $newId, 'Bank account created (React): ' . $accountName);
            $this->jsonResponse(['ok' => true, 'message' => 'Bank account created.', 'id' => $newId], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function deleteBankAccount(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'accounts.manage');

        $id = (int) ($params['id'] ?? 0);
        BankAccount::delete($pdo, $id);
        AuditLog::log($pdo, Auth::id(), 'delete', 'bank_accounts', (string) $id, 'Bank account deleted (React)');
        $this->jsonResponse(['ok' => true, 'message' => 'Bank account deleted.']);
    }

    public function withdrawBankAccount(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'accounts.manage');

        $bankId = (int) ($params['id'] ?? 0);
        $bank = BankAccount::findUsable($pdo, $bankId);
        $sourceId = (int) ($bank['cash_account_id'] ?? 0);
        if (!$bank || $sourceId < 1) {
            $this->jsonResponse(['ok' => false, 'message' => 'Link an operational cash/bank account first.'], 422);
        }
        $body = $this->jsonBody();
        $targetId = (int) ($body['account_id'] ?? 0);
        $amount = (float) ($body['amount'] ?? 0);
        $date = trim((string) ($body['transfer_date'] ?? date('Y-m-d')));
        $description = trim((string) ($body['description'] ?? 'Bank withdrawal to cash'));

        if ($targetId < 1 || $amount <= 0) {
            $this->jsonResponse(['ok' => false, 'message' => 'Destination cash account and positive amount are required.'], 422);
        }

        try {
            $ref = 'WDL-' . date('YmdHis');
            CashAccount::transfer($pdo, $sourceId, $targetId, 'bank_withdrawal', $amount, $ref, $description, Auth::id(), $date . ' ' . date('H:i:s'));
            AuditLog::log($pdo, Auth::id(), 'withdraw', 'cash_transfers', $ref, "Bank withdrawal {$amount} (React)");
            $this->jsonResponse(['ok' => true, 'message' => 'Withdrawn to cash account.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }
}
