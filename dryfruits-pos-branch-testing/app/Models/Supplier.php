<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Supplier
{
    public static function all(PDO $pdo): array
    {
        return $pdo->query('SELECT * FROM suppliers ORDER BY name')->fetchAll();
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM suppliers WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(PDO $pdo, array $data): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO suppliers(
                name, phone, whatsapp_opt_in, email, address, gstin, state, state_code, city, pincode,
                opening_balance, balance, status, created_by, created_at
             ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())'
        );
        $opening = (float) ($data['opening_balance'] ?? 0);
        $stmt->execute([
            $data['name'],
            self::nullable($data['phone'] ?? ''),
            (int) ($data['whatsapp_opt_in'] ?? 1),
            self::nullable($data['email'] ?? ''),
            self::nullable($data['address'] ?? ''),
            self::nullable(strtoupper((string) ($data['gstin'] ?? ''))),
            self::nullable($data['state'] ?? ''),
            self::nullable(strtoupper((string) ($data['state_code'] ?? ''))),
            self::nullable($data['city'] ?? ''),
            self::nullable($data['pincode'] ?? ''),
            $opening,
            $opening,
            (int) ($data['status'] ?? 1),
            $data['created_by'] ?? null,
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function update(PDO $pdo, int $id, array $data, float $balanceDelta = 0): void
    {
        $stmt = $pdo->prepare(
            'UPDATE suppliers SET
                name=?, phone=?, whatsapp_opt_in=?, email=?, address=?, gstin=?, state=?, state_code=?,
                city=?, pincode=?, opening_balance=?, balance = balance + ?, status=?
             WHERE id=?'
        );
        $stmt->execute([
            $data['name'],
            self::nullable($data['phone'] ?? ''),
            (int) ($data['whatsapp_opt_in'] ?? 1),
            self::nullable($data['email'] ?? ''),
            self::nullable($data['address'] ?? ''),
            self::nullable(strtoupper((string) ($data['gstin'] ?? ''))),
            self::nullable($data['state'] ?? ''),
            self::nullable(strtoupper((string) ($data['state_code'] ?? ''))),
            self::nullable($data['city'] ?? ''),
            self::nullable($data['pincode'] ?? ''),
            (float) ($data['opening_balance'] ?? 0),
            $balanceDelta,
            (int) ($data['status'] ?? 1),
            $id,
        ]);
    }

    public static function archive(PDO $pdo, int $id): void
    {
        $pdo->prepare('UPDATE suppliers SET status = 0 WHERE id = ?')->execute([$id]);
    }

    public static function findByGstin(PDO $pdo, string $gstin): ?array
    {
        $gstin = strtoupper(trim($gstin));
        if ($gstin === '') { return null; }
        $stmt = $pdo->prepare('SELECT * FROM suppliers WHERE UPPER(gstin) = ? LIMIT 1');
        $stmt->execute([$gstin]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findByNameOrPhone(PDO $pdo, string $name, string $phone = ''): ?array
    {
        $name = trim($name);
        $phone = preg_replace('/\D+/', '', $phone);
        if ($phone !== '') {
            $stmt = $pdo->prepare("SELECT * FROM suppliers WHERE REPLACE(REPLACE(REPLACE(phone,' ',''),'-',''),'+','') LIKE ? ORDER BY status DESC, id DESC LIMIT 1");
            $stmt->execute(['%' . $phone]);
            $row = $stmt->fetch();
            if ($row) { return $row; }
        }
        if ($name !== '') {
            $stmt = $pdo->prepare('SELECT * FROM suppliers WHERE LOWER(name) = LOWER(?) ORDER BY status DESC, id DESC LIMIT 1');
            $stmt->execute([$name]);
            $row = $stmt->fetch();
            if ($row) { return $row; }
        }
        return null;
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
