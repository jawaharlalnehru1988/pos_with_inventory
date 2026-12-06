<?php
declare(strict_types=1);

/**
 * Product pricing rule test.
 *
 * Purchase price is GST-inclusive per kg; retail/MRP use a configurable hike
 * (25% by default) and pack prices come from retail only. Uses a dedicated
 * database and never touches shop data.
 */
putenv('DB_NAME=dryfruits_pos_pricing_test');

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

use App\Models\Product;
use App\Services\ProductPricingService;
use App\Services\UnitConversionService;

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
$admin->exec((string) file_get_contents($root . '/database/migrations/phase16_pricing_units.sql'));
$admin->exec((string) file_get_contents($root . '/database/migrations/phase18_25g_unit.sql'));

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

function near(float $actual, float $expected, string $message): void
{
    check(abs($actual - $expected) < 0.005, $message . ' (expected ' . $expected . ', got ' . $actual . ')');
}

$purchase = 1000.0;
$retail = ProductPricingService::retail($purchase);
near($retail, 1250.0, 'Retail price is a 25% hike on the GST-inclusive purchase price');
near(ProductPricingService::mrp($retail), 1250.0, 'MRP is identical to the retail price');
near(ProductPricingService::retail(1002.0), 1253.0, 'Auto retail price is rounded to the nearest rupee');

$pdo->prepare('UPDATE settings SET setting_value = ? WHERE setting_key = ?')->execute(['30', 'retail_hike_percent']);
near(ProductPricingService::hikePercent($pdo), 30.0, 'Retail hike percentage is configurable');
near(ProductPricingService::retail($purchase, $pdo), 1300.0, 'Configured hike changes the retail price');
near(ProductPricingService::packSelling(ProductPricingService::retail($purchase, $pdo), 100), 130.0,
    'Pack prices follow the custom hike through retail');
$pdo->prepare('UPDATE settings SET setting_value = ? WHERE setting_key = ?')->execute(['25', 'retail_hike_percent']);

$normalized = ProductPricingService::normalizeProductPrices([
    'purchase_price' => '1000',
    'retail_price' => '9999',
    'mrp' => '1',
]);
near((float) $normalized['retail_price'], 1250.0, 'Save normalization overwrites a retail price that was not marked manual');
near((float) $normalized['mrp'], 1250.0, 'Save normalization sets MRP to retail');

$manual = ProductPricingService::normalizeProductPrices([
    'purchase_price' => '1000',
    'retail_price' => '1400',
    'mrp' => '1',
    'retail_price_manual' => '1',
]);
near((float) $manual['retail_price'], 1400.0, 'manual retail price is preserved');
near((float) $manual['mrp'], 1400.0, 'MRP follows a manually edited retail price');
near(ProductPricingService::packSelling((float) $manual['retail_price'], 250), 345.0,
    'Pack prices use the manual retail price');

$increased = ProductPricingService::normalizeProductPrices([
    'purchase_price' => '1000',
    'retail_price' => '1400',
    'mrp' => '1',
    'retail_price_manual' => '1',
], null, 800.0);
near((float) $increased['retail_price'], 1250.0, 'An increased purchase price reprices retail from the revised cost');
check((string) $increased['retail_price_manual'] === '0', 'A cost increase clears the manual retail flag');
near((float) $increased['mrp'], 1250.0, 'MRP follows the repriced retail after a cost increase');

$decreased = ProductPricingService::normalizeProductPrices([
    'purchase_price' => '1000',
    'retail_price' => '1400',
    'mrp' => '1',
    'retail_price_manual' => '1',
], null, 1200.0);
near((float) $decreased['retail_price'], 1400.0, 'A lower purchase price keeps the manual retail price');
check((string) $decreased['retail_price_manual'] === '1', 'A lower cost keeps the manual retail flag');

$packs = [
    ['base' => 2, 'id' => 9, 'grams' => 20, 'factor' => 0.02, 'purchase' => 20.0, 'selling' => 30.0],
    ['base' => 2, 'id' => 11, 'grams' => 25, 'factor' => 0.025, 'purchase' => 25.0, 'selling' => 36.0],
    ['base' => 2, 'id' => 10, 'grams' => 50, 'factor' => 0.05, 'purchase' => 50.0, 'selling' => 68.0],
    ['base' => 2, 'id' => 3, 'grams' => 100, 'factor' => 0.1, 'purchase' => 100.0, 'selling' => 125.0],
    ['base' => 2, 'id' => 4, 'grams' => 250, 'factor' => 0.25, 'purchase' => 250.0, 'selling' => 308.0],
    ['base' => 2, 'id' => 5, 'grams' => 500, 'factor' => 0.5, 'purchase' => 500.0, 'selling' => 595.0],
    ['base' => 1, 'id' => 2, 'grams' => 1000, 'factor' => 1000.0, 'purchase' => 1000.0, 'selling' => 1175.0],
];

foreach ($packs as $pack) {
    near(ProductPricingService::packSelling($retail, $pack['grams']), $pack['selling'],
        $pack['grams'] . ' g selling price uses the retail formula');
    near(ProductPricingService::packPurchase($purchase, $pack['grams']), $pack['purchase'],
        $pack['grams'] . ' g purchase cost stays proportional to the inclusive purchase price');

    $derived = UnitConversionService::derivePackValues($pdo, $pack['base'], $pack['id'], $purchase, $retail);
    check($derived !== null, $pack['grams'] . ' g pack values are derived from the units master');
    if ($derived !== null) {
        near((float) $derived['conversion_factor'], $pack['factor'],
            $pack['grams'] . ' g conversion factor');
        near((float) $derived['purchase_price'], $pack['purchase'],
            $pack['grams'] . ' g derived purchase price');
        near((float) $derived['selling_price'], $pack['selling'],
            $pack['grams'] . ' g derived selling price');
    }
}

check(ProductPricingService::packSelling($retail, 200) === 250.0, 'Other gram weights fall back to a proportional retail price');
check(ProductPricingService::packSelling(50.0, 500) === 0.0, 'Discounted pack prices never go below zero');

// A database that has not received phase 17 must still allow product edits.
$legacyName = 'dryfruits_pos_pricing_legacy_test';
$admin->exec("DROP DATABASE IF EXISTS `{$legacyName}`");
$admin->exec("CREATE DATABASE `{$legacyName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$admin->exec("USE `{$legacyName}`");
$admin->exec((string) file_get_contents($root . '/database/schema.sql'));
$admin->exec((string) file_get_contents($root . '/database/seeders/seed.sql'));
$admin->exec('ALTER TABLE products DROP COLUMN retail_price_manual');
$legacyPdo = new PDO(
    "mysql:host={$config['host']};port={$config['port']};dbname={$legacyName};charset={$config['charset']}",
    $config['user'],
    $config['pass'],
    $options
);
$legacyData = [
    'name' => 'Legacy schema product',
    'sku' => '',
    'barcode' => '',
    'category_id' => 0,
    'brand_id' => 0,
    'country_origin' => '',
    'hsn_code' => '',
    'item_type' => 'product',
    'created_source' => 'manual',
    'allow_negative_stock' => 1,
    'gst_percent' => 0,
    'base_unit_id' => 2,
    'purchase_price' => 1000,
    'retail_price' => 1250,
    'retail_price_manual' => '1',
    'wholesale_price' => 0,
    'mrp' => 1250,
    'min_stock' => 0,
    'max_stock' => 0,
    'image_path' => null,
    'label_discount_percent' => 0,
    'best_before' => '',
    'best_before_alert_days' => '',
    'description' => '',
    'status' => 1,
];
$legacyId = Product::create($legacyPdo, $legacyData, null);
check($legacyId > 0, 'Product saves work before the manual-retail migration');
$legacyData['name'] = 'Legacy schema product updated';
$legacyData['description'] = 'updated without SKU';
Product::update($legacyPdo, $legacyId, $legacyData, null);
$legacyRow = $legacyPdo->query('SELECT name, sku, description FROM products WHERE id = ' . $legacyId)->fetch();
check($legacyRow !== false && $legacyRow['name'] === 'Legacy schema product updated',
    'Blank-SKU product updates work before the manual-retail migration');
check($legacyRow !== false && $legacyRow['sku'] === null,
    'A cleared SKU is stored as NULL so the unique index is not violated');

echo "\n{$checks} checks, " . count($failures) . " failures\n";
if ($failures !== []) {
    foreach ($failures as $failure) {
        echo " - {$failure}\n";
    }
    exit(1);
}
echo "PASS - product pricing follows the retail-only rule\n";
