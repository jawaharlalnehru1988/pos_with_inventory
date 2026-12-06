<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Models\Accounting;
use App\Models\BankAccount;
use App\Models\CashAccount;
use App\Models\Ledger;
use App\Services\FinancialYearService;
use App\Services\GstReturnService;

final class AccountingApiController extends ApiController
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'accounts.view');

        $date = trim((string) $request->input('date', date('Y-m-d')));
        $from = trim((string) $request->input('from', date('Y-m-01')));
        $to = trim((string) $request->input('to', date('Y-m-d')));

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'cash_accounts' => CashAccount::visible($pdo),
                'bank_accounts' => BankAccount::visible($pdo),
                'day_book' => Accounting::dayBook($pdo, $date),
                'general_ledger' => Accounting::generalLedger($pdo, $from, $to),
                'profit_loss' => Accounting::profitLoss($pdo, $from, $to),
                'balance_sheet' => Accounting::balanceSheet($pdo),
                'customer_ledger' => Ledger::customerLedger($pdo, 0, $from, $to),
                'supplier_ledger' => Ledger::supplierLedger($pdo, 0, $from, $to),
                'permissions' => [
                    'accounts_manage' => Auth::hasPermission($pdo, 'accounts.manage'),
                    'expenses_create' => Auth::hasPermission($pdo, 'expenses.create'),
                    'supplier_payments_create' => Auth::hasPermission($pdo, 'supplier_payments.create'),
                ],
            ],
        ]);
    }

    public function payments(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'accounts.view');

        $from = trim((string) $request->input('from', date('Y-m-01')));
        $to = trim((string) $request->input('to', date('Y-m-d')));

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => Accounting::payments($pdo, $from, $to),
                'from' => $from,
                'to' => $to,
            ],
        ]);
    }

    public function receipts(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'accounts.view');

        $from = trim((string) $request->input('from', date('Y-m-01')));
        $to = trim((string) $request->input('to', date('Y-m-d')));

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => Accounting::receipts($pdo, $from, $to),
                'from' => $from,
                'to' => $to,
            ],
        ]);
    }

    public function gstReturns(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'reports.view');

        $period = trim((string) $request->input('period', date('Y-m')));
        $service = new GstReturnService($pdo);

        $this->jsonResponse([
            'ok' => true,
            'period' => $period,
            'data' => $service->build($period),
        ]);
    }

    public function financialYear(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiAuth();

        $fy = new FinancialYearService();
        $fy->ensure($pdo);
        $current = $fy->current($pdo);

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'current' => $current,
                'years' => $fy->years($pdo),
                'preview' => $fy->preview($pdo, $current),
            ],
        ]);
    }
}
