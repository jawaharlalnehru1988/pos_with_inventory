<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;

final class Role
{
    /** @return array<int,array<string,mixed>> */
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT r.*,
                    (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS permission_count,
                    (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id) AS user_count
             FROM roles r
             ORDER BY r.id'
        )->fetchAll();
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM roles WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function nameExists(PDO $pdo, string $name, int $excludeId = 0): bool
    {
        $sql = 'SELECT COUNT(*) FROM roles WHERE name = ?';
        $params = [$name];
        if ($excludeId > 0) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn() > 0;
    }

    /** @param array<string,mixed> $data */
    public static function create(PDO $pdo, array $data): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO roles(name, description, is_system, created_at)
             VALUES (?,?,0,NOW())'
        );
        $stmt->execute([
            trim((string) $data['name']),
            self::nullable((string) ($data['description'] ?? '')),
        ]);
        return (int) $pdo->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public static function update(PDO $pdo, int $id, array $data): void
    {
        $stmt = $pdo->prepare('UPDATE roles SET name=?, description=? WHERE id=?');
        $stmt->execute([
            trim((string) $data['name']),
            self::nullable((string) ($data['description'] ?? '')),
            $id,
        ]);
    }

    /** @return array<int,int> */
    public static function permissionIds(PDO $pdo, int $roleId): array
    {
        $stmt = $pdo->prepare('SELECT permission_id FROM role_permissions WHERE role_id = ?');
        $stmt->execute([$roleId]);
        return array_map('intval', array_column($stmt->fetchAll(), 'permission_id'));
    }

    /** @param array<int,int> $permissionIds */
    public static function replacePermissions(PDO $pdo, int $roleId, array $permissionIds): void
    {
        $role = self::find($pdo, $roleId);
        if (!$role) {
            throw new RuntimeException('Role not found.');
        }
        if (strcasecmp((string) $role['name'], 'Administrator') === 0) {
            throw new RuntimeException('Administrator access cannot be changed here.');
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $permissionIds), static fn(int $id) => $id > 0)));
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute([$roleId]);
            $stmt = $pdo->prepare('INSERT INTO role_permissions(role_id, permission_id, created_at) VALUES (?,?,NOW())');
            foreach ($ids as $permissionId) {
                $stmt->execute([$roleId, $permissionId]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
