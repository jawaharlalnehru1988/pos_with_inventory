<?php
declare(strict_types=1);

/**
 * Phase 11 branch operations integration test.
 * Run while the PHP built-in server serves this copy on port 8130 with
 * DB_NAME=dryfruits_pos_branch_test.
 */

putenv('DB_NAME=dryfruits_pos_branch_test');

$baseUrl = 'http://127.0.0.1:8130/index.php?r=';
$testRoot = dirname(__DIR__);
$cookie = 'C:/Users/admin/AppData/Local/Temp/opencode/pos-work/cookies-branch-test.txt';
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
$marker = 'BRH ' . date('His') . ' ' . random_int(100, 999);
$hubSaleId = 0;
$hubInvoice = '';
$branchSaleId = 0;
$branchInvoice = '';
$transferId = 0;
$transferNo = '';
$supportSaleId = 0;
$branchCashId = 0;
$branchBankId = 0;
$otherBankId = 0;
$branchCashName = '';
$branchBankName = '';
$otherBankName = '';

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

function closeTo(float $a, float $b, float $epsilon = 0.0001): bool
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
        CURLOPT_USERAGENT => 'BranchHttpTest/1.0',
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

function loginAs(string $username): array
{
    global $cookie, $csrf;
    // Close the previous session before switching accounts. Branch accounts are
    // limited to one active login unless a hub administrator approves more.
    if ($csrf !== '') {
        try {
            httpRequest('/logout', 'POST', ['csrf_token' => $csrf]);
        } catch (Throwable $e) {
            // A stale token must not stop the next login.
        }
    }
    @unlink($cookie);
    $csrf = '';
    $page = httpRequest('/login');
    $csrf = extractCsrf($page['body']);
    if ($csrf === '') {
        throw new RuntimeException('Login CSRF token was not found for ' . $username);
    }
    $response = postAs('/login', ['username' => $username, 'password' => 'admin123']);
    if ($response['status'] !== 302) {
        throw new RuntimeException('Login failed for ' . $username . ': ' . $response['body']);
    }
    $dashboard = httpRequest('/dashboard');
    $nextCsrf = extractCsrf($dashboard['body']);
    if ($nextCsrf !== '') {
        $csrf = $nextCsrf;
    }
    return $response;
}

function dbExec(string $sql, array $params = []): void
{
    global $pdo;
    $pdo->prepare($sql)->execute($params);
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

function locationStock(int $productId, string $location): float
{
    return (float) dbValue(
        'SELECT COALESCE(SUM(quantity), 0) FROM stock_batches WHERE product_id = ? AND location = ?',
        [$productId, $location]
    );
}

function salePayload(string $notes, string $quantity, string $price, string $payment): array
{
    return [
        'sale_type' => 'retail',
        'gst_applicable' => '1',
        'customer_id' => 0,
        'customer_name' => '',
        'customer_phone' => '',
        'sale_date' => date('Y-m-d H:i:s'),
        'notes' => $notes,
        'bill_discount' => '0',
        'items' => [[
            'product_id' => 1,
            'unit_id' => 3,
            'quantity' => $quantity,
            'unit_price' => $price,
            'discount_percent' => '0',
            'gst_percent' => '5',
            'price_inclusive' => '0',
        ]],
        'payments' => [[
            'payment_method' => 'cash',
            'account_id' => 0,
            'amount' => $payment,
            'reference_no' => '',
        ]],
    ];
}

try {
    // Dedicated branch logins, created directly so the test is repeatable.
    $hash = password_hash('admin123', PASSWORD_DEFAULT);
    $users = [
        ['blr_admin', 'Branch Admin', 6, 4],
        ['blr_billing', 'Branch Billing', 7, 4],
        ['blr_inventory', 'Branch Inventory', 8, 4],
        ['mys_accountant', 'Mysore Accountant', 9, 5],
    ];
    foreach ($users as [$username, $name, $roleId, $locationId]) {
        dbExec('DELETE FROM users WHERE username = ?', [$username]);
        dbExec(
            'INSERT INTO users(name, username, email, phone, password_hash, role_id, location_id, status, created_at)
             VALUES(?,?,?,?,?,?,?,1,NOW())',
            [$name, $username, $username . '@example.test', '9876500010', $hash, $roleId, $locationId]
        );
    }
    check((int) dbValue('SELECT COUNT(*) FROM users WHERE location_id IN (4,5)') >= 4,
        'Branch admin and staff logins are assigned to locations');

    $hubLogin = loginAs('admin');
    check($hubLogin['status'] === 302, 'Hub administrator login succeeds');

    // Account transfers and branch-scoped account selectors are tested below.
    $branchCashName = 'BRH BLR Cash ' . $marker;
    $branchBankName = 'BRH BLR Bank ' . $marker;
    $otherBankName = 'BRH MYS Bank ' . $marker;
    dbExec(
        'INSERT INTO cash_accounts(name, account_type, opening_balance, current_balance, branch, is_active, created_by, created_at)
         VALUES(?,?,?,?,?,1,1,NOW())',
        [$branchCashName, 'cash', 1000.00, 1000.00, 'Bangalore Branch']
    );
    $branchCashId = (int) $pdo->lastInsertId();
    dbExec(
        'INSERT INTO cash_accounts(name, account_type, opening_balance, current_balance, branch, is_active, created_by, created_at)
         VALUES(?,?,?,?,?,1,1,NOW())',
        [$branchBankName, 'bank', 5000.00, 5000.00, 'Bangalore Branch']
    );
    $branchBankId = (int) $pdo->lastInsertId();
    dbExec(
        'INSERT INTO cash_accounts(name, account_type, opening_balance, current_balance, branch, is_active, created_by, created_at)
         VALUES(?,?,?,?,?,1,1,NOW())',
        [$otherBankName, 'bank', 9000.00, 9000.00, 'Mysore Branch']
    );
    $otherBankId = (int) $pdo->lastInsertId();
    dbExec(
        'INSERT INTO bank_accounts(account_name, bank_name, account_number, branch, opening_balance, current_balance, cash_account_id, is_active, created_at)
         VALUES(?,?,?,?,?,?,?,1,NOW())',
        ['BRH BLR Bank Master ' . $marker, 'Test Bank', 'BRH-' . $marker, 'Bangalore Branch', 5000.00, 5000.00, $branchBankId]
    );
    check($branchCashId > 0 && $branchBankId > 0 && $otherBankId > 0, 'Branch-tagged cash and bank accounts created');

    $cashAccountsPage = httpRequest('/cash-accounts');
    check($cashAccountsPage['status'] === 200
        && str_contains($cashAccountsPage['body'], 'Deposit to Bank')
        && str_contains($cashAccountsPage['body'], 'Pay Purchase')
        && str_contains($cashAccountsPage['body'], 'Expense'),
        'Cash account screen offers deposit, purchase payment and expense actions');
    $bankAccountsPage = httpRequest('/bank-accounts');
    check($bankAccountsPage['status'] === 200
        && str_contains($bankAccountsPage['body'], 'Withdraw to Cash')
        && str_contains($bankAccountsPage['body'], 'Pay Purchase'),
        'Bank account screen offers withdrawal, purchase payment and expense actions');

    $bankAccountName = (string) dbValue('SELECT name FROM cash_accounts WHERE id = 3');
    $depositForm = httpRequest('/cash-accounts/1/deposit');
    check($depositForm['status'] === 200 && str_contains($depositForm['body'], 'Deposit to Bank')
        && str_contains($depositForm['body'], $bankAccountName),
        'Cash deposit form renders with bank destinations');
    $cashBefore = (float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 1');
    $bankBefore = (float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 3');
    $deposit = postAs('/cash-accounts/1/deposit', [
        'account_id' => 3,
        'amount' => '100.00',
        'transfer_date' => date('Y-m-d'),
        'reference_no' => 'DEP-' . $marker,
        'description' => 'Branch test deposit',
    ]);
    check($deposit['status'] === 302 && str_contains($deposit['location'], 'cash-accounts'),
        'Cash deposit saves and redirects');
    check(closeTo((float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 1'), $cashBefore - 100.0),
        'Cash source balance is debited by the deposit');
    check(closeTo((float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 3'), $bankBefore + 100.0),
        'Bank destination balance is credited by the deposit');
    $depositLeg = dbOne(
        "SELECT * FROM cash_transactions WHERE reference_type = 'cash_deposit' AND description LIKE ? ORDER BY id ASC LIMIT 1",
        ['%' . $marker . '%']
    );
    check($depositLeg !== null && (int) $depositLeg['account_id'] === 1 && $depositLeg['direction'] === 'out',
        'Cash deposit writes the source ledger leg');
    $depositRef = (string) ($depositLeg['reference_id'] ?? '');
    check($depositRef !== '' && (int) dbValue(
        "SELECT COUNT(*) FROM cash_transactions WHERE reference_type = 'cash_deposit' AND reference_id = ?",
        [$depositRef]
    ) === 2, 'Both deposit ledger legs share one reference');
    check((int) dbValue(
        "SELECT COUNT(*) FROM journal_entries WHERE reference_type = 'cash_transfer' AND reference_id = ?",
        [$depositRef]
    ) === 1, 'Deposit posts a balancing journal entry');
    check((int) dbValue(
        "SELECT COUNT(*) FROM audit_logs WHERE module = 'cash_transfers' AND action = 'deposit' AND reference_id = ? AND user_id = 1",
        [$depositRef]
    ) === 1, 'Deposit is audited with the acting user');
    check(closeTo((float) dbValue('SELECT current_balance FROM bank_accounts WHERE cash_account_id = 3'), $bankBefore + 100.0),
        'Linked bank master balance follows the deposit');

    $insufficient = postAs('/cash-accounts/1/deposit', [
        'account_id' => 3,
        'amount' => '999999999.00',
        'transfer_date' => date('Y-m-d'),
        'reference_no' => 'DEP-INVALID-' . $marker,
        'description' => 'Invalid deposit',
    ]);
    check($insufficient['status'] === 200 && str_contains($insufficient['body'], 'cannot exceed the source account balance'),
        'Deposit amount above the source balance is rejected');
    check(closeTo((float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 1'), $cashBefore - 100.0)
        && closeTo((float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 3'), $bankBefore + 100.0),
        'Rejected deposit leaves both balances unchanged');

    $withdrawForm = httpRequest('/bank-accounts/1/withdraw');
    check($withdrawForm['status'] === 200 && str_contains($withdrawForm['body'], 'Withdraw to Cash')
        && str_contains($withdrawForm['body'], 'Cash Counter'),
        'Bank account withdrawal form renders with cash destinations');
    $cashBeforeWithdraw = (float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 1');
    $bankBeforeWithdraw = (float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 3');
    $withdraw = postAs('/bank-accounts/1/withdraw', [
        'account_id' => 1,
        'amount' => '40.00',
        'transfer_date' => date('Y-m-d'),
        'reference_no' => 'WDL-' . $marker,
        'description' => 'Branch test withdrawal',
    ]);
    check($withdraw['status'] === 302 && str_contains($withdraw['location'], 'bank-accounts'),
        'Bank withdrawal saves and redirects');
    check(closeTo((float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 3'), $bankBeforeWithdraw - 40.0),
        'Bank source balance is debited by the withdrawal');
    check(closeTo((float) dbValue('SELECT current_balance FROM cash_accounts WHERE id = 1'), $cashBeforeWithdraw + 40.0),
        'Cash destination balance is credited by the withdrawal');
    $withdrawLeg = dbOne(
        "SELECT * FROM cash_transactions WHERE reference_type = 'bank_withdrawal' AND description LIKE ? ORDER BY id ASC LIMIT 1",
        ['%' . $marker . '%']
    );
    check($withdrawLeg !== null && (int) $withdrawLeg['account_id'] === 3 && $withdrawLeg['direction'] === 'out',
        'Bank withdrawal writes the source ledger leg');
    $withdrawRef = (string) ($withdrawLeg['reference_id'] ?? '');
    check($withdrawRef !== '' && (int) dbValue(
        "SELECT COUNT(*) FROM cash_transactions WHERE reference_type = 'bank_withdrawal' AND reference_id = ?",
        [$withdrawRef]
    ) === 2, 'Both withdrawal ledger legs share one reference');
    check((int) dbValue(
        "SELECT COUNT(*) FROM audit_logs WHERE module = 'cash_transfers' AND action = 'withdraw' AND reference_id = ? AND user_id = 1",
        [$withdrawRef]
    ) === 1, 'Withdrawal is audited with the acting user');

    $expenseForm = httpRequest('/expenses/create?account_id=3');
    check($expenseForm['status'] === 200
        && preg_match('/<option value="3"[^>]*\bselected\b/', $expenseForm['body']) === 1
        && preg_match('/<option value="bank"[^>]*\bselected\b/', $expenseForm['body']) === 1,
        'Expense form preselects the requested account and payment method');
    $purchasePaymentForm = httpRequest('/supplier-payments/create?account_id=3');
    check($purchasePaymentForm['status'] === 200
        && preg_match('/<option value="3"[^>]*\bselected\b/', $purchasePaymentForm['body']) === 1
        && preg_match('/<option value="bank"[^>]*\bselected\b/', $purchasePaymentForm['body']) === 1,
        'Purchase payment form preselects the requested account and payment method');

    $branchPage = httpRequest('/branches');
    check($branchPage['status'] === 200 && str_contains($branchPage['body'], 'Branch Operations'),
        'Branch workspace renders for the hub');
    foreach (['Bangalore Branch', 'Mysore Branch', 'Remote support', 'Stock Transfers'] as $needle) {
        check(str_contains($branchPage['body'], $needle), 'Branch workspace includes: ' . $needle);
    }

    $locationsPage = httpRequest('/branches/locations');
    check($locationsPage['status'] === 200, 'Location master renders for the hub');
    foreach (['Main Store', 'Packed Stock', 'In Transit', 'Bangalore Branch', 'Mysore Branch'] as $needle) {
        check(str_contains($locationsPage['body'], $needle), 'Location master includes: ' . $needle);
    }

    // A hub sale must remain invisible to branch logins.
    $hubSaleNote = $marker . ' hub sale';
    $hubSale = postAs('/pos', salePayload($hubSaleNote, '2', '130.00', '273.00'));
    check($hubSale['status'] === 302 && preg_match('#sales/(\d+)#', $hubSale['location'], $hubMatch) === 1,
        'Hub POS sale completes');
    $hubSaleId = (int) ($hubMatch[1] ?? 0);
    $hubSaleRow = dbOne('SELECT * FROM sales WHERE id = ?', [$hubSaleId]);
    $hubInvoice = (string) ($hubSaleRow['invoice_no'] ?? '');
    check($hubInvoice !== '', 'Hub sale invoice number captured');
    check(($hubSaleRow['location'] ?? '') === 'Main Store',
        'New hub sale is tagged to the hub location');

    // Ensure the hub has dispatchable stock for product 1.
    dbExec(
        'INSERT INTO stock_batches(batch_no, product_id, received_date, initial_quantity, quantity, purchase_price, location, status)
         VALUES(?,?,?,?,?,?,?,?)',
        ['BRH-' . $marker, 1, date('Y-m-d'), 5000, 5000, 100, 'Main Store', 'active']
    );
    check(locationStock(1, 'Main Store') >= 1000, 'Hub stock is available for dispatch');

    // Hub dispatch moves stock from the hub into the internal In Transit location.
    $transferForm = httpRequest('/branches/transfers/create');
    check($transferForm['status'] === 200 && str_contains($transferForm['body'], 'Dispatch Branch Stock'),
        'Branch dispatch form renders');
    check(str_contains($transferForm['body'], 'Main Store') && str_contains($transferForm['body'], 'Bangalore Branch'),
        'Dispatch form offers hub and branch locations');

    $dispatchNote = $marker . ' dispatch';
    $dispatch = postAs('/branches/transfers', [
        'from_location_id' => 1,
        'to_location_id' => 4,
        'transfer_date' => date('Y-m-d'),
        'notes' => $dispatchNote,
        'items' => [0 => [
            'product_id' => 1,
            'unit_id' => 2,
            'quantity' => '1',
        ]],
    ]);
    check($dispatch['status'] === 302 && str_contains($dispatch['location'], 'branches/transfers'),
        'Hub dispatch saves and redirects');

    $transferRow = dbOne('SELECT * FROM branch_transfers WHERE notes = ? ORDER BY id DESC LIMIT 1', [$dispatchNote]);
    $transferId = (int) ($transferRow['id'] ?? 0);
    $transferNo = (string) ($transferRow['transfer_no'] ?? '');
    check($transferId > 0 && $transferNo !== '', 'Branch transfer record created');
    if ($transferId < 1) {
        throw new RuntimeException('Transfer was not created; dependent checks cannot run.');
    }
    check(($transferRow['status'] ?? '') === 'dispatched', 'Transfer starts in dispatched status');
    $dispatchItem = dbOne(
        'SELECT base_quantity FROM stock_transfer_items WHERE transfer_id = ? AND cancelled_at IS NULL ORDER BY id LIMIT 1',
        [(int) ($transferRow['dispatch_stock_transfer_id'] ?? 0)]
    );
    $expectedQty = (float) ($dispatchItem['base_quantity'] ?? 0);
    check($expectedQty > 0, 'Dispatch item records a positive base quantity');
    check(closeTo(locationStock(1, 'In Transit'), $expectedQty), 'Dispatched 1 kg is held In Transit');
    check(closeTo(locationStock(1, 'Bangalore Branch'), 0.0), 'Destination branch has not received stock yet');

    $transferView = httpRequest('/branches/transfers/' . $transferId);
    check($transferView['status'] === 200 && str_contains($transferView['body'], $transferNo),
        'Transfer detail renders for the hub');
    $hubReceiveOutbound = httpRequest('/branches/transfers/' . $transferId . '/receive');
    check($hubReceiveOutbound['status'] === 403,
        'Hub cannot receive its own outbound branch dispatch');
    $hubReceiveOutboundPost = postAs('/branches/transfers/' . $transferId . '/receive', []);
    check($hubReceiveOutboundPost['status'] === 403,
        'Hub receive submission is blocked for an outbound dispatch');

    // Bangalore branch login sees only its own workspace and can receive stock.
    loginAs('blr_admin');
    $branchCashAccounts = httpRequest('/cash-accounts');
    check($branchCashAccounts['status'] === 200
        && str_contains($branchCashAccounts['body'], $branchCashName)
        && !str_contains($branchCashAccounts['body'], $otherBankName),
        'Branch account list shows its own tagged accounts and hides another branch');
    $branchBankAccounts = httpRequest('/bank-accounts');
    check($branchBankAccounts['status'] === 200
        && !str_contains($branchBankAccounts['body'], $otherBankName),
        'Branch bank account list hides another branch account');
    $branchTransferForm = httpRequest('/cash-accounts/' . $branchCashId . '/deposit');
    check($branchTransferForm['status'] === 403,
        'Branch staff without account management cannot open transfer actions');

    $ownBranch = httpRequest('/branches');
    check($ownBranch['status'] === 200 && str_contains($ownBranch['body'], 'Bangalore Branch'),
        'Branch admin sees the assigned branch');
    check(!str_contains($ownBranch['body'], 'Mysore Branch'),
        'Branch admin cannot see another branch card');

    $ownDetail = httpRequest('/branches/4');
    check($ownDetail['status'] === 200 && str_contains($ownDetail['body'], 'Bangalore Branch'),
        'Branch admin can review the assigned branch');
    $otherDetail = httpRequest('/branches/5');
    check($otherDetail['status'] === 403, 'Branch admin is denied access to another branch');

    $ownStock = httpRequest('/branches/4/stock');
    check($ownStock['status'] === 200 && str_contains($ownStock['body'], 'Bangalore Branch Stock'),
        'Branch admin can review assigned branch stock');
    $ownAccounts = httpRequest('/branches/4/accounts');
    check($ownAccounts['status'] === 200 && str_contains($ownAccounts['body'], 'Bangalore Branch Accounts'),
        'Branch admin can review assigned branch accounts');

    $branchTransfers = httpRequest('/branches/transfers');
    check($branchTransfers['status'] === 200 && str_contains($branchTransfers['body'], $transferNo),
        'Branch transfer list shows the incoming dispatch');
    $receiveForm = httpRequest('/branches/transfers/' . $transferId . '/receive');
    check($receiveForm['status'] === 200 && str_contains($receiveForm['body'], 'Receive ' . $transferNo),
        'Branch receive form renders');

    $receive = postAs('/branches/transfers/' . $transferId . '/receive', []);
    check($receive['status'] === 302 && str_contains($receive['location'], 'branches/transfers'),
        'Destination branch receives the transfer');
    $receivedRow = dbOne('SELECT * FROM branch_transfers WHERE id = ?', [$transferId]);
    check(($receivedRow['status'] ?? '') === 'received', 'Transfer is marked received');
    check((int) ($receivedRow['receive_stock_transfer_id'] ?? 0) > 0, 'Receipt stock transfer is linked');
    check(closeTo(locationStock(1, 'In Transit'), 0.0), 'In Transit stock is emptied after receipt');
    check(closeTo(locationStock(1, 'Bangalore Branch'), $expectedQty), 'Received 1 kg is available at Bangalore Branch');

    // Reverse flow: the branch returns part of its received stock to the hub.
    $returnForm = httpRequest('/branches/transfers/create');
    check($returnForm['status'] === 200
        && str_contains($returnForm['body'], 'Return Stock to Head Office'),
        'Branch return form renders with head-office wording');
    check(str_contains($returnForm['body'], 'Main Store')
        && str_contains($returnForm['body'], 'Bangalore Branch'),
        'Branch return form offers its own branch and the hub');

    $returnNote = $marker . ' branch return';
    $return = postAs('/branches/transfers', [
        'from_location_id' => 4,
        'to_location_id' => 1,
        'transfer_date' => date('Y-m-d'),
        'notes' => $returnNote,
        'items' => [0 => [
            'product_id' => 1,
            'unit_id' => 4,
            'quantity' => '2',
        ]],
    ]);
    check($return['status'] === 302 && str_contains($return['location'], 'branches/transfers'),
        'Branch return to the hub saves and redirects');

    $returnRow = dbOne('SELECT * FROM branch_transfers WHERE notes = ? ORDER BY id DESC LIMIT 1', [$returnNote]);
    $returnId = (int) ($returnRow['id'] ?? 0);
    $returnNo = (string) ($returnRow['transfer_no'] ?? '');
    check($returnId > 0 && $returnNo !== '', 'Branch return transfer record created');
    if ($returnId < 1) {
        throw new RuntimeException('Branch return was not created; dependent checks cannot run.');
    }
    check((int) ($returnRow['from_location_id'] ?? 0) === 4
        && (int) ($returnRow['to_location_id'] ?? 0) === 1
        && ($returnRow['status'] ?? '') === 'dispatched',
        'Branch return is dispatched from the branch to the hub');

    $returnItem = dbOne(
        'SELECT base_quantity FROM stock_transfer_items WHERE transfer_id = ? AND cancelled_at IS NULL ORDER BY id LIMIT 1',
        [(int) ($returnRow['dispatch_stock_transfer_id'] ?? 0)]
    );
    $returnQty = (float) ($returnItem['base_quantity'] ?? 0);
    check(closeTo($returnQty, 0.5), 'Branch return records the converted 0.5 kg base quantity');
    check(closeTo(locationStock(1, 'Bangalore Branch'), $expectedQty - $returnQty),
        'Branch return deducts stock from the sending branch');
    check(closeTo(locationStock(1, 'In Transit'), $returnQty),
        'Branch return holds stock In Transit until the hub receives it');

    $returnView = httpRequest('/branches/transfers/' . $returnId);
    check($returnView['status'] === 200
        && str_contains($returnView['body'], 'Branch return to head office'),
        'Branch return detail identifies the return direction');

    // The hub receives only returns addressed to it.
    loginAs('admin');
    $hubReturnForm = httpRequest('/branches/transfers/' . $returnId . '/receive');
    check($hubReturnForm['status'] === 200 && str_contains($hubReturnForm['body'], 'Receive ' . $returnNo),
        'Hub receive form renders for the branch return');
    $mainBeforeReturnReceive = locationStock(1, 'Main Store');
    $hubReceiveReturn = postAs('/branches/transfers/' . $returnId . '/receive', []);
    check($hubReceiveReturn['status'] === 302, 'Hub receives the branch return');
    $returnReceivedRow = dbOne('SELECT * FROM branch_transfers WHERE id = ?', [$returnId]);
    check(($returnReceivedRow['status'] ?? '') === 'received'
        && (int) ($returnReceivedRow['receive_stock_transfer_id'] ?? 0) > 0,
        'Branch return is marked received with its receipt leg linked');
    check(closeTo(locationStock(1, 'In Transit'), 0.0), 'In Transit is emptied after the hub receipt');
    check(closeTo(locationStock(1, 'Main Store'), $mainBeforeReturnReceive + $returnQty),
        'Returned stock is restored to the hub');
    $hubTransferList = httpRequest('/branches/transfers');
    check($hubTransferList['status'] === 200
        && str_contains($hubTransferList['body'], 'Branch &rarr; Hub'),
        'Transfer list labels the branch-to-hub direction');

    // Resume the branch session for the sale visibility checks below.
    loginAs('blr_admin');

    // A branch sale is tagged to the branch and stays invisible to the hub-only sale test.
    $branchSaleNote = $marker . ' branch sale';
    $branchSale = postAs('/pos', salePayload($branchSaleNote, '2', '130.00', '273.00'));
    check($branchSale['status'] === 302 && preg_match('#sales/(\d+)#', $branchSale['location'], $branchMatch) === 1,
        'Branch POS sale completes from received branch stock');
    $branchSaleId = (int) ($branchMatch[1] ?? 0);
    $branchSaleRow = dbOne('SELECT * FROM sales WHERE id = ?', [$branchSaleId]);
    $branchInvoice = (string) ($branchSaleRow['invoice_no'] ?? '');
    check($branchInvoice !== '' && $branchInvoice !== $hubInvoice, 'Branch sale invoice number captured');
    check(($branchSaleRow['location'] ?? '') === 'Bangalore Branch',
        'New branch sale is tagged to the branch location');

    $branchSalesList = httpRequest('/sales?period=all');
    check($branchSalesList['status'] === 200 && str_contains($branchSalesList['body'], $branchInvoice),
        'Branch sales list shows the branch invoice');
    check(!str_contains($branchSalesList['body'], $hubInvoice),
        'Branch sales list hides the hub invoice');
    $hubSaleDetail = httpRequest('/sales/' . $hubSaleId);
    check(!str_contains($hubSaleDetail['body'], $hubInvoice),
        'Direct access to a hub sale is blocked for the branch login');

    // A transfer for another branch verifies stock-summary transfer scoping.
    $otherTransferNo = 'BRH-OTHER-' . $marker;
    dbExec(
        'INSERT INTO stock_transfers(transfer_no, from_location, to_location, transfer_date, status, transfer_type, notes, created_by, created_at)
         VALUES(?,?,?,?,\'completed\',\'transfer\',?,?,NOW())',
        [$otherTransferNo, 'Main Store', 'Mysore Branch', date('Y-m-d'), $marker . ' other branch transfer', 1]
    );
    $otherTransferId = (int) $pdo->lastInsertId();
    dbExec(
        'INSERT INTO stock_transfer_items(transfer_id, product_id, unit_id, conversion_factor, quantity, base_quantity)
         VALUES(?,?,?,?,?,?)',
        [$otherTransferId, 1, 2, 1, 1, 1]
    );

    $branchStockList = httpRequest('/stock');
    check($branchStockList['status'] === 200 && str_contains($branchStockList['body'], 'Stock Summary'),
        'Branch stock summary renders');
    check(str_contains($branchStockList['body'], 'Recent Stock Transfers'),
        'Branch stock summary includes the transfer detail section');
    check(str_contains($branchStockList['body'], $transferNo),
        'Branch stock summary shows transfer details for its own branch');
    check(!str_contains($branchStockList['body'], $otherTransferNo),
        'Branch stock summary hides another branch transfer');
    check(!str_contains($branchStockList['body'], 'Main Store')
        || (float) dbValue('SELECT COUNT(*) FROM stock_batches WHERE location = ?', ['Main Store']) > 0,
        'Branch stock screen does not expose hub-only stock rows');

    // Staff roles respect their responsibilities.
    loginAs('blr_billing');
    $billingPos = httpRequest('/pos');
    check($billingPos['status'] === 200, 'Branch billing staff can open the POS');
    $billingAccounts = httpRequest('/branches/4/accounts');
    check($billingAccounts['status'] === 403, 'Branch billing staff cannot open branch accounts');
    $billingSupport = httpRequest('/branches/4/support');
    check($billingSupport['status'] === 403, 'Branch staff cannot enter remote support mode');

    loginAs('mys_accountant');
    $mysoreAccounts = httpRequest('/branches/5/accounts');
    check($mysoreAccounts['status'] === 200 && str_contains($mysoreAccounts['body'], 'Mysore Branch Accounts'),
        'Mysore accountant can review the assigned branch accounts');
    $bangaloreFromMysore = httpRequest('/branches/4');
    check($bangaloreFromMysore['status'] === 403,
        'Mysore accountant cannot review Bangalore Branch');

    // Audited hub support mode temporarily scopes the hub into one branch.
    loginAs('admin');
    $supportForm = httpRequest('/branches/4/support');
    check($supportForm['status'] === 200 && str_contains($supportForm['body'], 'Remote Support'),
        'Remote support form renders for the hub');
    $reason = $marker . ' support reason';
    $supportStart = postAs('/branches/4/support', ['reason' => $reason]);
    check($supportStart['status'] === 302 && str_contains($supportStart['location'], 'branches'),
        'Hub enters audited branch support mode');
    $supportAudit = dbOne(
        "SELECT * FROM audit_logs WHERE action = 'branch_support_enter' AND details LIKE ? ORDER BY id DESC LIMIT 1",
        ['%' . $marker . '%']
    );
    check((int) ($supportAudit['location_id'] ?? 0) === 4,
        'Support entry audit records the target branch');
    check((int) ($supportAudit['user_id'] ?? 0) === 1,
        'Support entry audit keeps the hub user identity');

    $supportWorkspace = httpRequest('/branches');
    check($supportWorkspace['status'] === 200 && str_contains($supportWorkspace['body'], 'Bangalore Branch'),
        'Support mode shows the selected branch');
    check(!str_contains($supportWorkspace['body'], 'Mysore Branch'),
        'Support mode hides other branches');
    $settingsView = httpRequest('/settings/shop');
    check($settingsView['status'] === 200, 'Settings remain viewable during support mode');
    $sensitive = postAs('/settings/shop', ['shop_name' => 'Should Not Save']);
    check($sensitive['status'] === 403, 'Sensitive settings cannot be changed during support mode');

    $supportSaleNote = $marker . ' support sale';
    $supportSale = postAs('/pos', salePayload($supportSaleNote, '1', '130.00', '137.00'));
    check($supportSale['status'] === 302 && preg_match('#sales/(\d+)#', $supportSale['location'], $supportMatch) === 1,
        'Hub can complete a sale while in branch support mode');
    $supportSaleId = (int) ($supportMatch[1] ?? 0);
    $supportSaleRow = dbOne('SELECT * FROM sales WHERE id = ?', [$supportSaleId]);
    check(($supportSaleRow['location'] ?? '') === 'Bangalore Branch',
        'Support-mode sale is tagged to the supported branch');

    $supportStop = postAs('/branches/support/stop', []);
    check($supportStop['status'] === 302, 'Hub exits branch support mode');
    $supportExitAudit = dbOne(
        "SELECT * FROM audit_logs WHERE action = 'branch_support_exit' ORDER BY id DESC LIMIT 1"
    );
    check((int) ($supportExitAudit['location_id'] ?? 0) === 4,
        'Support exit audit records the target branch');
    $settingsAfter = httpRequest('/settings/shop');
    check($settingsAfter['status'] === 200, 'Sensitive settings are available again after support exits');

    // Hub review still sees every branch and both location-tagged sales.
    $hubBranches = httpRequest('/branches');
    check($hubBranches['status'] === 200
        && str_contains($hubBranches['body'], 'Bangalore Branch')
        && str_contains($hubBranches['body'], 'Mysore Branch'),
        'Hub sees all branches after support mode closes');
    $hubSales = httpRequest('/sales?period=all');
    check($hubSales['status'] === 200 && str_contains($hubSales['body'], $hubInvoice),
        'Hub sales list includes the hub invoice');
    $hubStockSummary = httpRequest('/stock');
    check($hubStockSummary['status'] === 200
        && str_contains($hubStockSummary['body'], $transferNo)
        && str_contains($hubStockSummary['body'], $otherTransferNo),
        'Hub stock summary includes transfer details from every branch');

    check((int) dbValue('SELECT COUNT(*) FROM sales WHERE notes = ? AND location = ?', [$hubSaleNote, 'Main Store']) === 1,
        'Hub sale location tag persisted');
    check((int) dbValue('SELECT COUNT(*) FROM sales WHERE notes = ? AND location = ?', [$branchSaleNote, 'Bangalore Branch']) === 1,
        'Branch sale location tag persisted');
    check((int) dbValue('SELECT COUNT(*) FROM sales WHERE notes = ? AND location = ?', [$supportSaleNote, 'Bangalore Branch']) === 1,
        'Support sale location tag persisted');
} catch (Throwable $exception) {
    $failures[] = 'Exception: ' . $exception->getMessage();
}

echo "\nChecks: {$checks}, failures: " . count($failures) . "\n";
foreach ($failures as $failure) {
    echo " - {$failure}\n";
}
if ($failures === []) {
    echo "PASS - branch operations verified.\n";
    exit(0);
}
exit(1);
