<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class WhatsAppMessage
{
    /** @param array<string,mixed> $data */
    public static function create(PDO $pdo, array $data): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO whatsapp_messages(
                direction, recipient, reference_type, reference_id, customer_id, supplier_id,
                template_name, message_id, status, request_payload, sent_by, sent_at
             ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
        );
        $stmt->execute([
            $data['direction'] ?? 'outbound',
            (string) ($data['recipient'] ?? ''),
            (string) ($data['reference_type'] ?? 'test'),
            (int) ($data['reference_id'] ?? 0),
            $data['customer_id'] ?? null,
            $data['supplier_id'] ?? null,
            (string) ($data['template_name'] ?? ''),
            $data['message_id'] ?? null,
            (string) ($data['status'] ?? 'queued'),
            $data['request_payload'] ?? null,
            $data['sent_by'] ?? null,
            $data['sent_at'] ?? date('Y-m-d H:i:s'),
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function markStatus(
        PDO $pdo,
        int $id,
        string $status,
        ?string $error,
        ?string $messageId,
        ?string $response
    ): void {
        $stmt = $pdo->prepare(
            'UPDATE whatsapp_messages
             SET status=?, error_message=?, message_id=?, response_payload=?, status_updated_at=NOW()
             WHERE id=?'
        );
        $stmt->execute([$status, $error, $messageId, $response, $id]);
    }

    public static function updateStatusByMessageId(
        PDO $pdo,
        string $messageId,
        string $status,
        ?string $error,
        ?string $response
    ): bool {
        $stmt = $pdo->prepare(
            'UPDATE whatsapp_messages
             SET status=?, error_message=?, response_payload=?, status_updated_at=NOW()
             WHERE message_id=?'
        );
        $stmt->execute([$status, $error, $response, $messageId]);
        return $stmt->rowCount() > 0;
    }

    /** @return array<string,mixed>|null */
    public static function findByMessageId(PDO $pdo, string $messageId): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM whatsapp_messages WHERE message_id = ? LIMIT 1');
        $stmt->execute([$messageId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @return array<int,array<string,mixed>> */
    public static function all(PDO $pdo, string $status = '', string $referenceType = '', int $limit = 100): array
    {
        $sql = 'SELECT m.*, u.name AS user_name
                FROM whatsapp_messages m
                LEFT JOIN users u ON u.id = m.sent_by
                WHERE 1=1';
        $params = [];
        if ($status !== '') {
            $sql .= ' AND m.status = ?';
            $params[] = $status;
        }
        if ($referenceType !== '') {
            $sql .= ' AND m.reference_type = ?';
            $params[] = $referenceType;
        }
        $sql .= ' ORDER BY m.sent_at DESC, m.id DESC LIMIT ' . max(1, min(500, $limit));
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
