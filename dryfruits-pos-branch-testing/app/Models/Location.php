<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Location
{
    /** @return array<int,array<string,mixed>> */
    public static function all(PDO $pdo, ?string $type = null): array
    {
        $sql = 'SELECT * FROM locations WHERE 1=1';
        $params = [];
        if ($type !== null) {
            $sql .= ' AND type = ?';
            $params[] = $type;
        }
        $sql .= ' ORDER BY FIELD(type, \'hub\', \'branch\', \'internal\'), name';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function branches(PDO $pdo): array
    {
        return self::all($pdo, 'branch');
    }

    /** @return array<int,array<string,mixed>> */
    public static function activeBranches(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT * FROM locations WHERE type = \'branch\' AND status = 1 ORDER BY name'
        )->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM locations WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function codeExists(PDO $pdo, string $code, int $excludeId = 0): bool
    {
        $sql = 'SELECT COUNT(*) FROM locations WHERE code = ?';
        $params = [strtoupper(trim($code))];
        if ($excludeId > 0) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn() > 0;
    }

    public static function nameExists(PDO $pdo, string $name, int $excludeId = 0): bool
    {
        $sql = 'SELECT COUNT(*) FROM locations WHERE name = ?';
        $params = [trim($name)];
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
            'INSERT INTO locations(name, code, type, address, phone, gstin, status, created_at)
             VALUES(?,?,?,?,?,?,?,NOW())'
        );
        $stmt->execute([
            trim((string) $data['name']),
            strtoupper(trim((string) $data['code'])),
            (string) $data['type'],
            self::nullable((string) ($data['address'] ?? '')),
            self::nullable((string) ($data['phone'] ?? '')),
            self::nullable((string) ($data['gstin'] ?? '')),
            (int) ($data['status'] ?? 1) === 1 ? 1 : 0,
        ]);
        return (int) $pdo->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public static function update(PDO $pdo, int $id, array $data): void
    {
        $stmt = $pdo->prepare(
            'UPDATE locations SET name=?, code=?, type=?, address=?, phone=?, gstin=?, status=? WHERE id=?'
        );
        $stmt->execute([
            trim((string) $data['name']),
            strtoupper(trim((string) $data['code'])),
            (string) $data['type'],
            self::nullable((string) ($data['address'] ?? '')),
            self::nullable((string) ($data['phone'] ?? '')),
            self::nullable((string) ($data['gstin'] ?? '')),
            (int) ($data['status'] ?? 1) === 1 ? 1 : 0,
            $id,
        ]);
    }

    public static function setStatus(PDO $pdo, int $id, int $status): void
    {
        $pdo->prepare('UPDATE locations SET status = ? WHERE id = ?')->execute([$status ? 1 : 0, $id]);
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
