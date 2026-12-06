<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Backup;
use PDO;
use RuntimeException;
use Throwable;

final class BackupService
{
    public const MAX_UPLOAD_BYTES = 104857600;

    public static function storageDir(): string
    {
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';
    }

    public static function ensureStorage(): string
    {
        $dir = self::storageDir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Could not create the backup storage directory.');
        }
        return $dir;
    }

    public static function isStoredPath(string $path): bool
    {
        $path = str_replace('\\', '/', $path);
        return str_starts_with($path, 'storage/backups/')
            && !str_contains($path, '..')
            && basename($path) !== '';
    }

    public static function absolutePath(string $relativePath): ?string
    {
        if (!self::isStoredPath($relativePath)) {
            return null;
        }
        $path = dirname(__DIR__, 2) . '/' . $relativePath;
        return is_file($path) ? $path : null;
    }

    /** @return array<string,mixed> */
    public static function create(PDO $pdo, ?int $userId, string $type = 'manual', string $notes = ''): array
    {
        $type = in_array($type, ['manual', 'auto'], true) ? $type : 'manual';
        $dir = self::ensureStorage();
        $sql = self::dump($pdo);
        $filename = 'backup_' . date('Y-m-d_His') . '_' . bin2hex(random_bytes(4)) . '.sql';
        $fullPath = $dir . DIRECTORY_SEPARATOR . $filename;
        if (file_put_contents($fullPath, $sql, LOCK_EX) === false) {
            throw new RuntimeException('Could not write the backup file.');
        }

        return [
            'filename' => $filename,
            'file_path' => 'storage/backups/' . $filename,
            'size_bytes' => strlen($sql),
            'checksum' => hash('sha256', $sql),
            'backup_type' => $type,
            'status' => 'created',
            'notes' => $notes,
            'created_by' => $userId,
        ];
    }

    /**
     * Import a downloaded backup file into recorded storage.
     *
     * @param array<string,mixed>|null $file
     * @return array<string,mixed>
     */
    public static function importUpload(
        ?array $file,
        ?int $userId,
        string $notes = '',
        string $expectedChecksum = ''
    ): array {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Please choose a backup file to upload.');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new RuntimeException('The uploaded file could not be read.');
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0) {
            throw new RuntimeException('The uploaded backup file is empty.');
        }
        if ($size > self::MAX_UPLOAD_BYTES) {
            throw new RuntimeException('The uploaded backup file is too large.');
        }
        $original = (string) ($file['name'] ?? '');
        if (strtolower(pathinfo($original, PATHINFO_EXTENSION)) !== 'sql') {
            throw new RuntimeException('Only .sql backup files can be uploaded.');
        }

        $expectedChecksum = strtolower(trim($expectedChecksum));
        if ($expectedChecksum !== '' && !preg_match('/^[a-f0-9]{64}$/', $expectedChecksum)) {
            throw new RuntimeException('The expected checksum must be a 64-character SHA-256 value.');
        }

        $dir = self::ensureStorage();
        $filename = 'upload_' . date('Y-m-d_His') . '_' . bin2hex(random_bytes(4)) . '.sql';
        $fullPath = $dir . DIRECTORY_SEPARATOR . $filename;
        if (!move_uploaded_file($tmp, $fullPath)) {
            throw new RuntimeException('Could not store the uploaded backup file.');
        }

        try {
            $actualSize = (int) @filesize($fullPath);
            if ($actualSize <= 0) {
                throw new RuntimeException('The uploaded backup file is empty.');
            }
            $head = (string) file_get_contents($fullPath, false, null, 0, 512);
            if (!str_contains($head, 'Dry Fruits POS database backup')) {
                throw new RuntimeException('This file is not a Dry Fruits POS SQL backup.');
            }
            $checksum = hash_file('sha256', $fullPath);
            if ($checksum === false) {
                throw new RuntimeException('Could not calculate the backup checksum.');
            }
            if ($expectedChecksum !== '' && !hash_equals($expectedChecksum, $checksum)) {
                throw new RuntimeException('Uploaded backup checksum does not match the expected value.');
            }
        } catch (Throwable $e) {
            @unlink($fullPath);
            throw $e;
        }

        return [
            'filename' => $filename,
            'file_path' => 'storage/backups/' . $filename,
            'size_bytes' => $actualSize,
            'checksum' => $checksum,
            'backup_type' => 'manual',
            'status' => 'verified',
            'notes' => $notes !== '' ? $notes : 'Uploaded for restore',
            'created_by' => $userId,
        ];
    }

    public static function dump(PDO $pdo): string
    {
        $lines = [
            '-- Dry Fruits POS database backup',
            '-- Generated: ' . date('Y-m-d H:i:s'),
            'SET NAMES utf8mb4;',
            'SET FOREIGN_KEY_CHECKS = 0;',
            '',
        ];

        $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
        foreach ($tables as $tableRow) {
            $table = (string) ($tableRow[0] ?? '');
            if ($table === '' || !preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                continue;
            }
            $quoted = self::identifier($table);

            $createStmt = $pdo->query('SHOW CREATE TABLE ' . $quoted);
            $createRow = $createStmt ? $createStmt->fetch(PDO::FETCH_NUM) : false;
            $createSql = (string) ($createRow[1] ?? '');
            if ($createSql === '') {
                continue;
            }

            $lines[] = '-- Table: ' . $table;
            $lines[] = 'DROP TABLE IF EXISTS ' . $quoted . ';';
            $lines[] = $createSql . ';';

            $rows = $pdo->query('SELECT * FROM ' . $quoted)->fetchAll(PDO::FETCH_ASSOC);
            if ($rows !== []) {
                $columns = array_keys($rows[0]);
                $columnSql = implode(', ', array_map([self::class, 'identifier'], $columns));
                foreach ($rows as $row) {
                    $values = [];
                    foreach ($columns as $column) {
                        $value = $row[$column] ?? null;
                        $values[] = $value === null ? 'NULL' : $pdo->quote((string) $value);
                    }
                    $lines[] = 'INSERT INTO ' . $quoted . ' (' . $columnSql . ') VALUES (' . implode(', ', $values) . ');';
                }
            }
            $lines[] = '';
        }

        $lines[] = 'SET FOREIGN_KEY_CHECKS = 1;';
        return implode("\n", $lines) . "\n";
    }

    public static function verify(string $absolutePath, string $expectedChecksum): bool
    {
        if (!is_file($absolutePath)) {
            return false;
        }
        $actual = hash_file('sha256', $absolutePath);
        return $actual !== false && hash_equals($expectedChecksum, $actual);
    }

    public static function restore(PDO $pdo, string $absolutePath, string $expectedChecksum): void
    {
        if (!is_file($absolutePath)) {
            throw new RuntimeException('Backup file not found.');
        }
        if ($expectedChecksum === '' || !self::verify($absolutePath, $expectedChecksum)) {
            throw new RuntimeException('Backup checksum does not match. The file may have changed.');
        }
        $sql = (string) file_get_contents($absolutePath);
        if (trim($sql) === '') {
            throw new RuntimeException('Backup file is empty.');
        }

        $statements = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($statements as $statement) {
                $statement = trim($statement);
                if ($statement === '') {
                    continue;
                }
                $withoutComments = preg_replace('/^\s*--.*$/m', '', $statement) ?? '';
                if (trim($withoutComments) === '') {
                    continue;
                }
                $pdo->exec($withoutComments);
            }
        } catch (Throwable $e) {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            throw $e;
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    public static function autoBackupIfDue(PDO $pdo, ?int $userId): void
    {
        if (settings_get($pdo, 'auto_backup', '0') !== '1') {
            return;
        }
        $today = date('Y-m-d');
        if (Backup::latestAutoDate($pdo) === $today) {
            return;
        }
        $meta = self::create($pdo, $userId, 'auto', 'Automatic daily backup');
        Backup::record($pdo, $meta);
        self::prune($pdo);
    }

    public static function prune(PDO $pdo): void
    {
        $days = max(1, (int) settings_get($pdo, 'backup_retention_days', '30'));
        $before = date('Y-m-d', time() - ($days * 86400));
        foreach (Backup::pruneCandidates($pdo, $before) as $row) {
            $path = self::absolutePath((string) ($row['file_path'] ?? ''));
            if ($path !== null) {
                @unlink($path);
            }
            Backup::forget($pdo, (int) $row['id']);
        }
    }

    private static function identifier(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }
}
