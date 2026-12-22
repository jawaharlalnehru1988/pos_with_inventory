<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Customer
{
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT c.*,
                    (SELECT COUNT(*) FROM customer_prices cp WHERE cp.customer_id = c.id) AS price_count
             FROM customers c
             ORDER BY c.name'
        )->fetchAll();
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM customers WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<int,array<string,mixed>> */
    public static function search(PDO $pdo, string $term): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }
        $like = '%' . $term . '%';
        $stmt = $pdo->prepare(
            'SELECT id, name, phone, state_code, reward_points
             FROM customers
             WHERE status = 1 AND (name LIKE ? OR phone LIKE ?)
             ORDER BY (phone = ?) DESC, (name = ?) DESC, name
             LIMIT 20'
        );
        $stmt->execute([$like, $like, $term, $term]);
        return $stmt->fetchAll();
    }

    public static function findByPhone(PDO $pdo, string $phone): ?array
    {
        $phone = trim($phone);
        if ($phone === '') {
            return null;
        }
        $stmt = $pdo->prepare(
            'SELECT * FROM customers WHERE status = 1 AND phone = ? ORDER BY id LIMIT 1'
        );
        $stmt->execute([$phone]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findByName(PDO $pdo, string $name): ?array
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }
        $stmt = $pdo->prepare(
            'SELECT * FROM customers WHERE status = 1 AND LOWER(name) = LOWER(?) ORDER BY id LIMIT 1'
        );
        $stmt->execute([$name]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Find an existing customer by selected id, phone or name; otherwise create a
     * lightweight customer from POS. Blank names always resolve to Cash Sales.
     *
     * @return array{id:int,name:string,phone:string,state_code:string,reward_points:int}
     */
    public static function resolveForPos(
        PDO $pdo,
        string $name,
        string $phone,
        string $saleType,
        ?int $userId,
        int $customerId = 0
    ): array {
        $name = trim($name);
        $phone = trim($phone);
        $cashSale = strcasecmp($name, 'Cash Sales') === 0;
        $row = null;

        if ($customerId > 0) {
            $selected = self::find($pdo, $customerId);
            if ($selected !== null && (int) ($selected['status'] ?? 0) === 1) {
                $row = $selected;
            }
        }
        if ($row === null && $phone !== '') {
            $row = self::findByPhone($pdo, $phone);
        }
        if ($row === null && $name !== '' && !$cashSale) {
            $row = self::findByName($pdo, $name);
        }

        if ($row === null) {
            if ($name === '' || $cashSale) {
                return [
                    'id' => 0,
                    'name' => 'Cash Sales',
                    'phone' => $phone,
                    'state_code' => '',
                    'reward_points' => 0,
                ];
            }
            $id = self::createFromPos(
                $pdo,
                $name,
                $phone,
                $saleType === 'wholesale' ? 'wholesale' : 'retail',
                $userId
            );
            $row = self::find($pdo, $id) ?? [];
        }

        $resolvedName = (string) ($row['name'] ?? $name);
        if ($resolvedName === '') {
            $resolvedName = $name !== '' ? $name : 'Customer ' . $phone;
        }

        return [
            'id' => (int) ($row['id'] ?? 0),
            'name' => $resolvedName,
            'phone' => $phone !== '' ? $phone : (string) ($row['phone'] ?? ''),
            'state_code' => (string) ($row['state_code'] ?? ''),
            'reward_points' => (int) ($row['reward_points'] ?? 0),
        ];
    }

    public static function createFromPos(PDO $pdo, string $name, string $phone, string $customerType, ?int $userId): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO customers(name, phone, whatsapp_opt_in, customer_type, status, created_by, created_at)
             VALUES (?,?,1,?,1,?,NOW())'
        );
        $stmt->execute([trim($name), self::nullable($phone), $customerType, $userId]);
        return (int) $pdo->lastInsertId();
    }

    public static function create(PDO $pdo, array $data): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO customers(
                name, phone, whatsapp_opt_in, email, address, gstin, state, state_code,
                customer_type, credit_limit, opening_balance, balance,
                status, created_by, created_at
             ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())'
        );
        $opening = (float) ($data['opening_balance'] ?? 0);
        $stmt->execute([
            $data['name'],
            self::nullable($data['phone'] ?? ''),
            (int) ($data['whatsapp_opt_in'] ?? 1),
            self::nullable($data['email'] ?? ''),
            self::nullable($data['address'] ?? ''),
            self::nullable(strtoupper((string) ($data['gstin'] ?? ''))),
            self::nullable($data['state'] ?? ''),
            self::nullable(strtoupper((string) ($data['state_code'] ?? ''))),
            $data['customer_type'],
            (float) ($data['credit_limit'] ?? 0),
            $opening,
            $opening,
            (int) ($data['status'] ?? 1),
            $data['created_by'] ?? null,
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function update(PDO $pdo, int $id, array $data, float $balanceDelta = 0): void
    {
        $stmt = $pdo->prepare(
            'UPDATE customers SET
                name=?, phone=?, whatsapp_opt_in=?, email=?, address=?, gstin=?, state=?, state_code=?,
                customer_type=?, credit_limit=?, opening_balance=?, balance = balance + ?, status=?
             WHERE id=?'
        );
        $stmt->execute([
            $data['name'],
            self::nullable($data['phone'] ?? ''),
            (int) ($data['whatsapp_opt_in'] ?? 1),
            self::nullable($data['email'] ?? ''),
            self::nullable($data['address'] ?? ''),
            self::nullable(strtoupper((string) ($data['gstin'] ?? ''))),
            self::nullable($data['state'] ?? ''),
            self::nullable(strtoupper((string) ($data['state_code'] ?? ''))),
            $data['customer_type'],
            (float) ($data['credit_limit'] ?? 0),
            (float) ($data['opening_balance'] ?? 0),
            $balanceDelta,
            (int) ($data['status'] ?? 1),
            $id,
        ]);
    }

    public static function prices(PDO $pdo, int $customerId): array
    {
        $stmt = $pdo->prepare(
            'SELECT cp.*, p.name AS product_name, p.sku, u.symbol AS unit_symbol
             FROM customer_prices cp
             JOIN products p ON p.id = cp.product_id
             LEFT JOIN units u ON u.id = p.base_unit_id
             WHERE cp.customer_id = ?
             ORDER BY p.name, cp.effective_from DESC, cp.min_qty'
        );
        $stmt->execute([$customerId]);
        return $stmt->fetchAll();
    }

    public static function syncPrices(PDO $pdo, int $customerId, array $rows): void
    {
        $pdo->prepare('DELETE FROM customer_prices WHERE customer_id = ?')->execute([$customerId]);
        $stmt = $pdo->prepare(
            'INSERT INTO customer_prices(
                customer_id, product_id, min_qty, price, effective_from, effective_to, status, created_at
             ) VALUES (?,?,?,?,?,?,?,NOW())'
        );
        foreach ($rows as $row) {
            $stmt->execute([
                $customerId,
                (int) $row['product_id'],
                (float) $row['min_qty'],
                (float) $row['price'],
                $row['effective_from'],
                self::nullable($row['effective_to'] ?? ''),
                (int) ($row['status'] ?? 1),
            ]);
        }
    }

    public static function archive(PDO $pdo, int $id): void
    {
        $pdo->prepare('UPDATE customers SET status = 0 WHERE id = ?')->execute([$id]);
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
