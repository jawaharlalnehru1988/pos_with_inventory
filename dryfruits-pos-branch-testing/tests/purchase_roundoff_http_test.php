<?php
declare(strict_types=1);

/**
 * Purchase final-total round-off integration test.
 * Run while the PHP built-in server serves this copy on port 8105 with
 * DB_NAME=dryfruits_pos_reward_test.
 */

$baseUrl = 'http://127.0.0.1:8105/index.php?r=';
$testRoot = dirname(__DIR__);
$cookie = 'C:/Users/admin/AppData/Local/Temp/opencode/pos-work/cookies-purchase-roundoff.txt';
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
$marker = 'Purchase round-off test ' . date('His');
$ids = [];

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

function close(float $a, float $b): bool
{
    return abs($a - $b) <= 0.011;
}

/** @return array{status:int,headers:string,body:string,location:string} */
function httpRequest(string $route, string $method = 'GET', array $data = []): array
{
    global $baseUrl, $cookie;
    $ch = curl_init($baseUrl . preg_replace('/\?/', '&', $route, 1));
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_USERAGENT => 'PurchaseRoundOffTest/1.0',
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

/** @param array<string,mixed> $data */
function postAs(string $route, array $data): array
{
    global $csrf;
    $data['csrf_token'] = $csrf;
    return httpRequest($route, 'POST', $data);
}

function dbOne(string $sql, array $params = []): ?array
{
    global $pdo;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row ?: null;
}

function purchasePayload(string $notes, string $price): array
{
    return [
        'supplier_id' => 0,
        'purchase_date' => date('Y-m-d'),
        'place_of_supply' => 'KA',
        'gst_applicable' => '1',
        'bill_discount' => '0',
        'freight' => '0',
        'additional_charges' => '0',
        'notes' => $notes,
        'status' => 'draft',
        'items' => [[
            'product_id' => '1',
            'unit_id' => '2',
            'quantity' => '1',
            'unit_price' => $price,
            'discount_percent' => '0',
            'gst_percent' => '0',
            'price_inclusive' => '0',
        ]],
    ];
}

try {
    $loginPage = httpRequest('/login');
    $csrf = extractCsrf($loginPage['body']);
    check($csrf !== '', 'Login CSRF token loaded');
    $login = postAs('/login', ['username' => 'admin', 'password' => 'admin123']);
    check($login['status'] === 302, 'Admin login succeeds');

    $down = postAs('/purchases', purchasePayload($marker . ' down', '320.49'));
    check($down['status'] === 302 && preg_match('#purchases/(\d+)#', $down['location'], $match) === 1,
        'Purchase with 320.49 saves');
    $ids[] = (int) ($match[1] ?? 0);
    $downRow = dbOne('SELECT * FROM purchases WHERE id = ?', [$ids[0]]);
    check(close((float) ($downRow['total'] ?? 0), 320.0), 'Purchase 320.49 rounds down to 320');
    check(close((float) ($downRow['round_off'] ?? 9), -0.49), 'Purchase round-off stores -0.49');

    $up = postAs('/purchases', purchasePayload($marker . ' up', '320.50'));
    check($up['status'] === 302 && preg_match('#purchases/(\d+)#', $up['location'], $match) === 1,
        'Purchase with 320.50 saves');
    $ids[] = (int) ($match[1] ?? 0);
    $upRow = dbOne('SELECT * FROM purchases WHERE id = ?', [$ids[1]]);
    check(close((float) ($upRow['total'] ?? 0), 321.0), 'Purchase 320.50 rounds up to 321');
    check(close((float) ($upRow['round_off'] ?? 0), 0.50), 'Purchase round-off stores 0.50');
} catch (Throwable $exception) {
    $failures[] = 'Exception: ' . $exception->getMessage() . ' @ ' . $exception->getFile() . ':' . $exception->getLine();
}

echo "\nChecks: {$checks}, failures: " . count($failures) . "\n";
if ($failures) {
    foreach ($failures as $failure) {
        echo " - {$failure}\n";
    }
    exit(1);
}
echo "PASS - purchase final-total round-off verified.\n";
