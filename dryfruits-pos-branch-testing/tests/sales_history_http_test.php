<?php
declare(strict_types=1);

/**
 * Sales history page integration test.
 * Run while the PHP built-in server serves this copy on port 8110 with
 * DB_NAME=dryfruits_pos_reward_test.
 */

putenv('DB_NAME=dryfruits_pos_reward_test');

$baseUrl = 'http://127.0.0.1:8110/index.php?r=';
$testRoot = dirname(__DIR__);
$cookie = 'C:/Users/admin/AppData/Local/Temp/opencode/pos-work/cookies-sales-history.txt';
@unlink($cookie);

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

try {
    $loginPage = httpRequest('/login');
    $csrf = extractCsrf($loginPage['body']);
    check($csrf !== '', 'Login CSRF token loaded');
    $login = httpRequest('/login', 'POST', [
        'csrf_token' => $csrf,
        'username' => 'admin',
        'password' => 'admin123',
    ]);
    check($login['status'] === 302, 'Admin login succeeds');

    $page = httpRequest('/sales?period=all');
    check($page['status'] === 200, 'Sales history page renders');
    foreach ([
        'Sale Invoices', 'Filter by', 'All Users', 'Total Sales Amount',
        'Total Loyalty Points Rewarded', 'Total Discount Redeemed',
        'Transactions', 'Payment Type', 'Balance', 'sales-history-table',
        'exportSalesCsv', 'Add sale',
    ] as $text) {
        check(str_contains($page['body'], $text), "Sales history contains: {$text}");
    }

    $total = (float) $pdo->query(
        "SELECT COALESCE(SUM(total), 0) FROM sales WHERE deleted_at IS NULL AND status = 'completed'"
    )->fetchColumn();
    check(str_contains($page['body'], 'Rs ' . number_format($total, 2)), 'Summary total matches completed sales');

    foreach (['Date', 'Invoice no.', 'Party Name', 'Transaction', 'Status', 'Actions'] as $column) {
        check(str_contains($page['body'], '<th>' . $column . '</th>')
            || str_contains($page['body'], '<th class="text-end">' . $column . '</th>'),
            "Transactions table has column: {$column}");
    }

    $credit = httpRequest('/sales?period=all&payment_status=credit');
    check($credit['status'] === 200, 'Pay-later filter renders');
    check(str_contains($credit['body'], 'table-warning'), 'Pay-later rows remain highlighted');

    $empty = httpRequest('/sales?period=custom&from=2099-01-01&to=2099-01-31');
    check($empty['status'] === 200 && str_contains($empty['body'], 'No sales found for the selected filters.'),
        'Custom date filter hides out-of-range sales');
    check(str_contains($empty['body'], 'Rs 0.00'), 'Summary resets to zero for an empty date range');

    $userFilter = httpRequest('/sales?period=all&user_id=999999');
    check($userFilter['status'] === 200 && str_contains($userFilter['body'], 'No sales found for the selected filters.'),
        'User filter excludes unknown users');
} catch (Throwable $exception) {
    $failures[] = 'Exception: ' . $exception->getMessage();
}

echo "\nChecks: {$checks}, failures: " . count($failures) . "\n";
foreach ($failures as $failure) {
    echo " - {$failure}\n";
}
if ($failures === []) {
    echo "PASS - sales history page verified.\n";
    exit(0);
}
exit(1);
