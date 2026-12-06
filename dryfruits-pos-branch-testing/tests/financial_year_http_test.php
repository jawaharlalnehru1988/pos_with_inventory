<?php
declare(strict_types=1);

/**
 * HTTP coverage for financial-year change and carry-forward.
 * Run with DB_NAME=dryfruits_pos_fy_http_test while the app is served on port 8109.
 */

putenv('DB_NAME=dryfruits_pos_fy_http_test');

$baseUrl = 'http://127.0.0.1:8109/index.php?r=';
$work = 'C:/Users/admin/AppData/Local/Temp/opencode/pos-work';
$cookies = [
    'admin' => $work . '/cookies-fy-admin.txt',
    'branch' => $work . '/cookies-fy-branch.txt',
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
    global $csrfTokens, $cookies;
    @unlink($cookies[$client]);
    $page = request($client, '/login');
    $csrfTokens[$client] = extractCsrf($page['body']);
    if ($csrfTokens[$client] === '') {
        throw new RuntimeException("No CSRF token on login page for {$client}");
    }
    return postAs($client, '/login', ['username' => $username, 'password' => $password]);
}

function dbValue(string $sql, array $params = []): string
{
    global $pdo;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (string) $stmt->fetchColumn();
}

function ensureUser(string $username, int $roleId, int $locationId): int
{
    global $pdo;
    $pdo->prepare(
        'INSERT INTO users(name, username, email, password_hash, role_id, location_id, status, allow_multiple_logins, created_at)
         VALUES(?,?,?,?,?,?,1,0,NOW())
         ON DUPLICATE KEY UPDATE
             name = VALUES(name), email = VALUES(email), password_hash = VALUES(password_hash),
             role_id = VALUES(role_id), location_id = VALUES(location_id), status = 1,
             allow_multiple_logins = 0'
    )->execute([
        'FY Branch Admin',
        $username,
        $username . '@example.test',
        password_hash('admin123', PASSWORD_DEFAULT),
        $roleId,
        $locationId,
    ]);
    return (int) dbValue('SELECT id FROM users WHERE username = ? LIMIT 1', [$username]);
}

try {
    $loginPage = request('admin', '/login');
    check($loginPage['status'] === 200, 'Financial-year HTTP login page renders');
    check(extractCsrf($loginPage['body']) !== '', 'Login page provides a CSRF token');

    check(loginAs('admin', 'admin')['status'] === 302, 'Administrator login succeeds');

    $pdo->prepare(
        'INSERT INTO suppliers(id, name, opening_balance, balance, status) VALUES(91, ?, 100.00, 425.00, 1)
         ON DUPLICATE KEY UPDATE name = VALUES(name), opening_balance = 100.00, balance = 425.00, status = 1'
    )->execute(['FY HTTP Supplier']);

    $page = request('admin', '/settings/financial-year');
    check($page['status'] === 200, 'Financial-year settings page opens for the administrator');
    check(str_contains($page['body'], 'Current financial year'), 'Current FY details are shown');
    check(str_contains($page['body'], 'Balances that will be carried forward'), 'Carry-forward preview is shown');
    check(str_contains($page['body'], 'name="confirm"'), 'Confirmation checkbox is present');

    $invalidCsrf = request('admin', '/settings/financial-year/change', 'POST', ['confirm' => 1]);
    check($invalidCsrf['status'] === 419, 'Financial-year change rejects a missing CSRF token');

    $branchId = ensureUser('fy_branch_admin', 6, 4);
    check(loginAs('branch', 'fy_branch_admin')['status'] === 302, 'Branch admin login succeeds');
    $branchPage = request('branch', '/settings/financial-year');
    check($branchPage['status'] === 403, 'Branch admin cannot open the financial-year setting');
    $branchPost = postAs('branch', '/settings/financial-year/change', ['confirm' => 1]);
    check($branchPost['status'] === 403, 'Branch admin cannot change the financial year');
    check(dbValue('SELECT COUNT(*) FROM audit_logs WHERE action = "financial_year.changed" AND user_id = ?', [$branchId]) === '0', 'Unauthorized attempt is not audited as a change');

    $supportStart = postAs('admin', '/branches/4/support', ['reason' => 'FY settings check']);
    check($supportStart['status'] === 302, 'Hub administrator can enter branch support mode');
    $supportPage = request('admin', '/settings/financial-year');
    check($supportPage['status'] === 403, 'Financial-year setting is blocked during branch support');
    $supportStop = postAs('admin', '/branches/support/stop', []);
    check($supportStop['status'] === 302, 'Branch support mode can be closed');

    $beforeYears = (int) dbValue('SELECT COUNT(*) FROM financial_years');
    $beforeId = (int) dbValue('SELECT id FROM financial_years ORDER BY start_date DESC LIMIT 1');
    $nextStart = date('Y-m-d', strtotime((string) dbValue('SELECT end_date FROM financial_years WHERE id = ?', [$beforeId]) . ' +1 day'));

    $missingConfirm = postAs('admin', '/settings/financial-year/change', []);
    check($missingConfirm['status'] === 302, 'Missing confirmation redirects back without changing FY');
    check((int) dbValue('SELECT COUNT(*) FROM financial_years') === $beforeYears, 'Missing confirmation does not create a new FY');

    $change = postAs('admin', '/settings/financial-year/change', ['confirm' => 1]);
    check($change['status'] === 302, 'Confirmed FY change redirects');
    check(str_contains($change['location'], 'settings/financial-year'), 'Redirect returns to the financial-year page');
    check((int) dbValue('SELECT COUNT(*) FROM financial_years') === $beforeYears + 1, 'Financial-year change creates exactly one new FY');
    check(dbValue('SELECT start_date FROM financial_years WHERE id = (SELECT CAST(setting_value AS UNSIGNED) FROM settings WHERE setting_key = "current_financial_year_id")') === $nextStart, 'New FY starts the day after the old FY ends');
    check(dbValue('SELECT opening_balance FROM suppliers WHERE id = 91') === '425.00', 'Supplier closing balance became the new opening balance');
    check(dbValue('SELECT balance FROM suppliers WHERE id = 91') === '425.00', 'Supplier outstanding balance was preserved');
    check(dbValue('SELECT opening_balance FROM financial_year_balances WHERE financial_year_id = (SELECT CAST(setting_value AS UNSIGNED) FROM settings WHERE setting_key = "current_financial_year_id") AND entity_type = "supplier" AND entity_id = 91') === '425.00', 'New FY opening snapshot is stored');
    check((int) dbValue('SELECT COUNT(*) FROM audit_logs WHERE action = "financial_year.changed"') === 1, 'Successful change is audited once');

    $ledger = request('admin', '/supplier-ledger?supplier_id=91');
    check($ledger['status'] === 200, 'Supplier ledger opens after rollover');
    check(str_contains($ledger['body'], 'Opening Balance'), 'Supplier ledger displays the carried opening balance');
    check(str_contains($ledger['body'], '425.00'), 'Carried opening balance amount is visible');
} catch (Throwable $exception) {
    $failures[] = 'Unexpected exception: ' . $exception->getMessage();
    echo 'FAIL: Unexpected exception: ' . $exception->getMessage() . "\n";
}

echo "\nChecks: {$checks}, failures: " . count($failures) . "\n";
foreach ($failures as $failure) {
    echo " - {$failure}\n";
}
exit($failures === [] ? 0 : 1);
