<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Central place for unit conversions and unit/customer/tier pricing.
 * Quantities are always stored in the product's base unit; prices are per
 * selected billing unit. All values are rounded to the schema's DECIMAL scale.
 */
final class UnitConversionService
{
    /** @return array<int,array<string,mixed>> */
    public static function activeUnits(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT id, name, symbol FROM units WHERE status = 1 ORDER BY name, id'
        )->fetchAll();
    }

    /**
     * Returns the base unit first, then every active alternative unit with its
     * conversion and unit-specific prices. Missing rows fall back to the master
     * price so a partially configured product can still be billed safely.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function productUnits(PDO $pdo, int $productId): array
    {
        $stmt = $pdo->prepare(
            'SELECT p.*, bu.name AS base_unit_name, bu.symbol AS base_unit_symbol
             FROM products p JOIN units bu ON bu.id = p.base_unit_id
             WHERE p.id = ? LIMIT 1'
        );
        $stmt->execute([$productId]);
        $product = $stmt->fetch();
        if (!$product) {
            return [];
        }

        $baseUnitId = (int) $product['base_unit_id'];
        $result = [[
            'unit_id' => $baseUnitId,
            'unit_name' => (string) $product['base_unit_name'],
            'unit_symbol' => (string) $product['base_unit_symbol'],
            'conversion_factor' => '1.000000',
            'is_base' => 1,
            'purchase_price' => self::money($product['purchase_price']),
            'selling_price' => self::money($product['retail_price']),
            'wholesale_price' => self::money($product['wholesale_price']),
            'barcode' => (string) ($product['barcode'] ?? ''),
            'status' => 1,
        ]];

        $altStmt = $pdo->prepare(
            'SELECT pu.*, u.name AS unit_name, u.symbol AS unit_symbol
             FROM product_units pu JOIN units u ON u.id = pu.unit_id
             WHERE pu.product_id = ? AND pu.status = 1 AND pu.unit_id <> ?
             ORDER BY u.name, u.id'
        );
        $altStmt->execute([$productId, $baseUnitId]);
        foreach ($altStmt->fetchAll() as $row) {
            $factor = max(0.000001, (float) $row['conversion_factor']);
            $row['conversion_factor'] = number_format($factor, 6, '.', '');
            $row['is_base'] = 0;
            $row['purchase_price'] = (float) $row['purchase_price'] > 0
                ? self::money($row['purchase_price'])
                : self::money((float) $product['purchase_price'] * $factor);
            $row['selling_price'] = (float) $row['selling_price'] > 0
                ? self::money($row['selling_price'])
                : self::money((float) $product['retail_price'] * $factor);
            $row['wholesale_price'] = self::money((float) $product['wholesale_price'] * $factor);
            $result[] = $row;
        }

        return $result;
    }

    /** @return array<string,mixed> */
    public static function resolve(PDO $pdo, int $productId, int $unitId): array
    {
        $units = self::productUnits($pdo, $productId);
        foreach ($units as $unit) {
            if ((int) $unit['unit_id'] === $unitId) {
                return $unit;
            }
        }
        return $units[0] ?? [
            'unit_id' => $unitId,
            'unit_name' => '',
            'unit_symbol' => '',
            'conversion_factor' => '1.000000',
            'is_base' => 1,
            'purchase_price' => '0.00',
            'selling_price' => '0.00',
            'wholesale_price' => '0.00',
            'barcode' => '',
            'status' => 1,
        ];
    }

    /**
     * Suggest conversion and prices for an additional/pack unit from the
     * gram-equivalent stored on the units master. The returned values are only
     * defaults: every field remains editable on product forms.
     *
     * @return array{conversion_factor:string,purchase_price:string,selling_price:string}|null
     */
    public static function derivePackValues(
        PDO $pdo,
        int $baseUnitId,
        int $unitId,
        float $purchasePrice,
        float $retailPrice
    ): ?array {
        return ProductPricingService::packValues($pdo, $baseUnitId, $unitId, $purchasePrice, $retailPrice);
    }

    public static function toBase(float $quantity, float $conversionFactor): float
    {
        return round($quantity * max(0.000001, $conversionFactor), 4);
    }

    public static function fromBase(float $baseQuantity, float $conversionFactor): float
    {
        return round($baseQuantity / max(0.000001, $conversionFactor), 4);
    }

    /**
     * Resolve the effective unit price: customer contract price first, then a
     * wholesale quantity tier, then the unit's retail/wholesale master price.
     */
    public static function priceFor(
        PDO $pdo,
        int $productId,
        int $unitId,
        float $quantity,
        string $mode,
        int $customerId = 0
    ): string {
        $unit = self::resolve($pdo, $productId, $unitId);
        $baseQuantity = self::toBase($quantity, (float) $unit['conversion_factor']);

        if ($customerId > 0) {
            $stmt = $pdo->prepare(
                'SELECT price FROM customer_prices
                 WHERE customer_id = ? AND product_id = ? AND status = 1
                   AND min_qty <= ? AND (effective_from IS NULL OR effective_from <= CURDATE())
                   AND (effective_to IS NULL OR effective_to >= CURDATE())
                 ORDER BY min_qty DESC, id DESC LIMIT 1'
            );
            $stmt->execute([$customerId, $productId, $baseQuantity]);
            $price = $stmt->fetchColumn();
            if ($price !== false && (float) $price >= 0) {
                return self::money($price);
            }
        }

        if ($mode === 'wholesale') {
            $tierStmt = $pdo->prepare(
                'SELECT price FROM product_wholesale_tiers
                 WHERE product_id = ? AND unit_id = ? AND status = 1 AND min_qty <= ?
                 ORDER BY min_qty DESC, id DESC LIMIT 1'
            );
            $tierStmt->execute([$productId, (int) $unit['unit_id'], max(0, $quantity)]);
            $tierPrice = $tierStmt->fetchColumn();
            if ($tierPrice !== false && (float) $tierPrice >= 0) {
                return self::money($tierPrice);
            }
            return (string) $unit['wholesale_price'];
        }

        return (string) $unit['selling_price'];
    }

    /** @return array<int,array<string,mixed>> */
    public static function tiers(PDO $pdo, int $productId, int $unitId): array
    {
        $stmt = $pdo->prepare(
            'SELECT unit_id, min_qty, price FROM product_wholesale_tiers
             WHERE product_id = ? AND unit_id = ? AND status = 1
             ORDER BY min_qty'
        );
        $stmt->execute([$productId, $unitId]);
        return $stmt->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function allTiers(PDO $pdo, int $productId): array
    {
        $stmt = $pdo->prepare(
            'SELECT unit_id, min_qty, price, status FROM product_wholesale_tiers
             WHERE product_id = ? ORDER BY unit_id, min_qty'
        );
        $stmt->execute([$productId]);
        return $stmt->fetchAll();
    }

    private static function money(mixed $value): string
    {
        return number_format(round((float) $value, 2), 2, '.', '');
    }
}
