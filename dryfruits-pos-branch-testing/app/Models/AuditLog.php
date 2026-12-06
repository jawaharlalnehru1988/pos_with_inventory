<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class AuditLog
{
    public static function log(
        PDO $pdo,
        ?int $userId,
        string $action,
        string $module,
        ?string $referenceId = null,
        ?string $details = null,
        ?int $locationId = null
    ): void {
        if ($locationId === null) {
            try {
                $locationId = \App\Core\BranchContext::locationId($pdo);
            } catch (\Throwable $e) {
                $locationId = null;
            }
        }
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs(user_id, location_id, action, module, reference_id, details, ip_address, user_agent, created_at)
             VALUES(?,?,?,?,?,?,?,?,NOW())'
        );
        $userAgent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? 'CLI');
        $stmt->execute([
            $userId,
            $locationId,
            $action,
            $module,
            $referenceId,
            $details,
            $_SERVER['REMOTE_ADDR'] ?? 'CLI',
            mb_substr($userAgent, 0, 255),
        ]);
    }

    /** @param array<string,string> $filters */
    public static function search(PDO $pdo, array $filters = []): array
    {
        $sql = 'SELECT al.*, u.name AS user_name, u.username
                FROM audit_logs al
                LEFT JOIN users u ON u.id = al.user_id
                WHERE 1=1';
        $params = [];

        if (!empty($filters['user_id'])) {
            $sql .= ' AND al.user_id = ?';
            $params[] = (int) $filters['user_id'];
        }
        if (!empty($filters['action'])) {
            $sql .= ' AND al.action = ?';
            $params[] = (string) $filters['action'];
        }
        if (!empty($filters['module'])) {
            $sql .= ' AND al.module = ?';
            $params[] = (string) $filters['module'];
        }
        if (!empty($filters['from'])) {
            $sql .= ' AND al.created_at >= ?';
            $params[] = (string) $filters['from'] . ' 00:00:00';
        }
        if (!empty($filters['to'])) {
            $sql .= ' AND al.created_at <= ?';
            $params[] = (string) $filters['to'] . ' 23:59:59';
        }

        $sql .= ' ORDER BY al.id DESC LIMIT 1000';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array<int,string> */
    public static function distinct(PDO $pdo, string $column): array
    {
        if (!in_array($column, ['action', 'module'], true)) {
            return [];
        }
        $rows = $pdo->query("SELECT DISTINCT {$column} AS value FROM audit_logs WHERE {$column} <> '' ORDER BY {$column}")->fetchAll();
        return array_values(array_filter(array_map(static fn($row) => (string) ($row['value'] ?? ''), $rows)));
    }

    /** @return array<int,array<string,mixed>> */
    public static function users(PDO $pdo): array
    {
        return $pdo->query('SELECT id, name, username FROM users ORDER BY name, username')->fetchAll();
    }
}
