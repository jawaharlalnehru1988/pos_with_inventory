<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class TaxRate
{
    public static function all(PDO $pdo): array
    {
        return $pdo->query('SELECT * FROM tax_rates ORDER BY hsn_code, effective_from DESC')->fetchAll();
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM tax_rates WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(PDO $pdo, array $data): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO tax_rates(
                hsn_code, description, gst_percent, cgst_percent, sgst_percent,
                igst_percent, effective_from, status, created_at
             ) VALUES (?,?,?,?,?,?,?,?,NOW())'
        );
        $stmt->execute([
            $data['hsn_code'],
            self::nullable($data['description'] ?? ''),
            (float) $data['gst_percent'],
            (float) ($data['cgst_percent'] ?? 0),
            (float) ($data['sgst_percent'] ?? 0),
            (float) ($data['igst_percent'] ?? 0),
            $data['effective_from'],
            (int) ($data['status'] ?? 1),
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function update(PDO $pdo, int $id, array $data): void
    {
        $stmt = $pdo->prepare(
            'UPDATE tax_rates SET
                hsn_code=?, description=?, gst_percent=?, cgst_percent=?, sgst_percent=?,
                igst_percent=?, effective_from=?, status=?
             WHERE id=?'
        );
        $stmt->execute([
            $data['hsn_code'],
            self::nullable($data['description'] ?? ''),
            (float) $data['gst_percent'],
            (float) ($data['cgst_percent'] ?? 0),
            (float) ($data['sgst_percent'] ?? 0),
            (float) ($data['igst_percent'] ?? 0),
            $data['effective_from'],
            (int) ($data['status'] ?? 1),
            $id,
        ]);
    }

    public static function delete(PDO $pdo, int $id): void
    {
        $pdo->prepare('DELETE FROM tax_rates WHERE id = ?')->execute([$id]);
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
