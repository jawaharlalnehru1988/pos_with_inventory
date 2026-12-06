<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;

final class Reward
{
    /** @return array{enabled:bool,rate:float,value:float,expiry_days:int,claim_prefix:string} */
    public static function settings(PDO $pdo): array
    {
        $rate = (float) settings_get($pdo, 'reward_points_rate', '100');
        $value = (float) settings_get($pdo, 'reward_point_value', '1');
        $days = (int) settings_get($pdo, 'reward_points_expiry_days', '365');
        return [
            'enabled' => settings_get($pdo, 'reward_points_enabled', '1') === '1',
            'rate' => $rate > 0 ? $rate : 100.0,
            'value' => max(0.0, $value),
            'expiry_days' => $days > 0 ? $days : 365,
            'claim_prefix' => strtoupper(trim((string) settings_get($pdo, 'reward_claim_prefix', 'RCL'))) ?: 'RCL',
        ];
    }

    public static function pointsForAmount(PDO $pdo, float $amount): int
    {
        $settings = self::settings($pdo);
        if (!$settings['enabled'] || $amount <= 0) {
            return 0;
        }
        return (int) floor($amount / $settings['rate']);
    }

    public static function claimValue(PDO $pdo, int $points): float
    {
        return round($points * self::settings($pdo)['value'], 2);
    }

    /**
     * Points still valid after expiry, before any pending claims are reserved.
     */
    public static function eligiblePoints(PDO $pdo, int $customerId): int
    {
        if ($customerId < 1) {
            return 0;
        }
        $settings = self::settings($pdo);
        $cutoff = date('Y-m-d H:i:s', strtotime('-' . $settings['expiry_days'] . ' days'));
        $stmt = $pdo->prepare(
            'SELECT COALESCE(SUM(points), 0)
               FROM reward_points_ledger
              WHERE customer_id = ?
                AND (type <> ? OR created_at >= ?)'
        );
        $stmt->execute([$customerId, 'earn', $cutoff]);
        return max(0, (int) $stmt->fetchColumn());
    }

    /**
     * Points the customer can currently claim. Points reserved by pending
     * claims are excluded so the same points cannot be claimed twice.
     */
    public static function availablePoints(PDO $pdo, int $customerId): int
    {
        return self::availableForClaim($pdo, $customerId);
    }

    /**
     * Available points for a claim, optionally ignoring the claim being
     * approved so its own reserved points are not counted twice.
     */
    public static function availableForClaim(PDO $pdo, int $customerId, int $excludeClaimId = 0): int
    {
        if ($customerId < 1) {
            return 0;
        }
        $pending = self::pendingClaimPoints($pdo, $customerId, $excludeClaimId);
        return max(0, self::eligiblePoints($pdo, $customerId) - $pending);
    }

    public static function pendingClaimPoints(PDO $pdo, int $customerId, int $excludeClaimId = 0): int
    {
        $sql = "SELECT COALESCE(SUM(points), 0) FROM reward_claims WHERE customer_id = ? AND status = 'pending'";
        $params = [$customerId];
        if ($excludeClaimId > 0) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeClaimId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return max(0, (int) $stmt->fetchColumn());
    }

    public static function syncCustomerPoints(PDO $pdo, int $customerId): void
    {
        if ($customerId < 1) {
            return;
        }
        $pdo->prepare('UPDATE customers SET reward_points = ? WHERE id = ?')
            ->execute([self::availablePoints($pdo, $customerId), $customerId]);
    }

    public static function syncAllCustomers(PDO $pdo): void
    {
        $ids = $pdo->query('SELECT id FROM customers')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            self::syncCustomerPoints($pdo, (int) $id);
        }
    }

    public static function recordSaleEarning(
        PDO $pdo,
        int $saleId,
        int $customerId,
        int $points,
        string $saleDate,
        ?int $userId
    ): void {
        if ($saleId < 1 || $customerId < 1 || $points <= 0) {
            return;
        }
        $stmt = $pdo->prepare(
            'INSERT INTO reward_points_ledger(customer_id, sale_id, claim_id, type, points, description, created_by, created_at)
             VALUES (?,?,NULL,?,?,?,?,?)'
        );
        $stmt->execute([
            $customerId,
            $saleId,
            'earn',
            $points,
            'Reward points earned on sale #' . $saleId,
            $userId,
            $saleDate,
        ]);
        self::syncCustomerPoints($pdo, $customerId);
    }

    /**
     * Reverses the current net reward earning for a sale. Safe to call before a
     * sale edit and on cancellation: the sale's ledger net becomes zero.
     */
    public static function reverseSaleEarning(PDO $pdo, int $saleId, int $customerId, ?int $userId): void
    {
        if ($saleId < 1 || $customerId < 1) {
            return;
        }
        $stmt = $pdo->prepare(
            "SELECT DATE(created_at) AS earning_date, SUM(points) AS net_points
               FROM reward_points_ledger
              WHERE sale_id = ? AND type IN ('earn','adjust')
              GROUP BY DATE(created_at)
              ORDER BY earning_date"
        );
        $stmt->execute([$saleId]);
        $groups = $stmt->fetchAll();
        if ($groups === []) {
            return;
        }
        $stmt = $pdo->prepare(
            'INSERT INTO reward_points_ledger(customer_id, sale_id, claim_id, type, points, description, created_by, created_at)
             VALUES (?,?,NULL,?,?,?,?,?)'
        );
        $reversed = false;
        foreach ($groups as $group) {
            $net = (int) $group['net_points'];
            if ($net <= 0) {
                continue;
            }
            $stmt->execute([
                $customerId,
                $saleId,
                'adjust',
                -$net,
                'Reward points reversed for sale #' . $saleId,
                $userId,
                (string) $group['earning_date'] . ' 00:00:00',
            ]);
            $reversed = true;
        }
        if (!$reversed) {
            return;
        }
        self::syncCustomerPoints($pdo, $customerId);
    }

    public static function nextClaimNumber(PDO $pdo): string
    {
        return Sale::nextNumber($pdo, 'reward_claim', 'reward_claim_prefix', 'RCL');
    }

    /** @param array<string,mixed> $values */
    public static function createClaim(PDO $pdo, array $values): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO reward_claims(
                claim_no, customer_id, points, claim_date, status, notes, created_by, created_at
             ) VALUES (?,?,?,?,\'pending\',?,?,NOW())'
        );
        $stmt->execute([
            (string) $values['claim_no'],
            (int) $values['customer_id'],
            (int) $values['points'],
            (string) $values['claim_date'],
            self::nullable((string) ($values['notes'] ?? '')),
            $values['created_by'] ?? null,
        ]);
        $claimId = (int) $pdo->lastInsertId();
        self::syncCustomerPoints($pdo, (int) $values['customer_id']);
        return $claimId;
    }

    /** @return array<int,array<string,mixed>> */
    public static function claims(PDO $pdo, string $status = ''): array
    {
        $sql = 'SELECT rc.*, c.name AS customer_name, c.phone AS customer_phone,
                       u.name AS created_by_name, au.name AS approved_by_name
                  FROM reward_claims rc
                  JOIN customers c ON c.id = rc.customer_id
                  LEFT JOIN users u ON u.id = rc.created_by
                  LEFT JOIN users au ON au.id = rc.approved_by
                 WHERE 1=1';
        $params = [];
        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $sql .= ' AND rc.status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY rc.id DESC LIMIT 500';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function findClaim(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT rc.*, c.name AS customer_name, c.phone AS customer_phone,
                    c.reward_points AS customer_points
               FROM reward_claims rc
               JOIN customers c ON c.id = rc.customer_id
              WHERE rc.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function approveClaim(PDO $pdo, int $claimId, ?int $userId): void
    {
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $stmt = $pdo->prepare('SELECT * FROM reward_claims WHERE id = ? AND status = ? FOR UPDATE');
            $stmt->execute([$claimId, 'pending']);
            $claim = $stmt->fetch();
            if (!$claim) {
                throw new RuntimeException('Only pending claims can be approved.');
            }
            $points = (int) $claim['points'];
            $available = self::availableForClaim($pdo, (int) $claim['customer_id'], $claimId);
            if ($points < 1 || $points > $available) {
                throw new RuntimeException('This claim exceeds the customer\'s currently available points.');
            }
            $stmt = $pdo->prepare(
                'INSERT INTO reward_points_ledger(customer_id, sale_id, claim_id, type, points, description, created_by, created_at)
                 VALUES (?,NULL,?,?,?,?,?,NOW())'
            );
            $stmt->execute([
                (int) $claim['customer_id'],
                $claimId,
                'claim',
                -$points,
                'Reward points claimed under ' . $claim['claim_no'],
                $userId,
            ]);
            $pdo->prepare(
                "UPDATE reward_claims SET status = 'approved', approved_points = ?, approved_by = ?, approved_at = NOW(), updated_at = NOW() WHERE id = ?"
            )->execute([$points, $userId, $claimId]);
            self::syncCustomerPoints($pdo, (int) $claim['customer_id']);
            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function rejectClaim(PDO $pdo, int $claimId, ?int $userId, string $reason): void
    {
        $stmt = $pdo->prepare('UPDATE reward_claims SET status = ?, rejection_reason = ?, approved_by = ?, updated_at = NOW() WHERE id = ? AND status = ?');
        $stmt->execute(['rejected', self::nullable(substr($reason, 0, 255)), $userId, $claimId, 'pending']);
        if ($stmt->rowCount() > 0) {
            $customerStmt = $pdo->prepare('SELECT customer_id FROM reward_claims WHERE id = ?');
            $customerStmt->execute([$claimId]);
            self::syncCustomerPoints($pdo, (int) $customerStmt->fetchColumn());
        }
    }

    /**
     * Rupee value of approved reward claims in the selected period. Used by the
     * sales history summary card. Claims are informational and are not posted
     * as a separate payable ledger.
     */
    public static function redeemedValue(
        \PDO $pdo,
        string $from = '',
        string $to = '',
        int $userId = 0
    ): float
    {
        $sql = "SELECT COALESCE(SUM(COALESCE(rc.approved_points, rc.points)), 0)
                  FROM reward_claims rc
                 WHERE rc.status = 'approved'";
        $params = [];
        if ($from !== '') {
            $sql .= ' AND DATE(rc.claim_date) >= ?';
            $params[] = $from;
        }
        if ($to !== '') {
            $sql .= ' AND DATE(rc.claim_date) <= ?';
            $params[] = $to;
        }
        if ($userId > 0) {
            $sql .= ' AND rc.created_by = ?';
            $params[] = $userId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $points = (int) $stmt->fetchColumn();
        return round($points * self::settings($pdo)['value'], 2);
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
