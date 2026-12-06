<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Attendance
{
    /** @param array<string,string> $filters */
    public static function all(PDO $pdo, array $filters = []): array
    {
        $sql = 'SELECT a.*, e.employee_code, e.name AS employee_name, u.name AS created_by_name
                FROM attendance a
                JOIN employees e ON e.id = a.employee_id
                LEFT JOIN users u ON u.id = a.created_by
                WHERE 1=1';
        $params = [];

        if (!empty($filters['employee_id'])) {
            $sql .= ' AND a.employee_id = ?';
            $params[] = (int) $filters['employee_id'];
        }
        if (!empty($filters['status'])) {
            $sql .= ' AND a.status = ?';
            $params[] = (string) $filters['status'];
        }
        if (!empty($filters['from'])) {
            $sql .= ' AND a.attendance_date >= ?';
            $params[] = (string) $filters['from'];
        }
        if (!empty($filters['to'])) {
            $sql .= ' AND a.attendance_date <= ?';
            $params[] = (string) $filters['to'];
        }

        $sql .= ' ORDER BY a.attendance_date DESC, e.name, a.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT a.*, e.employee_code, e.name AS employee_name
             FROM attendance a JOIN employees e ON e.id = a.employee_id
             WHERE a.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function exists(PDO $pdo, int $employeeId, string $date, int $excludeId = 0): bool
    {
        $sql = 'SELECT COUNT(*) FROM attendance WHERE employee_id = ? AND attendance_date = ?';
        $params = [$employeeId, $date];
        if ($excludeId > 0) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn() > 0;
    }

    /** @param array<string,mixed> $data */
    public static function create(PDO $pdo, array $data, ?int $userId): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO attendance(employee_id, attendance_date, status, check_in, check_out,
                                    overtime_hours, notes, created_by, created_at)
             VALUES (?,?,?,?,?,?,?,?,NOW())'
        );
        $stmt->execute([
            (int) $data['employee_id'],
            (string) $data['attendance_date'],
            (string) $data['status'],
            self::nullableTime((string) ($data['check_in'] ?? '')),
            self::nullableTime((string) ($data['check_out'] ?? '')),
            round((float) ($data['overtime_hours'] ?? 0), 2),
            self::nullable((string) ($data['notes'] ?? '')),
            $userId,
        ]);
        return (int) $pdo->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public static function update(PDO $pdo, int $id, array $data): void
    {
        $stmt = $pdo->prepare(
            'UPDATE attendance SET employee_id=?, attendance_date=?, status=?, check_in=?, check_out=?,
                                   overtime_hours=?, notes=?
             WHERE id=?'
        );
        $stmt->execute([
            (int) $data['employee_id'],
            (string) $data['attendance_date'],
            (string) $data['status'],
            self::nullableTime((string) ($data['check_in'] ?? '')),
            self::nullableTime((string) ($data['check_out'] ?? '')),
            round((float) ($data['overtime_hours'] ?? 0), 2),
            self::nullable((string) ($data['notes'] ?? '')),
            $id,
        ]);
    }

    private static function nullableTime(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
