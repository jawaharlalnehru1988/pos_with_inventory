<?php
declare(strict_types=1);

/**
 * HTTP coverage for self-service password changes.
 * Run with DB_NAME=dryfruits_pos_change_password_http_test while the app is
 * served on port 8112. No external services are contacted.
 */

putenv('DB_NAME=dryfruits_pos_change_password_http_test');

$baseUrl = 'http://127.0.0.1:8112/index.php?r=';
$cookie = 'C:/Users/admin/AppData/Local/Temp/opencode/pos-work/cookies-change-password.txt';
@unlink($cookie);

$testRoot = dirname(__DIR__);
$config = require $testRoot . '/config/database.php';
$dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['name']};charset={$config['charset']}";
$pdo = new PDO($dsn, $config['user'], $config['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$checks = 0;
$failures = [];
$csrf = '';

function check(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    echo ($condition ? 'ok: ' : 'FAIL: ') . $message . "\n";
    if (!$condition) {
        $failures[] = $message;
    }
}

function extractCsrf(string $body): string
{
    if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $body, $match)) {
        return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return '';
}

/** @return array{status:int,headers:string,body:string,location:string} */
function request(string $route, string $method = 'GET', array $data = [], bool $withCsrf = false): array
{
    global $baseUrl, $cookie, $csrf;
    if ($withCsrf) {
        $data['csrf_token'] = $csrf;
    }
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
        'headers' => $headers,
        'body' => substr((string) $response, $headerSize),
        'location' => preg_match('/^Location:\s*(.+)$/mi', $headers, $match) ? trim($match[1]) : '',
    ];
}

/** @return array{status:int,headers:string,body:string,location:string} */
function loadForm(string $route): array
{
    global $csrf;
    $response = request($route);
    $csrf = extractCsrf($response['body']);
    return $response;
}

function loginAs(string $username, string $password): array
{
    loadForm('/login');
    return request('/login', 'POST', ['username' => $username, 'password' => $password], true);
}

function userId(string $username): int
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    return (int) $stmt->fetchColumn();
}

function ensureUser(string $username, string $name, int $roleId, int $locationId): int
{
    global $pdo;
    $hash = password_hash('admin123', PASSWORD_DEFAULT);
    $pdo->prepare(
        'INSERT INTO users(name, username, email, phone, password_hash, role_id, location_id, status, allow_multiple_logins, created_at)
         VALUES(?,?,?,?,?,?,?,1,0,NOW())
         ON DUPLICATE KEY UPDATE
             name = VALUES(name), email = VALUES(email), password_hash = VALUES(password_hash),
             role_id = VALUES(role_id), location_id = VALUES(location_id), status = 1,
             allow_multiple_logins = 0'
    )->execute([$name, $username, $username . '@example.test', '9876500010', $hash, $roleId, $locationId]);
    return userId($username);
}

function hashFor(string $username): string
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    return (string) $stmt->fetchColumn();
}

function auditCount(string $action, int $userId): int
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM audit_logs WHERE action = ? AND user_id = ?');
    $stmt->execute([$action, $userId]);
    return (int) $stmt->fetchColumn();
}

function logoutNow(): array
{
    loadForm('/dashboard');
    return request('/logout', 'POST', [], true);
}

try {
    $guest = request('/account/change-password');
    check($guest['status'] === 302, 'Change-password page requires login');
    check(str_contains($guest['location'], 'login'), 'Guest is redirected to the login page');

    $roles = [
        ['username' => 'admin', 'label' => 'hub Administrator', 'name' => 'Administrator', 'role_id' => 1, 'location_id' => 0],
        ['username' => 'blr_admin', 'label' => 'Branch Admin', 'name' => 'Bangalore Branch Admin', 'role_id' => 6, 'location_id' => 4],
        ['username' => 'blr_billing', 'label' => 'Branch Billing', 'name' => 'Bangalore Branch Billing', 'role_id' => 7, 'location_id' => 4],
    ];

    foreach ($roles as $role) {
        $username = $role['username'];
        $label = $role['label'];
        $userId = $username === 'admin'
            ? userId($username)
            : ensureUser($username, $role['name'], $role['role_id'], $role['location_id']);
        $beforeHash = hashFor($username);
        $beforeAudit = auditCount('password_changed', $userId);

        check($userId > 0, "{$label} test user exists");
        check(loginAs($username, 'admin123')['status'] === 302, "{$label} can log in");

        $form = loadForm('/account/change-password');
        check($form['status'] === 200, "{$label} can open Change Password");
        check(str_contains($form['body'], 'name="current_password"'), "{$label} form asks for current password");
        check(str_contains($form['body'], 'name="new_password"'), "{$label} form asks for new password");
        check(str_contains($form['body'], 'name="new_password_confirmation"'), "{$label} form asks for confirmation");
        check($csrf !== '', "{$label} form provides a CSRF token");

        $wrong = request('/account/change-password', 'POST', [
            'current_password' => 'wrong-password',
            'new_password' => 'NewPass123!',
            'new_password_confirmation' => 'NewPass123!',
        ], true);
        check($wrong['status'] === 200, "{$label} wrong current password is rejected");
        check(str_contains($wrong['body'], 'Current password is incorrect.'), "{$label} wrong current password has a clear message");
        check(hashFor($username) === $beforeHash, "{$label} wrong current password leaves hash unchanged");

        $short = request('/account/change-password', 'POST', [
            'current_password' => 'admin123',
            'new_password' => 'short',
            'new_password_confirmation' => 'short',
        ], true);
        check($short['status'] === 200, "{$label} short new password is rejected");
        check(str_contains($short['body'], 'at least 8 characters'), "{$label} short new password has a clear message");
        check(hashFor($username) === $beforeHash, "{$label} short new password leaves hash unchanged");

        $mismatch = request('/account/change-password', 'POST', [
            'current_password' => 'admin123',
            'new_password' => 'NewPass123!',
            'new_password_confirmation' => 'OtherPass123!',
        ], true);
        check($mismatch['status'] === 200, "{$label} mismatched confirmation is rejected");
        check(str_contains($mismatch['body'], 'do not match'), "{$label} mismatch has a clear message");
        check(hashFor($username) === $beforeHash, "{$label} mismatch leaves hash unchanged");

        $noCsrf = request('/account/change-password', 'POST', [
            'current_password' => 'admin123',
            'new_password' => 'NewPass123!',
            'new_password_confirmation' => 'NewPass123!',
        ], false);
        check($noCsrf['status'] === 419, "{$label} missing CSRF token is rejected");
        check(hashFor($username) === $beforeHash, "{$label} missing CSRF token leaves hash unchanged");

        $changed = request('/account/change-password', 'POST', [
            'current_password' => 'admin123',
            'new_password' => 'NewPass123!',
            'new_password_confirmation' => 'NewPass123!',
        ], true);
        $changedHash = hashFor($username);
        check($changed['status'] === 302, "{$label} valid password change redirects");
        check($changedHash !== $beforeHash, "{$label} password hash changes");
        check(password_verify('NewPass123!', $changedHash), "{$label} new password is stored");
        check(auditCount('password_changed', $userId) === $beforeAudit + 1, "{$label} password change is audited");

        check(logoutNow()['status'] === 302, "{$label} logs out after the change");
        $oldLogin = loginAs($username, 'admin123');
        check($oldLogin['status'] === 200, "{$label} old password no longer logs in");
        check(str_contains($oldLogin['body'], 'Invalid username or password.'), "{$label} old password shows the invalid-login message");
        check(loginAs($username, 'NewPass123!')['status'] === 302, "{$label} new password logs in");

        $restoreForm = loadForm('/account/change-password');
        check($restoreForm['status'] === 200, "{$label} can reopen Change Password with the new password");
        $restored = request('/account/change-password', 'POST', [
            'current_password' => 'NewPass123!',
            'new_password' => 'admin123',
            'new_password_confirmation' => 'admin123',
        ], true);
        check($restored['status'] === 302, "{$label} password is restored to admin123");
        check(password_verify('admin123', hashFor($username)), "{$label} restored hash verifies admin123");
        check(logoutNow()['status'] === 302, "{$label} final logout succeeds");
    }
} catch (Throwable $exception) {
    $failures[] = 'Unexpected exception: ' . $exception->getMessage();
    echo 'FAIL: Unexpected exception: ' . $exception->getMessage() . "\n";
}

@unlink($cookie);

echo "\nChecks: {$checks}, failures: " . count($failures) . "\n";
foreach ($failures as $failure) {
    echo " - {$failure}\n";
}
exit($failures === [] ? 0 : 1);
