<?php
declare(strict_types=1);

/**
 * Packing / packed-first POS / wastage integration test.
 * Run while the PHP built-in server serves this copy on port 8105.
 */

$baseUrl = 'http://127.0.0.1:8105/index.php?r=';
$testRoot = dirname(__DIR__);
$cookie = 'C:/Users/admin/AppData/Local/Temp/opencode/pos-work/cookies-packing-admin.txt';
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
$marker = 'HTTP pack/wastage test ' . date('His');
$saleId = 0;
$saleDeleted = false;
$wastageId = 0;
$wastageCancelled = false;
$packingId = 0;
$packingCancelled = false;
$product2PurchaseId = 0;
$product2PurchaseCancelled = false;
$product2PackingIds = [];
$product2SaleId = 0;
$product2SaleDeleted = false;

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

function close(float $a, float $b, float $epsilon = 0.0001): bool
{
    return abs($a - $b) <= $epsilon;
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
        CURLOPT_USERAGENT => 'PackingWastageHttpTest/1.0',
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

function stockQty(int $productId): float
{
    return (float) dbValue('SELECT stock_qty FROM products WHERE id = ?', [$productId]);
}

/** Read the live count the application exposes to bill screens. */
function packageCountFromDetail(int $productId, int $unitId): float
{
    $response = httpRequest('/products/' . $productId . '/detail?context=sales');
    if ($response['status'] !== 200) {
        return -1.0;
    }
    $payload = json_decode($response['body'], true);
    if (!is_array($payload) || !isset($payload['packed_packages'])) {
        return -1.0;
    }
    $packages = $payload['packed_packages'];
    $entry = $packages[(string) $unitId] ?? $packages[$unitId] ?? null;
    return is_array($entry) ? (float) ($entry['package_count'] ?? -1) : 0.0;
}

function stockTotals(): array
{
    return [
        'product' => (float) dbValue('SELECT stock_qty FROM products WHERE id = 1'),
        'bulk' => (float) dbValue("SELECT COALESCE(SUM(quantity),0) FROM stock_batches WHERE product_id = 1 AND pack_unit_id IS NULL"),
        'packed' => (float) dbValue("SELECT COALESCE(SUM(quantity),0) FROM stock_batches WHERE product_id = 1 AND pack_unit_id IS NOT NULL"),
    ];
}

$initial = stockTotals();

try {
    $loginPage = httpRequest('/login');
    $csrf = extractCsrf($loginPage['body']);
    check($csrf !== '', 'Login CSRF token loaded');
    $login = postAs('/login', ['username' => 'admin', 'password' => 'admin123']);
    check($login['status'] === 302 && str_contains($login['location'], 'dashboard'), 'Admin login succeeds');

    $list = httpRequest('/stock/packing');
    check($list['status'] === 200 && str_contains($list['body'], 'Stock Packing'), 'Packing list screen renders');
    check(str_contains($list['body'], 'New Packing'), 'Packing list offers a new packing action');

    $form = httpRequest('/stock/packing/create');
    check($form['status'] === 200 && str_contains($form['body'], 'js-packing-product'), 'Packing form renders product rows');
    foreach (['100 Gram', '250 Gram', '500 Gram', 'Packed Stock'] as $needle) {
        check(str_contains($form['body'], $needle), 'Packing form includes: ' . $needle);
    }

    $invalidPack = postAs('/stock/packing', [
        'from_location' => 'Main Store',
        'packing_date' => date('Y-m-d'),
        'notes' => $marker . ' invalid',
        'items' => [0 => ['product_id' => 1, 'unit_id' => 2, 'batch_id' => '', 'quantity' => '1']],
    ]);
    check($invalidPack['status'] === 200
        && str_contains($invalidPack['body'], 'select an additional/pack unit'),
        'Packing rejects a base unit');

    $pack = postAs('/stock/packing', [
        'from_location' => 'Main Store',
        'packing_date' => date('Y-m-d'),
        'notes' => $marker,
        'items' => [0 => ['product_id' => 1, 'unit_id' => 3, 'batch_id' => '', 'quantity' => '10']],
    ]);
    check($pack['status'] === 302 && str_contains($pack['location'], 'stock/packing'), 'Packing save redirects to packing list');

    $packing = dbOne(
        'SELECT * FROM stock_transfers WHERE transfer_type = ? AND notes = ? ORDER BY id DESC LIMIT 1',
        ['packing', $marker]
    );
    $packingId = (int) ($packing['id'] ?? 0);
    check($packingId > 0, 'Packing record created with transfer_type=packing');
    check(str_starts_with((string) ($packing['transfer_no'] ?? ''), 'PCK/'), 'Packing uses the PCK number series');

    $item = dbOne('SELECT * FROM stock_transfer_items WHERE transfer_id = ? LIMIT 1', [$packingId]);
    check((int) ($item['unit_id'] ?? 0) === 3, 'Packing line stores the selected 100 g unit');
    check(close((float) ($item['quantity'] ?? 0), 10.0), 'Packing line stores 10 packs');
    check(close((float) ($item['base_quantity'] ?? 0), 1.0), 'Packing line converts 10 × 100 g to 1 kg base stock');

    $packedBatch = dbOne(
        'SELECT * FROM stock_batches WHERE product_id = 1 AND pack_unit_id = 3 AND location = ? ORDER BY id DESC LIMIT 1',
        ['Packed Stock']
    );
    $packedBatchId = (int) ($packedBatch['id'] ?? 0);
    check($packedBatchId > 0, 'Packed stock batch created in Packed Stock');
    check(close((float) ($packedBatch['quantity'] ?? 0), 1.0), 'Packed stock batch quantity is 1 kg base');

    $afterPack = stockTotals();
    check(close($afterPack['bulk'], $initial['bulk'] - 1.0), 'Packing deducts 1 kg from bulk stock');
    check(close($afterPack['packed'], $initial['packed'] + 1.0), 'Packing adds 1 kg to packed stock');
    check(close($afterPack['product'], $initial['product']), 'Total product stock stays unchanged after packing');

    $outMovement = dbOne(
        "SELECT * FROM stock_movements WHERE reference_type = 'stock_transfer' AND reference_id = ? AND movement_type = 'transfer_out' ORDER BY id DESC LIMIT 1",
        [(string) $packingId]
    );
    $inMovement = dbOne(
        "SELECT * FROM stock_movements WHERE reference_type = 'stock_transfer' AND reference_id = ? AND movement_type = 'transfer_in' ORDER BY id DESC LIMIT 1",
        [(string) $packingId]
    );
    check(close((float) ($outMovement['quantity'] ?? 0), -1.0), 'Packing posts a -1 kg transfer-out movement');
    check(close((float) ($inMovement['quantity'] ?? 0), 1.0), 'Packing posts a +1 kg transfer-in movement');

    $packingDetail = httpRequest('/stock/packing/' . $packingId);
    check($packingDetail['status'] === 200 && str_contains($packingDetail['body'], $packing['transfer_no']), 'Packing detail screen renders');
    $listAfterPack = httpRequest('/stock/packing');
    check(str_contains($listAfterPack['body'], $packing['transfer_no']), 'Packing appears in the packing list');
    $transferList = httpRequest('/stock/transfers');
    check(!str_contains($transferList['body'], $packing['transfer_no']), 'Packing is hidden from the ordinary transfer list');

    $sale = postAs('/pos', [
        'sale_type' => 'retail',
        'gst_applicable' => '1',
        'customer_id' => 0,
        'customer_name' => '',
        'customer_phone' => '',
        'sale_date' => date('Y-m-d H:i:s'),
        'notes' => $marker . ' sale',
        'bill_discount' => '0',
        'items' => [0 => [
            'product_id' => 1,
            'unit_id' => 3,
            'quantity' => '2',
            'unit_price' => '130.00',
            'discount_percent' => '0',
            'gst_percent' => '5',
            'price_inclusive' => '0',
        ]],
        'payments' => [0 => [
            'payment_method' => 'cash',
            'account_id' => 0,
            'amount' => '273.00',
            'reference_no' => '',
        ]],
    ]);
    check($sale['status'] === 302 && preg_match('#sales/(\d+)#', $sale['location'], $saleMatch) === 1,
        'POS sale of 100 g packs completes');
    $saleId = (int) ($saleMatch[1] ?? 0);
    check($saleId > 0, 'Sale bill id captured for packed-first validation');

    $allocation = dbOne(
        'SELECT * FROM sale_stock_allocations WHERE sale_id = ? AND product_id = 1 ORDER BY id DESC LIMIT 1',
        [$saleId]
    );
    $allocatedBatch = dbOne('SELECT * FROM stock_batches WHERE id = ?', [$allocation['batch_id'] ?? 0]);
    check((int) ($allocatedBatch['pack_unit_id'] ?? 0) === 3
        && ($allocatedBatch['location'] ?? '') === 'Packed Stock',
        'POS sale consumes a 100 g packed batch before bulk stock');
    check(close((float) ($allocation['quantity'] ?? 0), -0.2), 'POS sale deducts 0.2 kg for 2 × 100 g');

    $afterSale = stockTotals();
    check(close($afterSale['packed'], $initial['packed'] + 0.8), 'Packed stock falls by 0.2 kg after the sale');
    check(close($afterSale['bulk'], $initial['bulk'] - 1.0), 'Bulk stock is untouched while packed stock is available');

    $saleDelete = postAs('/sales/' . $saleId . '/delete', ['reason' => $marker . ' cleanup']);
    check($saleDelete['status'] === 302, 'Test sale bill soft-deleted during cleanup');
    $saleDeleted = true;
    check(close(stockTotals()['packed'], $initial['packed'] + 1.0), 'Soft-deleting the sale restores packed stock');

    // Create a dedicated second product so the scenario is independent of demo data.
    $product2Name = 'CASHEW W320';
    $product2Sku = 'PCKCAS-' . date('His') . '-' . random_int(100, 999);
    $product2Insert = $pdo->prepare(
        'INSERT INTO products(name, sku, gst_percent, base_unit_id, purchase_price, retail_price, status, created_at)
         VALUES(?, ?, 0, 2, 800.00, 900.00, 1, NOW())'
    );
    $product2Insert->execute([$product2Name, $product2Sku]);
    $product2Id = (int) $pdo->lastInsertId();
    $pdo->prepare(
        'INSERT INTO product_units(product_id, unit_id, conversion_factor, is_base, purchase_price, selling_price, status, created_at)
         VALUES(?, 2, 1, 1, 800.00, 900.00, 1, NOW())'
    )->execute([$product2Id]);
    $pdo->prepare(
        'INSERT INTO product_units(product_id, unit_id, conversion_factor, is_base, purchase_price, selling_price, status, created_at)
         VALUES(?, 3, 0.1, 0, 80.00, 90.00, 1, NOW())'
    )->execute([$product2Id]);

    // The same lifecycle on a second product proves the counts are generic.
    $product2StartQty = stockQty($product2Id);
    $product2StartCount = packageCountFromDetail($product2Id, 3);
    check($product2StartCount >= 0, 'Packed package counts are exposed for a second product');

    $summaryPage = httpRequest('/stock');
    check($summaryPage['status'] === 200
        && str_contains($summaryPage['body'], 'Packs available')
        && str_contains($summaryPage['body'], 'CASHEW W320'),
        'Stock summary shows the packs-available column for multiple products');
    $packingCountPage = httpRequest('/stock/packing/create');
    check(str_contains($packingCountPage['body'], 'packed_packages')
        && str_contains($packingCountPage['body'], 'already packed'),
        'Packing form embeds live packed counts and shows the existing count');
    $posCountPage = httpRequest('/pos');
    check(str_contains($posCountPage['body'], 'data-packed-counts')
        && str_contains($posCountPage['body'], 'packs ready'),
        'POS screen exposes packed counts on product and unit options');

    $product2PurchaseNotes = $marker . ' cashew purchase';
    $product2Purchase = postAs('/purchases', [
        'supplier_id' => 0,
        'purchase_date' => date('Y-m-d'),
        'place_of_supply' => 'KA',
        'gst_applicable' => '0',
        'bill_discount' => '0',
        'freight' => '0',
        'additional_charges' => '0',
        'notes' => $product2PurchaseNotes,
        'status' => 'received',
        'items' => [[
            'product_id' => (string) $product2Id,
            'unit_id' => '2',
            'quantity' => '1',
            'unit_price' => '830.00',
            'discount_percent' => '0',
            'batch_no' => 'PWC-' . date('His'),
            'expiry_date' => '2028-12-31',
        ]],
    ]);
    check($product2Purchase['status'] === 302 && str_contains($product2Purchase['location'], 'purchases/'),
        'Purchase of another product saves with status 302');
    $product2PurchaseId = (int) dbValue('SELECT id FROM purchases WHERE notes = ?', [$product2PurchaseNotes]);
    check($product2PurchaseId > 0, 'Second product purchase record found');
    check(close(stockQty($product2Id), $product2StartQty + 1.0), 'Purchase adds 1 kg to the created CASHEW stock');
    check(close(packageCountFromDetail($product2Id, 3), $product2StartCount),
        'Purchase adds bulk stock without changing the packed package count');

    $pack2aNotes = $marker . ' cashew pack 1';
    $pack2a = postAs('/stock/packing', [
        'from_location' => 'Main Store',
        'packing_date' => date('Y-m-d'),
        'notes' => $pack2aNotes,
        'items' => [0 => ['product_id' => $product2Id, 'unit_id' => 3, 'batch_id' => '', 'quantity' => '5']],
    ]);
    check($pack2a['status'] === 302, 'First CASHEW packing save succeeds');
    $pack2aId = (int) dbValue('SELECT id FROM stock_transfers WHERE transfer_type = ? AND notes = ?',
        ['packing', $pack2aNotes]);
    if ($pack2aId > 0) {
        $product2PackingIds[] = $pack2aId;
    }
    check($pack2aId > 0, 'First CASHEW packing record found');
    check(close(packageCountFromDetail($product2Id, 3), $product2StartCount + 5),
        'Packing 5 × 100 g creates 5 available packs for the second product');

    $pack2bNotes = $marker . ' cashew pack 2';
    $pack2b = postAs('/stock/packing', [
        'from_location' => 'Main Store',
        'packing_date' => date('Y-m-d'),
        'notes' => $pack2bNotes,
        'items' => [0 => ['product_id' => $product2Id, 'unit_id' => 3, 'batch_id' => '', 'quantity' => '3']],
    ]);
    check($pack2b['status'] === 302, 'Second CASHEW packing save succeeds');
    $pack2bId = (int) dbValue('SELECT id FROM stock_transfers WHERE transfer_type = ? AND notes = ?',
        ['packing', $pack2bNotes]);
    if ($pack2bId > 0) {
        $product2PackingIds[] = $pack2bId;
    }
    check($pack2bId > 0, 'Second CASHEW packing record found');
    check(close(packageCountFromDetail($product2Id, 3), $product2StartCount + 8),
        'Packing the same 100 g unit again adds 3 packs to the existing 5');
    check(close(stockQty($product2Id), $product2StartQty + 1.0),
        'Repeated packing keeps total product stock unchanged');

    $product2Sale = postAs('/pos', [
        'sale_type' => 'retail',
        'gst_applicable' => '0',
        'customer_id' => 0,
        'customer_name' => '',
        'customer_phone' => '',
        'sale_date' => date('Y-m-d H:i:s'),
        'notes' => $marker . ' cashew sale',
        'bill_discount' => '0',
        'items' => [0 => [
            'product_id' => $product2Id,
            'unit_id' => 3,
            'quantity' => '2',
            'unit_price' => '101.00',
            'discount_percent' => '0',
            'gst_percent' => '0',
            'price_inclusive' => '0',
        ]],
        'payments' => [0 => [
            'payment_method' => 'cash',
            'account_id' => 0,
            'amount' => '202.00',
            'reference_no' => '',
        ]],
    ]);
    check($product2Sale['status'] === 302
        && preg_match('#sales/(\d+)#', $product2Sale['location'], $product2SaleMatch) === 1,
        'POS sale of the second product 100 g packs completes');
    $product2SaleId = (int) ($product2SaleMatch[1] ?? 0);
    check($product2SaleId > 0, 'Second product sale id captured');
    check(close(packageCountFromDetail($product2Id, 3), $product2StartCount + 6),
        'Selling 2 × 100 g reduces the existing packed package count from 8 to 6');

    $product2SaleDelete = postAs('/sales/' . $product2SaleId . '/delete', ['reason' => $marker . ' cleanup']);
    check($product2SaleDelete['status'] === 302, 'Second product test sale soft-deleted during cleanup');
    $product2SaleDeleted = true;
    check(close(packageCountFromDetail($product2Id, 3), $product2StartCount + 8),
        'Soft-deleting the sale restores the packed package count');

    foreach (array_reverse($product2PackingIds) as $product2PackingId) {
        @postAs('/stock/packing/' . $product2PackingId . '/delete', ['reason' => $marker . ' cleanup']);
    }
    $product2PackingIds = [];
    check(close(packageCountFromDetail($product2Id, 3), $product2StartCount),
        'Cancelling both packing records restores the original pack count');

    $product2PurchaseCancel = postAs('/purchases/' . $product2PurchaseId . '/cancel',
        ['reason' => $marker . ' cleanup']);
    check($product2PurchaseCancel['status'] === 302, 'Second product purchase cancelled during cleanup');
    $product2PurchaseCancelled = true;
    check(close(stockQty($product2Id), $product2StartQty), 'Purchase cancellation restores the original CASHEW stock');

    $wastageForm = httpRequest('/stock/wastage/create');
    check($wastageForm['status'] === 200 && str_contains($wastageForm['body'], 'js-wastage-form'), 'Wastage form renders');
    check(str_contains($wastageForm['body'], 'Record Wastage'), 'Wastage form has a record action');

    $invalidWastage = postAs('/stock/wastage', [
        'product_id' => 1,
        'unit_id' => 2,
        'batch_id' => $packedBatchId,
        'quantity' => '1',
        'reason' => $marker . ' invalid unit',
        'adjustment_date' => date('Y-m-d'),
    ]);
    check($invalidWastage['status'] === 200
        && str_contains($invalidWastage['body'], 'This batch is packed as'),
        'Wastage rejects a unit that does not match the packed batch');

    $wastage = postAs('/stock/wastage', [
        'product_id' => 1,
        'unit_id' => 3,
        'batch_id' => $packedBatchId,
        'quantity' => '2',
        'reason' => $marker,
        'adjustment_date' => date('Y-m-d'),
    ]);
    check($wastage['status'] === 302 && str_contains($wastage['location'], 'stock/wastage'), 'Wastage save redirects to wastage list');

    $wastageRow = dbOne('SELECT * FROM stock_adjustments WHERE adjustment_type = ? AND reason = ? ORDER BY id DESC LIMIT 1',
        ['wastage', $marker]);
    $wastageId = (int) ($wastageRow['id'] ?? 0);
    check($wastageId > 0, 'Wastage record created with adjustment_type=wastage');
    check(str_starts_with((string) ($wastageRow['adjustment_no'] ?? ''), 'WST/'), 'Wastage uses the WST number series');
    check((int) ($wastageRow['unit_id'] ?? 0) === 3, 'Wastage stores the counted 100 g unit');
    check(close((float) ($wastageRow['quantity'] ?? 0), 2.0), 'Wastage stores 2 packs as entered');
    check(close((float) ($wastageRow['conversion_factor'] ?? 0), 0.1), 'Wastage stores the 100 g conversion factor');
    check(close((float) ($wastageRow['base_quantity'] ?? 0), 0.2), 'Wastage converts 2 × 100 g to 0.2 kg base stock');

    $wastageMovement = dbOne(
        "SELECT * FROM stock_movements WHERE reference_type = 'stock_adjustment' AND reference_id = ? AND movement_type = 'wastage_deduct' ORDER BY id DESC LIMIT 1",
        [(string) $wastageId]
    );
    check(close((float) ($wastageMovement['quantity'] ?? 0), -0.2), 'Wastage posts a -0.2 kg wastage_deduct movement');

    $afterWastage = stockTotals();
    check(close($afterWastage['packed'], $initial['packed'] + 0.8), 'Wastage reduces packed stock by 0.2 kg');
    check(close($afterWastage['bulk'], $initial['bulk'] - 1.0), 'Wastage does not change bulk stock');

    $wastageList = httpRequest('/stock/wastage');
    check($wastageList['status'] === 200 && str_contains($wastageList['body'], $wastageRow['adjustment_no']),
        'Wastage appears in the dedicated wastage list');

    $wastageEditForm = httpRequest('/stock/wastage/' . $wastageId . '/edit');
    check($wastageEditForm['status'] === 200
        && str_contains($wastageEditForm['body'], '/stock/wastage/' . $wastageId . '/edit')
        && str_contains($wastageEditForm['body'], 'value="2.0000"'),
        'Wastage edit screen loads the existing record');

    $wastageUpdate = postAs('/stock/wastage/' . $wastageId . '/edit', [
        'product_id' => 1,
        'unit_id' => 3,
        'batch_id' => $packedBatchId,
        'quantity' => '3',
        'reason' => $marker,
        'adjustment_date' => date('Y-m-d'),
    ]);
    check($wastageUpdate['status'] === 302 && str_contains($wastageUpdate['location'], 'stock/wastage'),
        'Wastage correction saves and redirects to the wastage list');

    $updatedWastage = dbOne('SELECT * FROM stock_adjustments WHERE id = ?', [$wastageId]);
    check(close((float) ($updatedWastage['quantity'] ?? 0), 3.0), 'Wastage edit stores the corrected 3 packs');
    check(close((float) ($updatedWastage['base_quantity'] ?? 0), 0.3), 'Wastage edit converts 3 × 100 g to 0.3 kg base stock');
    check(($updatedWastage['status'] ?? '') === 'completed', 'Wastage record remains completed after correction');

    $afterEdit = stockTotals();
    check(close($afterEdit['packed'], $initial['packed'] + 0.7), 'Wastage edit reduces packed stock by a net 0.3 kg');
    check(close($afterEdit['bulk'], $initial['bulk'] - 1.0), 'Wastage edit does not change bulk stock');

    $oldMovementStatus = dbValue('SELECT status FROM stock_movements WHERE id = ?', [$wastageMovement['id']]);
    check($oldMovementStatus === 'cancelled', 'Original wastage movement is cancelled by the correction');
    $newWastageMovement = dbOne(
        "SELECT * FROM stock_movements WHERE reference_type = 'stock_adjustment' AND reference_id = ?
         AND movement_type = 'wastage_deduct' AND status = 'posted' ORDER BY id DESC LIMIT 1",
        [(string) $wastageId]
    );
    check(close((float) ($newWastageMovement['quantity'] ?? 0), -0.3), 'Corrected wastage posts a new -0.3 kg movement');
    check((int) ($newWastageMovement['id'] ?? 0) !== (int) ($wastageMovement['id'] ?? 0),
        'Corrected wastage keeps a separate audited movement row');

    $wastageCancel = postAs('/stock/wastage/' . $wastageId . '/delete', ['reason' => $marker . ' cleanup']);
    check($wastageCancel['status'] === 302, 'Wastage cancel request succeeds');
    $wastageCancelled = true;
    check(close(stockTotals()['packed'], $initial['packed'] + 1.0), 'Cancelling wastage restores packed stock');

    $packingCancel = postAs('/stock/packing/' . $packingId . '/delete', ['reason' => $marker . ' cleanup']);
    check($packingCancel['status'] === 302, 'Packing cancel request succeeds');
    $packingCancelled = true;

    $final = stockTotals();
    check(close($final['product'], $initial['product']), 'Total product stock restored after cleanup');
    check(close($final['bulk'], $initial['bulk']), 'Bulk stock restored after cleanup');
    check(close($final['packed'], $initial['packed']), 'Packed stock restored after cleanup');

    $cancelledPacking = dbOne('SELECT status FROM stock_transfers WHERE id = ?', [$packingId]);
    check(($cancelledPacking['status'] ?? '') === 'cancelled', 'Cancelled packing record retained with cancelled status');
    $finalList = httpRequest('/stock/packing');
    check(!str_contains($finalList['body'], $packing['transfer_no']), 'Cancelled packing hidden from normal list');
} catch (Throwable $exception) {
    $failures[] = 'Unexpected exception: ' . $exception->getMessage();
    echo "FAIL: Unexpected exception: {$exception->getMessage()}\n";
} finally {
    if ($saleId > 0 && !$saleDeleted) {
        @postAs('/sales/' . $saleId . '/delete', ['reason' => $marker . ' failure cleanup']);
    }
    if ($wastageId > 0 && !$wastageCancelled) {
        @postAs('/stock/wastage/' . $wastageId . '/delete', ['reason' => $marker . ' failure cleanup']);
    }
    if ($packingId > 0 && !$packingCancelled) {
        @postAs('/stock/packing/' . $packingId . '/delete', ['reason' => $marker . ' failure cleanup']);
    }
    if ($product2SaleId > 0 && !$product2SaleDeleted) {
        @postAs('/sales/' . $product2SaleId . '/delete', ['reason' => $marker . ' failure cleanup']);
    }
    foreach (array_reverse($product2PackingIds) as $product2PackingId) {
        @postAs('/stock/packing/' . $product2PackingId . '/delete', ['reason' => $marker . ' failure cleanup']);
    }
    if ($product2PurchaseId > 0 && !$product2PurchaseCancelled) {
        @postAs('/purchases/' . $product2PurchaseId . '/cancel', ['reason' => $marker . ' failure cleanup']);
    }
}

echo "\n{$checks} checks, " . count($failures) . " failures\n";
if ($failures) {
    foreach ($failures as $failure) {
        echo " - {$failure}\n";
    }
    exit(1);
}
echo "ALL CHECKS PASSED\n";
