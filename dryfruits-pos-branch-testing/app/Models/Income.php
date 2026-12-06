<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;

final class Income
{
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT i.*, a.name AS account_name, c.name AS customer_name
             FROM income i
             LEFT JOIN cash_accounts a ON a.id = i.account_id
             LEFT JOIN customers c ON c.id = i.customer_id
             WHERE 1=1'
            . \App\Core\BranchContext::scopeWhere($pdo, 'i')
            . ' ORDER BY i.income_date DESC, i.id DESC'
        )->fetchAll();
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT i.*, a.name AS account_name, c.name AS customer_name
             FROM income i
             LEFT JOIN cash_accounts a ON a.id = i.account_id
             LEFT JOIN customers c ON c.id = i.customer_id
             WHERE i.id = ?'
            . \App\Core\BranchContext::scopeWhere($pdo, 'i') . ' LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(PDO $pdo, array $data, ?int $userId): int
    {
        $amount = round((float) ($data['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new RuntimeException('Income amount must be greater than zero.');
        }
        $accountId = !empty($data['account_id']) ? (int) $data['account_id'] : null;
        $incomeNo = Sale::nextNumber($pdo, 'income', 'income_prefix', 'INC');
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO income(income_no, income_date, source, amount, payment_method, account_id, customer_id, description, status, location, created_by, created_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW())'
            );
            $stmt->execute([
                $incomeNo,
                (string) $data['income_date'],
                trim((string) $data['source']),
                $amount,
                self::nullable($data['payment_method'] ?? ''),
                $accountId,
                !empty($data['customer_id']) ? (int) $data['customer_id'] : null,
                self::nullable($data['description'] ?? ''),
                (string) ($data['status'] ?? 'posted'),
                \App\Core\BranchContext::tagLocation($pdo),
                $userId,
            ]);
            $id = (int) $pdo->lastInsertId();
            if (($data['status'] ?? 'posted') === 'posted' && $accountId) {
                CashAccount::adjust($pdo, $accountId, 'in', $amount, 'income', (string) $id, 'Income ' . $incomeNo, $userId, (string) $data['income_date'] . ' ' . date('H:i:s'));
            }
            if (($data['status'] ?? 'posted') === 'posted') {
                self::postJournal($pdo, $id, $incomeNo, (string) $data['income_date'], $amount, $accountId, $userId);
            }
            $pdo->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function cancel(PDO $pdo, int $id, ?int $userId): void
    {
        $row = self::find($pdo, $id);
        if (!$row) {
            throw new RuntimeException('Income not found.');
        }
        if (($row['status'] ?? '') === 'cancelled') {
            return;
        }
        $pdo->beginTransaction();
        try {
            $amount = round((float) $row['amount'], 2);
            if (($row['status'] ?? '') === 'posted' && !empty($row['account_id'])) {
                CashAccount::adjust($pdo, (int) $row['account_id'], 'out', $amount, 'income_cancel', (string) $id, 'Cancelled income ' . $row['income_no'], $userId);
            }
            $pdo->prepare("UPDATE income SET status='cancelled' WHERE id=?")->execute([$id]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function postJournal(PDO $pdo, int $id, string $no, string $date, float $amount, ?int $accountId, ?int $userId): void
    {
        $cashAccountId = self::resolveChartAccount($pdo, '1000');
        $incomeAccountId = self::resolveChartAccount($pdo, '4000');
        if ($cashAccountId === null || $incomeAccountId === null) {
            return;
        }
        $entryNo = Sale::nextNumber($pdo, 'journal', 'journal_prefix', 'JV');
        $stmt = $pdo->prepare(
            'INSERT INTO journal_entries(entry_no, entry_date, reference_type, reference_id, description, total_amount, status, created_by, created_at)
             VALUES (?,?,?,?,?,?,?, ?, NOW())'
        );
        $stmt->execute([$entryNo, $date, 'income', (string) $id, 'Income ' . $no, $amount, 'posted', $userId]);
        $jid = (int) $pdo->lastInsertId();
        $line = $pdo->prepare('INSERT INTO journal_entry_lines(journal_entry_id, account_id, debit, credit, description) VALUES (?,?,?,?,?)');
        $line->execute([$jid, $cashAccountId, $amount, 0, 'Cash/Bank']);
        $line->execute([$jid, $incomeAccountId, 0, $amount, 'Income']);
    }

    private static function resolveChartAccount(PDO $pdo, string $code): ?int
    {
        $stmt = $pdo->prepare('SELECT id FROM chart_of_accounts WHERE code = ? LIMIT 1');
        $stmt->execute([$code]);
        $id = $stmt->fetchColumn();
        return $id ? (int) $id : null;
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
