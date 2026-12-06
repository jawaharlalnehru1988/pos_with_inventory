<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\BranchContext;
use PDO;

final class Branch
{
    /**
     * Branch cards for the hub, or the single allowed card for a branch login.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function overview(PDO $pdo, ?int $locationId = null): array
    {
        $sql = 'SELECT l.id, l.name, l.code, l.type, l.status,
                       (SELECT COUNT(*) FROM users u WHERE u.location_id = l.id AND u.status = 1) AS active_users,
                       (SELECT COALESCE(SUM(sb.quantity * sb.purchase_price), 0)
                          FROM stock_batches sb
                         WHERE sb.location = l.name AND sb.quantity > 0 AND sb.status <> \'damaged\') AS stock_value,
                       (SELECT COUNT(*) FROM stock_batches sb
                         WHERE sb.location = l.name AND sb.quantity > 0 AND sb.status <> \'damaged\') AS active_batches,
                       (SELECT COALESCE(SUM(s.total), 0) FROM sales s
                         WHERE s.location = l.name AND s.deleted_at IS NULL AND s.status = \'completed\') AS sales_total,
                       (SELECT COALESCE(SUM(s.balance), 0) FROM sales s
                         WHERE s.location = l.name AND s.deleted_at IS NULL
                           AND s.status = \'completed\' AND s.balance > 0) AS receivable,
                       (SELECT COALESCE(SUM(p.balance), 0) FROM purchases p
                         WHERE p.location = l.name AND p.deleted_at IS NULL
                           AND p.status = \'received\' AND p.balance > 0) AS payable
                  FROM locations l
                 WHERE l.type = \'branch\' AND l.status = 1';
        $params = [];
        if ($locationId !== null && $locationId > 0) {
            $sql .= ' AND l.id = ?';
            $params[] = $locationId;
        }
        $sql .= ' ORDER BY l.name';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array<string,mixed> */
    public static function summary(PDO $pdo, ?array $location): array
    {
        $name = $location ? (string) $location['name'] : null;
        $where = $name !== null ? ' WHERE location = ' . $pdo->quote($name) : '';
        $salesWhere = $name !== null ? ' AND location = ' . $pdo->quote($name) : '';
        return [
            'stock_batches' => (int) $pdo->query(
                'SELECT COUNT(*) FROM stock_batches WHERE quantity > 0 AND status <> \'damaged\''
                . ($name !== null ? ' AND location = ' . $pdo->quote($name) : '')
            )->fetchColumn(),
            'stock_value' => (float) $pdo->query(
                'SELECT COALESCE(SUM(quantity * purchase_price), 0) FROM stock_batches
                 WHERE quantity > 0 AND status <> \'damaged\''
                . ($name !== null ? ' AND location = ' . $pdo->quote($name) : '')
            )->fetchColumn(),
            'sales_total' => (float) $pdo->query(
                'SELECT COALESCE(SUM(total), 0) FROM sales
                 WHERE deleted_at IS NULL AND status = \'completed\'' . $salesWhere
            )->fetchColumn(),
            'purchase_total' => (float) $pdo->query(
                'SELECT COALESCE(SUM(total), 0) FROM purchases
                 WHERE deleted_at IS NULL AND status = \'received\'' . $salesWhere
            )->fetchColumn(),
            'receivable' => (float) $pdo->query(
                'SELECT COALESCE(SUM(balance), 0) FROM sales
                 WHERE deleted_at IS NULL AND status = \'completed\' AND balance > 0' . $salesWhere
            )->fetchColumn(),
            'payable' => (float) $pdo->query(
                'SELECT COALESCE(SUM(balance), 0) FROM purchases
                 WHERE deleted_at IS NULL AND status = \'received\' AND balance > 0' . $salesWhere
            )->fetchColumn(),
            'where_note' => $where === '' ? 'All locations' : (string) $location['name'],
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public static function stock(PDO $pdo, ?array $location): array
    {
        $sql = 'SELECT sb.id, sb.batch_no, sb.location, sb.quantity, sb.purchase_price,
                       sb.expiry_date, sb.received_date, sb.status,
                       p.name AS product_name, p.sku,
                       u.name AS unit_name, u.symbol AS unit_symbol
                  FROM stock_batches sb
                  JOIN products p ON p.id = sb.product_id
                  LEFT JOIN units u ON u.id = p.base_unit_id
                 WHERE 1=1';
        $params = [];
        if ($location !== null) {
            $sql .= ' AND sb.location = ?';
            $params[] = (string) $location['name'];
        }
        $sql .= ' ORDER BY p.name, sb.expiry_date, sb.id';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function accounts(PDO $pdo, ?array $location): array
    {
        $name = $location ? (string) $location['name'] : null;
        $rows = [];
        $cashSql = 'SELECT id, name AS account_name, account_type, bank_name, branch,
                           opening_balance, current_balance, \'cash\' AS source
                      FROM cash_accounts WHERE is_active = 1';
        $bankSql = 'SELECT id, account_name, bank_name, branch,
                           opening_balance, current_balance, \'bank\' AS source
                      FROM bank_accounts WHERE is_active = 1';
        if ($name !== null) {
            $cashSql .= ' AND branch = ' . $pdo->quote($name);
            $bankSql .= ' AND branch = ' . $pdo->quote($name);
        }
        foreach ([$cashSql, $bankSql] as $sql) {
            foreach ($pdo->query($sql)->fetchAll() as $row) {
                $rows[] = $row;
            }
        }
        return $rows;
    }

    /** @return array<int,array<string,mixed>> */
    public static function transactions(PDO $pdo, ?array $location, int $limit = 40): array
    {
        $loc = $location ? ' AND location = ' . $pdo->quote((string) $location['name']) : '';
        $sql = "
            SELECT 'Sale' AS type, invoice_no AS number, sale_date AS txn_date, total AS amount,
                   customer_name AS party, status
              FROM sales WHERE deleted_at IS NULL $loc
            UNION ALL
            SELECT 'Purchase', p.purchase_no, p.purchase_date, p.total,
                   COALESCE(s.name, 'Walk-in Supplier'), p.status
              FROM purchases p
              LEFT JOIN suppliers s ON s.id = p.supplier_id
             WHERE p.deleted_at IS NULL $loc
            UNION ALL
            SELECT 'Expense', expense_no, expense_date, (amount + gst_amount), description, status
              FROM expenses WHERE 1=1 $loc
            UNION ALL
            SELECT 'Income', income_no, income_date, amount, source, status
              FROM income WHERE 1=1 $loc
            ORDER BY txn_date DESC, number DESC
            LIMIT " . max(1, min(200, $limit));
        return $pdo->query($sql)->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function transfers(PDO $pdo, ?int $locationId = null): array
    {
        $sql = 'SELECT bt.*, lf.name AS from_location, lt.name AS to_location,
                       lf.type AS from_type, lt.type AS to_type,
                       u.name AS created_by_name, ru.name AS received_by_name
                  FROM branch_transfers bt
                  JOIN locations lf ON lf.id = bt.from_location_id
                  JOIN locations lt ON lt.id = bt.to_location_id
                  LEFT JOIN users u ON u.id = bt.created_by
                  LEFT JOIN users ru ON ru.id = bt.received_by
                 WHERE 1=1';
        $params = [];
        if ($locationId !== null && $locationId > 0) {
            $sql .= ' AND (bt.from_location_id = ? OR bt.to_location_id = ?)';
            $params[] = $locationId;
            $params[] = $locationId;
        }
        $sql .= ' ORDER BY bt.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function transfer(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT bt.*, lf.name AS from_location, lt.name AS to_location,
                    lf.type AS from_type, lt.type AS to_type,
                    st.transfer_no AS dispatch_no,
                    u.name AS created_by_name, ru.name AS received_by_name
               FROM branch_transfers bt
               JOIN locations lf ON lf.id = bt.from_location_id
               JOIN locations lt ON lt.id = bt.to_location_id
               LEFT JOIN stock_transfers st ON st.id = bt.dispatch_stock_transfer_id
               LEFT JOIN users u ON u.id = bt.created_by
               LEFT JOIN users ru ON ru.id = bt.received_by
              WHERE bt.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<int,array<string,mixed>> */
    public static function transferItems(PDO $pdo, int $stockTransferId): array
    {
        $stmt = $pdo->prepare(
            'SELECT sti.*, p.name AS product_name, p.sku,
                    u.name AS unit_name, u.symbol AS unit_symbol
               FROM stock_transfer_items sti
               JOIN products p ON p.id = sti.product_id
               LEFT JOIN units u ON u.id = sti.unit_id
              WHERE sti.transfer_id = ? AND sti.cancelled_at IS NULL
              ORDER BY p.name, sti.id'
        );
        $stmt->execute([$stockTransferId]);
        return $stmt->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public static function supportSessions(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT s.*, l.name AS location, u.name AS hub_user_name
               FROM branch_support_sessions s
               JOIN locations l ON l.id = s.location_id
               JOIN users u ON u.id = s.hub_user_id
              ORDER BY s.id DESC LIMIT 100'
        )->fetchAll();
    }

    public static function activeSupportForLocation(PDO $pdo, int $locationId): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT s.*, l.name AS location, u.name AS hub_user_name
               FROM branch_support_sessions s
               JOIN locations l ON l.id = s.location_id
               JOIN users u ON u.id = s.hub_user_id
              WHERE s.location_id = ? AND s.ended_at IS NULL
              ORDER BY s.id DESC LIMIT 1'
        );
        $stmt->execute([$locationId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function nextTransferNo(PDO $pdo): string
    {
        $prefix = 'BTR';
        $stmt = $pdo->query('SELECT COUNT(*) FROM branch_transfers');
        $sequence = (int) $stmt->fetchColumn() + 1;
        return $prefix . date('Ymd') . str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
