<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;
use Throwable;

final class SalesReturn
{
    /** @return array<int,array<string,mixed>> */
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT sr.*, s.invoice_no, c.name AS customer_name
             FROM sales_returns sr
             JOIN sales s ON s.id = sr.sale_id AND s.deleted_at IS NULL
             LEFT JOIN customers c ON c.id = sr.customer_id
             ORDER BY sr.return_date DESC, sr.id DESC'
        )->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT sr.*, s.invoice_no, c.name AS customer_name
             FROM sales_returns sr
             JOIN sales s ON s.id = sr.sale_id AND s.deleted_at IS NULL
             LEFT JOIN customers c ON c.id = sr.customer_id
             WHERE sr.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @return array<int,array<string,mixed>> */
    public static function items(PDO $pdo, int $returnId): array
    {
        $stmt = $pdo->prepare(
            'SELECT sri.*, p.name AS product_name, si.product_name AS sale_product_name
             FROM sales_return_items sri
             LEFT JOIN products p ON p.id = sri.product_id
             JOIN sale_items si ON si.id = sri.sale_item_id
             WHERE sri.sales_return_id = ? ORDER BY sri.id'
        );
        $stmt->execute([$returnId]);
        return $stmt->fetchAll();
    }

    /**
     * Remaining returnable quantity for each sale item.
     * @return array<int,float> keyed by sale item id
     */
    public static function remainingByItem(PDO $pdo, int $saleId): array
    {
        $stmt = $pdo->prepare(
            'SELECT si.id,
                    GREATEST(0, si.quantity - COALESCE((
                        SELECT SUM(sri.quantity)
                        FROM sales_return_items sri
                        JOIN sales_returns sr ON sr.id = sri.sales_return_id
                        WHERE sri.sale_item_id = si.id AND sr.status <> \'cancelled\'
                    ), 0)) AS remaining_qty
             FROM sale_items si
             WHERE si.sale_id = ?'
        );
        $stmt->execute([$saleId]);
        $remaining = [];
        foreach ($stmt->fetchAll() as $row) {
            $remaining[(int) $row['id']] = round((float) $row['remaining_qty'], 4);
        }
        return $remaining;
    }

    /**
     * @param array<string,mixed> $values
     * @return int return id
     */
    public static function create(PDO $pdo, array $values, ?int $userId): int
    {
        $pdo->beginTransaction();
        try {
            $number = Sale::nextNumber($pdo, 'sales_return', 'sales_return_prefix', 'SR');
            $saleStmt = $pdo->prepare('SELECT * FROM sales WHERE id = ? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');
            $saleStmt->execute([(int) $values['sale_id']]);
            $sale = $saleStmt->fetch();
            if (!$sale || !in_array($sale['status'], ['completed', 'returned'], true)) {
                throw new RuntimeException('Select a completed sale to return goods from.');
            }
            $remaining = self::remainingByItem($pdo, (int) $values['sale_id']);

            $itemStmt = $pdo->prepare('SELECT * FROM sale_items WHERE id = ? AND sale_id = ? LIMIT 1');
            $prepared = [];
            $total = 0.0;
            foreach ($values['items'] as $item) {
                $saleItemId = (int) $item['sale_item_id'];
                $quantity = round(max(0.0, (float) $item['quantity']), 4);
                if ($quantity <= 0) {
                    continue;
                }
                $itemStmt->execute([$saleItemId, (int) $values['sale_id']]);
                $source = $itemStmt->fetch();
                if (!$source || (int) ($source['product_id'] ?? 0) < 1) {
                    throw new RuntimeException('A selected sale item cannot be returned.');
                }
                $available = $remaining[$saleItemId] ?? 0.0;
                if ($quantity > $available + 0.00001) {
                    throw new RuntimeException('Return quantity exceeds the remaining quantity for an item.');
                }
                $ratio = (float) $source['quantity'] > 0
                    ? $quantity / (float) $source['quantity']
                    : 0.0;
                $taxAmount = round((float) $source['cgst_amount'] * $ratio
                    + (float) $source['sgst_amount'] * $ratio
                    + (float) $source['igst_amount'] * $ratio, 2);
                $lineTotal = round((float) $source['unit_price'] * $quantity + $taxAmount, 2);
                $total += $lineTotal;
                $prepared[] = [
                    'sale_item_id' => $saleItemId,
                    'sale_id' => (int) $values['sale_id'],
                    'product_id' => (int) $source['product_id'],
                    'quantity' => $quantity,
                    'base_quantity' => round((float) $source['base_quantity'] * $ratio, 4),
                    'unit_price' => (float) $source['unit_price'],
                    'cost_price' => (float) ($source['cost_price'] ?? 0),
                    'tax_amount' => $taxAmount,
                    'total' => $lineTotal,
                    'batch_id' => (int) ($source['batch_id'] ?? 0),
                ];
            }
            if ($prepared === []) {
                throw new RuntimeException('Enter a return quantity for at least one item.');
            }
            $total = round($total, 2);
            $refund = round(max(0.0, min($total, (float) ($values['refund_amount'] ?? 0))), 2);

            $stmt = $pdo->prepare(
                'INSERT INTO sales_returns(
                    return_no, sale_id, customer_id, return_date, reason,
                    total, refund_amount, status, created_by, created_at
                 ) VALUES (?,?,?,?,?,?,?,\'completed\',?,NOW())'
            );
            $stmt->execute([
                $number,
                (int) $values['sale_id'],
                (int) ($sale['customer_id'] ?? 0) > 0 ? (int) $sale['customer_id'] : null,
                (string) $values['return_date'],
                self::nullable((string) ($values['reason'] ?? '')),
                $total,
                $refund,
                $userId,
            ]);
            $returnId = (int) $pdo->lastInsertId();

            $insertItem = $pdo->prepare(
                'INSERT INTO sales_return_items(
                    sales_return_id, sale_item_id, product_id, quantity,
                    base_quantity, unit_price, tax_amount, total
                 ) VALUES (?,?,?,?,?,?,?,?)'
            );
            foreach ($prepared as $line) {
                $insertItem->execute([
                    $returnId,
                    $line['sale_item_id'],
                    $line['product_id'],
                    $line['quantity'],
                    $line['base_quantity'],
                    $line['unit_price'],
                    $line['tax_amount'],
                    $line['total'],
                ]);
                self::addStock($pdo, $line, (string) $values['return_date'], $userId, $returnId);
            }

            if ($refund > 0 && (int) ($sale['customer_id'] ?? 0) > 0) {
                $pdo->prepare('UPDATE customers SET balance = GREATEST(0, balance - ?) WHERE id = ?')
                    ->execute([$refund, (int) $sale['customer_id']]);
            }

            $allReturned = true;
            foreach (self::remainingByItem($pdo, (int) $values['sale_id']) as $left) {
                if ($left > 0.00001) {
                    $allReturned = false;
                    break;
                }
            }
            if ($allReturned) {
                $pdo->prepare("UPDATE sales SET status = 'returned' WHERE id = ?")
                    ->execute([(int) $values['sale_id']]);
            }

            $pdo->commit();
            return $returnId;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** @param array<string,mixed> $line */
    private static function addStock(
        PDO $pdo,
        array $line,
        string $movementDate,
        ?int $userId,
        int $returnId
    ): void {
        $batchId = $line['batch_id'];
        if ($batchId === 0) {
            $allocStmt = $pdo->prepare(
                'SELECT batch_id FROM sale_stock_allocations
                 WHERE sale_id = ? AND product_id = ? AND batch_id > 0
                 ORDER BY id LIMIT 1'
            );
            $allocStmt->execute([
                (int) ($line['sale_id'] ?? 0),
                $line['product_id'],
            ]);
            $batchId = (int) $allocStmt->fetchColumn();
        }

        if ($batchId > 0) {
            $batchStmt = $pdo->prepare('SELECT id FROM stock_batches WHERE id = ? FOR UPDATE');
            $batchStmt->execute([$batchId]);
            if ((int) $batchStmt->fetchColumn() === 0) {
                $batchId = 0;
            }
        }
        if ($batchId > 0) {
            $pdo->prepare(
                "UPDATE stock_batches
                 SET quantity = quantity + ?, status = 'active', updated_at = NOW()
                 WHERE id = ?"
            )->execute([$line['base_quantity'], $batchId]);
        } else {
            $batchNo = 'SRET-' . $returnId . '-' . $line['product_id'];
            $pdo->prepare(
                'INSERT INTO stock_batches(
                    product_id, batch_no, expiry_date, received_date,
                    initial_quantity, quantity, purchase_price, location, status,
                    created_at, updated_at
                 ) VALUES (?,?,?,?,?,?,?,\'Main Store\',\'active\',NOW(),NOW())'
            )->execute([
                $line['product_id'],
                $batchNo,
                null,
                $movementDate,
                $line['base_quantity'],
                $line['base_quantity'],
                $line['cost_price'] > 0 ? $line['cost_price'] : $line['unit_price'],
            ]);
            $batchId = (int) $pdo->lastInsertId();
        }

        Stock::syncProductStock($pdo, (int) $line['product_id']);
        Stock::recordMovement(
            $pdo,
            (int) $line['product_id'],
            $batchId,
            'sale_return_add',
            $line['base_quantity'],
            $line['unit_price'],
            'sales_return',
            (string) $returnId,
            $movementDate,
            $userId,
            'Sales return ' . $returnId
        );
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
