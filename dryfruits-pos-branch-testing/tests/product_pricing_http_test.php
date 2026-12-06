<?php
declare(strict_types=1);

/**
 * Product pricing HTTP integration test.
 * Run while PHP built-in server serves this copy on port 8111.
 */

$baseUrl = 'http://127.0.0.1:8111/index.php?r=';
$testRoot = dirname(__DIR__);
$cookie = 'C:/Users/admin/AppData/Local/Temp/opencode/pos-work/cookies-product-pricing.txt';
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
    echo ($condition ? 'ok: ' : 'FAIL: ') . $message . "\n";
    if (!$condition) {
        $failures[] = $message;
    }
}

function nearValue(float $actual, float $expected, string $message): void
{
    check(abs($actual - $expected) < 0.005, $message . ' (expected ' . $expected . ', got ' . $actual . ')');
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
        CURLOPT_USERAGENT => 'ProductPricingHttpTest/1.0',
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

function dbValue(string $sql, array $params = []): mixed
{
    global $pdo;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

function dbOne(string $sql, array $params = []): ?array
{
    global $pdo;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row ?: null;
}

$loginPage = httpRequest('/login');
$csrf = extractCsrf($loginPage['body']);
check($csrf !== '', 'Login CSRF token loaded');
$login = postAs('/login', ['username' => 'admin', 'password' => 'admin123']);
check($login['status'] === 302 && str_contains($login['location'], 'dashboard'), 'Admin login succeeds');

$form = httpRequest('/products/create');
$csrf = extractCsrf($form['body']);
check($form['status'] === 200, 'Product form loads');
check((string) dbValue("SELECT setting_value FROM settings WHERE setting_key = 'gst_inclusive_pricing'") === '1',
    'Catalogue prices are marked GST-inclusive so retail is not taxed twice');
check(str_contains($form['body'], 'Purchase price (incl. GST)'), 'Product form explains the inclusive purchase price');
check(str_contains($form['body'], 'Retail price (+25% default)'), 'Product form labels the editable retail price');
check(str_contains($form['body'], 'name="retail_price_manual"'), 'Product form tracks manual retail edits');
check(str_contains($form['body'], 'id="retailHikePercent" value="25.00"'), 'Product form exposes the configured retail hike');
check(str_contains($form['body'], '50 Gram'), 'New 50 g pack unit is available');
check(str_contains($form['body'], '20 Gram'), 'New 20 g pack unit is available');

$packNames = ['20 Gram', '25 Gram', '50 Gram', '100 Gram', '250 Gram', '500 Gram'];
$unitNames = array_merge($packNames, ['Kilogram']);
$unitIds = [];
foreach ($unitNames as $name) {
    $id = (int) dbValue('SELECT id FROM units WHERE name = ? ORDER BY id LIMIT 1', [$name]);
    check($id > 0, 'Unit available: ' . $name);
    $unitIds[$name] = $id;
}

$productName = 'Pricing rule product ' . date('His');
$units = [];
$index = 0;
foreach ($packNames as $name) {
    $id = $unitIds[$name];
    $units[$index++] = [
        'unit_id' => (string) $id,
        'conversion_factor' => '',
        'purchase_price' => '',
        'selling_price' => '',
        'barcode' => '',
        'status' => 1,
    ];
}

$create = postAs('/products', [
    'name' => $productName,
    'sku' => '',
    'barcode_mode' => 'auto',
    'barcode' => '',
    'category_id' => 0,
    'brand_id' => 0,
    'hsn_code' => '',
    'item_type' => 'product',
    'gst_percent' => 0,
    'base_unit_id' => (string) $unitIds['Kilogram'],
    'purchase_price' => '1000',
    'retail_price' => '9999',
    'wholesale_price' => '0',
    'mrp' => '1',
    'min_stock' => 0,
    'max_stock' => 0,
    'label_discount_percent' => 0,
    'best_before' => '',
    'best_before_alert_days' => '',
    'description' => '',
    'status' => 1,
    'units' => $units,
]);
check($create['status'] === 302 && str_contains($create['location'], 'products'), 'Product saves with derived prices');
$product = dbOne('SELECT * FROM products WHERE name = ?', [$productName]);
check($product !== null, 'Product row exists');
if ($product !== null) {
    $productId = (int) $product['id'];
    nearValue((float) $product['purchase_price'], 1000.0, 'Inclusive purchase price is stored unchanged');
    nearValue((float) $product['retail_price'], 1250.0, 'Retail price is purchase plus 25%');
    nearValue((float) $product['mrp'], 1250.0, 'MRP equals retail price');

    $baseUnit = dbOne(
        'SELECT * FROM product_units WHERE product_id = ? AND is_base = 1',
        [$productId]
    );
    check($baseUnit !== null, 'Base kilogram unit row was created');
    if ($baseUnit !== null) {
        nearValue((float) $baseUnit['purchase_price'], 1000.0, 'Base kilogram purchase price');
        nearValue((float) $baseUnit['selling_price'], 1250.0, 'Base kilogram selling price');
    }

    $expected = [
        '20 Gram' => ['factor' => 0.02, 'purchase' => 20.0, 'selling' => 30.0],
        '25 Gram' => ['factor' => 0.025, 'purchase' => 25.0, 'selling' => 36.0],
        '50 Gram' => ['factor' => 0.05, 'purchase' => 50.0, 'selling' => 68.0],
        '100 Gram' => ['factor' => 0.1, 'purchase' => 100.0, 'selling' => 125.0],
        '250 Gram' => ['factor' => 0.25, 'purchase' => 250.0, 'selling' => 308.0],
        '500 Gram' => ['factor' => 0.5, 'purchase' => 500.0, 'selling' => 595.0],
    ];
    foreach ($expected as $name => $values) {
        $row = dbOne(
            'SELECT * FROM product_units WHERE product_id = ? AND unit_id = ?',
            [$productId, $unitIds[$name]]
        );
        check($row !== null, 'Pack unit saved: ' . $name);
        if ($row !== null) {
            nearValue((float) $row['conversion_factor'], $values['factor'], $name . ' conversion factor');
            nearValue((float) $row['purchase_price'], $values['purchase'], $name . ' purchase price');
            nearValue((float) $row['selling_price'], $values['selling'], $name . ' selling price');
        }
    }

    $detail = httpRequest('/products/' . $productId . '/detail?context=sales');
    $detailJson = json_decode($detail['body'], true);
    check($detail['status'] === 200 && ($detailJson['ok'] ?? false) === true, 'Product detail endpoint loads');
    check(abs((float) ($detailJson['retail_price'] ?? 0) - 1250.0) < 0.005, 'Detail payload uses the derived retail price');
    check(abs((float) ($detailJson['mrp'] ?? 0) - 1250.0) < 0.005, 'Detail payload uses MRP equal to retail');

    $purchase = postAs('/purchases', [
        'supplier_id' => 0,
        'purchase_date' => date('Y-m-d'),
        'place_of_supply' => 'KA',
        'gst_applicable' => 1,
        'bill_discount' => 0,
        'freight' => 0,
        'additional_charges' => 0,
        'notes' => 'Pricing rule received purchase ' . $productName,
        'status' => 'received',
        'items' => [[
            'product_id' => (string) $productId,
            'unit_id' => (string) $unitIds['Kilogram'],
            'quantity' => '1',
            'unit_price' => '1100.00',
            'discount_percent' => '0',
            'gst_percent' => '5',
            'price_inclusive' => '1',
        ]],
    ]);
    check($purchase['status'] === 302, 'Received inclusive purchase saves');
    $afterPurchase = dbOne('SELECT purchase_price, retail_price, mrp FROM products WHERE id = ?', [$productId]);
    check($afterPurchase !== null, 'Product master reloads after the purchase');
    if ($afterPurchase !== null) {
        nearValue((float) $afterPurchase['purchase_price'], 1100.0,
            'Received invoice updates the product purchase price to the inclusive cost');
        nearValue((float) $afterPurchase['retail_price'], 1375.0,
            'Received invoice recalculates retail at +25%');
        nearValue((float) $afterPurchase['mrp'], 1375.0, 'Received invoice keeps MRP equal to retail');
    }
}

$manualName = 'Pricing manual retail ' . date('His');
$manualCreate = postAs('/products', [
    'name' => $manualName,
    'sku' => '',
    'barcode_mode' => 'auto',
    'barcode' => '',
    'category_id' => 0,
    'brand_id' => 0,
    'hsn_code' => '',
    'item_type' => 'product',
    'gst_percent' => 0,
    'base_unit_id' => (string) $unitIds['Kilogram'],
    'purchase_price' => '1000',
    'retail_price' => '1400',
    'retail_price_manual' => '1',
    'wholesale_price' => '0',
    'mrp' => '1',
    'min_stock' => 0,
    'max_stock' => 0,
    'label_discount_percent' => 0,
    'best_before' => '',
    'best_before_alert_days' => '',
    'description' => '',
    'status' => 1,
    'units' => [
        0 => [
            'unit_id' => (string) $unitIds['250 Gram'],
            'conversion_factor' => '',
            'purchase_price' => '',
            'selling_price' => '',
            'barcode' => '',
            'status' => 1,
        ],
    ],
]);
check($manualCreate['status'] === 302, 'manual retail price is accepted on product save');
$manualProduct = dbOne('SELECT * FROM products WHERE name = ?', [$manualName]);
check($manualProduct !== null, 'Product with manual retail price exists');
if ($manualProduct !== null) {
    $manualId = (int) $manualProduct['id'];
    nearValue((float) $manualProduct['retail_price'], 1400.0, 'manual retail price is stored');
    nearValue((float) $manualProduct['mrp'], 1400.0, 'MRP follows the manual retail price');
    check((int) ($manualProduct['retail_price_manual'] ?? 0) === 1, 'manual retail flag is stored');
    $manualEdit = httpRequest('/products/' . $manualId . '/edit');
    check($manualEdit['status'] === 200, 'Manual retail product edit form loads');
    check(str_contains($manualEdit['body'], 'name="retail_price_manual" value="1"'),
        'Edit form keeps the manual retail flag');
    $manualPack = dbOne(
        'SELECT * FROM product_units WHERE product_id = ? AND unit_id = ?',
        [$manualId, $unitIds['250 Gram']]
    );
    check($manualPack !== null, 'Pack unit saved for the manual retail product');
    if ($manualPack !== null) {
        nearValue((float) $manualPack['selling_price'], 345.0, 'Pack price is derived from the manual retail price');
    }

    $manualPurchase = postAs('/purchases', [
        'supplier_id' => 0,
        'purchase_date' => date('Y-m-d'),
        'place_of_supply' => 'KA',
        'gst_applicable' => 1,
        'bill_discount' => 0,
        'freight' => 0,
        'additional_charges' => 0,
        'notes' => 'Manual retail lower purchase ' . $manualName,
        'status' => 'received',
        'items' => [[
            'product_id' => (string) $manualId,
            'unit_id' => (string) $unitIds['Kilogram'],
            'quantity' => '1',
            'unit_price' => '900.00',
            'discount_percent' => '0',
            'gst_percent' => '5',
            'price_inclusive' => '1',
        ]],
    ]);
    check($manualPurchase['status'] === 302, 'Received lower-cost purchase saves for the manual retail product');
    $manualAfter = dbOne('SELECT purchase_price, retail_price, mrp, retail_price_manual FROM products WHERE id = ?', [$manualId]);
    check($manualAfter !== null, 'Manual retail product reloads after the lower-cost purchase');
    if ($manualAfter !== null) {
        nearValue((float) $manualAfter['purchase_price'], 900.0, 'Lower purchase cost updates');
        nearValue((float) $manualAfter['retail_price'], 1400.0, 'manual retail price survives a lower-cost purchase');
        nearValue((float) $manualAfter['mrp'], 1400.0, 'MRP still matches the manual retail price');
        check((int) ($manualAfter['retail_price_manual'] ?? 0) === 1, 'Manual retail flag survives a lower-cost purchase');
    }

    $increasedPurchase = postAs('/purchases', [
        'supplier_id' => 0,
        'purchase_date' => date('Y-m-d'),
        'place_of_supply' => 'KA',
        'gst_applicable' => 1,
        'bill_discount' => 0,
        'freight' => 0,
        'additional_charges' => 0,
        'notes' => 'Manual retail increased purchase ' . $manualName,
        'status' => 'received',
        'items' => [[
            'product_id' => (string) $manualId,
            'unit_id' => (string) $unitIds['Kilogram'],
            'quantity' => '1',
            'unit_price' => '1300.00',
            'discount_percent' => '0',
            'gst_percent' => '5',
            'price_inclusive' => '1',
        ]],
    ]);
    check($increasedPurchase['status'] === 302, 'Received increased-cost purchase saves');
    $manualIncreased = dbOne('SELECT purchase_price, retail_price, mrp, retail_price_manual FROM products WHERE id = ?', [$manualId]);
    check($manualIncreased !== null, 'Manual retail product reloads after the increased-cost purchase');
    if ($manualIncreased !== null) {
        check(abs((float) $manualIncreased['purchase_price'] - 1300.0) < 0.02,
            'Increased purchase cost is stored from the inclusive bill line');
        nearValue((float) $manualIncreased['retail_price'], 1625.0,
            'Retail is recalculated from the revised purchase price');
        nearValue((float) $manualIncreased['mrp'], 1625.0, 'MRP follows the repriced retail');
        check((int) ($manualIncreased['retail_price_manual'] ?? 0) === 0,
            'The manual retail flag is cleared after a cost increase');
    }

    $manualEditIncrease = postAs('/products/' . $manualId . '/edit', [
        'name' => $manualName . ' edited',
        'sku' => '',
        'barcode_mode' => 'auto',
        'barcode' => '',
        'existing_image_path' => '',
        'category_id' => 0,
        'brand_id' => 0,
        'country_origin' => 'India',
        'hsn_code' => '',
        'item_type' => 'product',
        'gst_percent' => 0,
        'base_unit_id' => (string) $unitIds['Kilogram'],
        'purchase_price' => '1500',
        'retail_price' => '1625',
        'retail_price_manual' => '1',
        'wholesale_price' => '0',
        'mrp' => '1625',
        'min_stock' => 0,
        'max_stock' => 0,
        'label_discount_percent' => 0,
        'allow_negative_stock' => 1,
        'best_before' => '',
        'best_before_alert_days' => '',
        'description' => 'cost increased in product form',
        'status' => 1,
    ]);
    check($manualEditIncrease['status'] === 302, 'Product edit with an increased purchase price saves');
    $manualEdited = dbOne('SELECT purchase_price, retail_price, mrp, retail_price_manual FROM products WHERE id = ?', [$manualId]);
    check($manualEdited !== null, 'Product reloads after the increased purchase price');
    if ($manualEdited !== null) {
        nearValue((float) $manualEdited['purchase_price'], 1500.0, 'Edited purchase price is stored');
        nearValue((float) $manualEdited['retail_price'], 1875.0,
            'Product form reprices retail from the revised purchase price');
        check((int) ($manualEdited['retail_price_manual'] ?? 0) === 0,
            'Product form clears the manual flag after a cost increase');
    }
}

$quickName = 'Pricing quick item ' . date('His');
$quick = postAs('/products/quick-item', [
    'name' => $quickName,
    'sku' => '',
    'barcode_mode' => 'auto',
    'barcode' => '',
    'base_unit_id' => (string) $unitIds['Kilogram'],
    'purchase_price' => '800',
    'retail_price' => '1',
    'wholesale_price' => '0',
    'mrp' => '1',
    'gst_percent' => '0',
    'source' => 'purchase',
]);
$quickJson = json_decode($quick['body'], true);
check($quick['status'] === 200 && ($quickJson['ok'] ?? false) === true, 'Quick item save succeeds');
check(abs((float) ($quickJson['retail_price'] ?? 0) - 1000.0) < 0.005, 'Quick item retail follows the 25% hike');
check(abs((float) ($quickJson['mrp'] ?? 0) - 1000.0) < 0.005, 'Quick item MRP matches retail');

$quickManualName = 'Pricing quick manual retail ' . date('His');
$quickManual = postAs('/products/quick-item', [
    'name' => $quickManualName,
    'sku' => '',
    'barcode_mode' => 'auto',
    'barcode' => '',
    'base_unit_id' => (string) $unitIds['Kilogram'],
    'purchase_price' => '800',
    'retail_price' => '960',
    'retail_price_manual' => '1',
    'wholesale_price' => '0',
    'mrp' => '1',
    'gst_percent' => '0',
    'source' => 'purchase',
]);
$quickManualJson = json_decode($quickManual['body'], true);
check($quickManual['status'] === 200 && ($quickManualJson['ok'] ?? false) === true, 'Quick item accepts a manual retail price');
check(abs((float) ($quickManualJson['retail_price'] ?? 0) - 960.0) < 0.005, 'Quick item keeps the manual retail price');
check(abs((float) ($quickManualJson['mrp'] ?? 0) - 960.0) < 0.005, 'Quick item MRP follows the manual retail price');

$quickManualProduct = dbOne('SELECT id FROM products WHERE name = ?', [$quickManualName]);
if ($quickManualProduct !== null) {
    $quickIncrease = postAs('/products/quick-item', [
        'product_id' => (string) $quickManualProduct['id'],
        'name' => $quickManualName,
        'sku' => '',
        'barcode_mode' => 'auto',
        'barcode' => '',
        'base_unit_id' => (string) $unitIds['Kilogram'],
        'purchase_price' => '1000',
        'retail_price' => '960',
        'retail_price_manual' => '1',
        'wholesale_price' => '0',
        'mrp' => '960',
        'gst_percent' => '0',
        'source' => 'purchase',
    ]);
    $quickIncreaseJson = json_decode($quickIncrease['body'], true);
    check($quickIncrease['status'] === 200 && ($quickIncreaseJson['ok'] ?? false) === true,
        'Quick item edit with an increased purchase price succeeds');
    check(abs((float) ($quickIncreaseJson['retail_price'] ?? 0) - 1250.0) < 0.005,
        'Quick item reprices retail from the revised purchase price');
    check(abs((float) ($quickIncreaseJson['mrp'] ?? 0) - 1250.0) < 0.005,
        'Quick item MRP follows the repriced retail');
    $quickAfter = dbOne('SELECT retail_price_manual FROM products WHERE id = ?', [$quickManualProduct['id']]);
    check($quickAfter !== null && (int) ($quickAfter['retail_price_manual'] ?? -1) === 0,
        'Quick item clears the manual retail flag after a cost increase');
}

$savedHike = postAs('/settings/gst', [
    'gst_enabled' => '1',
    'gst_inclusive_pricing' => '1',
    'retail_hike_percent' => '30',
    'shop_state_code' => 'KA',
    'gstin_lookup_enabled' => '0',
    'gstin_lookup_url' => '',
    'gstin_lookup_api_key' => '',
    'gstin_lookup_auth_header' => 'Authorization',
    'gstin_lookup_auth_prefix' => 'Bearer',
]);
check($savedHike['status'] === 302, 'Custom retail hike setting saves');
check((string) dbValue("SELECT setting_value FROM settings WHERE setting_key = 'retail_hike_percent'") === '30.00',
    'Custom retail hike value is stored');
$customForm = httpRequest('/products/create');
check(str_contains($customForm['body'], 'id="retailHikePercent" value="30.00"'),
    'Product form exposes the custom retail hike');

$customName = 'Pricing custom hike ' . date('His');
$customCreate = postAs('/products', [
    'name' => $customName,
    'sku' => '',
    'barcode_mode' => 'auto',
    'barcode' => '',
    'category_id' => 0,
    'brand_id' => 0,
    'hsn_code' => '',
    'item_type' => 'product',
    'gst_percent' => 0,
    'base_unit_id' => (string) $unitIds['Kilogram'],
    'purchase_price' => '1000',
    'retail_price' => '1',
    'wholesale_price' => '0',
    'mrp' => '1',
    'min_stock' => 0,
    'max_stock' => 0,
    'label_discount_percent' => 0,
    'best_before' => '',
    'best_before_alert_days' => '',
    'description' => '',
    'status' => 1,
    'units' => [
        0 => [
            'unit_id' => (string) $unitIds['100 Gram'],
            'conversion_factor' => '',
            'purchase_price' => '',
            'selling_price' => '',
            'barcode' => '',
            'status' => 1,
        ],
    ],
]);
check($customCreate['status'] === 302, 'Product saves with the custom retail hike');
$customProduct = dbOne('SELECT * FROM products WHERE name = ?', [$customName]);
check($customProduct !== null, 'Custom retail hike product exists');
if ($customProduct !== null) {
    nearValue((float) $customProduct['retail_price'], 1300.0, 'Configured hike recalculates retail price');
    nearValue((float) $customProduct['mrp'], 1300.0, 'Configured hike recalculates MRP');
    $customPack = dbOne(
        'SELECT * FROM product_units WHERE product_id = ? AND unit_id = ?',
        [(int) $customProduct['id'], $unitIds['100 Gram']]
    );
    check($customPack !== null, 'Pack unit saved for the custom hike product');
    if ($customPack !== null) {
        nearValue((float) $customPack['selling_price'], 130.0, 'Pack price follows the custom retail hike');
    }
}

$resetHike = postAs('/settings/gst', [
    'gst_enabled' => '1',
    'gst_inclusive_pricing' => '1',
    'retail_hike_percent' => '25',
    'shop_state_code' => 'KA',
    'gstin_lookup_enabled' => '0',
    'gstin_lookup_url' => '',
    'gstin_lookup_api_key' => '',
    'gstin_lookup_auth_header' => 'Authorization',
    'gstin_lookup_auth_prefix' => 'Bearer',
]);
check($resetHike['status'] === 302, 'Retail hike setting reset to 25%');

$blankSkuName = 'Pricing blank SKU ' . date('His');
$blankSkuCreate = postAs('/products', [
    'name' => $blankSkuName,
    'sku' => '',
    'barcode_mode' => 'auto',
    'barcode' => '',
    'category_id' => 0,
    'brand_id' => 0,
    'hsn_code' => '',
    'item_type' => 'product',
    'gst_percent' => 0,
    'base_unit_id' => (string) $unitIds['Kilogram'],
    'purchase_price' => '1000',
    'retail_price' => '1250',
    'retail_price_manual' => '1',
    'wholesale_price' => '0',
    'mrp' => '1250',
    'min_stock' => 0,
    'max_stock' => 0,
    'label_discount_percent' => 0,
    'best_before' => '',
    'best_before_alert_days' => '',
    'description' => '',
    'status' => 1,
]);
check($blankSkuCreate['status'] === 302, 'Product with a blank SKU saves');
$blankSkuProduct = dbOne('SELECT * FROM products WHERE name = ?', [$blankSkuName]);
check($blankSkuProduct !== null, 'Blank-SKU product exists');
if ($blankSkuProduct !== null) {
    $blankSkuId = (int) $blankSkuProduct['id'];
    $blankSkuUpdate = postAs('/products/' . $blankSkuId . '/edit', [
        'name' => $blankSkuName . ' updated',
        'sku' => '',
        'barcode_mode' => 'auto',
        'barcode' => '',
        'existing_image_path' => '',
        'category_id' => 0,
        'brand_id' => 0,
        'country_origin' => 'India',
        'hsn_code' => '',
        'item_type' => 'product',
        'gst_percent' => 0,
        'base_unit_id' => (string) $unitIds['Kilogram'],
        'purchase_price' => '1000',
        'retail_price' => '1250',
        'retail_price_manual' => '1',
        'wholesale_price' => '0',
        'mrp' => '1250',
        'min_stock' => 0,
        'max_stock' => 0,
        'label_discount_percent' => 0,
        'allow_negative_stock' => 1,
        'best_before' => '',
        'best_before_alert_days' => '',
        'description' => 'updated without SKU',
        'status' => 1,
    ]);
    check($blankSkuUpdate['status'] === 302,
        'Product with a blank SKU updates without a duplicate warning');
    check(!str_contains($blankSkuUpdate['body'], 'Product could not be updated'),
        'Blank-SKU update response has no generic update failure');
    $updatedBlankSku = dbOne('SELECT name, sku, barcode FROM products WHERE id = ?', [$blankSkuId]);
    check($updatedBlankSku !== null && $updatedBlankSku['name'] === $blankSkuName . ' updated',
        'Blank-SKU product name was updated');
}

echo "\n{$checks} checks, " . count($failures) . " failures\n";
if ($failures !== []) {
    foreach ($failures as $failure) {
        echo " - {$failure}\n";
    }
    exit(1);
}
echo "PASS - product pricing HTTP behaviour follows the retail-only rule\n";
