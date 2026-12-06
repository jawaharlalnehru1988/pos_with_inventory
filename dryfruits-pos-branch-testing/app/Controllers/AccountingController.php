<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Models\Accounting;
use App\Services\FinancialYearService;

final class AccountingController extends Controller
{
    public function payments(Request $request): void
    {
        $pdo = $this->db(); $this->authorize($pdo, 'reports.view');
        [$from,$to] = $this->range($request, $pdo);
        $this->view('accounting/payments', $this->pageData($pdo, 'Payments', 'payments', ['rows'=>Accounting::payments($pdo,$from,$to),'from'=>$from,'to'=>$to]));
    }
    public function receipts(Request $request): void
    {
        $pdo = $this->db(); $this->authorize($pdo, 'reports.view');
        [$from,$to] = $this->range($request, $pdo);
        $this->view('accounting/receipts', $this->pageData($pdo, 'Receipts', 'receipts', ['rows'=>Accounting::receipts($pdo,$from,$to),'from'=>$from,'to'=>$to]));
    }
    public function dayBook(Request $request): void
    {
        $pdo = $this->db(); $this->authorize($pdo, 'reports.view');
        $date = trim((string)$request->input('date', date('Y-m-d')));
        $rows = Accounting::dayBook($pdo, $date);
        $in=0.0; $out=0.0; foreach($rows as $r){ $in+=(float)$r['amount_in']; $out+=(float)$r['amount_out']; }
        $this->view('accounting/day_book', $this->pageData($pdo, 'Day Book', 'day-book', ['rows'=>$rows,'date'=>$date,'totalIn'=>$in,'totalOut'=>$out]));
    }
    public function generalLedger(Request $request): void
    {
        $pdo = $this->db(); $this->authorize($pdo, 'reports.view');
        [$from,$to] = $this->range($request, $pdo);
        $this->view('accounting/general_ledger', $this->pageData($pdo, 'General Ledger', 'general-ledger', ['rows'=>Accounting::generalLedger($pdo,$from,$to),'from'=>$from,'to'=>$to]));
    }
    public function profitLoss(Request $request): void
    {
        $pdo = $this->db(); $this->authorize($pdo, 'reports.view');
        [$from,$to] = $this->range($request, $pdo);
        $this->view('accounting/profit_loss', $this->pageData($pdo, 'Profit and Loss', 'profit-loss', ['report'=>Accounting::profitLoss($pdo,$from,$to),'from'=>$from,'to'=>$to]));
    }
    public function balanceSheet(Request $request): void
    {
        $pdo = $this->db(); $this->authorize($pdo, 'reports.view');
        $this->view('accounting/balance_sheet', $this->pageData($pdo, 'Balance Sheet', 'balance-sheet', ['report'=>Accounting::balanceSheet($pdo)]));
    }
    private function range(Request $request, \PDO $pdo): array
    {
        $from = trim((string) $request->input('from', ''));
        $to = trim((string) $request->input('to', ''));
        if ($from === '' && $to === '') {
            $year = (new FinancialYearService())->current($pdo);
            return [(string) $year['start_date'], (string) $year['end_date']];
        }
        return [$from, $to];
    }
}
