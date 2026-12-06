<?php
declare(strict_types=1);

namespace App\Models;

use App\Services\FinancialYearService;
use PDO;

final class Ledger
{
    public static function customerLedger(PDO $pdo, int $customerId = 0, string $from = '', string $to = '', ?int $financialYearId = null): array
    {
        $params = [];
        $whereSale = 's.deleted_at IS NULL AND s.status = "completed"';
        $wherePay = 'ct.reference_type = "customer_payment"';
        $whereRet = "sr.status = 'completed'";
        $whereCn = "cn.status = 'issued'";
        if ($customerId > 0) {
            $whereSale .= ' AND s.customer_id = ?'; $params[] = $customerId;
            $wherePay .= ' AND CAST(ct.reference_id AS UNSIGNED) = ?'; $params[] = $customerId;
            $whereRet .= ' AND sr.customer_id = ?'; $params[] = $customerId;
            $whereCn .= ' AND cn.customer_id = ?'; $params[] = $customerId;
        }
        $dateFilterSale = self::dateFilter('DATE(s.sale_date)', $from, $to, $params);
        $dateFilterPay = self::dateFilter('DATE(ct.transaction_date)', $from, $to, $params);
        $dateFilterRet = self::dateFilter('sr.return_date', $from, $to, $params);
        $dateFilterCn = self::dateFilter('cn.note_date', $from, $to, $params);

        $sql = "
            SELECT DATE(s.sale_date) AS entry_date, 'Sale' AS entry_type, s.invoice_no AS reference, COALESCE(NULLIF(s.customer_name,''), c.name) AS party, s.total AS debit, s.paid_amount AS credit, s.balance AS balance_effect
            FROM sales s LEFT JOIN customers c ON c.id=s.customer_id WHERE $whereSale $dateFilterSale
            UNION ALL
            SELECT DATE(ct.transaction_date), 'Receipt', CONCAT('RCT-', ct.id), c.name, 0, ct.amount, -ct.amount
            FROM cash_transactions ct LEFT JOIN customers c ON c.id=CAST(ct.reference_id AS UNSIGNED) WHERE $wherePay $dateFilterPay
            UNION ALL
            SELECT sr.return_date, 'Sales Return', sr.return_no, c.name, 0, sr.total, -sr.total
            FROM sales_returns sr LEFT JOIN customers c ON c.id=sr.customer_id WHERE $whereRet $dateFilterRet
            UNION ALL
            SELECT cn.note_date, 'Credit Note', cn.note_no, c.name, 0, cn.amount, -cn.amount
            FROM credit_notes cn LEFT JOIN customers c ON c.id=cn.customer_id WHERE $whereCn $dateFilterCn
            ORDER BY entry_date DESC, reference DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        /** @var array<int,array<string,mixed>> $rows */
        $rows = $stmt->fetchAll();
        return self::withOpeningRows($pdo, 'customer', $rows, $customerId, $financialYearId);
    }

    public static function supplierLedger(PDO $pdo, int $supplierId = 0, string $from = '', string $to = '', ?int $financialYearId = null): array
    {
        $params = [];
        $wP = 'p.deleted_at IS NULL AND p.status = "received"';
        $wPay = '1=1';
        $wRet = "pr.status = 'completed'";
        if ($supplierId > 0) {
            $wP .= ' AND p.supplier_id=?'; $params[] = $supplierId;
            $wPay .= ' AND p.supplier_id=?'; $params[] = $supplierId;
            $wRet .= ' AND pr.supplier_id=?'; $params[] = $supplierId;
        }
        $dP = self::dateFilter('p.purchase_date', $from, $to, $params);
        $dPay = self::dateFilter('DATE(pp.payment_date)', $from, $to, $params);
        $dRet = self::dateFilter('pr.return_date', $from, $to, $params);
        $sql = "
            SELECT p.purchase_date AS entry_date, 'Purchase' AS entry_type, p.purchase_no AS reference, s.name AS party, p.total AS credit, p.paid_amount AS debit, p.balance AS balance_effect
            FROM purchases p LEFT JOIN suppliers s ON s.id=p.supplier_id WHERE $wP $dP
            UNION ALL
            SELECT DATE(pp.payment_date), 'Payment', CONCAT('PMT-', pp.id), s.name, 0, pp.amount, -pp.amount
            FROM purchase_payments pp JOIN purchases p ON p.id=pp.purchase_id LEFT JOIN suppliers s ON s.id=p.supplier_id WHERE $wPay $dPay
            UNION ALL
            SELECT pr.return_date, 'Purchase Return', pr.return_no, s.name, pr.total, 0, -pr.total
            FROM purchase_returns pr LEFT JOIN suppliers s ON s.id=pr.supplier_id WHERE $wRet $dRet
            ORDER BY entry_date DESC, reference DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        /** @var array<int,array<string,mixed>> $rows */
        $rows = $stmt->fetchAll();
        return self::withOpeningRows($pdo, 'supplier', $rows, $supplierId, $financialYearId);
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private static function withOpeningRows(PDO $pdo, string $type, array $rows, int $entityId, ?int $financialYearId): array
    {
        $service = new FinancialYearService();
        $fyId = $financialYearId ?? (int) $service->current($pdo)['id'];
        $prefix = [];
        foreach ($service->openingRows($pdo, $type, $fyId, $entityId) as $opening) {
            $amount = round((float) $opening['opening_balance'], 2);
            $debit = 0.0;
            $credit = 0.0;
            if ($type === 'customer') {
                if ($amount > 0) { $debit = $amount; } elseif ($amount < 0) { $credit = abs($amount); }
            } else {
                if ($amount > 0) { $credit = $amount; } elseif ($amount < 0) { $debit = abs($amount); }
            }
            $prefix[] = [
                'entry_date' => $opening['start_date'],
                'entry_type' => 'Opening Balance',
                'reference' => 'OPEN-' . (string) $opening['label'],
                'party' => (string) $opening['party_name'],
                'debit' => $debit,
                'credit' => $credit,
                'balance_effect' => $amount,
            ];
        }
        return array_merge($prefix, $rows);
    }

    private static function dateFilter(string $col, string $from, string $to, array &$params): string
    {
        $sql = '';
        if ($from !== '') { $sql .= " AND $col >= ?"; $params[] = $from; }
        if ($to !== '') { $sql .= " AND $col <= ?"; $params[] = $to; }
        return $sql;
    }
}
