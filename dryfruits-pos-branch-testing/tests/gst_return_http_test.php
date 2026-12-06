<?php
declare(strict_types=1);

/**
 * GST return preview and JSON download HTTP test.
 * Run while the PHP built-in server serves this copy on port 8106.
 */

$baseUrl = 'http://127.0.0.1:8106/index.php?r=';
$cookie = 'C:/Users/admin/AppData/Local/Temp/opencode/pos-work/cookies-gst-http.txt';
@unlink($cookie);

$checks = 0;
$failures = [];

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
        'location' => preg_match('/^Location:\s*(.+)$/mi', $headers, $m) ? trim($m[1]) : '',
    ];
}

try {
    $loginPage = request('/login');
    check($loginPage['status'] === 200, 'GST HTTP login page renders');
    check(preg_match('/name="csrf_token"\s+value="([^"]+)"/', $loginPage['body'], $m) === 1, 'Login page renders a CSRF token');
    $csrf = html_entity_decode($m[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $login = request('/login', 'POST', [
        'csrf_token' => $csrf,
        'username' => 'admin',
        'password' => 'admin123',
    ]);
    check($login['status'] === 302, 'Admin login succeeds for GST returns');

    $page = request('/gst-returns?period=2026-07');
    check($page['status'] === 200, 'GST returns preview page renders');
    foreach (['GST Returns', 'GSTR-1', 'GSTR-3B', 'JSON preview', 'B2B invoices', 'Download GSTR-1 JSON'] as $needle) {
        check(str_contains($page['body'], $needle), "Preview page contains: {$needle}");
    }

    $gstr1 = request('/gst-returns/download/gstr1?period=2026-07');
    check($gstr1['status'] === 200, 'GSTR-1 JSON download succeeds');
    check(str_contains($gstr1['headers'], 'Content-Type: application/json'), 'GSTR-1 download uses JSON content type');
    check(str_contains($gstr1['headers'], 'Content-Disposition: attachment; filename="GSTR1_'), 'GSTR-1 download is an attachment');
    $gstr1Json = json_decode($gstr1['body'], true);
    check(is_array($gstr1Json), 'GSTR-1 download is valid JSON');
    foreach (['version', 'gstin', 'fp', 'b2b', 'b2cl', 'b2cs', 'hsn', 'doc_issue'] as $key) {
        check(is_array($gstr1Json) && array_key_exists($key, $gstr1Json), "GSTR-1 JSON contains: {$key}");
    }

    $gstr3b = request('/gst-returns/download/gstr3b?period=2026-07');
    check($gstr3b['status'] === 200, 'GSTR-3B JSON download succeeds');
    check(str_contains($gstr3b['headers'], 'Content-Type: application/json'), 'GSTR-3B download uses JSON content type');
    check(str_contains($gstr3b['headers'], 'Content-Disposition: attachment; filename="GSTR3B_'), 'GSTR-3B download is an attachment');
    $gstr3bJson = json_decode($gstr3b['body'], true);
    check(is_array($gstr3bJson), 'GSTR-3B download is valid JSON');
    foreach (['gstin', 'ret_period', 'sup_details', 'inter_sup', 'itc_elg', 'inward_sup', 'tx_pmt'] as $key) {
        check(is_array($gstr3bJson) && array_key_exists($key, $gstr3bJson), "GSTR-3B JSON contains: {$key}");
    }
} catch (Throwable $e) {
    $failures[] = 'Unexpected exception: ' . $e->getMessage();
    echo 'FAIL: Unexpected exception: ' . $e->getMessage() . "\n";
}

echo "\nChecks: {$checks}, failures: " . count($failures) . "\n";
foreach ($failures as $failure) {
    echo " - {$failure}\n";
}
exit($failures === [] ? 0 : 1);
