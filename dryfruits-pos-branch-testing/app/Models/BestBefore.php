<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Configurable best-before alerts.
 *
 * Batch expiry dates are authoritative. When a product has no active batch
 * expiry date, the product's best-before label date is used as a fallback.
 */
final class BestBefore
{
    /** @return array<string,mixed> */
    public static function settings(PDO $pdo): array
    {
        $days = self::boundedInt(settings_get($pdo, 'best_before_alert_days', '30'), 30, 1, 365);
        $critical = self::boundedInt(settings_get($pdo, 'best_before_critical_days', '7'), 7, 0, $days);

        return [
            'enabled' => settings_get($pdo, 'best_before_alert_enabled', '1') === '1',
            'days' => $days,
            'critical_days' => $critical,
            'pos' => settings_get($pdo, 'best_before_alert_pos', '1') === '1',
            'include_expired' => settings_get($pdo, 'best_before_include_expired', '1') === '1',
            'message' => trim(settings_get($pdo, 'best_before_alert_message', '')),
        ];
    }

    /**
     * @param array<string,mixed>|null $settings
     * @return array<int,array<string,mixed>>
     */
    public static function watch(PDO $pdo, ?array $settings = null): array
    {
        $settings = $settings ?? self::settings($pdo);
        if (!$settings['enabled']) {
            return [];
        }

        $days = self::boundedInt((string) ($settings['days'] ?? 30), 30, 1, 365);
        $critical = self::boundedInt((string) ($settings['critical_days'] ?? 7), 7, 0, $days);
        $includeExpired = (bool) ($settings['include_expired'] ?? true);

        $sql = 'SELECT p.id AS product_id, p.name AS product_name, p.sku,
                       p.best_before AS product_best_before,
                       COALESCE(p.best_before_alert_days, ?) AS alert_days,
                       b.id AS batch_id, b.batch_no, b.expiry_date AS batch_expiry,
                       COALESCE(b.expiry_date, p.best_before) AS alert_date,
                       DATEDIFF(COALESCE(b.expiry_date, p.best_before), CURDATE()) AS days_left,
                       b.quantity, b.purchase_price, u.symbol AS unit_symbol
                FROM products p
                JOIN units u ON u.id = p.base_unit_id
                LEFT JOIN stock_batches b
                       ON b.product_id = p.id
                      AND b.quantity > 0
                      AND b.status <> \'damaged\'
                      AND b.expiry_date IS NOT NULL
                WHERE p.status = 1
                  AND (b.id IS NOT NULL OR p.stock_qty > 0)
                  AND COALESCE(b.expiry_date, p.best_before) IS NOT NULL
                  AND DATEDIFF(COALESCE(b.expiry_date, p.best_before), CURDATE())
                      <= COALESCE(p.best_before_alert_days, ?)';
        if (!$includeExpired) {
            $sql .= ' AND DATEDIFF(COALESCE(b.expiry_date, p.best_before), CURDATE()) >= 0';
        }
        $sql .= ' ORDER BY days_left, p.name, b.batch_no';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$days, $days]);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $left = (int) $row['days_left'];
            $row['days_left'] = $left;
            $row['alert_days'] = (int) $row['alert_days'];
            $row['product_id'] = (int) $row['product_id'];
            $row['batch_id'] = $row['batch_id'] === null ? null : (int) $row['batch_id'];
            $row['status'] = $left < 0 ? 'expired' : ($left <= $critical ? 'critical' : 'warning');
            $row['source'] = $row['batch_expiry'] !== null ? 'batch' : 'product';
            $row['source_label'] = $row['source'] === 'batch' ? 'Batch ' . $row['batch_no'] : 'Label date';
        }
        unset($row);

        return $rows;
    }

    /**
     * Nearest alert per product, keyed by product id.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    public static function byProduct(array $rows): array
    {
        $map = [];
        foreach ($rows as $row) {
            $productId = (int) ($row['product_id'] ?? 0);
            if ($productId <= 0) {
                continue;
            }
            if (!isset($map[$productId]) || (int) $row['days_left'] < (int) $map[$productId]['days_left']) {
                $map[$productId] = $row;
            }
        }
        return $map;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<string,int>
     */
    public static function summary(array $rows): array
    {
        $summary = ['total' => 0, 'expired' => 0, 'critical' => 0, 'warning' => 0];
        foreach ($rows as $row) {
            $summary['total']++;
            $status = (string) ($row['status'] ?? 'warning');
            if (isset($summary[$status])) {
                $summary[$status]++;
            }
        }
        return $summary;
    }

    private static function boundedInt(string $value, int $default, int $min, int $max): int
    {
        $value = trim($value);
        if ($value === '' || !ctype_digit($value)) {
            return $default;
        }
        return max($min, min($max, (int) $value));
    }
}
