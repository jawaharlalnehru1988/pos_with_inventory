<?php
declare(strict_types=1);

/**
 * HTTP coverage for the attendance date rule: today or earlier only.
 * Run with DB_NAME=dryfruits_pos_attendance_http_test while the app is served
 * on port 8113. No external services are contacted.
 */

putenv('DB_NAME=dryfruits_pos_attendance_http_test');

$baseUrl = 'http://127.0.0.1:8113/index.php?r=';
$cookie = 'C:/Users/admin/AppData/Local/Temp/opencode/pos-work/cookies-attendance-date.txt';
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

function check(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    echo ($condition ? 'ok: ' : 'FAIL: ') . $message . "\n";
    if (!$condition) {
        $failures[] = $message;
    }
}

function extractCsrf(string $body): string
{
    if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $body, $match)) {
        return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return '';
}

/** @return array{status:int,headers:string,body:string,location:string} */
function request(string $route, string $method = 'GET', array $data = [], bool $withCsrf = false): array
{
    global $baseUrl, $cookie, $csrf;
    if ($withCsrf) {
        $data['csrf_token'] = $csrf;
    }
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

/** @return array{status:int,headers:string,body:string,location:string} */
function loadForm(string $route): array
{
    global $csrf;
    $response = request($route);
    $csrf = extractCsrf($response['body']);
    return $response;
}

function attendanceCount(int $employeeId, string $date): int
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM attendance WHERE employee_id = ? AND attendance_date = ?');
    $stmt->execute([$employeeId, $date]);
    return (int) $stmt->fetchColumn();
}

function attendanceDate(int $id): string
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT attendance_date FROM attendance WHERE id = ?');
    $stmt->execute([$id]);
    return (string) $stmt->fetchColumn();
}

function attendanceId(int $employeeId, string $date): int
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT id FROM attendance WHERE employee_id = ? AND attendance_date = ? LIMIT 1');
    $stmt->execute([$employeeId, $date]);
    return (int) $stmt->fetchColumn();
}

/** @return array<string,string> */
function payload(int $employeeId, string $date): array
{
    return [
        'employee_id' => (string) $employeeId,
        'attendance_date' => $date,
        'status' => 'present',
        'check_in' => '09:00',
        'check_out' => '17:00',
        'overtime_hours' => '0.00',
        'notes' => 'Attendance date rule test',
    ];
}

try {
    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $tomorrow = date('Y-m-d', strtotime('+1 day'));

    $pdo->prepare(
        'INSERT INTO employees(employee_code, name, status, created_at)
         VALUES(?, ?, \'active\', NOW())
         ON DUPLICATE KEY UPDATE name = VALUES(name), status = \'active\''
    )->execute(['ATTDATE001', 'Attendance Date Test']);
    $stmt = $pdo->prepare('SELECT id FROM employees WHERE employee_code = ? LIMIT 1');
    $stmt->execute(['ATTDATE001']);
    $employeeId = (int) $stmt->fetchColumn();

    $login = loadForm('/login');
    check(str_contains($login['body'], 'name="csrf_token"'), 'Login page provides a CSRF token');
    check(request('/login', 'POST', ['username' => 'admin', 'password' => 'admin123'], true)['status'] === 302, 'Administrator login succeeds');

    $createForm = loadForm('/attendance/create');
    check($createForm['status'] === 200, 'Attendance create form renders');
    check(str_contains($createForm['body'], 'max="' . $today . '"'), 'Date input caps selection at today');

    $future = request('/attendance', 'POST', payload($employeeId, $tomorrow), true);
    check($future['status'] === 200, 'Future attendance is rejected');
    check(str_contains($future['body'], 'Attendance date cannot be in the future.'), 'Future date has a clear validation message');
    check(attendanceCount($employeeId, $tomorrow) === 0, 'Future date is not stored');

    $current = request('/attendance', 'POST', payload($employeeId, $today), true);
    check($current['status'] === 302, 'Today attendance is accepted');
    check(attendanceCount($employeeId, $today) === 1, 'Today attendance is stored');

    $past = request('/attendance', 'POST', payload($employeeId, $yesterday), true);
    check($past['status'] === 302, 'Previous-day attendance is accepted');
    check(attendanceCount($employeeId, $yesterday) === 1, 'Previous-day attendance is stored');

    $id = attendanceId($employeeId, $today);
    check($id > 0, 'Today attendance row is available for edit');
    $editForm = loadForm('/attendance/' . $id . '/edit');
    check($editForm['status'] === 200, 'Attendance edit form renders');

    $futureEdit = request('/attendance/' . $id . '/edit', 'POST', payload($employeeId, $tomorrow), true);
    check($futureEdit['status'] === 200, 'Editing to a future date is rejected');
    check(str_contains($futureEdit['body'], 'Attendance date cannot be in the future.'), 'Future edit has a clear validation message');
    check(attendanceDate($id) === $today, 'Rejected edit leaves the date unchanged');

    $pastEdit = request('/attendance/' . $id . '/edit', 'POST', payload($employeeId, $yesterday), true);
    check($pastEdit['status'] === 200, 'Editing an existing date to a duplicate past date is rejected');
    check(attendanceDate($id) === $today, 'Duplicate edit leaves the date unchanged');
} catch (Throwable $exception) {
    $failures[] = 'Unexpected exception: ' . $exception->getMessage();
    echo 'FAIL: Unexpected exception: ' . $exception->getMessage() . "\n";
}

@unlink($cookie);

echo "\nChecks: {$checks}, failures: " . count($failures) . "\n";
foreach ($failures as $failure) {
    echo " - {$failure}\n";
}
exit($failures === [] ? 0 : 1);
