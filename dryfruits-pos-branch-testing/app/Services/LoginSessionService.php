<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Models\AuditLog;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Tracks active login sessions.
 *
 * The main shop owner (a hub Administrator) may stay signed in on any number
 * of devices. Every other account is limited to one active session until a hub
 * Administrator approves multiple logins on that user record. Stale sessions
 * are ignored after ACTIVE_HOURS so a forgotten browser does not block a user.
 */
final class LoginSessionService
{
    private const ACTIVE_HOURS = 12;

    /** @param array<string,mixed> $user */
    public static function isMainOwner(array $user): bool
    {
        $role = strtolower(trim((string) ($user['role_name'] ?? '')));
        $locationId = (int) ($user['location_id'] ?? 0);
        $locationType = strtolower(trim((string) ($user['location_type'] ?? '')));
        return $role === 'administrator' && ($locationId <= 0 || $locationType === 'hub');
    }

    /** @param array<string,mixed> $user */
    public static function allowsMultiple(PDO $pdo, array $user): bool
    {
        if (self::isMainOwner($user)) {
            return true;
        }
        $stmt = $pdo->prepare('SELECT allow_multiple_logins FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([(int) ($user['id'] ?? 0)]);
        return (int) $stmt->fetchColumn() === 1;
    }

    /**
     * Start or refresh a tracked session.
     *
     * @param array<string,mixed> $user
     * @return array{0:bool,1:string} true and the raw token, or false and an error message
     */
    public static function begin(PDO $pdo, array $user, ?string $currentToken, int $currentUserId): array
    {
        $userId = (int) ($user['id'] ?? 0);
        if ($userId <= 0) {
            return [false, 'This account could not be signed in. Please try again.'];
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'DELETE FROM user_sessions
                  WHERE logged_out_at IS NULL AND last_seen_at < DATE_SUB(NOW(), INTERVAL ' . self::ACTIVE_HOURS . ' HOUR)'
            )->execute();

            // Serialize login attempts for the same account.
            $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$userId]);

            $reuse = $currentToken !== null && $currentToken !== ''
                && $currentUserId === $userId
                && self::tokenBelongsTo($pdo, $currentToken, $userId);

            if (!self::allowsMultiple($pdo, $user)
                && self::activeCount($pdo, $userId, $reuse ? (string) $currentToken : '') > 0) {
                $pdo->rollBack();
                AuditLog::log(
                    $pdo,
                    $userId,
                    'login_blocked',
                    'auth',
                    (string) $userId,
                    'Second login blocked; multiple logins are not approved for this account.'
                );
                return [false, 'This account is already signed in. Sign out from the other device, or ask the main administrator to allow multiple logins.'];
            }

            $token = $reuse ? (string) $currentToken : bin2hex(random_bytes(32));
            $hash = hash('sha256', $token);
            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'CLI');
            $agent = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'CLI'), 0, 255);

            if ($reuse) {
                $pdo->prepare(
                    'UPDATE user_sessions
                        SET ip_address = ?, user_agent = ?, last_seen_at = NOW(), logged_out_at = NULL
                      WHERE session_token = ? AND user_id = ?'
                )->execute([$ip, $agent, $hash, $userId]);
            } else {
                $pdo->prepare(
                    'INSERT INTO user_sessions(user_id, session_token, ip_address, user_agent, logged_in_at, last_seen_at)
                     VALUES(?,?,?,?,NOW(),NOW())'
                )->execute([$userId, $hash, $ip, $agent]);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new RuntimeException('Login session could not be started.', 0, $exception);
        }

        ensure_session();
        $_SESSION['login_session_token'] = $token;
        return [true, $token];
    }

    public static function touch(PDO $pdo): void
    {
        $user = Auth::user();
        $token = (string) ($_SESSION['login_session_token'] ?? '');
        if ($user === null || $token === '') {
            return;
        }
        $stmt = $pdo->prepare(
            'UPDATE user_sessions SET last_seen_at = NOW()
              WHERE session_token = ? AND user_id = ? AND logged_out_at IS NULL'
        );
        $stmt->execute([hash('sha256', $token), (int) $user['id']]);
    }

    public static function end(PDO $pdo): void
    {
        $token = (string) ($_SESSION['login_session_token'] ?? '');
        if ($token !== '') {
            $pdo->prepare(
                'UPDATE user_sessions SET logged_out_at = NOW()
                  WHERE session_token = ? AND logged_out_at IS NULL'
            )->execute([hash('sha256', $token)]);
        }
        unset($_SESSION['login_session_token']);
    }

    public static function activeCount(PDO $pdo, int $userId, string $excludeToken = ''): int
    {
        $sql = 'SELECT COUNT(*) FROM user_sessions
                 WHERE user_id = ? AND logged_out_at IS NULL
                   AND last_seen_at >= DATE_SUB(NOW(), INTERVAL ' . self::ACTIVE_HOURS . ' HOUR)';
        $params = [$userId];
        if ($excludeToken !== '') {
            $sql .= ' AND session_token <> ?';
            $params[] = hash('sha256', $excludeToken);
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /** @return array<int,int> */
    public static function activeCounts(PDO $pdo): array
    {
        $rows = $pdo->query(
            'SELECT user_id, COUNT(*) AS active FROM user_sessions
              WHERE logged_out_at IS NULL
                AND last_seen_at >= DATE_SUB(NOW(), INTERVAL ' . self::ACTIVE_HOURS . ' HOUR)
              GROUP BY user_id'
        )->fetchAll();
        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['user_id']] = (int) $row['active'];
        }
        return $counts;
    }

    private static function tokenBelongsTo(PDO $pdo, string $token, int $userId): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM user_sessions
              WHERE session_token = ? AND user_id = ? AND logged_out_at IS NULL'
        );
        $stmt->execute([hash('sha256', $token), $userId]);
        return (int) $stmt->fetchColumn() > 0;
    }
}
