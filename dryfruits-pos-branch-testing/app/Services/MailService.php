<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Minimal SMTP mailer with an audited delivery log. It uses PHP streams, so no
 * additional Composer package is required. The "log" transport is useful for
 * local testing without a mail server.
 */
final class MailService
{
    private const SECRET_PREFIX = 'ENC:';

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return array{ok:bool,message:string,log_id:int}
     */
    public function send(
        string $recipient,
        string $subject,
        string $body,
        string $purpose = 'general',
        ?int $userId = null
    ): array {
        $recipient = $this->cleanHeader($recipient);
        $subject = $this->cleanHeader($subject);
        $transport = settings_get($this->pdo, 'mail_transport', 'smtp');
        $error = '';

        try {
            if ($transport === 'log') {
                // Nothing is sent; the message is available in mail_log for testing.
            } elseif ($transport === 'smtp') {
                $this->sendSmtp($recipient, $subject, $body);
            } else {
                throw new RuntimeException('Unsupported mail transport.');
            }
        } catch (Throwable $exception) {
            $error = $exception->getMessage();
        }

        $status = $error !== '' ? 'failed' : ($transport === 'log' ? 'logged' : 'sent');
        $logId = $this->log($recipient, $subject, $body, $purpose, $transport, $status, $error, $userId);

        return [
            'ok' => $error === '',
            'message' => $error === ''
                ? ($transport === 'log' ? 'Message logged for testing.' : 'Message sent.')
                : 'Message could not be sent: ' . $error,
            'log_id' => $logId,
        ];
    }

    public function encryptSecret(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        $iv = random_bytes(16);
        $encrypted = openssl_encrypt($plain, 'aes-256-cbc', $this->cryptoKey(), 0, $iv);
        if ($encrypted === false) {
            throw new RuntimeException('Could not encrypt the SMTP password.');
        }
        return self::SECRET_PREFIX . base64_encode($iv . $encrypted);
    }

    public function decryptSecret(string $stored): string
    {
        if (!str_starts_with($stored, self::SECRET_PREFIX)) {
            return $stored; // Legacy plain-text value.
        }
        $raw = base64_decode(substr($stored, strlen(self::SECRET_PREFIX)), true);
        if ($raw === false || strlen($raw) <= 16) {
            return '';
        }
        $plain = openssl_decrypt(substr($raw, 16), 'aes-256-cbc', $this->cryptoKey(), 0, substr($raw, 0, 16));
        return $plain === false ? '' : $plain;
    }

    private function cryptoKey(): string
    {
        $stored = (string) (config('app', 'key') ?: '');
        if ($stored === '') {
            $stored = settings_get($this->pdo, 'mail_crypto_key', '');
        }
        if ($stored === '') {
            $stored = base64_encode(random_bytes(32));
            settings_set($this->pdo, 'mail_crypto_key', $stored, 'email');
        }
        $decoded = base64_decode($stored, true);
        return $decoded !== false && strlen($decoded) === 32 ? $decoded : hash('sha256', $stored, true);
    }

    private function sendSmtp(string $recipient, string $subject, string $body): void
    {
        $host = trim(settings_get($this->pdo, 'mail_smtp_host', ''));
        $port = (int) settings_get($this->pdo, 'mail_smtp_port', '587');
        $security = strtolower(trim(settings_get($this->pdo, 'mail_smtp_security', 'tls')));
        $auth = settings_get($this->pdo, 'mail_smtp_auth', '1') === '1';
        $username = trim(settings_get($this->pdo, 'mail_smtp_username', ''));
        $password = $this->decryptSecret(settings_get($this->pdo, 'mail_smtp_password', ''));

        if ($host === '' || $port < 1 || $port > 65535) {
            throw new RuntimeException('SMTP host or port is not configured.');
        }
        if (!in_array($security, ['none', 'tls', 'ssl'], true)) {
            throw new RuntimeException('SMTP security must be none, tls or ssl.');
        }
        if ($auth && $username === '') {
            throw new RuntimeException('SMTP username is required when authentication is enabled.');
        }

        $shop = $this->pdo->query('SELECT email, shop_name FROM shop_settings WHERE id = 1')->fetch() ?: [];
        $from = trim(settings_get($this->pdo, 'mail_from_address', ''));
        if ($from === '') {
            $from = trim((string) ($shop['email'] ?? ''));
        }
        if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('A valid sender email address is required.');
        }
        $fromName = trim(settings_get($this->pdo, 'mail_from_name', '')) ?: (string) ($shop['shop_name'] ?? 'Dry Fruits POS');

        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'SNI_enabled' => true,
                'peer_name' => $host,
            ],
        ]);
        $remote = ($security === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $socket = @stream_socket_client($remote, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            throw new RuntimeException('Could not connect to SMTP server: ' . $errstr);
        }
        stream_set_timeout($socket, 15);

        try {
            $this->expect($socket, [220]);
            $ehlo = $this->command($socket, 'EHLO ' . $this->cleanHeader(gethostname() ?: 'localhost'), [250]);

            if ($security === 'tls' && stripos($ehlo, 'STARTTLS') !== false) {
                $this->command($socket, 'STARTTLS', [220]);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('SMTP STARTTLS negotiation failed.');
                }
                $ehlo = $this->command($socket, 'EHLO ' . $this->cleanHeader(gethostname() ?: 'localhost'), [250]);
            }

            if ($auth) {
                if (stripos($ehlo, 'PLAIN') !== false) {
                    $response = $this->command($socket, 'AUTH PLAIN', [235, 334]);
                    if (str_starts_with($response, '334')) {
                        $this->command($socket, base64_encode("\0" . $username . "\0" . $password), [235]);
                    }
                } else {
                    $this->command($socket, 'AUTH LOGIN', [334]);
                    $this->command($socket, base64_encode($username), [334]);
                    $this->command($socket, base64_encode($password), [235]);
                }
            }

            $this->command($socket, 'MAIL FROM:<' . $from . '>', [250]);
            $this->command($socket, 'RCPT TO:<' . $recipient . '>', [250, 251]);
            $this->command($socket, 'DATA', [354]);

            $headers = 'From: ' . $this->encodedHeader($fromName) . ' <' . $from . ">\r\n"
                . 'To: ' . $recipient . "\r\n"
                . 'Subject: ' . $this->encodedHeader($subject) . "\r\n"
                . "MIME-Version: 1.0\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n"
                . 'Date: ' . date(DATE_RFC2822) . "\r\n";
            $message = $headers . "\r\n" . chunk_split(base64_encode(str_replace("\r\n", "\n", $body)), 76, "\r\n");
            $message = preg_replace('/^\./m', '..', $message) ?? $message;

            fwrite($socket, $message . "\r\n.\r\n");
            $this->expect($socket, [250]);
            $this->command($socket, 'QUIT', [221]);
        } finally {
            fclose($socket);
        }
    }

    private function expect($socket, array $codes): string
    {
        $response = $this->readResponse($socket);
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $codes, true)) {
            throw new RuntimeException('SMTP error: ' . trim($response));
        }
        return $response;
    }

    private function command($socket, string $command, array $codes): string
    {
        fwrite($socket, $command . "\r\n");
        return $this->expect($socket, $codes);
    }

    private function readResponse($socket): string
    {
        $response = '';
        while (($line = fgets($socket, 2048)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                return $response;
            }
        }
        throw new RuntimeException('SMTP server closed the connection unexpectedly.');
    }

    private function cleanHeader(string $value): string
    {
        return trim(preg_replace('/[\r\n]+/', ' ', $value) ?? '');
    }

    private function encodedHeader(string $value): string
    {
        $value = $this->cleanHeader($value);
        return preg_match('/[^\x20-\x7E]/', $value) === 1
            ? '=?UTF-8?B?' . base64_encode($value) . '?='
            : $value;
    }

    private function log(
        string $recipient,
        string $subject,
        string $body,
        string $purpose,
        string $transport,
        string $status,
        string $error,
        ?int $userId
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO mail_log(recipient, subject, body, purpose, transport, status, error_message, sent_by, created_at)
             VALUES(?,?,?,?,?,?,?,?,NOW())'
        );
        $stmt->execute([$recipient, $subject, $body, $purpose, $transport, $status, $error !== '' ? $error : null, $userId]);
        return (int) $this->pdo->lastInsertId();
    }
}
