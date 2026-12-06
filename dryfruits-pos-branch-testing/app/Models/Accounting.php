<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Accounting
{
    public static function payments(PDO $pdo, string $from = '', string $to = ''): array
    {
        $params = []; $d1 = self::df('DATE(pp.payment_date)', $from, $to, $params);
        $d2 = self::df('DATE(e.expense_date)', $from, $to, $params);
        $sql = "SELECT DATE(pp.payment_date) AS entry_date, 'Supplier Payment' AS type, p.purchase_no AS reference, s.name AS party, pp.payment_method, ca.name AS account_name, pp.amount
                FROM purchase_payments pp JOIN purchases p ON p.id=pp.purchase_id LEFT JOIN suppliers s ON s.id=p.supplier_id LEFT JOIN cash_accounts ca ON ca.id=pp.account_id WHERE p.deleted_at IS NULL $d1
                UNION ALL
                SELECT e.expense_date, 'Expense', e.expense_no, COALESCE(s.name,'-'), e.payment_method, ca.name, (e.amount + e.gst_amount)
                FROM expenses e LEFT JOIN suppliers s ON s.id=e.supplier_id LEFT JOIN cash_accounts ca ON ca.id=e.account_id WHERE e.status='posted' $d2
                ORDER BY entry_date DESC, reference DESC";
        $st = $pdo->prepare($sql); $st->execute($params); return $st->fetchAll();
    }

    public static function receipts(PDO $pdo, string $from = '', string $to = ''): array
    {
        $params = []; $d1 = self::df('DATE(sp.paid_at)', $from, $to, $params);
        $d2 = self::df('DATE(ct.transaction_date)', $from, $to, $params);
        $d3 = self::df('i.income_date', $from, $to, $params);
        $sql = "SELECT DATE(sp.paid_at) AS entry_date, 'Sale Receipt' AS type, s.invoice_no AS reference, COALESCE(NULLIF(s.customer_name,''), c.name,'Cash Sales') AS party, sp.payment_method, ca.name AS account_name, sp.amount
                FROM sale_payments sp JOIN sales s ON s.id=sp.sale_id LEFT JOIN customers c ON c.id=s.customer_id LEFT JOIN cash_accounts ca ON ca.id=sp.account_id
                WHERE s.deleted_at IS NULL AND sp.payment_method <> 'credit' $d1
                UNION ALL
                SELECT DATE(ct.transaction_date), 'Customer Payment', CONCAT('RCT-',ct.id), c.name, 'cash', ca.name, ct.amount
                FROM cash_transactions ct LEFT JOIN customers c ON c.id=CAST(ct.reference_id AS UNSIGNED) LEFT JOIN cash_accounts ca ON ca.id=ct.account_id
                WHERE ct.reference_type='customer_payment' $d2
                UNION ALL
                SELECT i.income_date, 'Income', i.income_no, i.source, i.payment_method, ca.name, i.amount
                FROM income i LEFT JOIN cash_accounts ca ON ca.id=i.account_id WHERE i.status='posted' $d3
                ORDER BY entry_date DESC, reference DESC";
        $st = $pdo->prepare($sql); $st->execute($params); return $st->fetchAll();
    }

    public static function dayBook(PDO $pdo, string $date): array
    {
        $params = [$date, $date, $date, $date, $date, $date];
        $sql = "SELECT 'Sale' AS type, invoice_no AS reference, COALESCE(NULLIF(customer_name,''),'Cash Sales') AS party, total AS amount_in, 0 AS amount_out, sale_date AS entry_date
                FROM sales WHERE deleted_at IS NULL AND status='completed' AND DATE(sale_date)=?
                UNION ALL
                SELECT 'Purchase', purchase_no, COALESCE((SELECT name FROM suppliers WHERE id=purchases.supplier_id),'Walk-in Supplier'), 0, total, purchase_date
                FROM purchases WHERE deleted_at IS NULL AND status='received' AND purchase_date=?
                UNION ALL
                SELECT 'Expense', expense_no, description, 0, (amount+gst_amount), expense_date FROM expenses WHERE status='posted' AND expense_date=?
                UNION ALL
                SELECT 'Income', income_no, source, amount, 0, income_date FROM income WHERE status='posted' AND income_date=?
                UNION ALL
                SELECT 'Customer Receipt', CONCAT('RCT-',id), description, amount, 0, DATE(transaction_date) FROM cash_transactions WHERE reference_type='customer_payment' AND DATE(transaction_date)=?
                UNION ALL
                SELECT 'Supplier Payment', CONCAT('PMT-',pp.id), p.purchase_no, 0, pp.amount, DATE(pp.payment_date)
                FROM purchase_payments pp JOIN purchases p ON p.id=pp.purchase_id WHERE p.deleted_at IS NULL AND DATE(pp.payment_date)=?
                ORDER BY entry_date, type, reference";
        $st = $pdo->prepare($sql); $st->execute($params); return $st->fetchAll();
    }

    public static function generalLedger(PDO $pdo, string $from = '', string $to = ''): array
    {
        $params = []; $df = self::df('je.entry_date', $from, $to, $params);
        $sql = "SELECT je.entry_date, je.entry_no, je.description, coa.code, coa.name AS account_name, jel.debit, jel.credit
                FROM journal_entry_lines jel
                JOIN journal_entries je ON je.id=jel.journal_entry_id
                JOIN chart_of_accounts coa ON coa.id=jel.account_id
                WHERE je.status='posted' $df
                ORDER BY je.entry_date DESC, je.id DESC, jel.id ASC";
        $st = $pdo->prepare($sql); $st->execute($params); return $st->fetchAll();
    }

    public static function profitLoss(PDO $pdo, string $from = '', string $to = ''): array
    {
        $paramsS = []; $ds = self::df('DATE(s.sale_date)', $from, $to, $paramsS);
        $paramsC = []; $dc = self::df('DATE(s.sale_date)', $from, $to, $paramsC);
        $paramsR = []; $dr = self::df('sr.return_date', $from, $to, $paramsR);
        $paramsRC = []; $drc = self::df('sr.return_date', $from, $to, $paramsRC);
        $paramsE = []; $de = self::df('e.expense_date', $from, $to, $paramsE);
        $paramsI = []; $di = self::df('i.income_date', $from, $to, $paramsI);

        // Revenue and returns are shown ex-GST; cost is per base unit, not per sold pack.
        $sales = self::scalar($pdo, "SELECT COALESCE(SUM(s.taxable_amount),0) FROM sales s WHERE s.deleted_at IS NULL AND s.status='completed' $ds", $paramsS);
        $soldCogs = self::scalar($pdo, "SELECT COALESCE(SUM(si.cost_price*si.base_quantity),0) FROM sale_items si JOIN sales s ON s.id=si.sale_id WHERE s.deleted_at IS NULL AND s.status='completed' $dc", $paramsC);
        $salesRet = self::scalar($pdo, "SELECT COALESCE(SUM(sri.total - sri.tax_amount),0) FROM sales_return_items sri JOIN sales_returns sr ON sr.id=sri.sales_return_id WHERE sr.status='completed' $dr", $paramsR);
        $returnCogs = self::scalar($pdo, "SELECT COALESCE(SUM(si.cost_price*sri.base_quantity),0) FROM sales_return_items sri JOIN sales_returns sr ON sr.id=sri.sales_return_id JOIN sale_items si ON si.id=sri.sale_item_id WHERE sr.status='completed' $drc", $paramsRC);
        $cogs = round(max(0.0, $soldCogs - $returnCogs), 2);
        $expenses = self::scalar($pdo, "SELECT COALESCE(SUM(e.amount+e.gst_amount),0) FROM expenses e WHERE e.status='posted' $de", $paramsE);
        $otherIncome = self::scalar($pdo, "SELECT COALESCE(SUM(i.amount),0) FROM income i WHERE i.status='posted' $di", $paramsI);
        $gross = round($sales - $salesRet - $cogs, 2);
        $net = round($gross + $otherIncome - $expenses, 2);
        return compact('sales','salesRet','cogs','gross','expenses','otherIncome','net','returnCogs');
    }

    public static function balanceSheet(PDO $pdo): array
    {
        $cash = self::scalar($pdo, 'SELECT COALESCE(SUM(current_balance),0) FROM cash_accounts WHERE is_active=1', []);
        $receivable = self::scalar($pdo, "SELECT COALESCE(SUM(balance),0) FROM customers WHERE status=1", []);
        $inventory = self::scalar($pdo, "SELECT COALESCE(SUM(sb.quantity*sb.purchase_price),0) FROM stock_batches sb", []);
        $payable = self::scalar($pdo, "SELECT COALESCE(SUM(balance),0) FROM suppliers WHERE status=1", []);
        $assets = round($cash + $receivable + $inventory, 2);
        $liabilities = round($payable, 2);
        $equity = round($assets - $liabilities, 2);
        return compact('cash','receivable','inventory','payable','assets','liabilities','equity');
    }

    private static function df(string $col, string $from, string $to, array &$params): string
    {
        $s=''; if($from!==''){ $s.=" AND $col >= ?"; $params[]=$from; } if($to!==''){ $s.=" AND $col <= ?"; $params[]=$to; } return $s;
    }
    private static function scalar(PDO $pdo, string $sql, array $params): float
    { $st=$pdo->prepare($sql); $st->execute($params); return round((float)$st->fetchColumn(), 2); }
}
