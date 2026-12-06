<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class ExpenseCategory
{
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT ec.*, p.name AS parent_name
             FROM expense_categories ec
             LEFT JOIN expense_categories p ON p.id = ec.parent_id
             ORDER BY ec.name'
        )->fetchAll();
    }

    public static function active(PDO $pdo): array
    {
        return $pdo->query('SELECT id, name FROM expense_categories WHERE is_active = 1 ORDER BY name')->fetchAll();
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM expense_categories WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(PDO $pdo, array $data): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO expense_categories(name, parent_id, is_active, created_at) VALUES (?,?,?,NOW())'
        );
        $stmt->execute([
            $data['name'],
            !empty($data['parent_id']) ? (int) $data['parent_id'] : null,
            (int) ($data['is_active'] ?? 1),
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function update(PDO $pdo, int $id, array $data): void
    {
        $stmt = $pdo->prepare('UPDATE expense_categories SET name=?, parent_id=?, is_active=? WHERE id=?');
        $stmt->execute([
            $data['name'],
            !empty($data['parent_id']) ? (int) $data['parent_id'] : null,
            (int) ($data['is_active'] ?? 1),
            $id,
        ]);
    }

    public static function delete(PDO $pdo, int $id): void
    {
        $pdo->prepare('DELETE FROM expense_categories WHERE id = ?')->execute([$id]);
    }

    public static function usageCount(PDO $pdo, int $id): int
    {
        $stmt = $pdo->prepare(
            'SELECT (SELECT COUNT(*) FROM expenses WHERE category_id=?)
                  + (SELECT COUNT(*) FROM expense_categories WHERE parent_id=?)'
        );
        $stmt->execute([$id, $id]);
        return (int) $stmt->fetchColumn();
    }
}
