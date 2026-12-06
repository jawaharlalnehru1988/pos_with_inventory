<?php
declare(strict_types=1);

/**
 * Forgot-password flow integration test.
 * Run while the PHP built-in server serves this copy on port 8105 with
 * DB_NAME=dryfruits_pos_http_test.
 */

putenv('DB_NAME=dryfruits_pos_http_test');

$baseUrl = 'http://127.0.0.1:8105/index.php?r=';
$testRoot = dirname(__DIR__);
$cookie = 'C:/Users/admin/AppData/Local/Temp/opencode/pos-work/cookies-forgot-password.txt';
@unlink($cookie);

$config = require $testRoot . '/config/database.php';
$dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['name']};charset={$config['charset']}";
$pdo = new PDO($dsn, $config['user'], $config['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$checks = 0;
$failures = [];

function check(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    if ($condition) {
        echo "ok: {$message}\n";
        return;
    }
    $failures[] = $message;
    echo "FAIL: {$message}\n";
}

/** @return array{status:int,body:string,location:string} */
function httpRequest(string $route, string $method = 'GET', array $data = []): array
{
    global $baseUrl, $cookie;
    $ch = curl_init($baseUrl . preg_replace('/\?/', '&', $route, 1));
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_COOKIEFILE => $cookie,
        CURLOPT_COOKIEJAR => $cookie,
    ];
    if ($method === 'POST') {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = http_build_query($data);
    }
    curl_setopt_array($ch, $options);
    $response = curl_exec($ch);
    if ($response === false) {
        throw new RuntimeException('HTTP request failed: ' . curl_error($ch));
    }
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $headers = substr((string) $response, 0, $headerSize);
    return [
        'status' => $status,
        'body' => substr((string) $response, $headerSize),
        'location' => (preg_match('/^Location:\s*(.+)$/mi', $headers, $match) ? trim($match[1]) : ''),
    ];
}

function extractCsrf(string $body): string
{
    if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $body, $match)) {
        return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return '';
}

function sessionId(): string
{
    global $cookie;
    foreach (file($cookie, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $parts = preg_split('/\t/', trim($line));
        if (is_array($parts) && count($parts) >= 7 && $parts[5] === 'dryfruits_pos_session') {
            return trim($parts[6]);
        }
    }
    return '';
}

function captchaCode(): string
{
    $id = sessionId();
    if ($id === '') {
        return '';
    }
    $file = session_save_path() . DIRECTORY_SEPARATOR . 'sess_' . $id;
    $raw = (string) @file_get_contents($file);
    if (preg_match('/forgot_password_captcha\|a:\d+:\{s:4:"code";s:\d+:"([A-Z0-9]+)"/', $raw, $match)) {
        return $match[1];
    }
    return '';
}

function mailCount(PDO $pdo, string $purpose): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM mail_log WHERE purpose = ?');
    $stmt->execute([$purpose]);
    return (int) $stmt->fetchColumn();
}

function setSetting(PDO $pdo, string $key, string $value): void
{
    $pdo->prepare(
        'INSERT INTO settings(setting_key, setting_value, group_name) VALUES(?,?,?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    )->execute([$key, $value, 'email']);
}

setSetting($pdo, 'mail_transport', 'log');
setSetting($pdo, 'app_public_url', '');
$pdo->prepare('UPDATE users SET email = ? WHERE username = ?')->execute(['admin@example.com', 'admin']);

$startMailCount = mailCount($pdo, 'password_reset');

$page = httpRequest('/forgot-password');
check($page['status'] === 200, 'Forgot-password page renders');
check(str_contains($page['body'], 'Forgot password'), 'Forgot-password heading is present');
check(str_contains($page['body'], '<svg'), 'CAPTCHA challenge is rendered as inline SVG');
$csrf = extractCsrf($page['body']);
check($csrf !== '', 'Forgot-password form contains a CSRF token');
$firstCode = captchaCode();
check($firstCode !== '', 'CAPTCHA answer is stored in the server session');

$invalid = httpRequest('/forgot-password', 'POST', [
    'csrf_token' => $csrf,
    'email' => 'not-an-email',
    'captcha' => $firstCode,
]);
check($invalid['status'] === 200, 'Invalid email stays on the forgot-password page');
check(str_contains($invalid['body'], 'valid email address'), 'Invalid email shows a validation error');
check(mailCount($pdo, 'password_reset') === $startMailCount, 'Invalid email sends no email');

$csrf = extractCsrf($invalid['body']);
$secondCode = captchaCode();
$wrongCaptcha = httpRequest('/forgot-password', 'POST', [
    'csrf_token' => $csrf,
    'email' => 'admin@example.com',
    'captcha' => $secondCode === '' ? 'WRONG1' : ($secondCode === 'AAAAAA' ? 'BBBBBB' : 'AAAAAA'),
]);
check($wrongCaptcha['status'] === 200, 'Wrong CAPTCHA stays on the forgot-password page');
check(str_contains($wrongCaptcha['body'], 'Incorrect or expired security code'), 'Wrong CAPTCHA shows a CAPTCHA error');
check(mailCount($pdo, 'password_reset') === $startMailCount, 'Wrong CAPTCHA sends no email');

$csrf = extractCsrf($wrongCaptcha['body']);
$thirdCode = captchaCode();
$request = httpRequest('/forgot-password', 'POST', [
    'csrf_token' => $csrf,
    'email' => 'ADMIN@example.com',
    'captcha' => $thirdCode,
]);
check($request['status'] === 302 && str_contains($request['location'], 'login'), 'Valid request redirects to login');
check(mailCount($pdo, 'password_reset') === $startMailCount + 1, 'Valid request creates one mail-log entry');

$mail = $pdo->query("SELECT * FROM mail_log WHERE purpose = 'password_reset' ORDER BY id DESC LIMIT 1")->fetch();
check($mail !== false, 'Reset email record exists');
check($mail !== false && $mail['recipient'] === 'admin@example.com', 'Reset email goes to the registered address');
check($mail !== false && $mail['status'] === 'logged', 'Log transport records the message without sending');
check($mail !== false && str_contains($mail['body'], 'reset-password?token='), 'Reset email contains a reset link');

$token = '';
if ($mail !== false && preg_match('/reset-password\?token=([A-Za-z0-9_-]+)/', $mail['body'], $match)) {
    $token = $match[1];
}
check($token !== '', 'Reset token can be extracted from the email');
check((int) $pdo->query('SELECT COUNT(*) FROM password_reset_tokens WHERE used_at IS NULL')->fetchColumn() === 1, 'One unused reset token is stored');

$loginPage = httpRequest('/login');
check($loginPage['status'] === 200, 'Login page renders after reset request');
check(str_contains($loginPage['body'], 'If the email belongs to an active account'), 'Generic success message is shown');

$resetPage = httpRequest('/reset-password?token=' . rawurlencode($token));
check($resetPage['status'] === 200, 'Reset-password page renders');
check(str_contains($resetPage['body'], 'Choose a new password'), 'Reset-password heading is present');
check(str_contains($resetPage['body'], '<svg'), 'Reset page has its own CAPTCHA');
$csrf = extractCsrf($resetPage['body']);
$resetCaptcha = captchaCode();
check($resetCaptcha !== '', 'Reset-page CAPTCHA answer is stored in the session');

$reset = httpRequest('/reset-password', 'POST', [
    'csrf_token' => $csrf,
    'token' => $token,
    'password' => 'NewPass123',
    'password_confirmation' => 'NewPass123',
    'captcha' => $resetCaptcha,
]);
check($reset['status'] === 302 && str_contains($reset['location'], 'login'), 'Successful reset redirects to login');

$resetRow = $pdo->query('SELECT * FROM password_reset_tokens ORDER BY id DESC LIMIT 1')->fetch();
check($resetRow !== false && $resetRow['used_at'] !== null, 'Reset token is marked as used');
$user = $pdo->query("SELECT password_hash FROM users WHERE username = 'admin'")->fetch();
check($user !== false && password_verify('NewPass123', (string) $user['password_hash']), 'New password hash is saved');

$loginCsrfPage = httpRequest('/login');
$loginCsrf = extractCsrf($loginCsrfPage['body']);
$login = httpRequest('/login', 'POST', [
    'csrf_token' => $loginCsrf,
    'username' => 'admin',
    'password' => 'NewPass123',
]);
check($login['status'] === 302 && str_contains($login['location'], 'dashboard'), 'Admin can log in with the new password');

$cookie = 'C:/Users/admin/AppData/Local/Temp/opencode/pos-work/cookies-forgot-password-old.txt';
@unlink($cookie);
$oldLoginPage = httpRequest('/login');
$oldLoginCsrf = extractCsrf($oldLoginPage['body']);
$oldLogin = httpRequest('/login', 'POST', [
    'csrf_token' => $oldLoginCsrf,
    'username' => 'admin',
    'password' => 'admin123',
]);
check($oldLogin['status'] === 200 && str_contains($oldLogin['body'], 'Invalid username or password'), 'Old password no longer works');

$cookie = 'C:/Users/admin/AppData/Local/Temp/opencode/pos-work/cookies-forgot-password-reuse.txt';
@unlink($cookie);
$reusePage = httpRequest('/reset-password?token=' . rawurlencode($token));
$reuseCsrf = extractCsrf($reusePage['body']);
$reuseCaptcha = captchaCode();
$reuse = httpRequest('/reset-password', 'POST', [
    'csrf_token' => $reuseCsrf,
    'token' => $token,
    'password' => 'Another123',
    'password_confirmation' => 'Another123',
    'captcha' => $reuseCaptcha,
]);
check($reuse['status'] === 200 && str_contains($reuse['body'], 'invalid or has expired'), 'Used reset link cannot be reused');

// Restore the shared test account so later suites can still log in.
$pdo->prepare('UPDATE users SET password_hash = ? WHERE username = ?')
    ->execute([password_hash('admin123', PASSWORD_DEFAULT), 'admin']);

echo "\n{$checks} checks, " . count($failures) . " failures\n";
if ($failures !== []) {
    echo "FAILURES:\n";
    foreach ($failures as $failure) {
        echo "- {$failure}\n";
    }
    exit(1);
}
echo "ALL CHECKS PASSED\n";
