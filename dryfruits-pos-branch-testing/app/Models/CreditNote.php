<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;
use Throwable;

final class CreditNote
{
    /** @return array<int,array<string,mixed>> */
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT cn.*, c.name AS customer_name, s.invoice_no
             FROM credit_notes cn
             LEFT JOIN customers c ON c.id = cn.customer_id
             LEFT JOIN sales s ON s.id = cn.sale_id AND s.deleted_at IS NULL
             ORDER BY cn.note_date DESC, cn.id DESC'
        )->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT cn.*, c.name AS customer_name, s.invoice_no
             FROM credit_notes cn
             LEFT JOIN customers c ON c.id = cn.customer_id
             LEFT JOIN sales s ON s.id = cn.sale_id AND s.deleted_at IS NULL
             WHERE cn.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @return array<int,array<string,mixed>> */
    public static function items(PDO $pdo, int $noteId): array
    {
        $stmt = $pdo->prepare(
            'SELECT ci.*, p.name AS product_name
             FROM credit_note_items ci
             LEFT JOIN products p ON p.id = ci.product_id
             WHERE ci.credit_note_id = ? ORDER BY ci.id'
        );
        $stmt->execute([$noteId]);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string,mixed> $values
     * @return int note id
     */
    public static function create(PDO $pdo, array $values, ?int $userId): int
    {
        $pdo->beginTransaction();
        try {
            $number = Sale::nextNumber($pdo, 'credit_note', 'credit_note_prefix', 'CN');
            $items = [];
            $itemTotal = 0.0;
            foreach ($values['items'] ?? [] as $item) {
                $description = trim((string) ($item['description'] ?? ''));
                $amount = round(max(0.0, (float) ($item['amount'] ?? 0)), 2);
                if ($description === '' || $amount <= 0) {
                    continue;
                }
                $quantity = round(max(0.0, (float) ($item['quantity'] ?? 0)), 4);
                $items[] = [
                    'product_id' => (int) ($item['product_id'] ?? 0) > 0 ? (int) $item['product_id'] : null,
                    'description' => $description,
                    'quantity' => $quantity,
                    'amount' => $amount,
                ];
                $itemTotal += $amount;
            }
            $amount = $items !== [] ? round($itemTotal, 2) : round(max(0.0, (float) ($values['amount'] ?? 0)), 2);
            if ($amount <= 0) {
                throw new RuntimeException('Enter a credit note amount greater than zero.');
            }
            $status = in_array($values['status'] ?? 'draft', ['draft', 'issued'], true)
                ? (string) $values['status']
                : 'draft';
            $customerId = (int) ($values['customer_id'] ?? 0);
            if ($customerId < 1) {
                throw new RuntimeException('Select a customer for the credit note.');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO credit_notes(
                    note_no, customer_id, sale_id, note_date, amount,
                    reason, status, created_by, created_at
                 ) VALUES (?,?,?,?,?,?,?,?,NOW())'
            );
            $stmt->execute([
                $number,
                $customerId,
                (int) ($values['sale_id'] ?? 0) > 0 ? (int) $values['sale_id'] : null,
                (string) $values['note_date'],
                $amount,
                self::nullable((string) ($values['reason'] ?? '')),
                $status,
                $userId,
            ]);
            $noteId = (int) $pdo->lastInsertId();

            if ($items !== []) {
                $itemStmt = $pdo->prepare(
                    'INSERT INTO credit_note_items(
                        credit_note_id, product_id, description, quantity, amount
                     ) VALUES (?,?,?,?,?)'
                );
                foreach ($items as $item) {
                    $itemStmt->execute([
                        $noteId,
                        $item['product_id'],
                        $item['description'],
                        $item['quantity'],
                        $item['amount'],
                    ]);
                }
            }

            if ($status === 'issued') {
                $pdo->prepare('UPDATE customers SET balance = GREATEST(0, balance - ?) WHERE id = ?')
                    ->execute([$amount, $customerId]);
            }

            $pdo->commit();
            return $noteId;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function setStatus(PDO $pdo, int $noteId, string $status): void
    {
        if (!in_array($status, ['draft', 'issued', 'cancelled'], true)) {
            throw new RuntimeException('Invalid credit note status.');
        }
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM credit_notes WHERE id = ? FOR UPDATE');
            $stmt->execute([$noteId]);
            $note = $stmt->fetch();
            if (!$note) {
                throw new RuntimeException('Credit note not found.');
            }
            $current = (string) $note['status'];
            if ($current === $status) {
                $pdo->commit();
                return;
            }
            if ($current === 'cancelled') {
                throw new RuntimeException('A cancelled credit note cannot be changed.');
            }

            $amount = (float) $note['amount'];
            $customerId = (int) ($note['customer_id'] ?? 0);
            if ($current !== 'issued' && $status === 'issued' && $customerId > 0) {
                $pdo->prepare('UPDATE customers SET balance = GREATEST(0, balance - ?) WHERE id = ?')
                    ->execute([$amount, $customerId]);
            } elseif ($current === 'issued' && in_array($status, ['cancelled', 'draft'], true) && $customerId > 0) {
                $pdo->prepare('UPDATE customers SET balance = balance + ? WHERE id = ?')
                    ->execute([$amount, $customerId]);
            }

            $pdo->prepare('UPDATE credit_notes SET status = ? WHERE id = ?')
                ->execute([$status, $noteId]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
