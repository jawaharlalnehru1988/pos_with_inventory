<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;

final class Expense
{
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT e.*, c.name AS category_name, a.name AS account_name, s.name AS supplier_name
             FROM expenses e
             LEFT JOIN expense_categories c ON c.id = e.category_id
             LEFT JOIN cash_accounts a ON a.id = e.account_id
             LEFT JOIN suppliers s ON s.id = e.supplier_id
             WHERE 1=1'
            . \App\Core\BranchContext::scopeWhere($pdo, 'e')
            . ' ORDER BY e.expense_date DESC, e.id DESC'
        )->fetchAll();
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT e.*, c.name AS category_name, a.name AS account_name, s.name AS supplier_name
             FROM expenses e
             LEFT JOIN expense_categories c ON c.id = e.category_id
             LEFT JOIN cash_accounts a ON a.id = e.account_id
             LEFT JOIN suppliers s ON s.id = e.supplier_id
             WHERE e.id = ?'
            . \App\Core\BranchContext::scopeWhere($pdo, 'e') . ' LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(PDO $pdo, array $data, ?int $userId): int
    {
        $amount = round((float) ($data['amount'] ?? 0), 2);
        $gst = round((float) ($data['gst_amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new RuntimeException('Expense amount must be greater than zero.');
        }
        if ($gst < 0) {
            throw new RuntimeException('GST amount cannot be negative.');
        }
        $accountId = !empty($data['account_id']) ? (int) $data['account_id'] : null;
        $expenseNo = Sale::nextNumber($pdo, 'expense', 'expense_prefix', 'EXP');
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO expenses(expense_no, expense_date, category_id, amount, gst_amount, payment_method, account_id, supplier_id, description, status, location, created_by, created_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW())'
            );
            $stmt->execute([
                $expenseNo,
                (string) $data['expense_date'],
                !empty($data['category_id']) ? (int) $data['category_id'] : null,
                $amount,
                $gst,
                self::nullable($data['payment_method'] ?? ''),
                $accountId,
                !empty($data['supplier_id']) ? (int) $data['supplier_id'] : null,
                self::nullable($data['description'] ?? ''),
                (string) ($data['status'] ?? 'posted'),
                \App\Core\BranchContext::tagLocation($pdo),
                $userId,
            ]);
            $id = (int) $pdo->lastInsertId();
            $total = round($amount + $gst, 2);
            if (($data['status'] ?? 'posted') === 'posted' && $accountId) {
                CashAccount::adjust($pdo, $accountId, 'out', $total, 'expense', (string) $id, 'Expense ' . $expenseNo, $userId, (string) $data['expense_date'] . ' ' . date('H:i:s'));
            }
            if (($data['status'] ?? 'posted') === 'posted') {
                self::postJournal($pdo, $id, $expenseNo, (string) $data['expense_date'], $amount, $gst, $accountId, $userId);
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
            throw new RuntimeException('Expense not found.');
        }
        if (($row['status'] ?? '') === 'cancelled') {
            return;
        }
        $pdo->beginTransaction();
        try {
            $total = round((float) $row['amount'] + (float) $row['gst_amount'], 2);
            if (($row['status'] ?? '') === 'posted' && !empty($row['account_id'])) {
                CashAccount::adjust($pdo, (int) $row['account_id'], 'in', $total, 'expense_cancel', (string) $id, 'Cancelled expense ' . $row['expense_no'], $userId);
            }
            $pdo->prepare("UPDATE expenses SET status='cancelled' WHERE id=?")->execute([$id]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function postJournal(PDO $pdo, int $id, string $no, string $date, float $amount, float $gst, ?int $accountId, ?int $userId): void
    {
        $cashAccountId = self::resolveChartAccount($pdo, '1000');
        $expenseAccountId = self::resolveChartAccount($pdo, '6000');
        $inputGstId = self::resolveChartAccount($pdo, '1400');
        if ($cashAccountId === null || $expenseAccountId === null) {
            return;
        }
        $total = round($amount + $gst, 2);
        $entryNo = Sale::nextNumber($pdo, 'journal', 'journal_prefix', 'JV');
        $stmt = $pdo->prepare(
            'INSERT INTO journal_entries(entry_no, entry_date, reference_type, reference_id, description, total_amount, status, created_by, created_at)
             VALUES (?,?,?,?,?,?,?, ?, NOW())'
        );
        $stmt->execute([$entryNo, $date, 'expense', (string) $id, 'Expense ' . $no, $total, 'posted', $userId]);
        $jid = (int) $pdo->lastInsertId();
        $line = $pdo->prepare('INSERT INTO journal_entry_lines(journal_entry_id, account_id, debit, credit, description) VALUES (?,?,?,?,?)');
        $line->execute([$jid, $expenseAccountId, $amount, 0, 'Expense']);
        if ($gst > 0 && $inputGstId !== null) {
            $line->execute([$jid, $inputGstId, $gst, 0, 'Input GST']);
        }
        $line->execute([$jid, $cashAccountId, 0, $total, 'Cash/Bank']);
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
