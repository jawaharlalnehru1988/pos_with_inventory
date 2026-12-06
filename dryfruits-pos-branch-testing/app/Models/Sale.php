<?php
declare(strict_types=1);

namespace App\Models;

use App\Services\UnitConversionService;
use PDO;
use RuntimeException;

final class Sale
{
    /**
     * @return array<int,array<string,mixed>>
     */
    public static function all(
        PDO $pdo,
        string $saleType = '',
        string $status = 'completed',
        string $paymentStatus = '',
        string $from = '',
        string $to = '',
        int $userId = 0
    ): array
    {
        $sql = self::listSelect() . ' WHERE s.deleted_at IS NULL';
        $params = [];
        self::appendListFilters($pdo, $sql, $params, $saleType, $status, $paymentStatus, $from, $to, $userId);
        $sql .= ' ORDER BY s.sale_date DESC, s.id DESC LIMIT 500';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Totals for the same filters used by all(). Kept in SQL so the summary
     * cards stay correct when the transaction list is capped at 500 rows.
     *
     * @return array{total:float,received:float,balance:float,points:int,count:int}
     */
    public static function summary(
        PDO $pdo,
        string $saleType = '',
        string $status = 'completed',
        string $paymentStatus = '',
        string $from = '',
        string $to = '',
        int $userId = 0
    ): array
    {
        $sql = 'SELECT COUNT(*) AS sale_count,
                        COALESCE(SUM(s.total), 0) AS total_amount,
                        COALESCE(SUM(s.paid_amount), 0) AS received_amount,
                        COALESCE(SUM(COALESCE(s.balance, s.total - s.paid_amount)), 0) AS balance_amount,
                        COALESCE(SUM(s.reward_points_earned), 0) AS reward_points
                 FROM sales s
                 LEFT JOIN customers c ON c.id = s.customer_id
                 WHERE s.deleted_at IS NULL';
        $params = [];
        self::appendListFilters($pdo, $sql, $params, $saleType, $status, $paymentStatus, $from, $to, $userId);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch() ?: [];

        return [
            'total' => round((float) ($row['total_amount'] ?? 0), 2),
            'received' => round((float) ($row['received_amount'] ?? 0), 2),
            'balance' => round((float) ($row['balance_amount'] ?? 0), 2),
            'points' => (int) ($row['reward_points'] ?? 0),
            'count' => (int) ($row['sale_count'] ?? 0),
        ];
    }

    private static function listSelect(): string
    {
        return 'SELECT s.*,
                       COALESCE(NULLIF(s.customer_name, \'\'), c.name, \'Cash Sales\') AS customer_name,
                       COALESCE(NULLIF(s.customer_phone, \'\'), c.phone) AS customer_phone,
                       u.name AS user_name,
                       COALESCE((
                           SELECT COALESCE(ca.name, CONCAT(UPPER(LEFT(sp.payment_method, 1)), SUBSTRING(sp.payment_method, 2)))
                             FROM sale_payments sp
                             LEFT JOIN cash_accounts ca ON ca.id = sp.account_id
                            WHERE sp.sale_id = s.id
                            ORDER BY sp.id
                            LIMIT 1
                       ), CASE WHEN s.payment_status IN (\'unpaid\',\'partial\') THEN \'Credit\' ELSE \'-\' END) AS payment_type
                 FROM sales s
                 LEFT JOIN customers c ON c.id = s.customer_id
                 LEFT JOIN users u ON u.id = s.user_id';
    }

    /**
     * @param array<int,mixed> $params
     */
    private static function appendListFilters(
        PDO $pdo,
        string &$sql,
        array &$params,
        string $saleType,
        string $status,
        string $paymentStatus,
        string $from,
        string $to,
        int $userId
    ): void
    {
        $sql .= \App\Core\BranchContext::scopeWhere($pdo, 's');
        if ($saleType !== '') {
            $sql .= ' AND s.sale_type = ?';
            $params[] = $saleType;
        }
        if ($status !== '') {
            $sql .= ' AND s.status = ?';
            $params[] = $status;
        }
        if ($paymentStatus === 'credit') {
            $sql .= " AND s.payment_status IN ('unpaid','partial')";
        } elseif (in_array($paymentStatus, ['paid', 'partial', 'unpaid'], true)) {
            $sql .= ' AND s.payment_status = ?';
            $params[] = $paymentStatus;
        }
        if ($from !== '') {
            $sql .= ' AND DATE(s.sale_date) >= ?';
            $params[] = $from;
        }
        if ($to !== '') {
            $sql .= ' AND DATE(s.sale_date) <= ?';
            $params[] = $to;
        }
        if ($userId > 0) {
            $sql .= ' AND s.user_id = ?';
            $params[] = $userId;
        }
    }

    /** @return array<string,mixed>|null */
    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT s.*,
                    COALESCE(NULLIF(s.customer_name, \'\'), c.name, \'Cash Sales\') AS customer_name,
                    COALESCE(NULLIF(s.customer_phone, \'\'), c.phone) AS customer_phone,
                    c.gstin AS customer_gstin, c.reward_points AS customer_reward_points,
                    c.state AS customer_state, c.state_code AS customer_state_code, u.name AS user_name
             FROM sales s
             LEFT JOIN customers c ON c.id = s.customer_id
             LEFT JOIN users u ON u.id = s.user_id
             WHERE s.id = ? AND s.deleted_at IS NULL'
            . \App\Core\BranchContext::scopeWhere($pdo, 's') . ' LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<int,array<string,mixed>> */
    public static function items(PDO $pdo, int $saleId): array
    {
        $stmt = $pdo->prepare('SELECT * FROM sale_items WHERE sale_id = ? ORDER BY id');
        $stmt->execute([$saleId]);
        return $stmt->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function payments(PDO $pdo, int $saleId): array
    {
        $stmt = $pdo->prepare(
            'SELECT sp.*, ca.name AS account_name
             FROM sale_payments sp
             LEFT JOIN cash_accounts ca ON ca.id = sp.account_id
             WHERE sp.sale_id = ? ORDER BY sp.id'
        );
        $stmt->execute([$saleId]);
        return $stmt->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function heldBills(PDO $pdo): array
    {
        $stmt = $pdo->prepare(
            'SELECT s.*,
                    COALESCE(NULLIF(s.customer_name, \'\'), c.name, \'Cash Sales\') AS customer_name,
                    COALESCE(NULLIF(s.customer_phone, \'\'), c.phone) AS customer_phone,
                    u.name AS user_name
             FROM sales s
             LEFT JOIN customers c ON c.id = s.customer_id
             LEFT JOIN users u ON u.id = s.user_id
             WHERE s.deleted_at IS NULL AND s.status = ? ORDER BY s.sale_date DESC, s.id DESC'
        );
        $stmt->execute(['held']);
        return $stmt->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function paymentMethods(PDO $pdo): array
    {
        return $pdo->query(
            "SELECT pm.*, ca.id AS default_account_id,
                    CASE pm.code
                        WHEN 'cash' THEN 1
                        WHEN 'upi' THEN 2
                        WHEN 'bank' THEN 3
                        ELSE NULL
                    END AS suggested_account_id
             FROM payment_methods pm
             LEFT JOIN cash_accounts ca
                    ON ca.account_type = CASE pm.code WHEN 'cash' THEN 'cash' WHEN 'upi' THEN 'upi' WHEN 'bank' THEN 'bank' ELSE 'none' END
                   AND ca.is_active = 1
             WHERE pm.is_active = 1
             ORDER BY pm.id"
        )->fetchAll();
    }

    public static function creditAlertCount(PDO $pdo): int
    {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM sales
              WHERE deleted_at IS NULL AND status = 'completed'
                AND payment_status IN ('unpaid','partial')"
        );
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    /** @return array<int,array<string,mixed>> */
    public static function productOptions(PDO $pdo): array
    {
        $rows = $pdo->query(
            'SELECT p.id, p.name, p.sku, p.barcode, p.retail_price, p.wholesale_price,
                    p.gst_percent, p.hsn_code, p.stock_qty, p.best_before,
                    p.category_id, c.name AS category_name,
                    COALESCE((SELECT tr.gst_percent FROM tax_rates tr
                              WHERE tr.hsn_code = p.hsn_code AND tr.status = 1
                              ORDER BY tr.effective_from DESC, tr.id DESC LIMIT 1), p.gst_percent) AS effective_gst,
                    p.label_discount_percent AS item_discount_percent,
                    c.label_discount_percent AS category_discount_percent,
                    u.name AS unit_name, u.symbol AS unit_symbol, u.id AS unit_id
             FROM products p JOIN units u ON u.id = p.base_unit_id
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE p.status = 1 ORDER BY p.name'
        )->fetchAll();

        $gstEnabled = settings_get($pdo, 'gst_enabled', '1') === '1';
        $gstInclusive = settings_get($pdo, 'gst_inclusive_pricing', '0') === '1';
        foreach ($rows as &$row) {
            $packedCounts = Stock::packedPackagesByUnit($pdo, (int) $row['id']);
            $row['units'] = Stock::withPackedPackageCounts(
                UnitConversionService::productUnits($pdo, (int) $row['id']),
                $packedCounts
            );
            $row['packed_packages'] = $packedCounts;
            $factor = ($gstEnabled && !$gstInclusive)
                ? 1 + (float) ($row['effective_gst'] ?? $row['gst_percent'] ?? 0) / 100
                : 1;
            $row['retail_price_incl_gst'] = round((float) $row['retail_price'] * $factor, 2);
            $row['wholesale_price_incl_gst'] = round((float) $row['wholesale_price'] * $factor, 2);
        }
        unset($row);

        return $rows;
    }

    /** @return array<int,array<string,mixed>> */
    public static function searchProducts(PDO $pdo, string $term, string $saleType): array
    {
        $like = '%' . $term . '%';
        $stmt = $pdo->prepare(
            'SELECT p.id, p.name, p.sku, p.barcode, p.retail_price, p.wholesale_price,
                    p.gst_percent, p.hsn_code, p.stock_qty, p.best_before,
                    p.category_id, c.name AS category_name,
                    COALESCE((SELECT tr.gst_percent FROM tax_rates tr
                              WHERE tr.hsn_code = p.hsn_code AND tr.status = 1
                              ORDER BY tr.effective_from DESC, tr.id DESC LIMIT 1), p.gst_percent) AS effective_gst,
                    p.label_discount_percent AS item_discount_percent,
                    c.label_discount_percent AS category_discount_percent,
                    u.name AS unit_name, u.symbol AS unit_symbol, u.id AS unit_id
             FROM products p JOIN units u ON u.id = p.base_unit_id
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE p.status = 1 AND (p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?)
             ORDER BY p.name LIMIT 20'
        );
        $stmt->execute([$like, $like, $like]);
        $rows = $stmt->fetchAll();
        $gstEnabled = settings_get($pdo, 'gst_enabled', '1') === '1';
        $gstInclusive = settings_get($pdo, 'gst_inclusive_pricing', '0') === '1';
        foreach ($rows as &$row) {
            $row['default_price'] = $saleType === 'wholesale'
                ? (float) $row['wholesale_price']
                : (float) $row['retail_price'];
            $factor = ($gstEnabled && !$gstInclusive) ? 1 + (float) ($row['effective_gst'] ?? $row['gst_percent'] ?? 0) / 100 : 1;
            $row['default_price_incl_gst'] = round($row['default_price'] * $factor, 2);
            $row['retail_price_incl_gst'] = round((float) $row['retail_price'] * $factor, 2);
            $row['wholesale_price_incl_gst'] = round((float) $row['wholesale_price'] * $factor, 2);
        }
        unset($row);
        return $rows;
    }

    /** Exact lookup for keyboard-wedge barcode scanners. */
    public static function findByBarcode(PDO $pdo, string $barcode, string $saleType): ?array
    {
        $barcode = trim($barcode);
        if ($barcode === '') {
            return null;
        }

        $wholesale = $saleType === 'wholesale' ? 1 : 0;
        $stmt = $pdo->prepare(
            'SELECT p.id AS product_id, p.name, p.sku, p.barcode,
                    CASE WHEN pu.id IS NOT NULL AND pu.is_base = 0 THEN pu.unit_id ELSE p.base_unit_id END AS unit_id,
                    CASE WHEN pu.id IS NOT NULL AND pu.is_base = 0 THEN su.name ELSE bu.name END AS unit_name,
                    CASE WHEN pu.id IS NOT NULL AND pu.is_base = 0 THEN su.symbol ELSE bu.symbol END AS unit_symbol,
                    CASE WHEN pu.id IS NOT NULL AND pu.is_base = 0 THEN pu.conversion_factor ELSE 1 END AS conversion_factor,
                    p.stock_qty, p.retail_price, p.wholesale_price,
                    p.category_id, c.name AS category_name,
                    p.label_discount_percent AS item_discount_percent,
                    c.label_discount_percent AS category_discount_percent,
                    COALESCE((SELECT tr.gst_percent FROM tax_rates tr
                              WHERE tr.hsn_code = p.hsn_code AND tr.status = 1
                              ORDER BY tr.effective_from DESC, tr.id DESC LIMIT 1), p.gst_percent) AS effective_gst,
                    CASE WHEN COALESCE(p.label_discount_percent, 0) > 0
                         THEN p.label_discount_percent
                         ELSE COALESCE(c.label_discount_percent, 0) END AS discount_percent,
                    CASE
                        WHEN pu.id IS NOT NULL AND pu.is_base = 0 AND ? = 1
                            THEN ROUND(p.wholesale_price * pu.conversion_factor, 2)
                        WHEN pu.id IS NOT NULL AND pu.is_base = 0 AND pu.selling_price > 0
                            THEN pu.selling_price
                        WHEN pu.id IS NOT NULL AND pu.is_base = 0
                            THEN ROUND(p.retail_price * pu.conversion_factor, 2)
                        WHEN ? = 1 THEN p.wholesale_price
                        ELSE p.retail_price
                    END AS default_price,
                    CASE WHEN p.barcode = ? THEN p.barcode ELSE pu.barcode END AS matched_barcode
             FROM products p
             JOIN units bu ON bu.id = p.base_unit_id
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN product_units pu
                    ON pu.barcode = ? AND pu.product_id = p.id AND pu.status = 1
             LEFT JOIN units su ON su.id = pu.unit_id
             WHERE p.status = 1 AND (p.barcode = ? OR pu.id IS NOT NULL)
             ORDER BY CASE WHEN p.barcode = ? THEN 0 ELSE 1 END,
                      CASE WHEN pu.id IS NOT NULL AND pu.is_base = 0 THEN 1 ELSE 0 END,
                      p.id
             LIMIT 1'
        );
        $stmt->execute([$wholesale, $wholesale, $barcode, $barcode, $barcode, $barcode]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $conversion = (float) ($row['conversion_factor'] ?? 0);
        $conversion = $conversion > 0 ? $conversion : 1.0;
        $row['conversion_factor'] = $conversion;
        $row['available_qty'] = round((float) ($row['stock_qty'] ?? 0) / $conversion, 4);
        $row['default_price'] = (float) $row['default_price'];
        $gstEnabled = settings_get($pdo, 'gst_enabled', '1') === '1';
        $gstInclusive = settings_get($pdo, 'gst_inclusive_pricing', '0') === '1';
        $gstFactor = ($gstEnabled && !$gstInclusive)
            ? 1 + (float) ($row['effective_gst'] ?? 0) / 100
            : 1;
        $row['default_price_incl_gst'] = round($row['default_price'] * $gstFactor, 2);
        $row['retail_price_incl_gst'] = round((float) ($row['retail_price'] ?? 0) * $gstFactor, 2);
        $row['wholesale_price_incl_gst'] = round((float) ($row['wholesale_price'] ?? 0) * $gstFactor, 2);
        $row['discount_percent'] = (float) $row['discount_percent'];
        $row['item_discount_percent'] = (float) ($row['item_discount_percent'] ?? 0);
        $row['category_discount_percent'] = (float) ($row['category_discount_percent'] ?? 0);
        $row['category_id'] = (int) ($row['category_id'] ?? 0);
        $row['effective_gst'] = (float) $row['effective_gst'];
        $row['unit_id'] = (int) $row['unit_id'];
        $row['product_id'] = (int) $row['product_id'];
        $packedCounts = Stock::packedPackagesByUnit($pdo, (int) $row['product_id']);
        $row['packed_packages'] = $packedCounts;
        $row['packed_available_qty'] = number_format(
            (float) ($packedCounts[$row['unit_id']]['package_count'] ?? 0),
            4,
            '.',
            ''
        );
        $row['units'] = Stock::withPackedPackageCounts(
            UnitConversionService::productUnits($pdo, (int) $row['product_id']),
            $packedCounts
        );

        return $row;
    }

    public static function nextNumber(PDO $pdo, string $documentType, string $prefixKey, string $defaultPrefix): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', settings_get($pdo, $prefixKey, $defaultPrefix)) ?: $defaultPrefix);
        $prefix = substr($prefix, 0, 10) ?: $defaultPrefix;
        $year = (int) date('Y');

        $pdo->prepare(
            'INSERT IGNORE INTO document_sequences(document_type, prefix, sequence_year, next_number)
             VALUES (?,?,?,1)'
        )->execute([$documentType, $prefix, $year]);

        $stmt = $pdo->prepare(
            'SELECT next_number FROM document_sequences
             WHERE document_type = ? AND prefix = ? AND sequence_year = ? FOR UPDATE'
        );
        $stmt->execute([$documentType, $prefix, $year]);
        $number = max(1, (int) $stmt->fetchColumn());

        $pdo->prepare(
            'UPDATE document_sequences SET next_number = next_number + 1
             WHERE document_type = ? AND prefix = ? AND sequence_year = ?'
        )->execute([$documentType, $prefix, $year]);

        return $prefix . '/' . $year . '/' . str_pad((string) $number, 5, '0', STR_PAD_LEFT);
    }

    /** Read-only preview for bill-entry screens; does not consume a sequence number. */
    public static function nextNumberPreview(PDO $pdo, string $documentType, string $prefixKey, string $defaultPrefix): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', settings_get($pdo, $prefixKey, $defaultPrefix)) ?: $defaultPrefix);
        $prefix = substr($prefix, 0, 10) ?: $defaultPrefix;
        $year = (int) date('Y');

        $stmt = $pdo->prepare(
            'SELECT next_number FROM document_sequences
             WHERE document_type = ? AND prefix = ? AND sequence_year = ?'
        );
        $stmt->execute([$documentType, $prefix, $year]);
        $number = max(1, (int) $stmt->fetchColumn());

        return $prefix . '/' . $year . '/' . str_pad((string) $number, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Calculate GST, discounts and rounding for prepared line arrays.
     * Each line must contain taxable_base, gst_percent, gst_mode and inclusive.
     *
     * @param array<int,array<string,mixed>> $lines
     * @return array{lines:array<int,array<string,mixed>>,subtotal:float,discount_amount:float,taxable_amount:float,cgst_amount:float,sgst_amount:float,igst_amount:float,round_off:float,total:float}
     */
    public static function calculateTotals(PDO $pdo, array $lines, float $billDiscount): array
    {
        $subtotal = 0.0;
        $lineDiscount = 0.0;
        $taxableBeforeBill = 0.0;
        foreach ($lines as $line) {
            $subtotal += (float) $line['gross'];
            $lineDiscount += (float) $line['discount_amount'];
            $taxableBeforeBill += (float) $line['taxable_base'];
        }

        $billDiscount = max(0.0, min($billDiscount, $taxableBeforeBill));
        $gstEnabled = settings_get($pdo, 'gst_enabled', '1') === '1';
        $roundOffEnabled = settings_get($pdo, 'sale_round_off', '1') === '1';

        $calculated = [];
        $taxableTotal = 0.0;
        $cgstTotal = 0.0;
        $sgstTotal = 0.0;
        $igstTotal = 0.0;

        foreach ($lines as $index => $line) {
            $base = (float) $line['taxable_base'];
            $share = $taxableBeforeBill > 0 ? $base * ($billDiscount / $taxableBeforeBill) : 0.0;
            $net = max(0.0, round($base - $share, 2));

            $rate = $gstEnabled ? max(0.0, (float) $line['gst_percent']) : 0.0;
            $inclusive = $gstEnabled && (bool) $line['inclusive'];
            $mode = $gstEnabled ? (string) $line['gst_mode'] : 'none';

            if ($rate <= 0 || $mode === 'none') {
                $taxable = $net;
                $tax = 0.0;
            } elseif ($inclusive) {
                $taxable = round($net / (1 + $rate / 100), 2);
                $tax = round($net - $taxable, 2);
            } else {
                $taxable = $net;
                $tax = round($net * $rate / 100, 2);
            }

            $cgst = 0.0;
            $sgst = 0.0;
            $igst = 0.0;
            if ($mode === 'inter') {
                $igst = $tax;
            } elseif ($mode === 'intra') {
                $cgst = round($tax / 2, 2);
                $sgst = round($tax - $cgst, 2);
            }

            $lineTotal = round($taxable + $cgst + $sgst + $igst, 2);
            $calculated[$index] = array_merge($line, [
                'discount_amount' => round((float) $line['discount_amount'] + $share, 2),
                'taxable_value' => $taxable,
                'cgst_rate' => $mode === 'intra' ? round($rate / 2, 2) : 0.0,
                'sgst_rate' => $mode === 'intra' ? round($rate / 2, 2) : 0.0,
                'igst_rate' => $mode === 'inter' ? $rate : 0.0,
                'cgst_amount' => $cgst,
                'sgst_amount' => $sgst,
                'igst_amount' => $igst,
                'total' => $lineTotal,
            ]);

            $taxableTotal += $taxable;
            $cgstTotal += $cgst;
            $sgstTotal += $sgst;
            $igstTotal += $igst;
        }

        $beforeRound = round($taxableTotal + $cgstTotal + $sgstTotal + $igstTotal, 2);
        $rounded = bill_round_off($beforeRound);
        $roundOff = $roundOffEnabled ? $rounded['round_off'] : 0.0;
        $total = $roundOffEnabled ? $rounded['total'] : $beforeRound;

        return [
            'lines' => array_values($calculated),
            'subtotal' => round($subtotal, 2),
            'discount_amount' => round($lineDiscount + $billDiscount, 2),
            'taxable_amount' => round($taxableTotal, 2),
            'cgst_amount' => round($cgstTotal, 2),
            'sgst_amount' => round($sgstTotal, 2),
            'igst_amount' => round($igstTotal, 2),
            'round_off' => $roundOff,
            'total' => $total,
        ];
    }

    /**
     * @param array<string,mixed> $values
     * @return int sale id
     */
    public static function createFromPos(PDO $pdo, array $values, ?int $userId, bool $allowCredit): int
    {
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $hold = (bool) $values['hold'];
            $payLater = !$hold && (bool) ($values['pay_later'] ?? false);
            $editSaleId = (int) ($values['edit_sale_id'] ?? 0);
            $saleId = $editSaleId > 0 ? $editSaleId : (int) ($values['sale_id'] ?? 0);
            $customerId = (int) ($values['customer_id'] ?? 0);
            $customerName = trim((string) ($values['customer_name'] ?? ''));
            $customerPhone = trim((string) ($values['customer_phone'] ?? ''));
            $saleDate = (string) $values['sale_date'];
            $saleType = (string) $values['sale_type'];
            $quotationId = (int) ($values['quotation_id'] ?? 0);

            if ($editSaleId > 0) {
                $stmt = $pdo->prepare('SELECT * FROM sales WHERE id = ? AND status = ? AND deleted_at IS NULL FOR UPDATE');
                $stmt->execute([$editSaleId, 'completed']);
                $existing = $stmt->fetch();
                if (!$existing) {
                    throw new RuntimeException('Only completed sales can be edited.');
                }
                $returnStmt = $pdo->prepare(
                    "SELECT COUNT(*) FROM sales_returns WHERE sale_id = ? AND status <> 'cancelled'"
                );
                $returnStmt->execute([$editSaleId]);
                if ((int) $returnStmt->fetchColumn() > 0) {
                    throw new RuntimeException('A sale with returns cannot be edited.');
                }
                $invoiceNo = (string) $existing['invoice_no'];
                self::reversePostedEffects(
                    $pdo,
                    $editSaleId,
                    $existing,
                    $userId,
                    'Edited invoice ' . $invoiceNo,
                    'sale_edit'
                );
                $pdo->prepare('DELETE FROM sale_items WHERE sale_id = ?')->execute([$editSaleId]);
                $pdo->prepare('DELETE FROM sale_payments WHERE sale_id = ?')->execute([$editSaleId]);
                $pdo->prepare('DELETE FROM sale_stock_allocations WHERE sale_id = ?')->execute([$editSaleId]);
                $hold = false;
            } elseif ($saleId > 0) {
                $stmt = $pdo->prepare('SELECT * FROM sales WHERE id = ? AND status = ? AND deleted_at IS NULL FOR UPDATE');
                $stmt->execute([$saleId, 'held']);
                $existing = $stmt->fetch();
                if (!$existing) {
                    throw new RuntimeException('This held bill is no longer available.');
                }
                $invoiceNo = (string) $existing['invoice_no'];
                $pdo->prepare('DELETE FROM sale_items WHERE sale_id = ?')->execute([$saleId]);
                $pdo->prepare('DELETE FROM sale_payments WHERE sale_id = ?')->execute([$saleId]);
                $pdo->prepare('DELETE FROM sale_stock_allocations WHERE sale_id = ?')->execute([$saleId]);
            } else {
                $invoiceNo = self::nextNumber($pdo, 'sale', 'invoice_prefix', 'INV');
                $stmt = $pdo->prepare(
                    'INSERT INTO sales(
                        invoice_no, sale_date, customer_id, customer_name, customer_phone,
                        sale_type, status, user_id, location, created_by, created_at
                     ) VALUES (?,?,?,?,?,?,?,?,?,?,NOW())'
                );
                $stmt->execute([
                    $invoiceNo,
                    $saleDate,
                    $customerId > 0 ? $customerId : null,
                    $customerName !== '' ? $customerName : 'Cash Sales',
                    self::nullable($customerPhone),
                    $saleType,
                    'held',
                    $userId,
                    \App\Core\BranchContext::tagLocation($pdo),
                    $userId,
                ]);
                $saleId = (int) $pdo->lastInsertId();
            }

            $customerState = '';
            if ($customerId > 0) {
                $stmt = $pdo->prepare('SELECT name, phone, state_code FROM customers WHERE id = ? AND status = 1');
                $stmt->execute([$customerId]);
                $savedCustomer = $stmt->fetch();
                if ($savedCustomer) {
                    if ($customerName === '') {
                        $customerName = (string) $savedCustomer['name'];
                    }
                    if ($customerPhone === '') {
                        $customerPhone = (string) $savedCustomer['phone'];
                    }
                    $customerState = strtoupper(trim((string) $savedCustomer['state_code']));
                }
            }
            if ($customerName === '' || strcasecmp($customerName, 'Cash Sales') === 0) {
                $customerName = 'Cash Sales';
            }
            $shopState = strtoupper(trim(settings_get($pdo, 'shop_state_code', 'KA')));
            $placeOfSupply = $customerState !== '' ? $customerState : $shopState;
            $gstApplicable = trim((string) ($values['gst_applicable'] ?? '1')) !== '0';
            $gstEnabled = settings_get($pdo, 'gst_enabled', '1') === '1';
            if (!$gstApplicable || !$gstEnabled) {
                $gstMode = 'none';
            } else {
                $gstMode = $customerState !== '' && $shopState !== '' && $customerState !== $shopState ? 'inter' : 'intra';
            }
            $prepared = [];
            $allocations = [];
            $shortfalls = [];
            $productIds = [];
            foreach ($values['items'] as $item) {
                $productId = (int) $item['product_id'];
                $unitId = (int) ($item['unit_id'] ?? 0);
                $quantity = (float) $item['quantity'];
                $unitPrice = (float) $item['unit_price'];
                $discountPercent = max(0.0, min(100.0, (float) ($item['discount_percent'] ?? 0)));

                $stmt = $pdo->prepare(
                    'SELECT p.*, u.name AS base_unit_name, u.symbol AS base_unit_symbol,
                            p.created_source, p.allow_negative_stock,
                            pu.conversion_factor, pu.barcode AS unit_barcode,
                            su.name AS unit_name, su.symbol AS unit_symbol,
                            (SELECT tr.gst_percent FROM tax_rates tr
                              WHERE tr.hsn_code = p.hsn_code AND tr.status = 1
                              ORDER BY tr.effective_from DESC, tr.id DESC LIMIT 1) AS rate_gst
                     FROM products p
                     JOIN units u ON u.id = p.base_unit_id
                     LEFT JOIN product_units pu ON pu.product_id = p.id AND pu.unit_id = ? AND pu.status = 1
                     LEFT JOIN units su ON su.id = pu.unit_id
                     WHERE p.id = ? AND p.status = 1 FOR UPDATE'
                );
                $stmt->execute([$unitId > 0 ? $unitId : 0, $productId]);
                $product = $stmt->fetch();
                if (!$product) {
                    throw new RuntimeException('One of the selected products is unavailable.');
                }

                $conversion = $unitId > 0 && (float) ($product['conversion_factor'] ?? 0) > 0
                    ? (float) $product['conversion_factor']
                    : 1.0;
                $baseQuantity = round($quantity * $conversion, 4);
                $gross = round($unitPrice * $quantity, 2);
                $lineDiscount = round($gross * $discountPercent / 100, 2);
                $rate = (float) ($product['rate_gst'] ?? 0);
                if ($rate <= 0) {
                    $rate = (float) ($product['gst_percent'] ?? 0);
                }
                $postedRate = trim((string) ($item['gst_percent'] ?? ''));
                if ($postedRate !== '' && is_numeric($postedRate)) {
                    $rate = max(0.0, min(100.0, round((float) $postedRate, 2)));
                }
                $postedMode = trim((string) ($item['price_inclusive'] ?? ''));
                $lineInclusive = $gstApplicable && $gstEnabled
                    && ($postedMode !== '' ? $postedMode === '1' : $rate > 0);

                if (!$hold) {
                    $batchRows = self::deductStock(
                        $pdo,
                        $productId,
                        $unitId,
                        $baseQuantity,
                        (string) $product['name'],
                        (float) ($product['purchase_price'] ?? 0),
                        $saleId,
                        (string) $values['sale_date'],
                        $userId,
                        $shortfalls,
                        (string) ($product['created_source'] ?? 'manual'),
                        (int) ($product['allow_negative_stock'] ?? 1) === 1
                    );
                    $allocations[] = $batchRows;
                    $cost = 0.0;
                    $costQuantity = 0.0;
                    foreach ($batchRows as $batch) {
                        $weight = abs((float) $batch['quantity']);
                        $cost += $weight * (float) $batch['purchase_price'];
                        $costQuantity += $weight;
                    }
                    $cost = $costQuantity > 0
                        ? round($cost / $costQuantity, 2)
                        : (float) ($product['purchase_price'] ?? 0);
                } else {
                    $batchRows = [];
                    $cost = (float) ($product['purchase_price'] ?? 0);
                }

                $unitName = $unitId > 0 && !empty($product['unit_name'])
                    ? (string) $product['unit_name']
                    : (string) $product['base_unit_name'];
                $saleBatchNumbers = [];
                foreach ($batchRows as $batch) {
                    if (!empty($batch['shortage'])) {
                        continue;
                    }
                    $saleBatchNumbers[] = (string) $batch['batch_no'];
                }
                $batchNo = implode(', ', $saleBatchNumbers);

                $prepared[] = [
                    'sale_id' => $saleId,
                    'product_id' => $productId,
                    'batch_id' => $batchRows[0]['batch_id'] ?? null,
                    'unit_id' => $unitId > 0 ? $unitId : null,
                    'product_name' => (string) $product['name'],
                    'sku' => $product['sku'] ?? null,
                    'barcode' => !empty($product['unit_barcode'])
                        ? (string) $product['unit_barcode']
                        : ($product['barcode'] ?? null),
                    'hsn_code' => $product['hsn_code'] ?? null,
                    'unit_name' => $unitName,
                    'conversion_factor' => $conversion,
                    'quantity' => $quantity,
                    'base_quantity' => $baseQuantity,
                    'unit_price' => $unitPrice,
                    'cost_price' => $cost,
                    'discount_percent' => $discountPercent,
                    'discount_amount' => $lineDiscount,
                    'gross' => $gross,
                    'taxable_base' => max(0.0, round($gross - $lineDiscount, 2)),
                    'gst_percent' => $rate,
                    'gst_mode' => $gstMode,
                    'inclusive' => $lineInclusive,
                    'batch_no' => $batchNo !== '' ? substr($batchNo, 0, 80) : null,
                ];
                $productIds[$productId] = true;
            }

            $totals = self::calculateTotals($pdo, $prepared, (float) ($values['bill_discount'] ?? 0));
            $payments = $payLater ? [] : $values['payments'];
            $paidAmount = 0.0;
            foreach ($payments as $payment) {
                $paidAmount += (float) $payment['amount'];
            }
            $paidAmount = round($paidAmount, 2);
            $balance = round($totals['total'] - $paidAmount, 2);

            if (!$hold && !$payLater && abs($balance) > 0.009) {
                throw new RuntimeException('Payment total must match the invoice total. Outstanding ' . money(abs($balance)) . '.');
            }
            if (!$allowCredit && $payLater) {
                throw new RuntimeException('You do not have permission to create pay-later sales.');
            }
            if (!$allowCredit) {
                foreach ($payments as $payment) {
                    if ((string) $payment['payment_method'] === 'credit') {
                        throw new RuntimeException('You do not have permission to create credit sales.');
                    }
                }
            }
            if ($payLater && $customerId < 1) {
                throw new RuntimeException('Select a customer for a pay-later bill.');
            }
            foreach ($payments as $payment) {
                if ((string) $payment['payment_method'] === 'credit' && $customerId < 1) {
                    throw new RuntimeException('Select a customer for credit payments.');
                }
            }

            foreach ($totals['lines'] as $line) {
                $stmt = $pdo->prepare(
                    'INSERT INTO sale_items(
                        sale_id, product_id, batch_id, unit_id, conversion_factor, product_name, sku, barcode, hsn_code,
                        unit_name, quantity, base_quantity, unit_price, cost_price, discount_percent,
                        discount_amount, taxable_value, cgst_rate, cgst_amount, sgst_rate, sgst_amount,
                        igst_rate, igst_amount, total, batch_no, created_at
                     ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())'
                );
                $stmt->execute([
                    $line['sale_id'], $line['product_id'], $line['batch_id'], $line['unit_id'],
                    $line['conversion_factor'],
                    $line['product_name'], $line['sku'], $line['barcode'], $line['hsn_code'],
                    $line['unit_name'], $line['quantity'], $line['base_quantity'], $line['unit_price'],
                    $line['cost_price'], $line['discount_percent'], $line['discount_amount'],
                    $line['taxable_value'], $line['cgst_rate'], $line['cgst_amount'],
                    $line['sgst_rate'], $line['sgst_amount'], $line['igst_rate'],
                    $line['igst_amount'], $line['total'], $line['batch_no'],
                ]);
            }

            if (!$hold) {
                $allocationStmt = $pdo->prepare(
                    'INSERT INTO sale_stock_allocations(sale_id, product_id, batch_id, quantity, unit_cost, created_at)
                     VALUES (?,?,?,?,?,NOW())'
                );
                foreach ($allocations as $productAllocations) {
                    foreach ($productAllocations as $allocation) {
                        $allocationStmt->execute([
                            $saleId,
                            (int) $allocation['product_id'],
                            (int) $allocation['batch_id'],
                            (float) $allocation['quantity'],
                            (float) $allocation['purchase_price'],
                        ]);
                    }
                }
            }

            foreach ($payments as $payment) {
                $stmt = $pdo->prepare(
                    'INSERT INTO sale_payments(sale_id, account_id, payment_method, amount, reference_no, paid_at, created_by, created_at)
                     VALUES (?,?,?,?,?,?,?,NOW())'
                );
                $stmt->execute([
                    $saleId,
                    (int) ($payment['account_id'] ?? 0) > 0 ? (int) $payment['account_id'] : null,
                    (string) $payment['payment_method'],
                    (float) $payment['amount'],
                    self::nullable((string) ($payment['reference_no'] ?? '')),
                    $saleDate,
                    $userId,
                ]);
            }

            $paymentStatus = $balance <= 0.009 ? 'paid' : ($paidAmount > 0 ? 'partial' : 'unpaid');
            $rewardPoints = $hold ? 0 : Reward::pointsForAmount($pdo, $totals['total']);
            $stmt = $pdo->prepare(
                'UPDATE sales SET sale_date=?, customer_id=?, customer_name=?, customer_phone=?, sale_type=?, status=?, subtotal=?, discount_amount=?,
                        taxable_amount=?, cgst_amount=?, sgst_amount=?, igst_amount=?, round_off=?, reward_points_earned=?,
                        total=?, paid_amount=?, balance=?, payment_status=?, gst_mode=?, place_of_supply=?,
                        notes=?, user_id=?, updated_by=?, updated_at=NOW()
                 WHERE id=?'
            );
            $stmt->execute([
                $saleDate,
                $customerId > 0 ? $customerId : null,
                $customerName,
                self::nullable($customerPhone),
                $saleType,
                $hold ? 'held' : 'completed',
                $totals['subtotal'],
                $totals['discount_amount'],
                $totals['taxable_amount'],
                $totals['cgst_amount'],
                $totals['sgst_amount'],
                $totals['igst_amount'],
                $totals['round_off'],
                $rewardPoints,
                $totals['total'],
                $paidAmount,
                $balance,
                $paymentStatus,
                $gstMode,
                $placeOfSupply,
                self::nullable((string) ($values['notes'] ?? '')),
                $userId,
                $userId,
                $saleId,
            ]);

            if (!$hold) {
                if ($payLater) {
                    $pdo->prepare('UPDATE customers SET balance = balance + ? WHERE id = ?')
                        ->execute([$totals['total'], $customerId]);
                }
                foreach ($payments as $payment) {
                    $method = (string) $payment['payment_method'];
                    $amount = (float) $payment['amount'];
                    $accountId = (int) ($payment['account_id'] ?? 0);
                    if ($method === 'credit') {
                        $pdo->prepare('UPDATE customers SET balance = balance + ? WHERE id = ?')
                            ->execute([$amount, $customerId]);
                        continue;
                    }
                    if ($accountId < 1 || $amount <= 0) {
                        continue;
                    }
                    $stmt = $pdo->prepare('SELECT current_balance FROM cash_accounts WHERE id = ? FOR UPDATE');
                    $stmt->execute([$accountId]);
                    $accountBalance = (float) $stmt->fetchColumn() + $amount;
                    $pdo->prepare('UPDATE cash_accounts SET current_balance = ? WHERE id = ?')
                        ->execute([$accountBalance, $accountId]);
                    $pdo->prepare(
                        'INSERT INTO cash_transactions(account_id, transaction_date, direction, amount,
                            reference_type, reference_id, balance_after, created_by, created_at)
                         VALUES (?,?,?,?,?,?,?,?,NOW())'
                    )->execute([$accountId, $saleDate, 'in', $amount, 'sale', (string) $saleId, $accountBalance, $userId]);
                }

                if ($quotationId > 0) {
                    $pdo->prepare(
                        "UPDATE quotations SET sale_id = ?, status = 'converted', updated_at = NOW() WHERE id = ?"
                    )->execute([$saleId, $quotationId]);
                }
                Reward::recordSaleEarning($pdo, $saleId, $customerId, $rewardPoints, $saleDate, $userId);
            }

            if (!$hold && $shortfalls !== []) {
                $shortfallText = [];
                foreach ($shortfalls as $shortfall) {
                    $shortfallText[] = $shortfall['product_name'] . ' short by ' . number_format($shortfall['quantity'], 2);
                }
                AuditLog::log(
                    $pdo,
                    $userId,
                    'negative_stock',
                    'sales',
                    (string) $saleId,
                    'Sale completed with negative stock: ' . implode('; ', $shortfallText)
                );
            }

            if ($ownsTransaction) {
                $pdo->commit();
            }
            return $saleId;
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Allocates FEFO stock for a sale. Shortfalls create a negative batch so the
     * sale can still be completed and the outstanding quantity stays visible.
     *
     * @param array<int,array<string,mixed>> $shortfalls
     * @return array<int,array<string,mixed>>
     */
    private static function deductStock(
        PDO $pdo,
        int $productId,
        int $unitId,
        float $required,
        string $productName,
        float $purchasePrice,
        int $saleId,
        string $movementDate,
        ?int $userId,
        array &$shortfalls,
        string $createdSource = 'manual',
        bool $allowNegativeStock = true
    ): array {
        $params = [$productId];
        if ($unitId > 0) {
            $priority = 'CASE WHEN pack_unit_id = ? THEN 0 '
                . 'WHEN pack_unit_id IS NULL THEN 1 ELSE 2 END, ';
            $params[] = $unitId;
        } else {
            $priority = 'CASE WHEN pack_unit_id IS NULL THEN 0 ELSE 1 END, ';
        }
        $stmt = $pdo->prepare(
            'SELECT * FROM stock_batches
             WHERE product_id = ? AND quantity > 0
               AND (expiry_date IS NULL OR expiry_date >= CURDATE())
             ORDER BY ' . $priority
             . 'CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END, expiry_date, received_date, id
             FOR UPDATE'
        );
        $stmt->execute($params);
        $batches = $stmt->fetchAll();

        $remaining = round($required, 4);
        $allocations = [];
        foreach ($batches as $batch) {
            if ($remaining <= 0.00001) {
                break;
            }
            $onHand = (float) $batch['quantity'];
            if ($onHand <= 0) {
                continue;
            }
            $take = round(min($onHand, $remaining), 4);
            if ($take <= 0.00001) {
                continue;
            }
            $after = round($onHand - $take, 4);
            $pdo->prepare('UPDATE stock_batches SET quantity = ?, status = ? WHERE id = ?')
                ->execute([$after, $after <= 0.00001 ? 'exhausted' : 'active', (int) $batch['id']]);
            $allocations[] = [
                'product_id' => $productId,
                'batch_id' => (int) $batch['id'],
                'batch_no' => (string) $batch['batch_no'],
                'quantity' => -$take,
                'purchase_price' => (float) $batch['purchase_price'],
                'shortage' => false,
            ];
            $remaining = round($remaining - $take, 4);
        }

        if ($remaining > 0.00001) {
            if ($createdSource === 'sales' && !$allowNegativeStock) {
                throw new RuntimeException(
                    $productName . ' was created from a sale and has only '
                    . number_format(max(0.0, $required - $remaining), 3) . ' in stock. '
                    . 'Record a purchase first, or ask an administrator to allow negative stock for this item.'
                );
            }
            $shortageQty = round($remaining, 4);
            $batchNo = substr('NEG-' . $saleId . '-' . $productId . '-' . (count($shortfalls) + 1), 0, 80);
            $shortageStmt = $pdo->prepare(
                'INSERT INTO stock_batches(
                    product_id, batch_no, expiry_date, received_date,
                    initial_quantity, quantity, purchase_price, location, status, created_at
                 ) VALUES (?,?,NULL,?,?,?,?,\'Main Store\',\'negative\',NOW())'
            );
            $shortageStmt->execute([
                $productId,
                $batchNo,
                substr($movementDate, 0, 10),
                -$shortageQty,
                -$shortageQty,
                $purchasePrice,
            ]);
            $negativeBatchId = (int) $pdo->lastInsertId();
            $allocations[] = [
                'product_id' => $productId,
                'batch_id' => $negativeBatchId,
                'batch_no' => $batchNo,
                'quantity' => -$shortageQty,
                'purchase_price' => $purchasePrice,
                'shortage' => true,
            ];
            $shortfalls[] = [
                'product_id' => $productId,
                'product_name' => $productName,
                'quantity' => $shortageQty,
            ];
        }

        Stock::syncProductStock($pdo, $productId);
        foreach ($allocations as $allocation) {
            Stock::recordMovement(
                $pdo,
                $productId,
                $allocation['batch_id'],
                'sale_deduct',
                (float) $allocation['quantity'],
                $allocation['purchase_price'],
                'sale',
                (string) $saleId,
                substr($movementDate, 0, 10),
                $userId,
                !empty($allocation['shortage'])
                    ? 'Negative stock for sale invoice ' . $saleId
                    : 'Sale invoice ' . $saleId
            );
        }

        return $allocations;
    }

    /**
     * Reverses stock allocations and payment effects of a completed sale.
     * The caller decides what status the sale should end in.
     *
     * @param array<string,mixed> $sale
     */
    private static function reversePostedEffects(
        PDO $pdo,
        int $saleId,
        array $sale,
        ?int $userId,
        string $note,
        string $referenceType = 'sale_edit'
    ): void {
        $allocStmt = $pdo->prepare('SELECT * FROM sale_stock_allocations WHERE sale_id = ? ORDER BY id');
        $allocStmt->execute([$saleId]);
        $allocations = $allocStmt->fetchAll();
        $productIds = [];

        if (!empty($sale['customer_id'])) {
            Reward::reverseSaleEarning($pdo, $saleId, (int) $sale['customer_id'], $userId);
        }

        if ($allocations !== []) {
            foreach ($allocations as $allocation) {
                $batchId = (int) $allocation['batch_id'];
                $restore = round(-(float) $allocation['quantity'], 4);
                if ($batchId < 1 || $restore <= 0.00001) {
                    continue;
                }
                $stmt = $pdo->prepare('SELECT quantity, status FROM stock_batches WHERE id = ? FOR UPDATE');
                $stmt->execute([$batchId]);
                $batch = $stmt->fetch();
                if (!$batch) {
                    continue;
                }
                $after = round((float) $batch['quantity'] + $restore, 4);
                $currentStatus = (string) $batch['status'];
                if ($after < -0.00001) {
                    $newStatus = 'negative';
                } elseif ($after <= 0.00001) {
                    $newStatus = 'exhausted';
                } elseif (in_array($currentStatus, ['expired', 'damaged'], true)) {
                    $newStatus = $currentStatus;
                } else {
                    $newStatus = 'active';
                }
                $pdo->prepare('UPDATE stock_batches SET quantity = ?, status = ? WHERE id = ?')
                    ->execute([$after, $newStatus, $batchId]);
                Stock::recordMovement(
                    $pdo,
                    (int) $allocation['product_id'],
                    $batchId,
                    'sale_return_add',
                    $restore,
                    (float) $allocation['unit_cost'],
                    $referenceType,
                    (string) $saleId,
                    date('Y-m-d'),
                    $userId,
                    $note
                );
                $productIds[(int) $allocation['product_id']] = true;
            }
        } else {
            $itemsStmt = $pdo->prepare('SELECT * FROM sale_items WHERE sale_id = ?');
            $itemsStmt->execute([$saleId]);
            foreach ($itemsStmt->fetchAll() as $item) {
                $batchId = (int) ($item['batch_id'] ?? 0);
                if ($batchId < 1) {
                    continue;
                }
                $qty = (float) $item['base_quantity'];
                $stmt = $pdo->prepare('SELECT quantity, status FROM stock_batches WHERE id = ? FOR UPDATE');
                $stmt->execute([$batchId]);
                $batch = $stmt->fetch();
                if (!$batch) {
                    continue;
                }
                $after = round((float) $batch['quantity'] + $qty, 4);
                $currentStatus = (string) $batch['status'];
                if ($after < -0.00001) {
                    $newStatus = 'negative';
                } elseif ($after <= 0.00001) {
                    $newStatus = 'exhausted';
                } elseif (in_array($currentStatus, ['expired', 'damaged'], true)) {
                    $newStatus = $currentStatus;
                } else {
                    $newStatus = 'active';
                }
                $pdo->prepare('UPDATE stock_batches SET quantity = ?, status = ? WHERE id = ?')
                    ->execute([$after, $newStatus, $batchId]);
                Stock::recordMovement(
                    $pdo,
                    (int) $item['product_id'],
                    $batchId,
                    'sale_return_add',
                    $qty,
                    (float) $item['cost_price'],
                    $referenceType,
                    (string) $saleId,
                    date('Y-m-d'),
                    $userId,
                    $note
                );
                $productIds[(int) $item['product_id']] = true;
            }
        }

        foreach (array_keys($productIds) as $productId) {
            Stock::syncProductStock($pdo, (int) $productId);
        }

        if ((string) $sale['payment_status'] === 'unpaid'
            && (float) $sale['paid_amount'] <= 0.009
            && (float) $sale['balance'] > 0
            && !empty($sale['customer_id'])) {
            $pdo->prepare('UPDATE customers SET balance = GREATEST(0, balance - ?) WHERE id = ?')
                ->execute([(float) $sale['balance'], (int) $sale['customer_id']]);
        }

        $paymentsStmt = $pdo->prepare('SELECT * FROM sale_payments WHERE sale_id = ?');
        $paymentsStmt->execute([$saleId]);
        foreach ($paymentsStmt->fetchAll() as $payment) {
            $amount = (float) $payment['amount'];
            if ((string) $payment['payment_method'] === 'credit') {
                if (!empty($sale['customer_id'])) {
                    $pdo->prepare('UPDATE customers SET balance = GREATEST(0, balance - ?) WHERE id = ?')
                        ->execute([$amount, (int) $sale['customer_id']]);
                }
                continue;
            }
            $accountId = (int) ($payment['account_id'] ?? 0);
            if ($accountId < 1 || $amount <= 0) {
                continue;
            }
            $stmt = $pdo->prepare('SELECT current_balance FROM cash_accounts WHERE id = ? FOR UPDATE');
            $stmt->execute([$accountId]);
            $accountBalance = (float) $stmt->fetchColumn() - $amount;
            $pdo->prepare('UPDATE cash_accounts SET current_balance = ? WHERE id = ?')
                ->execute([$accountBalance, $accountId]);
            $pdo->prepare(
                'INSERT INTO cash_transactions(account_id, transaction_date, direction, amount,
                    reference_type, reference_id, balance_after, created_by, created_at)
                 VALUES (?,?,?,?,?,?,?,?,NOW())'
            )->execute([$accountId, date('Y-m-d H:i:s'), 'out', $amount, $referenceType, (string) $saleId, $accountBalance, $userId]);
        }
    }

    public static function cancel(
        PDO $pdo,
        int $saleId,
        string $reason,
        ?int $userId,
        bool $useTransaction = true
    ): void {
        $ownsTransaction = $useTransaction && !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $stmt = $pdo->prepare('SELECT * FROM sales WHERE id = ? AND status = ? AND deleted_at IS NULL FOR UPDATE');
            $stmt->execute([$saleId, 'completed']);
            $sale = $stmt->fetch();
            if (!$sale) {
                throw new RuntimeException('Only completed sales can be cancelled.');
            }

            self::reversePostedEffects(
                $pdo,
                $saleId,
                $sale,
                $userId,
                'Cancelled invoice ' . $sale['invoice_no'],
                'sale_cancel'
            );

            $pdo->prepare(
                "UPDATE sales SET status = 'cancelled', cancelled_reason = ?, updated_by = ?, updated_at = NOW() WHERE id = ?"
            )->execute([substr($reason, 0, 255), $userId, $saleId]);

            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Cancels a completed bill when needed, then hides it from normal screens.
     * The sale row, items, payments and audit history are retained.
     */
    public static function softDelete(PDO $pdo, int $saleId, string $reason, ?int $userId): void
    {
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $stmt = $pdo->prepare('SELECT status FROM sales WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
            $stmt->execute([$saleId]);
            $status = (string) $stmt->fetchColumn();
            if (!in_array($status, ['completed', 'cancelled'], true)) {
                throw new RuntimeException('Only completed or cancelled sales can be deleted.');
            }
            if ($status === 'completed') {
                self::cancel($pdo, $saleId, $reason, $userId, false);
            }
            $update = $pdo->prepare(
                'UPDATE sales SET deleted_at = NOW(), deleted_by = ?, delete_reason = ?
                 WHERE id = ? AND deleted_at IS NULL'
            );
            $update->execute([$userId, substr($reason, 0, 255), $saleId]);
            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function deleteHeld(PDO $pdo, int $saleId, ?int $userId): void
    {
        $stmt = $pdo->prepare(
            "UPDATE sales SET deleted_at = NOW(), deleted_by = ?, delete_reason = 'Held bill discarded'
             WHERE id = ? AND status = 'held' AND deleted_at IS NULL"
        );
        $stmt->execute([$userId, $saleId]);
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
