<?php
declare(strict_types=1);

/**
 * Reward points, claims, pay-later sales and bill round-off integration test.
 * Run while the PHP built-in server serves this copy on port 8110 with
 * DB_NAME=dryfruits_pos_reward_test.
 */

putenv('DB_NAME=dryfruits_pos_reward_test');

$baseUrl = 'http://127.0.0.1:8110/index.php?r=';
$testRoot = dirname(__DIR__);
$cookie = 'C:/Users/admin/AppData/Local/Temp/opencode/pos-work/cookies-rewards-admin.txt';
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
$marker = 'Reward test ' . date('His');
$payLaterSaleId = 0;
$roundUpSaleId = 0;
$claimId = 0;
$rejectClaimId = 0;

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
        CURLOPT_USERAGENT => 'RewardsPayLaterHttpTest/1.0',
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

function salePayload(string $notes, string $price, string $payment, bool $payLater): array
{
    $payload = [
        'sale_type' => 'retail',
        'gst_applicable' => '1',
        'customer_id' => $payLater ? '1' : '0',
        'customer_name' => '',
        'customer_phone' => '',
        'sale_date' => date('Y-m-d H:i:s'),
        'notes' => $notes,
        'bill_discount' => '0',
        'items' => [[
            'product_id' => '1',
            'unit_id' => '3',
            'quantity' => '1',
            'unit_price' => $price,
            'discount_percent' => '0',
            'gst_percent' => '0',
            'price_inclusive' => '0',
        ]],
        'payments' => [[
            'payment_method' => 'cash',
            'account_id' => '1',
            'amount' => $payment,
            'reference_no' => '',
        ]],
    ];
    if ($payLater) {
        $payload['pay_later'] = '1';
        $payload['payments'] = [];
    }
    return $payload;
}

try {
    $loginPage = httpRequest('/login');
    $csrf = extractCsrf($loginPage['body']);
    check($csrf !== '', 'Login CSRF token loaded');
    $login = postAs('/login', ['username' => 'admin', 'password' => 'admin123']);
    check($login['status'] === 302, 'Admin login succeeds');

    $settingsPage = httpRequest('/settings/rewards');
    check($settingsPage['status'] === 200, 'Reward settings page renders');
    foreach (['reward_points_enabled', 'reward_points_rate', 'reward_point_value',
        'reward_points_expiry_days', 'reward_claim_prefix'] as $field) {
        check(str_contains($settingsPage['body'], 'name="' . $field . '"'), "Reward setting control present: {$field}");
    }
    $settingsSave = postAs('/settings/rewards', [
        'reward_points_enabled' => '1',
        'reward_points_rate' => '100',
        'reward_point_value' => '1',
        'reward_points_expiry_days' => '365',
        'reward_claim_prefix' => 'RCL',
    ]);
    check($settingsSave['status'] === 302, 'Reward settings save succeeds');
    check((string) dbValue("SELECT setting_value FROM settings WHERE setting_key = 'reward_points_rate'") === '100',
        'Reward rate persisted as 100');

    $claimsPage = httpRequest('/reward-claims');
    check($claimsPage['status'] === 200 && str_contains($claimsPage['body'], 'Reward Claims'),
        'Reward claims page renders');
    $claimForm = httpRequest('/reward-claims/create');
    check($claimForm['status'] === 200 && str_contains($claimForm['body'], 'claimCustomer'),
        'Reward claim form renders');

    $balanceBefore = (float) dbValue('SELECT balance FROM customers WHERE id = 1');
    $pointsBefore = (int) dbValue('SELECT reward_points FROM customers WHERE id = 1');
    $payLater = postAs('/pos', salePayload($marker . ' pay later', '320.49', '0', true));
    check($payLater['status'] === 302 && preg_match('#sales/(\d+)#', $payLater['location'], $m) === 1,
        'Pay-later sale saves without payment');
    $payLaterSaleId = (int) ($m[1] ?? 0);
    $sale = dbOne('SELECT * FROM sales WHERE id = ?', [$payLaterSaleId]);
    check(close((float) ($sale['total'] ?? 0), 320.0), '320.49 rounds down to 320');
    check(close((float) ($sale['round_off'] ?? 9), -0.49), 'Round-off stores -0.49 for 320.49');
    check((string) ($sale['payment_status'] ?? '') === 'unpaid', 'Pay-later sale is unpaid');
    check(close((float) ($sale['paid_amount'] ?? -1), 0.0) && close((float) ($sale['balance'] ?? -1), 320.0),
        'Pay-later sale has zero paid and full balance');
    check((int) ($sale['reward_points_earned'] ?? -1) === 3, 'Pay-later sale earned 3 points on 320');
    check(close((float) dbValue('SELECT balance FROM customers WHERE id = 1'), $balanceBefore + 320.0),
        'Pay-later sale increased the customer balance by the full total');
    check((int) dbValue('SELECT reward_points FROM customers WHERE id = 1') === $pointsBefore + 3,
        'Customer available points increased by 3');
    check((int) dbValue("SELECT COUNT(*) FROM reward_points_ledger WHERE sale_id = ? AND type = 'earn' AND points = 3", [$payLaterSaleId]) === 1,
        'Reward earning ledger entry created');

    $saleDetail = httpRequest('/sales/' . $payLaterSaleId);
    check(str_contains($saleDetail['body'], 'Reward points earned') && str_contains($saleDetail['body'], '>3<'),
        'Sale detail shows earned reward points');
    $salePrint = httpRequest('/sales/' . $payLaterSaleId . '/print');
    check(str_contains($salePrint['body'], 'Reward points earned') && str_contains($salePrint['body'], '>3<'),
        'Sale printout shows earned reward points');

    $creditList = httpRequest('/sales?status=completed&payment_status=credit');
    check($creditList['status'] === 200 && str_contains($creditList['body'], 'table-warning'),
        'Pay-later sale is highlighted in the filtered sales list');
    check(str_contains($creditList['body'], 'bg-warning text-dark')
        && str_contains($creditList['body'], 'payment_status=credit'),
        'Bell notification uses an orange badge and links to pay-later sales');

    $paidSale = postAs('/pos', salePayload($marker . ' round up', '320.50', '321', false));
    check($paidSale['status'] === 302 && preg_match('#sales/(\d+)#', $paidSale['location'], $m) === 1,
        'Paid sale saves with a matching rounded payment');
    $roundUpSaleId = (int) ($m[1] ?? 0);
    $roundUpRow = dbOne('SELECT * FROM sales WHERE id = ?', [$roundUpSaleId]);
    check(close((float) ($roundUpRow['total'] ?? 0), 321.0), '320.50 rounds up to 321');
    check(close((float) ($roundUpRow['round_off'] ?? 0), 0.50), 'Round-off stores 0.50 for 320.50');
    check((string) ($roundUpRow['payment_status'] ?? '') === 'paid', 'Paid sale stays paid after round-off');

    $claimCreate = postAs('/reward-claims', [
        'customer_id' => '1',
        'points' => '2',
        'claim_date' => date('Y-m-d'),
        'notes' => $marker . ' claim',
    ]);
    check($claimCreate['status'] === 302, 'Reward claim submission succeeds');
    $claimId = (int) dbValue("SELECT id FROM reward_claims WHERE notes LIKE ? ORDER BY id DESC LIMIT 1", ['%' . $marker . '%']);
    check($claimId > 0, 'Reward claim row created');
    $claimRow = dbOne('SELECT * FROM reward_claims WHERE id = ?', [$claimId]);
    check((string) ($claimRow['status'] ?? '') === 'pending', 'New claim is pending');
    check((int) dbValue('SELECT reward_points FROM customers WHERE id = 1') === 1,
        'Pending claim reserves 2 of the 3 available points');

    $duplicateClaim = postAs('/reward-claims', [
        'customer_id' => '1',
        'points' => '2',
        'claim_date' => date('Y-m-d'),
        'notes' => $marker . ' duplicate',
    ]);
    check($duplicateClaim['status'] === 200 && str_contains($duplicateClaim['body'], 'Only 1 point(s)'),
        'Second overlapping claim is rejected by available-points validation');
    check((int) dbValue("SELECT COUNT(*) FROM reward_claims WHERE notes LIKE ?", ['%' . $marker . '%']) === 1,
        'No duplicate claim row was stored');

    $claimList = httpRequest('/reward-claims?status=pending');
    check(str_contains($claimList['body'], 'bg-warning') && str_contains($claimList['body'], 'Pending'),
        'Pending claims are highlighted in the claim list');

    $auditBefore = (int) dbValue("SELECT COUNT(*) FROM audit_logs WHERE module = 'rewards'");
    $approve = postAs('/reward-claims/' . $claimId . '/approve', []);
    check($approve['status'] === 302, 'Manager/Admin approval succeeds');
    $claimAfter = dbOne('SELECT * FROM reward_claims WHERE id = ?', [$claimId]);
    check((string) ($claimAfter['status'] ?? '') === 'approved', 'Claim status changed to approved');
    check((int) dbValue("SELECT COUNT(*) FROM reward_points_ledger WHERE claim_id = ? AND type = 'claim' AND points = -2", [$claimId]) === 1,
        'Approval writes a negative reward ledger entry');
    check((int) dbValue('SELECT reward_points FROM customers WHERE id = 1') === 1,
        'Approved claim keeps the correct available points');
    check((int) dbValue("SELECT COUNT(*) FROM audit_logs WHERE module = 'rewards'") > $auditBefore,
        'Reward claim actions are audited');

    $rejectCreate = postAs('/reward-claims', [
        'customer_id' => '1',
        'points' => '1',
        'claim_date' => date('Y-m-d'),
        'notes' => $marker . ' reject',
    ]);
    check($rejectCreate['status'] === 302, 'Second claim for rejection succeeds');
    $rejectClaimId = (int) dbValue("SELECT id FROM reward_claims WHERE notes LIKE ? ORDER BY id DESC LIMIT 1", ['%' . $marker . '%']);
    check((int) dbValue('SELECT reward_points FROM customers WHERE id = 1') === 0,
        'Pending rejection claim temporarily reserves the last point');
    $reject = postAs('/reward-claims/' . $rejectClaimId . '/reject', ['reason' => 'Test rejection']);
    check($reject['status'] === 302, 'Claim rejection succeeds');
    check((string) dbValue('SELECT status FROM reward_claims WHERE id = ?', [$rejectClaimId]) === 'rejected',
        'Rejected claim status persisted');
    check((int) dbValue('SELECT reward_points FROM customers WHERE id = 1') === 1,
        'Rejection returns the reserved point to the customer');

    // Age the earning entry beyond the configured window. Opening the claim
    // form recalculates customer points, so expired earnings stop being usable.
    $pdo->prepare(
        "UPDATE reward_points_ledger SET created_at = DATE_SUB(NOW(), INTERVAL 400 DAY)
          WHERE sale_id = ? AND type = 'earn'"
    )->execute([$payLaterSaleId]);
    $claimScreenAfterExpiry = httpRequest('/reward-claims/create');
    check($claimScreenAfterExpiry['status'] === 200, 'Claim form reloads after points expire');
    check((int) dbValue('SELECT reward_points FROM customers WHERE id = 1') === 0,
        'Expired earning is removed from customer available points');
    $expiredClaim = postAs('/reward-claims', [
        'customer_id' => '1',
        'points' => '1',
        'claim_date' => date('Y-m-d'),
        'notes' => $marker . ' expired',
    ]);
    check($expiredClaim['status'] === 200 && str_contains($expiredClaim['body'], 'Only 0 point(s)'),
        'Expired points cannot be claimed');
    check((int) dbValue("SELECT COUNT(*) FROM reward_claims WHERE notes LIKE ?", ['%' . $marker . '%']) === 2,
        'No claim row is stored for expired points');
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
echo "PASS - reward points, claims, pay-later sales and round-off verified.\n";
