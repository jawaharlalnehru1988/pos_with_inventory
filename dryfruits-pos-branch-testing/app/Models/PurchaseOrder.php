<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;
use Throwable;

final class PurchaseOrder
{
    /** @return array<int,array<string,mixed>> */
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT po.*, s.name AS supplier_name
             FROM purchase_orders po
             LEFT JOIN suppliers s ON s.id = po.supplier_id
             ORDER BY po.order_date DESC, po.id DESC'
        )->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT po.*, s.name AS supplier_name
             FROM purchase_orders po
             LEFT JOIN suppliers s ON s.id = po.supplier_id
             WHERE po.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @return array<int,array<string,mixed>> */
    public static function items(PDO $pdo, int $orderId): array
    {
        $stmt = $pdo->prepare(
            'SELECT poi.*, u.name AS unit_name
             FROM purchase_order_items poi
             LEFT JOIN units u ON u.id = poi.unit_id
             WHERE poi.purchase_order_id = ? ORDER BY poi.id'
        );
        $stmt->execute([$orderId]);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string,mixed> $values
     * @return int order id
     */
    public static function create(PDO $pdo, array $values, ?int $userId): int
    {
        $pdo->beginTransaction();
        try {
            $number = Sale::nextNumber($pdo, 'purchase_order', 'purchase_order_prefix', 'PO');
            $subtotal = 0.0;
            $prepared = [];
            foreach ($values['items'] as $item) {
                $quantity = round(max(0.0, (float) $item['quantity']), 4);
                $price = round(max(0.0, (float) $item['unit_price']), 2);
                $total = round($quantity * $price, 2);
                $subtotal += $total;
                $prepared[] = [
                    'product_id' => (int) $item['product_id'],
                    'product_name' => (string) $item['product_name'],
                    'unit_id' => (int) $item['unit_id'],
                    'quantity' => $quantity,
                    'unit_price' => $price,
                    'total' => $total,
                ];
            }

            $stmt = $pdo->prepare(
                'INSERT INTO purchase_orders(
                    order_no, supplier_id, order_date, expected_date, status,
                    subtotal, total, notes, created_by, created_at
                 ) VALUES (?,?,?,?,?,?,?,?,?,NOW())'
            );
            $stmt->execute([
                $number,
                (int) ($values['supplier_id'] ?? 0) > 0 ? (int) $values['supplier_id'] : null,
                (string) $values['order_date'],
                (string) $values['expected_date'] !== '' ? (string) $values['expected_date'] : null,
                (string) ($values['status'] ?? 'draft'),
                round($subtotal, 2),
                round($subtotal, 2),
                self::nullable((string) ($values['notes'] ?? '')),
                $userId,
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $itemStmt = $pdo->prepare(
                'INSERT INTO purchase_order_items(
                    purchase_order_id, product_id, product_name, unit_id,
                    quantity, unit_price, total, created_at
                 ) VALUES (?,?,?,?,?,?,?,NOW())'
            );
            foreach ($prepared as $item) {
                $itemStmt->execute([
                    $orderId,
                    $item['product_id'],
                    $item['product_name'],
                    $item['unit_id'] > 0 ? $item['unit_id'] : null,
                    $item['quantity'],
                    $item['unit_price'],
                    $item['total'],
                ]);
            }

            $pdo->commit();
            return $orderId;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function setStatus(PDO $pdo, int $orderId, string $status): void
    {
        if (!in_array($status, ['draft', 'ordered', 'cancelled'], true)) {
            throw new RuntimeException('Invalid purchase order status.');
        }
        $pdo->prepare('UPDATE purchase_orders SET status = ?, updated_at = NOW() WHERE id = ?')
            ->execute([$status, $orderId]);
    }

    /**
     * @param array<string,mixed> $values
     * @return int created purchase id
     */
    public static function receive(PDO $pdo, int $orderId, array $values, ?int $userId): int
    {
        $order = self::find($pdo, $orderId);
        if (!$order || in_array($order['status'], ['received', 'cancelled'], true)) {
            throw new RuntimeException('This purchase order can no longer be received.');
        }
        $items = [];
        $gstMode = self::gstMode($pdo, (int) ($order['supplier_id'] ?? 0), (string) ($values['place_of_supply'] ?? ''));
        foreach (self::items($pdo, $orderId) as $item) {
            $items[] = [
                'product_id' => (int) $item['product_id'],
                'unit_id' => (int) ($item['unit_id'] ?? 0),
                'quantity' => (string) $item['quantity'],
                'unit_price' => (string) $item['unit_price'],
                'discount_percent' => '0',
                'batch_no' => (string) ($values['batch_no_' . $item['id']] ?? ''),
                'expiry_date' => (string) ($values['expiry_date_' . $item['id']] ?? ''),
                'gst_mode' => $gstMode,
            ];
        }
        if ($items === []) {
            throw new RuntimeException('This purchase order has no items to receive.');
        }

        $pdo->beginTransaction();
        try {
            $purchaseId = Purchase::create($pdo, [
                'supplier_id' => (int) ($order['supplier_id'] ?? 0),
                'purchase_date' => (string) $values['purchase_date'],
                'place_of_supply' => (string) ($values['place_of_supply'] ?? ''),
                'bill_discount' => '0',
                'freight' => '0',
                'additional_charges' => '0',
                'notes' => 'Received from purchase order ' . $order['order_no'],
                'status' => 'received',
                'items' => $items,
            ], $userId);

            $pdo->prepare("UPDATE purchase_orders SET status = 'received', updated_at = NOW() WHERE id = ?")
                ->execute([$orderId]);
            $pdo->commit();
            return $purchaseId;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    private static function gstMode(PDO $pdo, int $supplierId, string $placeOfSupply): string
    {
        $shopState = strtoupper(trim((string) settings_get($pdo, 'shop_state_code', '')));
        $supplierState = strtoupper(trim($placeOfSupply));
        if ($supplierState === '' && $supplierId > 0) {
            $stmt = $pdo->prepare('SELECT state_code FROM suppliers WHERE id = ? LIMIT 1');
            $stmt->execute([$supplierId]);
            $supplierState = strtoupper(trim((string) $stmt->fetchColumn()));
        }
        if ($shopState === '' || $supplierState === '') {
            return 'intra';
        }
        return $shopState === $supplierState ? 'intra' : 'inter';
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
