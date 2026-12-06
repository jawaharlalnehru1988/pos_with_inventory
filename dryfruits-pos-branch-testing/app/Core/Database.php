<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;

final class Database
{
    private static ?PDO $connection = null;

    public static function connect(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $cfg = config('database') ?: [];
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $cfg['host'] ?? '127.0.0.1',
            $cfg['port'] ?? 3306,
            $cfg['name'] ?? 'dryfruits_pos',
            $cfg['charset'] ?? 'utf8mb4'
        );

        self::$connection = new PDO($dsn, (string) ($cfg['user'] ?? 'root'), (string) ($cfg['pass'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        return self::$connection;
    }

    public static function server(): PDO
    {
        $cfg = config('database') ?: [];
        $dsn = sprintf('mysql:host=%s;port=%s;charset=%s', $cfg['host'] ?? '127.0.0.1', $cfg['port'] ?? 3306, $cfg['charset'] ?? 'utf8mb4');
        return new PDO($dsn, (string) ($cfg['user'] ?? 'root'), (string) ($cfg['pass'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    public static function isInstalled(): bool
    {
        try {
            $pdo = self::connect();
            $pdo->query('SELECT 1 FROM users LIMIT 1');
            return true;
        } catch (PDOException) {
            return false;
        }
    }
}
