<?php
declare(strict_types=1);

/**
 * Profit calculation integration test.
 *
 * Uses a dedicated database so the live shop data is never modified:
 *   DB_NAME=dryfruits_pos_profit_test (default)
 */
putenv('DB_NAME=dryfruits_pos_profit_test');

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

use App\Models\Accounting;
use App\Models\Dashboard;
use App\Models\Report;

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
    if ($condition) {
        echo "ok: {$message}\n";
        return;
    }
    $failures[] = $message;
    echo "FAIL: {$message}\n";
}

function closeTo(float $actual, float $expected, string $message): void
{
    check(abs($actual - $expected) < 0.01, $message . ' (expected ' . number_format($expected, 2)
        . ', got ' . number_format($actual, 2) . ')');
}

try {
    // One 100 g pack sold for Rs 125 inclusive of 5% GST. Cost is Rs 1000 per kg,
    // so the correct COGS is Rs 100 for 0.1 kg - not Rs 1000 for one pack.
    $pdo->exec("INSERT INTO products(id,name,sku,base_unit_id,purchase_price,retail_price,wholesale_price,mrp,status,created_at)
        VALUES(1,'Profit Test Almond','PROFIT-1',2,1000.00,125.00,110.00,150.00,1,NOW())");
    $pdo->exec("INSERT INTO sales(id,invoice_no,sale_date,status,subtotal,discount_amount,taxable_amount,
        cgst_amount,sgst_amount,igst_amount,round_off,total,paid_amount,balance,payment_status,gst_mode,created_at)
        VALUES(1,'PROF-1',NOW(),'completed',125.00,0.00,119.05,2.98,2.97,0.00,0.00,125.00,125.00,0.00,'paid','intra',NOW())");
    $pdo->exec("INSERT INTO sale_items(id,sale_id,product_id,unit_id,conversion_factor,product_name,sku,unit_name,
        quantity,base_quantity,unit_price,cost_price,discount_amount,taxable_value,cgst_rate,cgst_amount,
        sgst_rate,sgst_amount,igst_rate,igst_amount,total,created_at)
        VALUES(1,1,1,3,0.100000,'Profit Test Almond','PROFIT-1','100 Gram',1.0000,0.1000,125.00,1000.00,
        0.00,119.05,2.50,2.98,2.50,2.97,0.00,0.00,125.00,NOW())");
    $pdo->exec("INSERT INTO expenses(id,expense_no,expense_date,amount,gst_amount,description,status,created_at)
        VALUES(1,'EXP-1',CURDATE(),10.00,0.00,'Profit test expense','posted',NOW())");

    $stats = Dashboard::stats($pdo);
    closeTo((float) $stats['gross_profit'], 19.05, 'Dashboard gross profit uses base quantity');
    closeTo((float) $stats['total_expenses'], 10.00, 'Dashboard net profit uses posted expenses');
    closeTo((float) $stats['net_profit'], 9.05, 'Dashboard net profit is positive');

    $profitReport = Report::profit($pdo);
    closeTo((float) $profitReport['totals']['revenue'], 119.05, 'Profit report revenue is ex-GST');
    closeTo((float) $profitReport['totals']['cost'], 100.00, 'Profit report cost uses base quantity');
    closeTo((float) $profitReport['totals']['profit'], 19.05, 'Profit report profit is positive');

    $pl = Accounting::profitLoss($pdo);
    closeTo((float) $pl['sales'], 119.05, 'P&L sales are ex-GST');
    closeTo((float) $pl['cogs'], 100.00, 'P&L COGS uses base quantity');
    closeTo((float) $pl['gross'], 19.05, 'P&L gross profit is positive');
    closeTo((float) $pl['net'], 9.05, 'P&L net profit is positive');

    // Return half the pack: ex-GST return Rs 59.52, returned cost Rs 50.00.
    $pdo->exec("INSERT INTO sales_returns(id,return_no,sale_id,return_date,total,refund_amount,status,created_at)
        VALUES(1,'SRET-1',1,CURDATE(),62.50,62.50,'completed',NOW())");
    $pdo->exec("INSERT INTO sales_return_items(id,sales_return_id,sale_item_id,product_id,quantity,base_quantity,
        unit_price,tax_amount,total) VALUES(1,1,1,1,0.5000,0.0500,125.00,2.98,62.50)");

    $stats = Dashboard::stats($pdo);
    closeTo((float) $stats['gross_profit'], 9.53, 'Dashboard gross profit deducts returned margin');

    $profitReport = Report::profit($pdo);
    closeTo((float) $profitReport['totals']['revenue'], 59.53, 'Profit report revenue is net of returns');
    closeTo((float) $profitReport['totals']['cost'], 50.00, 'Profit report cost is net of returned stock');
    closeTo((float) $profitReport['totals']['profit'], 9.53, 'Profit report profit is net of returns');

    $pl = Accounting::profitLoss($pdo);
    closeTo((float) $pl['salesRet'], 59.52, 'P&L sales return is ex-GST');
    closeTo((float) $pl['cogs'], 50.00, 'P&L COGS is net of returned stock');
    closeTo((float) $pl['gross'], 9.53, 'P&L gross profit is net of returns');
    closeTo((float) $pl['net'], -0.47, 'P&L net profit deducts posted expenses');
} catch (Throwable $exception) {
    $failures[] = 'Exception: ' . $exception->getMessage();
}

echo "\nChecks: {$checks}, failures: " . count($failures) . "\n";
foreach ($failures as $failure) {
    echo " - {$failure}\n";
}
if ($failures === []) {
    echo "PASS - profit calculations verified.\n";
    exit(0);
}
exit(1);
