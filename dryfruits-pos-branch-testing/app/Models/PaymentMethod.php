<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class PaymentMethod
{
    /** @return array<int,array<string,mixed>> */
    public static function all(PDO $pdo): array
    {
        return $pdo->query('SELECT * FROM payment_methods ORDER BY id')->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM payment_methods WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function codeExists(PDO $pdo, string $code, int $excludeId = 0): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM payment_methods WHERE code = ? AND id <> ?');
        $stmt->execute([$code, $excludeId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public static function create(PDO $pdo, array $values): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO payment_methods(code, name, requires_reference, is_active)
             VALUES (?,?,?,?)'
        );
        $stmt->execute([
            $values['code'],
            $values['name'],
            (int) $values['requires_reference'],
            (int) $values['is_active'],
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function update(PDO $pdo, int $id, array $values): void
    {
        $stmt = $pdo->prepare(
            'UPDATE payment_methods SET code=?, name=?, requires_reference=?, is_active=? WHERE id=?'
        );
        $stmt->execute([
            $values['code'],
            $values['name'],
            (int) $values['requires_reference'],
            (int) $values['is_active'],
            $id,
        ]);
    }

    public static function usedInSales(PDO $pdo, string $code): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM sale_payments WHERE payment_method = ?');
        $stmt->execute([$code]);
        return (int) $stmt->fetchColumn() > 0;
    }
}
