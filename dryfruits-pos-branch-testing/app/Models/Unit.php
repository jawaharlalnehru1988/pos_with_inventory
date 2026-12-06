<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Unit
{
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT u.*,
                    (SELECT COUNT(*) FROM products p WHERE p.base_unit_id = u.id)
                      + (SELECT COUNT(*) FROM product_units pu WHERE pu.unit_id = u.id) AS usage_count
             FROM units u ORDER BY u.name'
        )->fetchAll();
    }

    public static function active(PDO $pdo): array
    {
        return $pdo->query('SELECT * FROM units WHERE status = 1 ORDER BY name')->fetchAll();
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM units WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(PDO $pdo, array $data): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO units(name, symbol, conversion_to_base, description, status, created_at)
             VALUES(?,?,?,?,?,NOW())'
        );
        $stmt->execute([
            $data['name'],
            $data['symbol'],
            $data['conversion_to_base'],
            $data['description'] ?? null,
            (int) ($data['status'] ?? 1),
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function update(PDO $pdo, int $id, array $data): void
    {
        $stmt = $pdo->prepare(
            'UPDATE units SET name=?, symbol=?, conversion_to_base=?, description=?, status=? WHERE id=?'
        );
        $stmt->execute([
            $data['name'],
            $data['symbol'],
            $data['conversion_to_base'],
            $data['description'] ?? null,
            (int) ($data['status'] ?? 1),
            $id,
        ]);
    }

    public static function delete(PDO $pdo, int $id): void
    {
        $stmt = $pdo->prepare('DELETE FROM units WHERE id = ?');
        $stmt->execute([$id]);
    }

    public static function usageCount(PDO $pdo, int $id): int
    {
        $stmt = $pdo->prepare(
            'SELECT (SELECT COUNT(*) FROM products WHERE base_unit_id=?)
                  + (SELECT COUNT(*) FROM product_units WHERE unit_id=?) AS total'
        );
        $stmt->execute([$id, $id]);
        return (int) $stmt->fetchColumn();
    }
}
