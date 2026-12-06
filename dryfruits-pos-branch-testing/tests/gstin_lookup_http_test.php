<?php
declare(strict_types=1);

/**
 * GSTIN lookup settings, supplier form and purchase state HTTP test.
 * Run while the PHP built-in server serves this copy on port 8107 with
 * DB_NAME=dryfruits_pos_gstin_test.
 */

putenv('DB_NAME=dryfruits_pos_gstin_test');

$baseUrl = 'http://127.0.0.1:8107/index.php?r=';
$cookie = 'C:/Users/admin/AppData/Local/Temp/opencode/pos-work/cookies-gstin-http.txt';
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
$marker = 'GSTIN ' . date('His') . ' ' . random_int(100, 999);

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
function request(string $route, string $method = 'GET', array $data = []): array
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
function postAs(string $route, array $data): array
{
    global $csrf;
    $data['csrf_token'] = $csrf;
    return request($route, 'POST', $data);
}

function settingValue(string $key): string
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1');
    $stmt->execute([$key]);
    return (string) $stmt->fetchColumn();
}

try {
    $loginPage = request('/login');
    check($loginPage['status'] === 200, 'GSTIN lookup HTTP login page renders');
    $csrf = extractCsrf($loginPage['body']);
    check($csrf !== '', 'Login page renders a CSRF token');
    $login = postAs('/login', ['username' => 'admin', 'password' => 'admin123']);
    check($login['status'] === 302, 'Admin login succeeds for GSTIN lookup tests');

    $settingsPage = request('/settings/gst');
    check($settingsPage['status'] === 200, 'GST settings page renders');
    foreach (['gstin_lookup_enabled', 'gstin_lookup_url', 'gstin_lookup_api_key', 'gstin_lookup_auth_header',
        'gstin_lookup_auth_prefix', '{gstin}', 'Fetch supplier address from GSTIN'] as $needle) {
        check(str_contains($settingsPage['body'], $needle), "GST settings page contains: {$needle}");
    }

    $secret = 'lookup-secret-123456';
    $saved = postAs('/settings/gst', [
        'gst_enabled' => '1',
        'gst_inclusive_pricing' => '1',
        'shop_state_code' => 'KA',
        'gstin_lookup_enabled' => '1',
        'gstin_lookup_url' => 'https://api.example.test/gstin/{gstin}',
        'gstin_lookup_api_key' => $secret,
        'gstin_lookup_auth_header' => 'X-API-Key',
        'gstin_lookup_auth_prefix' => 'Bearer',
    ]);
    check($saved['status'] === 302, 'GST lookup provider settings save with a redirect');
    check(settingValue('gstin_lookup_enabled') === '1', 'GST lookup enabled flag is stored');
    check(settingValue('gstin_lookup_url') === 'https://api.example.test/gstin/{gstin}', 'GST lookup URL is stored');
    check(settingValue('gstin_lookup_auth_header') === 'X-API-Key', 'GST lookup auth header is stored');
    check(settingValue('gstin_lookup_auth_prefix') === 'Bearer', 'GST lookup auth prefix is stored');
    check(str_starts_with(settingValue('gstin_lookup_api_key'), 'ENC1:'), 'GST lookup API key is stored encrypted');
    check(!str_contains(settingValue('gstin_lookup_api_key'), $secret), 'Stored API key does not expose the plain secret');

    $maskedPage = request('/settings/gst');
    check(str_contains($maskedPage['body'], '••••••••123456'), 'GST settings page shows the masked API key');
    check(!str_contains($maskedPage['body'], $secret), 'GST settings page does not expose the plain API key');

    $badUrl = postAs('/settings/gst', [
        'gst_enabled' => '1',
        'gst_inclusive_pricing' => '1',
        'shop_state_code' => 'KA',
        'gstin_lookup_enabled' => '1',
        'gstin_lookup_url' => 'http://api.example.test/gstin/{gstin}',
        'gstin_lookup_api_key' => '••••••••123456',
        'gstin_lookup_auth_header' => 'X-API-Key',
        'gstin_lookup_auth_prefix' => 'Bearer',
    ]);
    check($badUrl['status'] === 200 && str_contains($badUrl['body'], 'HTTPS address'), 'Insecure provider URL is rejected');
    check(settingValue('gstin_lookup_url') === 'https://api.example.test/gstin/{gstin}', 'Rejected URL does not overwrite the saved URL');

    $supplierForm = request('/suppliers/create');
    check($supplierForm['status'] === 200, 'Supplier form renders');
    foreach (['id="supplierGstin"', 'id="supplierGstinFetch"', 'id="supplierGstinStatus"',
        'id="supplierState"', 'id="supplierStateCode"', 'id="supplierCity"', 'id="supplierPincode"',
        'name="city"', 'name="pincode"', 'suppliers/gstin-lookup', 'Address fetched. Review and save the supplier.'] as $needle) {
        check(str_contains($supplierForm['body'], $needle), "Supplier form contains: {$needle}");
    }

    $phone = '9' . str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT);
    $supplierSave = postAs('/suppliers', [
        'name' => $marker . ' Supplier',
        'phone' => $phone,
        'whatsapp_opt_in' => '1',
        'email' => '',
        'gstin' => '33AGTPP2979G2ZR',
        'state' => 'Tamil Nadu',
        'state_code' => 'TN',
        'city' => 'Kancheepuram',
        'pincode' => '631501',
        'address' => 'NO.29C, Karukinil Amarnthaval Koil Street',
        'opening_balance' => '0',
        'status' => '1',
    ]);
    check($supplierSave['status'] === 302, 'Supplier with city and pincode saves with a redirect');
    $supplierStmt = $pdo->prepare('SELECT * FROM suppliers WHERE phone = ? LIMIT 1');
    $supplierStmt->execute([$phone]);
    $supplier = $supplierStmt->fetch();
    check(is_array($supplier), 'Supplier record is found after save');
    check(($supplier['city'] ?? '') === 'Kancheepuram', 'Supplier city is persisted');
    check(($supplier['pincode'] ?? '') === '631501', 'Supplier pincode is persisted');
    $supplierId = (int) ($supplier['id'] ?? 0);

    $csrfFailure = request('/suppliers/gstin-lookup', 'POST', [
        'csrf_token' => 'invalid-token',
        'gstin' => '33AGTPP2979G2ZR',
    ]);
    check($csrfFailure['status'] === 419, 'GSTIN lookup rejects an invalid CSRF token');
    check(str_contains($csrfFailure['body'], 'Invalid CSRF token'), 'GSTIN lookup CSRF failure is JSON');

    $invalid = postAs('/suppliers/gstin-lookup', ['gstin' => 'BADGSTIN']);
    check($invalid['status'] === 422, 'Invalid GSTIN lookup returns HTTP 422');
    $invalidJson = json_decode($invalid['body'], true);
    check(is_array($invalidJson) && ($invalidJson['ok'] ?? null) === false, 'Invalid GSTIN lookup returns ok=false');
    check(str_contains($invalid['body'], 'valid 15-character GSTIN'), 'Invalid GSTIN error is returned to the form');

    $pdo->prepare("UPDATE settings SET setting_value = '0' WHERE setting_key = 'gstin_lookup_enabled'")->execute();
    $unconfigured = postAs('/suppliers/gstin-lookup', ['gstin' => '33AGTPP2979G2ZR']);
    check($unconfigured['status'] === 422, 'Unconfigured lookup returns HTTP 422 without contacting a provider');
    check(str_contains($unconfigured['body'], 'not configured'), 'Unconfigured lookup error is returned to the form');

    $purchaseForm = request('/purchases/create');
    check($purchaseForm['status'] === 200, 'Purchase form renders');
    check(str_contains($purchaseForm['body'], 'data-supplier-state="33"'), 'Purchase form exposes the supplier GSTIN state code');
    check(str_contains($purchaseForm['body'], 'data-supplier-gstin="33AGTPP2979G2ZR"'), 'Purchase form exposes the supplier GSTIN');
    check(str_contains($purchaseForm['body'], "id=\"purchaseSupplier\""), 'Purchase form supplier selector has a stable id');
    check(str_contains($purchaseForm['body'], "id=\"purchaseState\""), 'Purchase form state field has a stable id');
    check(str_contains($purchaseForm['body'], "option.dataset.supplierState"), 'Purchase form applies supplier state on selection');

    $purchase = postAs('/purchases', [
        'supplier_id' => (string) $supplierId,
        'supplier_bill_no' => $marker,
        'purchase_date' => date('Y-m-d'),
        'place_of_supply' => 'KA',
        'gst_applicable' => '1',
        'bill_discount' => '0',
        'freight' => '0',
        'additional_charges' => '0',
        'notes' => $marker . ' purchase',
        'status' => 'draft',
        'items' => [[
            'product_id' => '1',
            'unit_id' => '2',
            'quantity' => '1',
            'unit_price' => '100.00',
            'discount_percent' => '0',
            'gst_percent' => '5',
            'price_inclusive' => '0',
        ]],
    ]);
    check($purchase['status'] === 302, 'Purchase with a GSTIN supplier saves with a redirect');
    $purchaseStmt = $pdo->prepare('SELECT place_of_supply, gst_mode FROM purchases WHERE notes = ? LIMIT 1');
    $purchaseStmt->execute([$marker . ' purchase']);
    $purchaseRow = $purchaseStmt->fetch();
    check(is_array($purchaseRow), 'Purchase record is found after save');
    check(($purchaseRow['place_of_supply'] ?? '') === '33', 'Supplier GSTIN state 33 replaces the shop state KA');
    check(($purchaseRow['gst_mode'] ?? '') === 'inter', 'Purchase uses inter-state GST for supplier state 33');
} catch (Throwable $exception) {
    $failures[] = 'Unexpected exception: ' . $exception->getMessage();
    echo 'FAIL: Unexpected exception: ' . $exception->getMessage() . "\n";
}

echo "\nChecks: {$checks}, failures: " . count($failures) . "\n";
foreach ($failures as $failure) {
    echo " - {$failure}\n";
}
exit($failures === [] ? 0 : 1);
