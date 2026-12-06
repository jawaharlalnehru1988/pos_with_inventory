<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;

final class CustomerPayment
{
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT ct.*, c.name AS customer_name, ca.name AS account_name
             FROM cash_transactions ct
             LEFT JOIN customers c ON c.id = CAST(ct.reference_id AS UNSIGNED)
             LEFT JOIN cash_accounts ca ON ca.id = ct.account_id
             WHERE ct.reference_type = "customer_payment"
             ORDER BY ct.transaction_date DESC, ct.id DESC'
        )->fetchAll();
    }

    public static function create(PDO $pdo, array $data, ?int $userId): int
    {
        $customerId = (int) ($data['customer_id'] ?? 0);
        $amount = round((float) ($data['amount'] ?? 0), 2);
        $accountId = (int) ($data['account_id'] ?? 0);
        if ($customerId < 1) { throw new RuntimeException('Select a customer.'); }
        if ($amount <= 0) { throw new RuntimeException('Amount must be greater than zero.'); }
        if ($accountId < 1) { throw new RuntimeException('Select a cash/bank account.'); }
        $pdo->beginTransaction();
        try {
            $customerStmt = $pdo->prepare('SELECT balance, name FROM customers WHERE id = ? FOR UPDATE');
            $customerStmt->execute([$customerId]);
            $customer = $customerStmt->fetch();
            if (!$customer) { throw new RuntimeException('Customer not found.'); }
            $newBalance = round(max(0.0, (float) $customer['balance'] - $amount), 2);
            $pdo->prepare('UPDATE customers SET balance = ? WHERE id = ?')->execute([$newBalance, $customerId]);
            CashAccount::adjust($pdo, $accountId, 'in', $amount, 'customer_payment', (string) $customerId,
                'Customer payment: ' . $customer['name'], $userId, (string) $data['payment_date'] . ' ' . date('H:i:s'));
            $id = (int) $pdo->lastInsertId();
            $pdo->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }
}
