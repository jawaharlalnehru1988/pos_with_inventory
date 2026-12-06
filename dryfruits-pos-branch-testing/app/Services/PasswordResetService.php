<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use PDO;
use Throwable;

final class PasswordResetService
{
    private const GENERIC_MESSAGE = 'If the email belongs to an active account, a password reset link has been sent.';

    private PDO $pdo;
    private MailService $mail;

    public function __construct(PDO $pdo, ?MailService $mail = null)
    {
        $this->pdo = $pdo;
        $this->mail = $mail ?? new MailService($pdo);
    }

    /**
     * @return array{ok:bool,matched:bool,message:string,mail?:array}
     */
    public function request(string $email, string $ip = '', string $userAgent = ''): array
    {
        $email = strtolower(trim($email));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => true, 'matched' => false, 'message' => self::GENERIC_MESSAGE];
        }

        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.name, u.email FROM users u
             WHERE u.email = ? AND u.status = 1 LIMIT 1'
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user) {
            AuditLog::log($this->pdo, null, 'password_reset_unknown_email', 'auth', null, 'Reset requested for an unregistered email');
            return ['ok' => true, 'matched' => false, 'message' => self::GENERIC_MESSAGE];
        }

        $emailRequests = $this->count(
            'SELECT COUNT(*) FROM password_reset_tokens WHERE email = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)',
            [$email]
        );
        $ipRequests = $ip === '' ? 0 : $this->count(
            'SELECT COUNT(*) FROM password_reset_tokens WHERE requested_ip = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)',
            [$ip]
        );
        if ($emailRequests >= 3 || $ipRequests >= 10) {
            AuditLog::log($this->pdo, (int) $user['id'], 'password_reset_throttled', 'auth', (string) $user['id'], 'Too many reset requests');
            return ['ok' => true, 'matched' => true, 'message' => self::GENERIC_MESSAGE];
        }

        $this->pdo->prepare('DELETE FROM password_reset_tokens WHERE expires_at < NOW()')->execute();

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $insert = $this->pdo->prepare(
            'INSERT INTO password_reset_tokens
                (user_id, email, token_hash, expires_at, requested_ip, user_agent, created_at)
             VALUES(?,?,?, DATE_ADD(NOW(), INTERVAL ? MINUTE), ?, ?, NOW())'
        );
        $minutes = max(5, min(120, (int) settings_get($this->pdo, 'password_reset_ttl', '30') ?: 30));
        $insert->execute([
            (int) $user['id'],
            $email,
            hash('sha256', $token),
            $minutes,
            $ip !== '' ? $ip : null,
            $userAgent !== '' ? mb_substr($userAgent, 0, 255) : null,
        ]);

        $shop = $this->pdo->query('SELECT shop_name FROM shop_settings WHERE id = 1')->fetch() ?: [];
        $shopName = trim((string) ($shop['shop_name'] ?? '')) ?: 'Dry Fruits POS';
        $link = $this->absoluteLink($token);
        $subject = 'Reset your ' . $shopName . ' password';
        $body = "Hello " . $user['name'] . ",\n\n"
            . "A password reset was requested for your " . $shopName . " account.\n"
            . "Open this link within " . $minutes . " minutes to choose a new password:\n\n"
            . $link . "\n\n"
            . "If you did not request this, you can ignore this email. Your password will not change.\n";

        $mail = $this->mail->send($email, $subject, $body, 'password_reset', (int) $user['id']);
        AuditLog::log(
            $this->pdo,
            (int) $user['id'],
            'password_reset_requested',
            'auth',
            (string) $user['id'],
            'Reset link ' . ($mail['ok'] ? 'sent' : 'failed') . ' to ' . $email
        );

        return ['ok' => true, 'matched' => true, 'message' => self::GENERIC_MESSAGE, 'mail' => $mail];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public function reset(string $token, string $password, string $confirmation): array
    {
        $token = trim($token);
        if (preg_match('/^[A-Za-z0-9_-]{43}$/', $token) !== 1) {
            return $this->failure('This password reset link is invalid or has expired.');
        }

        $stmt = $this->pdo->prepare(
            'SELECT t.id AS token_id, t.user_id, t.email
             FROM password_reset_tokens t
             JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.used_at IS NULL AND t.expires_at > NOW() AND u.status = 1
             LIMIT 1'
        );
        $stmt->execute([hash('sha256', $token)]);
        $row = $stmt->fetch();
        if (!$row) {
            return $this->failure('This password reset link is invalid or has expired.');
        }
        if (mb_strlen($password) < 8) {
            return $this->failure('New password must be at least 8 characters.', (int) $row['user_id']);
        }
        if (!hash_equals($password, $confirmation)) {
            return $this->failure('New password and confirmation do not match.', (int) $row['user_id']);
        }

        try {
            $this->pdo->beginTransaction();
            $this->pdo->prepare('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), (int) $row['user_id']]);
            $this->pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW() WHERE id = ?')
                ->execute([(int) $row['token_id']]);
            $this->pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')
                ->execute([(int) $row['user_id']]);
            AuditLog::log(
                $this->pdo,
                (int) $row['user_id'],
                'password_reset_completed',
                'auth',
                (string) $row['user_id'],
                'Password changed through emailed reset link'
            );
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return $this->failure('Password could not be reset. Please request a new link.', (int) $row['user_id']);
        }

        return ['ok' => true, 'message' => 'Password reset successfully. Please log in with your new password.'];
    }

    private function count(string $sql, array $params): int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /** @return array{ok:false,message:string} */
    private function failure(string $message, ?int $userId = null): array
    {
        AuditLog::log($this->pdo, $userId, 'password_reset_failed', 'auth', null, $message);
        return ['ok' => false, 'message' => $message];
    }

    private function absoluteLink(string $token): string
    {
        $base = rtrim(trim(settings_get($this->pdo, 'app_public_url', '')), '/');
        if ($base === '') {
            $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
            $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
            if (preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host) !== 1) {
                $host = 'localhost';
            }
            $base = ($https ? 'https://' : 'http://') . $host . base_url();
        }
        return $base . '/reset-password?token=' . rawurlencode($token);
    }
}
