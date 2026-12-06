<?php
declare(strict_types=1);

/**
 * Login session policy test.
 *
 * Uses a dedicated database and never touches shop data:
 *   DB_NAME=dryfruits_pos_multilogin_test (default)
 */
putenv('DB_NAME=dryfruits_pos_multilogin_test');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

use App\Services\LoginSessionService;

$config = require $root . '/config/database.php';
$dsn = "mysql:host={$config['host']};port={$config['port']};charset={$config['charset']}";
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];
$dbName = (string) $config['name'];

$admin = new PDO($dsn, $config['user'], $config['pass'], $options);
$admin->exec("DROP DATABASE IF EXISTS `{$dbName}`");
$admin->exec("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$admin->exec("USE `{$dbName}`");
$admin->exec((string) file_get_contents($root . '/database/schema.sql'));
$admin->exec((string) file_get_contents($root . '/database/seeders/seed.sql'));
$admin->exec((string) file_get_contents($root . '/database/migrations/phase14_multi_login.sql'));

$pdo = new PDO(
    "mysql:host={$config['host']};port={$config['port']};dbname={$dbName};charset={$config['charset']}",
    $config['user'],
    $config['pass'],
    $options
);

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

function userRow(PDO $pdo, string $username): array
{
    $stmt = $pdo->prepare(
        'SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.username = ? LIMIT 1'
    );
    $stmt->execute([$username]);
    $row = $stmt->fetch();
    return is_array($row) ? $row : [];
}

function activeCount(PDO $pdo, int $userId): int
{
    return LoginSessionService::activeCount($pdo, $userId);
}

try {
    $pdo->prepare(
        'INSERT INTO users(name, username, email, password_hash, role_id, location_id, status)
         VALUES(?,?,?,?,1,NULL,1)'
    )->execute(['Main Owner', 'owner', 'owner@example.test', password_hash('admin123', PASSWORD_DEFAULT)]);

    $owner = userRow($pdo, 'owner');
    $branchAdmin = userRow($pdo, 'blr_admin');
    check(LoginSessionService::isMainOwner($owner), 'Hub Administrator is recognised as the main shop owner');
    check(!LoginSessionService::isMainOwner($branchAdmin), 'Branch Admin is not exempt from the login limit');

    [$ok, $token] = LoginSessionService::begin($pdo, $branchAdmin, null, 0);
    check($ok, 'First branch admin login starts a session');
    check(activeCount($pdo, (int) $branchAdmin['id']) === 1, 'Branch admin has one active session');

    [$ok, $message] = LoginSessionService::begin($pdo, $branchAdmin, str_repeat('b', 64), 0);
    check(!$ok, 'Second branch admin login is blocked by default');
    check(str_contains($message, 'already signed in'), 'Blocked login explains the approval requirement');
    check(activeCount($pdo, (int) $branchAdmin['id']) === 1, 'Blocked login does not create another session');

    $auditStmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs WHERE action = 'login_blocked' AND user_id = ?");
    $auditStmt->execute([(int) $branchAdmin['id']]);
    check((int) $auditStmt->fetchColumn() === 1, 'Blocked login is audited');

    [$ok, $reused] = LoginSessionService::begin($pdo, $branchAdmin, $token, (int) $branchAdmin['id']);
    check($ok && $reused === $token, 'The same browser can refresh its own session');

    $pdo->prepare('UPDATE user_sessions SET last_seen_at = DATE_SUB(NOW(), INTERVAL 13 HOUR) WHERE session_token = ?')
        ->execute([hash('sha256', $token)]);
    [$ok, $fresh] = LoginSessionService::begin($pdo, $branchAdmin, str_repeat('c', 64), 0);
    check($ok, 'A stale session no longer blocks a new login');
    check(activeCount($pdo, (int) $branchAdmin['id']) === 1, 'Stale session is pruned before the new login');

    $pdo->prepare('UPDATE users SET allow_multiple_logins = 1 WHERE id = ?')->execute([(int) $branchAdmin['id']]);
    $approved = userRow($pdo, 'blr_admin');
    [$ok, $second] = LoginSessionService::begin($pdo, $approved, str_repeat('d', 64), 0);
    check($ok, 'Approved branch admin can start a second login');
    check(activeCount($pdo, (int) $branchAdmin['id']) === 2, 'Approved branch admin has two active sessions');

    $_SESSION['login_session_token'] = $second;
    LoginSessionService::end($pdo);
    check(activeCount($pdo, (int) $branchAdmin['id']) === 1, 'Logout closes only that session');

    [$ok, $ownerToken1] = LoginSessionService::begin($pdo, $owner, null, 0);
    [$ok2, $ownerToken2] = LoginSessionService::begin($pdo, $owner, str_repeat('e', 64), 0);
    check($ok && $ok2, 'Main shop owner can open two sessions without approval');
    check(activeCount($pdo, (int) $owner['id']) === 2, 'Main shop owner has two active sessions');

    $counts = LoginSessionService::activeCounts($pdo);
    check(($counts[(int) $owner['id']] ?? 0) === 2, 'Active session counts are available for the user list');
} catch (Throwable $exception) {
    $failures[] = 'Unexpected exception: ' . $exception->getMessage();
    echo 'FAIL: Unexpected exception: ' . $exception->getMessage() . "\n";
}

echo "\nChecks: {$checks}, failures: " . count($failures) . "\n";
foreach ($failures as $failure) {
    echo " - {$failure}\n";
}
exit($failures === [] ? 0 : 1);
