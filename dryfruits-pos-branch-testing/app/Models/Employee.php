<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;

final class Employee
{
    /** @return array<int,array<string,mixed>> */
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT e.*, u.username
             FROM employees e
             LEFT JOIN users u ON u.id = e.user_id
             ORDER BY e.status, e.name, e.employee_code'
        )->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function active(PDO $pdo): array
    {
        return $pdo->query(
            "SELECT id, employee_code, name, designation
             FROM employees
             WHERE status = 'active'
             ORDER BY name, employee_code"
        )->fetchAll();
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM employees WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function nextCode(PDO $pdo): string
    {
        $row = $pdo->query(
            "SELECT MAX(CAST(SUBSTRING(employee_code, 4) AS UNSIGNED)) AS last_no
             FROM employees
             WHERE employee_code REGEXP '^EMP[0-9]+$'"
        )->fetch();
        $next = (int) ($row['last_no'] ?? 0) + 1;
        return 'EMP' . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public static function codeExists(PDO $pdo, string $code, int $excludeId = 0): bool
    {
        $sql = 'SELECT COUNT(*) FROM employees WHERE employee_code = ?';
        $params = [$code];
        if ($excludeId > 0) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn() > 0;
    }

    public static function userExists(PDO $pdo, int $userId, int $excludeId = 0): bool
    {
        if ($userId < 1) {
            return false;
        }
        $sql = 'SELECT COUNT(*) FROM employees WHERE user_id = ?';
        $params = [$userId];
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
            'INSERT INTO employees(employee_code, user_id, name, phone, email, address, designation,
                                   department, joining_date, salary_monthly, status, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW())'
        );
        $stmt->execute([
            trim((string) $data['employee_code']),
            !empty($data['user_id']) ? (int) $data['user_id'] : null,
            trim((string) $data['name']),
            self::nullable((string) ($data['phone'] ?? '')),
            self::nullable((string) ($data['email'] ?? '')),
            self::nullable((string) ($data['address'] ?? '')),
            self::nullable((string) ($data['designation'] ?? '')),
            self::nullable((string) ($data['department'] ?? '')),
            !empty($data['joining_date']) ? (string) $data['joining_date'] : null,
            round((float) ($data['salary_monthly'] ?? 0), 2),
            (string) ($data['status'] ?? 'active'),
        ]);
        return (int) $pdo->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public static function update(PDO $pdo, int $id, array $data): void
    {
        $stmt = $pdo->prepare(
            'UPDATE employees SET employee_code=?, user_id=?, name=?, phone=?, email=?, address=?,
                                  designation=?, department=?, joining_date=?, salary_monthly=?, status=?
             WHERE id=?'
        );
        $stmt->execute([
            trim((string) $data['employee_code']),
            !empty($data['user_id']) ? (int) $data['user_id'] : null,
            trim((string) $data['name']),
            self::nullable((string) ($data['phone'] ?? '')),
            self::nullable((string) ($data['email'] ?? '')),
            self::nullable((string) ($data['address'] ?? '')),
            self::nullable((string) ($data['designation'] ?? '')),
            self::nullable((string) ($data['department'] ?? '')),
            !empty($data['joining_date']) ? (string) $data['joining_date'] : null,
            round((float) ($data['salary_monthly'] ?? 0), 2),
            (string) ($data['status'] ?? 'active'),
            $id,
        ]);
        if ($stmt->rowCount() === 0 && !self::find($pdo, $id)) {
            throw new RuntimeException('Employee not found.');
        }
    }

    public static function setStatus(PDO $pdo, int $id, string $status): void
    {
        if (!in_array($status, ['active', 'inactive'], true)) {
            throw new RuntimeException('Invalid employee status.');
        }
        $pdo->prepare('UPDATE employees SET status = ? WHERE id = ?')->execute([$status, $id]);
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
