<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Unified reporting queries used by report screens and exports.
 */
final class Report
{
    /** Completed, non-deleted sales in the optional date range. */
    public static function sales(PDO $pdo, string $from = '', string $to = ''): array
    {
        return self::billReport($pdo, $from, $to, 'all');
    }

    /** Received, non-deleted purchase bills in the optional date range. */
    public static function purchases(PDO $pdo, string $from = '', string $to = ''): array
    {
        return self::billReport($pdo, $from, $to, 'purchase');
    }

    /** Retail sales only. */
    public static function retailSales(PDO $pdo, string $from = '', string $to = ''): array
    {
        return self::billReport($pdo, $from, $to, 'retail');
    }

    /** Wholesale sales only. */
    public static function wholesaleSales(PDO $pdo, string $from = '', string $to = ''): array
    {
        return self::billReport($pdo, $from, $to, 'wholesale');
    }

    /** Sale and purchase quantities/values grouped by product. */
    public static function products(PDO $pdo, string $from = '', string $to = ''): array
    {
        $params = [];
        $saleDate = self::df('DATE(s.sale_date)', $from, $to, $params);
        $purchaseDate = self::df('p.purchase_date', $from, $to, $params);
        $sql = "SELECT pr.name AS product, COALESCE(pr.sku, '') AS sku,
                       COALESCE(u.name, '') AS unit, pr.stock_qty AS stock,
                       COALESCE(sa.sale_qty, 0) AS sale_qty,
                       COALESCE(sa.sale_value, 0) AS sale_value,
                       COALESCE(pu.purchase_qty, 0) AS purchase_qty,
                       COALESCE(pu.purchase_value, 0) AS purchase_value
                FROM products pr
                LEFT JOIN units u ON u.id = pr.base_unit_id
                LEFT JOIN (
                    SELECT si.product_id, SUM(si.base_quantity) AS sale_qty, SUM(si.total) AS sale_value
                    FROM sale_items si
                    JOIN sales s ON s.id = si.sale_id
                    WHERE s.deleted_at IS NULL AND s.status = 'completed' $saleDate
                    GROUP BY si.product_id
                ) sa ON sa.product_id = pr.id
                LEFT JOIN (
                    SELECT pi.product_id, SUM(pi.base_quantity) AS purchase_qty, SUM(pi.total) AS purchase_value
                    FROM purchase_items pi
                    JOIN purchases p ON p.id = pi.purchase_id
                    WHERE p.deleted_at IS NULL AND p.status = 'received' $purchaseDate
                    GROUP BY pi.product_id
                ) pu ON pu.product_id = pr.id
                ORDER BY pr.name";
        $rows = [];
        foreach (self::fetch($pdo, $sql, $params) as $r) {
            $rows[] = [
                'product' => self::text($r['product']),
                'sku' => self::text($r['sku']),
                'unit' => self::text($r['unit']),
                'stock' => self::qty($r['stock']),
                'sale_qty' => self::qty($r['sale_qty']),
                'sale_value' => self::money($r['sale_value']),
                'purchase_qty' => self::qty($r['purchase_qty']),
                'purchase_value' => self::money($r['purchase_value']),
            ];
        }
        $totals = self::sumKeys(
            $rows,
            ['sale_value', 'purchase_value'],
            ['stock', 'sale_qty', 'purchase_qty']
        );
        return [
            'rows' => $rows,
            'totals' => $totals,
            'chart' => self::rowChart($rows, 'product', 'sale_value', 'Sales by Product'),
        ];
    }

    /** Gross margin per product sold on completed bills, net of returns and GST. */
    public static function profit(PDO $pdo, string $from = '', string $to = ''): array
    {
        $params = [];
        $dateSql = self::df('DATE(s.sale_date)', $from, $to, $params);
        $unitCostInclSql = "CASE
                                WHEN pi.id IS NOT NULL AND pi.base_quantity > 0
                                    THEN (pi.total / pi.base_quantity)
                                ELSE si.cost_price * (1 + COALESCE(p.gst_percent, 0) / 100)
                            END";
        $sql = "SELECT COALESCE(NULLIF(si.product_name, ''), 'Unknown') AS product,
                       COALESCE(si.sku, '') AS sku,
                       SUM(si.quantity) AS qty,
                       SUM(si.total) - COALESCE(SUM(ret.return_revenue), 0) AS revenue,
                       SUM(($unitCostInclSql) * si.base_quantity) - COALESCE(SUM(($unitCostInclSql) * COALESCE(ret.return_base_qty, 0)), 0) AS cost
                FROM sale_items si
                JOIN sales s ON s.id = si.sale_id
                LEFT JOIN stock_batches sb ON sb.id = si.batch_id
                LEFT JOIN purchase_items pi ON pi.id = sb.purchase_item_id
                LEFT JOIN products p ON p.id = si.product_id
                LEFT JOIN (
                    SELECT sri.sale_item_id,
                           SUM(sri.total) AS return_revenue,
                           SUM(sri.base_quantity) AS return_base_qty
                    FROM sales_return_items sri
                    JOIN sales_returns sr ON sr.id = sri.sales_return_id
                    WHERE sr.status = 'completed'
                    GROUP BY sri.sale_item_id
                ) ret ON ret.sale_item_id = si.id
                WHERE s.deleted_at IS NULL AND s.status = 'completed' $dateSql
                GROUP BY si.product_id, si.product_name, si.sku
                ORDER BY revenue DESC, product ASC";
        $rows = [];
        foreach (self::fetch($pdo, $sql, $params) as $r) {
            $revenue = self::money($r['revenue']);
            $cost = self::money($r['cost']);
            $profit = self::money($revenue - $cost);
            $rows[] = [
                'product' => self::text($r['product']),
                'sku' => self::text($r['sku']),
                'qty' => self::qty($r['qty']),
                'revenue' => $revenue,
                'cost' => $cost,
                'profit' => $profit,
                'margin' => self::money($revenue > 0 ? ($profit / $revenue) * 100 : 0),
            ];
        }
        $totals = self::sumKeys($rows, ['revenue', 'cost', 'profit'], ['qty']);
        $totals['margin'] = self::money(
            $totals['revenue'] > 0 ? ($totals['profit'] / $totals['revenue']) * 100 : 0
        );
        return [
            'rows' => $rows,
            'totals' => $totals,
            'chart' => self::rowChart($rows, 'product', 'profit', 'Profit by Product'),
        ];
    }

    /** Bill-wise profit and loss: Sales (incl. GST) - Purchase (incl. GST). */
    public static function billProfit(PDO $pdo, string $from = '', string $to = ''): array
    {
        $params = [];
        $dateSql = self::df('DATE(s.sale_date)', $from, $to, $params);
        $unitCostInclSql = "CASE
                                WHEN pi.id IS NOT NULL AND pi.base_quantity > 0
                                    THEN (pi.total / pi.base_quantity)
                                ELSE si.cost_price * (1 + COALESCE(p.gst_percent, 0) / 100)
                            END";
        $sql = "SELECT s.id,
                       s.invoice_no,
                       DATE(s.sale_date) AS sale_date,
                       COALESCE(NULLIF(s.customer_name, ''), 'Walk-in Customer') AS customer,
                       s.sale_type,
                       SUM(si.quantity) AS items,
                       SUM(si.total) - COALESCE(SUM(ret.return_revenue), 0) AS revenue,
                       SUM(($unitCostInclSql) * si.base_quantity) - COALESCE(SUM(($unitCostInclSql) * COALESCE(ret.return_base_qty, 0)), 0) AS cost
                FROM sales s
                JOIN sale_items si ON si.sale_id = s.id
                LEFT JOIN stock_batches sb ON sb.id = si.batch_id
                LEFT JOIN purchase_items pi ON pi.id = sb.purchase_item_id
                LEFT JOIN products p ON p.id = si.product_id
                LEFT JOIN (
                    SELECT sri.sale_item_id,
                           SUM(sri.total) AS return_revenue,
                           SUM(sri.base_quantity) AS return_base_qty
                    FROM sales_return_items sri
                    JOIN sales_returns sr ON sr.id = sri.sales_return_id
                    WHERE sr.status = 'completed'
                    GROUP BY sri.sale_item_id
                ) ret ON ret.sale_item_id = si.id
                WHERE s.deleted_at IS NULL AND s.status = 'completed' $dateSql
                GROUP BY s.id, s.invoice_no, DATE(s.sale_date), s.customer_name, s.sale_type
                ORDER BY s.sale_date DESC, s.id DESC";
        $rows = [];
        foreach (self::fetch($pdo, $sql, $params) as $r) {
            $revenue = self::money($r['revenue']);
            $cost = self::money($r['cost']);
            $profit = self::money($revenue - $cost);
            $status = $profit > 0 ? 'Profit' : ($profit < 0 ? 'Loss' : 'Break-even');
            $rows[] = [
                'invoice_no' => self::text($r['invoice_no']),
                'date' => self::text($r['sale_date']),
                'customer' => self::text($r['customer']),
                'sale_type' => ucfirst(self::text($r['sale_type'] ?: 'retail')),
                'items' => self::qty($r['items']),
                'revenue' => $revenue,
                'cost' => $cost,
                'profit' => $profit,
                'margin' => self::money($revenue > 0 ? ($profit / $revenue) * 100 : 0),
                'status' => $status,
            ];
        }
        $totals = self::sumKeys($rows, ['revenue', 'cost', 'profit'], ['items']);
        $totals['margin'] = self::money(
            $totals['revenue'] > 0 ? ($totals['profit'] / $totals['revenue']) * 100 : 0
        );
        return [
            'rows' => $rows,
            'totals' => $totals,
            'chart' => self::rowChart($rows, 'invoice_no', 'profit', 'Profit / Loss by Bill'),
        ];
    }

    /** Current stock valuation from purchase batches. */
    public static function inventory(PDO $pdo, string $from = '', string $to = ''): array
    {
        $sql = "SELECT pr.name AS product, COALESCE(pr.sku, '') AS sku,
                       COALESCE(u.name, '') AS unit,
                       COALESCE(SUM(sb.quantity), 0) AS qty,
                       COALESCE(SUM(sb.quantity * sb.purchase_price), 0) AS value,
                       pr.purchase_price AS fallback_cost
                FROM products pr
                JOIN units u ON u.id = pr.base_unit_id
                LEFT JOIN stock_batches sb ON sb.product_id = pr.id
                GROUP BY pr.id, pr.name, pr.sku, u.name, pr.purchase_price
                ORDER BY pr.name";
        $rows = [];
        foreach (self::fetch($pdo, $sql, []) as $r) {
            $qty = self::qty($r['qty']);
            $value = self::money($r['value']);
            $rows[] = [
                'product' => self::text($r['product']),
                'sku' => self::text($r['sku']),
                'unit' => self::text($r['unit']),
                'qty' => $qty,
                'avg_cost' => self::money($qty != 0 ? $value / $qty : (float) $r['fallback_cost']),
                'value' => $value,
            ];
        }
        $totals = self::sumKeys($rows, ['value'], ['qty']);
        $totals['avg_cost'] = self::money(
            $totals['qty'] != 0 ? $totals['value'] / $totals['qty'] : 0
        );
        return [
            'rows' => $rows,
            'totals' => $totals,
            'chart' => self::rowChart($rows, 'product', 'value', 'Stock Value by Product'),
        ];
    }

    /** Output and input GST grouped by type and rate. */
    public static function gst(PDO $pdo, string $from = '', string $to = ''): array
    {
        $params = [];
        $saleDate = self::df('DATE(s.sale_date)', $from, $to, $params);
        $purchaseDate = self::df('p.purchase_date', $from, $to, $params);
        $sql = "SELECT g.type, g.rate, SUM(g.taxable) AS taxable, SUM(g.cgst) AS cgst,
                       SUM(g.sgst) AS sgst, SUM(g.igst) AS igst, SUM(g.total) AS total
                FROM (
                    SELECT 'sale' AS type,
                           CASE WHEN si.igst_rate > 0 THEN si.igst_rate
                                ELSE (si.cgst_rate + si.sgst_rate) END AS rate,
                           si.taxable_value AS taxable, si.cgst_amount AS cgst,
                           si.sgst_amount AS sgst, si.igst_amount AS igst, si.total AS total
                    FROM sale_items si
                    JOIN sales s ON s.id = si.sale_id
                    WHERE s.deleted_at IS NULL AND s.status = 'completed' $saleDate
                    UNION ALL
                    SELECT 'purchase' AS type,
                           CASE WHEN pi.igst_rate > 0 THEN pi.igst_rate
                                ELSE (pi.cgst_rate + pi.sgst_rate) END AS rate,
                           pi.taxable_value AS taxable, pi.cgst_amount AS cgst,
                           pi.sgst_amount AS sgst, pi.igst_amount AS igst, pi.total AS total
                    FROM purchase_items pi
                    JOIN purchases p ON p.id = pi.purchase_id
                    WHERE p.deleted_at IS NULL AND p.status = 'received' $purchaseDate
                ) g
                GROUP BY g.type, g.rate
                ORDER BY g.type, g.rate";
        $rows = [];
        $pairs = [];
        foreach (self::fetch($pdo, $sql, $params) as $r) {
            $total = self::money($r['total']);
            $rate = self::qty($r['rate']);
            $rows[] = [
                'type' => self::text($r['type']),
                'rate' => $rate,
                'taxable' => self::money($r['taxable']),
                'cgst' => self::money($r['cgst']),
                'sgst' => self::money($r['sgst']),
                'igst' => self::money($r['igst']),
                'total' => $total,
            ];
            $pairs[] = [self::text($r['type']) . ' ' . $rate . '%', $total];
        }
        $totals = self::sumKeys($rows, ['taxable', 'cgst', 'sgst', 'igst', 'total']);
        return [
            'rows' => $rows,
            'totals' => $totals,
            'chart' => self::pairsChart($pairs, 'GST by Rate'),
        ];
    }

    /** Posted expenses grouped by category. */
    public static function expenses(PDO $pdo, string $from = '', string $to = ''): array
    {
        $params = [];
        $dateSql = self::df('e.expense_date', $from, $to, $params);
        $sql = "SELECT COALESCE(NULLIF(ec.name, ''), 'Uncategorised') AS category,
                       COUNT(*) AS entries, SUM(e.amount) AS amount,
                       SUM(e.gst_amount) AS gst, SUM(e.amount + e.gst_amount) AS total
                FROM expenses e
                LEFT JOIN expense_categories ec ON ec.id = e.category_id
                WHERE e.status = 'posted' $dateSql
                GROUP BY category
                ORDER BY total DESC, category ASC";
        $rows = [];
        foreach (self::fetch($pdo, $sql, $params) as $r) {
            $rows[] = [
                'category' => self::text($r['category']),
                'entries' => (int) $r['entries'],
                'amount' => self::money($r['amount']),
                'gst' => self::money($r['gst']),
                'total' => self::money($r['total']),
            ];
        }
        $totals = self::sumKeys($rows, ['amount', 'gst', 'total']);
        $totals['entries'] = (int) array_sum(array_column($rows, 'entries'));
        return [
            'rows' => $rows,
            'totals' => $totals,
            'chart' => self::rowChart($rows, 'category', 'total', 'Expenses by Category'),
        ];
    }

    /** Customer balances with their sales, returns, credit notes and receipts. */
    public static function customerOutstanding(PDO $pdo, string $from = '', string $to = ''): array
    {
        $sql = "SELECT c.name AS customer, COALESCE(c.phone, '') AS phone,
                       COALESCE((SELECT SUM(s.total) FROM sales s
                                 WHERE s.customer_id = c.id AND s.deleted_at IS NULL
                                   AND s.status = 'completed'), 0) AS sales,
                       COALESCE((SELECT SUM(sr.total) FROM sales_returns sr
                                 WHERE sr.customer_id = c.id AND sr.status = 'completed'), 0) AS returns_total,
                       COALESCE((SELECT SUM(cn.amount) FROM credit_notes cn
                                 WHERE cn.customer_id = c.id AND cn.status = 'issued'), 0) AS credit_notes,
                       COALESCE((SELECT SUM(ct.amount) FROM cash_transactions ct
                                 LEFT JOIN sales s ON s.id = CAST(ct.reference_id AS UNSIGNED)
                                 WHERE ct.direction = 'in'
                                   AND (
                                       (ct.reference_type = 'customer_payment' AND CAST(ct.reference_id AS UNSIGNED) = c.id)
                                       OR (ct.reference_type = 'sale' AND s.customer_id = c.id AND s.deleted_at IS NULL)
                                   )), 0) AS receipts,
                       COALESCE(c.balance, 0) AS outstanding
                FROM customers c
                ORDER BY outstanding DESC, c.name ASC";
        $rows = [];
        foreach (self::fetch($pdo, $sql, []) as $r) {
            $rows[] = [
                'customer' => self::text($r['customer']),
                'phone' => self::text($r['phone']),
                'sales' => self::money($r['sales']),
                'returns' => self::money($r['returns_total']),
                'credit_notes' => self::money($r['credit_notes']),
                'receipts' => self::money($r['receipts']),
                'outstanding' => self::money($r['outstanding']),
            ];
        }
        $totals = self::sumKeys($rows, ['sales', 'returns', 'credit_notes', 'receipts', 'outstanding']);
        return [
            'rows' => $rows,
            'totals' => $totals,
            'chart' => self::rowChart($rows, 'customer', 'outstanding', 'Customer Outstanding'),
        ];
    }

    /** Supplier balances with their purchases, returns and payments. */
    public static function supplierOutstanding(PDO $pdo, string $from = '', string $to = ''): array
    {
        $sql = "SELECT s.name AS supplier, COALESCE(s.phone, '') AS phone,
                       COALESCE((SELECT SUM(p.total) FROM purchases p
                                 WHERE p.supplier_id = s.id AND p.deleted_at IS NULL
                                   AND p.status = 'received'), 0) AS purchases,
                       COALESCE((SELECT SUM(pr.total) FROM purchase_returns pr
                                 WHERE pr.supplier_id = s.id AND pr.status = 'completed'), 0) AS returns_total,
                       COALESCE((SELECT SUM(pp.amount) FROM purchase_payments pp
                                 JOIN purchases p ON p.id = pp.purchase_id
                                 WHERE p.supplier_id = s.id AND p.deleted_at IS NULL
                                   AND p.status = 'received'), 0) AS payments,
                       COALESCE(s.balance, 0) AS outstanding
                FROM suppliers s
                ORDER BY outstanding DESC, s.name ASC";
        $rows = [];
        foreach (self::fetch($pdo, $sql, []) as $r) {
            $rows[] = [
                'supplier' => self::text($r['supplier']),
                'phone' => self::text($r['phone']),
                'purchases' => self::money($r['purchases']),
                'returns' => self::money($r['returns_total']),
                'payments' => self::money($r['payments']),
                'outstanding' => self::money($r['outstanding']),
            ];
        }
        $totals = self::sumKeys($rows, ['purchases', 'returns', 'payments', 'outstanding']);
        return [
            'rows' => $rows,
            'totals' => $totals,
            'chart' => self::rowChart($rows, 'supplier', 'outstanding', 'Supplier Outstanding'),
        ];
    }

    /** Cash receipts and payments in the optional date range. */
    public static function cashFlow(PDO $pdo, string $from = '', string $to = ''): array
    {
        $params = [];
        $dateSql = self::df('DATE(ct.transaction_date)', $from, $to, $params);
        $sql = "SELECT DATE(ct.transaction_date) AS entry_date, ct.direction AS direction,
                       CASE ct.reference_type
                           WHEN 'sale' THEN 'Sale'
                           WHEN 'purchase' THEN 'Purchase'
                           WHEN 'expense' THEN 'Expense'
                           WHEN 'customer_payment' THEN 'Customer Payment'
                           WHEN 'supplier_payment' THEN 'Supplier Payment'
                           WHEN 'cash_deposit' THEN 'Deposit to Bank'
                           WHEN 'bank_withdrawal' THEN 'Withdraw to Cash'
                           ELSE COALESCE(NULLIF(ct.reference_type, ''), 'Other')
                       END AS source,
                       COALESCE(NULLIF(ct.reference_id, ''), COALESCE(ct.description, ''), '') AS reference,
                       COALESCE(ca.name, '') AS account, ct.amount AS amount
                FROM cash_transactions ct
                LEFT JOIN cash_accounts ca ON ca.id = ct.account_id
                WHERE 1 = 1 $dateSql
                ORDER BY entry_date DESC, ct.id DESC";
        $rows = [];
        foreach (self::fetch($pdo, $sql, $params) as $r) {
            $rows[] = [
                'date' => self::text($r['entry_date']),
                'direction' => self::text($r['direction']),
                'source' => self::text($r['source']),
                'reference' => self::text($r['reference']),
                'account' => self::text($r['account']),
                'amount' => self::money($r['amount']),
            ];
        }
        $totals = self::sumKeys($rows, ['amount']);
        $inflow = 0.0;
        $outflow = 0.0;
        foreach ($rows as $row) {
            if ($row['direction'] === 'in') {
                $inflow += $row['amount'];
            } else {
                $outflow += $row['amount'];
            }
        }
        $totals['inflow'] = self::money($inflow);
        $totals['outflow'] = self::money($outflow);
        $totals['net'] = self::money($inflow - $outflow);
        return [
            'rows' => $rows,
            'totals' => $totals,
            'chart' => self::dateChart($rows, 'amount', 'Cash Flow'),
        ];
    }

    /**
     * Shared bill listing for sales, purchases and their sub-types.
     *
     * @return array{rows:array<int,array<string,mixed>>,totals:array<string,float|int|string>,chart:array<string,mixed>}
     */
    private static function billReport(PDO $pdo, string $from, string $to, string $kind): array
    {
        $params = [];
        if ($kind === 'purchase') {
            $dateSql = self::df('p.purchase_date', $from, $to, $params);
            $sql = "SELECT p.purchase_date AS entry_date, p.purchase_no AS reference,
                           COALESCE(NULLIF(sp.name, ''), 'Walk-in Supplier') AS party,
                           'purchase' AS kind, p.subtotal, p.discount_amount AS discount,
                           p.taxable_amount AS taxable,
                           (p.cgst_amount + p.sgst_amount + p.igst_amount) AS gst,
                           p.total, p.paid_amount AS paid, p.balance
                    FROM purchases p
                    LEFT JOIN suppliers sp ON sp.id = p.supplier_id
                    WHERE p.deleted_at IS NULL AND p.status = 'received' $dateSql
                    ORDER BY entry_date DESC, reference DESC";
            $chartLabel = 'Purchases';
        } else {
            $where = '';
            if ($kind !== 'all') {
                $where = ' AND s.sale_type = ?';
                $params[] = $kind;
            }
            $dateSql = self::df('DATE(s.sale_date)', $from, $to, $params);
            $sql = "SELECT DATE(s.sale_date) AS entry_date, s.invoice_no AS reference,
                           COALESCE(NULLIF(s.customer_name, ''), c.name, 'Walk-in Customer') AS party,
                           s.sale_type AS kind, s.subtotal, s.discount_amount AS discount,
                           s.taxable_amount AS taxable,
                           (s.cgst_amount + s.sgst_amount + s.igst_amount) AS gst,
                           s.total, s.paid_amount AS paid, s.balance
                    FROM sales s
                    LEFT JOIN customers c ON c.id = s.customer_id
                    WHERE s.deleted_at IS NULL AND s.status = 'completed' $where $dateSql
                    ORDER BY entry_date DESC, reference DESC";
            $chartLabel = $kind === 'all' ? 'Sales' : ($kind === 'retail' ? 'Retail Sales' : 'Wholesale Sales');
        }
        $rows = [];
        foreach (self::fetch($pdo, $sql, $params) as $r) {
            $rows[] = [
                'date' => self::text($r['entry_date']),
                'reference' => self::text($r['reference']),
                'party' => self::text($r['party']),
                'kind' => self::text($r['kind']),
                'subtotal' => self::money($r['subtotal']),
                'discount' => self::money($r['discount']),
                'taxable' => self::money($r['taxable']),
                'gst' => self::money($r['gst']),
                'total' => self::money($r['total']),
                'paid' => self::money($r['paid']),
                'balance' => self::money($r['balance']),
            ];
        }
        $totals = self::sumKeys(
            $rows,
            ['subtotal', 'discount', 'taxable', 'gst', 'total', 'paid', 'balance']
        );
        $totals['entries'] = count($rows);
        return [
            'rows' => $rows,
            'totals' => $totals,
            'chart' => self::dateChart($rows, 'total', $chartLabel),
        ];
    }

    /** @return array<int,array<string,mixed>> */
    private static function fetch(PDO $pdo, string $sql, array $params): array
    {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->fetchAll();
        return is_array($result) ? $result : [];
    }

    /**
     * Date predicate fragments appended to WHERE clauses, with bound values.
     *
     * @param array<int,mixed> $params
     */
    private static function df(string $col, string $from, string $to, array &$params): string
    {
        $sql = '';
        if ($from !== '') { $sql .= " AND $col >= ?"; $params[] = $from; }
        if ($to !== '') { $sql .= " AND $col <= ?"; $params[] = $to; }
        return $sql;
    }

    /** @param array<int,array<string,mixed>> $rows */
    private static function sumKeys(array $rows, array $moneyKeys, array $qtyKeys = []): array
    {
        $totals = [];
        foreach ($moneyKeys as $key) {
            $totals[$key] = self::money(array_sum(array_column($rows, $key)));
        }
        foreach ($qtyKeys as $key) {
            $totals[$key] = self::qty(array_sum(array_column($rows, $key)));
        }
        return $totals;
    }

    private static function money(mixed $value): float
    {
        return round((float) $value, 2);
    }

    private static function qty(mixed $value): float
    {
        return round((float) $value, 4);
    }

    private static function text(mixed $value): string
    {
        return $value === null ? '' : (string) $value;
    }

    private static function short(string $value, int $max = 24): string
    {
        $value = trim($value);
        if ($value === '') {
            return '-';
        }
        if (function_exists('mb_strlen') && function_exists('mb_substr') && mb_strlen($value, 'UTF-8') > $max) {
            return mb_substr($value, 0, $max - 1, 'UTF-8') . '…';
        }
        return strlen($value) > $max ? substr($value, 0, $max - 1) . '…' : $value;
    }

    /**
     * @param array<int,array{0:string,1:float|int|string}> $pairs
     * @return array{labels:array<int,string>,values:array<int,float>,label:string}
     */
    private static function pairsChart(array $pairs, string $label): array
    {
        $labels = [];
        $values = [];
        foreach ($pairs as $pair) {
            $labels[] = self::short(self::text($pair[0]));
            $values[] = self::money($pair[1]);
        }
        return ['labels' => $labels, 'values' => $values, 'label' => $label];
    }

    /** @param array<int,array<string,mixed>> $rows */
    private static function dateChart(array $rows, string $valueKey, string $label): array
    {
        $buckets = [];
        foreach ($rows as $row) {
            $date = self::text($row['date'] ?? '');
            if ($date === '') {
                continue;
            }
            $buckets[$date] = ($buckets[$date] ?? 0.0) + (float) ($row[$valueKey] ?? 0);
        }
        ksort($buckets);
        $pairs = [];
        foreach ($buckets as $date => $value) {
            $pairs[] = [(string) $date, (float) $value];
        }
        return self::pairsChart($pairs, $label);
    }

    /** @param array<int,array<string,mixed>> $rows */
    private static function rowChart(array $rows, string $labelKey, string $valueKey, string $label): array
    {
        $pairs = [];
        foreach ($rows as $row) {
            $pairs[] = [self::text($row[$labelKey] ?? ''), (float) ($row[$valueKey] ?? 0)];
        }
        return self::pairsChart($pairs, $label);
    }
}
