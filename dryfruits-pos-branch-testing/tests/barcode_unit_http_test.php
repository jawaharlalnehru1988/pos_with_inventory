<?php
declare(strict_types=1);

/**
 * Barcode management / additional-unit integration test.
 * Run while PHP built-in server serves this copy on port 8104.
 */

$baseUrl = 'http://127.0.0.1:8104/index.php?r=';
$testRoot = dirname(__DIR__);
$cookie = 'C:/Users/admin/AppData/Local/Temp/opencode/pos-work/cookies-barcode-admin.txt';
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

/** @return array{status:int,headers:string,body:string,location:string} */
function httpRequest(string $route, string $method = 'GET', array $data = []): array
{
    global $baseUrl, $cookie;
    $route = preg_replace('/\?/', '&', $route, 1);
    $ch = curl_init($baseUrl . $route);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_USERAGENT => 'BarcodeUnitHttpTest/1.0',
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

function dbValue(string $sql, array $params = []): mixed
{
    global $pdo;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

function noWarnings(string $body, string $message): void
{
    check(preg_match('/Warning:|Notice:|Fatal error|Deprecated:/i', $body) !== 1, $message);
}

$loginPage = httpRequest('/login');
$csrf = extractCsrf($loginPage['body']);
check($csrf !== '', 'Login CSRF token loaded');
$login = postAs('/login', ['username' => 'admin', 'password' => 'admin123']);
check($login['status'] === 302 && str_contains($login['location'], 'dashboard'), 'Admin login succeeds');

// Start from a known state for Almond pack units.
$pdo->exec("UPDATE product_units SET barcode = NULL WHERE product_id = 1 AND is_base = 0");

$index = httpRequest('/barcodes');
$csrf = extractCsrf($index['body']);
check($index['status'] === 200, 'Barcode management page loads');
check(str_contains($index['body'], 'Generate missing'), 'Management page offers bulk barcode generation');
check(str_contains($index['body'], 'barcode-inline-input'), 'Management rows have editable barcode inputs');
check(str_contains($index['body'], '250 Gram'), 'Additional units are listed before assignment');
check(str_contains($index['body'], 'Not assigned yet'), 'Unassigned additional units are visible');
noWarnings($index['body'], 'Barcode management page has no PHP warning');

$auto = postAs('/barcodes/auto-assign-units', []);
check($auto['status'] === 302 && str_contains($auto['location'], 'barcodes'), 'Bulk auto-assign redirects to management');
$assigned = dbOne("SELECT COUNT(*) AS total, COUNT(DISTINCT barcode) AS unique_codes,
                          SUM(CASE WHEN barcode REGEXP '^[0-9]{13}$' THEN 1 ELSE 0 END) AS ean13
                   FROM product_units WHERE product_id = 1 AND is_base = 0 AND barcode IS NOT NULL AND barcode <> ''");
check((int) ($assigned['total'] ?? 0) === 3, 'All three Almond pack units received a barcode');
check((int) ($assigned['unique_codes'] ?? 0) === 3, 'Generated pack barcodes are unique');
check((int) ($assigned['ean13'] ?? 0) === 3, 'Generated pack barcodes are 13 digits');

$index = httpRequest('/barcodes');
$csrf = extractCsrf($index['body']);
check(!str_contains($index['body'], 'Not assigned yet'), 'No unassigned pack rows remain');
check(str_contains($index['body'], 'All additional units have a barcode.'), 'Management page confirms assignment');

$unit250 = dbOne("SELECT id, barcode FROM product_units WHERE product_id = 1 AND unit_id = 4 AND is_base = 0");
$unit250Id = (int) ($unit250['id'] ?? 0);
$original250 = (string) ($unit250['barcode'] ?? '');
check($unit250Id > 0 && $original250 !== '', '250 Gram unit row and generated barcode found');

$custom = postAs('/barcodes/save-row', [
    'target' => 'unit:' . $unit250Id,
    'barcode_mode' => 'custom',
    'barcode' => 'TEST250G1',
]);
check($custom['status'] === 302, 'Inline custom barcode save redirects');
check(dbValue('SELECT barcode FROM product_units WHERE id = ?', [$unit250Id]) === 'TEST250G1', 'Inline custom barcode persists');

// Use a barcode that is actually assigned in this database, rather than a
// hard-coded code from an older fixture.
$inUseBarcode = (string) dbValue(
    "SELECT barcode FROM product_units
      WHERE product_id = 1 AND id <> ? AND barcode IS NOT NULL AND barcode <> ''
      ORDER BY id LIMIT 1",
    [$unit250Id]
);
if ($inUseBarcode === '') {
    $inUseBarcode = (string) dbValue("SELECT barcode FROM products WHERE id = 1");
}
check($inUseBarcode !== '', 'An assigned barcode is available for the duplicate test');
$duplicate = postAs('/barcodes/save-row', [
    'target' => 'unit:' . $unit250Id,
    'barcode_mode' => 'custom',
    'barcode' => $inUseBarcode,
]);
check($duplicate['status'] === 302, 'Duplicate custom barcode attempt redirects');
check(dbValue('SELECT barcode FROM product_units WHERE id = ?', [$unit250Id]) === 'TEST250G1', 'Duplicate custom barcode is rejected');

$autoRow = postAs('/barcodes/save-row', [
    'target' => 'unit:' . $unit250Id,
    'barcode_mode' => 'auto',
    'barcode' => '',
]);
check($autoRow['status'] === 302, 'Inline auto barcode save redirects');
$new250 = (string) dbValue('SELECT barcode FROM product_units WHERE id = ?', [$unit250Id]);
check($new250 !== 'TEST250G1' && preg_match('/^[0-9]{13}$/', $new250) === 1, 'Inline auto generates a new unique EAN-13');

$print = postAs('/barcodes/print', [
    'ids' => ['unit:' . $unit250Id],
    'copies' => ['unit:' . $unit250Id => 1],
]);
check($print['status'] === 200, 'Selected unit barcode print page loads');
check(str_contains($print['body'], $new250), 'Printed label contains the unit barcode');

$labelRow = dbOne(
    "SELECT p.id AS product_id, p.name, u.name AS unit_name, u.symbol AS unit_symbol, pu.selling_price,
            COALESCE((SELECT tr.gst_percent FROM tax_rates tr
                       WHERE tr.hsn_code = p.hsn_code AND tr.status = 1
                       ORDER BY tr.effective_from DESC, tr.id DESC LIMIT 1), p.gst_percent) AS gst_percent
       FROM product_units pu
       JOIN products p ON p.id = pu.product_id
       JOIN units u ON u.id = pu.unit_id
      WHERE pu.id = ?",
    [$unit250Id]
);
$symbol = preg_replace('/\s+/', '', strtolower(trim((string) ($labelRow['unit_symbol'] ?? '')))) ?? '';
$unitName = (string) ($labelRow['unit_name'] ?? '');
$weight = '';
if (preg_match('/^\d+(?:\.\d+)?\s*(?:g|kg|gram|grams)$/i', $symbol) === 1) {
    $weight = $symbol;
} elseif (preg_match('/(?<![\d.])(\d+(?:\.\d+)?)\s*(kg|g|grams?|kilograms?)\b/i', $unitName, $weightMatch) === 1) {
    $weight = preg_replace('/\s+/', '', strtolower($weightMatch[0])) ?? '';
}
$productName = trim((string) ($labelRow['name'] ?? ''));
$expectedName = $productName;
if ($weight !== '' && !str_contains(preg_replace('/\s+/', '', strtolower($productName)) ?? '', $weight)) {
    $expectedName .= ' ' . $weight;
}
$gstEnabled = (string) dbValue("SELECT setting_value FROM settings WHERE setting_key = 'gst_enabled'") === '1';
$gstInclusive = (string) dbValue("SELECT setting_value FROM settings WHERE setting_key = 'gst_inclusive_pricing'") === '1';
$gstFactor = ($gstEnabled && !$gstInclusive) ? 1 + (float) ($labelRow['gst_percent'] ?? 0) / 100 : 1;
$rawSalePrice = round((float) ($labelRow['selling_price'] ?? 0) * $gstFactor, 2);
$expectedPrice = number_format(round($rawSalePrice, 0, PHP_ROUND_HALF_UP), 0);
check(str_contains($print['body'], $expectedName), 'Printed label identifies the configured pack unit');
check(str_contains($print['body'], 'Sale Price Rs ' . $expectedPrice), 'Printed sale price is rounded to the nearest rupee');
check(str_contains($print['body'], $expectedPrice), 'Printed label uses the unit price with GST');
noWarnings($print['body'], 'Print page has no PHP warning');

$productId = (int) ($labelRow['product_id'] ?? 0);
$originalDiscount = (string) dbValue('SELECT label_discount_percent FROM products WHERE id = ?', [$productId]);
$pdo->prepare('UPDATE products SET label_discount_percent = ? WHERE id = ?')->execute(['12.5', $productId]);
$discountPrint = postAs('/barcodes/print', [
    'ids' => ['unit:' . $unit250Id],
    'copies' => ['unit:' . $unit250Id => 1],
]);
$expectedOffer = number_format(round($rawSalePrice * (1 - 12.5 / 100), 0, PHP_ROUND_HALF_UP), 0);
check($discountPrint['status'] === 200, 'Discounted barcode print page loads');
check(str_contains($discountPrint['body'], 'Discount 12.5%'), 'Printed label shows the discount');
check(str_contains($discountPrint['body'], 'Offer Price Rs ' . $expectedOffer), 'Printed offer price is rounded to the nearest rupee');
check(str_contains($discountPrint['body'], 'Sale Price Rs ' . $expectedPrice), 'Discounted label still shows the rounded sale price');
noWarnings($discountPrint['body'], 'Discounted print page has no PHP warning');
$pdo->prepare('UPDATE products SET label_discount_percent = ? WHERE id = ?')->execute([$originalDiscount, $productId]);

// Cashew W320 case: the base 1 kg label and the 1000 g pack label must use
// their own prices, and a label discount must be calculated from that same price.
$unit1000 = dbOne("SELECT id FROM units WHERE symbol = '1000g' OR name = '1000gram' LIMIT 1");
if ($unit1000 === null) {
    $pdo->prepare(
        'INSERT INTO units(name, symbol, conversion_to_base, description, status) VALUES(?, ?, ?, ?, 1)'
    )->execute(['1000gram', '1000g', 1000.000000, '1000 g pack']);
    $unit1000Id = (int) $pdo->lastInsertId();
} else {
    $unit1000Id = (int) $unit1000['id'];
}

$cashewName = 'TEST CASHEW W320 ' . date('His');
$cashewCreate = postAs('/products', [
    'name' => $cashewName,
    'sku' => '',
    'barcode_mode' => 'auto',
    'barcode' => '',
    'category_id' => 0,
    'brand_id' => 0,
    'hsn_code' => '',
    'item_type' => 'product',
    'gst_percent' => 0,
    'base_unit_id' => 2,
    'purchase_price' => 860,
    'retail_price' => 1075,
    'wholesale_price' => 860,
    'mrp' => 1075,
    'min_stock' => 0,
    'max_stock' => 0,
    'label_discount_percent' => 0,
    'best_before' => '',
    'best_before_alert_days' => '',
    'description' => '',
    'status' => 1,
    'units' => [
        0 => [
            'unit_id' => $unit1000Id,
            'conversion_factor' => '',
            'purchase_price' => '',
            'selling_price' => '',
            'barcode' => '',
            'status' => 1,
        ],
    ],
]);
check($cashewCreate['status'] === 302, 'Cashew W320 test product saves');
$cashew = dbOne('SELECT id, barcode FROM products WHERE name = ?', [$cashewName]);
$cashewId = (int) ($cashew['id'] ?? 0);
check($cashewId > 0, 'Cashew W320 test product was created');
check(abs((float) dbValue('SELECT retail_price FROM products WHERE id = ?', [$cashewId]) - 1075) < 0.01,
    'Cashew W320 base retail price is 1075');
$cashewUnit = dbOne('SELECT * FROM product_units WHERE product_id = ? AND unit_id = ?', [$cashewId, $unit1000Id]);
check($cashewUnit !== null, 'Cashew W320 1000 g unit was created');
check(abs((float) ($cashewUnit['selling_price'] ?? 0) - 1011) < 0.01,
    'Cashew W320 1000 g selling price is 1075 minus 6%, rounded to 1011');

$pdo->prepare('UPDATE products SET label_discount_percent = ? WHERE id = ?')->execute(['5', $cashewId]);
$cashewPrint = postAs('/barcodes/print', [
    'ids' => ['product:' . $cashewId, 'unit:' . (int) ($cashewUnit['id'] ?? 0)],
    'copies' => ['product:' . $cashewId => 1, 'unit:' . (int) ($cashewUnit['id'] ?? 0) => 1],
]);
$cashewBody = (string) $cashewPrint['body'];
check($cashewPrint['status'] === 200, 'Cashew W320 barcode print page loads');
check(substr_count($cashewBody, 'Sale Price Rs 1,075') === 1, 'Base label sale price is 1075');
check(substr_count($cashewBody, 'Sale Price Rs 1,011') === 1, '1000 g label sale price is 1011');
check(substr_count($cashewBody, 'Offer Price Rs 1,021') === 1, 'Base label 5% discount is taken from 1075');
check(substr_count($cashewBody, 'Offer Price Rs 960') === 1, '1000 g label 5% discount is taken from 1011');
check(str_contains($cashewBody, $cashewName . ' 1kg'), 'Base label identifies the 1 kg item');
check(str_contains($cashewBody, $cashewName . ' 1000g'), 'Pack label identifies the 1000 g item');
noWarnings($cashewBody, 'Cashew W320 print page has no PHP warning');

if ($cashewId > 0) {
    $pdo->prepare('DELETE FROM product_units WHERE product_id = ?')->execute([$cashewId]);
    $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$cashewId]);
}

// Product-save path: blank additional-unit values are derived and barcodes generated.
$testName = 'TEST BARCODE PACK ' . date('His');
$create = postAs('/products', [
    'name' => $testName,
    'sku' => '',
    'barcode_mode' => 'auto',
    'barcode' => '',
    'category_id' => 0,
    'brand_id' => 0,
    'hsn_code' => '',
    'item_type' => 'product',
    'gst_percent' => 0,
    'base_unit_id' => 2,
    'purchase_price' => 1000,
    'retail_price' => 1200,
    'wholesale_price' => 1000,
    'mrp' => 1200,
    'min_stock' => 0,
    'max_stock' => 0,
    'label_discount_percent' => 0,
    'best_before' => '',
    'best_before_alert_days' => '',
    'description' => '',
    'status' => 1,
    'units' => [
        0 => [
            'unit_id' => 4,
            'conversion_factor' => '',
            'purchase_price' => '',
            'selling_price' => '',
            'barcode' => '',
            'status' => 1,
        ],
    ],
]);
check($create['status'] === 302 && str_contains($create['location'], 'products'), 'Product with blank unit values saves');
$testProduct = dbOne('SELECT id, barcode FROM products WHERE name = ?', [$testName]);
$testProductId = (int) ($testProduct['id'] ?? 0);
check($testProductId > 0, 'Test product was created');
check(abs((float) dbValue('SELECT retail_price FROM products WHERE id = ?', [$testProductId]) - 1250) < 0.01,
    'Retail price is the GST-inclusive purchase price plus 25%');
check(abs((float) dbValue('SELECT mrp FROM products WHERE id = ?', [$testProductId]) - 1250) < 0.01,
    'MRP matches the retail price');
$testUnit = dbOne('SELECT * FROM product_units WHERE product_id = ? AND is_base = 0', [$testProductId]);
check($testUnit !== null, 'Test product additional unit row was created');
if ($testUnit !== null) {
    check(abs((float) $testUnit['conversion_factor'] - 0.25) < 0.000001, 'Blank factor derived from gram equivalent');
    check(abs((float) $testUnit['purchase_price'] - 250) < 0.01, 'Blank unit purchase price derived from base price');
    check(abs((float) $testUnit['selling_price'] - 308.0) < 0.01, 'Blank 250 g selling price is (100 g retail − 2) × 2.5, rounded');
    check(preg_match('/^[0-9]{13}$/', (string) $testUnit['barcode']) === 1, 'Blank unit barcode auto-generated on product save');
    check($testUnit['barcode'] !== $testProduct['barcode'], 'Generated unit barcode differs from base barcode');
}

if ($testProductId > 0) {
    $pdo->prepare('DELETE FROM product_units WHERE product_id = ?')->execute([$testProductId]);
    $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$testProductId]);
}

echo "\n{$checks} checks, " . count($failures) . " failures\n";
if ($failures !== []) {
    foreach ($failures as $failure) {
        echo " - {$failure}\n";
    }
    exit(1);
}
echo "ALL CHECKS PASSED\n";
