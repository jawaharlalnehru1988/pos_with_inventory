<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;

final class BankAccount
{
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT b.*,
                    c.name AS cash_account_name,
                    COALESCE(c.current_balance, b.current_balance) AS effective_balance
             FROM bank_accounts b
             LEFT JOIN cash_accounts c ON c.id = b.cash_account_id
             ORDER BY b.bank_name, b.account_name'
        )->fetchAll();
    }

    /** Bank masters visible to the current branch context; untagged rows are shared. */
    public static function visible(PDO $pdo): array
    {
        $rows = self::all($pdo);
        if (\App\Core\BranchContext::isHub($pdo)) {
            return $rows;
        }
        $location = \App\Core\BranchContext::locationName($pdo);
        return array_values(array_filter($rows, static function (array $row) use ($location): bool {
            $tag = trim((string) ($row['branch'] ?? ''));
            return $tag === '' || strcasecmp($tag, $location) === 0;
        }));
    }

    public static function findUsable(PDO $pdo, int $id): ?array
    {
        $row = self::find($pdo, $id);
        if (!$row || (int) ($row['is_active'] ?? 0) !== 1 || !self::canUse($pdo, $row)) {
            return null;
        }
        return $row;
    }

    public static function canUse(PDO $pdo, array $row): bool
    {
        if (\App\Core\BranchContext::isHub($pdo)) {
            return true;
        }
        $tag = trim((string) ($row['branch'] ?? ''));
        return $tag === '' || strcasecmp($tag, \App\Core\BranchContext::locationName($pdo)) === 0;
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM bank_accounts WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(PDO $pdo, array $data): int
    {
        $opening = round((float) ($data['opening_balance'] ?? 0), 2);
        $stmt = $pdo->prepare(
            'INSERT INTO bank_accounts(account_name, bank_name, account_number, ifsc, branch, opening_balance, current_balance, cash_account_id, is_active, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,NOW())'
        );
        $stmt->execute([
            trim((string) $data['account_name']),
            trim((string) $data['bank_name']),
            trim((string) $data['account_number']),
            self::nullable($data['ifsc'] ?? ''),
            self::nullable($data['branch'] ?? ''),
            $opening,
            $opening,
            !empty($data['cash_account_id']) ? (int) $data['cash_account_id'] : null,
            (int) ($data['is_active'] ?? 1),
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function update(PDO $pdo, int $id, array $data): void
    {
        $row = self::find($pdo, $id);
        if (!$row) {
            throw new RuntimeException('Bank account not found.');
        }
        $opening = round((float) ($data['opening_balance'] ?? 0), 2);
        $oldOpening = round((float) ($row['opening_balance'] ?? 0), 2);
        $current = round((float) ($row['current_balance'] ?? 0), 2);
        $delta = round($opening - $oldOpening, 2);
        $stmt = $pdo->prepare(
            'UPDATE bank_accounts SET account_name=?, bank_name=?, account_number=?, ifsc=?, branch=?, opening_balance=?, current_balance=?, cash_account_id=?, is_active=? WHERE id=?'
        );
        $stmt->execute([
            trim((string) $data['account_name']),
            trim((string) $data['bank_name']),
            trim((string) $data['account_number']),
            self::nullable($data['ifsc'] ?? ''),
            self::nullable($data['branch'] ?? ''),
            $opening,
            round($current + $delta, 2),
            !empty($data['cash_account_id']) ? (int) $data['cash_account_id'] : null,
            (int) ($data['is_active'] ?? 1),
            $id,
        ]);
    }

    public static function delete(PDO $pdo, int $id): void
    {
        $pdo->prepare('DELETE FROM bank_accounts WHERE id = ?')->execute([$id]);
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
