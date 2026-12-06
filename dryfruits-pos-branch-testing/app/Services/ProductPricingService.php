<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Product price rules for the retail catalogue.
 *
 * The purchase price entered on a product is the GST-inclusive price for one
 * kilogram. Retail price and MRP apply the configured hike (default 25%), and
 * every pack price is derived from the retail price only and rounded to the
 * nearest rupee:
 *
 *   100 g  = retail / 10
 *    50 g  = retail / 20 + 5
 *    25 g  = retail / 40 + 5
 *    20 g  = retail / 50 + 5
 *   250 g  = (100 g - 2) * 2.5
 *   500 g  = (100 g - 6) * 5
 *     1 kg = retail - 6% of retail
 */
final class ProductPricingService
{
    /** Configurable hike over the GST-inclusive purchase price; default 25%. */
    public static function hikePercent(?PDO $pdo = null): float
    {
        if ($pdo === null) {
            return 25.0;
        }
        $raw = settings_get($pdo, 'retail_hike_percent', '25');
        if (!is_numeric($raw)) {
            return 25.0;
        }
        return round(max(0.0, min(1000.0, (float) $raw)), 2);
    }

    /** Retail price = GST-inclusive purchase price plus the configured hike. */
    public static function retail(float $purchaseInclGst, ?PDO $pdo = null): float
    {
        return round(max(0.0, $purchaseInclGst) * (1 + self::hikePercent($pdo) / 100), 0);
    }

    /** MRP is always identical to the retail price. */
    public static function mrp(float $retailPrice): float
    {
        return round(max(0.0, $retailPrice), 0);
    }

    /** Cost of a pack stays proportional to the GST-inclusive purchase price. */
    public static function packPurchase(float $purchaseInclGst, int $grams): float
    {
        if ($grams < 1) {
            return 0.0;
        }
        return round(max(0.0, $purchaseInclGst) * $grams / 1000, 2);
    }

    /** Selling price of a pack, calculated only from the retail price. */
    public static function packSelling(float $retailPrice, int $grams): float
    {
        $retail = max(0.0, $retailPrice);
        $hundredGrams = round($retail / 10, 2);
        $price = match ($grams) {
            20 => $retail / 50 + 5,
            25 => $retail / 40 + 5,
            50 => $retail / 20 + 5,
            100 => $hundredGrams,
            250 => ($hundredGrams - 2) * 2.5,
            500 => ($hundredGrams - 6) * 5,
            1000 => $retail - ($retail * 0.06),
            default => $retail * $grams / 1000,
        };
        return round(max(0.0, $price), 0);
    }

    /**
     * Apply the purchase -> retail -> MRP rule to a product's price array.
     * The configured hike is an auto-fill default: when `retail_price_manual`
     * is 1 the entered retail price is kept, unless the purchase price has
     * increased: a higher cost always re-prices from the revised cost and clears
     * the manual flag. MRP always follows the final retail price. A zero
     * purchase price also keeps an explicitly entered retail price so that
     * legacy products and free samples can still be edited.
     *
     * @param array<string,mixed> $values
     * @return array<string,mixed>
     */
    public static function normalizeProductPrices(
        array $values,
        ?PDO $pdo = null,
        ?float $previousPurchasePrice = null
    ): array {
        $purchase = round(max(0.0, (float) ($values['purchase_price'] ?? 0)), 2);
        $postedRetail = round(max(0.0, (float) ($values['retail_price'] ?? 0)), 2);
        $manual = (string) ($values['retail_price_manual'] ?? '0') === '1';
        $costIncreased = $previousPurchasePrice !== null
            && $purchase > round(max(0.0, $previousPurchasePrice), 2) + 0.005;

        // A revised (higher) purchase cost always re-prices the item from that
        // cost. A manual retail price is otherwise kept until the cost rises.
        if ($purchase > 0 && (!$manual || $costIncreased)) {
            $retail = self::retail($purchase, $pdo);
            $manual = false;
        } else {
            $retail = $postedRetail > 0
                ? $postedRetail
                : ($purchase > 0 ? self::retail($purchase, $pdo) : 0.0);
        }
        $values['purchase_price'] = $purchase;
        $values['retail_price'] = $retail;
        $values['retail_price_manual'] = $manual ? '1' : '0';
        $values['mrp'] = self::mrp($retail);
        return $values;
    }

    /**
     * Default conversion and prices for an additional/pack unit. Gram weights
     * are read from the units master (`conversion_to_base` is grams per unit).
     *
     * @return array{conversion_factor:string,purchase_price:string,selling_price:string}|null
     */
    public static function packValues(
        PDO $pdo,
        int $baseUnitId,
        int $unitId,
        float $purchaseInclGst,
        float $retailPerKg
    ): ?array {
        if ($baseUnitId < 1 || $unitId < 1 || $baseUnitId === $unitId) {
            return null;
        }

        $stmt = $pdo->prepare('SELECT id, conversion_to_base FROM units WHERE id IN (?, ?)');
        $stmt->execute([$baseUnitId, $unitId]);
        $weights = [];
        foreach ($stmt->fetchAll() as $row) {
            $weights[(int) $row['id']] = (float) $row['conversion_to_base'];
        }
        if (!isset($weights[$baseUnitId], $weights[$unitId])) {
            return null;
        }

        $baseWeight = $weights[$baseUnitId];
        $unitWeight = $weights[$unitId];
        if ($baseWeight <= 0 || $unitWeight <= 0) {
            return null;
        }

        return [
            'conversion_factor' => number_format(round($unitWeight / $baseWeight, 6), 6, '.', ''),
            'purchase_price' => number_format(self::packPurchase($purchaseInclGst, (int) round($unitWeight)), 2, '.', ''),
            'selling_price' => number_format(self::packSelling($retailPerKg, (int) round($unitWeight)), 2, '.', ''),
        ];
    }
}
