<?php
declare(strict_types=1);

/**
 * Phase 8 dynamic item/unit integration test (internal test copy only).
 * Run while PHP built-in server serves the test copy on port 8102.
 */

$baseUrl = 'http://127.0.0.1:8102/index.php?r=';
$testRoot = dirname(__DIR__);
$cookie = __DIR__ . '/cookies-phase8-admin.txt';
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

    // The base URL already has ?r=, so extra query parameters use &.
    $route = preg_replace('/\?/', '&', $route, 1);
    $ch = curl_init($baseUrl . $route);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_USERAGENT => 'Phase8HttpTest/1.0',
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
        $error = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('HTTP request failed: ' . $error);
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

function near(float $actual, float $expected, string $message, float $tolerance = 0.011): void
{
    check(abs($actual - $expected) <= $tolerance, $message . " (expected {$expected}, got {$actual})");
}

function noWarnings(string $body, string $message): void
{
    check(preg_match('/Warning:|Notice:|Fatal error|Deprecated:/i', $body) !== 1, $message);
}

/** @param array<string,mixed> $data */
function quickItem(string $route, array $data): array
{
    $response = postAs($route, $data);
    $json = json_decode($response['body'], true);
    return [$response, is_array($json) ? $json : []];
}

function productId(array $json): int
{
    return (int) ($json['product_id'] ?? $json['id'] ?? 0);
}

/** @param array<string,mixed> $extra */
function purchase(array $extra, string $notes): array
{
    return postAs('/purchases', array_merge([
        'supplier_id' => 0,
        'purchase_date' => date('Y-m-d'),
        'place_of_supply' => 'KA',
        'gst_applicable' => '0',
        'bill_discount' => '0',
        'freight' => '0',
        'additional_charges' => '0',
        'notes' => $notes,
        'status' => 'received',
    ], $extra));
}

/** @param array<string,mixed> $item @param array<string,mixed> $payment */
function sale(int $productId, int $unitId, string $quantity, string $price, string $notes): array
{
    $paymentAmount = number_format((float) $quantity * (float) $price, 2, '.', '');
    return postAs('/pos', [
        'sale_type' => 'retail',
        'gst_applicable' => '0',
        'customer_id' => 0,
        'sale_date' => date('Y-m-d H:i:s'),
        'bill_discount' => 0,
        'notes' => $notes,
        'items' => [
            0 => [
                'product_id' => (string) $productId,
                'unit_id' => (string) $unitId,
                'quantity' => $quantity,
                'unit_price' => $price,
                'discount_percent' => '0',
            ],
        ],
        'payments' => [
            0 => ['payment_method' => 'cash', 'account_id' => 1, 'amount' => $paymentAmount, 'reference_no' => ''],
        ],
        'hold' => 0,
    ]);
}

$loginPage = httpRequest('/login');
$csrf = extractCsrf($loginPage['body']);
check($csrf !== '', 'Phase 8 test loaded the login CSRF token');
$login = postAs('/login', ['username' => 'admin', 'password' => 'admin123']);
check($login['status'] === 302 && str_contains($login['location'], 'dashboard'), 'Phase 8 admin login succeeds');

$purchaseForm = httpRequest('/purchases/create');
$csrf = extractCsrf($purchaseForm['body']);
check($purchaseForm['status'] === 200, 'New Purchase page loads for Phase 8');
check(str_contains($purchaseForm['body'], 'id="purchaseQuickItemModal"'), 'Purchase page includes the shared item modal');
check(str_contains($purchaseForm['body'], 'p-name'), 'Purchase rows accept typed item names for auto-created products');
check(str_contains($purchaseForm['body'], 'bill-product-search'), 'Purchase rows fetch existing product names as you type');
check(str_contains($purchaseForm['body'], 'p-product d-none'), 'Purchase rows can assign a selected existing product');
check(str_contains($purchaseForm['body'], 'item-picker.js'), 'Purchase page loads the shared item picker script');
noWarnings($purchaseForm['body'], 'Phase 8 purchase form has no PHP warning');

$posForm = httpRequest('/pos/retail');
check($posForm['status'] === 200, 'POS retail page loads for Phase 8');
check(str_contains($posForm['body'], 'id="posQuickItemModal"'), 'POS page includes the shared item modal');
check(str_contains($posForm['body'], 'bill-product-search'), 'POS rows have AJAX item search fields');
check(str_contains($posForm['body'], 'pos-gst'), 'POS rows offer a per-item GST rate');
check(str_contains($posForm['body'], 'pos-mode'), 'POS rows offer Incl. GST / Excl. GST mode');
check(str_contains($posForm['body'], 'items[__INDEX__][gst_percent]'), 'POS row templates post the selected GST rate');
check(str_contains($posForm['body'], "productRate > 0 ? '1' : '0'"), 'POS GST mode defaults from the selected product');
check(str_contains($posForm['body'], 'row:added'), 'New POS rows inherit the previous row GST defaults');
check(str_contains($posForm['body'], 'item-picker.js'), 'POS page loads the shared item picker script');
check(str_contains($posForm['body'], 'id="posCashCalculator"'), 'POS page includes the cash settlement panel');
check(str_contains($posForm['body'], 'Remaining Amount'), 'POS cash settlement shows the remaining bill amount');
check(str_contains($posForm['body'], 'id="posCashGiven"'), 'POS cash settlement accepts the cash received');
check(str_contains($posForm['body'], 'id="posCalcBill"'), 'POS cash settlement shows the current bill amount');
check(str_contains($posForm['body'], 'id="posChangeDue"'), 'POS cash settlement shows the returnable balance');
check(str_contains($posForm['body'], 'Balance (return)'), 'POS cash settlement labels the returnable balance');
check(str_contains($posForm['body'], 'data-calc-key="clear"'), 'POS cash settlement has a compact keypad');
check(str_contains($posForm['body'], 'function updateCashCalculator'), 'POS cash settlement updates change live');
noWarnings($posForm['body'], 'Phase 8 POS form has no PHP warning');

$suffix = strtoupper(substr(uniqid(), -8));

/* Scenario 1: create Almond from Purchase with KG, buy 10 KG. */
$almondName = 'Phase8 Almond ' . $suffix;
$almondUnits = [[
    'unit_id' => 1,
    'conversion_factor' => '0.001',
    'purchase_price' => '1.20',
    'selling_price' => '1.50',
    'wholesale_price' => '1.40',
    'barcode' => '',
]];
$almondTiers = [[
    'unit_id' => 1,
    'min_qty' => '100',
    'price' => '1.35',
]];
[$almondResponse, $almond] = quickItem('/purchases/quick-item', [
    'name' => $almondName,
    'sku' => 'P8ALM-' . $suffix,
    'barcode_mode' => 'auto',
    'base_unit_id' => 2,
    'item_type' => 'Dry fruit',
    'purchase_price' => '1200.00',
    'retail_price' => '1500.00',
    'wholesale_price' => '1400.00',
    'gst_percent' => '0',
    'units' => $almondUnits,
    'tiers' => $almondTiers,
    'source' => 'purchase',
]);
check($almondResponse['status'] === 200 && ($almond['ok'] ?? false) === true, 'Scenario 1: Almond created from Purchase');
$almondId = productId($almond);
check($almondId > 0, 'Scenario 1: Almond product id returned');
check(($almond['created'] ?? false) === true, 'Scenario 1: Almond was newly created');
check(!empty($almond['barcode']), 'Scenario 1: Almond received an auto barcode');
check((string) dbValue('SELECT created_source FROM products WHERE id = ?', [$almondId]) === 'purchase',
    'Scenario 1: Almond source is purchase');
$almondBaseUnit = dbOne('SELECT conversion_factor, is_base FROM product_units WHERE product_id = ? AND unit_id = 2', [$almondId]);
check($almondBaseUnit !== null && (float) $almondBaseUnit['conversion_factor'] === 1.0 && (int) $almondBaseUnit['is_base'] === 1,
    'Scenario 1: Almond KG base unit mapping exists');
$almondGramUnit = dbOne('SELECT conversion_factor FROM product_units WHERE product_id = ? AND unit_id = 1', [$almondId]);
near((float) ($almondGramUnit['conversion_factor'] ?? -1), 0.001, 'Scenario 1: Almond GM conversion is 0.001 KG', 0.000001);
check((int) dbValue('SELECT COUNT(*) FROM product_wholesale_tiers WHERE product_id = ?', [$almondId]) === 1,
    'Scenario 1: Almond wholesale tier was saved');
check((float) dbValue('SELECT stock_qty FROM products WHERE id = ?', [$almondId]) === 0.0,
    'Scenario 1: New Almond starts at zero stock');

$almondPurchaseNotes = 'P8 almond purchase ' . $suffix;
$almondPurchase = purchase([
    'items' => [[
        'product_id' => (string) $almondId,
        'unit_id' => '2',
        'quantity' => '10',
        'unit_price' => '1200',
        'discount_percent' => '0',
        'batch_no' => 'P8-ALM-' . $suffix,
        'expiry_date' => '2028-12-31',
    ]],
], $almondPurchaseNotes);
check($almondPurchase['status'] === 302 && str_contains($almondPurchase['location'], 'purchases/'),
    'Scenario 1: Purchase of 10 KG Almond saves');
$almondPurchaseId = (int) dbValue('SELECT id FROM purchases WHERE notes = ?', [$almondPurchaseNotes]);
check($almondPurchaseId > 0, 'Scenario 1: Almond purchase id found');
$almondPurchaseItem = dbOne('SELECT * FROM purchase_items WHERE purchase_id = ? AND product_id = ?', [$almondPurchaseId, $almondId]);
check($almondPurchaseItem !== null && (string) $almondPurchaseItem['sku'] === 'P8ALM-' . $suffix,
    'Scenario 1: Purchase line snapshots the SKU');
near((float) ($almondPurchaseItem['base_quantity'] ?? -1), 10.0, 'Scenario 1: Purchase base quantity is 10 KG');
near((float) ($almondPurchaseItem['conversion_factor'] ?? -1), 1.0, 'Scenario 1: Purchase conversion factor is 1');
near((float) dbValue('SELECT stock_qty FROM products WHERE id = ?', [$almondId]), 10.0,
    'Scenario 1: Almond stock is 10 KG');

/* Scenario 2: sell 250 GM, stock becomes 9.750 KG. */
$almondSaleNotes = 'P8 almond sale ' . $suffix;
$almondSale = sale($almondId, 1, '250', '1.50', $almondSaleNotes);
check($almondSale['status'] === 302 && str_contains($almondSale['location'], 'sales/'),
    'Scenario 2: Sale of 250 GM Almond saves');
$almondSaleId = (int) dbValue('SELECT id FROM sales WHERE notes = ?', [$almondSaleNotes]);
check($almondSaleId > 0, 'Scenario 2: Almond sale id found');
$almondSaleItem = dbOne('SELECT * FROM sale_items WHERE sale_id = ? AND product_id = ?', [$almondSaleId, $almondId]);
$almondUnitBarcode = (string) dbValue(
    'SELECT barcode FROM product_units WHERE product_id = ? AND unit_id = 1',
    [$almondId]
);
$expectedSaleBarcode = $almondUnitBarcode !== '' ? $almondUnitBarcode : (string) ($almond['barcode'] ?? '');
check($almondSaleItem !== null && $expectedSaleBarcode !== ''
    && (string) $almondSaleItem['barcode'] === $expectedSaleBarcode,
    'Scenario 2: Sale line snapshots the selected unit barcode');
near((float) ($almondSaleItem['conversion_factor'] ?? -1), 0.001, 'Scenario 2: Sale conversion factor is 0.001', 0.000001);
near((float) ($almondSaleItem['base_quantity'] ?? -1), 0.25, 'Scenario 2: Sale base quantity is 0.250 KG');
near((float) dbValue('SELECT stock_qty FROM products WHERE id = ?', [$almondId]), 9.75,
    'Scenario 2: Almond stock is 9.750 KG');
$originalSaleUnitPrice = (float) ($almondSaleItem['unit_price'] ?? 0);
$originalSaleTotal = (float) ($almondSaleItem['total'] ?? 0);
$originalSaleHeaderTotal = (float) dbValue('SELECT total FROM sales WHERE id = ?', [$almondSaleId]);

/* Scenario 3: create Cashew from Sales with GM; stock stays zero and negative sale is blocked. */
$cashewName = 'Phase8 Cashew ' . $suffix;
$cashewUnits = [[
    'unit_id' => 2,
    'conversion_factor' => '1000',
    'purchase_price' => '600.00',
    'selling_price' => '800.00',
    'wholesale_price' => '750.00',
    'barcode' => '',
]];
[$cashewResponse, $cashew] = quickItem('/products/quick-item', [
    'name' => $cashewName,
    'sku' => 'P8CAS-' . $suffix,
    'barcode_mode' => 'auto',
    'base_unit_id' => 1,
    'item_type' => 'Dry fruit',
    'purchase_price' => '0.60',
    'retail_price' => '0.80',
    'wholesale_price' => '0.75',
    'gst_percent' => '0',
    'units' => $cashewUnits,
    'source' => 'sales',
]);
check($cashewResponse['status'] === 200 && ($cashew['ok'] ?? false) === true, 'Scenario 3: Cashew created from Sales');
$cashewId = productId($cashew);
check($cashewId > 0, 'Scenario 3: Cashew product id returned');
check((string) dbValue('SELECT created_source FROM products WHERE id = ?', [$cashewId]) === 'sales',
    'Scenario 3: Cashew source is sales');
check((int) dbValue('SELECT allow_negative_stock FROM products WHERE id = ?', [$cashewId]) === 0,
    'Scenario 3: Sales-created Cashew has negative stock disabled');
near((float) dbValue('SELECT stock_qty FROM products WHERE id = ?', [$cashewId]), 0.0,
    'Scenario 3: Sales-created Cashew starts with zero stock');
$posAfterCreate = httpRequest('/pos/retail');
check(str_contains($posAfterCreate['body'], $cashewName), 'Scenario 3: New Cashew appears in the POS item list');
$blockedSaleNotes = 'P8 blocked cashew sale ' . $suffix;
$blockedSale = sale($cashewId, 1, '1', '0.80', $blockedSaleNotes);
check((int) dbValue('SELECT COUNT(*) FROM sales WHERE notes = ?', [$blockedSaleNotes]) === 0,
    'Scenario 3: Selling zero-stock Sales-created Cashew is blocked');
near((float) dbValue('SELECT stock_qty FROM products WHERE id = ?', [$cashewId]), 0.0,
    'Scenario 3: Blocked sale leaves Cashew stock at zero');

/* Scenario 4: buy 20 KG Cashew, then sell 500 GM. */
$cashewPurchaseNotes = 'P8 cashew purchase ' . $suffix;
$cashewPurchase = purchase([
    'items' => [[
        'product_id' => (string) $cashewId,
        'unit_id' => '2',
        'quantity' => '20',
        'unit_price' => '600',
        'discount_percent' => '0',
        'batch_no' => 'P8-CAS-' . $suffix,
        'expiry_date' => '2028-12-31',
    ]],
], $cashewPurchaseNotes);
check($cashewPurchase['status'] === 302 && str_contains($cashewPurchase['location'], 'purchases/'),
    'Scenario 4: Purchase of 20 KG Cashew saves');
$cashewPurchaseId = (int) dbValue('SELECT id FROM purchases WHERE notes = ?', [$cashewPurchaseNotes]);
$cashewPurchaseItem = dbOne('SELECT * FROM purchase_items WHERE purchase_id = ? AND product_id = ?', [$cashewPurchaseId, $cashewId]);
near((float) ($cashewPurchaseItem['base_quantity'] ?? -1), 20000.0, 'Scenario 4: 20 KG converts to 20000 GM');
near((float) ($cashewPurchaseItem['conversion_factor'] ?? -1), 1000.0, 'Scenario 4: KG conversion factor is 1000');
near((float) dbValue('SELECT stock_qty FROM products WHERE id = ?', [$cashewId]), 20000.0,
    'Scenario 4: Cashew stock is 20000 GM');

$cashewSaleNotes = 'P8 cashew sale ' . $suffix;
$cashewSale = sale($cashewId, 1, '500', '0.80', $cashewSaleNotes);
check($cashewSale['status'] === 302 && str_contains($cashewSale['location'], 'sales/'),
    'Scenario 4: Sale of 500 GM Cashew saves');
$cashewSaleId = (int) dbValue('SELECT id FROM sales WHERE notes = ?', [$cashewSaleNotes]);
$cashewSaleItem = dbOne('SELECT * FROM sale_items WHERE sale_id = ? AND product_id = ?', [$cashewSaleId, $cashewId]);
near((float) ($cashewSaleItem['base_quantity'] ?? -1), 500.0, 'Scenario 4: Sale base quantity is 500 GM');
near((float) ($cashewSaleItem['conversion_factor'] ?? -1), 1.0, 'Scenario 4: GM sale conversion factor is 1');
near((float) dbValue('SELECT stock_qty FROM products WHERE id = ?', [$cashewId]) / 1000, 19.5,
    'Scenario 4: Cashew stock is 19.500 KG');

/* Scenario 5: change Almond retail price; historical invoice stays unchanged. */
[$priceResponse, $priceUpdate] = quickItem('/products/quick-item', [
    'product_id' => (string) $almondId,
    'name' => $almondName,
    'sku' => 'P8ALM-' . $suffix,
    'barcode_mode' => 'auto',
    'base_unit_id' => 2,
    'item_type' => 'Dry fruit',
    'purchase_price' => '1200.00',
    'retail_price' => '9999.00',
    'wholesale_price' => '1400.00',
    'gst_percent' => '0',
    'units' => $almondUnits,
    'tiers' => $almondTiers,
    'source' => 'sales',
]);
check($priceResponse['status'] === 200 && ($priceUpdate['ok'] ?? false) === true, 'Scenario 5: Almond retail price updated');
check(($priceUpdate['created'] ?? true) === false, 'Scenario 5: Price update reused the existing product');
near((float) dbValue('SELECT retail_price FROM products WHERE id = ?', [$almondId]), 1500.0,
    'Scenario 5: Product master shows the 25% retail hike');
$historyItem = dbOne('SELECT * FROM sale_items WHERE sale_id = ? AND product_id = ?', [$almondSaleId, $almondId]);
near((float) ($historyItem['unit_price'] ?? -1), $originalSaleUnitPrice, 'Scenario 5: Historical sale line price is unchanged');
near((float) ($historyItem['total'] ?? -1), $originalSaleTotal, 'Scenario 5: Historical sale line total is unchanged');
near((float) dbValue('SELECT total FROM sales WHERE id = ?', [$almondSaleId]), $originalSaleHeaderTotal,
    'Scenario 5: Historical sale header total is unchanged');

/* Scenario 6: different purchase/sales units with accurate conversions. */
$walnutName = 'Phase8 Walnut ' . $suffix;
$walnutUnits = [[
    'unit_id' => 4,
    'conversion_factor' => '0.25',
    'purchase_price' => '250.00',
    'selling_price' => '300.00',
    'wholesale_price' => '280.00',
    'barcode' => '',
]];
[$walnutResponse, $walnut] = quickItem('/purchases/quick-item', [
    'name' => $walnutName,
    'sku' => 'P8WLN-' . $suffix,
    'barcode_mode' => 'auto',
    'base_unit_id' => 2,
    'item_type' => 'Dry fruit',
    'purchase_price' => '1000.00',
    'retail_price' => '1200.00',
    'wholesale_price' => '1100.00',
    'gst_percent' => '0',
    'units' => $walnutUnits,
    'source' => 'purchase',
]);
check($walnutResponse['status'] === 200 && ($walnut['ok'] ?? false) === true, 'Scenario 6: Walnut created with a 250 GM sales unit');
$walnutId = productId($walnut);
$walnutPurchaseNotes = 'P8 walnut purchase ' . $suffix;
$walnutPurchase = purchase([
    'items' => [[
        'product_id' => (string) $walnutId,
        'unit_id' => '4',
        'quantity' => '8',
        'unit_price' => '250',
        'discount_percent' => '0',
        'batch_no' => 'P8-WLN-' . $suffix,
        'expiry_date' => '2028-12-31',
    ]],
], $walnutPurchaseNotes);
check($walnutPurchase['status'] === 302, 'Scenario 6: Purchase uses the 250 GM purchase unit');
$walnutPurchaseId = (int) dbValue('SELECT id FROM purchases WHERE notes = ?', [$walnutPurchaseNotes]);
$walnutPurchaseItem = dbOne('SELECT * FROM purchase_items WHERE purchase_id = ? AND product_id = ?', [$walnutPurchaseId, $walnutId]);
check($walnutPurchaseItem !== null && (string) $walnutPurchaseItem['unit_name'] === '250 Gram',
    'Scenario 6: Purchase line snapshots the 250 GM unit name');
near((float) ($walnutPurchaseItem['base_quantity'] ?? -1), 2.0, 'Scenario 6: 8 x 250 GM converts to 2 KG');
near((float) ($walnutPurchaseItem['conversion_factor'] ?? -1), 0.25, 'Scenario 6: Purchase conversion factor is 0.25');

$walnutSaleNotes = 'P8 walnut sale ' . $suffix;
$walnutSale = sale($walnutId, 4, '4', '300', $walnutSaleNotes);
check($walnutSale['status'] === 302, 'Scenario 6: Sale uses the 250 GM sales unit');
$walnutSaleId = (int) dbValue('SELECT id FROM sales WHERE notes = ?', [$walnutSaleNotes]);
$walnutSaleItem = dbOne('SELECT * FROM sale_items WHERE sale_id = ? AND product_id = ?', [$walnutSaleId, $walnutId]);
near((float) ($walnutSaleItem['base_quantity'] ?? -1), 1.0, 'Scenario 6: 4 x 250 GM converts to 1 KG');
near((float) ($walnutSaleItem['conversion_factor'] ?? -1), 0.25, 'Scenario 6: Sale conversion factor is 0.25');
near((float) dbValue('SELECT stock_qty FROM products WHERE id = ?', [$walnutId]), 1.0,
    'Scenario 6: Walnut stock is 1 KG after unit-converted purchase and sale');

/* Scenario 7: duplicate barcode validation. */
$duplicateBarcode = (string) ($almond['barcode'] ?? '');
[$duplicateResponse, $duplicate] = quickItem('/purchases/quick-item', [
    'name' => 'Phase8 Duplicate Barcode ' . $suffix,
    'sku' => 'P8DUP-' . $suffix,
    'barcode_mode' => 'custom',
    'barcode' => $duplicateBarcode,
    'base_unit_id' => 2,
    'purchase_price' => '100',
    'retail_price' => '120',
    'gst_percent' => '0',
    'source' => 'purchase',
]);
check($duplicateResponse['status'] === 422, 'Scenario 7: Duplicate barcode returns HTTP 422');
check(($duplicate['ok'] ?? true) === false, 'Scenario 7: Duplicate barcode response is not ok');
check(stripos($duplicateResponse['body'], 'barcode') !== false, 'Scenario 7: Duplicate barcode error message is specific');
check((int) dbValue('SELECT COUNT(*) FROM products WHERE sku = ?', ['P8DUP-' . $suffix]) === 0,
    'Scenario 7: Duplicate barcode product was not created');

/* AJAX search and detail payloads. */
$search = httpRequest('/purchases/product-search?q=' . urlencode($almondName) . '&context=purchase');
$searchJson = json_decode($search['body'], true);
check($search['status'] === 200 && is_array($searchJson) && ($searchJson['items'] ?? []) !== [],
    'Purchase AJAX product search returns Almond');
check(isset($searchJson['items'][0]['units']) && is_array($searchJson['items'][0]['units']),
    'Purchase AJAX product search includes unit payloads');
$detail = httpRequest('/products/' . $almondId . '/detail?context=sales&sale_type=wholesale&customer_id=0');
$detailJson = json_decode($detail['body'], true);
check($detail['status'] === 200 && ($detailJson['ok'] ?? false) === true, 'Product detail endpoint returns ok');
check(isset($detailJson['tiers']) && is_array($detailJson['tiers']) && $detailJson['tiers'] !== [],
    'Product detail endpoint includes wholesale tiers');
check(isset($detailJson['units']) && is_array($detailJson['units']) && $detailJson['units'] !== [],
    'Product detail endpoint includes alternative units');
$posSearch = httpRequest('/pos/product-search?q=' . urlencode($cashewName) . '&sale_type=retail');
$posSearchJson = json_decode($posSearch['body'], true);
check($posSearch['status'] === 200 && ($posSearchJson['items'] ?? []) !== [],
    'POS AJAX product search returns the Sales-created Cashew');

/* Stock-safe edit and cancellation markers. */
foreach ([
    'database/migrations/phase8_stock_edit_delete.sql',
    'resources/views/stock/movement_form.php',
] as $stockFile) {
    check(file_exists($testRoot . '/' . $stockFile), 'Stock edit/delete file exists: ' . $stockFile);
}
$stockEditMigration = (string) file_get_contents($testRoot . '/database/migrations/phase8_stock_edit_delete.sql');
foreach (['correction_add', 'correction_deduct', 'reversal_of_id', 'destination_batch_id',
    'out_movement_id', 'in_movement_id', 'delete_reason'] as $needle) {
    check(str_contains($stockEditMigration, $needle), 'Stock edit/delete migration marker: ' . $needle);
}
$stockRoutes = (string) file_get_contents($testRoot . '/routes/web.php');
foreach (['stock/adjustments/{id}/edit', 'stock/adjustments/{id}/delete',
    'stock/movements/{id}/edit', 'stock/movements/{id}/delete',
    'stock/transfers/{id}/edit', 'stock/transfers/{id}/delete'] as $needle) {
    check(str_contains($stockRoutes, $needle), 'Stock edit/delete route marker: ' . $needle);
}

if ($failures !== []) {
    echo "FAIL\n";
    foreach ($failures as $failure) {
        echo " - {$failure}\n";
    }
    exit(1);
}

echo "PASS - Phase 8 dynamic items and units {$checks} checks verified.\n";
