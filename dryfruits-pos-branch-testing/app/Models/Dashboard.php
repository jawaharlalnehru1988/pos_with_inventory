<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Dashboard
{
    public static function stats(PDO $pdo): array
    {
        // Cost is stored per base unit (for example per kg), while sale_items.quantity
        // is in the sold unit (for example one 100 g pack). Always multiply cost by
        // base_quantity and compare it with ex-GST taxable_value, not unit_price.
        $sql = 'SELECT
            (SELECT COALESCE(SUM(total),0) FROM sales WHERE deleted_at IS NULL AND DATE(sale_date)=CURDATE() AND status="completed") AS today_sales,
            (SELECT COALESCE(SUM(total),0) FROM purchases WHERE deleted_at IS NULL AND DATE(purchase_date)=CURDATE() AND status="received") AS today_purchase,
            (SELECT COALESCE(SUM(amount),0) FROM expenses WHERE DATE(expense_date)=CURDATE()) AS today_expenses,
            ((SELECT COALESCE(SUM(si.taxable_value - si.cost_price * si.base_quantity),0)
                FROM sale_items si JOIN sales s ON s.id=si.sale_id
               WHERE s.deleted_at IS NULL AND s.status="completed")
             -
             (SELECT COALESCE(SUM((sri.total - sri.tax_amount) - si.cost_price * sri.base_quantity),0)
                FROM sales_return_items sri
                JOIN sales_returns sr ON sr.id=sri.sales_return_id
                JOIN sale_items si ON si.id=sri.sale_item_id
               WHERE sr.status="completed")) AS gross_profit,
            (SELECT COALESCE(SUM(e.amount + e.gst_amount),0) FROM expenses e WHERE e.status="posted") AS total_expenses,
            (SELECT COUNT(*) FROM customers) AS total_customers,
            (SELECT COUNT(*) FROM suppliers) AS total_suppliers,
            (SELECT COUNT(*) FROM products WHERE status=1 AND stock_qty <= min_stock) AS low_stock,
            (SELECT COUNT(*) FROM stock_batches WHERE quantity > 0 AND expiry_date IS NOT NULL
              AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)) AS expiring_batches,
            (SELECT COALESCE(SUM(current_balance),0) FROM cash_accounts) AS account_balance,
            (SELECT COALESCE(SUM(sp.amount),0) FROM sale_payments sp JOIN sales s ON s.id=sp.sale_id
              WHERE s.deleted_at IS NULL AND sp.payment_method="upi" AND DATE(sp.paid_at)=CURDATE()) AS upi_today,
            (SELECT COALESCE(SUM(balance),0) FROM sales WHERE deleted_at IS NULL AND status="completed" AND balance > 0) AS customer_outstanding';

        $row = $pdo->query($sql)->fetch() ?: [];
        $gross = (float) ($row['gross_profit'] ?? 0);
        $expenses = (float) ($row['total_expenses'] ?? 0);
        $row['net_profit'] = round($gross - $expenses, 2);
        return $row;
    }

    public static function weeklySales(PDO $pdo): array
    {
        $stmt = $pdo->query(
            'SELECT DATE(sale_date) AS day, COALESCE(SUM(total),0) AS amount
             FROM sales
             WHERE deleted_at IS NULL AND status="completed" AND sale_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
             GROUP BY DATE(sale_date) ORDER BY day'
        );
        $rows = $stmt->fetchAll();
        $byDay = [];
        foreach ($rows as $r) {
            $byDay[(string) $r['day']] = (float) $r['amount'];
        }

        $out = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = date('Y-m-d', strtotime('-' . $i . ' days'));
            $out[] = ['day' => $day, 'label' => date('D d M', strtotime($day)), 'amount' => round($byDay[$day] ?? 0, 2)];
        }
        return $out;
    }

    public static function saleMix(PDO $pdo): array
    {
        $rows = $pdo->query(
            'SELECT sale_type, COALESCE(SUM(total),0) AS amount
             FROM sales WHERE deleted_at IS NULL AND status="completed"
             AND YEAR(sale_date)=YEAR(CURDATE()) AND MONTH(sale_date)=MONTH(CURDATE())
             GROUP BY sale_type'
        )->fetchAll();
        $mix = ['retail' => 0.0, 'wholesale' => 0.0];
        foreach ($rows as $r) {
            $key = (string) $r['sale_type'] === 'wholesale' ? 'wholesale' : 'retail';
            $mix[$key] = (float) $r['amount'];
        }
        return $mix;
    }

    public static function topProducts(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT si.product_name, SUM(si.quantity) AS qty, SUM(si.total) AS amount
             FROM sale_items si JOIN sales s ON s.id=si.sale_id
             WHERE s.deleted_at IS NULL AND s.status="completed"
             GROUP BY si.product_name ORDER BY amount DESC LIMIT 5'
        )->fetchAll();
    }

    public static function recentSales(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT invoice_no, sale_date, sale_type, total, status FROM sales WHERE deleted_at IS NULL ORDER BY id DESC LIMIT 6'
        )->fetchAll();
    }

    public static function recentPurchases(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT purchase_no, purchase_date, total, status FROM purchases WHERE deleted_at IS NULL ORDER BY id DESC LIMIT 6'
        )->fetchAll();
    }

    public static function lowStock(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT name, stock_qty, min_stock FROM products WHERE status=1 AND stock_qty <= min_stock ORDER BY stock_qty LIMIT 8'
        )->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function negativeStock(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT name, sku, stock_qty, min_stock FROM products
             WHERE status = 1 AND stock_qty < -0.00001
             ORDER BY stock_qty ASC LIMIT 12'
        )->fetchAll();
    }

    public static function expiring(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT b.batch_no, b.expiry_date, b.quantity, p.name AS product_name
             FROM stock_batches b JOIN products p ON p.id=b.product_id
             WHERE b.quantity > 0 AND b.expiry_date IS NOT NULL
             AND b.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
             ORDER BY b.expiry_date LIMIT 8'
        )->fetchAll();
    }
}
