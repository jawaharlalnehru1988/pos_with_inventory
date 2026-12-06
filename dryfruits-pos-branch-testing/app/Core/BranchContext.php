<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\AuditLog;
use PDO;

/**
 * Resolves the location a user is currently operating in.
 *
 * A hub login has no fixed location and can work across all branches. A branch
 * login is tied to one location. A hub Administrator may temporarily enter a
 * branch through an audited support session; while that session is active the
 * branch becomes the current location.
 */
final class BranchContext
{
    private const SENSITIVE_PERMISSIONS = [
        'backup.create', 'backup.restore', 'backup.download',
        'settings.edit', 'roles.edit', 'whatsapp.configure',
        'financial_year.change', 'branch.locations.edit',
    ];

    /** @return array<string,mixed>|null */
    public static function support(PDO $pdo): ?array
    {
        ensure_session();
        $support = $_SESSION['support_branch'] ?? null;
        if (!is_array($support)) {
            return null;
        }

        $stmt = $pdo->prepare(
            'SELECT s.*, l.name AS location, l.code, l.type
               FROM branch_support_sessions s
               JOIN locations l ON l.id = s.location_id
              WHERE s.id = ? AND s.hub_user_id = ? AND s.ended_at IS NULL
              LIMIT 1'
        );
        $stmt->execute([(int) ($support['session_id'] ?? 0), (int) Auth::id()]);
        $row = $stmt->fetch();
        if (!$row) {
            unset($_SESSION['support_branch']);
            return null;
        }
        return $row;
    }

    /** @return array<string,mixed>|null */
    public static function current(PDO $pdo): ?array
    {
        $support = self::support($pdo);
        if ($support !== null) {
            return $support;
        }

        $user = Auth::user();
        $locationId = (int) ($user['location_id'] ?? 0);
        if ($locationId < 1) {
            return null;
        }

        $stmt = $pdo->prepare('SELECT * FROM locations WHERE id = ? AND status = 1 LIMIT 1');
        $stmt->execute([$locationId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function locationId(PDO $pdo): ?int
    {
        $location = self::current($pdo);
        if (!$location) {
            return null;
        }
        // Support rows expose location_id; location rows expose id.
        return (int) ($location['location_id'] ?? $location['id'] ?? 0) ?: null;
    }

    public static function locationName(PDO $pdo): string
    {
        $location = self::current($pdo);
        if (!$location) {
            return '';
        }
        // Support rows alias the location name as `location`; master rows use `name`.
        return (string) ($location['name'] ?? $location['location'] ?? '');
    }

    /** The stock/transaction location label used by existing tables. */
    public static function tagLocation(PDO $pdo): string
    {
        $name = self::locationName($pdo);
        return $name !== '' ? $name : 'Main Store';
    }

    public static function isHub(PDO $pdo): bool
    {
        $location = self::current($pdo);
        return $location === null || (string) ($location['type'] ?? '') === 'hub';
    }

    public static function canAccess(PDO $pdo, int|string $location): bool
    {
        if (self::isHub($pdo)) {
            return true;
        }
        $current = self::current($pdo);
        if (!$current) {
            return false;
        }
        if (is_int($location) || ctype_digit((string) $location)) {
            return (int) $location === self::locationId($pdo);
        }
        return strcasecmp((string) $location, (string) $current['name']) === 0;
    }

    public static function assertAccess(PDO $pdo, int|string $location): void
    {
        if (!self::canAccess($pdo, $location)) {
            http_response_code(403);
            echo '403 Forbidden - this record belongs to another branch.';
            exit;
        }
    }

    /** Ready-to-append SQL fragment for location-tagged tables. */
    public static function scopeWhere(PDO $pdo, string $alias = '', string $column = 'location'): string
    {
        if (self::isHub($pdo)) {
            return '';
        }
        $name = self::locationName($pdo);
        if ($name === '') {
            return ' AND 1=0';
        }
        $prefix = $alias !== '' ? rtrim($alias, '.') . '.' : '';
        return ' AND ' . $prefix . $column . ' = ' . $pdo->quote($name);
    }

    public static function enterSupport(PDO $pdo, int $locationId, string $reason): bool
    {
        if (self::support($pdo) !== null || Auth::id() === null) {
            return false;
        }
        $stmt = $pdo->prepare(
            'SELECT id, name FROM locations WHERE id = ? AND type = \'branch\' AND status = 1 LIMIT 1'
        );
        $stmt->execute([$locationId]);
        $location = $stmt->fetch();
        if (!$location) {
            return false;
        }

        $reason = trim($reason);
        if ($reason === '') {
            $reason = 'Remote branch support';
        }
        $insert = $pdo->prepare(
            'INSERT INTO branch_support_sessions(hub_user_id, location_id, reason, started_at, ip_address, user_agent)
             VALUES(?,?,?,NOW(),?,?)'
        );
        $insert->execute([
            Auth::id(),
            $locationId,
            mb_substr($reason, 0, 255),
            (string) ($_SERVER['REMOTE_ADDR'] ?? 'CLI'),
            mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'CLI'), 0, 255),
        ]);
        $sessionId = (int) $pdo->lastInsertId();
        $_SESSION['support_branch'] = [
            'session_id' => $sessionId,
            'location_id' => $locationId,
            'location' => (string) $location['name'],
        ];
        AuditLog::log(
            $pdo,
            Auth::id(),
            'branch_support_enter',
            'branches',
            (string) $locationId,
            'Entered ' . $location['name'] . ' in support mode. Reason: ' . $reason,
            $locationId
        );
        return true;
    }

    public static function exitSupport(PDO $pdo): void
    {
        $support = self::support($pdo);
        if ($support === null) {
            unset($_SESSION['support_branch']);
            return;
        }
        $locationId = (int) $support['location_id'];
        $name = (string) $support['location'];
        $update = $pdo->prepare('UPDATE branch_support_sessions SET ended_at = NOW() WHERE id = ?');
        $update->execute([(int) $support['id']]);
        AuditLog::log(
            $pdo,
            Auth::id(),
            'branch_support_exit',
            'branches',
            (string) $locationId,
            'Left ' . $name . ' support mode.',
            $locationId
        );
        unset($_SESSION['support_branch']);
    }

    /** Sensitive settings may not be changed while operating inside a branch. */
    public static function guardPermission(PDO $pdo, string $permission): void
    {
        if (self::support($pdo) === null) {
            return;
        }
        if (in_array($permission, self::SENSITIVE_PERMISSIONS, true)) {
            http_response_code(403);
            echo '403 Forbidden - exit branch support mode before opening this setting.';
            exit;
        }
    }

    public static function audit(
        PDO $pdo,
        ?int $userId,
        string $action,
        string $module,
        ?string $referenceId,
        ?string $details,
        ?int $locationId = null
    ): void {
        AuditLog::log($pdo, $userId, $action, $module, $referenceId, $details, $locationId ?? self::locationId($pdo));
    }
}
