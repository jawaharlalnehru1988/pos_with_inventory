<?php
declare(strict_types=1);

namespace App\Models;

use App\Services\UnitConversionService;
use PDO;
use RuntimeException;

final class Stock
{
    public const BULK_LOCATION = 'Main Store';
    public const PACKED_LOCATION = 'Packed Stock';

    /** @return array<int,array<string,mixed>> */
    public static function activeProducts(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT p.*, u.name AS unit_name, u.symbol AS unit_symbol
             FROM products p JOIN units u ON u.id = p.base_unit_id
             WHERE p.status = 1
             ORDER BY p.name'
        )->fetchAll();
    }

    /**
     * Active products with their base unit first and every active additional
     * unit after it. Packing screens pass $packOnly so only sellable pack units
     * can be selected.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function transferProducts(PDO $pdo, bool $packOnly = false): array
    {
        $products = self::activeProducts($pdo);
        $extraUnits = [];
        $packedCounts = self::packedPackageCounts($pdo);
        $stmt = $pdo->query(
            'SELECT pu.product_id, pu.unit_id, pu.conversion_factor, u.name AS unit_name, u.symbol AS unit_symbol
             FROM product_units pu JOIN units u ON u.id = pu.unit_id
             WHERE pu.status = 1 ORDER BY u.name, u.id'
        );
        foreach ($stmt->fetchAll() as $row) {
            $extraUnits[(int) $row['product_id']][] = $row;
        }

        $result = [];
        foreach ($products as $product) {
            $productId = (int) $product['id'];
            $baseUnitId = (int) $product['base_unit_id'];
            $units = $packOnly ? [] : [[
                'unit_id' => $baseUnitId,
                'unit_name' => (string) $product['unit_name'],
                'unit_symbol' => (string) $product['unit_symbol'],
                'conversion_factor' => '1.000000',
                'is_base' => 1,
            ]];
            foreach ($extraUnits[$productId] ?? [] as $row) {
                if ((int) $row['unit_id'] === $baseUnitId) {
                    continue;
                }
                $units[] = [
                    'unit_id' => (int) $row['unit_id'],
                    'unit_name' => (string) $row['unit_name'],
                    'unit_symbol' => (string) $row['unit_symbol'],
                    'conversion_factor' => number_format(max(0.000001, (float) $row['conversion_factor']), 6, '.', ''),
                    'is_base' => 0,
                ];
            }
            if ($packOnly && $units === []) {
                continue;
            }
            $product['units'] = $units;
            $product['packed_packages'] = $packedCounts[$productId] ?? [];
            $result[] = $product;
        }

        return $result;
    }

    /** @return array<int,array<string,mixed>> */
    public static function packingProducts(PDO $pdo): array
    {
        return self::transferProducts($pdo, true);
    }

    /**
     * Count sellable packages currently sitting in packed batches.
     *
     * Batch quantities are stored in the product's base unit. Dividing by the
     * pack unit's conversion factor turns, for example, 1 kg of 100 g packs
     * into 10 counted packages. This is deliberately grouped by product and
     * pack unit so every product can show its own pack counts.
     *
     * @return array<int,array<int,array<string,mixed>>> product id => unit id => count row
     */
    public static function packedPackageCounts(PDO $pdo, ?int $productId = null): array
    {
        $sql = 'SELECT sb.product_id, sb.pack_unit_id AS unit_id,
                       pu.id AS product_unit_id, u.name AS unit_name, u.symbol AS unit_symbol,
                       pu.conversion_factor, SUM(sb.quantity) AS packed_base_qty,
                       ROUND(SUM(sb.quantity) / NULLIF(pu.conversion_factor, 0), 4) AS package_count
                FROM stock_batches sb
                JOIN product_units pu ON pu.product_id = sb.product_id
                     AND pu.unit_id = sb.pack_unit_id AND pu.status = 1
                JOIN units u ON u.id = sb.pack_unit_id
                WHERE sb.pack_unit_id IS NOT NULL
                  AND sb.quantity > 0
                  AND sb.status <> \'damaged\'
                  AND (sb.expiry_date IS NULL OR sb.expiry_date >= CURDATE())';
        $params = [];
        if ($productId !== null && $productId > 0) {
            $sql .= ' AND sb.product_id = ?';
            $params[] = $productId;
        }
        $sql .= ' GROUP BY sb.product_id, sb.pack_unit_id, pu.id, u.id, u.name, u.symbol, pu.conversion_factor
                  ORDER BY sb.product_id, u.name, u.id';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $counts = [];
        foreach ($stmt->fetchAll() as $row) {
            $key = (int) $row['product_id'];
            $unitId = (int) $row['unit_id'];
            $counts[$key][$unitId] = [
                'product_unit_id' => (int) $row['product_unit_id'],
                'unit_id' => $unitId,
                'unit_name' => (string) $row['unit_name'],
                'unit_symbol' => (string) $row['unit_symbol'],
                'conversion_factor' => number_format((float) $row['conversion_factor'], 6, '.', ''),
                'base_quantity' => number_format((float) $row['packed_base_qty'], 4, '.', ''),
                'package_count' => number_format((float) $row['package_count'], 4, '.', ''),
            ];
        }
        return $counts;
    }

    /** @return array<int,array<string,mixed>> unit id => count row */
    public static function packedPackagesByUnit(PDO $pdo, int $productId): array
    {
        $counts = self::packedPackageCounts($pdo, $productId);
        return $counts[$productId] ?? [];
    }

    /**
     * Add live packed-package counts to a product's unit list so bill screens
     * can show how many counted packs are ready to sell for each unit.
     *
     * @param array<int,array<string,mixed>> $units
     * @param array<int,array<string,mixed>> $packedCounts
     * @return array<int,array<string,mixed>>
     */
    public static function withPackedPackageCounts(array $units, array $packedCounts): array
    {
        foreach ($units as &$unit) {
            $unitId = (int) ($unit['unit_id'] ?? 0);
            $packed = $packedCounts[$unitId] ?? [];
            $unit['available_packs'] = isset($packed['package_count']) ? (string) $packed['package_count'] : '0.0000';
            $unit['packed_base_qty'] = isset($packed['base_quantity']) ? (string) $packed['base_quantity'] : '0.0000';
        }
        unset($unit);
        return $units;
    }

    /** @return array<int,array<string,mixed>> */
    public static function summary(PDO $pdo): array
    {
        $rows = $pdo->query(
            'SELECT p.id, p.name, p.sku, p.stock_qty, p.min_stock, p.max_stock,
                    u.name AS unit_name, u.symbol AS unit_symbol,
                    COUNT(sb.id) AS batch_count,
                    COALESCE(SUM(CASE WHEN sb.quantity > 0 THEN 1 ELSE 0 END), 0) AS active_batches,
                    COUNT(DISTINCT sb.location) AS location_count,
                    COALESCE(SUM(CASE WHEN sb.pack_unit_id IS NULL THEN sb.quantity ELSE 0 END), 0) AS bulk_qty,
                    COALESCE(SUM(CASE WHEN sb.pack_unit_id IS NOT NULL THEN sb.quantity ELSE 0 END), 0) AS packed_qty,
                    COALESCE(SUM(sb.quantity * sb.purchase_price), 0) AS stock_value,
                    MIN(CASE WHEN sb.quantity > 0 THEN sb.expiry_date END) AS nearest_expiry
             FROM products p
             JOIN units u ON u.id = p.base_unit_id
             LEFT JOIN stock_batches sb ON sb.product_id = p.id'
            . \App\Core\BranchContext::scopeWhere($pdo, 'sb') . '
             GROUP BY p.id, p.name, p.sku, p.stock_qty, p.min_stock, p.max_stock,
                      u.name, u.symbol
             ORDER BY p.name'
        )->fetchAll();
        $packedCounts = self::packedPackageCounts($pdo);
        foreach ($rows as &$row) {
            $row['packed_packages'] = $packedCounts[(int) $row['id']] ?? [];
        }
        unset($row);
        return $rows;
    }

    /** @return array<int,array<string,mixed>> */
    public static function batches(PDO $pdo): array
    {
        return $pdo->query(
            self::batchSelect() . ' WHERE 1=1'
            . \App\Core\BranchContext::scopeWhere($pdo, 'sb')
            . ' ORDER BY p.name, sb.expiry_date, sb.id'
        )->fetchAll();
    }

    /**
     * Batches that can receive stock. An existing batch can be included even
     * when exhausted so edit forms keep their original selection.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function availableBatches(PDO $pdo, ?int $includeBatchId = null): array
    {
        $sql = self::batchSelect() . '
             WHERE ((sb.quantity > 0 AND sb.status <> \'damaged\')';
        $params = [];
        if ($includeBatchId !== null && $includeBatchId > 0) {
            $sql .= ' OR sb.id = ?';
            $params[] = $includeBatchId;
        }
        $sql .= ')'
            . \App\Core\BranchContext::scopeWhere($pdo, 'sb')
            . ' ORDER BY p.name, sb.expiry_date, sb.id';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function adjustmentBatches(PDO $pdo): array
    {
        return $pdo->query(
            self::batchSelect() . ' WHERE 1=1'
            . \App\Core\BranchContext::scopeWhere($pdo, 'sb')
            . ' ORDER BY p.name, sb.expiry_date, sb.id'
        )->fetchAll();
    }

    /**
     * Bulk batches only: packed stock is a finished, sellable bucket and must
     * not be consumed again by the packing screen.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function packingBatches(PDO $pdo): array
    {
        return $pdo->query(
            self::batchSelect() . "
             WHERE sb.quantity > 0 AND sb.pack_unit_id IS NULL AND sb.status <> 'damaged'
             ORDER BY p.name, sb.expiry_date, sb.id"
        )->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function wastageBatches(PDO $pdo): array
    {
        return $pdo->query(
            self::batchSelect() . "
             WHERE sb.quantity > 0 AND sb.status <> 'damaged'
             ORDER BY p.name, sb.expiry_date, sb.id"
        )->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function expiring(PDO $pdo, int $days): array
    {
        $days = max(1, min(365, $days));
        return $pdo->query(
            self::batchSelect() . "
             WHERE sb.quantity > 0
               AND sb.expiry_date IS NOT NULL
               AND sb.expiry_date <= DATE_ADD(CURDATE(), INTERVAL {$days} DAY)
             ORDER BY sb.expiry_date, p.name"
        )->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function movements(PDO $pdo, int $limit = 500): array
    {
        $limit = max(1, min(2000, $limit));
        return $pdo->query(
            'SELECT sm.*, p.name AS product_name, p.sku, sb.batch_no
             FROM stock_movements sm
             JOIN products p ON p.id = sm.product_id
             LEFT JOIN stock_batches sb ON sb.id = sm.batch_id
             WHERE sm.status = \'posted\''
            . \App\Core\BranchContext::scopeWhere($pdo, 'sb') . '
             ORDER BY sm.movement_date DESC, sm.id DESC
             LIMIT ' . $limit
        )->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function adjustments(PDO $pdo, ?string $type = null): array
    {
        $sql = 'SELECT sa.*, p.name AS product_name, p.sku, sb.batch_no, sb.location AS batch_location,
                       su.name AS selected_unit_name, su.symbol AS selected_unit_symbol, u.name AS user_name
                FROM stock_adjustments sa
                JOIN products p ON p.id = sa.product_id
                LEFT JOIN stock_batches sb ON sb.id = sa.batch_id
                LEFT JOIN units su ON su.id = sa.unit_id
                LEFT JOIN users u ON u.id = sa.adjusted_by
                WHERE sa.status <> \'cancelled\'';
        $params = [];
        if ($type === 'wastage') {
            $sql .= " AND sa.adjustment_type = 'wastage'";
        } elseif ($type === null) {
            $sql .= " AND sa.adjustment_type IN ('add','deduct')";
        } else {
            $sql .= ' AND sa.adjustment_type = ?';
            $params[] = $type;
        }
        $sql .= ' ORDER BY sa.adjustment_date DESC, sa.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function transfers(PDO $pdo, string $type = 'transfer'): array
    {
        $stmt = $pdo->prepare(
            'SELECT st.*, u.name AS user_name,
                    (SELECT COUNT(*) FROM stock_transfer_items sti
                     WHERE sti.transfer_id = st.id AND sti.cancelled_at IS NULL) AS item_count,
                    (SELECT COALESCE(SUM(sti.quantity), 0) FROM stock_transfer_items sti
                     WHERE sti.transfer_id = st.id AND sti.cancelled_at IS NULL) AS total_quantity,
                    (SELECT COALESCE(SUM(sti.base_quantity), 0) FROM stock_transfer_items sti
                     WHERE sti.transfer_id = st.id AND sti.cancelled_at IS NULL) AS total_base_quantity
             FROM stock_transfers st
             LEFT JOIN users u ON u.id = st.created_by
             WHERE st.status <> \'cancelled\' AND st.transfer_type = ?
             ORDER BY st.transfer_date DESC, st.id DESC'
        );
        $stmt->execute([$type === 'packing' ? 'packing' : 'transfer']);
        return $stmt->fetchAll();
    }

    /**
     * Product-level transfer lines for the stock summary. Branch transfers use
     * their logical from/to branches, while ordinary stock transfers keep their
     * free-text location names. The receipt leg of a branch transfer is hidden
     * because the dispatch record already carries the same product lines.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function summaryTransferDetails(PDO $pdo, ?string $locationName = null, int $limit = 20): array
    {
        $sql = 'SELECT st.id AS stock_transfer_id, st.transfer_no AS stock_transfer_no,
                       st.transfer_date, st.status AS stock_status,
                       COALESCE(lf.name, st.from_location) AS from_location,
                       COALESCE(lt.name, st.to_location) AS to_location,
                       COALESCE(bt.transfer_no, st.transfer_no) AS reference_no,
                       bt.id AS branch_transfer_id,
                       bt.status AS branch_transfer_status,
                       p.name AS product_name, p.sku,
                       COALESCE(u.symbol, bu.symbol, \'\') AS unit_symbol,
                       bu.symbol AS base_unit_symbol,
                       sti.quantity, sti.base_quantity
                FROM stock_transfers st
                LEFT JOIN branch_transfers bt ON bt.dispatch_stock_transfer_id = st.id
                LEFT JOIN locations lf ON lf.id = bt.from_location_id
                LEFT JOIN locations lt ON lt.id = bt.to_location_id
                LEFT JOIN stock_transfer_items sti
                       ON sti.transfer_id = st.id AND sti.cancelled_at IS NULL
                LEFT JOIN products p ON p.id = sti.product_id
                LEFT JOIN units u ON u.id = sti.unit_id
                LEFT JOIN units bu ON bu.id = p.base_unit_id
                WHERE st.status <> \'cancelled\' AND st.transfer_type = \'transfer\'
                  AND NOT EXISTS (
                      SELECT 1 FROM branch_transfers br
                       WHERE br.receive_stock_transfer_id = st.id
                  )';
        $params = [];
        if ($locationName !== null && trim($locationName) !== '') {
            $sql .= ' AND (COALESCE(lf.name, st.from_location) = ? OR COALESCE(lt.name, st.to_location) = ?)';
            $params[] = $locationName;
            $params[] = $locationName;
        }
        $sql .= ' ORDER BY st.transfer_date DESC, st.id DESC, p.name ASC, sti.id ASC'
            . ' LIMIT ' . max(1, min(100, $limit));
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function transferFind(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare("SELECT * FROM stock_transfers WHERE id = ? AND status <> 'cancelled' LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<int,array<string,mixed>> */
    public static function transferItems(PDO $pdo, int $transferId): array
    {
        $stmt = $pdo->prepare(
            "SELECT sti.*, p.name AS product_name, p.sku,
                    COALESCE(bu.symbol, base_u.symbol) AS unit_symbol,
                    base_u.symbol AS base_unit_symbol,
                    sb.batch_no, sb.location AS source_location,
                    (SELECT GROUP_CONCAT(CONCAT(sb2.batch_no, ' (', sta.quantity, ' ', base_u.symbol, ')')
                                           SEPARATOR ', ')
                     FROM stock_transfer_allocations sta
                     JOIN stock_batches sb2 ON sb2.id = sta.batch_id
                     WHERE sta.transfer_item_id = sti.id AND sta.status = 'posted') AS allocation_summary
             FROM stock_transfer_items sti
             JOIN products p ON p.id = sti.product_id
             JOIN units base_u ON base_u.id = p.base_unit_id
             LEFT JOIN units bu ON bu.id = sti.unit_id
             LEFT JOIN stock_batches sb ON sb.id = sti.batch_id
             WHERE sti.transfer_id = ? AND sti.cancelled_at IS NULL
             ORDER BY p.name"
        );
        $stmt->execute([$transferId]);
        return $stmt->fetchAll();
    }

    public static function adjustmentFind(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            "SELECT * FROM stock_adjustments WHERE id = ? AND status <> 'cancelled' LIMIT 1"
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function movementFind(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT sm.*, p.name AS product_name, p.sku, sb.batch_no
             FROM stock_movements sm
             JOIN products p ON p.id = sm.product_id
             LEFT JOIN stock_batches sb ON sb.id = sm.batch_id
             WHERE sm.id = ? AND sm.status = \'posted\'
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<string,int> */
    public static function movementTypes(): array
    {
        return [
            'opening' => 1,
            'purchase_add' => 1,
            'sale_return_add' => 1,
            'adjustment_add' => 1,
            'transfer_in' => 1,
            'correction_add' => 1,
            'sale_deduct' => -1,
            'purchase_return_deduct' => -1,
            'adjustment_deduct' => -1,
            'damage_deduct' => -1,
            'wastage_deduct' => -1,
            'transfer_out' => -1,
            'correction_deduct' => -1,
        ];
    }

    /** @return array<string,string> */
    public static function movementTypeLabels(): array
    {
        return [
            'opening' => 'Opening stock (in)',
            'purchase_add' => 'Purchase (in)',
            'sale_return_add' => 'Sale return (in)',
            'adjustment_add' => 'Adjustment (in)',
            'transfer_in' => 'Transfer in',
            'correction_add' => 'Correction (in)',
            'sale_deduct' => 'Sale (out)',
            'purchase_return_deduct' => 'Purchase return (out)',
            'adjustment_deduct' => 'Adjustment (out)',
            'damage_deduct' => 'Damage (out)',
            'wastage_deduct' => 'Wastage (out)',
            'transfer_out' => 'Transfer out',
            'correction_deduct' => 'Correction (out)',
        ];
    }

    /**
     * Transfer rows shaped for the edit form. Automatic allocations keep the
     * batch selector empty so saving does not silently turn them into explicit
     * single-batch transfers.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function transferItemFormRows(PDO $pdo, int $transferId): array
    {
        $rows = [];
        foreach (self::transferItems($pdo, $transferId) as $item) {
            $explicit = (int) ($item['explicit_batch'] ?? 0) === 1;
            $rows[] = [
                'product_id' => (int) $item['product_id'],
                'unit_id' => (int) ($item['unit_id'] ?? 0),
                'batch_id' => $explicit ? (int) ($item['batch_id'] ?? 0) : 0,
                'quantity' => (string) $item['quantity'],
            ];
        }
        return $rows;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public static function transferAllocations(PDO $pdo, int $transferId): array
    {
        $stmt = $pdo->prepare(
            'SELECT sta.*, sti.product_id
             FROM stock_transfer_allocations sta
             JOIN stock_transfer_items sti ON sti.id = sta.transfer_item_id
             WHERE sti.transfer_id = ? AND sti.cancelled_at IS NULL AND sta.status = \'posted\'
             ORDER BY sta.id'
        );
        $stmt->execute([$transferId]);
        return $stmt->fetchAll();
    }

    public static function batchFind(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            self::batchSelect() . ' WHERE sb.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,int>
     */
    public static function addOpening(PDO $pdo, array $rows, ?int $userId): array
    {
        $pdo->beginTransaction();
        try {
            $batchIds = [];
            $insertBatch = $pdo->prepare(
                'INSERT INTO stock_batches(
                    product_id, batch_no, purchase_item_id, expiry_date, received_date,
                    initial_quantity, quantity, purchase_price, location, status, created_at
                 ) VALUES (?,?,NULL,?,?,?,?,?,?,\'active\',NOW())'
            );

            foreach ($rows as $row) {
                $insertBatch->execute([
                    (int) $row['product_id'],
                    (string) $row['batch_no'],
                    self::nullableDate((string) $row['expiry_date']),
                    (string) $row['received_date'],
                    (float) $row['quantity'],
                    (float) $row['quantity'],
                    (float) $row['purchase_price'],
                    (string) $row['location'],
                ]);
                $batchId = (int) $pdo->lastInsertId();
                $batchIds[] = $batchId;
                self::syncProductStock($pdo, (int) $row['product_id']);
                self::recordMovement(
                    $pdo,
                    (int) $row['product_id'],
                    $batchId,
                    'opening',
                    (float) $row['quantity'],
                    (float) $row['purchase_price'],
                    'opening_stock',
                    (string) $batchId,
                    (string) $row['received_date'],
                    $userId,
                    'Opening stock received at ' . $row['location']
                );
            }

            $pdo->commit();
            return $batchIds;
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** @param array<string,mixed> $data */
    public static function adjust(PDO $pdo, array $data, ?int $userId): int
    {
        $pdo->beginTransaction();
        try {
            $productId = (int) $data['product_id'];
            $type = (string) $data['adjustment_type'];
            $quantity = round((float) $data['quantity'], 4);
            $unitId = (int) ($data['unit_id'] ?? 0);
            $conversion = self::adjustmentConversion($pdo, $productId, $type, $unitId, $data);
            $baseQuantity = self::adjustmentBaseQuantity($type, $quantity, $conversion);

            $batchStmt = $pdo->prepare('SELECT * FROM stock_batches WHERE id = ? LIMIT 1 FOR UPDATE');
            $batchStmt->execute([(int) $data['batch_id']]);
            $batch = $batchStmt->fetch();
            if (!$batch || (int) $batch['product_id'] !== $productId) {
                throw new RuntimeException('Select a valid stock batch for this product.');
            }

            $available = (float) $batch['quantity'];
            if ($type !== 'add' && $baseQuantity > $available) {
                throw new RuntimeException('Deduct quantity cannot exceed the available batch quantity.');
            }

            $newQuantity = $type === 'add' ? $available + $baseQuantity : $available - $baseQuantity;
            $newStatus = (string) $batch['status'];
            if ($newQuantity <= 0) {
                $newStatus = 'exhausted';
            } elseif ($newStatus === 'exhausted' || $newStatus === 'expired' || $newStatus === 'negative') {
                $newStatus = 'active';
            }

            $pdo->prepare('UPDATE stock_batches SET quantity = ?, status = ? WHERE id = ?')
                ->execute([$newQuantity, $newStatus, (int) $batch['id']]);

            $adjustmentNo = $type === 'wastage'
                ? self::nextNumber($pdo, 'wastage', 'wastage_prefix', 'WST')
                : self::nextNumber($pdo, 'adjustment', 'adjustment_prefix', 'ADJ');
            $pdo->prepare(
                'INSERT INTO stock_adjustments(
                    adjustment_no, product_id, batch_id, unit_id, conversion_factor,
                    adjustment_type, quantity, base_quantity,
                    reason, adjustment_date, status, adjusted_by, created_at
                 ) VALUES (?,?,?,?,?,?,?,?,?,?,\'completed\',?,NOW())'
            )->execute([
                $adjustmentNo,
                $productId,
                (int) $batch['id'],
                $unitId > 0 ? $unitId : null,
                $conversion,
                $type,
                $quantity,
                $baseQuantity,
                (string) $data['reason'],
                (string) $data['adjustment_date'],
                $userId,
            ]);
            $adjustmentId = (int) $pdo->lastInsertId();

            self::syncProductStock($pdo, $productId);
            $movementId = self::recordMovement(
                $pdo,
                $productId,
                (int) $batch['id'],
                self::adjustmentMovementType($type),
                $type === 'add' ? $baseQuantity : -$baseQuantity,
                (float) $batch['purchase_price'],
                'stock_adjustment',
                (string) $adjustmentId,
                (string) $data['adjustment_date'],
                $userId,
                (string) $data['reason'] . ' (batch ' . $batch['batch_no'] . ')'
            );
            $pdo->prepare('UPDATE stock_adjustments SET movement_id = ? WHERE id = ?')
                ->execute([$movementId, $adjustmentId]);

            $pdo->commit();
            return $adjustmentId;
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @param array<string,mixed> $header
     * @param array<int,array<string,mixed>> $items
     */
    public static function transfer(PDO $pdo, array $header, array $items, ?int $userId): int
    {
        $pdo->beginTransaction();
        try {
            $isPacking = (string) ($header['transfer_type'] ?? 'transfer') === 'packing';
            $transferNo = $isPacking
                ? self::nextNumber($pdo, 'packing', 'packing_prefix', 'PCK')
                : self::nextNumber($pdo, 'transfer', 'transfer_prefix', 'TRF');
            $pdo->prepare(
                'INSERT INTO stock_transfers(
                    transfer_no, from_location, to_location, transfer_date,
                    status, transfer_type, notes, created_by, created_at
                 ) VALUES (?,?,?,?,\'completed\',?,?,?,NOW())'
            )->execute([
                $transferNo,
                (string) $header['from_location'],
                (string) $header['to_location'],
                (string) $header['transfer_date'],
                $isPacking ? 'packing' : 'transfer',
                self::nullable((string) $header['notes']),
                $userId,
            ]);
            $transferId = (int) $pdo->lastInsertId();

            self::applyTransferItems($pdo, $transferId, $header, $items, $userId);

            $pdo->commit();
            return $transferId;
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @param array<string,mixed> $header
     * @param array<int,array<string,mixed>> $items
     */
    private static function applyTransferItems(
        PDO $pdo,
        int $transferId,
        array $header,
        array $items,
        ?int $userId
    ): void {
        $insertItem = $pdo->prepare(
            'INSERT INTO stock_transfer_items(
                transfer_id, product_id, unit_id, conversion_factor, batch_id, quantity,
                base_quantity, explicit_batch
             ) VALUES (?,?,?,?,?,?,?,?)'
        );
        $insertAllocation = $pdo->prepare(
            'INSERT INTO stock_transfer_allocations(
                transfer_item_id, batch_id, quantity, destination_batch_id, out_movement_id, in_movement_id
             ) VALUES (?,?,?,NULL,NULL,NULL)'
        );
        $insertDestinationBatch = $pdo->prepare(
            'INSERT INTO stock_batches(
                product_id, batch_no, purchase_item_id, expiry_date, received_date,
                initial_quantity, quantity, purchase_price, location, pack_unit_id, status, created_at
             ) VALUES (?,?,NULL,?,?,?,?,?,?,?,\'active\',NOW())'
        );
        $isPacking = (string) ($header['transfer_type'] ?? 'transfer') === 'packing';
        $updateAllocation = $pdo->prepare(
            'UPDATE stock_transfer_allocations
             SET destination_batch_id = ?, out_movement_id = ?, in_movement_id = ? WHERE id = ?'
        );

        foreach ($items as $item) {
            $productId = (int) $item['product_id'];
            $unitId = (int) ($item['unit_id'] ?? 0);
            $conversion = max(0.000001, (float) ($item['conversion_factor'] ?? 1));
            $quantity = round((float) $item['quantity'], 4);
            $baseQuantity = round($quantity * $conversion, 4);
            if ($baseQuantity <= 0) {
                throw new RuntimeException('Transfer quantity must be greater than zero.');
            }

            $explicitBatchId = (int) ($item['batch_id'] ?? 0);
            $packUnitId = $isPacking && $unitId > 0 ? $unitId : null;
            if ($isPacking) {
                $toLocation = self::PACKED_LOCATION;
                if ($unitId < 1) {
                    throw new RuntimeException('Select a pack unit for this packing row.');
                }
            } else {
                $toLocation = (string) $header['to_location'];
            }
            if ($explicitBatchId > 0) {
                $batchStmt = $pdo->prepare('SELECT * FROM stock_batches WHERE id = ? LIMIT 1 FOR UPDATE');
                $batchStmt->execute([$explicitBatchId]);
                $source = $batchStmt->fetch();
                if (!$source || (int) $source['product_id'] !== $productId) {
                    throw new RuntimeException('The selected batch does not belong to the selected product.');
                }
                if ($isPacking && (int) ($source['pack_unit_id'] ?? 0) > 0) {
                    throw new RuntimeException('Packed stock cannot be used as the source for another packing record.');
                }
                if ($baseQuantity > round((float) $source['quantity'], 4)) {
                    throw new RuntimeException('Transfer quantity cannot exceed the available batch quantity.');
                }
                $allocations = [['batch' => $source, 'quantity' => $baseQuantity]];
            } else {
                $allocations = self::allocateBatches(
                    $pdo,
                    $productId,
                    (string) $header['from_location'],
                    $baseQuantity,
                    $isPacking
                );
            }

            $insertItem->execute([
                $transferId,
                $productId,
                $unitId > 0 ? $unitId : null,
                $conversion,
                $explicitBatchId > 0 ? $explicitBatchId : (int) ($allocations[0]['batch']['id'] ?? 0),
                $quantity,
                $baseQuantity,
                $explicitBatchId > 0 ? 1 : 0,
            ]);
            $transferItemId = (int) $pdo->lastInsertId();

            $allocated = 0.0;
            foreach ($allocations as $allocation) {
                $source = $allocation['batch'];
                $take = round((float) $allocation['quantity'], 4);
                if ($take <= 0) {
                    continue;
                }
                self::applyBatchDelta($pdo, (int) $source['id'], -$take, 'transfer source');

                $insertDestinationBatch->execute([
                    $productId,
                    (string) $source['batch_no'],
                    self::nullableDate((string) $source['expiry_date']),
                    (string) $header['transfer_date'],
                    $take,
                    $take,
                    (float) $source['purchase_price'],
                    $toLocation,
                    $packUnitId,
                ]);
                $destinationBatchId = (int) $pdo->lastInsertId();

                $insertAllocation->execute([$transferItemId, (int) $source['id'], $take]);
                $allocationId = (int) $pdo->lastInsertId();

                $note = 'From ' . $header['from_location'] . ' to ' . $header['to_location']
                    . '; batch ' . $source['batch_no'];
                $outMovementId = self::recordMovement(
                    $pdo,
                    $productId,
                    (int) $source['id'],
                    'transfer_out',
                    -$take,
                    (float) $source['purchase_price'],
                    'stock_transfer',
                    (string) $transferId,
                    (string) $header['transfer_date'],
                    $userId,
                    $note
                );
                $inMovementId = self::recordMovement(
                    $pdo,
                    $productId,
                    $destinationBatchId,
                    'transfer_in',
                    $take,
                    (float) $source['purchase_price'],
                    'stock_transfer',
                    (string) $transferId,
                    (string) $header['transfer_date'],
                    $userId,
                    $note . ' (destination batch #' . $destinationBatchId . ')'
                );
                $updateAllocation->execute([
                    $destinationBatchId,
                    $outMovementId,
                    $inMovementId,
                    $allocationId,
                ]);
                $allocated = round($allocated + $take, 4);
            }

            if (abs($allocated - $baseQuantity) > 0.0001) {
                throw new RuntimeException('Not enough source stock is available for this transfer.');
            }
            self::syncProductStock($pdo, $productId);
        }
    }

    /**
     * Pick the oldest usable batches at the source location, oldest expiry
     * first, until the requested base quantity is covered.
     *
     * @return array<int,array<string,mixed>>
     */
    private static function allocateBatches(
        PDO $pdo,
        int $productId,
        string $location,
        float $needed,
        bool $bulkOnly = false
    ): array {
        $sql = 'SELECT * FROM stock_batches
                WHERE product_id = ? AND quantity > 0 AND status <> \'damaged\'
                  AND LOWER(TRIM(location)) = LOWER(TRIM(?))';
        if ($bulkOnly) {
            $sql .= ' AND pack_unit_id IS NULL';
        }
        $sql .= ' ORDER BY CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END, expiry_date, received_date, id
                  FOR UPDATE';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$productId, $location]);
        $batches = $stmt->fetchAll();
        if ($batches === []) {
            throw new RuntimeException('No stock is available at the source location for the selected product.');
        }

        $remaining = round($needed, 4);
        $allocations = [];
        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }
            $take = min($remaining, round((float) $batch['quantity'], 4));
            if ($take <= 0) {
                continue;
            }
            $allocations[] = ['batch' => $batch, 'quantity' => round($take, 4)];
            $remaining = round($remaining - $take, 4);
        }
        if ($remaining > 0.000001) {
            throw new RuntimeException('Transfer quantity cannot exceed the available stock at the source location.');
        }

        return $allocations;
    }

    /** @param array<string,mixed> $data */
    public static function updateBatch(PDO $pdo, int $id, array $data): void
    {
        $pdo->prepare(
            'UPDATE stock_batches SET batch_no = ?, expiry_date = ?, location = ?, status = ? WHERE id = ?'
        )->execute([
            (string) $data['batch_no'],
            self::nullableDate((string) $data['expiry_date']),
            (string) $data['location'],
            (string) $data['status'],
            $id,
        ]);
    }

    public static function syncProductStock(PDO $pdo, int $productId): void
    {
        $pdo->prepare(
            'UPDATE products p
             SET stock_qty = COALESCE((
                 SELECT SUM(sb.quantity) FROM stock_batches sb WHERE sb.product_id = p.id
             ), 0)
             WHERE p.id = ?'
        )->execute([$productId]);
    }

    /** @param array<string,mixed> $data */
    public static function updateAdjustment(PDO $pdo, int $id, array $data, ?int $userId): void
    {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                "SELECT * FROM stock_adjustments WHERE id = ? AND status <> 'cancelled' LIMIT 1 FOR UPDATE"
            );
            $stmt->execute([$id]);
            $old = $stmt->fetch();
            if (!$old) {
                throw new RuntimeException('This stock adjustment is no longer available.');
            }

            $oldType = (string) $old['adjustment_type'];
            $newType = (string) $data['adjustment_type'];
            $oldQty = (float) $old['quantity'];
            $newQty = round((float) $data['quantity'], 4);
            $oldBaseQty = self::adjustmentBaseQuantity(
                $oldType,
                $oldQty,
                (float) ($old['conversion_factor'] ?? 1)
            );
            $newProductId = (int) $data['product_id'];
            $newUnitId = (int) ($data['unit_id'] ?? 0);
            $newConversion = self::adjustmentConversion($pdo, $newProductId, $newType, $newUnitId, $data);
            $newBaseQty = self::adjustmentBaseQuantity($newType, $newQty, $newConversion);
            $oldSigned = $oldType === 'add' ? $oldBaseQty : -$oldBaseQty;
            $newSigned = $newType === 'add' ? $newBaseQty : -$newBaseQty;
            $oldBatchId = (int) $old['batch_id'];
            $newBatchId = (int) $data['batch_id'];
            $oldProductId = (int) $old['product_id'];

            if ($oldBatchId > 0) {
                self::applyBatchDelta($pdo, $oldBatchId, -$oldSigned, 'reverse the original adjustment');
            }
            if ($newBatchId > 0) {
                self::applyBatchDelta($pdo, $newBatchId, $newSigned, 'apply the corrected adjustment');
            }
            self::syncProductStock($pdo, $oldProductId);
            if ($newProductId !== $oldProductId) {
                self::syncProductStock($pdo, $newProductId);
            }

            self::cancelAdjustmentMovement($pdo, $id, (int) ($old['movement_id'] ?? 0), $userId, 'Corrected by edit');
            if ($oldBatchId > 0 && abs($oldSigned) > 0.000001) {
                $oldBatch = self::batchFind($pdo, $oldBatchId);
                self::recordCorrectionMovement(
                    $pdo,
                    $oldProductId,
                    $oldBatchId,
                    -$oldSigned,
                    (float) ($oldBatch['purchase_price'] ?? 0),
                    'stock_adjustment_correction',
                    (string) $id,
                    date('Y-m-d'),
                    $userId,
                    'Reversal of adjustment ' . $old['adjustment_no'] . ' before correction',
                    (int) ($old['movement_id'] ?? 0) > 0 ? (int) $old['movement_id'] : null
                );
            }

            $newBatch = self::batchFind($pdo, $newBatchId);
            $newMovementId = self::recordMovement(
                $pdo,
                $newProductId,
                $newBatchId,
                self::adjustmentMovementType($newType),
                $newSigned,
                (float) ($newBatch['purchase_price'] ?? 0),
                'stock_adjustment',
                (string) $id,
                (string) $data['adjustment_date'],
                $userId,
                (string) $data['reason'] . ' (batch ' . (string) ($newBatch['batch_no'] ?? $newBatchId) . ')'
            );

            $pdo->prepare(
                'UPDATE stock_adjustments
                 SET product_id = ?, batch_id = ?, unit_id = ?, conversion_factor = ?,
                     adjustment_type = ?, quantity = ?, base_quantity = ?, reason = ?,
                     adjustment_date = ?, status = \'completed\', movement_id = ?, updated_by = ?
                 WHERE id = ?'
            )->execute([
                $newProductId,
                $newBatchId,
                $newUnitId > 0 ? $newUnitId : null,
                $newConversion,
                $newType,
                $newQty,
                $newBaseQty,
                (string) $data['reason'],
                (string) $data['adjustment_date'],
                $newMovementId,
                $userId,
                $id,
            ]);

            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function deleteAdjustment(PDO $pdo, int $id, string $reason, ?int $userId): void
    {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                "SELECT * FROM stock_adjustments WHERE id = ? AND status <> 'cancelled' LIMIT 1 FOR UPDATE"
            );
            $stmt->execute([$id]);
            $old = $stmt->fetch();
            if (!$old) {
                throw new RuntimeException('This stock adjustment is no longer available.');
            }

            $type = (string) $old['adjustment_type'];
            $baseQty = self::adjustmentBaseQuantity(
                $type,
                (float) $old['quantity'],
                (float) ($old['conversion_factor'] ?? 1)
            );
            $signed = $type === 'add' ? $baseQty : -$baseQty;
            $batchId = (int) $old['batch_id'];
            $productId = (int) $old['product_id'];
            if ($batchId > 0 && abs($signed) > 0.000001) {
                self::applyBatchDelta($pdo, $batchId, -$signed, 'reverse the cancelled adjustment');
            }
            self::syncProductStock($pdo, $productId);

            self::cancelAdjustmentMovement($pdo, $id, (int) ($old['movement_id'] ?? 0), $userId, $reason);
            if ($batchId > 0 && abs($signed) > 0.000001) {
                $batch = self::batchFind($pdo, $batchId);
                self::recordCorrectionMovement(
                    $pdo,
                    $productId,
                    $batchId,
                    -$signed,
                    (float) ($batch['purchase_price'] ?? 0),
                    'stock_adjustment_correction',
                    (string) $id,
                    date('Y-m-d'),
                    $userId,
                    'Reversal of cancelled adjustment ' . $old['adjustment_no'] . '. Reason: ' . $reason,
                    (int) ($old['movement_id'] ?? 0) > 0 ? (int) $old['movement_id'] : null
                );
            }

            $pdo->prepare(
                "UPDATE stock_adjustments
                 SET status = 'cancelled', cancelled_at = NOW(), cancelled_by = ?,
                     delete_reason = ?, updated_by = ?
                 WHERE id = ?"
            )->execute([$userId, self::nullable($reason), $userId, $id]);

            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** @param array<string,mixed> $header @param array<int,array<string,mixed>> $items */
    public static function updateTransfer(PDO $pdo, int $id, array $header, array $items, ?int $userId): void
    {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                "SELECT * FROM stock_transfers WHERE id = ? AND status <> 'cancelled' LIMIT 1 FOR UPDATE"
            );
            $stmt->execute([$id]);
            $transfer = $stmt->fetch();
            if (!$transfer) {
                throw new RuntimeException('This stock transfer is no longer available.');
            }

            self::reverseTransfer($pdo, $transfer, $userId, 'Corrected by edit', false, '');

            $pdo->prepare(
                "UPDATE stock_transfers
                 SET from_location = ?, to_location = ?, transfer_date = ?, notes = ?,
                     status = 'completed', updated_by = ?
                 WHERE id = ?"
            )->execute([
                (string) $header['from_location'],
                (string) $header['to_location'],
                (string) $header['transfer_date'],
                self::nullable((string) $header['notes']),
                $userId,
                $id,
            ]);

            self::applyTransferItems($pdo, $id, $header, $items, $userId);
            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function deleteTransfer(PDO $pdo, int $id, string $reason, ?int $userId): void
    {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                "SELECT * FROM stock_transfers WHERE id = ? AND status <> 'cancelled' LIMIT 1 FOR UPDATE"
            );
            $stmt->execute([$id]);
            $transfer = $stmt->fetch();
            if (!$transfer) {
                throw new RuntimeException('This stock transfer is no longer available.');
            }

            self::reverseTransfer($pdo, $transfer, $userId, $reason, true, $reason);
            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** @param array<string,mixed> $data */
    public static function updateMovement(PDO $pdo, int $id, array $data, ?int $userId): void
    {
        $pdo->beginTransaction();
        try {
            $old = self::movementForUpdate($pdo, $id);
            if (!$old) {
                throw new RuntimeException('This stock movement is no longer available.');
            }
            $types = self::movementTypes();
            $newType = (string) $data['movement_type'];
            if (!isset($types[$newType])) {
                throw new RuntimeException('Stock movement type is invalid.');
            }

            $oldQty = (float) $old['quantity'];
            $newQty = $types[$newType] * abs((float) $data['quantity']);
            $oldBatchId = (int) $old['batch_id'];
            $newBatchId = (int) $data['batch_id'];
            $oldProductId = (int) $old['product_id'];
            $newProductId = (int) $data['product_id'];
            if ($newBatchId < 1) {
                throw new RuntimeException('Select a valid stock batch.');
            }
            $batch = self::batchFind($pdo, $newBatchId);
            if (!$batch || (int) $batch['product_id'] !== $newProductId) {
                throw new RuntimeException('The selected batch does not belong to this product.');
            }

            if ($oldBatchId > 0 && abs($oldQty) > 0.000001) {
                self::applyBatchDelta($pdo, $oldBatchId, -$oldQty, 'reverse the original movement');
            }
            if (abs($newQty) > 0.000001) {
                self::applyBatchDelta($pdo, $newBatchId, $newQty, 'apply the corrected movement');
            }
            self::syncProductStock($pdo, $oldProductId);
            if ($newProductId !== $oldProductId) {
                self::syncProductStock($pdo, $newProductId);
            }

            self::cancelMovement($pdo, $id, $userId, 'Corrected by edit', null);
            if ($oldBatchId > 0 && abs($oldQty) > 0.000001) {
                $oldBatch = self::batchFind($pdo, $oldBatchId);
                self::recordCorrectionMovement(
                    $pdo,
                    $oldProductId,
                    $oldBatchId,
                    -$oldQty,
                    (float) ($oldBatch['purchase_price'] ?? 0),
                    'stock_movement_correction',
                    (string) $id,
                    date('Y-m-d'),
                    $userId,
                    'Reversal of movement #' . $id . ' before correction',
                    $id
                );
            }

            $referenceType = (string) ($old['reference_type'] ?? '') !== ''
                ? (string) $old['reference_type']
                : 'stock_movement_correction';
            $referenceId = (string) ($old['reference_id'] ?? '') !== '' ? (string) $old['reference_id'] : (string) $id;
            self::recordMovement(
                $pdo,
                $newProductId,
                $newBatchId,
                $newType,
                $newQty,
                (float) ($data['unit_cost'] ?? $batch['purchase_price']),
                $referenceType,
                $referenceId,
                (string) $data['movement_date'],
                $userId,
                'Corrected from movement #' . $id . '. ' . (string) ($data['notes'] ?? ''),
                $id
            );

            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function deleteMovement(PDO $pdo, int $id, string $reason, ?int $userId): void
    {
        $pdo->beginTransaction();
        try {
            $old = self::movementForUpdate($pdo, $id);
            if (!$old) {
                throw new RuntimeException('This stock movement is no longer available.');
            }
            $quantity = (float) $old['quantity'];
            $batchId = (int) $old['batch_id'];
            $productId = (int) $old['product_id'];

            if ($batchId > 0 && abs($quantity) > 0.000001) {
                self::applyBatchDelta($pdo, $batchId, -$quantity, 'reverse the cancelled movement');
            }
            self::syncProductStock($pdo, $productId);

            self::cancelMovement($pdo, $id, $userId, $reason, null);
            if ($batchId > 0 && abs($quantity) > 0.000001) {
                $batch = self::batchFind($pdo, $batchId);
                self::recordCorrectionMovement(
                    $pdo,
                    $productId,
                    $batchId,
                    -$quantity,
                    (float) ($batch['purchase_price'] ?? $old['unit_cost']),
                    'stock_movement_correction',
                    (string) $id,
                    date('Y-m-d'),
                    $userId,
                    'Reversal of cancelled movement #' . $id . '. Reason: ' . $reason,
                    $id
                );
            }

            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** @param array<string,mixed> $transfer */
    private static function reverseTransfer(
        PDO $pdo,
        array $transfer,
        ?int $userId,
        string $reason,
        bool $cancelHeader,
        string $deleteReason
    ): void {
        $transferId = (int) $transfer['id'];
        $allocations = self::transferAllocations($pdo, $transferId);
        $products = [];

        foreach ($allocations as $allocation) {
            $sourceBatchId = (int) $allocation['batch_id'];
            $destinationBatchId = (int) ($allocation['destination_batch_id'] ?? 0);
            $quantity = round((float) $allocation['quantity'], 4);
            $productId = (int) $allocation['product_id'];
            $products[$productId] = true;

            if ($destinationBatchId < 1) {
                throw new RuntimeException(
                    'This transfer cannot be corrected because its destination batch is missing. Restore the backup before trying again.'
                );
            }

            self::applyBatchDelta($pdo, $sourceBatchId, $quantity, 'restore transfer source stock');
            self::applyBatchDelta($pdo, $destinationBatchId, -$quantity, 'reverse transfer destination stock');

            $outMovementId = (int) ($allocation['out_movement_id'] ?? 0);
            if ($outMovementId < 1) {
                $outMovementId = (int) (self::findTransferMovement(
                    $pdo,
                    $transferId,
                    'transfer_out',
                    $sourceBatchId,
                    -$quantity
                ) ?? 0);
            }
            $inMovementId = (int) ($allocation['in_movement_id'] ?? 0);
            if ($inMovementId < 1) {
                $inMovementId = (int) (self::findTransferMovement(
                    $pdo,
                    $transferId,
                    'transfer_in',
                    $destinationBatchId,
                    $quantity
                ) ?? 0);
            }
            self::cancelMovement($pdo, $outMovementId, $userId, $reason, null);
            self::cancelMovement($pdo, $inMovementId, $userId, $reason, null);

            $sourceBatch = self::batchFind($pdo, $sourceBatchId);
            $unitCost = (float) ($sourceBatch['purchase_price'] ?? 0);
            $note = 'Reversal of transfer ' . $transfer['transfer_no'] . ' allocation #' . $allocation['id']
                . '. Reason: ' . $reason;
            self::recordCorrectionMovement(
                $pdo,
                $productId,
                $sourceBatchId,
                $quantity,
                $unitCost,
                'stock_transfer_correction',
                (string) $transferId,
                date('Y-m-d'),
                $userId,
                $note . ' (source restored)',
                $outMovementId > 0 ? $outMovementId : null
            );
            self::recordCorrectionMovement(
                $pdo,
                $productId,
                $destinationBatchId,
                -$quantity,
                $unitCost,
                'stock_transfer_correction',
                (string) $transferId,
                date('Y-m-d'),
                $userId,
                $note . ' (destination reversed)',
                $inMovementId > 0 ? $inMovementId : null
            );

            $pdo->prepare(
                "UPDATE stock_transfer_allocations
                 SET status = 'cancelled', cancelled_at = NOW() WHERE id = ?"
            )->execute([(int) $allocation['id']]);
        }

        $pdo->prepare('UPDATE stock_transfer_items SET cancelled_at = NOW() WHERE transfer_id = ? AND cancelled_at IS NULL')
            ->execute([$transferId]);
        foreach (array_keys($products) as $productId) {
            self::syncProductStock($pdo, (int) $productId);
        }

        if ($cancelHeader) {
            $pdo->prepare(
                "UPDATE stock_transfers
                 SET status = 'cancelled', cancelled_at = NOW(), cancelled_by = ?,
                     delete_reason = ?, updated_by = ?
                 WHERE id = ?"
            )->execute([$userId, self::nullable($deleteReason), $userId, $transferId]);
        }
    }

    /** @return array<string,mixed>|null */
    private static function movementForUpdate(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT * FROM stock_movements WHERE id = ? AND status = \'posted\' LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private static function findTransferMovement(
        PDO $pdo,
        int $transferId,
        string $type,
        int $batchId,
        float $quantity
    ): ?int {
        $stmt = $pdo->prepare(
            'SELECT id FROM stock_movements
             WHERE reference_type = \'stock_transfer\' AND reference_id = ?
               AND movement_type = ? AND batch_id = ? AND quantity = ? AND status = \'posted\'
             ORDER BY id LIMIT 1'
        );
        $stmt->execute([(string) $transferId, $type, $batchId, $quantity]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    private static function cancelAdjustmentMovement(
        PDO $pdo,
        int $adjustmentId,
        int $movementId,
        ?int $userId,
        string $reason
    ): void {
        if ($movementId > 0) {
            self::cancelMovement($pdo, $movementId, $userId, $reason, null);
            return;
        }
        $stmt = $pdo->prepare(
            'SELECT id FROM stock_movements
             WHERE reference_type = \'stock_adjustment\' AND reference_id = ? AND status = \'posted\'
             ORDER BY id'
        );
        $stmt->execute([(string) $adjustmentId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            self::cancelMovement($pdo, (int) $id, $userId, $reason, null);
        }
    }

    private static function cancelMovement(
        PDO $pdo,
        int $id,
        ?int $userId,
        string $reason,
        ?int $reversalOfId
    ): void {
        if ($id < 1) {
            return;
        }
        $pdo->prepare(
            "UPDATE stock_movements
             SET status = 'cancelled', cancelled_at = NOW(), cancelled_by = ?,
                 cancel_reason = ?, reversal_of_id = COALESCE(?, reversal_of_id), updated_by = ?
             WHERE id = ? AND status = 'posted'"
        )->execute([$userId, self::nullable($reason), $reversalOfId, $userId, $id]);
    }

    private static function recordCorrectionMovement(
        PDO $pdo,
        int $productId,
        int $batchId,
        float $quantity,
        float $unitCost,
        string $referenceType,
        string $referenceId,
        string $movementDate,
        ?int $userId,
        string $notes,
        ?int $reversalOfId
    ): int {
        return self::recordMovement(
            $pdo,
            $productId,
            $batchId,
            $quantity >= 0 ? 'correction_add' : 'correction_deduct',
            $quantity,
            $unitCost,
            $referenceType,
            $referenceId,
            $movementDate,
            $userId,
            $notes,
            $reversalOfId
        );
    }

    /** @return array<string,mixed> */
    private static function applyBatchDelta(
        PDO $pdo,
        int $batchId,
        float $delta,
        string $context
    ): array {
        $stmt = $pdo->prepare('SELECT * FROM stock_batches WHERE id = ? LIMIT 1 FOR UPDATE');
        $stmt->execute([$batchId]);
        $batch = $stmt->fetch();
        if (!$batch) {
            throw new RuntimeException('A stock batch used by this record no longer exists.');
        }

        $newQuantity = round((float) $batch['quantity'] + $delta, 4);
        if ($newQuantity < -0.000001) {
            throw new RuntimeException(
                'Not enough stock in batch ' . $batch['batch_no'] . ' to ' . $context
                . '. Correct the batch stock first.'
            );
        }
        if (abs($newQuantity) < 0.000001) {
            $newQuantity = 0.0;
        }

        $status = (string) $batch['status'];
        if ($newQuantity <= 0) {
            $status = 'exhausted';
        } elseif ($status === 'exhausted' || $status === 'negative') {
            $status = 'active';
        }
        $pdo->prepare('UPDATE stock_batches SET quantity = ?, status = ? WHERE id = ?')
            ->execute([$newQuantity, $status, $batchId]);
        $batch['quantity'] = $newQuantity;
        $batch['status'] = $status;
        return $batch;
    }

    private static function batchSelect(): string
    {
        return 'SELECT sb.*, p.name AS product_name, p.sku, u.name AS unit_name,
                       u.symbol AS unit_symbol, pu.name AS pack_unit_name,
                       pu.symbol AS pack_unit_symbol,
                       DATEDIFF(sb.expiry_date, CURDATE()) AS expiry_days,
                       CASE
                           WHEN sb.quantity < 0 THEN \'negative\'
                        WHEN sb.quantity = 0 THEN \'exhausted\'
                           WHEN sb.expiry_date IS NOT NULL AND sb.expiry_date < CURDATE() THEN \'expired\'
                           ELSE sb.status
                       END AS display_status
                FROM stock_batches sb
                JOIN products p ON p.id = sb.product_id
                JOIN units u ON u.id = p.base_unit_id
                LEFT JOIN units pu ON pu.id = sb.pack_unit_id';
    }

    public static function recordMovement(
        PDO $pdo,
        int $productId,
        ?int $batchId,
        string $type,
        float $quantity,
        float $unitCost,
        string $referenceType,
        string $referenceId,
        string $movementDate,
        ?int $userId,
        string $notes,
        ?int $reversalOfId = null
    ): int {
        $stmt = $pdo->prepare('SELECT stock_qty FROM products WHERE id = ? LIMIT 1');
        $stmt->execute([$productId]);
        $balanceAfter = (float) $stmt->fetchColumn();

        $insert = $pdo->prepare(
            'INSERT INTO stock_movements(
                product_id, batch_id, movement_type, quantity, balance_after, unit_cost,
                reference_type, reference_id, movement_date, created_by, notes,
                reversal_of_id, created_at
             ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW())'
        );
        $insert->execute([
            $productId,
            $batchId,
            $type,
            $quantity,
            $balanceAfter,
            $unitCost,
            $referenceType,
            $referenceId,
            strpos($movementDate, ':') === false ? $movementDate . ' 00:00:00' : $movementDate,
            $userId,
            self::nullable($notes),
            $reversalOfId,
        ]);
        return (int) $pdo->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    private static function adjustmentConversion(
        PDO $pdo,
        int $productId,
        string $type,
        int $unitId,
        array $data
    ): float {
        if ($type !== 'wastage' || $unitId < 1) {
            return 1.0;
        }
        $unit = UnitConversionService::resolve($pdo, $productId, $unitId);
        if ((int) $unit['unit_id'] !== $unitId) {
            throw new RuntimeException('The selected wastage unit is not available for this product.');
        }
        return max(0.000001, (float) $unit['conversion_factor']);
    }

    private static function adjustmentBaseQuantity(string $type, float $quantity, float $conversion): float
    {
        $factor = $type === 'wastage' ? max(0.000001, $conversion) : 1.0;
        return round($quantity * $factor, 4);
    }

    private static function adjustmentMovementType(string $type): string
    {
        if ($type === 'wastage') {
            return 'wastage_deduct';
        }
        return $type === 'add' ? 'adjustment_add' : 'adjustment_deduct';
    }

    private static function nextNumber(PDO $pdo, string $documentType, string $prefixKey, string $defaultPrefix): string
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
        $number = (int) $stmt->fetchColumn();
        if ($number < 1) {
            $number = 1;
        }

        $pdo->prepare(
            'UPDATE document_sequences SET next_number = next_number + 1
             WHERE document_type = ? AND prefix = ? AND sequence_year = ?'
        )->execute([$documentType, $prefix, $year]);

        return $prefix . '/' . $year . '/' . str_pad((string) $number, 5, '0', STR_PAD_LEFT);
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }

    private static function nullableDate(string $value): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
