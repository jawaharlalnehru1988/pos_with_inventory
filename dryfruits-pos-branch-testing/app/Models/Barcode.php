<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Barcode
{
    /** @return array<int,array<string,mixed>> */
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT \'product\' AS scope, p.id AS target_id, p.id AS product_id, p.base_unit_id AS unit_id,
                    p.name, p.sku, \'Base\' AS unit_name, u.symbol AS unit_symbol,
                    p.barcode, p.status, p.retail_price,
                    COALESCE((SELECT tr.gst_percent FROM tax_rates tr
                              WHERE tr.hsn_code = p.hsn_code AND tr.status = 1
                              ORDER BY tr.effective_from DESC, tr.id DESC LIMIT 1), p.gst_percent) AS gst_percent,
                    p.label_discount_percent,
                    p.best_before, c.label_discount_percent AS category_discount_percent,
                    s.shop_name AS company_name
             FROM products p
             JOIN units u ON u.id = p.base_unit_id
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN shop_settings s ON s.id = 1
             WHERE p.barcode IS NOT NULL AND p.barcode <> \'\'

             UNION ALL

             SELECT \'unit\' AS scope, pu.id AS target_id, p.id AS product_id, pu.unit_id AS unit_id,
                    p.name, p.sku, u.name AS unit_name, u.symbol AS unit_symbol,
                    pu.barcode, pu.status, pu.selling_price AS retail_price,
                    COALESCE((SELECT tr.gst_percent FROM tax_rates tr
                              WHERE tr.hsn_code = p.hsn_code AND tr.status = 1
                              ORDER BY tr.effective_from DESC, tr.id DESC LIMIT 1), p.gst_percent) AS gst_percent,
                    p.label_discount_percent, p.best_before,
                    c.label_discount_percent AS category_discount_percent,
                    s.shop_name AS company_name
             FROM product_units pu
             JOIN products p ON p.id = pu.product_id
             JOIN units u ON u.id = pu.unit_id
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN shop_settings s ON s.id = 1
             WHERE pu.barcode IS NOT NULL AND pu.barcode <> \'\' AND pu.is_base = 0

             ORDER BY name, scope, unit_name'
        )->fetchAll();
    }

    /**
     * Rows shown in barcode management. Unlike all(), this includes additional
     * units that do not have a barcode yet so they can be generated or edited.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function managementRows(PDO $pdo): array
    {
        $rows = $pdo->query(
            'SELECT \'product\' AS scope, p.id AS target_id, p.id AS product_id, p.base_unit_id AS unit_id,
                    p.name, p.sku, \'Base\' AS unit_name, u.symbol AS unit_symbol, u.symbol AS base_unit_symbol,
                    1.000000 AS conversion_factor,
                    p.barcode, p.status, p.retail_price,
                    COALESCE((SELECT tr.gst_percent FROM tax_rates tr
                              WHERE tr.hsn_code = p.hsn_code AND tr.status = 1
                              ORDER BY tr.effective_from DESC, tr.id DESC LIMIT 1), p.gst_percent) AS gst_percent,
                    p.label_discount_percent,
                    p.best_before, c.label_discount_percent AS category_discount_percent,
                    s.shop_name AS company_name,
                    COALESCE((SELECT SUM(sb.quantity) FROM stock_batches sb
                              WHERE sb.product_id = p.id AND sb.pack_unit_id IS NULL
                                AND sb.quantity > 0 AND sb.status <> \'damaged\'), 0) AS bulk_qty
             FROM products p
             JOIN units u ON u.id = p.base_unit_id
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN shop_settings s ON s.id = 1
             WHERE p.barcode IS NOT NULL AND p.barcode <> \'\'

             UNION ALL

             SELECT \'unit\' AS scope, pu.id AS target_id, p.id AS product_id, pu.unit_id AS unit_id,
                    p.name, p.sku, u.name AS unit_name, u.symbol AS unit_symbol, bu.symbol AS base_unit_symbol,
                    pu.conversion_factor AS conversion_factor,
                    pu.barcode, pu.status, pu.selling_price AS retail_price,
                    COALESCE((SELECT tr.gst_percent FROM tax_rates tr
                              WHERE tr.hsn_code = p.hsn_code AND tr.status = 1
                              ORDER BY tr.effective_from DESC, tr.id DESC LIMIT 1), p.gst_percent) AS gst_percent,
                    p.label_discount_percent, p.best_before,
                    c.label_discount_percent AS category_discount_percent,
                    s.shop_name AS company_name,
                    COALESCE((SELECT SUM(sb.quantity) FROM stock_batches sb
                              WHERE sb.product_id = p.id AND sb.pack_unit_id IS NULL
                                AND sb.quantity > 0 AND sb.status <> \'damaged\'), 0) AS bulk_qty
             FROM product_units pu
             JOIN products p ON p.id = pu.product_id
             JOIN units u ON u.id = pu.unit_id
             JOIN units bu ON bu.id = p.base_unit_id
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN shop_settings s ON s.id = 1
             WHERE pu.is_base = 0

             ORDER BY name, scope, unit_name'
        )->fetchAll();

        $packedCounts = Stock::packedPackageCounts($pdo);
        foreach ($rows as &$row) {
            $prodId = (int) ($row['product_id'] ?? 0);
            $unitId = (int) ($row['unit_id'] ?? 0);
            if (($row['scope'] ?? '') === 'unit') {
                $packedInfo = $packedCounts[$prodId][$unitId] ?? null;
                $row['packed_count'] = $packedInfo ? (float) ($packedInfo['package_count'] ?? 0) : 0.0;
                $row['packed_base_qty'] = $packedInfo ? (float) ($packedInfo['base_quantity'] ?? 0) : 0.0;
            } else {
                $totalPackedBase = 0.0;
                foreach ($packedCounts[$prodId] ?? [] as $pRow) {
                    $totalPackedBase += (float) ($pRow['base_quantity'] ?? 0);
                }
                $row['packed_count'] = 0.0;
                $row['packed_base_qty'] = round($totalPackedBase, 4);
            }
            $row['bulk_qty'] = round((float) ($row['bulk_qty'] ?? 0), 4);
            $row['conversion_factor'] = round(max(0.000001, (float) ($row['conversion_factor'] ?? 1)), 6);
        }
        unset($row);

        return $rows;
    }

    /** @return array<int,array<string,mixed>> */
    public static function targets(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT \'product\' AS scope, p.id AS target_id,
                    p.name, \'Base unit barcode\' AS unit_label,
                    COALESCE(p.barcode, \'\') AS current_barcode
             FROM products p WHERE p.status = 1

             UNION ALL

             SELECT \'unit\' AS scope, pu.id AS target_id,
                    p.name, CONCAT(u.name, \' barcode\') AS unit_label,
                    COALESCE(pu.barcode, \'\') AS current_barcode
             FROM product_units pu
             JOIN products p ON p.id = pu.product_id
             JOIN units u ON u.id = pu.unit_id
             WHERE pu.is_base = 0 AND pu.status = 1 AND p.status = 1

             ORDER BY name, unit_label'
        )->fetchAll();
    }

    public static function productTarget(PDO $pdo, int $productId): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT p.*, u.symbol AS unit_symbol FROM products p
             JOIN units u ON u.id = p.base_unit_id WHERE p.id = ? LIMIT 1'
        );
        $stmt->execute([$productId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function unitTarget(PDO $pdo, int $unitRowId): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT pu.*, p.name AS product_name, p.id AS product_id,
                    u.name AS unit_name, u.symbol AS unit_symbol
             FROM product_units pu
             JOIN products p ON p.id = pu.product_id
             JOIN units u ON u.id = pu.unit_id
             WHERE pu.id = ? LIMIT 1'
        );
        $stmt->execute([$unitRowId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function inUse(PDO $pdo, string $barcode, string $scope, int $targetId, int $productId): bool
    {
        if ($barcode === '') {
            return false;
        }

        $productFlag = $scope === 'product' ? 1 : 0;
        $stmt = $pdo->prepare(
            'SELECT
                (SELECT COUNT(*) FROM products WHERE barcode = ? AND id <> ?)
              + (SELECT COUNT(*) FROM product_units
                 WHERE barcode = ? AND id <> ?
                   AND NOT (? = 1 AND product_id = ? AND is_base = 1)) AS total'
        );
        $stmt->execute([$barcode, $scope === 'product' ? $targetId : 0, $barcode, $scope === 'unit' ? $targetId : 0, $productFlag, $productId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Generate a unique barcode for every additional unit that does not have
     * one. Called after product saves and from Barcode Management, so existing
     * products are backfilled without touching the database schema.
     */
    public static function assignMissingUnitBarcodes(PDO $pdo, int $productId = 0): int
    {
        $sql = 'SELECT pu.id, pu.product_id
                FROM product_units pu
                JOIN products p ON p.id = pu.product_id
                WHERE pu.is_base = 0 AND (pu.barcode IS NULL OR pu.barcode = \'\')';
        $params = [];
        if ($productId > 0) {
            $sql .= ' AND pu.product_id = ?';
            $params[] = $productId;
        }
        $sql .= ' ORDER BY pu.id';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $missing = $stmt->fetchAll();

        $assigned = 0;
        foreach ($missing as $row) {
            $unitRowId = (int) $row['id'];
            $ownerId = (int) $row['product_id'];
            for ($attempt = 0; $attempt < 10; $attempt++) {
                $candidate = Product::generateBarcode($pdo, $ownerId, 100000 + $unitRowId + $attempt);
                if (self::inUse($pdo, $candidate, 'unit', $unitRowId, $ownerId)) {
                    continue;
                }
                $update = $pdo->prepare('UPDATE product_units SET barcode = ? WHERE id = ? AND (barcode IS NULL OR barcode = \'\')');
                $update->execute([$candidate, $unitRowId]);
                $assigned += $update->rowCount();
                break;
            }
        }
        return $assigned;
    }

    public static function assign(PDO $pdo, string $scope, int $targetId, string $barcode): void
    {
        $pdo->beginTransaction();
        try {
            if ($scope === 'product') {
                $pdo->prepare('UPDATE products SET barcode = ? WHERE id = ?')->execute([$barcode, $targetId]);
                $pdo->prepare('UPDATE product_units SET barcode = ? WHERE product_id = ? AND is_base = 1')
                    ->execute([$barcode, $targetId]);
            } else {
                $pdo->prepare('UPDATE product_units SET barcode = ? WHERE id = ?')->execute([$barcode, $targetId]);
            }
            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function clear(PDO $pdo, string $scope, int $targetId): void
    {
        $pdo->beginTransaction();
        try {
            if ($scope === 'product') {
                $pdo->prepare('UPDATE products SET barcode = NULL WHERE id = ?')->execute([$targetId]);
                $pdo->prepare('UPDATE product_units SET barcode = NULL WHERE product_id = ? AND is_base = 1')
                    ->execute([$targetId]);
            } else {
                $pdo->prepare('UPDATE product_units SET barcode = NULL WHERE id = ?')->execute([$targetId]);
            }
            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** @return array<string,string> */
    public static function labelSettings(PDO $pdo): array
    {
        return [
            'barcode_symbology' => settings_get($pdo, 'barcode_symbology', 'C128'),
            'barcode_label_size' => settings_get($pdo, 'barcode_label_size', '50x25'),
            'barcode_prefix' => settings_get($pdo, 'barcode_prefix', '890'),
            'barcode_show_name' => settings_get($pdo, 'barcode_show_name', '1'),
            'barcode_show_price' => settings_get($pdo, 'barcode_show_price', '0'),
            'barcode_label_copies' => settings_get($pdo, 'barcode_label_copies', '1'),
        ];
    }
}
