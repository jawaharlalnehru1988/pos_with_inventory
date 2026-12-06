<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class User
{
    public static function findByUsername(PDO $pdo, string $username): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function count(PDO $pdo): int
    {
        return (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }

    /** @return array<int,array<string,mixed>> */
    public static function all(PDO $pdo, ?int $locationId = null): array
    {
        $sql = 'SELECT u.*, r.name AS role_name, l.name AS location_name, l.code AS location_code
                  FROM users u
                  JOIN roles r ON r.id = u.role_id
                  LEFT JOIN locations l ON l.id = u.location_id
                 WHERE 1=1';
        $params = [];
        if ($locationId !== null && $locationId > 0) {
            $sql .= ' AND u.location_id = ?';
            $params[] = $locationId;
        }
        $sql .= ' ORDER BY u.status, u.name, u.username';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT u.*, r.name AS role_name, l.name AS location_name, l.code AS location_code
             FROM users u
             JOIN roles r ON r.id = u.role_id
             LEFT JOIN locations l ON l.id = u.location_id
             WHERE u.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function usernameExists(PDO $pdo, string $username, int $excludeId = 0): bool
    {
        return self::fieldExists($pdo, 'username', $username, $excludeId);
    }

    public static function emailExists(PDO $pdo, string $email, int $excludeId = 0): bool
    {
        if ($email === '') {
            return false;
        }
        return self::fieldExists($pdo, 'email', $email, $excludeId);
    }

    /** @param array<string,mixed> $data */
    public static function create(PDO $pdo, array $data): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO users(name, username, email, phone, password_hash, role_id, location_id, status, allow_multiple_logins, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,NOW())'
        );
        $stmt->execute([
            trim((string) $data['name']),
            trim((string) $data['username']),
            self::nullable((string) ($data['email'] ?? '')),
            self::nullable((string) ($data['phone'] ?? '')),
            password_hash((string) $data['password'], PASSWORD_DEFAULT),
            (int) $data['role_id'],
            !empty($data['location_id']) ? (int) $data['location_id'] : null,
            (int) ($data['status'] ?? 1),
            (int) ($data['allow_multiple_logins'] ?? 0),
        ]);
        return (int) $pdo->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public static function update(PDO $pdo, int $id, array $data): void
    {
        $sql = 'UPDATE users SET name=?, username=?, email=?, phone=?, role_id=?, location_id=?, status=?, allow_multiple_logins=?';
        $params = [
            trim((string) $data['name']),
            trim((string) $data['username']),
            self::nullable((string) ($data['email'] ?? '')),
            self::nullable((string) ($data['phone'] ?? '')),
            (int) $data['role_id'],
            !empty($data['location_id']) ? (int) $data['location_id'] : null,
            (int) ($data['status'] ?? 1),
            (int) ($data['allow_multiple_logins'] ?? 0),
        ];
        if (!empty($data['password'])) {
            $sql .= ', password_hash=?';
            $params[] = password_hash((string) $data['password'], PASSWORD_DEFAULT);
        }
        $sql .= ' WHERE id=?';
        $params[] = $id;
        $pdo->prepare($sql)->execute($params);
    }

    public static function setStatus(PDO $pdo, int $id, int $status): void
    {
        $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$status ? 1 : 0, $id]);
    }

    private static function fieldExists(PDO $pdo, string $column, string $value, int $excludeId): bool
    {
        $allowed = ['username', 'email'];
        if (!in_array($column, $allowed, true)) {
            return false;
        }
        $sql = "SELECT COUNT(*) FROM users WHERE {$column} = ?";
        $params = [$value];
        if ($excludeId > 0) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn() > 0;
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
