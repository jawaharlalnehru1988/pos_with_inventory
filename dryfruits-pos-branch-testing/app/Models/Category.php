<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Category
{
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT c.*,
                    (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count,
                    parent.name AS parent_name
             FROM categories c
             LEFT JOIN categories parent ON parent.id = c.parent_id
             ORDER BY c.name'
        )->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function activeOptions(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT c.id, c.name, c.label_discount_percent
             FROM categories c
             WHERE c.status = 1
               AND EXISTS (SELECT 1 FROM products p WHERE p.category_id = c.id AND p.status = 1)
             ORDER BY c.name'
        )->fetchAll();
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM categories WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(PDO $pdo, array $data): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO categories(name, parent_id, description, label_discount_percent, status, created_by, created_at)
             VALUES(?,?,?,?,?,?,NOW())'
        );
        $stmt->execute([
            $data['name'],
            $data['parent_id'] ?: null,
            $data['description'] ?? null,
            (float) ($data['label_discount_percent'] ?? 0),
            (int) ($data['status'] ?? 1),
            $data['created_by'] ?? null,
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function update(PDO $pdo, int $id, array $data): void
    {
        $stmt = $pdo->prepare(
            'UPDATE categories SET name=?, parent_id=?, description=?, label_discount_percent=?, status=? WHERE id=?'
        );
        $stmt->execute([
            $data['name'],
            $data['parent_id'] ?: null,
            $data['description'] ?? null,
            (float) ($data['label_discount_percent'] ?? 0),
            (int) ($data['status'] ?? 1),
            $id,
        ]);
    }

    public static function delete(PDO $pdo, int $id): void
    {
        $stmt = $pdo->prepare('DELETE FROM categories WHERE id = ?');
        $stmt->execute([$id]);
    }

    public static function usageCount(PDO $pdo, int $id): int
    {
        $stmt = $pdo->prepare(
            'SELECT (SELECT COUNT(*) FROM products WHERE category_id=?)
                  + (SELECT COUNT(*) FROM categories WHERE parent_id=?) AS total'
        );
        $stmt->execute([$id, $id]);
        return (int) $stmt->fetchColumn();
    }
}
