<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Backup
{
    /** @return array<int,array<string,mixed>> */
    public static function all(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT b.*, u.name AS created_by_name
             FROM backups b LEFT JOIN users u ON u.id = b.created_by
             ORDER BY b.created_at DESC, b.id DESC'
        )->fetchAll();
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM backups WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @param array<string,mixed> $data */
    public static function record(PDO $pdo, array $data): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO backups(filename, file_path, size_bytes, checksum, backup_type, status,
                                 notes, created_by, created_at, restored_at)
             VALUES (?,?,?,?,?,?,?,?,NOW(),?)'
        );
        $stmt->execute([
            (string) $data['filename'],
            (string) $data['file_path'],
            (int) ($data['size_bytes'] ?? 0),
            !empty($data['checksum']) ? (string) $data['checksum'] : null,
            (string) ($data['backup_type'] ?? 'manual'),
            (string) ($data['status'] ?? 'created'),
            !empty($data['notes']) ? (string) $data['notes'] : null,
            !empty($data['created_by']) ? (int) $data['created_by'] : null,
            !empty($data['restored_at']) ? (string) $data['restored_at'] : null,
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function markRestored(PDO $pdo, int $id): void
    {
        $pdo->prepare("UPDATE backups SET status = 'restored', restored_at = NOW() WHERE id = ?")->execute([$id]);
    }

    public static function markFailed(PDO $pdo, int $id, string $notes): void
    {
        $pdo->prepare("UPDATE backups SET status = 'failed', notes = ? WHERE id = ?")->execute([$notes, $id]);
    }

    /** @return array<int,array<string,mixed>> */
    public static function pruneCandidates(PDO $pdo, string $beforeDate): array
    {
        $stmt = $pdo->prepare(
            "SELECT id, file_path FROM backups
             WHERE backup_type = 'auto' AND created_at < ? AND status <> 'restored'"
        );
        $stmt->execute([$beforeDate . ' 00:00:00']);
        return $stmt->fetchAll();
    }

    public static function forget(PDO $pdo, int $id): void
    {
        $pdo->prepare('DELETE FROM backups WHERE id = ?')->execute([$id]);
    }

    public static function latestAutoDate(PDO $pdo): string
    {
        $value = $pdo->query("SELECT DATE(MAX(created_at)) FROM backups WHERE backup_type = 'auto'")->fetchColumn();
        return $value ? (string) $value : '';
    }
}
