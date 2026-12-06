<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\AuditLog;
use App\Services\LoginSessionService;
use PDO;

final class Auth
{
    public static function user(): ?array
    {
        ensure_session();
        $user = $_SESSION['user'] ?? null;
        return is_array($user) ? $user : null;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user ? (int) $user['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function role(): string
    {
        $user = self::user();
        return (string) ($user['role_name'] ?? '');
    }

    public static function locationName(?\PDO $pdo = null): string
    {
        return $pdo !== null ? BranchContext::locationName($pdo) : (string) (self::user()['location'] ?? '');
    }

    public static function isHub(?\PDO $pdo = null): bool
    {
        if ($pdo !== null) {
            return BranchContext::isHub($pdo);
        }
        return empty(self::user()['location_id']);
    }

    public static function attempt(PDO $pdo, string $username, string $password): array
    {
        ensure_session();
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'CLI');
        $attemptStmt = $pdo->prepare(
            'SELECT id, attempts, locked_until FROM login_attempts
             WHERE username = ? AND ip_address = ? LIMIT 1'
        );
        $attemptStmt->execute([$username, $ip]);
        $attemptRow = $attemptStmt->fetch();

        if ($attemptRow && !empty($attemptRow['locked_until'])) {
            $lockedUntil = strtotime((string) $attemptRow['locked_until']) ?: 0;
            if ($lockedUntil > time()) {
                return [false, 'Too many failed attempts. Try again in ' . ($lockedUntil - time()) . ' seconds.'];
            }
            $clear = $pdo->prepare('UPDATE login_attempts SET attempts=0, locked_until=NULL WHERE id=?');
            $clear->execute([(int) $attemptRow['id']]);
            $attemptRow['attempts'] = 0;
        }

        $stmt = $pdo->prepare(
            'SELECT u.*, r.name AS role_name, l.name AS location, l.code AS location_code, l.type AS location_type
             FROM users u
             JOIN roles r ON r.id = u.role_id
             LEFT JOIN locations l ON l.id = u.location_id
             WHERE u.username = ? LIMIT 1'
        );
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user || (int) $user['status'] !== 1 || !password_verify($password, (string) $user['password_hash'])) {
            $attempts = (int) ($attemptRow['attempts'] ?? 0) + 1;
            $max = (int) config('app', 'login_attempts') ?: 5;
            $lockedUntil = $attempts >= $max
                ? date('Y-m-d H:i:s', time() + ((int) config('app', 'lockout_seconds') ?: 300))
                : null;

            if ($attemptRow) {
                $update = $pdo->prepare('UPDATE login_attempts SET attempts=?, locked_until=?, last_attempt_at=NOW() WHERE id=?');
                $update->execute([$attempts, $lockedUntil, (int) $attemptRow['id']]);
            } else {
                $insert = $pdo->prepare(
                    'INSERT INTO login_attempts(username, ip_address, attempts, locked_until, last_attempt_at)
                     VALUES(?,?,?,?,NOW())'
                );
                $insert->execute([$username, $ip, $attempts, $lockedUntil]);
            }

            AuditLog::log($pdo, null, 'login_failed', 'auth', $username, 'Failed login from ' . $ip);

            if ($lockedUntil !== null) {
                return [false, 'Account temporarily locked due to failed attempts.'];
            }
            return [false, 'Invalid username or password.'];
        }

        $remove = $pdo->prepare('DELETE FROM login_attempts WHERE username = ? AND ip_address = ?');
        $remove->execute([$username, $ip]);

        $currentToken = (string) ($_SESSION['login_session_token'] ?? '');
        $currentUserId = (int) ($_SESSION['user']['id'] ?? 0);
        [$sessionOk, $sessionMessage] = LoginSessionService::begin(
            $pdo,
            $user,
            $currentToken,
            $currentUserId
        );
        if (!$sessionOk) {
            return [false, $sessionMessage];
        }

        session_regenerate_id(true);
        unset($_SESSION['support_branch']);
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'username' => $user['username'],
            'role_id' => (int) $user['role_id'],
            'role_name' => $user['role_name'],
            'location_id' => !empty($user['location_id']) ? (int) $user['location_id'] : null,
            'location' => $user['location'] ?? null,
            'location_code' => $user['location_code'] ?? null,
            'location_type' => $user['location_type'] ?? null,
        ];

        $update = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
        $update->execute([(int) $user['id']]);
        AuditLog::log($pdo, (int) $user['id'], 'login', 'auth', null, 'Successful login');

        return [true, 'Welcome, ' . $user['name'] . '.'];
    }

    public static function logout(PDO $pdo): void
    {
        $id = self::id();
        if ($id) {
            AuditLog::log($pdo, $id, 'logout', 'auth', null, 'User logged out');
        }
        ensure_session();
        LoginSessionService::end($pdo);
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public static function hasPermission(PDO $pdo, string $permission): bool
    {
        if (!self::check()) {
            return false;
        }
        if (self::role() === 'Administrator') {
            return true;
        }
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM role_permissions rp
             JOIN permissions p ON p.id = rp.permission_id
             WHERE rp.role_id = ? AND p.name = ?'
        );
        $stmt->execute([(int) (self::user()['role_id'] ?? 0), $permission]);
        return (int) $stmt->fetchColumn() > 0;
    }
}
