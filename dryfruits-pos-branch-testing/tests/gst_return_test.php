<?php
declare(strict_types=1);

/**
 * GST return JSON generation test.
 *
 * Uses a dedicated database so no shop data is modified:
 *   DB_NAME=dryfruits_pos_gst_test (default)
 */
putenv('DB_NAME=dryfruits_pos_gst_test');

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

use App\Services\GstReturnService;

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

try {
    $pdo->exec("UPDATE shop_settings SET shop_name = 'GST Test Shop', gstin = '27AAPFU0939F1Z5', state_code = '27' WHERE id = 1");
    $pdo->exec("INSERT INTO products(id,name,sku,hsn_code,gst_percent,base_unit_id,status,created_at)
                VALUES(1,'GST Test Product','GST-TEST','0801',18.00,2,1,NOW())");

    $pdo->exec("INSERT INTO customers(id,name,phone,whatsapp_opt_in,gstin,state_code,status,created_at)
                VALUES(1,'B2B Customer','9876543210',1,'27AAPFU0939F1Z6','27',1,NOW())");
    $pdo->exec("INSERT INTO customers(id,name,phone,whatsapp_opt_in,gstin,state_code,status,created_at)
                VALUES(2,'Walk-in','9876543220',1,'','29',1,NOW())");

    $pdo->exec("INSERT INTO suppliers(id,name,phone,whatsapp_opt_in,gstin,state_code,status,created_at)
                VALUES(1,'Local Supplier','9876500001',1,'27AAACL1234N1Z9','27',1,NOW())");
    $pdo->exec("INSERT INTO suppliers(id,name,phone,whatsapp_opt_in,gstin,state_code,status,created_at)
                VALUES(2,'Inter Supplier','9876500002',1,'29AAACL5678N1Z9','29',1,NOW())");

    $pdo->exec("INSERT INTO sales(id,invoice_no,sale_date,status,customer_id,customer_name,customer_phone,
                    subtotal,taxable_amount,cgst_amount,sgst_amount,igst_amount,total,paid_amount,balance,
                    payment_status,gst_mode,place_of_supply,created_at)
                VALUES(1,'GST-INV-1','2026-07-05 10:00:00','completed',1,'B2B Customer','9876543210',
                    1000.00,1000.00,90.00,90.00,0.00,1180.00,1180.00,0.00,'paid','intra','27',NOW())");
    $pdo->exec("INSERT INTO sale_items(sale_id,product_id,unit_id,product_name,hsn_code,unit_name,
                    quantity,base_quantity,unit_price,taxable_value,cgst_rate,cgst_amount,sgst_rate,sgst_amount,
                    igst_rate,igst_amount,total,created_at)
                VALUES(1,1,2,'Almonds','0801','KGS',1.0000,1.0000,1000.00,1000.00,
                    9.00,90.00,9.00,90.00,0.00,0.00,1180.00,NOW())");

    $pdo->exec("INSERT INTO sales(id,invoice_no,sale_date,status,customer_id,customer_name,customer_phone,
                    subtotal,taxable_amount,cgst_amount,sgst_amount,igst_amount,total,paid_amount,balance,
                    payment_status,gst_mode,place_of_supply,created_at)
                VALUES(2,'GST-INV-2','2026-07-06 11:00:00','completed',2,'Walk-in','9876543220',
                    120000.00,120000.00,0.00,0.00,21600.00,141600.00,141600.00,0.00,'paid','inter','29',NOW())");
    $pdo->exec("INSERT INTO sale_items(sale_id,product_id,unit_id,product_name,hsn_code,unit_name,
                    quantity,base_quantity,unit_price,taxable_value,cgst_rate,cgst_amount,sgst_rate,sgst_amount,
                    igst_rate,igst_amount,total,created_at)
                VALUES(2,1,2,'Cashews','0801','KGS',100.0000,100.0000,1200.00,120000.00,
                    0.00,0.00,0.00,0.00,18.00,21600.00,141600.00,NOW())");

    $pdo->exec("INSERT INTO sales(id,invoice_no,sale_date,status,customer_id,customer_name,customer_phone,
                    subtotal,taxable_amount,cgst_amount,sgst_amount,igst_amount,total,paid_amount,balance,
                    payment_status,gst_mode,place_of_supply,created_at)
                VALUES(3,'GST-INV-3','2026-07-07 12:00:00','completed',2,'Walk-in','9876543220',
                    500.00,500.00,45.00,45.00,0.00,590.00,590.00,0.00,'paid','intra','27',NOW())");
    $pdo->exec("INSERT INTO sale_items(sale_id,product_id,unit_id,product_name,hsn_code,unit_name,
                    quantity,base_quantity,unit_price,taxable_value,cgst_rate,cgst_amount,sgst_rate,sgst_amount,
                    igst_rate,igst_amount,total,created_at)
                VALUES(3,1,2,'Raisins','0801','KGS',0.5000,0.5000,1000.00,500.00,
                    9.00,45.00,9.00,45.00,0.00,0.00,590.00,NOW())");

    $pdo->exec("INSERT INTO sales(id,invoice_no,sale_date,status,customer_id,customer_name,customer_phone,
                    subtotal,taxable_amount,cgst_amount,sgst_amount,igst_amount,total,paid_amount,balance,
                    payment_status,gst_mode,place_of_supply,created_at)
                VALUES(4,'GST-INV-4','2026-07-08 13:00:00','completed',2,'Walk-in','9876543220',
                    200.00,200.00,0.00,0.00,0.00,200.00,200.00,0.00,'paid','none','27',NOW())");
    $pdo->exec("INSERT INTO sale_items(sale_id,product_id,unit_id,product_name,hsn_code,unit_name,
                    quantity,base_quantity,unit_price,taxable_value,cgst_rate,cgst_amount,sgst_rate,sgst_amount,
                    igst_rate,igst_amount,total,created_at)
                VALUES(4,1,2,'Non-GST Item','0801','KGS',0.2000,0.2000,1000.00,200.00,
                    0.00,0.00,0.00,0.00,0.00,0.00,200.00,NOW())");

    $pdo->exec("INSERT INTO purchases(id,purchase_no,supplier_bill_no,supplier_id,purchase_date,status,
                    subtotal,taxable_amount,cgst_amount,sgst_amount,igst_amount,total,paid_amount,balance,
                    payment_status,gst_mode,place_of_supply,created_at)
                VALUES(1,'GST-PUR-1','LOCAL-BILL-1',1,'2026-07-06','received',
                    2000.00,2000.00,180.00,180.00,0.00,2360.00,0.00,2360.00,'unpaid','intra','27',NOW())");
    $pdo->exec("INSERT INTO purchase_items(purchase_id,product_id,product_name,hsn_code,quantity,base_quantity,
                    taxable_value,cgst_rate,cgst_amount,sgst_rate,sgst_amount,igst_rate,igst_amount,total,created_at)
                VALUES(1,1,'Supplier Stock','0801',2.0000,2.0000,2000.00,
                    9.00,180.00,9.00,180.00,0.00,0.00,2360.00,NOW())");

    $pdo->exec("INSERT INTO purchases(id,purchase_no,supplier_bill_no,supplier_id,purchase_date,status,
                    subtotal,taxable_amount,cgst_amount,sgst_amount,igst_amount,total,paid_amount,balance,
                    payment_status,gst_mode,place_of_supply,created_at)
                VALUES(2,'GST-PUR-2','INTER-BILL-2',2,'2026-07-07','received',
                    1000.00,1000.00,0.00,0.00,180.00,1180.00,0.00,1180.00,'unpaid','inter','29',NOW())");
    $pdo->exec("INSERT INTO purchase_items(purchase_id,product_id,product_name,hsn_code,quantity,base_quantity,
                    taxable_value,cgst_rate,cgst_amount,sgst_rate,sgst_amount,igst_rate,igst_amount,total,created_at)
                VALUES(2,1,'Inter Stock','0801',1.0000,1.0000,1000.00,
                    0.00,0.00,0.00,0.00,18.00,180.00,1180.00,NOW())");

    $result = (new GstReturnService($pdo))->build('2026-07');
    $gstr1 = $result['gstr1'];
    $gstr3b = $result['gstr3b'];

    check($result['fp'] === '072026', 'Return period is converted to MMYYYY');
    check($gstr1['gstin'] === '27AAPFU0939F1Z5' && $gstr1['fp'] === '072026', 'GSTR-1 carries GSTIN and period');
    check(count($gstr1['b2b']) === 1 && count($gstr1['b2b'][0]['inv']) === 1, 'Registered buyer sale is reported as B2B');
    check(count($gstr1['b2cl']) === 1 && count($gstr1['b2cl'][0]['inv']) === 1, 'Large inter-state B2C sale is reported as B2CL');
    check(count($gstr1['b2cs']) === 1, 'Small B2C sale is summarised once');
    check(!isset($gstr1['b2cl'][0]['inv'][0]['itms'][0]['num']), 'B2CL invoice lines omit the B2B-only line number');
    check(abs((float) ($gstr1['exemp']['ngsupplies']['txval'] ?? 0) - 200.0) < 0.01, 'Non-GST sale is reported as non-GST supply');
    check(count($gstr1['hsn']['data']) === 2, 'HSN lines are consolidated by HSN and rate');
    $taxedHsn = null;
    foreach ($gstr1['hsn']['data'] as $row) {
        if (abs((float) ($row['rt'] ?? 0) - 18.0) < 0.01) {
            $taxedHsn = $row;
            break;
        }
    }
    check($taxedHsn !== null, 'Taxed HSN row uses the combined 18% rate');
    check(abs((float) ($taxedHsn['val'] ?? 0) - 143370.0) < 0.01, 'HSN value includes tax');
    check(abs((float) ($taxedHsn['txval'] ?? 0) - 121500.0) < 0.01, 'HSN taxable value excludes tax');

    $osup = $gstr3b['sup_details']['osup_det'];
    check(abs((float) ($osup['txval'] ?? 0) - 121500.0) < 0.01, 'GSTR-3B outward taxable value excludes non-GST sales');
    check(abs((float) ($osup['iamt'] ?? 0) - 21600.0) < 0.01, 'GSTR-3B outward IGST is summed');
    check(abs((float) ($osup['camt'] ?? 0) - 135.0) < 0.01 && abs((float) ($osup['samt'] ?? 0) - 135.0) < 0.01, 'GSTR-3B outward CGST and SGST are summed');
    check(abs((float) ($gstr3b['sup_details']['osup_nongst']['txval'] ?? 0) - 200.0) < 0.01, 'GSTR-3B non-GST outward supply is reported');

    $itc = $gstr3b['itc_elg']['itc_avl'][0] ?? [];
    check(($itc['ty'] ?? '') === 'OTH', 'Received purchase ITC is mapped to other eligible ITC');
    check(abs((float) ($itc['iamt'] ?? 0) - 180.0) < 0.01, 'Purchase IGST ITC is included');
    check(abs((float) ($itc['camt'] ?? 0) - 180.0) < 0.01 && abs((float) ($itc['samt'] ?? 0) - 180.0) < 0.01, 'Purchase CGST and SGST ITC are included');

    $payment = $gstr3b['tx_pmt']['txpd'][0] ?? [];
    check(abs((float) ($payment['igst']['csh'] ?? 0) - 21420.0) < 0.01, 'IGST cash payable is output tax less IGST ITC');
    check(abs((float) ($payment['igst']['citc'] ?? 0) - 180.0) < 0.01, 'IGST ITC is credited in table 6.1');
    check(abs((float) ($payment['cgst']['csh'] ?? 0)) < 0.01 && abs((float) ($payment['sgst']['csh'] ?? 0)) < 0.01, 'CGST and SGST liability is covered by ITC');
    check(abs((float) ($result['preview']['cash_payable'] ?? 0) - 21420.0) < 0.01, 'Preview cash payable matches the JSON');

    $json = json_encode($gstr1, JSON_THROW_ON_ERROR);
    check(str_contains($json, '"b2b"') && str_contains($json, '"b2cl"') && str_contains($json, '"b2cs"') && str_contains($json, '"hsn"'), 'GSTR-1 JSON is serialisable with all required sections');
    check($result['warnings'] !== [], 'Review warnings are generated for unsupported GST metadata');
} catch (Throwable $e) {
    $failures[] = 'Unexpected exception: ' . $e->getMessage();
    echo 'FAIL: Unexpected exception: ' . $e->getMessage() . "\n";
}

echo "\nChecks: {$checks}, failures: " . count($failures) . "\n";
foreach ($failures as $failure) {
    echo " - {$failure}\n";
}
exit($failures === [] ? 0 : 1);
