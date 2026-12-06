<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Brand
{
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT b.*, (SELECT COUNT(*) FROM products p WHERE p.brand_id = b.id) AS product_count
             FROM brands b ORDER BY b.name'
        )->fetchAll();
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM brands WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(PDO $pdo, array $data): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO brands(name, description, status, created_by, created_at)
             VALUES(?,?,?,?,NOW())'
        );
        $stmt->execute([
            $data['name'],
            $data['description'] ?? null,
            (int) ($data['status'] ?? 1),
            $data['created_by'] ?? null,
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function update(PDO $pdo, int $id, array $data): void
    {
        $stmt = $pdo->prepare('UPDATE brands SET name=?, description=?, status=? WHERE id=?');
        $stmt->execute([
            $data['name'],
            $data['description'] ?? null,
            (int) ($data['status'] ?? 1),
            $id,
        ]);
    }

    public static function delete(PDO $pdo, int $id): void
    {
        $stmt = $pdo->prepare('DELETE FROM brands WHERE id = ?');
        $stmt->execute([$id]);
    }

    public static function usageCount(PDO $pdo, int $id): int
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE brand_id = ?');
        $stmt->execute([$id]);
        return (int) $stmt->fetchColumn();
    }
}
