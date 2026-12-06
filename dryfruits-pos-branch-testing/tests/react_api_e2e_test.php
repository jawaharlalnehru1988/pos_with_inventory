<?php
declare(strict_types=1);

/**
 * End-to-end integration test for the React SPA and all /api/v1/* endpoints.
 * Run inside Docker: docker exec dryfruits-pos-app php /var/www/html/tests/react_api_e2e_test.php
 */

$base = getenv('TEST_BASE_URL') ?: 'http://127.0.0.1';
$cookieFile = tempnam(sys_get_temp_dir(), 'dfp_e2e_');
$passed = 0;
$failed = 0;

function check(bool $cond, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

function httpRequest(string $method, string $path, ?array $body = null, string $csrf = ''): array
{
    global $base, $cookieFile;
    $ch = curl_init($base . $path);
    $headers = ['Accept: application/json'];
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        $headers[] = 'Content-Type: application/json';
        if ($csrf !== '') {
            $headers[] = 'X-CSRF-Token: ' . $csrf;
        }
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body ?? []));
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode($raw, true);
    return ['status' => $status, 'raw' => $raw, 'json' => is_array($json) ? $json : null];
}

// 1. Auth bootstrap & security checks
$me0 = httpRequest('GET', '/api/v1/auth/me');
check($me0['status'] === 200 && ($me0['json']['authenticated'] ?? true) === false, 'GET /api/v1/auth/me unauthenticated');
$csrf = (string) ($me0['json']['csrf_token'] ?? '');
check($csrf !== '', 'CSRF token issued');

$badCsrf = httpRequest('POST', '/api/v1/auth/login', ['username' => 'admin', 'password' => 'admin123'], 'invalid-token');
check($badCsrf['status'] === 403, 'POST rejects invalid CSRF token with 403', 'got ' . $badCsrf['status']);

$badLogin = httpRequest('POST', '/api/v1/auth/login', ['username' => 'admin', 'password' => 'wrongpass'], $csrf);
check($badLogin['status'] === 401, 'Invalid login returns 401', 'got ' . $badLogin['status']);

$goodLogin = httpRequest('POST', '/api/v1/auth/login', ['username' => 'admin', 'password' => 'admin123'], $csrf);
check($goodLogin['status'] === 200 && ($goodLogin['json']['ok'] ?? false) === true, 'Valid admin login succeeds');
$csrf = (string) ($goodLogin['json']['csrf_token'] ?? $csrf);

$me1 = httpRequest('GET', '/api/v1/auth/me');
check(($me1['json']['authenticated'] ?? false) === true && ($me1['json']['user']['username'] ?? '') === 'admin', 'Authenticated /api/v1/auth/me returns user & permissions');
$csrf = (string) ($me1['json']['csrf_token'] ?? $csrf);

// 2. Dashboard (Overview & Daily)
$dash = httpRequest('GET', '/api/v1/dashboard');
check($dash['status'] === 200 && is_array($dash['json']['data']['stats'] ?? null) && is_array($dash['json']['data']['mix'] ?? null), 'GET /api/v1/dashboard returns stats & mix');
$dashDaily = httpRequest('GET', '/api/v1/dashboard?mode=daily');
check($dashDaily['status'] === 200 && ($dashDaily['json']['data']['daily_only'] ?? false) === true, 'GET /api/v1/dashboard?mode=daily works');

// 3. Products CRUD + Phase 16-19 pricing + blank SKU
$prodList = httpRequest('GET', '/api/v1/products');
check($prodList['status'] === 200 && count($prodList['json']['data']['products'] ?? []) >= 1, 'GET /api/v1/products returns product list');

$testName = 'E2E Test Cashew ' . time();
$created = httpRequest('POST', '/api/v1/products', [
    'name' => $testName,
    'sku' => '',
    'barcode_mode' => 'auto',
    'base_unit_id' => 1,
    'gst_percent' => 5,
    'purchase_price' => 1000,
    'retail_price' => 0,
    'retail_price_manual' => 0,
    'status' => 1,
], $csrf);
$prodId = (int) ($created['json']['data']['id'] ?? 0);
check($created['status'] === 201 && $prodId > 0, 'POST /api/v1/products creates product with blank SKU', $created['raw']);
check((float) ($created['json']['data']['retail_price'] ?? 0) === 1250.0, 'Auto-pricing sets retail=1250 for purchase=1000 (25% hike)');
check((float) ($created['json']['data']['mrp'] ?? 0) === 1250.0, 'MRP matches retail price');

// Manual retail preserved when purchase stays same/lower, recalculated on increase
$upd1 = httpRequest('POST', "/api/v1/products/{$prodId}", [
    'name' => $testName,
    'sku' => '',
    'barcode_mode' => 'custom',
    'barcode' => (string) ($created['json']['data']['barcode'] ?? ''),
    'base_unit_id' => 1,
    'gst_percent' => 5,
    'purchase_price' => 950,
    'retail_price' => 1300,
    'retail_price_manual' => 1,
    'status' => 1,
], $csrf);
check($upd1['status'] === 200 && (float) ($upd1['json']['data']['retail_price'] ?? 0) === 1300.0, 'Manual retail preserved when purchase decreases');

$upd2 = httpRequest('POST', "/api/v1/products/{$prodId}", [
    'name' => $testName,
    'sku' => '',
    'barcode_mode' => 'custom',
    'barcode' => (string) ($created['json']['data']['barcode'] ?? ''),
    'base_unit_id' => 1,
    'gst_percent' => 5,
    'purchase_price' => 1200,
    'retail_price' => 1300,
    'retail_price_manual' => 1,
    'status' => 1,
], $csrf);
check($upd2['status'] === 200 && (float) ($upd2['json']['data']['retail_price'] ?? 0) === 1500.0, 'Retail recalculates to 1500 when purchase increases to 1200');

$del = httpRequest('POST', "/api/v1/products/{$prodId}/delete", [], $csrf);
check($del['status'] === 200 && ($del['json']['ok'] ?? false) === true, 'POST /api/v1/products/{id}/delete cleans up test product');

// 4. POS init + hold bill + discard hold
$posInit = httpRequest('GET', '/api/v1/pos/init');
check($posInit['status'] === 200 && !empty($posInit['json']['data']['bill_number_preview']), 'GET /api/v1/pos/init returns bill preview & catalog');

$holdRes = httpRequest('POST', '/api/v1/pos/sales', [
    'sale_type' => 'retail',
    'gst_applicable' => '1',
    'hold' => true,
    'items' => [['product_id' => 1, 'unit_id' => 1, 'quantity' => 1, 'unit_price' => 100, 'discount_percent' => 0, 'gst_percent' => '5', 'price_inclusive' => 1]],
    'payments' => [],
], $csrf);
$holdId = (int) ($holdRes['json']['data']['sale_id'] ?? 0);
check($holdRes['status'] === 201 && $holdId > 0, 'POST /api/v1/pos/sales holds a bill', $holdRes['raw']);

if ($holdId > 0) {
    $discard = httpRequest('POST', "/api/v1/sales/{$holdId}/discard-hold", [], $csrf);
    check($discard['status'] === 200 && ($discard['json']['ok'] ?? false) === true, 'POST /api/v1/sales/{id}/discard-hold cleans up held bill');
}

// 5. All Phase 3 & Phase 4 & Complete Coverage GET endpoints
$getEndpoints = [
    '/api/v1/master-data',
    '/api/v1/customers',
    '/api/v1/suppliers',
    '/api/v1/stock/overview',
    '/api/v1/stock/transfers',
    '/api/v1/barcodes',
    '/api/v1/purchases',
    '/api/v1/purchases/init',
    '/api/v1/purchase-extras',
    '/api/v1/sales',
    '/api/v1/sales/held',
    '/api/v1/sales-extras',
    '/api/v1/finance',
    '/api/v1/accounting',
    '/api/v1/gst-returns',
    '/api/v1/financial-year',
    '/api/v1/admin/overview',
    '/api/v1/hr',
    '/api/v1/system',
    '/api/v1/settings',
];
foreach ($getEndpoints as $ep) {
    $r = httpRequest('GET', $ep);
    check($r['status'] === 200 && ($r['json']['ok'] ?? false) === true, "GET {$ep}");
}

// 6. All 12 Report Types
$reportTypes = [
    'sales', 'retail', 'wholesale', 'purchases', 'products', 'profit',
    'inventory', 'gst', 'expenses', 'customer_outstanding', 'supplier_outstanding', 'cash_flow',
];
foreach ($reportTypes as $rt) {
    $r = httpRequest('GET', "/api/v1/reports?type={$rt}");
    check($r['status'] === 200 && ($r['json']['ok'] ?? false) === true, "GET /api/v1/reports?type={$rt}");
}

// 7. All React SPA routes return HTTP 200 with index.html
$spaRoutes = [
    '/app/', '/app/login', '/app/dashboard', '/app/dashboard/daily', '/app/pos',
    '/app/sales', '/app/hold-bills', '/app/quotations', '/app/sales-returns',
    '/app/credit-notes', '/app/customer-payments', '/app/reward-claims',
    '/app/products', '/app/master-data', '/app/barcodes', '/app/stock', '/app/transfers',
    '/app/purchases', '/app/purchases/new', '/app/purchase-extras',
    '/app/customers', '/app/suppliers', '/app/finance', '/app/accounting',
    '/app/reports', '/app/gst-returns', '/app/financial-year',
    '/app/admin', '/app/branches', '/app/hr-system', '/app/settings',
];
foreach ($spaRoutes as $route) {
    $r = httpRequest('GET', $route);
    check($r['status'] === 200 && str_contains($r['raw'], '<div id="root">'), "SPA {$route} serves React app");
}

// 8. Logout
$logout = httpRequest('POST', '/api/v1/auth/logout', [], $csrf);
check($logout['status'] === 200 && ($logout['json']['ok'] ?? false) === true, 'POST /api/v1/auth/logout succeeds');

@unlink($cookieFile);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
