<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;

final class Quotation
{
    /** @return array<int,array<string,mixed>> */
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT q.*, c.name AS customer_name, s.invoice_no AS sale_invoice_no
             FROM quotations q
             LEFT JOIN customers c ON c.id = q.customer_id
             LEFT JOIN sales s ON s.id = q.sale_id AND s.deleted_at IS NULL
             ORDER BY q.quotation_date DESC, q.id DESC LIMIT 500'
        )->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT q.*, c.name AS customer_name, c.state_code AS customer_state_code,
                    s.invoice_no AS sale_invoice_no
             FROM quotations q
             LEFT JOIN customers c ON c.id = q.customer_id
             LEFT JOIN sales s ON s.id = q.sale_id AND s.deleted_at IS NULL
             WHERE q.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<int,array<string,mixed>> */
    public static function items(PDO $pdo, int $quotationId): array
    {
        $stmt = $pdo->prepare('SELECT * FROM quotation_items WHERE quotation_id = ? ORDER BY id');
        $stmt->execute([$quotationId]);
        return $stmt->fetchAll();
    }

    /** @param array<string,mixed> $values @return int */
    public static function create(PDO $pdo, array $values, ?int $userId): int
    {
        $pdo->beginTransaction();
        try {
            $number = Sale::nextNumber($pdo, 'quotation', 'quotation_prefix', 'QUT');
            $customerId = (int) ($values['customer_id'] ?? 0);
            $customerState = '';
            if ($customerId > 0) {
                $stmt = $pdo->prepare('SELECT state_code FROM customers WHERE id = ? AND status = 1');
                $stmt->execute([$customerId]);
                $customerState = strtoupper(trim((string) $stmt->fetchColumn()));
            }
            $shopState = strtoupper(trim(settings_get($pdo, 'shop_state_code', 'KA')));
            $gstMode = $customerState !== '' && $shopState !== '' && $customerState !== $shopState ? 'inter' : 'intra';
            $inclusive = settings_get($pdo, 'gst_inclusive_pricing', '0') === '1';

            $lines = [];
            foreach ($values['items'] as $item) {
                $productId = (int) $item['product_id'];
                $stmt = $pdo->prepare(
                    'SELECT p.*, u.name AS unit_name,
                            (SELECT tr.gst_percent FROM tax_rates tr
                              WHERE tr.hsn_code = p.hsn_code AND tr.status = 1
                              ORDER BY tr.effective_from DESC, tr.id DESC LIMIT 1) AS rate_gst
                     FROM products p JOIN units u ON u.id = p.base_unit_id
                     WHERE p.id = ? AND p.status = 1'
                );
                $stmt->execute([$productId]);
                $product = $stmt->fetch();
                if (!$product) {
                    throw new RuntimeException('One of the selected products is unavailable.');
                }
                $quantity = (float) $item['quantity'];
                $unitPrice = (float) $item['unit_price'];
                $discountPercent = max(0.0, min(100.0, (float) ($item['discount_percent'] ?? 0)));
                $gross = round($unitPrice * $quantity, 2);
                $discount = round($gross * $discountPercent / 100, 2);
                $rate = (float) ($product['rate_gst'] ?? 0);
                if ($rate <= 0) {
                    $rate = (float) ($product['gst_percent'] ?? 0);
                }
                $lines[] = [
                    'product_id' => $productId,
                    'product_name' => (string) $product['name'],
                    'hsn_code' => $product['hsn_code'] ?? null,
                    'unit_name' => (string) $product['unit_name'],
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'discount_percent' => $discountPercent,
                    'gross' => $gross,
                    'discount_amount' => $discount,
                    'taxable_base' => max(0.0, round($gross - $discount, 2)),
                    'gst_percent' => $rate,
                    'gst_mode' => $gstMode,
                    'inclusive' => $inclusive,
                ];
            }

            $totals = Sale::calculateTotals($pdo, $lines, (float) ($values['bill_discount'] ?? 0));
            $stmt = $pdo->prepare(
                'INSERT INTO quotations(
                    quotation_no, quotation_date, expiry_date, customer_id, status, subtotal,
                    discount_amount, taxable_amount, cgst_amount, sgst_amount, igst_amount,
                    total, notes, created_by, created_at
                 ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())'
            );
            $stmt->execute([
                $number,
                (string) $values['quotation_date'],
                (string) ($values['expiry_date'] ?? '') !== '' ? (string) $values['expiry_date'] : null,
                $customerId > 0 ? $customerId : null,
                'draft',
                $totals['subtotal'],
                $totals['discount_amount'],
                $totals['taxable_amount'],
                $totals['cgst_amount'],
                $totals['sgst_amount'],
                $totals['igst_amount'],
                $totals['total'],
                trim((string) ($values['notes'] ?? '')) !== '' ? trim((string) $values['notes']) : null,
                $userId,
            ]);
            $quotationId = (int) $pdo->lastInsertId();

            foreach ($totals['lines'] as $line) {
                $tax = (float) $line['cgst_amount'] + (float) $line['sgst_amount'] + (float) $line['igst_amount'];
                $stmt = $pdo->prepare(
                    'INSERT INTO quotation_items(
                        quotation_id, product_id, product_name, hsn_code, quantity, unit_name,
                        unit_price, discount_percent, discount_amount, taxable_value, tax_amount, total
                     ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
                );
                $stmt->execute([
                    $quotationId,
                    $line['product_id'],
                    $line['product_name'],
                    $line['hsn_code'],
                    $line['quantity'],
                    $line['unit_name'],
                    $line['unit_price'],
                    $line['discount_percent'],
                    $line['discount_amount'],
                    $line['taxable_value'],
                    $tax,
                    $line['total'],
                ]);
            }

            $pdo->commit();
            return $quotationId;
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** @param array<string,mixed> $values */
    public static function update(PDO $pdo, int $id, array $values, ?int $userId): void
    {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM quotations WHERE id = ? AND status IN (\'draft\',\'sent\') FOR UPDATE');
            $stmt->execute([$id]);
            if (!$stmt->fetch()) {
                throw new RuntimeException('This quotation can no longer be edited.');
            }

            $customerId = (int) ($values['customer_id'] ?? 0);
            $customerState = '';
            if ($customerId > 0) {
                $stmt = $pdo->prepare('SELECT state_code FROM customers WHERE id = ? AND status = 1');
                $stmt->execute([$customerId]);
                $customerState = strtoupper(trim((string) $stmt->fetchColumn()));
            }
            $shopState = strtoupper(trim(settings_get($pdo, 'shop_state_code', 'KA')));
            $gstMode = $customerState !== '' && $shopState !== '' && $customerState !== $shopState ? 'inter' : 'intra';
            $inclusive = settings_get($pdo, 'gst_inclusive_pricing', '0') === '1';

            $lines = [];
            foreach ($values['items'] as $item) {
                $productId = (int) $item['product_id'];
                $stmt = $pdo->prepare(
                    'SELECT p.*, u.name AS unit_name,
                            (SELECT tr.gst_percent FROM tax_rates tr
                              WHERE tr.hsn_code = p.hsn_code AND tr.status = 1
                              ORDER BY tr.effective_from DESC, tr.id DESC LIMIT 1) AS rate_gst
                     FROM products p JOIN units u ON u.id = p.base_unit_id
                     WHERE p.id = ? AND p.status = 1'
                );
                $stmt->execute([$productId]);
                $product = $stmt->fetch();
                if (!$product) {
                    throw new RuntimeException('One of the selected products is unavailable.');
                }
                $quantity = (float) $item['quantity'];
                $unitPrice = (float) $item['unit_price'];
                $discountPercent = max(0.0, min(100.0, (float) ($item['discount_percent'] ?? 0)));
                $gross = round($unitPrice * $quantity, 2);
                $discount = round($gross * $discountPercent / 100, 2);
                $rate = (float) ($product['rate_gst'] ?? 0);
                if ($rate <= 0) {
                    $rate = (float) ($product['gst_percent'] ?? 0);
                }
                $lines[] = [
                    'product_id' => $productId,
                    'product_name' => (string) $product['name'],
                    'hsn_code' => $product['hsn_code'] ?? null,
                    'unit_name' => (string) $product['unit_name'],
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'discount_percent' => $discountPercent,
                    'gross' => $gross,
                    'discount_amount' => $discount,
                    'taxable_base' => max(0.0, round($gross - $discount, 2)),
                    'gst_percent' => $rate,
                    'gst_mode' => $gstMode,
                    'inclusive' => $inclusive,
                ];
            }

            $totals = Sale::calculateTotals($pdo, $lines, (float) ($values['bill_discount'] ?? 0));
            $stmt = $pdo->prepare(
                'UPDATE quotations SET customer_id=?, quotation_date=?, expiry_date=?, subtotal=?,
                        discount_amount=?, taxable_amount=?, cgst_amount=?, sgst_amount=?, igst_amount=?,
                        total=?, notes=?, updated_at=NOW() WHERE id=?'
            );
            $stmt->execute([
                $customerId > 0 ? $customerId : null,
                (string) $values['quotation_date'],
                (string) ($values['expiry_date'] ?? '') !== '' ? (string) $values['expiry_date'] : null,
                $totals['subtotal'],
                $totals['discount_amount'],
                $totals['taxable_amount'],
                $totals['cgst_amount'],
                $totals['sgst_amount'],
                $totals['igst_amount'],
                $totals['total'],
                trim((string) ($values['notes'] ?? '')) !== '' ? trim((string) $values['notes']) : null,
                $id,
            ]);

            $pdo->prepare('DELETE FROM quotation_items WHERE quotation_id = ?')->execute([$id]);
            foreach ($totals['lines'] as $line) {
                $tax = (float) $line['cgst_amount'] + (float) $line['sgst_amount'] + (float) $line['igst_amount'];
                $stmt = $pdo->prepare(
                    'INSERT INTO quotation_items(
                        quotation_id, product_id, product_name, hsn_code, quantity, unit_name,
                        unit_price, discount_percent, discount_amount, taxable_value, tax_amount, total
                     ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
                );
                $stmt->execute([
                    $id,
                    $line['product_id'],
                    $line['product_name'],
                    $line['hsn_code'],
                    $line['quantity'],
                    $line['unit_name'],
                    $line['unit_price'],
                    $line['discount_percent'],
                    $line['discount_amount'],
                    $line['taxable_value'],
                    $tax,
                    $line['total'],
                ]);
            }

            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function setStatus(PDO $pdo, int $id, string $status): void
    {
        $pdo->prepare('UPDATE quotations SET status = ?, updated_at = NOW() WHERE id = ?')
            ->execute([$status, $id]);
    }
}
