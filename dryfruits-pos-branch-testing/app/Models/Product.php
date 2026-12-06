<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Product
{
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT p.*, c.name AS category_name, b.name AS brand_name,
                    u.name AS unit_name, u.symbol AS unit_symbol,
                    COALESCE((SELECT tr.gst_percent FROM tax_rates tr
                              WHERE tr.hsn_code = p.hsn_code AND tr.status = 1
                              ORDER BY tr.effective_from DESC, tr.id DESC LIMIT 1), p.gst_percent) AS effective_gst
             FROM products p
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN brands b ON b.id = p.brand_id
             JOIN units u ON u.id = p.base_unit_id
             ORDER BY p.name'
        )->fetchAll();
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findBySku(PDO $pdo, string $sku, int $excludeId = 0): ?array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }
        $stmt = $pdo->prepare('SELECT * FROM products WHERE sku = ? AND id <> ? LIMIT 1');
        $stmt->execute([$sku, $excludeId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findByBarcode(PDO $pdo, string $barcode, int $excludeId = 0): ?array
    {
        $barcode = trim($barcode);
        if ($barcode === '') {
            return null;
        }
        $stmt = $pdo->prepare(
            'SELECT p.* FROM products p
             WHERE p.id <> ? AND (p.barcode = ? OR EXISTS (
                 SELECT 1 FROM product_units pu WHERE pu.product_id = p.id AND pu.barcode = ?
             )) LIMIT 1'
        );
        $stmt->execute([$excludeId, $barcode, $barcode]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function units(PDO $pdo, int $productId): array
    {
        $stmt = $pdo->prepare(
            'SELECT pu.*, u.name AS unit_name, u.symbol AS unit_symbol
             FROM product_units pu JOIN units u ON u.id = pu.unit_id
             WHERE pu.product_id = ?
             ORDER BY pu.is_base DESC, u.name'
        );
        $stmt->execute([$productId]);
        return $stmt->fetchAll();
    }

    public static function create(PDO $pdo, array $data, ?int $createdBy): int
    {
        $hasManualRetail = schema_has_column($pdo, 'products', 'retail_price_manual');

        $columns = [
            'name', 'sku', 'barcode', 'category_id', 'brand_id', 'country_origin', 'hsn_code',
            'item_type', 'created_source', 'allow_negative_stock', 'gst_percent',
            'base_unit_id', 'purchase_price', 'retail_price',
        ];
        $params = [
            $data['name'],
            self::nullable($data['sku'] ?? ''),
            self::nullable($data['barcode'] ?? ''),
            self::nullableId($data['category_id'] ?? 0),
            self::nullableId($data['brand_id'] ?? 0),
            self::nullable($data['country_origin'] ?? ''),
            self::nullable($data['hsn_code'] ?? ''),
            (string) ($data['item_type'] ?? 'product'),
            (string) ($data['created_source'] ?? 'manual'),
            (int) ($data['allow_negative_stock'] ?? 1),
            (float) ($data['gst_percent'] ?? 0),
            (int) $data['base_unit_id'],
            (float) ($data['purchase_price'] ?? 0),
            (float) ($data['retail_price'] ?? 0),
        ];
        if ($hasManualRetail) {
            $columns[] = 'retail_price_manual';
            $params[] = self::manualRetailValue($data);
        }
        array_push($columns,
            'wholesale_price', 'mrp', 'min_stock', 'max_stock', 'stock_qty', 'image_path',
            'label_discount_percent', 'best_before', 'best_before_alert_days',
            'description', 'status', 'created_by', 'created_at'
        );
        array_push($params,
            (float) ($data['wholesale_price'] ?? 0),
            (float) ($data['mrp'] ?? 0),
            (float) ($data['min_stock'] ?? 0),
            (float) ($data['max_stock'] ?? 0),
            self::nullable($data['image_path'] ?? ''),
            (float) ($data['label_discount_percent'] ?? 0),
            self::nullable($data['best_before'] ?? ''),
            self::nullableAlertDays($data['best_before_alert_days'] ?? ''),
            self::nullable($data['description'] ?? ''),
            (int) ($data['status'] ?? 1),
            $createdBy
        );

        $placeholders = [];
        foreach ($columns as $column) {
            $placeholders[] = match ($column) {
                'stock_qty' => '0',
                'created_at' => 'NOW()',
                default => '?',
            };
        }
        $stmt = $pdo->prepare(
            'INSERT INTO products(' . implode(',', $columns) . ') VALUES (' . implode(',', $placeholders) . ')'
        );
        $stmt->execute($params);
        return (int) $pdo->lastInsertId();
    }

    public static function update(PDO $pdo, int $id, array $data, ?string $imagePath = null): void
    {
        $hasManualRetail = schema_has_column($pdo, 'products', 'retail_price_manual');
        $sets = [
            'name=?', 'sku=?', 'barcode=?', 'category_id=?', 'brand_id=?', 'country_origin=?',
            'hsn_code=?', 'item_type=?', 'allow_negative_stock=?', 'gst_percent=?', 'base_unit_id=?',
            'purchase_price=?', 'retail_price=?',
        ];
        $params = [
            $data['name'],
            self::nullable($data['sku'] ?? ''),
            self::nullable($data['barcode'] ?? ''),
            self::nullableId($data['category_id'] ?? 0),
            self::nullableId($data['brand_id'] ?? 0),
            self::nullable($data['country_origin'] ?? ''),
            self::nullable($data['hsn_code'] ?? ''),
            (string) ($data['item_type'] ?? 'product'),
            (int) ($data['allow_negative_stock'] ?? 1),
            (float) ($data['gst_percent'] ?? 0),
            (int) $data['base_unit_id'],
            (float) ($data['purchase_price'] ?? 0),
            (float) ($data['retail_price'] ?? 0),
        ];
        if ($hasManualRetail) {
            $sets[] = 'retail_price_manual=?';
            $params[] = self::manualRetailValue($data);
        }
        array_push($sets,
            'wholesale_price=?', 'mrp=?', 'min_stock=?', 'max_stock=?',
            'image_path=?', 'label_discount_percent=?', 'best_before=?',
            'best_before_alert_days=?', 'description=?', 'status=?'
        );
        array_push($params,
            (float) ($data['wholesale_price'] ?? 0),
            (float) ($data['mrp'] ?? 0),
            (float) ($data['min_stock'] ?? 0),
            (float) ($data['max_stock'] ?? 0),
            $imagePath,
            (float) ($data['label_discount_percent'] ?? 0),
            self::nullable($data['best_before'] ?? ''),
            self::nullableAlertDays($data['best_before_alert_days'] ?? ''),
            self::nullable($data['description'] ?? ''),
            (int) ($data['status'] ?? 1),
            $id
        );
        $pdo->prepare('UPDATE products SET ' . implode(',', $sets) . ' WHERE id=?')->execute($params);
    }

    public static function syncUnits(PDO $pdo, int $productId, array $rows): void
    {
        $pdo->prepare('DELETE FROM product_units WHERE product_id = ?')->execute([$productId]);
        $stmt = $pdo->prepare(
            'INSERT INTO product_units(
                product_id, unit_id, conversion_factor, is_base,
                purchase_price, selling_price, barcode, status, created_at
             ) VALUES (?,?,?,?,?,?,?,?,NOW())'
        );
        foreach ($rows as $row) {
            $stmt->execute([
                $productId,
                (int) $row['unit_id'],
                (float) $row['conversion_factor'],
                (int) ($row['is_base'] ?? 0),
                (float) ($row['purchase_price'] ?? 0),
                (float) ($row['selling_price'] ?? 0),
                self::nullable($row['barcode'] ?? ''),
                (int) ($row['status'] ?? 1),
            ]);
        }
    }

    /** @param array<int,array<string,mixed>> $rows */
    public static function syncWholesaleTiers(PDO $pdo, int $productId, array $rows): void
    {
        $pdo->prepare('DELETE FROM product_wholesale_tiers WHERE product_id = ?')->execute([$productId]);
        $stmt = $pdo->prepare(
            'INSERT INTO product_wholesale_tiers(product_id, unit_id, min_qty, price, status, created_at)
             VALUES (?,?,?,?,?,NOW())'
        );
        foreach ($rows as $row) {
            $stmt->execute([
                $productId,
                (int) $row['unit_id'],
                (float) $row['min_qty'],
                (float) $row['price'],
                (int) ($row['status'] ?? 1),
            ]);
        }
    }

    public static function barcodeInUse(PDO $pdo, string $barcode, int $productId = 0): bool
    {
        if ($barcode === '') {
            return false;
        }
        $stmt = $pdo->prepare(
            'SELECT
                (SELECT COUNT(*) FROM products WHERE barcode = ? AND id <> ?)
              + (SELECT COUNT(*) FROM product_units WHERE barcode = ? AND product_id <> ?) AS total'
        );
        $stmt->execute([$barcode, $productId, $barcode, $productId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Generate a unique 13-digit EAN-style barcode for a product.
     * The first twelve digits use the configured three-digit prefix followed by a
     * sequence derived from the next product id; the last digit is a standard
     * EAN-13 check digit.
     */
    public static function generateBarcode(PDO $pdo, int $excludeProductId = 0, int $seed = 0): string
    {
        $prefix = (string) settings_get($pdo, 'barcode_prefix', '890');
        if (!preg_match('/^\d{3}$/', $prefix)) {
            $prefix = '890';
        }
        $sequenceLength = 12 - strlen($prefix);

        $next = $seed > 0
            ? $seed
            : (int) $pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM products')->fetchColumn();
        if ($next < 1) {
            $next = 1;
        }

        for ($attempt = 0; $attempt < 100; $attempt++) {
            $body = $prefix . str_pad(substr((string) $next, -$sequenceLength), $sequenceLength, '0', STR_PAD_LEFT);
            $barcode = $body . self::ean13CheckDigit($body);
            if (!self::barcodeInUse($pdo, $barcode, $excludeProductId)) {
                return $barcode;
            }
            $next++;
        }

        for ($attempt = 0; $attempt < 100; $attempt++) {
            $body = $prefix . str_pad((string) random_int(0, (int) str_repeat('9', $sequenceLength)), $sequenceLength, '0', STR_PAD_LEFT);
            $barcode = $body . self::ean13CheckDigit($body);
            if (!self::barcodeInUse($pdo, $barcode, $excludeProductId)) {
                return $barcode;
            }
        }

        throw new \RuntimeException('A unique barcode could not be generated.');
    }

    /** Generate a short, unique SKU from the configurable inventory prefix. */
    public static function generateSku(PDO $pdo, int $excludeProductId = 0): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', settings_get($pdo, 'sku_prefix', 'SKU')) ?: 'SKU');
        $prefix = substr($prefix, 0, 12) ?: 'SKU';
        $like = $prefix . '-%';
        $stmt = $pdo->prepare(
            'SELECT COALESCE(MAX(CAST(SUBSTRING(sku, ?) AS UNSIGNED)), 0) + 1
             FROM products
             WHERE sku LIKE ? AND id <> ?'
        );
        $start = strlen($prefix) + 2;
        $stmt->execute([$start, $like, $excludeProductId]);
        $next = max(1, (int) $stmt->fetchColumn());
        $exists = $pdo->prepare('SELECT COUNT(*) FROM products WHERE sku = ? AND id <> ?');
        for ($attempt = 0; $attempt < 200; $attempt++) {
            $sku = $prefix . '-' . str_pad((string) ($next + $attempt), 5, '0', STR_PAD_LEFT);
            $exists->execute([$sku, $excludeProductId]);
            if ((int) $exists->fetchColumn() === 0) {
                return $sku;
            }
        }
        return $prefix . '-' . strtoupper(bin2hex(random_bytes(4)));
    }

    private static function ean13CheckDigit(string $twelveDigits): string
    {
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $digit = (int) $twelveDigits[$i];
            $sum += $i % 2 === 0 ? $digit : $digit * 3;
        }
        return (string) ((10 - ($sum % 10)) % 10);
    }

    public static function usageCount(PDO $pdo, int $id): int
    {
        $stmt = $pdo->prepare(
            'SELECT
                (SELECT COUNT(*) FROM sale_items WHERE product_id = ?) +
                (SELECT COUNT(*) FROM sales_return_items WHERE product_id = ?) +
                (SELECT COUNT(*) FROM purchase_items WHERE product_id = ?) +
                (SELECT COUNT(*) FROM purchase_return_items WHERE product_id = ?) +
                (SELECT COUNT(*) FROM stock_batches WHERE product_id = ?) +
                (SELECT COUNT(*) FROM stock_movements WHERE product_id = ?) +
                (SELECT COUNT(*) FROM stock_adjustments WHERE product_id = ?) +
                (SELECT COUNT(*) FROM stock_transfer_items WHERE product_id = ?) +
                (SELECT COUNT(*) FROM credit_note_items WHERE product_id = ?) +
                (SELECT COUNT(*) FROM debit_note_items WHERE product_id = ?) +
                (SELECT COUNT(*) FROM quotation_items WHERE product_id = ?) AS total'
        );
        $stmt->execute([$id, $id, $id, $id, $id, $id, $id, $id, $id, $id, $id]);
        return (int) $stmt->fetchColumn();
    }

    public static function delete(PDO $pdo, int $id): void
    {
        $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$id]);
    }

    public static function archive(PDO $pdo, int $id): void
    {
        $pdo->prepare('UPDATE products SET status = 0 WHERE id = ?')->execute([$id]);
    }

    /** @param array<string,mixed> $data */
    private static function manualRetailValue(array $data): int
    {
        return ((string) ($data['retail_price_manual'] ?? '0') === '1'
            || (int) ($data['retail_price_manual'] ?? 0) === 1) ? 1 : 0;
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }

    private static function nullableId(int|string $value): ?int
    {
        $value = (int) $value;
        return $value > 0 ? $value : null;
    }

    private static function nullableAlertDays(int|string $value): ?int
    {
        $value = trim((string) $value);
        if ($value === '' || !ctype_digit($value)) {
            return null;
        }
        $days = (int) $value;
        return $days >= 1 && $days <= 365 ? $days : null;
    }
}
