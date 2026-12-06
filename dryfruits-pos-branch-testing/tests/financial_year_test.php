<?php
declare(strict_types=1);

/**
 * Financial-year rollover test.
 *
 * Uses a dedicated database and never touches shop data:
 *   DB_NAME=dryfruits_pos_fy_test (default)
 */
putenv('DB_NAME=dryfruits_pos_fy_test');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

use App\Services\FinancialYearService;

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
$admin->exec((string) file_get_contents($root . '/database/migrations/phase15_financial_year.sql'));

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

function scalar(PDO $pdo, string $sql, array $params = []): string
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (string) $stmt->fetchColumn();
}

try {
    $pdo->prepare(
        'INSERT INTO users(id, name, username, email, password_hash, role_id, status)
         VALUES(1, ?, ?, ?, ?, 1, 1)'
    )->execute([
        'Financial Admin',
        'fyadmin',
        'fyadmin@example.test',
        password_hash('admin123', PASSWORD_DEFAULT),
    ]);

    $march = FinancialYearService::boundaries('2026-03-31');
    $april = FinancialYearService::boundaries('2026-04-01');
    check($march['start_date'] === '2025-04-01' && $march['end_date'] === '2026-03-31', '31 March belongs to the April-March FY that ends that day');
    check($april['start_date'] === '2026-04-01' && $april['end_date'] === '2027-03-31', '1 April starts the next FY');
    check($april['label'] === '2026-27', 'Financial-year label uses the short Tally style');

    $service = new FinancialYearService();
    $current = $service->current($pdo);
    $expectedYear = (int) date('Y') - ((int) date('m') < 4 ? 1 : 0);
    check($current['start_date'] === $expectedYear . '-04-01', 'Baseline FY starts on 1 April');
    check($current['end_date'] === ($expectedYear + 1) . '-03-31', 'Baseline FY ends on 31 March');

    $pdo->prepare(
        'INSERT INTO customers(id, name, opening_balance, balance, status) VALUES(10, ?, 100.00, 250.00, 1)'
    )->execute(['Carry Customer']);
    $pdo->prepare(
        'INSERT INTO suppliers(id, name, opening_balance, balance, status) VALUES(20, ?, 50.00, 300.00, 1)'
    )->execute(['Carry Supplier']);
    $pdo->prepare(
        'INSERT INTO cash_accounts(id, name, account_type, opening_balance, current_balance, is_active) VALUES(30, ?, "cash", 1000.00, 1500.00, 1)'
    )->execute(['Carry Cash']);
    $pdo->prepare(
        'INSERT INTO bank_accounts(id, account_name, bank_name, account_number, opening_balance, current_balance, is_active) VALUES(40, ?, ?, ?, 2000.00, 2200.00, 1)'
    )->execute(['Carry Bank', 'Test Bank', 'FYBANK001']);
    $pdo->prepare(
        'INSERT INTO chart_of_accounts(id, code, name, account_type, opening_balance, current_balance, is_active) VALUES(50, ?, ?, "asset", 500.00, 700.00, 1)'
    )->execute(['FY-CARRY', 'Carry Ledger']);

    $preview = $service->preview($pdo, $current);
    check(count($preview['rows']) === 5, 'Preview covers customers, suppliers, cash, bank and ledger accounts');
    check((float) ($preview['rows'][1]['total'] ?? 0) === 300.0, 'Supplier preview uses the outstanding balance');

    $target = FinancialYearService::nextBoundaries($current);
    $result = $service->rollover($pdo, 1, $target);
    check($result['ok'] && !$result['already'], 'First rollover opens the next FY');
    check((string) $result['year']['start_date'] === $target['start_date'], 'New FY starts on 1 April');
    check((string) $result['year']['end_date'] === $target['end_date'], 'New FY ends on 31 March');
    check($service->current($pdo)['label'] === $target['label'], 'New FY becomes active');

    check(scalar($pdo, 'SELECT opening_balance FROM customers WHERE id = 10') === '250.00', 'Customer closing balance becomes the new opening balance');
    check(scalar($pdo, 'SELECT balance FROM customers WHERE id = 10') === '250.00', 'Customer outstanding balance is not changed by rollover');
    check(scalar($pdo, 'SELECT opening_balance FROM suppliers WHERE id = 20') === '300.00', 'Supplier closing balance becomes the new opening balance');
    check(scalar($pdo, 'SELECT balance FROM suppliers WHERE id = 20') === '300.00', 'Supplier outstanding balance is not changed by rollover');
    check(scalar($pdo, 'SELECT opening_balance FROM cash_accounts WHERE id = 30') === '1500.00', 'Cash account opening balance is carried');
    check(scalar($pdo, 'SELECT opening_balance FROM bank_accounts WHERE id = 40') === '2200.00', 'Bank account opening balance is carried');
    check(scalar($pdo, 'SELECT opening_balance FROM chart_of_accounts WHERE id = 50') === '700.00', 'Chart-of-account opening balance is carried');

    $newId = (int) $result['year']['id'];
    check(scalar($pdo, 'SELECT opening_balance FROM financial_year_balances WHERE financial_year_id = ? AND entity_type = "supplier" AND entity_id = 20', [$newId]) === '300.00', 'New FY stores supplier opening balance snapshot');
    check(scalar($pdo, 'SELECT COUNT(*) FROM financial_year_balances WHERE financial_year_id = ? AND carried_from_id IS NULL', [$newId]) === '0', 'Every carried balance links to the previous FY snapshot');
    $entityTables = [
        'customer' => 'customers',
        'supplier' => 'suppliers',
        'cash_account' => 'cash_accounts',
        'bank_account' => 'bank_accounts',
        'chart_of_account' => 'chart_of_accounts',
    ];
    foreach ($entityTables as $type => $table) {
        $liveCount = (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
        $snapshotCount = (int) scalar(
            $pdo,
            'SELECT COUNT(*) FROM financial_year_balances WHERE financial_year_id = ? AND entity_type = ?',
            [$newId, $type]
        );
        check($snapshotCount === $liveCount, ucfirst(str_replace('_', ' ', $type)) . ' balances were carried forward');
    }
    check(scalar($pdo, 'SELECT status FROM financial_years WHERE id = ?', [(int) $current['id']]) === 'closed', 'Previous FY is closed');

    $again = $service->rollover($pdo, 1, $target);
    check($again['already'], 'Repeating the same FY change is idempotent');
    check(scalar($pdo, 'SELECT COUNT(*) FROM financial_years') === '2', 'Repeated change does not create another FY');
    check(scalar($pdo, 'SELECT COUNT(*) FROM audit_logs WHERE action = "financial_year.changed"') === '1', 'Rollover is audited exactly once');

    $ledger = App\Models\Ledger::supplierLedger($pdo, 20, '', '', $newId);
    check(isset($ledger[0]['entry_type']) && $ledger[0]['entry_type'] === 'Opening Balance', 'Supplier ledger starts with an opening-balance row');
    check((float) ($ledger[0]['credit'] ?? 0) === 300.0, 'Supplier opening balance appears as a credit');

    $customerLedger = App\Models\Ledger::customerLedger($pdo, 10, '', '', $newId);
    check((float) ($customerLedger[0]['debit'] ?? 0) === 250.0, 'Customer opening balance appears as a debit');
} catch (Throwable $exception) {
    $failures[] = 'Unexpected exception: ' . $exception->getMessage();
    echo 'FAIL: Unexpected exception: ' . $exception->getMessage() . "\n";
}

echo "\nChecks: {$checks}, failures: " . count($failures) . "\n";
foreach ($failures as $failure) {
    echo " - {$failure}\n";
}
exit($failures === [] ? 0 : 1);
