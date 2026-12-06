<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;
use Throwable;

final class PurchaseReturn
{
    /** @return array<int,array<string,mixed>> */
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT pr.*, p.purchase_no, s.name AS supplier_name
             FROM purchase_returns pr
             JOIN purchases p ON p.id = pr.purchase_id AND p.deleted_at IS NULL
             LEFT JOIN suppliers s ON s.id = pr.supplier_id
             ORDER BY pr.return_date DESC, pr.id DESC'
        )->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT pr.*, p.purchase_no, s.name AS supplier_name
             FROM purchase_returns pr
             JOIN purchases p ON p.id = pr.purchase_id AND p.deleted_at IS NULL
             LEFT JOIN suppliers s ON s.id = pr.supplier_id
             WHERE pr.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @return array<int,array<string,mixed>> */
    public static function items(PDO $pdo, int $returnId): array
    {
        $stmt = $pdo->prepare(
            'SELECT pri.*, p.name AS product_name, pi.product_name AS purchase_product_name
             FROM purchase_return_items pri
             JOIN products p ON p.id = pri.product_id
             JOIN purchase_items pi ON pi.id = pri.purchase_item_id
             WHERE pri.purchase_return_id = ? ORDER BY pri.id'
        );
        $stmt->execute([$returnId]);
        return $stmt->fetchAll();
    }

    /**
     * Remaining returnable quantity for each purchase item.
     * @return array<int,float> keyed by purchase item id
     */
    public static function remainingByItem(PDO $pdo, int $purchaseId): array
    {
        $stmt = $pdo->prepare(
            'SELECT pi.id,
                    GREATEST(0, pi.quantity - COALESCE((
                        SELECT SUM(pri.quantity)
                        FROM purchase_return_items pri
                        JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
                        WHERE pri.purchase_item_id = pi.id AND pr.status <> \'cancelled\'
                    ), 0)) AS remaining_qty
             FROM purchase_items pi
             WHERE pi.purchase_id = ?'
        );
        $stmt->execute([$purchaseId]);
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
            $number = Sale::nextNumber($pdo, 'purchase_return', 'purchase_return_prefix', 'PR');
            $purchaseStmt = $pdo->prepare('SELECT * FROM purchases WHERE id = ? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');
            $purchaseStmt->execute([(int) $values['purchase_id']]);
            $purchase = $purchaseStmt->fetch();
            if (!$purchase || $purchase['status'] !== 'received') {
                throw new RuntimeException('Select a received purchase to return goods from.');
            }
            $remaining = self::remainingByItem($pdo, (int) $values['purchase_id']);

            $itemStmt = $pdo->prepare('SELECT * FROM purchase_items WHERE id = ? AND purchase_id = ? LIMIT 1');
            $prepared = [];
            $total = 0.0;
            foreach ($values['items'] as $item) {
                $purchaseItemId = (int) $item['purchase_item_id'];
                $quantity = round(max(0.0, (float) $item['quantity']), 4);
                if ($quantity <= 0) {
                    continue;
                }
                $itemStmt->execute([$purchaseItemId, (int) $values['purchase_id']]);
                $source = $itemStmt->fetch();
                if (!$source) {
                    throw new RuntimeException('A selected purchase item does not belong to this purchase.');
                }
                $available = $remaining[$purchaseItemId] ?? 0.0;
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
                    'purchase_item_id' => $purchaseItemId,
                    'product_id' => (int) $source['product_id'],
                    'quantity' => $quantity,
                    'base_quantity' => round((float) $source['base_quantity'] * $ratio, 4),
                    'unit_price' => (float) $source['unit_price'],
                    'tax_amount' => $taxAmount,
                    'total' => $lineTotal,
                ];
            }
            if ($prepared === []) {
                throw new RuntimeException('Enter a return quantity for at least one item.');
            }
            $total = round($total, 2);
            $refund = round(max(0.0, min($total, (float) ($values['refund_amount'] ?? 0))), 2);

            $stmt = $pdo->prepare(
                'INSERT INTO purchase_returns(
                    return_no, purchase_id, supplier_id, return_date, reason,
                    total, refund_amount, status, created_by, created_at
                 ) VALUES (?,?,?,?,?,?,?,\'completed\',?,NOW())'
            );
            $stmt->execute([
                $number,
                (int) $values['purchase_id'],
                (int) ($purchase['supplier_id'] ?? 0) > 0 ? (int) $purchase['supplier_id'] : null,
                (string) $values['return_date'],
                self::nullable((string) ($values['reason'] ?? '')),
                $total,
                $refund,
                $userId,
            ]);
            $returnId = (int) $pdo->lastInsertId();

            $insertItem = $pdo->prepare(
                'INSERT INTO purchase_return_items(
                    purchase_return_id, purchase_item_id, product_id, quantity,
                    base_quantity, unit_price, tax_amount, total
                 ) VALUES (?,?,?,?,?,?,?,?)'
            );
            foreach ($prepared as $line) {
                $insertItem->execute([
                    $returnId,
                    $line['purchase_item_id'],
                    $line['product_id'],
                    $line['quantity'],
                    $line['base_quantity'],
                    $line['unit_price'],
                    $line['tax_amount'],
                    $line['total'],
                ]);
                self::deductStock($pdo, $line, (string) $values['return_date'], $userId, $returnId);
            }

            if ((int) ($purchase['supplier_id'] ?? 0) > 0 && $total > 0) {
                $pdo->prepare('UPDATE suppliers SET balance = GREATEST(0, balance - ?) WHERE id = ?')
                    ->execute([$total, (int) $purchase['supplier_id']]);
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
    private static function deductStock(
        PDO $pdo,
        array $line,
        string $movementDate,
        ?int $userId,
        int $returnId
    ): void {
        $batchStmt = $pdo->prepare(
            'SELECT id FROM stock_batches WHERE purchase_item_id = ? ORDER BY id LIMIT 1 FOR UPDATE'
        );
        $batchStmt->execute([$line['purchase_item_id']]);
        $batchId = (int) $batchStmt->fetchColumn();
        if ($batchId === 0) {
            $batchStmt = $pdo->prepare(
                'SELECT id FROM stock_batches WHERE product_id = ? ORDER BY id LIMIT 1 FOR UPDATE'
            );
            $batchStmt->execute([$line['product_id']]);
            $batchId = (int) $batchStmt->fetchColumn();
        }
        if ($batchId > 0) {
            $pdo->prepare(
                "UPDATE stock_batches
                 SET quantity = GREATEST(0, quantity - ?),
                     status = CASE WHEN GREATEST(0, quantity - ?) <= 0 THEN 'exhausted' ELSE status END,
                     updated_at = NOW()
                 WHERE id = ?"
            )->execute([$line['base_quantity'], $line['base_quantity'], $batchId]);
        }
        Stock::syncProductStock($pdo, (int) $line['product_id']);
        Stock::recordMovement(
            $pdo,
            (int) $line['product_id'],
            $batchId > 0 ? $batchId : null,
            'purchase_return_deduct',
            -$line['base_quantity'],
            (float) $line['unit_price'],
            'purchase_return',
            (string) $returnId,
            $movementDate,
            $userId,
            'Purchase return ' . $returnId
        );
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
