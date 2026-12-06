<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Tally-style financial years: 1 April to 31 March.
 *
 * Each financial year stores its own opening/closing balance snapshot. Existing
 * transaction tables are not copied or rewritten. At rollover the current
 * closing balances become the next year's opening balances, and the party/account
 * opening-balance fields are updated so all existing screens continue to show
 * the correct current-year opening.
 */
final class FinancialYearService
{
    /** @var array<int,array{type:string,table:string,column:string,label:string,party:string}> */
    private const ENTITIES = [
        ['type' => 'customer', 'table' => 'customers', 'column' => 'balance', 'label' => 'Customer ledger', 'party' => 'customers'],
        ['type' => 'supplier', 'table' => 'suppliers', 'column' => 'balance', 'label' => 'Supplier ledger', 'party' => 'suppliers'],
        ['type' => 'cash_account', 'table' => 'cash_accounts', 'column' => 'current_balance', 'label' => 'Cash accounts', 'party' => 'cash_accounts'],
        ['type' => 'bank_account', 'table' => 'bank_accounts', 'column' => 'current_balance', 'label' => 'Bank accounts', 'party' => 'bank_accounts'],
        ['type' => 'chart_of_account', 'table' => 'chart_of_accounts', 'column' => 'current_balance', 'label' => 'Chart of accounts', 'party' => 'chart_of_accounts'],
    ];

    private const SETTING_KEY = 'current_financial_year_id';

    /**
     * Boundaries for any calendar date. The Indian FY starts on 1 April and ends
     * on 31 March of the following year.
     *
     * @return array{label:string,start_date:string,end_date:string}
     */
    public static function boundaries(string $date): array
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $errors = DateTimeImmutable::getLastErrors();
        if ($parsed === false || (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            throw new RuntimeException('Enter a valid date.');
        }

        $year = (int) $parsed->format('Y');
        $month = (int) $parsed->format('m');
        $fyYear = $month >= 4 ? $year : $year - 1;

        return [
            'label' => sprintf('%d-%02d', $fyYear, ($fyYear + 1) % 100),
            'start_date' => $fyYear . '-04-01',
            'end_date' => ($fyYear + 1) . '-03-31',
        ];
    }

    /** @param array<string,mixed> $current */
    public static function nextBoundaries(array $current): array
    {
        $end = (string) ($current['end_date'] ?? '');
        if ($end === '') {
            throw new RuntimeException('The active financial year has no end date.');
        }
        $nextDay = (new DateTimeImmutable($end . ' 00:00:00'))->modify('+1 day');
        return self::boundaries($nextDay->format('Y-m-d'));
    }

    /** Create the baseline FY and setting if an older installation has none. */
    public function ensure(PDO $pdo): void
    {
        static $ensured = [];
        $key = spl_object_id($pdo);
        if (isset($ensured[$key])) {
            return;
        }

        $count = (int) $pdo->query('SELECT COUNT(*) FROM financial_years')->fetchColumn();
        if ($count === 0) {
            $baseline = self::boundaries(date('Y-m-d'));
            $pdo->prepare(
                'INSERT INTO financial_years(label, start_date, end_date, status, opened_at)
                 VALUES(?,?,?,?,NOW())'
            )->execute([$baseline['label'], $baseline['start_date'], $baseline['end_date'], 'active']);
            $this->setCurrentId($pdo, (int) $pdo->lastInsertId());
        }

        $settingStmt = $pdo->prepare(
            'SELECT CAST(setting_value AS UNSIGNED) FROM settings WHERE setting_key = ? LIMIT 1'
        );
        $settingStmt->execute([self::SETTING_KEY]);
        $currentId = (int) $settingStmt->fetchColumn();
        if ($currentId < 1) {
            $currentId = (int) $pdo->query(
                "SELECT id FROM financial_years WHERE status = 'active' ORDER BY start_date DESC LIMIT 1"
            )->fetchColumn();
        }
        if ($currentId > 0) {
            $this->setCurrentId($pdo, $currentId);
            $pdo->prepare("UPDATE financial_years SET status = CASE WHEN id = ? THEN 'active' ELSE 'closed' END")
                ->execute([$currentId]);
            $this->snapshotMissing($pdo, $currentId);
        }

        $ensured[$key] = true;
    }

    /** @return array<string,mixed> */
    public function current(PDO $pdo): array
    {
        $this->ensure($pdo);
        $stmt = $pdo->prepare(
            'SELECT fy.* FROM settings s
               JOIN financial_years fy ON fy.id = CAST(s.setting_value AS UNSIGNED)
              WHERE s.setting_key = ? LIMIT 1'
        );
        $stmt->execute([self::SETTING_KEY]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            $row = $pdo->query(
                "SELECT * FROM financial_years WHERE status = 'active' ORDER BY start_date DESC LIMIT 1"
            )->fetch();
        }
        if (!is_array($row)) {
            throw new RuntimeException('No financial year has been configured.');
        }
        return $row;
    }

    /** @return array<string,mixed> */
    public function find(PDO $pdo, int $id): array
    {
        $this->ensure($pdo);
        $stmt = $pdo->prepare('SELECT * FROM financial_years WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : [];
    }

    /** @return array<int,array<string,mixed>> */
    public function years(PDO $pdo): array
    {
        $this->ensure($pdo);
        $rows = $pdo->query('SELECT * FROM financial_years ORDER BY start_date DESC')->fetchAll();
        return is_array($rows) ? $rows : [];
    }

    /**
     * What will be carried into the next FY. Totals come from the live party and
     * account balances, which are the opening balances of the new FY.
     *
     * @param array<string,mixed>|null $current
     * @return array{current:array<string,mixed>,next:array<string,mixed>,rows:array<int,array<string,mixed>>}
     */
    public function preview(PDO $pdo, ?array $current = null): array
    {
        $this->ensure($pdo);
        $current = $current ?? $this->current($pdo);
        $rows = [];
        foreach (self::ENTITIES as $entity) {
            $stmt = $pdo->query(
                'SELECT COUNT(*) AS records, COALESCE(SUM(' . $entity['column'] . '),0) AS total FROM ' . $entity['table']
            );
            $totals = $stmt->fetch();
            $rows[] = [
                'type' => $entity['type'],
                'label' => $entity['label'],
                'count' => (int) ($totals['records'] ?? 0),
                'total' => round((float) ($totals['total'] ?? 0), 2),
            ];
        }

        return [
            'current' => $current,
            'next' => self::nextBoundaries($current),
            'rows' => $rows,
        ];
    }

    /**
     * Carry current closing balances into the target FY as opening balances.
     *
     * @param array{label:string,start_date:string,end_date:string} $target
     * @return array{ok:bool,already:bool,year:array<string,mixed>,message:string,counts?:array<string,int>}
     */
    public function rollover(PDO $pdo, ?int $userId, array $target): array
    {
        $this->ensure($pdo);
        $current = $this->current($pdo);
        $existingTarget = $this->findByStart($pdo, (string) ($target['start_date'] ?? ''));
        if (
            $existingTarget !== []
            && (string) $existingTarget['status'] === 'active'
            && (int) $existingTarget['id'] === (int) $current['id']
        ) {
            return [
                'ok' => true,
                'already' => true,
                'year' => $existingTarget,
                'message' => 'Financial year ' . (string) $existingTarget['label'] . ' is already active.',
            ];
        }

        $expected = self::nextBoundaries($current);
        if (
            ($target['start_date'] ?? '') !== $expected['start_date']
            || ($target['end_date'] ?? '') !== $expected['end_date']
            || ($target['label'] ?? '') !== $expected['label']
        ) {
            throw new RuntimeException('Only the next financial year can be started.');
        }

        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT * FROM financial_years WHERE id = ? FOR UPDATE');
            $lock->execute([(int) $current['id']]);
            $locked = $lock->fetch();
            if (!is_array($locked)) {
                throw new RuntimeException('The active financial year could not be locked.');
            }

            // Another request may have completed the rollover while we waited.
            $settingStmt = $pdo->prepare(
                'SELECT CAST(setting_value AS UNSIGNED) FROM settings WHERE setting_key = ? LIMIT 1'
            );
            $settingStmt->execute([self::SETTING_KEY]);
            $settingId = (int) $settingStmt->fetchColumn();
            if ($settingId !== (int) $locked['id']) {
                $pdo->commit();
                $active = $this->find($pdo, $settingId);
                return [
                    'ok' => true,
                    'already' => true,
                    'year' => $active,
                    'message' => 'Financial year ' . (string) ($active['label'] ?? '') . ' is already active.',
                ];
            }

            $targetRow = $this->findByStart($pdo, $expected['start_date']);
            if ($targetRow !== []) {
                $balanceStmt = $pdo->prepare('SELECT COUNT(*) FROM financial_year_balances WHERE financial_year_id = ?');
                $balanceStmt->execute([(int) $targetRow['id']]);
                if ((int) $balanceStmt->fetchColumn() > 0) {
                    $this->activate($pdo, (int) $targetRow['id']);
                    $pdo->commit();
                    return [
                        'ok' => true,
                        'already' => true,
                        'year' => $targetRow,
                        'message' => 'Financial year ' . (string) $targetRow['label'] . ' was already opened.',
                    ];
                }
            } else {
                $insert = $pdo->prepare(
                    'INSERT INTO financial_years(label, start_date, end_date, status, opened_by, opened_at)
                     VALUES(?,?,?,?,?,NOW())'
                );
                $insert->execute([
                    $expected['label'],
                    $expected['start_date'],
                    $expected['end_date'],
                    'closed',
                    $userId,
                ]);
                $targetRow = $this->findByStart($pdo, $expected['start_date']);
            }
            if ($targetRow === []) {
                throw new RuntimeException('The next financial year could not be created.');
            }

            // Ensure the source FY has a snapshot even on databases seeded by an
            // older build, then carry each live closing balance forward.
            $this->snapshotMissing($pdo, (int) $locked['id']);
            $counts = [];
            foreach (self::ENTITIES as $entity) {
                $count = 0;
                $select = $pdo->query(
                    'SELECT id, opening_balance, ' . $entity['column'] . ' AS closing_balance FROM ' . $entity['table']
                );
                while ($row = $select->fetch()) {
                    $entityId = (int) $row['id'];
                    $closing = round((float) $row['closing_balance'], 2);

                    $sourceStmt = $pdo->prepare(
                        'INSERT INTO financial_year_balances(
                             financial_year_id, entity_type, entity_id, opening_balance, closing_balance
                         ) VALUES(?,?,?,?,?)
                         ON DUPLICATE KEY UPDATE closing_balance = VALUES(closing_balance)'
                    );
                    $sourceStmt->execute([
                        (int) $locked['id'],
                        $entity['type'],
                        $entityId,
                        round((float) $row['opening_balance'], 2),
                        $closing,
                    ]);

                    $sourceId = (int) $pdo->query(
                        'SELECT id FROM financial_year_balances
                          WHERE financial_year_id = ' . (int) $locked['id'] . '
                            AND entity_type = ' . $pdo->quote($entity['type']) . '
                            AND entity_id = ' . $entityId . ' LIMIT 1'
                    )->fetchColumn();

                    $targetStmt = $pdo->prepare(
                        'INSERT INTO financial_year_balances(
                             financial_year_id, entity_type, entity_id, opening_balance, closing_balance, carried_from_id
                         ) VALUES(?,?,?,?,?,?)
                         ON DUPLICATE KEY UPDATE
                             opening_balance = VALUES(opening_balance),
                             closing_balance = VALUES(closing_balance),
                             carried_from_id = VALUES(carried_from_id)'
                    );
                    $targetStmt->execute([
                        (int) $targetRow['id'],
                        $entity['type'],
                        $entityId,
                        $closing,
                        $closing,
                        $sourceId > 0 ? $sourceId : null,
                    ]);

                    $update = $pdo->prepare(
                        'UPDATE ' . $entity['table'] . ' SET opening_balance = ? WHERE id = ?'
                    );
                    $update->execute([$closing, $entityId]);
                    $count++;
                }
                $counts[$entity['type']] = $count;
            }

            $this->activate($pdo, (int) $targetRow['id']);
            AuditLog::log(
                $pdo,
                $userId,
                'financial_year.changed',
                'settings',
                (string) $targetRow['label'],
                sprintf(
                    'Carried balances from %s to %s: %d customers, %d suppliers, %d cash, %d bank and %d ledger accounts.',
                    (string) $locked['label'],
                    (string) $targetRow['label'],
                    $counts['customer'] ?? 0,
                    $counts['supplier'] ?? 0,
                    $counts['cash_account'] ?? 0,
                    $counts['bank_account'] ?? 0,
                    $counts['chart_of_account'] ?? 0
                ),
                null
            );
            $pdo->commit();

            return [
                'ok' => true,
                'already' => false,
                'year' => $targetRow,
                'message' => 'Financial year ' . (string) $targetRow['label'] . ' started. Closing balances were carried forward as opening balances.',
                'counts' => $counts,
            ];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Opening-balance rows for a ledger view. Entity ID 0 returns every party.
     *
     * @return array<int,array<string,mixed>>
     */
    public function openingRows(PDO $pdo, string $type, ?int $financialYearId = null, int $entityId = 0): array
    {
        $this->ensure($pdo);
        $partyTables = [];
        foreach (self::ENTITIES as $entity) {
            $partyTables[$entity['type']] = $entity['party'];
        }
        if (!isset($partyTables[$type])) {
            return [];
        }
        $fyId = $financialYearId ?? (int) $this->current($pdo)['id'];

        $sql = 'SELECT fyb.*, fy.start_date, fy.end_date, fy.label,
                       COALESCE(p.name, CONCAT(?, \' #\', fyb.entity_id)) AS party_name
                  FROM financial_year_balances fyb
                  JOIN financial_years fy ON fy.id = fyb.financial_year_id
                  LEFT JOIN ' . $partyTables[$type] . ' p ON p.id = fyb.entity_id
                 WHERE fyb.financial_year_id = ? AND fyb.entity_type = ?
                   AND ABS(fyb.opening_balance) >= 0.005';
        $params = [$type, $fyId, $type];
        if ($entityId > 0) {
            $sql .= ' AND fyb.entity_id = ?';
            $params[] = $entityId;
        }
        $sql .= ' ORDER BY party_name, fyb.entity_id';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        return is_array($rows) ? $rows : [];
    }

    public function openingBalance(PDO $pdo, string $type, int $entityId, ?int $financialYearId = null): float
    {
        $this->ensure($pdo);
        $fyId = $financialYearId ?? (int) $this->current($pdo)['id'];
        $stmt = $pdo->prepare(
            'SELECT opening_balance FROM financial_year_balances
              WHERE financial_year_id = ? AND entity_type = ? AND entity_id = ? LIMIT 1'
        );
        $stmt->execute([$fyId, $type, $entityId]);
        return round((float) $stmt->fetchColumn(), 2);
    }

    /** @return array<string,mixed> */
    private function findByStart(PDO $pdo, string $startDate): array
    {
        $stmt = $pdo->prepare('SELECT * FROM financial_years WHERE start_date = ? LIMIT 1');
        $stmt->execute([$startDate]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : [];
    }

    private function setCurrentId(PDO $pdo, int $id): void
    {
        $pdo->prepare(
            'INSERT INTO settings(setting_key, setting_value, group_name, description)
             VALUES(?, ?, \'accounting\', \'Active financial year\')
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), group_name = VALUES(group_name)'
        )->execute([self::SETTING_KEY, (string) $id]);
    }

    private function activate(PDO $pdo, int $id): void
    {
        $pdo->prepare("UPDATE financial_years SET status = 'closed' WHERE id <> ?")->execute([$id]);
        $pdo->prepare("UPDATE financial_years SET status = 'active' WHERE id = ?")->execute([$id]);
        $this->setCurrentId($pdo, $id);
    }

    /** Seed missing FY balance snapshots from the live party/account balances. */
    private function snapshotMissing(PDO $pdo, int $financialYearId): void
    {
        foreach (self::ENTITIES as $entity) {
            $select = $pdo->query(
                'SELECT id, opening_balance, ' . $entity['column'] . ' AS closing_balance FROM ' . $entity['table']
            );
            $insert = $pdo->prepare(
                'INSERT INTO financial_year_balances(
                     financial_year_id, entity_type, entity_id, opening_balance, closing_balance
                 ) VALUES(?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE closing_balance = VALUES(closing_balance)'
            );
            while ($row = $select->fetch()) {
                $insert->execute([
                    $financialYearId,
                    $entity['type'],
                    (int) $row['id'],
                    round((float) $row['opening_balance'], 2),
                    round((float) $row['closing_balance'], 2),
                ]);
            }
        }
    }
}
