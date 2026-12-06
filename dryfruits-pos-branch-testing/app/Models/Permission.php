<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Permission
{
    /** @return array<int,array<string,mixed>> */
    public static function all(PDO $pdo): array
    {
        return $pdo->query('SELECT * FROM permissions ORDER BY module, id')->fetchAll();
    }

    /** @return array<string,array<int,array<string,mixed>>> */
    public static function grouped(PDO $pdo): array
    {
        $groups = [];
        foreach (self::all($pdo) as $permission) {
            $module = (string) ($permission['module'] ?? 'general');
            $groups[$module][] = $permission;
        }
        return $groups;
    }
}
