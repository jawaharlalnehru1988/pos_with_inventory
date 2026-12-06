<?php
declare(strict_types=1);

/**
 * Purchase GST + purchase/sale bill edit/delete integration test.
 * Run while the PHP built-in server serves this copy on port 8105.
 */

$baseUrl = 'http://127.0.0.1:8105/index.php?r=';
$testRoot = dirname(__DIR__);
$cookie = 'C:/Users/admin/AppData/Local/Temp/opencode/pos-work/cookies-bills-admin.txt';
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
$marker = 'HTTP bills test ' . date('His');
$purchaseIds = [];
$packingIds = [];
$saleId = 0;
$cashBefore = (float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 1');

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

function close(float $a, float $b, float $epsilon = 0.011): bool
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
        CURLOPT_USERAGENT => 'BillsEditHttpTest/1.0',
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

function productStock(int $productId): float
{
    return (float) dbValue('SELECT stock_qty FROM products WHERE id = ?', [$productId]);
}

function purchasePayload(string $notes, array $item, string $discount = '0', string $status = 'draft'): array
{
    return [
        'supplier_id' => 0,
        'purchase_date' => date('Y-m-d'),
        'place_of_supply' => 'KA',
        'gst_applicable' => '1',
        'bill_discount' => $discount,
        'freight' => '0',
        'additional_charges' => '0',
        'notes' => $notes,
        'status' => $status,
        'items' => [$item],
    ];
}

function salePayload(string $notes, string $quantity, string $price, string $payment, string $date, string $discount = '0'): array
{
    return [
        'sale_type' => 'retail',
        'gst_applicable' => '1',
        'customer_id' => 0,
        'customer_name' => '',
        'customer_phone' => '',
        'sale_date' => $date,
        'notes' => $notes,
        'bill_discount' => $discount,
        'items' => [[
            'product_id' => 1,
            'unit_id' => 3,
            'quantity' => $quantity,
            'unit_price' => $price,
            'discount_percent' => '0',
            'gst_percent' => '5',
            'price_inclusive' => '1',
        ]],
        'payments' => [[
            'payment_method' => 'cash',
            'account_id' => 1,
            'amount' => $payment,
            'reference_no' => '',
        ]],
    ];
}

try {
    $loginPage = httpRequest('/login');
    $csrf = extractCsrf($loginPage['body']);
    check($csrf !== '', 'Login CSRF token loaded');
    $login = postAs('/login', ['username' => 'admin', 'password' => 'admin123']);
    check($login['status'] === 302, 'Admin login succeeds');

    $purchaseForm = httpRequest('/purchases/create');
    check($purchaseForm['status'] === 200, 'New purchase form renders');
    check(str_contains($purchaseForm['body'], '<option value="0" selected>Excl. GST</option>'),
        'New purchase rows default to Excl. GST');
    check(str_contains($purchaseForm['body'], 'purchaseTaxHint'), 'Purchase form includes the GST totals preview');

    // Inclusive purchase: GST backs out of the entered price.
    $inclusiveNotes = $marker . ' inclusive';
    $inclusive = postAs('/purchases', purchasePayload($inclusiveNotes, [
        'product_id' => '1',
        'unit_id' => '2',
        'quantity' => '1',
        'unit_price' => '1050.00',
        'discount_percent' => '0',
        'gst_percent' => '5',
        'price_inclusive' => '1',
    ]));
    check($inclusive['status'] === 302 && preg_match('#purchases/(\d+)#', $inclusive['location'], $m) === 1,
        'Inclusive-GST purchase saves');
    $inclusiveId = (int) ($m[1] ?? 0);
    $purchaseIds[] = $inclusiveId;
    $inclusiveRow = dbOne('SELECT * FROM purchases WHERE id = ?', [$inclusiveId]);
    check(close((float) ($inclusiveRow['taxable_amount'] ?? 0), 1000.0), 'Inclusive purchase taxable amount is 1000');
    check(close((float) ($inclusiveRow['cgst_amount'] ?? 0) + (float) ($inclusiveRow['sgst_amount'] ?? 0), 50.0),
        'Inclusive purchase GST is 50');
    check(close((float) ($inclusiveRow['total'] ?? 0), 1050.0), 'Inclusive purchase total stays 1050');
    $inclusiveItem = dbOne('SELECT * FROM purchase_items WHERE purchase_id = ?', [$inclusiveId]);
    check(close((float) ($inclusiveItem['unit_price'] ?? 0), 1000.0), 'Inclusive purchase stores the ex-GST unit price');

    $inclusiveEdit = httpRequest('/purchases/' . $inclusiveId . '/edit');
    check($inclusiveEdit['status'] === 200
        && str_contains($inclusiveEdit['body'], '/purchases/' . $inclusiveId . '/edit'),
        'Purchase edit form renders with the edit action');
    check(preg_match('/name="items\[0\]\[unit_price\][^>]*value="(?:1000|1000\.00)"/', $inclusiveEdit['body']) === 1,
        'Purchase edit form reloads the stored ex-GST price');
    check(str_contains($inclusiveEdit['body'], 'name="bill_discount" id="purchaseBillDiscount" class="form-control" value="0"'),
        'Purchase edit form reloads the bill discount');

    $inclusiveUpdate = postAs('/purchases/' . $inclusiveId . '/edit', purchasePayload($inclusiveNotes, [
        'product_id' => '1',
        'unit_id' => '2',
        'quantity' => '1',
        'unit_price' => '1100.00',
        'discount_percent' => '0',
        'gst_percent' => '5',
        'price_inclusive' => '0',
    ]));
    check($inclusiveUpdate['status'] === 302, 'Draft purchase edit saves');
    $inclusiveAfter = dbOne('SELECT * FROM purchases WHERE id = ?', [$inclusiveId]);
    check((string) ($inclusiveAfter['purchase_no'] ?? '') === (string) ($inclusiveRow['purchase_no'] ?? ''),
        'Purchase edit preserves the bill number');
    check(close((float) ($inclusiveAfter['total'] ?? 0), 1155.0), 'Purchase edit recalculates the total');

    // Exclusive purchase with a bill discount, received into stock.
    $exclusiveNotes = $marker . ' exclusive';
    $stockBefore = productStock(1);
    $exclusive = postAs('/purchases', purchasePayload($exclusiveNotes, [
        'product_id' => '1',
        'unit_id' => '3',
        'quantity' => '10',
        'unit_price' => '100.00',
        'discount_percent' => '0',
        'gst_percent' => '5',
        'price_inclusive' => '0',
    ], '100', 'received'));
    check($exclusive['status'] === 302 && preg_match('#purchases/(\d+)#', $exclusive['location'], $m2) === 1,
        'Exclusive-GST received purchase saves');
    $exclusiveId = (int) ($m2[1] ?? 0);
    $purchaseIds[] = $exclusiveId;
    $exclusiveRow = dbOne('SELECT * FROM purchases WHERE id = ?', [$exclusiveId]);
    check(close((float) ($exclusiveRow['taxable_amount'] ?? 0), 900.0), 'Bill discount reduces the taxable amount');
    check(close((float) ($exclusiveRow['cgst_amount'] ?? 0) + (float) ($exclusiveRow['sgst_amount'] ?? 0), 45.0),
        'GST is calculated after the bill discount');
    check(close((float) ($exclusiveRow['total'] ?? 0), 945.0), 'Exclusive purchase total is 945');
    check(close(productStock(1), $stockBefore + 1.0), 'Received purchase adds 1 kg to product stock');

    $exclusiveEdit = httpRequest('/purchases/' . $exclusiveId . '/edit');
    check(preg_match('/name="items\[0\]\[unit_price\][^>]*value="(?:100|100\.00)"/', $exclusiveEdit['body']) === 1,
        'Exclusive purchase edit reloads the original price');
    check(str_contains($exclusiveEdit['body'], 'name="bill_discount" id="purchaseBillDiscount" class="form-control" value="100"'),
        'Purchase edit preserves the original bill discount');

    $stockBeforeEdit = productStock(1);
    $exclusiveUpdate = postAs('/purchases/' . $exclusiveId . '/edit', purchasePayload($exclusiveNotes, [
        'product_id' => '1',
        'unit_id' => '3',
        'quantity' => '10',
        'unit_price' => '100.00',
        'discount_percent' => '0',
        'gst_percent' => '12',
        'price_inclusive' => '0',
    ], '100', 'received'));
    check($exclusiveUpdate['status'] === 302, 'Received purchase edit saves');
    $exclusiveAfter = dbOne('SELECT * FROM purchases WHERE id = ?', [$exclusiveId]);
    check(close((float) ($exclusiveAfter['total'] ?? 0), 1008.0), 'Purchase edit applies the new GST rate');
    check(close(productStock(1), $stockBeforeEdit), 'Received purchase edit reverses and reapplies stock neutrally');
    $newItem = dbOne('SELECT * FROM purchase_items WHERE purchase_id = ?', [$exclusiveId]);
    check(close((float) ($newItem['cgst_rate'] ?? 0), 6.0) && close((float) ($newItem['sgst_rate'] ?? 0), 6.0),
        'Purchase edit stores the revised CGST/SGST rates');
    check((int) dbValue("SELECT COUNT(*) FROM audit_logs WHERE module='purchases' AND reference_id=? AND action='update'", [(string) $exclusiveId]) > 0,
        'Purchase edit writes an audit log');

    // A recorded supplier payment must be reversed when the bill is deleted.
    $cashBeforeSupplierPayment = (float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 1');
    $supplierPayment = postAs('/supplier-payments', [
        'purchase_id' => (string) $exclusiveId,
        'account_id' => '1',
        'payment_method' => 'cash',
        'amount' => '100.00',
        'reference_no' => $marker . ' payment',
        'payment_date' => date('Y-m-d'),
    ]);
    check($supplierPayment['status'] === 302, 'Supplier payment against the bill saves');
    check(close((float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 1'),
        $cashBeforeSupplierPayment - 100.0), 'Supplier payment reduces the cash account');
    check((int) dbValue('SELECT COUNT(*) FROM purchase_payments WHERE purchase_id = ?', [$exclusiveId]) === 1,
        'Supplier payment is linked to the purchase bill');

    // Sale edit: completed bill only, with stock and cash reversal.
    $saleNotes = $marker . ' sale';
    $saleDate = date('Y-m-d H:i:s');
    $stockBeforeSale = productStock(1);
    $cashAfterPurchase = (float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 1');
    $sale = postAs('/pos', salePayload($saleNotes, '2', '105.00', '210.00', $saleDate));
    check($sale['status'] === 302 && preg_match('#sales/(\d+)#', $sale['location'], $sm) === 1,
        'Inclusive-GST sale completes');
    $saleId = (int) ($sm[1] ?? 0);
    check($saleId > 0, 'Sale bill id captured');
    $saleRow = dbOne('SELECT * FROM sales WHERE id = ?', [$saleId]);
    check(close((float) ($saleRow['total'] ?? 0), 210.0), 'Sale total is 210 for two inclusive 105 packs');
    check(close((float) ($saleRow['cgst_amount'] ?? 0) + (float) ($saleRow['sgst_amount'] ?? 0), 10.0),
        'Sale GST is 10');
    check(close(productStock(1), $stockBeforeSale - 0.2), 'Sale consumes 0.2 kg from packed stock');
    check(close((float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 1'), $cashAfterPurchase + 210.0),
        'Sale adds 210 to the cash account');

    $detail = httpRequest('/sales/' . $saleId);
    check($detail['status'] === 200 && str_contains($detail['body'], 'Edit Bill'), 'Sale detail exposes the Edit Bill action');
    $list = httpRequest('/sales');
    check(str_contains($list['body'], 'title="Edit"'), 'Sale list exposes an edit action');
    $editForm = httpRequest('/sales/' . $saleId . '/edit');
    check($editForm['status'] === 200 && str_contains($editForm['body'], '/sales/' . $saleId . '/edit'),
        'Sale edit form renders with the edit action');
    check(str_contains($editForm['body'], 'name="edit_sale_id" value="' . $saleId . '"'),
        'Sale edit form carries the hidden bill id');
    check(preg_match('/<option value="1"\s+selected>Incl\. GST<\/option>/', $editForm['body']) === 1,
        'Sale edit form reloads the inclusive price mode');

    $newDate = date('Y-m-d H:i:s', strtotime('+1 day'));
    $update = postAs('/sales/' . $saleId . '/edit', salePayload($saleNotes, '4', '105.00', '420.00', $newDate));
    check($update['status'] === 302 && str_contains($update['location'], 'sales/' . $saleId),
        'Sale bill edit saves and redirects to the bill');
    $saleAfter = dbOne('SELECT * FROM sales WHERE id = ?', [$saleId]);
    check((string) ($saleAfter['invoice_no'] ?? '') === (string) ($saleRow['invoice_no'] ?? ''),
        'Sale edit preserves the invoice number');
    check((string) ($saleAfter['sale_date'] ?? '') === $newDate, 'Sale edit persists the corrected date');
    check(close((float) ($saleAfter['total'] ?? 0), 420.0), 'Sale edit recalculates the total');
    check(close(productStock(1), $stockBeforeSale - 0.4), 'Sale edit reverses the old stock effect and posts the corrected one');
    check(close((float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 1'), $cashAfterPurchase + 420.0),
        'Sale edit reverses the old cash effect and posts the corrected payment');
    check((int) dbValue('SELECT COUNT(*) FROM sale_stock_allocations WHERE sale_id = ?', [$saleId]) === 1,
        'Sale edit replaces the old allocation instead of duplicating it');
    check((int) dbValue("SELECT COUNT(*) FROM stock_movements WHERE reference_type='sale_edit' AND reference_id=?", [(string) $saleId]) > 0,
        'Sale edit records a reversal movement');
    check((int) dbValue("SELECT COUNT(*) FROM audit_logs WHERE module='sales' AND reference_id=? AND action='update'", [(string) $saleId]) > 0,
        'Sale edit writes an audit log');

    // Soft delete hides the bill and restores its posted effects.
    $saleDelete = postAs('/sales/' . $saleId . '/delete', ['reason' => $marker . ' cleanup']);
    check($saleDelete['status'] === 302, 'Edited sale can be soft-deleted');
    check(close(productStock(1), $stockBeforeSale), 'Soft-deleting the edited sale restores stock');
    check(close((float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 1'), $cashAfterPurchase),
        'Soft-deleting the edited sale restores the cash account');
    $deletedDetail = httpRequest('/sales/' . $saleId);
    check($deletedDetail['status'] === 302, 'Soft-deleted sale detail is not available');
    $listAfterDelete = httpRequest('/sales');
    check(!str_contains($listAfterDelete['body'], (string) ($saleRow['invoice_no'] ?? '')),
        'Soft-deleted sale is hidden from the sales list');
    $saleId = 0;

    // Sale edit preserves a non-zero bill discount when the bill is replayed unchanged.
    $discountNotes = $marker . ' sale discount';
    $discountDate = date('Y-m-d H:i:s');
    $discountStockBefore = productStock(1);
    $discountSale = postAs('/pos', salePayload($discountNotes, '2', '105.00', '200.00', $discountDate, '10'));
    check($discountSale['status'] === 302 && preg_match('#sales/(\\d+)#', $discountSale['location'], $dm) === 1,
        'Sale with a bill discount completes');
    $discountSaleId = (int) ($dm[1] ?? 0);
    $saleId = $discountSaleId;
    $discountRow = dbOne('SELECT * FROM sales WHERE id = ?', [$discountSaleId]);
    check(close((float) ($discountRow['discount_amount'] ?? 0), 10.0), 'Sale stores the bill discount');
    check(close((float) ($discountRow['total'] ?? 0), 200.0), 'Bill discount reduces the sale total');
    $discountEditForm = httpRequest('/sales/' . $discountSaleId . '/edit');
    check(preg_match('/name="bill_discount" id="posBillDiscount" class="form-control" value="10"/', $discountEditForm['body']) === 1,
        'Sale edit form reloads the bill discount');
    $discountUpdate = postAs('/sales/' . $discountSaleId . '/edit',
        salePayload($discountNotes, '2', '105.00', '200.00', $discountDate, '10'));
    check($discountUpdate['status'] === 302, 'Unchanged sale edit with a bill discount saves');
    $discountAfter = dbOne('SELECT * FROM sales WHERE id = ?', [$discountSaleId]);
    check(close((float) ($discountAfter['total'] ?? 0), 200.0), 'Replaying the edit preserves the discounted total');
    check(close(productStock(1), $discountStockBefore - 0.2), 'Replaying the edit preserves the stock effect');
    $discountDelete = postAs('/sales/' . $discountSaleId . '/delete', ['reason' => $marker . ' cleanup']);
    check($discountDelete['status'] === 302, 'Discounted sale can be soft-deleted');
    check(close(productStock(1), $discountStockBefore), 'Soft-deleting the discounted sale restores stock');
    $saleId = 0;

    // Regression: editing a purchase after its stock has been packed must not
    // recreate the full bulk batch and leave the packed batches behind.
    $packNotes = $marker . ' packed purchase edit';
    $stockBeforePackPurchase = productStock(1);
    $packPurchase = postAs('/purchases', purchasePayload($packNotes, [
        'product_id' => '1',
        'unit_id' => '2',
        'quantity' => '50',
        'unit_price' => '100.00',
        'discount_percent' => '0',
        'gst_percent' => '0',
        'price_inclusive' => '0',
    ], '0', 'received'));
    check($packPurchase['status'] === 302
        && preg_match('#purchases/(\d+)#', $packPurchase['location'], $pm) === 1,
        'Received 50 kg purchase for the packing regression saves');
    $packPurchaseId = (int) ($pm[1] ?? 0);
    $purchaseIds[] = $packPurchaseId;
    $stockAfterPackPurchase = productStock(1);
    check(close($stockAfterPackPurchase, $stockBeforePackPurchase + 50.0),
        'Packing regression purchase adds 50 kg to stock');

    $packItem = dbOne('SELECT id FROM purchase_items WHERE purchase_id = ? ORDER BY id LIMIT 1', [$packPurchaseId]);
    $packBatch = dbOne('SELECT id FROM stock_batches WHERE purchase_item_id = ? ORDER BY id LIMIT 1', [(int) ($packItem['id'] ?? 0)]);
    $packBatchId = (int) ($packBatch['id'] ?? 0);
    check($packBatchId > 0, 'Packing regression locates the batch created by the purchase');

    $packing = postAs('/stock/packing', [
        'from_location' => 'Main Store',
        'packing_date' => date('Y-m-d'),
        'notes' => $packNotes,
        'items' => [0 => [
            'product_id' => '1',
            'unit_id' => '3',
            'batch_id' => (string) $packBatchId,
            'quantity' => '50',
        ]],
    ]);
    check($packing['status'] === 302, '50 × 100 g packing records successfully');
    $packingRow = dbOne(
        'SELECT id FROM stock_transfers WHERE transfer_type = ? AND notes = ? ORDER BY id DESC LIMIT 1',
        ['packing', $packNotes]
    );
    $packingId = (int) ($packingRow['id'] ?? 0);
    $packingIds[] = $packingId;
    check($packingId > 0, 'Packing regression record found');

    $bulkAfterPacking = (float) dbValue(
        "SELECT COALESCE(SUM(quantity),0) FROM stock_batches WHERE product_id = 1 AND pack_unit_id IS NULL AND location = 'Main Store'"
    );
    $packedAfterPacking = (float) dbValue(
        'SELECT COALESCE(SUM(quantity),0) FROM stock_batches WHERE product_id = 1 AND pack_unit_id = 3'
    );
    $stockAfterPacking = productStock(1);
    check(close($packedAfterPacking, 5.0), 'Packing creates 5 kg in sellable packs');
    check(close($stockAfterPacking, $stockAfterPackPurchase), 'Packing keeps total stock neutral');

    $packEdit = postAs('/purchases/' . $packPurchaseId . '/edit', purchasePayload($packNotes . ' corrected', [
        'product_id' => '1',
        'unit_id' => '2',
        'quantity' => '50',
        'unit_price' => '100.00',
        'discount_percent' => '0',
        'gst_percent' => '0',
        'price_inclusive' => '0',
    ], '0', 'received'));
    check($packEdit['status'] === 302, 'Purchase notes can be edited after packing');
    check(close(productStock(1), $stockAfterPacking),
        'Editing a packed purchase does not inflate stock by the packed quantity');
    check(close((float) dbValue(
        "SELECT COALESCE(SUM(quantity),0) FROM stock_batches WHERE product_id = 1 AND pack_unit_id IS NULL AND location = 'Main Store'"
    ), $bulkAfterPacking), 'Bulk stock stays consumed after the purchase edit');
    check(close((float) dbValue(
        'SELECT COALESCE(SUM(quantity),0) FROM stock_batches WHERE product_id = 1 AND pack_unit_id = 3'
    ), 5.0), 'Packed stock is retained after the purchase edit');

    $blockedEdit = postAs('/purchases/' . $packPurchaseId . '/edit', purchasePayload($packNotes . ' changed qty', [
        'product_id' => '1',
        'unit_id' => '2',
        'quantity' => '60',
        'unit_price' => '100.00',
        'discount_percent' => '0',
        'gst_percent' => '0',
        'price_inclusive' => '0',
    ], '0', 'received'));
    check($blockedEdit['status'] === 200
        && str_contains($blockedEdit['body'], 'already been sold, packed, transferred or adjusted'),
        'Changing the quantity of an already packed purchase is blocked');
    check(close(productStock(1), $stockAfterPacking), 'Blocked purchase edit leaves stock untouched');

    // Purchase deletion cancels the received bill, reverses every linked
    // movement and then permanently removes the bill row.
    $deleteForm = httpRequest('/purchases/' . $exclusiveId);
    check($deleteForm['status'] === 200
        && str_contains($deleteForm['body'], 'PERMANENTLY delete purchase bill ' . (string) ($exclusiveRow['purchase_no'] ?? '')),
        'Purchase detail asks for permanent-deletion confirmation');
    $purchaseListBeforeDelete = httpRequest('/purchases');
    check(str_contains($purchaseListBeforeDelete['body'],
        'PERMANENTLY delete purchase bill ' . (string) ($exclusiveRow['purchase_no'] ?? '')),
        'Purchase list asks for permanent-deletion confirmation');

    $stockBeforeDelete = productStock(1);
    $cashBeforeDelete = (float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 1');
    $purchaseDelete = postAs('/purchases/' . $exclusiveId . '/delete', ['reason' => $marker . ' cleanup']);
    check($purchaseDelete['status'] === 302, 'Edited received purchase can be permanently deleted');
    check(close(productStock(1), $stockBeforeDelete - 1.0), 'Permanent purchase deletion reverses its stock');
    check(close((float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 1'), $cashBeforeDelete + 100.0),
        'Permanent purchase deletion reverses linked supplier payments');
    check(dbOne('SELECT id FROM purchases WHERE id = ?', [$exclusiveId]) === null,
        'Permanently deleted purchase row is gone');
    check((int) dbValue('SELECT COUNT(*) FROM purchase_items WHERE purchase_id = ?', [$exclusiveId]) === 0,
        'Permanently deleted purchase items are gone');
    check((int) dbValue('SELECT COUNT(*) FROM purchase_payments WHERE purchase_id = ?', [$exclusiveId]) === 0,
        'Permanently deleted purchase payments are gone');
    check((int) dbValue("SELECT COUNT(*) FROM stock_movements WHERE reference_type='purchase' AND reference_id=? AND quantity < 0",
        [(string) $exclusiveId]) > 0, 'Permanent purchase deletion records a cancelling stock movement');
    check((int) dbValue("SELECT COUNT(*) FROM cash_transactions WHERE reference_type='purchase_delete' AND reference_id=? AND direction='in'",
        [(string) $exclusiveId]) > 0, 'Permanent purchase deletion records a payment reversal');
    check((int) dbValue("SELECT COUNT(*) FROM audit_logs WHERE module='purchases' AND action='delete' AND reference_id=? AND details LIKE '%permanently deleted%'",
        [(string) $exclusiveId]) > 0, 'Permanent purchase deletion writes an audit entry');
    $deletedPurchaseDetail = httpRequest('/purchases/' . $exclusiveId);
    check($deletedPurchaseDetail['status'] === 302, 'Permanently deleted purchase detail is not available');
    $purchaseList = httpRequest('/purchases');
    check(!preg_match('#/purchases/' . preg_quote((string) $exclusiveId, '#') . '(/|\")#', $purchaseList['body']),
        'Permanently deleted purchase is hidden from the purchase list');
} catch (Throwable $exception) {
    $failures[] = 'Unexpected exception: ' . $exception->getMessage();
    echo "FAIL: Unexpected exception: {$exception->getMessage()}\n";
} finally {
    if ($saleId > 0) {
        @postAs('/sales/' . $saleId . '/delete', ['reason' => $marker . ' failure cleanup']);
    }
    foreach (array_reverse($packingIds) as $packingId) {
        if ($packingId > 0) {
            @postAs('/stock/packing/' . $packingId . '/delete', ['reason' => $marker . ' failure cleanup']);
        }
    }
    foreach (array_reverse($purchaseIds) as $purchaseId) {
        $row = dbOne('SELECT status, deleted_at FROM purchases WHERE id = ?', [$purchaseId]);
        if ($row && $row['deleted_at'] === null) {
            @postAs('/purchases/' . $purchaseId . '/delete', ['reason' => $marker . ' failure cleanup']);
        }
    }
}

echo "\n{$checks} checks, " . count($failures) . " failures\n";
if ($failures !== []) {
    foreach ($failures as $failure) {
        echo " - {$failure}\n";
    }
    exit(1);
}
echo "ALL CHECKS PASSED\n";
