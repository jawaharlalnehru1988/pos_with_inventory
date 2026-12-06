<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;
use Throwable;

final class CashAccount
{
    public static function all(PDO $pdo): array
    {
        return $pdo->query('SELECT * FROM cash_accounts ORDER BY account_type, name')->fetchAll();
    }

    public static function active(PDO $pdo): array
    {
        return $pdo->query('SELECT * FROM cash_accounts WHERE is_active = 1 ORDER BY account_type, name')->fetchAll();
    }

    /** Accounts visible to the current branch context; untagged accounts are shared. */
    public static function visible(PDO $pdo): array
    {
        $rows = self::active($pdo);
        if (\App\Core\BranchContext::isHub($pdo)) {
            return $rows;
        }
        $location = \App\Core\BranchContext::locationName($pdo);
        return array_values(array_filter($rows, static function (array $row) use ($location): bool {
            $tag = trim((string) ($row['branch'] ?? ''));
            return $tag === '' || strcasecmp($tag, $location) === 0;
        }));
    }

    /** @return array<int,array<string,mixed>> */
    public static function activeByType(PDO $pdo, string $accountType): array
    {
        return array_values(array_filter(self::visible($pdo), static function (array $row) use ($accountType): bool {
            return (string) ($row['account_type'] ?? '') === $accountType;
        }));
    }

    public static function findUsable(PDO $pdo, int $id, ?string $accountType = null): ?array
    {
        $row = self::find($pdo, $id);
        if (!$row || (int) ($row['is_active'] ?? 0) !== 1 || !self::canUse($pdo, $row)) {
            return null;
        }
        if ($accountType !== null && (string) ($row['account_type'] ?? '') !== $accountType) {
            return null;
        }
        return $row;
    }

    public static function canUse(PDO $pdo, array $account): bool
    {
        if (\App\Core\BranchContext::isHub($pdo)) {
            return true;
        }
        $tag = trim((string) ($account['branch'] ?? ''));
        return $tag === '' || strcasecmp($tag, \App\Core\BranchContext::locationName($pdo)) === 0;
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM cash_accounts WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(PDO $pdo, array $data, ?int $userId): int
    {
        $opening = round((float) ($data['opening_balance'] ?? 0), 2);
        $stmt = $pdo->prepare(
            'INSERT INTO cash_accounts(name, account_type, account_number, bank_name, branch, ifsc, opening_balance, current_balance, is_active, created_by, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,NOW())'
        );
        $stmt->execute([
            trim((string) $data['name']),
            (string) $data['account_type'],
            self::nullable($data['account_number'] ?? ''),
            self::nullable($data['bank_name'] ?? ''),
            self::nullable($data['branch'] ?? ''),
            self::nullable($data['ifsc'] ?? ''),
            $opening,
            $opening,
            (int) ($data['is_active'] ?? 1),
            $userId,
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function update(PDO $pdo, int $id, array $data): void
    {
        $row = self::find($pdo, $id);
        if (!$row) {
            throw new RuntimeException('Account not found.');
        }
        $opening = round((float) ($data['opening_balance'] ?? 0), 2);
        $oldOpening = round((float) ($row['opening_balance'] ?? 0), 2);
        $current = round((float) ($row['current_balance'] ?? 0), 2);
        $delta = round($opening - $oldOpening, 2);
        $stmt = $pdo->prepare(
            'UPDATE cash_accounts SET name=?, account_type=?, account_number=?, bank_name=?, branch=?, ifsc=?, opening_balance=?, current_balance=?, is_active=? WHERE id=?'
        );
        $stmt->execute([
            trim((string) $data['name']),
            (string) $data['account_type'],
            self::nullable($data['account_number'] ?? ''),
            self::nullable($data['bank_name'] ?? ''),
            self::nullable($data['branch'] ?? ''),
            self::nullable($data['ifsc'] ?? ''),
            $opening,
            round($current + $delta, 2),
            (int) ($data['is_active'] ?? 1),
            $id,
        ]);
    }

    public static function usageCount(PDO $pdo, int $id): int
    {
        $stmt = $pdo->prepare(
            'SELECT (SELECT COUNT(*) FROM cash_transactions WHERE account_id=?)
                  + (SELECT COUNT(*) FROM sale_payments WHERE account_id=?)
                  + (SELECT COUNT(*) FROM purchase_payments WHERE account_id=?)
                  + (SELECT COUNT(*) FROM expenses WHERE account_id=?)
                  + (SELECT COUNT(*) FROM income WHERE account_id=?)'
        );
        $stmt->execute([$id, $id, $id, $id, $id]);
        return (int) $stmt->fetchColumn();
    }

    public static function adjust(PDO $pdo, int $accountId, string $direction, float $amount, string $referenceType, string $referenceId, ?string $description, ?int $userId, ?string $date = null): void
    {
        $amount = round($amount, 2);
        if ($accountId < 1 || $amount <= 0) {
            return;
        }
        if (!in_array($direction, ['in', 'out'], true)) {
            throw new RuntimeException('Invalid cash direction.');
        }
        $stmt = $pdo->prepare('SELECT current_balance FROM cash_accounts WHERE id = ? FOR UPDATE');
        $stmt->execute([$accountId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('Cash/bank account not found.');
        }
        $current = round((float) $row['current_balance'], 2);
        $after = $direction === 'in' ? round($current + $amount, 2) : round($current - $amount, 2);
        $pdo->prepare('UPDATE cash_accounts SET current_balance = ? WHERE id = ?')->execute([$after, $accountId]);
        $pdo->prepare(
            'INSERT INTO cash_transactions(account_id, transaction_date, direction, amount, reference_type, reference_id, description, balance_after, created_by, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,NOW())'
        )->execute([
            $accountId,
            $date ?: date('Y-m-d H:i:s'),
            $direction,
            $amount,
            $referenceType,
            $referenceId,
            $description,
            $after,
            $userId,
        ]);
    }

    /**
     * Move money between a cash and a bank operational account.
     *
     * Both ledger legs and the balancing journal entry are committed together.
     * The source account is locked and must have enough balance.
     */
    public static function transfer(
        PDO $pdo,
        int $fromId,
        int $toId,
        string $referenceType,
        float $amount,
        string $referenceId,
        ?string $description,
        ?int $userId,
        string $date
    ): void {
        $amount = round($amount, 2);
        if ($fromId < 1 || $toId < 1 || $fromId === $toId) {
            throw new RuntimeException('Select two different accounts.');
        }
        if ($amount <= 0) {
            throw new RuntimeException('Transfer amount must be greater than zero.');
        }
        if (!in_array($referenceType, ['cash_deposit', 'bank_withdrawal'], true)) {
            throw new RuntimeException('Invalid transfer type.');
        }

        $expected = $referenceType === 'cash_deposit'
            ? ['from' => 'cash', 'to' => 'bank']
            : ['from' => 'bank', 'to' => 'cash'];

        $pdo->beginTransaction();
        try {
            $ids = [$fromId, $toId];
            sort($ids, SORT_NUMERIC);
            $stmt = $pdo->prepare(
                'SELECT id, name, account_type, current_balance, is_active, branch
                   FROM cash_accounts
                  WHERE id IN (?,?)
                  ORDER BY id
                  FOR UPDATE'
            );
            $stmt->execute([$ids[0], $ids[1]]);
            $locked = [];
            foreach ($stmt->fetchAll() as $row) {
                $locked[(int) $row['id']] = $row;
            }
            if (!isset($locked[$fromId], $locked[$toId])) {
                throw new RuntimeException('One of the selected accounts was not found.');
            }
            $from = $locked[$fromId];
            $to = $locked[$toId];
            if ((int) ($from['is_active'] ?? 0) !== 1 || (int) ($to['is_active'] ?? 0) !== 1
                || !self::canUse($pdo, $from) || !self::canUse($pdo, $to)) {
                throw new RuntimeException('One of the selected accounts is not available.');
            }
            if ((string) ($from['account_type'] ?? '') !== $expected['from']
                || (string) ($to['account_type'] ?? '') !== $expected['to']) {
                throw new RuntimeException('Select a valid ' . ($referenceType === 'cash_deposit' ? 'bank' : 'cash') . ' account.');
            }

            $fromBefore = round((float) ($from['current_balance'] ?? 0), 2);
            $toBefore = round((float) ($to['current_balance'] ?? 0), 2);
            if ($amount > round($fromBefore + 0.009, 2)) {
                throw new RuntimeException('Insufficient balance in the source account.');
            }
            $fromAfter = round($fromBefore - $amount, 2);
            $toAfter = round($toBefore + $amount, 2);

            $pdo->prepare('UPDATE cash_accounts SET current_balance = ? WHERE id = ?')->execute([$fromAfter, $fromId]);
            $pdo->prepare('UPDATE cash_accounts SET current_balance = ? WHERE id = ?')->execute([$toAfter, $toId]);

            $prefix = $referenceType === 'cash_deposit' ? 'Deposit to bank' : 'Withdraw to cash';
            $note = trim((string) ($description ?? ''));
            $outDescription = mb_substr($prefix . ': ' . (string) $to['name'] . ($note !== '' ? ' - ' . $note : ''), 0, 255);
            $inDescription = mb_substr($prefix . ' received: ' . (string) $from['name'] . ($note !== '' ? ' - ' . $note : ''), 0, 255);
            self::insertLedger($pdo, $fromId, 'out', $amount, $referenceType, $referenceId, $outDescription, $fromAfter, $userId, $date);
            self::insertLedger($pdo, $toId, 'in', $amount, $referenceType, $referenceId, $inDescription, $toAfter, $userId, $date);

            $pdo->prepare(
                'UPDATE bank_accounts b
                    JOIN cash_accounts c ON c.id = b.cash_account_id
                   SET b.current_balance = c.current_balance
                 WHERE c.id IN (?,?)'
            )->execute([$fromId, $toId]);

            self::postTransferJournal($pdo, $referenceType, $referenceId, $date, $amount, (string) $from['name'], (string) $to['name'], $userId);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function insertLedger(
        PDO $pdo,
        int $accountId,
        string $direction,
        float $amount,
        string $referenceType,
        string $referenceId,
        string $description,
        float $balanceAfter,
        ?int $userId,
        string $date
    ): void {
        $pdo->prepare(
            'INSERT INTO cash_transactions(account_id, transaction_date, direction, amount, reference_type, reference_id, description, balance_after, created_by, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,NOW())'
        )->execute([
            $accountId,
            $date,
            $direction,
            $amount,
            $referenceType,
            $referenceId,
            $description,
            $balanceAfter,
            $userId,
        ]);
    }

    private static function postTransferJournal(
        PDO $pdo,
        string $referenceType,
        string $referenceId,
        string $date,
        float $amount,
        string $fromName,
        string $toName,
        ?int $userId
    ): void {
        $cashAccountId = self::resolveChartAccount($pdo, '1000');
        $bankAccountId = self::resolveChartAccount($pdo, '1100');
        if ($cashAccountId === null || $bankAccountId === null) {
            return;
        }
        $entryNo = Sale::nextNumber($pdo, 'journal', 'journal_prefix', 'JV');
        $description = $referenceType === 'cash_deposit'
            ? 'Cash deposit to bank: ' . $toName
            : 'Bank withdrawal to cash: ' . $toName;
        $pdo->prepare(
            'INSERT INTO journal_entries(entry_no, entry_date, reference_type, reference_id, description, total_amount, status, created_by, created_at)
             VALUES (?,?,?,?,?,?,?,?,NOW())'
        )->execute([
            $entryNo,
            substr($date, 0, 10),
            'cash_transfer',
            $referenceId,
            mb_substr($description, 0, 255),
            $amount,
            'posted',
            $userId,
        ]);
        $journalId = (int) $pdo->lastInsertId();
        $line = $pdo->prepare('INSERT INTO journal_entry_lines(journal_entry_id, account_id, debit, credit, description) VALUES (?,?,?,?,?)');
        if ($referenceType === 'cash_deposit') {
            $line->execute([$journalId, $bankAccountId, $amount, 0, 'Bank (deposit from ' . $fromName . ')']);
            $line->execute([$journalId, $cashAccountId, 0, $amount, 'Cash (deposit to ' . $toName . ')']);
        } else {
            $line->execute([$journalId, $cashAccountId, $amount, 0, 'Cash (withdrawal from ' . $fromName . ')']);
            $line->execute([$journalId, $bankAccountId, 0, $amount, 'Bank (withdrawal to ' . $toName . ')']);
        }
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
