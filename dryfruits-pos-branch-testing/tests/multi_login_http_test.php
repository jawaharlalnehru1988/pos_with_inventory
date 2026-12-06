<?php
declare(strict_types=1);

/**
 * HTTP coverage for per-user simultaneous login approval.
 * Run with DB_NAME=dryfruits_pos_multilogin_http_test while the app is served
 * on port 8108. No external services are contacted.
 */

putenv('DB_NAME=dryfruits_pos_multilogin_http_test');

$baseUrl = 'http://127.0.0.1:8108/index.php?r=';
$work = 'C:/Users/admin/AppData/Local/Temp/opencode/pos-work';
$cookies = [
    'admin1' => $work . '/cookies-multilogin-admin1.txt',
    'admin2' => $work . '/cookies-multilogin-admin2.txt',
    'branch1' => $work . '/cookies-multilogin-branch1.txt',
    'branch2' => $work . '/cookies-multilogin-branch2.txt',
];
foreach ($cookies as $cookie) {
    @unlink($cookie);
}

$testRoot = dirname(__DIR__);
$config = require $testRoot . '/config/database.php';
$dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['name']};charset={$config['charset']}";
$pdo = new PDO($dsn, $config['user'], $config['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$checks = 0;
$failures = [];
$csrfTokens = [];

function check(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    echo ($condition ? 'ok: ' : 'FAIL: ') . $message . "\n";
    if (!$condition) {
        $failures[] = $message;
    }
}

/** @return array{status:int,headers:string,body:string,location:string} */
function request(string $client, string $route, string $method = 'GET', array $data = []): array
{
    global $baseUrl, $cookies;
    $ch = curl_init($baseUrl . preg_replace('/\?/', '&', $route, 1));
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_COOKIEFILE => $cookies[$client],
        CURLOPT_COOKIEJAR => $cookies[$client],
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

function extractCsrf(string $body): string
{
    if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $body, $match)) {
        return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return '';
}

/** @param array<string,mixed> $data */
function postAs(string $client, string $route, array $data): array
{
    global $csrfTokens;
    $data['csrf_token'] = $csrfTokens[$client] ?? '';
    return request($client, $route, 'POST', $data);
}

function loginAs(string $client, string $username, string $password = 'admin123'): array
{
    global $csrfTokens;
    $page = request($client, '/login');
    $csrfTokens[$client] = extractCsrf($page['body']);
    if ($csrfTokens[$client] === '') {
        throw new RuntimeException("No CSRF token on login page for {$client}");
    }
    return postAs($client, '/login', ['username' => $username, 'password' => $password]);
}

function userId(string $username): int
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    return (int) $stmt->fetchColumn();
}

function userByUsername(string $username): array
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $row = $stmt->fetch();
    return is_array($row) ? $row : [];
}

function ensureUser(string $username, string $name, int $roleId, int $locationId): int
{
    global $pdo;
    $email = $username . '@example.test';
    $hash = password_hash('admin123', PASSWORD_DEFAULT);
    $pdo->prepare(
        'INSERT INTO users(name, username, email, phone, password_hash, role_id, location_id, status, allow_multiple_logins, created_at)
         VALUES(?,?,?,?,?,?,?,1,0,NOW())
         ON DUPLICATE KEY UPDATE
             name = VALUES(name), email = VALUES(email), password_hash = VALUES(password_hash),
             role_id = VALUES(role_id), location_id = VALUES(location_id), status = 1,
             allow_multiple_logins = 0'
    )->execute([$name, $username, $email, '9876500010', $hash, $roleId, $locationId]);
    return userId($username);
}

function activeSessions(int $userId): int
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM user_sessions WHERE user_id = ? AND logged_out_at IS NULL');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

function auditCount(string $action, int $userId): int
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM audit_logs WHERE action = ? AND user_id = ?');
    $stmt->execute([$action, $userId]);
    return (int) $stmt->fetchColumn();
}

function approvalAuditCount(string $action, int $targetUserId): int
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM audit_logs WHERE action = ? AND reference_id = ?');
    $stmt->execute([$action, (string) $targetUserId]);
    return (int) $stmt->fetchColumn();
}

/** @param array<string,mixed> $user */
function userFormPayload(array $user, int $allowMultiple): array
{
    return [
        'name' => (string) $user['name'],
        'username' => (string) $user['username'],
        'email' => (string) $user['email'],
        'phone' => (string) $user['phone'],
        'role_id' => (string) $user['role_id'],
        'location_id' => (string) ((int) ($user['location_id'] ?? 0)),
        'status' => '1',
        'password' => '',
        'allow_multiple_logins' => (string) $allowMultiple,
    ];
}

try {
    $loginPage = request('admin1', '/login');
    check($loginPage['status'] === 200, 'Multi-login HTTP login page renders');
    check(str_contains($loginPage['body'], 'name="csrf_token"'), 'Login page provides a CSRF token');

    $adminId = userId('admin');
    $branchAdminUsername = 'mlogin_admin';
    $staffUsername = 'mlogin_staff';
    $branchAdminId = ensureUser($branchAdminUsername, 'Multi-login Branch Admin', 6, 4);
    $billingId = ensureUser($staffUsername, 'Multi-login Branch Staff', 7, 4);
    check($adminId > 0 && $branchAdminId > 0 && $billingId > 0, 'Hub admin and branch users exist');

    check(loginAs('admin1', 'admin')['status'] === 302, 'Main owner first login succeeds');
    check(loginAs('admin2', 'admin')['status'] === 302, 'Main owner second login succeeds');
    check(activeSessions($adminId) === 2, 'Main owner has two active sessions without approval');

    check(loginAs('branch1', $branchAdminUsername)['status'] === 302, 'Branch admin first login succeeds');
    check(activeSessions($branchAdminId) === 1, 'Branch admin starts with one active session');

    $blocked = loginAs('branch2', $branchAdminUsername);
    check($blocked['status'] === 200, 'Unapproved branch admin second login is blocked');
    check(str_contains($blocked['body'], 'already signed in'), 'Blocked login explains the approval requirement');
    check(str_contains($blocked['body'], 'main administrator'), 'Blocked login identifies who can approve');
    check(activeSessions($branchAdminId) === 1, 'Blocked login does not create a second session');
    check(auditCount('login_blocked', $branchAdminId) === 1, 'Blocked login is audited');

    $ownForm = request('admin1', '/users/' . $adminId . '/edit');
    check($ownForm['status'] === 200, 'Main owner user form renders');
    check(str_contains($ownForm['body'], 'Always allowed (main shop owner)'), 'Main owner form shows the exemption');
    check(!str_contains($ownForm['body'], 'name="allow_multiple_logins"'), 'Main owner cannot toggle the approval checkbox');

    $editForm = request('admin1', '/users/' . $branchAdminId . '/edit');
    check($editForm['status'] === 200, 'Hub admin can open the branch admin edit form');
    check(str_contains($editForm['body'], 'name="allow_multiple_logins"'), 'Hub admin sees the multi-login approval checkbox');
    check(str_contains($editForm['body'], 'Allow multiple logins'), 'Approval control is labelled clearly');
    $csrfTokens['admin1'] = extractCsrf($editForm['body']);

    $approved = postAs('admin1', '/users/' . $branchAdminId . '/edit', userFormPayload(userByUsername($branchAdminUsername), 1));
    check($approved['status'] === 302, 'Hub admin saves multi-login approval');
    check((int) (userByUsername($branchAdminUsername)['allow_multiple_logins'] ?? 0) === 1, 'Approval flag is persisted');
    check(approvalAuditCount('multilogin.approve', $branchAdminId) >= 1, 'Approval change is audited');

    $secondLogin = loginAs('branch2', $branchAdminUsername);
    check($secondLogin['status'] === 302, 'Branch admin second login succeeds after approval');
    check(activeSessions($branchAdminId) === 2, 'Approved branch admin has two active sessions');

    $userList = request('admin1', '/users');
    check($userList['status'] === 200, 'User list renders after approval');
    check(str_contains($userList['body'], 'Multi-login approved'), 'User list shows the approval badge');
    check(str_contains($userList['body'], 'Active logins'), 'User list shows active session counts');

    $branchEdit = request('branch1', '/users/' . $billingId . '/edit');
    check($branchEdit['status'] === 200, 'Branch admin can open a branch staff edit form');
    check(!str_contains($branchEdit['body'], 'name="allow_multiple_logins"'), 'Branch admin cannot see the approval checkbox');
    $csrfTokens['branch1'] = extractCsrf($branchEdit['body']);
    $unauthorized = postAs('branch1', '/users/' . $billingId . '/edit', userFormPayload(userByUsername($staffUsername), 1));
    check($unauthorized['status'] === 302, 'Branch admin user update still saves ordinary fields');
    check((int) (userByUsername($staffUsername)['allow_multiple_logins'] ?? 0) === 0, 'Branch admin cannot grant multi-login approval');
    check(approvalAuditCount('multilogin.approve', $billingId) === 0, 'Unauthorized approval attempt is not audited as an approval');

    $dashboard = request('branch2', '/dashboard');
    check($dashboard['status'] === 200, 'Second branch session can use the app');
    $csrfTokens['branch2'] = extractCsrf($dashboard['body']);
    $logout = postAs('branch2', '/logout', []);
    check($logout['status'] === 302, 'Branch admin logout succeeds');
    check(activeSessions($branchAdminId) === 1, 'Logout leaves only the other approved session active');
} catch (Throwable $exception) {
    $failures[] = 'Unexpected exception: ' . $exception->getMessage();
    echo 'FAIL: Unexpected exception: ' . $exception->getMessage() . "\n";
}

echo "\nChecks: {$checks}, failures: " . count($failures) . "\n";
foreach ($failures as $failure) {
    echo " - {$failure}\n";
}
exit($failures === [] ? 0 : 1);
