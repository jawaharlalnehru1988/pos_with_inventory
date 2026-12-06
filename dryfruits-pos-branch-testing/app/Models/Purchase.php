<?php
declare(strict_types=1);

namespace App\Models;

use App\Services\ProductPricingService;
use PDO;
use RuntimeException;
use Throwable;

final class Purchase
{
    /** @return array<int,array<string,mixed>> */
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT p.*, s.name AS supplier_name, s.phone AS supplier_phone
             FROM purchases p
             LEFT JOIN suppliers s ON s.id = p.supplier_id
             WHERE p.deleted_at IS NULL'
            . \App\Core\BranchContext::scopeWhere($pdo, 'p')
            . ' ORDER BY p.purchase_date DESC, p.id DESC'
        )->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT p.*, s.name AS supplier_name, s.phone AS supplier_phone
             FROM purchases p
             LEFT JOIN suppliers s ON s.id = p.supplier_id
             WHERE p.id = ? AND p.deleted_at IS NULL'
            . \App\Core\BranchContext::scopeWhere($pdo, 'p') . ' LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @return array<int,array<string,mixed>> */
    public static function items(PDO $pdo, int $purchaseId): array
    {
        $stmt = $pdo->prepare(
            'SELECT pi.*, COALESCE(NULLIF(pi.unit_name, \'\'), u.name) AS unit_name
             FROM purchase_items pi
             LEFT JOIN units u ON u.id = pi.unit_id
             WHERE pi.purchase_id = ? ORDER BY pi.id'
        );
        $stmt->execute([$purchaseId]);
        return $stmt->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function payments(PDO $pdo, int $purchaseId): array
    {
        $stmt = $pdo->prepare(
            'SELECT pp.*, u.name AS created_by_name
             FROM purchase_payments pp
             LEFT JOIN users u ON u.id = pp.created_by
             WHERE pp.purchase_id = ? ORDER BY pp.payment_date DESC, pp.id DESC'
        );
        $stmt->execute([$purchaseId]);
        return $stmt->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function productOptions(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT p.id, p.name, p.sku, p.barcode, p.hsn_code, p.gst_percent, p.purchase_price,
                    p.retail_price, p.wholesale_price,
                    p.base_unit_id, u.name AS unit_name, u.symbol AS unit_symbol
             FROM products p
             JOIN units u ON u.id = p.base_unit_id
             WHERE p.status = 1 ORDER BY p.name'
        )->fetchAll();
    }

    /**
     * @param array<int,array<string,mixed>> $lines
     * @return array{lines:array<int,array<string,mixed>>,subtotal:float,discount_amount:float,taxable_amount:float,cgst_amount:float,sgst_amount:float,igst_amount:float,freight:float,additional_charges:float,round_off:float,total:float}
     */
    public static function calculateTotals(
        PDO $pdo,
        array $lines,
        float $billDiscount,
        float $freight,
        float $additionalCharges
    ): array {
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
            $mode = $gstEnabled ? (string) $line['gst_mode'] : 'none';

            $tax = $rate > 0 && $mode !== 'none' ? round($net * $rate / 100, 2) : 0.0;
            $taxable = $net;
            $cgst = 0.0;
            $sgst = 0.0;
            $igst = 0.0;
            if ($mode === 'inter') {
                $igst = $tax;
            } elseif ($mode === 'intra') {
                $cgst = round($tax / 2, 2);
                $sgst = round($tax - $cgst, 2);
            }

            $calculated[$index] = array_merge($line, [
                'discount_amount' => round((float) $line['discount_amount'] + $share, 2),
                'taxable_value' => $taxable,
                'cgst_rate' => $mode === 'intra' ? round($rate / 2, 2) : 0.0,
                'sgst_rate' => $mode === 'intra' ? round($rate / 2, 2) : 0.0,
                'igst_rate' => $mode === 'inter' ? $rate : 0.0,
                'cgst_amount' => $cgst,
                'sgst_amount' => $sgst,
                'igst_amount' => $igst,
                'total' => round($taxable + $cgst + $sgst + $igst, 2),
            ]);

            $taxableTotal += $taxable;
            $cgstTotal += $cgst;
            $sgstTotal += $sgst;
            $igstTotal += $igst;
        }

        $freight = max(0.0, round($freight, 2));
        $additionalCharges = max(0.0, round($additionalCharges, 2));
        $beforeRound = round($taxableTotal + $cgstTotal + $sgstTotal + $igstTotal + $freight + $additionalCharges, 2);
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
            'freight' => $freight,
            'additional_charges' => $additionalCharges,
            'round_off' => $roundOff,
            'total' => $total,
        ];
    }

    /**
     * @param array<string,mixed> $values
     * @return int purchase id
     */
    public static function create(PDO $pdo, array $values, ?int $userId): int
    {
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $number = Sale::nextNumber($pdo, 'purchase', 'purchase_prefix', 'PUR');
            $gstMode = strtolower((string) ($values['gst_mode'] ?? 'intra'));
            if (!in_array($gstMode, ['intra', 'inter', 'none'], true)) {
                $gstMode = 'intra';
            }
            if (settings_get($pdo, 'gst_enabled', '1') !== '1') {
                $gstMode = 'none';
            }
            $items = $values['items'];
            foreach ($items as &$item) {
                $item['gst_mode'] = $gstMode;
            }
            unset($item);
            $lines = self::prepareLines($pdo, $items);
            $totals = self::calculateTotals(
                $pdo,
                $lines,
                (float) ($values['bill_discount'] ?? 0),
                (float) ($values['freight'] ?? 0),
                (float) ($values['additional_charges'] ?? 0)
            );
            $status = in_array($values['status'] ?? 'received', ['draft', 'received'], true)
                ? (string) $values['status']
                : 'received';

            $stmt = $pdo->prepare(
                'INSERT INTO purchases(
                    purchase_no, supplier_bill_no, supplier_id, purchase_date, status, subtotal, discount_amount,
                    taxable_amount, cgst_amount, sgst_amount, igst_amount, freight,
                    additional_charges, round_off, total, paid_amount, balance,
                    payment_status, place_of_supply, gst_mode, notes,
                    supplier_bill_path, supplier_bill_name, supplier_bill_mime, supplier_bill_size,
                    location, created_by, created_at
                 ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0,?,\'unpaid\',?,?,?,?,?,?,?,?,?,NOW())'
            );
            $stmt->execute([
                $number,
                self::nullable((string) ($values['supplier_bill_no'] ?? '')),
                (int) ($values['supplier_id'] ?? 0) > 0 ? (int) $values['supplier_id'] : null,
                (string) $values['purchase_date'],
                $status,
                $totals['subtotal'],
                $totals['discount_amount'],
                $totals['taxable_amount'],
                $totals['cgst_amount'],
                $totals['sgst_amount'],
                $totals['igst_amount'],
                $totals['freight'],
                $totals['additional_charges'],
                $totals['round_off'],
                $totals['total'],
                $totals['total'],
                (string) ($values['place_of_supply'] ?? '') !== '' ? strtoupper(substr((string) $values['place_of_supply'], 0, 10)) : null,
                $gstMode,
                self::nullable((string) ($values['notes'] ?? '')),
                self::nullable((string) ($values['supplier_bill_path'] ?? '')),
                self::nullable((string) ($values['supplier_bill_name'] ?? '')),
                self::nullable((string) ($values['supplier_bill_mime'] ?? '')),
                (int) ($values['supplier_bill_size'] ?? 0) > 0 ? (int) $values['supplier_bill_size'] : null,
                \App\Core\BranchContext::tagLocation($pdo),
                $userId,
            ]);
            $purchaseId = (int) $pdo->lastInsertId();

            $itemStmt = $pdo->prepare(
                'INSERT INTO purchase_items(
                    purchase_id, product_id, product_name, sku, barcode, hsn_code, batch_no, expiry_date,
                    unit_id, unit_name, conversion_factor, quantity, base_quantity, unit_price, discount_percent,
                    discount_amount, taxable_value, cgst_rate, cgst_amount, sgst_rate,
                    sgst_amount, igst_rate, igst_amount, total, created_at
                 ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())'
            );
            foreach ($totals['lines'] as $line) {
                $itemStmt->execute([
                    $purchaseId,
                    $line['product_id'],
                    $line['product_name'],
                    self::nullable((string) ($line['sku'] ?? '')),
                    self::nullable((string) ($line['barcode'] ?? '')),
                    self::nullable((string) $line['hsn_code']),
                    self::nullable((string) $line['batch_no']),
                    (string) $line['expiry_date'] !== '' ? (string) $line['expiry_date'] : null,
                    $line['unit_id'],
                    self::nullable((string) ($line['unit_name'] ?? '')),
                    $line['conversion'],
                    $line['quantity'],
                    $line['base_quantity'],
                    $line['unit_price'],
                    $line['discount_percent'],
                    $line['discount_amount'],
                    $line['taxable_value'],
                    $line['cgst_rate'],
                    $line['cgst_amount'],
                    $line['sgst_rate'],
                    $line['sgst_amount'],
                    $line['igst_rate'],
                    $line['igst_amount'],
                    $line['total'],
                ]);
            }

            if ($status === 'received') {
                self::applyStock($pdo, $purchaseId, (string) $values['purchase_date'], $userId, 1);
                self::adjustSupplierBalance($pdo, (int) ($values['supplier_id'] ?? 0), $totals['total'], 1);
            }

            if ($ownsTransaction) {
                $pdo->commit();
            }
            return $purchaseId;
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Replaces the items and header of a draft/received purchase while keeping
     * its number, payments and audit history. Posted stock and the supplier's
     * opening balance effect are reversed first so the correction is neutral.
     *
     * @param array<string,mixed> $values
     */
    public static function updateBill(PDO $pdo, int $purchaseId, array $values, ?int $userId): void
    {
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $stmt = $pdo->prepare('SELECT * FROM purchases WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
            $stmt->execute([$purchaseId]);
            $purchase = $stmt->fetch();
            if (!$purchase) {
                throw new RuntimeException('Purchase not found.');
            }
            if (!in_array((string) $purchase['status'], ['draft', 'received'], true)) {
                throw new RuntimeException('Only draft or received purchases can be edited.');
            }

            $oldSupplierId = (int) ($purchase['supplier_id'] ?? 0);
            $oldStatus = (string) $purchase['status'];
            $oldBalance = round((float) ($purchase['balance'] ?? 0), 2);
            $oldDate = (string) ($purchase['purchase_date'] ?? date('Y-m-d'));

            $oldItemsStmt = $pdo->prepare('SELECT * FROM purchase_items WHERE purchase_id = ? ORDER BY id');
            $oldItemsStmt->execute([$purchaseId]);
            $oldItems = $oldItemsStmt->fetchAll();
            $hasDownstreamStock = self::hasDownstreamStockUsage($pdo, $purchaseId, $oldItems);
            $keepStock = $oldStatus === 'received' && $hasDownstreamStock;

            if ($oldStatus === 'received') {
                if (!$keepStock) {
                    self::applyStock($pdo, $purchaseId, $oldDate, $userId, -1);
                }
                self::adjustSupplierBalance($pdo, $oldSupplierId, $oldBalance, -1);
            }

            $gstMode = strtolower(trim((string) ($values['gst_mode'] ?? 'intra')));
            if (!in_array($gstMode, ['intra', 'inter', 'none'], true)) {
                $gstMode = 'intra';
            }
            if (settings_get($pdo, 'gst_enabled', '1') !== '1') {
                $gstMode = 'none';
            }
            $items = $values['items'];
            foreach ($items as &$item) {
                $item['gst_mode'] = $gstMode;
            }
            unset($item);

            $lines = self::prepareLines($pdo, $items);
            $totals = self::calculateTotals(
                $pdo,
                $lines,
                (float) ($values['bill_discount'] ?? 0),
                (float) ($values['freight'] ?? 0),
                (float) ($values['additional_charges'] ?? 0)
            );
            $status = in_array($values['status'] ?? 'received', ['draft', 'received'], true)
                ? (string) $values['status']
                : 'received';
            if ($keepStock) {
                if ($status !== 'received') {
                    throw new RuntimeException(
                        'This purchase bill has stock that has already been sold, packed, transferred or adjusted. '
                        . 'It cannot be changed back to draft.'
                    );
                }
                self::assertStockLinesUnchanged($oldItems, $lines);
            }
            $supplierId = (int) ($values['supplier_id'] ?? 0) > 0 ? (int) $values['supplier_id'] : 0;
            $paidAmount = round((float) ($purchase['paid_amount'] ?? 0), 2);
            $balance = max(0.0, round($totals['total'] - $paidAmount, 2));
            $paymentStatus = $paidAmount >= $totals['total'] - 0.009
                ? 'paid'
                : ($paidAmount > 0 ? 'partial' : 'unpaid');

            $pdo->prepare(
                'UPDATE purchases SET supplier_bill_no=?, supplier_id=?, purchase_date=?, status=?, subtotal=?, discount_amount=?,
                        taxable_amount=?, cgst_amount=?, sgst_amount=?, igst_amount=?, freight=?,
                        additional_charges=?, round_off=?, total=?, balance=?, payment_status=?,
                        place_of_supply=?, gst_mode=?, notes=?, updated_by=?, updated_at=NOW()
                 WHERE id=?'
            )->execute([
                self::nullable((string) ($values['supplier_bill_no'] ?? '')),
                $supplierId > 0 ? $supplierId : null,
                (string) $values['purchase_date'],
                $status,
                $totals['subtotal'],
                $totals['discount_amount'],
                $totals['taxable_amount'],
                $totals['cgst_amount'],
                $totals['sgst_amount'],
                $totals['igst_amount'],
                $totals['freight'],
                $totals['additional_charges'],
                $totals['round_off'],
                $totals['total'],
                $balance,
                $paymentStatus,
                trim((string) ($values['place_of_supply'] ?? '')) !== ''
                    ? strtoupper(substr(trim((string) $values['place_of_supply']), 0, 10))
                    : null,
                $gstMode,
                self::nullable((string) ($values['notes'] ?? '')),
                $userId,
                $purchaseId,
            ]);

            $itemParams = static function (array $line, string $batchNo): array {
                return [
                    $line['product_id'],
                    $line['product_name'],
                    self::nullable((string) ($line['sku'] ?? '')),
                    self::nullable((string) ($line['barcode'] ?? '')),
                    self::nullable((string) ($line['hsn_code'] ?? '')),
                    $batchNo !== '' ? $batchNo : null,
                    (string) ($line['expiry_date'] ?? '') !== '' ? (string) $line['expiry_date'] : null,
                    $line['unit_id'],
                    self::nullable((string) ($line['unit_name'] ?? '')),
                    $line['conversion'],
                    $line['quantity'],
                    $line['base_quantity'],
                    $line['unit_price'],
                    $line['discount_percent'],
                    $line['discount_amount'],
                    $line['taxable_value'],
                    $line['cgst_rate'],
                    $line['cgst_amount'],
                    $line['sgst_rate'],
                    $line['sgst_amount'],
                    $line['igst_rate'],
                    $line['igst_amount'],
                    $line['total'],
                ];
            };
            $insertItem = $pdo->prepare(
                'INSERT INTO purchase_items(
                    purchase_id, product_id, product_name, sku, barcode, hsn_code, batch_no, expiry_date,
                    unit_id, unit_name, conversion_factor, quantity, base_quantity, unit_price, discount_percent,
                    discount_amount, taxable_value, cgst_rate, cgst_amount, sgst_rate,
                    sgst_amount, igst_rate, igst_amount, total, created_at
                 ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())'
            );
            $updateItem = $pdo->prepare(
                'UPDATE purchase_items SET product_id=?, product_name=?, sku=?, barcode=?, hsn_code=?, batch_no=?, expiry_date=?,
                    unit_id=?, unit_name=?, conversion_factor=?, quantity=?, base_quantity=?, unit_price=?, discount_percent=?,
                    discount_amount=?, taxable_value=?, cgst_rate=?, cgst_amount=?, sgst_rate=?,
                    sgst_amount=?, igst_rate=?, igst_amount=?, total=? WHERE id=?'
            );
            foreach ($totals['lines'] as $index => $line) {
                $batchNo = trim((string) ($line['batch_no'] ?? ''));
                if ($batchNo === '' && isset($oldItems[$index])) {
                    $batchNo = (string) ($oldItems[$index]['batch_no'] ?? '');
                }
                $params = $itemParams($line, $batchNo);
                if (isset($oldItems[$index])) {
                    $updateItem->execute([...$params, (int) $oldItems[$index]['id']]);
                } else {
                    $insertItem->execute([$purchaseId, ...$params]);
                }
            }
            $oldIds = array_map(static fn (array $item): int => (int) $item['id'], $oldItems);
            $extraIds = array_slice($oldIds, count($totals['lines']));
            if ($extraIds !== []) {
                $placeholders = implode(',', array_fill(0, count($extraIds), '?'));
                $pdo->prepare("DELETE FROM purchase_items WHERE id IN ($placeholders)")->execute($extraIds);
            }

            if ($status === 'received') {
                if (!$keepStock) {
                    self::applyStock($pdo, $purchaseId, (string) $values['purchase_date'], $userId, 1);
                }
                self::adjustSupplierBalance($pdo, $supplierId, $balance, 1);
            }

            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function receive(PDO $pdo, int $purchaseId, ?int $userId): void
    {
        $pdo->beginTransaction();
        try {
            $purchase = self::find($pdo, $purchaseId);
            if (!$purchase || $purchase['status'] !== 'draft') {
                throw new \RuntimeException('Only draft purchases can be received.');
            }
            $date = (string) $purchase['purchase_date'];
            self::applyStock($pdo, $purchaseId, $date, $userId, 1);
            self::adjustSupplierBalance($pdo, (int) ($purchase['supplier_id'] ?? 0), (float) $purchase['balance'], 1);
            $pdo->prepare("UPDATE purchases SET status = 'received', updated_by = ? WHERE id = ?")
                ->execute([$userId, $purchaseId]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function cancel(
        PDO $pdo,
        int $purchaseId,
        ?int $userId,
        bool $useTransaction = true
    ): void {
        $ownsTransaction = $useTransaction && !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $purchase = self::find($pdo, $purchaseId);
            if (!$purchase || !in_array($purchase['status'], ['draft', 'received'], true)) {
                throw new \RuntimeException('This purchase can no longer be cancelled.');
            }
            $returnStmt = $pdo->prepare(
                "SELECT COUNT(*) FROM purchase_returns WHERE purchase_id = ? AND status <> 'cancelled'"
            );
            $returnStmt->execute([$purchaseId]);
            if ((int) $returnStmt->fetchColumn() > 0) {
                throw new \RuntimeException('A purchase with recorded returns cannot be cancelled.');
            }
            if ($purchase['status'] === 'received') {
                $itemStmt = $pdo->prepare('SELECT * FROM purchase_items WHERE purchase_id = ? ORDER BY id');
                $itemStmt->execute([$purchaseId]);
                if (self::hasDownstreamStockUsage($pdo, $purchaseId, $itemStmt->fetchAll())) {
                    throw new RuntimeException(
                        'This purchase cannot be cancelled or deleted because its stock has already been sold, '
                        . 'packed, transferred or adjusted. Reverse those records first.'
                    );
                }
                self::applyStock($pdo, $purchaseId, date('Y-m-d'), $userId, -1);
                self::adjustSupplierBalance(
                    $pdo,
                    (int) ($purchase['supplier_id'] ?? 0),
                    (float) $purchase['balance'],
                    -1
                );
            }
            $pdo->prepare("UPDATE purchases SET status = 'cancelled', updated_by = ? WHERE id = ?")
                ->execute([$userId, $purchaseId]);
            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Permanently removes a draft, received or cancelled bill. The bill is
     * cancelled first when needed so stock and the supplier balance are
     * reversed, then every linked cash/bank payment is reversed before the
     * bill, its items and its payment rows are deleted. Stock, cash and audit
     * history remain; the bill and its items/payments do not.
     *
     * @return string The deleted bill number, for the redirect message.
     */
    public static function permanentDelete(PDO $pdo, int $purchaseId, string $reason, ?int $userId): string
    {
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $stmt = $pdo->prepare(
                'SELECT status, purchase_no, supplier_bill_path FROM purchases
                 WHERE id = ? AND deleted_at IS NULL FOR UPDATE'
                . \App\Core\BranchContext::scopeWhere($pdo)
            );
            $stmt->execute([$purchaseId]);
            $purchase = $stmt->fetch() ?: [];
            $status = (string) ($purchase['status'] ?? '');
            $purchaseNo = (string) ($purchase['purchase_no'] ?? (string) $purchaseId);
            if (!in_array($status, ['draft', 'received', 'cancelled'], true)) {
                throw new RuntimeException('Only draft, received or cancelled purchases can be deleted.');
            }

            $returnStmt = $pdo->prepare('SELECT COUNT(*) FROM purchase_returns WHERE purchase_id = ?');
            $returnStmt->execute([$purchaseId]);
            if ((int) $returnStmt->fetchColumn() > 0) {
                throw new RuntimeException(
                    'This purchase has return records and cannot be permanently deleted.'
                );
            }

            if ($status !== 'cancelled') {
                self::cancel($pdo, $purchaseId, $userId, false);
            }

            $paymentStmt = $pdo->prepare(
                'SELECT account_id, amount, payment_date FROM purchase_payments
                 WHERE purchase_id = ? ORDER BY id'
            );
            $paymentStmt->execute([$purchaseId]);
            foreach ($paymentStmt->fetchAll() as $payment) {
                $accountId = (int) ($payment['account_id'] ?? 0);
                $amount = round((float) ($payment['amount'] ?? 0), 2);
                if ($accountId > 0 && $amount > 0) {
                    CashAccount::adjust(
                        $pdo,
                        $accountId,
                        'in',
                        $amount,
                        'purchase_delete',
                        (string) $purchaseId,
                        'Reversal of supplier payment for deleted purchase ' . $purchaseNo,
                        $userId,
                        date('Y-m-d H:i:s')
                    );
                }
            }

            $attachmentPath = (string) ($purchase['supplier_bill_path'] ?? '');
            $pdo->prepare('DELETE FROM purchase_payments WHERE purchase_id = ?')->execute([$purchaseId]);
            $pdo->prepare('DELETE FROM purchase_items WHERE purchase_id = ?')->execute([$purchaseId]);
            $pdo->prepare('DELETE FROM purchases WHERE id = ?')->execute([$purchaseId]);

            if ($attachmentPath !== '') {
                $full = dirname(__DIR__, 2) . '/' . ltrim(str_replace(['\\', "\0"], ['/', ''], $attachmentPath), '/');
                if (str_contains(str_replace('\\', '/', $full), '/storage/purchase_bills/') && is_file($full)) {
                    @unlink($full);
                }
            }

            AuditLog::log(
                $pdo,
                $userId,
                'delete',
                'purchases',
                (string) $purchaseId,
                'Purchase bill permanently deleted: ' . $purchaseNo . ' | Reason: ' . mb_substr(trim($reason), 0, 255)
            );

            if ($ownsTransaction) {
                $pdo->commit();
            }
            return $purchaseNo;
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Cancels a draft or received bill when needed, then hides it from normal screens.
     * The purchase row, items, payments and audit history are retained.
     */
    public static function softDelete(PDO $pdo, int $purchaseId, string $reason, ?int $userId): void
    {
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $stmt = $pdo->prepare('SELECT status, supplier_bill_path FROM purchases WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
            $stmt->execute([$purchaseId]);
            $purchase = $stmt->fetch() ?: [];
            $status = (string) ($purchase['status'] ?? '');
            if (!in_array($status, ['draft', 'received', 'cancelled'], true)) {
                throw new RuntimeException('Only draft, received or cancelled purchases can be deleted.');
            }
            if ($status !== 'cancelled') {
                self::cancel($pdo, $purchaseId, $userId, false);
            }
            $attachmentPath = (string) ($purchase['supplier_bill_path'] ?? '');
            $update = $pdo->prepare(
                'UPDATE purchases SET deleted_at = NOW(), deleted_by = ?, delete_reason = ?,
                        supplier_bill_path = NULL, supplier_bill_name = NULL, supplier_bill_mime = NULL, supplier_bill_size = NULL
                 WHERE id = ? AND deleted_at IS NULL'
            );
            $update->execute([$userId, substr($reason, 0, 255), $purchaseId]);
            if ($attachmentPath !== '') {
                $full = dirname(__DIR__, 2) . '/' . ltrim(str_replace(['\\', "\0"], ['/', ''], $attachmentPath), '/');
                if (str_contains(str_replace('\\', '/', $full), '/storage/purchase_bills/') && is_file($full)) {
                    @unlink($full);
                }
            }
            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** @param array<string,mixed> $values */
    public static function addPayment(PDO $pdo, int $purchaseId, array $values, ?int $userId): void
    {
        $pdo->beginTransaction();
        try {
            $purchase = self::find($pdo, $purchaseId);
            if (!$purchase || $purchase['status'] !== 'received') {
                throw new \RuntimeException('Payments can only be recorded on received purchases.');
            }
            $amount = round((float) $values['amount'], 2);
            $outstanding = max(0.0, round((float) $purchase['balance'], 2));
            if ($amount <= 0 || $amount > $outstanding + 0.009) {
                throw new \RuntimeException('Payment amount must be greater than zero and not exceed the outstanding balance.');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO purchase_payments(
                    purchase_id, account_id, payment_method, amount, reference_no,
                    payment_date, created_by, created_at
                 ) VALUES (?,?,?,?,?,?,?,NOW())'
            );
            $accountId = (int) ($values['account_id'] ?? 0);
            $stmt->execute([
                $purchaseId,
                $accountId > 0 ? $accountId : null,
                (string) $values['payment_method'],
                $amount,
                self::nullable((string) ($values['reference_no'] ?? '')),
                (string) $values['payment_date'] . ' ' . date('H:i:s'),
                $userId,
            ]);

            $paid = round((float) $purchase['paid_amount'] + $amount, 2);
            $balance = round(max(0.0, (float) $purchase['total'] - $paid), 2);
            $paymentStatus = $balance <= 0.009 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid');
            $pdo->prepare(
                'UPDATE purchases
                 SET paid_amount = ?, balance = ?, payment_status = ?, updated_by = ?, updated_at = NOW()
                 WHERE id = ?'
            )->execute([$paid, $balance, $paymentStatus, $userId, $purchaseId]);

            self::adjustSupplierBalance($pdo, (int) ($purchase['supplier_id'] ?? 0), $amount, -1);

            if ($accountId > 0) {
                CashAccount::adjust(
                    $pdo,
                    $accountId,
                    'out',
                    $amount,
                    'supplier_payment',
                    (string) $purchaseId,
                    'Supplier payment: ' . ($purchase['purchase_no'] ?? (string) $purchaseId),
                    $userId,
                    (string) $values['payment_date'] . ' ' . date('H:i:s')
                );
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @param array<int,array<string,mixed>> $items
     * @return array<int,array<string,mixed>>
     */
    private static function prepareLines(PDO $pdo, array $items): array
    {
        $lines = [];
        foreach ($items as $index => $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $stmt = $pdo->prepare(
                'SELECT p.*, u.name AS unit_name,
                        COALESCE((SELECT tr.gst_percent FROM tax_rates tr
                                  WHERE tr.hsn_code = p.hsn_code AND tr.status = 1
                                  ORDER BY tr.effective_from DESC, tr.id DESC LIMIT 1), p.gst_percent) AS effective_gst
                 FROM products p JOIN units u ON u.id = p.base_unit_id
                 WHERE p.id = ? AND p.status = 1 LIMIT 1'
            );
            $stmt->execute([$productId]);
            $product = $stmt->fetch();
            if (!$product) {
                continue;
            }

            $unitId = (int) ($item['unit_id'] ?? 0) > 0 ? (int) $item['unit_id'] : (int) $product['base_unit_id'];
            $conversion = 1.0;
            $unitBarcode = '';
            if ($unitId !== (int) $product['base_unit_id']) {
                $unitStmt = $pdo->prepare(
                    'SELECT conversion_factor, barcode FROM product_units
                     WHERE product_id = ? AND unit_id = ? AND status = 1 LIMIT 1'
                );
                $unitStmt->execute([$productId, $unitId]);
                $unitRow = $unitStmt->fetch();
                $factor = (float) ($unitRow['conversion_factor'] ?? 0);
                $conversion = $factor > 0 ? $factor : 1.0;
                $unitBarcode = trim((string) ($unitRow['barcode'] ?? ''));
            }

            if ($unitId !== (int) $product['base_unit_id']) {
                $selectedUnitStmt = $pdo->prepare('SELECT name FROM units WHERE id = ? LIMIT 1');
                $selectedUnitStmt->execute([$unitId]);
                $selectedUnitName = $selectedUnitStmt->fetchColumn();
                if ($selectedUnitName !== false) {
                    $product['unit_name'] = (string) $selectedUnitName;
                }
            }

            $quantity = round(max(0.0, (float) ($item['quantity'] ?? 0)), 4);
            $baseQuantity = round($quantity * $conversion, 4);
            $enteredPrice = round(max(0.0, (float) ($item['unit_price'] ?? 0)), 2);
            $discountPercent = max(0.0, min(100.0, (float) ($item['discount_percent'] ?? 0)));

            $rowGst = max(0.0, (float) ($item['gst_percent'] ?? 0));
            $productGst = (float) ($product['effective_gst'] ?? 0);
            $gstPercent = $rowGst > 0 ? $rowGst : $productGst;
            $inclusive = trim((string) ($item['price_inclusive'] ?? '0')) !== '0';
            if (strtolower(trim((string) ($item['gst_mode'] ?? 'intra'))) === 'none') {
                $gstPercent = 0.0;
                $inclusive = false;
            }

            $enteredGross = round($quantity * $enteredPrice, 2);
            $discountAmount = round($enteredGross * $discountPercent / 100, 2);
            $afterDiscount = round(max(0.0, $enteredGross - $discountAmount), 2);
            $taxableBase = $inclusive && $gstPercent > 0
                ? round($afterDiscount * 100 / (100 + $gstPercent), 2)
                : $afterDiscount;
            $unitPrice = $quantity > 0 ? round($taxableBase / $quantity, 2) : $enteredPrice;
            $gross = $taxableBase;

            $lines[] = [
                'index' => $index,
                'product_id' => $productId,
                'product_name' => (string) $product['name'],
                'sku' => (string) ($product['sku'] ?? ''),
                'barcode' => $unitBarcode !== ''
                    ? $unitBarcode
                    : (string) ($product['barcode'] ?? ''),
                'hsn_code' => (string) ($product['hsn_code'] ?? ''),
                'batch_no' => trim((string) ($item['batch_no'] ?? '')),
                'expiry_date' => trim((string) ($item['expiry_date'] ?? '')),
                'unit_id' => $unitId,
                'unit_name' => (string) ($product['unit_name'] ?? ''),
                'conversion' => $conversion,
                'quantity' => $quantity,
                'base_quantity' => $baseQuantity,
                'unit_price' => $unitPrice,
                'base_unit_price' => $conversion > 0 ? round($unitPrice / $conversion, 2) : $unitPrice,
                'discount_percent' => $discountPercent,
                'gross' => $gross,
                'discount_amount' => $discountAmount,
                'taxable_base' => $taxableBase,
                'gst_percent' => $gstPercent,
                'gst_mode' => (string) ($item['gst_mode'] ?? 'intra'),
                'inclusive' => $inclusive,
            ];
        }
        return $lines;
    }

    private static function applyStock(
        PDO $pdo,
        int $purchaseId,
        string $movementDate,
        ?int $userId,
        int $direction
    ): void {
        $stmt = $pdo->prepare('SELECT * FROM purchase_items WHERE purchase_id = ? ORDER BY id');
        $stmt->execute([$purchaseId]);
        $items = $stmt->fetchAll();

        $hasManualRetail = schema_has_column($pdo, 'products', 'retail_price_manual');
        $productColumns = 'base_unit_id, purchase_price, retail_price'
            . ($hasManualRetail ? ', retail_price_manual' : '');
        $productStmt = $pdo->prepare('SELECT ' . $productColumns . ' FROM products WHERE id = ? LIMIT 1');
        foreach ($items as $item) {
            $productId = (int) $item['product_id'];
            $productStmt->execute([$productId]);
            $product = $productStmt->fetch();
            $baseUnitId = (int) ($product['base_unit_id'] ?? 0);
            $unitId = (int) ($item['unit_id'] ?? 0) > 0 ? (int) $item['unit_id'] : $baseUnitId;
            $conversion = (float) ($item['conversion_factor'] ?? 0);
            if ($conversion <= 0) {
                $conversion = 1.0;
            }
            $baseQuantity = (float) $item['base_quantity'];
            $baseCost = $conversion > 0 ? round((float) $item['unit_price'] / $conversion, 2) : (float) $item['unit_price'];

            $batchNo = trim((string) ($item['batch_no'] ?? ''));
            if ($batchNo === '') {
                $batchNo = 'PUR-' . $purchaseId . '-' . $item['id'];
            }
            $batchStmt = $pdo->prepare(
                'SELECT id FROM stock_batches WHERE product_id = ? AND batch_no = ? ORDER BY id LIMIT 1 FOR UPDATE'
            );
            $batchStmt->execute([$productId, $batchNo]);
            $batchId = (int) $batchStmt->fetchColumn();

            if ($direction > 0) {
                if ($batchId > 0) {
                    $pdo->prepare(
                        "UPDATE stock_batches
                         SET quantity = quantity + ?, purchase_price = ?, status = 'active', updated_at = NOW()
                         WHERE id = ?"
                    )->execute([$baseQuantity, $baseCost, $batchId]);
                } else {
                    $pdo->prepare(
                        'INSERT INTO stock_batches(
                            product_id, batch_no, purchase_item_id, expiry_date, received_date,
                            initial_quantity, quantity, purchase_price, location, status,
                            created_at, updated_at
                         ) VALUES (?,?,?,?,?,?,?,?,\'Main Store\',\'active\',NOW(),NOW())'
                    )->execute([
                        $productId,
                        $batchNo,
                        $item['id'],
                        (string) $item['expiry_date'] !== '' ? $item['expiry_date'] : null,
                        $movementDate,
                        $baseQuantity,
                        $baseQuantity,
                        $baseCost,
                    ]);
                    $batchId = (int) $pdo->lastInsertId();
                }
                // Stock batches keep the ex-GST cost for profit reporting. The
                // product master stores the GST-inclusive last purchase cost.
                $inclusiveBaseCost = $baseQuantity > 0
                    ? round((float) ($item['total'] ?? 0) / $baseQuantity, 2)
                    : $baseCost;
                if ($inclusiveBaseCost <= 0) {
                    $inclusiveBaseCost = $baseCost;
                }
                $currentPurchase = round((float) ($product['purchase_price'] ?? 0), 2);
                $currentRetail = round((float) ($product['retail_price'] ?? 0), 2);
                $costIncreased = $inclusiveBaseCost > $currentPurchase + 0.005;
                $manualRetail = !$costIncreased
                    && ((int) ($product['retail_price_manual'] ?? 0) === 1
                        || abs($currentRetail - ProductPricingService::retail($currentPurchase, $pdo)) > 0.01);
                $manualFlagSet = $hasManualRetail ? ', retail_price_manual = ?' : '';
                if ($manualRetail) {
                    // An edited retail price survives purchases; only MRP is
                    // realigned with the retained retail price.
                    $params = [$inclusiveBaseCost, $currentRetail];
                    if ($hasManualRetail) {
                        $params[] = 1;
                    }
                    $params[] = $productId;
                    $pdo->prepare('UPDATE products SET purchase_price = ?, mrp = ?' . $manualFlagSet . ' WHERE id = ?')
                        ->execute($params);
                } else {
                    $retailPrice = ProductPricingService::retail($inclusiveBaseCost, $pdo);
                    $params = [$inclusiveBaseCost, $retailPrice, $retailPrice];
                    if ($hasManualRetail) {
                        $params[] = 0;
                    }
                    $params[] = $productId;
                    $pdo->prepare('UPDATE products SET purchase_price = ?, retail_price = ?, mrp = ?' . $manualFlagSet . ' WHERE id = ?')
                        ->execute($params);
                }
            } else {
                if ($batchId === 0) {
                    $batchStmt2 = $pdo->prepare(
                        'SELECT id FROM stock_batches WHERE purchase_item_id = ? ORDER BY id LIMIT 1 FOR UPDATE'
                    );
                    $batchStmt2->execute([$item['id']]);
                    $batchId = (int) $batchStmt2->fetchColumn();
                }
                if ($batchId > 0) {
                    $pdo->prepare(
                        "UPDATE stock_batches
                         SET quantity = GREATEST(0, quantity - ?),
                             status = CASE WHEN GREATEST(0, quantity - ?) <= 0 THEN 'exhausted' ELSE status END,
                             updated_at = NOW()
                         WHERE id = ?"
                    )->execute([$baseQuantity, $baseQuantity, $batchId]);
                }
            }

            Stock::syncProductStock($pdo, $productId);
            Stock::recordMovement(
                $pdo,
                $productId,
                $batchId > 0 ? $batchId : null,
                $direction > 0 ? 'purchase_add' : 'purchase_return_deduct',
                $direction > 0 ? $baseQuantity : -$baseQuantity,
                $baseCost,
                'purchase',
                (string) $purchaseId,
                $movementDate,
                $userId,
                'Purchase ' . ($direction > 0 ? 'received' : 'cancelled') . ' - ' . $batchNo
            );
        }
    }

    /**
     * A received purchase whose batches have already fed sales, packing,
     * transfers or adjustments must not be fully reversed and reapplied. Doing
     * so would create a fresh 50 kg batch while leaving the 5 kg packed batches
     * behind, inflating stock by the packed amount.
     *
     * @param array<int,array<string,mixed>> $oldItems
     */
    private static function hasDownstreamStockUsage(PDO $pdo, int $purchaseId, array $oldItems): bool
    {
        if ($oldItems === []) {
            return false;
        }

        $itemIds = array_map(static fn (array $item): int => (int) $item['id'], $oldItems);
        $itemPlaceholders = implode(',', array_fill(0, count($itemIds), '?'));
        $batchStmt = $pdo->prepare(
            "SELECT DISTINCT id FROM stock_batches WHERE purchase_item_id IN ($itemPlaceholders)"
        );
        $batchStmt->execute($itemIds);
        $batchIds = [];
        foreach ($batchStmt->fetchAll(PDO::FETCH_COLUMN) as $batchId) {
            $batchIds[(int) $batchId] = (int) $batchId;
        }

        // Legacy bills may have had their purchase_items replaced during an
        // earlier edit, so their current batches are linked only by batch_no.
        $batchNoStmt = $pdo->prepare(
            'SELECT DISTINCT id FROM stock_batches WHERE product_id = ? AND batch_no = ?'
        );
        foreach ($oldItems as $item) {
            $batchNo = trim((string) ($item['batch_no'] ?? ''));
            if ($batchNo === '') {
                continue;
            }
            $batchNoStmt->execute([(int) $item['product_id'], $batchNo]);
            foreach ($batchNoStmt->fetchAll(PDO::FETCH_COLUMN) as $batchId) {
                $batchIds[(int) $batchId] = (int) $batchId;
            }
        }
        if ($batchIds === []) {
            return false;
        }

        $batchIds = array_values($batchIds);
        $batchPlaceholders = implode(',', array_fill(0, count($batchIds), '?'));

        // Purchase returns consume the original bill directly.
        $returnStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM purchase_return_items pri
             JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
             WHERE pr.purchase_id = ? AND pr.status <> 'cancelled'
               AND pri.purchase_item_id IN ($itemPlaceholders)"
        );
        $returnStmt->execute([$purchaseId, ...$itemIds]);
        if ((int) $returnStmt->fetchColumn() > 0) {
            return true;
        }

        // Sales that are still active. Deleted/cancelled sales have already
        // posted compensating stock movements and must not block corrections.
        $saleStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM sale_stock_allocations ssa
             JOIN sales s ON s.id = ssa.sale_id
             WHERE ssa.batch_id IN ($batchPlaceholders)
               AND s.deleted_at IS NULL AND s.status = 'completed'"
        );
        $saleStmt->execute($batchIds);
        if ((int) $saleStmt->fetchColumn() > 0) {
            return true;
        }

        // Transfers and packing consume the source batch until cancelled.
        $transferStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM stock_transfer_allocations sta
             JOIN stock_transfer_items sti ON sti.id = sta.transfer_item_id
             JOIN stock_transfers st ON st.id = sti.transfer_id
             WHERE sta.batch_id IN ($batchPlaceholders)
               AND sta.status = 'posted' AND st.status = 'completed'"
        );
        $transferStmt->execute($batchIds);
        if ((int) $transferStmt->fetchColumn() > 0) {
            return true;
        }

        // Stock adjustments are only downstream usage while still completed.
        $adjustmentStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM stock_adjustments sa
             WHERE sa.batch_id IN ($batchPlaceholders) AND sa.status = 'completed'"
        );
        $adjustmentStmt->execute($batchIds);
        return (int) $adjustmentStmt->fetchColumn() > 0;
    }

    /**
     * When stock has downstream usage we keep the original stock effect and
     * allow only non-stock corrections (bill number, GST, prices, notes).
     *
     * @param array<int,array<string,mixed>> $oldItems
     * @param array<int,array<string,mixed>> $lines
     */
    private static function assertStockLinesUnchanged(array $oldItems, array $lines): void
    {
        if (count($oldItems) !== count($lines)) {
            throw new RuntimeException(self::stockEditGuardMessage());
        }
        foreach ($lines as $index => $line) {
            $old = $oldItems[$index];
            $oldExpiry = trim((string) ($old['expiry_date'] ?? ''));
            $newExpiry = trim((string) ($line['expiry_date'] ?? ''));
            if ($oldExpiry === '0000-00-00') {
                $oldExpiry = '';
            }
            if ($newExpiry === '0000-00-00') {
                $newExpiry = '';
            }
            $unchanged = (int) $old['product_id'] === (int) $line['product_id']
                && (int) ($old['unit_id'] ?? 0) === (int) ($line['unit_id'] ?? 0)
                && abs((float) $old['quantity'] - (float) $line['quantity']) <= 0.0001
                && abs((float) $old['base_quantity'] - (float) $line['base_quantity']) <= 0.0001
                && abs((float) $old['conversion_factor'] - (float) $line['conversion']) <= 0.000001
                && trim((string) ($old['batch_no'] ?? '')) === trim((string) ($line['batch_no'] ?? ''))
                && $oldExpiry === $newExpiry;
            if (!$unchanged) {
                throw new RuntimeException(self::stockEditGuardMessage());
            }
        }
    }

    private static function stockEditGuardMessage(): string
    {
        return 'This purchase bill has stock that has already been sold, packed, transferred or adjusted. '
            . 'Its products, quantities, units, batch numbers and expiry dates cannot be changed. '
            . 'Correct the remaining stock with a stock adjustment instead.';
    }

    private static function adjustSupplierBalance(PDO $pdo, int $supplierId, float $amount, int $direction): void
    {
        if ($supplierId < 1 || $amount <= 0) {
            return;
        }
        if ($direction > 0) {
            $pdo->prepare('UPDATE suppliers SET balance = balance + ? WHERE id = ?')
                ->execute([$amount, $supplierId]);
        } else {
            $pdo->prepare('UPDATE suppliers SET balance = GREATEST(0, balance - ?) WHERE id = ?')
                ->execute([$amount, $supplierId]);
        }
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
