<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Salary
{
    /** @param array<string,string> $filters */
    public static function all(PDO $pdo, array $filters = []): array
    {
        $sql = 'SELECT s.*, e.employee_code, e.name AS employee_name,
                       DATE_FORMAT(s.month_year, \'%Y-%m\') AS month_label,
                       u.name AS created_by_name
                FROM salaries s
                JOIN employees e ON e.id = s.employee_id
                LEFT JOIN users u ON u.id = s.created_by
                WHERE 1=1';
        $params = [];

        if (!empty($filters['employee_id'])) {
            $sql .= ' AND s.employee_id = ?';
            $params[] = (int) $filters['employee_id'];
        }
        if (!empty($filters['status'])) {
            $sql .= ' AND s.status = ?';
            $params[] = (string) $filters['status'];
        }
        if (!empty($filters['from'])) {
            $sql .= ' AND s.month_year >= ?';
            $params[] = (string) $filters['from'] . '-01';
        }
        if (!empty($filters['to'])) {
            $sql .= ' AND s.month_year <= ?';
            $params[] = (string) $filters['to'] . '-01';
        }

        $sql .= ' ORDER BY s.month_year DESC, e.name, s.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT s.*, e.employee_code, e.name AS employee_name,
                    DATE_FORMAT(s.month_year, \'%Y-%m\') AS month_label
             FROM salaries s JOIN employees e ON e.id = s.employee_id
             WHERE s.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function exists(PDO $pdo, int $employeeId, string $monthYear, int $excludeId = 0): bool
    {
        $sql = 'SELECT COUNT(*) FROM salaries WHERE employee_id = ? AND month_year = ?';
        $params = [$employeeId, $monthYear];
        if ($excludeId > 0) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn() > 0;
    }

    /** @param array<string,mixed> $data */
    public static function net(array $data): float
    {
        return round(
            (float) ($data['basic'] ?? 0) + (float) ($data['allowance'] ?? 0) - (float) ($data['deduction'] ?? 0),
            2
        );
    }

    /** @param array<string,mixed> $data */
    public static function create(PDO $pdo, array $data, ?int $userId): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO salaries(employee_id, month_year, basic, allowance, deduction, net_salary,
                                  payment_date, payment_method, status, created_by, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,NOW())'
        );
        $stmt->execute([
            (int) $data['employee_id'],
            (string) $data['month_year'],
            round((float) ($data['basic'] ?? 0), 2),
            round((float) ($data['allowance'] ?? 0), 2),
            round((float) ($data['deduction'] ?? 0), 2),
            self::net($data),
            !empty($data['payment_date']) ? (string) $data['payment_date'] : null,
            self::nullable((string) ($data['payment_method'] ?? '')),
            (string) ($data['status'] ?? 'pending'),
            $userId,
        ]);
        return (int) $pdo->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public static function update(PDO $pdo, int $id, array $data): void
    {
        $stmt = $pdo->prepare(
            'UPDATE salaries SET employee_id=?, month_year=?, basic=?, allowance=?, deduction=?,
                                 net_salary=?, payment_date=?, payment_method=?, status=?
             WHERE id=?'
        );
        $stmt->execute([
            (int) $data['employee_id'],
            (string) $data['month_year'],
            round((float) ($data['basic'] ?? 0), 2),
            round((float) ($data['allowance'] ?? 0), 2),
            round((float) ($data['deduction'] ?? 0), 2),
            self::net($data),
            !empty($data['payment_date']) ? (string) $data['payment_date'] : null,
            self::nullable((string) ($data['payment_method'] ?? '')),
            (string) ($data['status'] ?? 'pending'),
            $id,
        ]);
    }

    public static function markPaid(PDO $pdo, int $id, string $paymentDate, string $method): void
    {
        $pdo->prepare(
            "UPDATE salaries
             SET status = 'paid', payment_date = ?, payment_method = ?
             WHERE id = ?"
        )->execute([$paymentDate, self::nullable($method), $id]);
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
