<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Barcode;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Unit;
use PDO;
use Throwable;

/**
 * Shared product creation/update used by Purchase bills, POS bills and the
 * Products master. Handles SKU/barcode rules, unit mappings, wholesale tiers,
 * opening stock and the option payload needed by compact bill-entry screens.
 */
final class ProductService
{
    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function quickCreate(
        PDO $pdo,
        array $input,
        int $userId,
        string $source,
        bool $canCreate,
        bool $canEdit,
        bool $canManageNegativeStock
    ): array {
        $source = in_array($source, ['purchase', 'sales', 'manual'], true) ? $source : 'purchase';
        $customerId = (int) ($input['customer_id'] ?? 0);
        $saleType = (string) ($input['sale_type'] ?? 'retail');
        $saleType = in_array($saleType, ['retail', 'wholesale'], true) ? $saleType : 'retail';
        $productId = (int) ($input['product_id'] ?? 0);
        $existing = $productId > 0 ? Product::find($pdo, $productId) : null;

        if ($productId > 0 && $existing === null) {
            return self::failure(['The selected item no longer exists.']);
        }
        if ($existing === null && !$canCreate) {
            return self::failure(['You do not have permission to create products.']);
        }
        if ($existing !== null && !$canEdit) {
            return self::failure(['You do not have permission to change product prices or units.']);
        }

        $name = self::text($input['name'] ?? '');
        $sku = self::text($input['sku'] ?? '');
        $barcode = self::text($input['barcode'] ?? '');
        $barcodeMode = (string) ($input['barcode_mode'] ?? '');
        $baseUnitId = (int) ($input['base_unit_id'] ?? 0);
        $hsn = self::text($input['hsn_code'] ?? '');
        $itemType = self::text($input['item_type'] ?? 'product');
        $categoryId = (int) ($input['category_id'] ?? 0);
        $brandId = (int) ($input['brand_id'] ?? 0);
        $errors = [];

        if ($name === '') {
            $errors['name'] = 'Enter an item name.';
        } elseif (strlen($name) > 180) {
            $errors['name'] = 'Item name must be 180 characters or fewer.';
        }
        if (strlen($sku) > 80) {
            $errors['sku'] = 'SKU must be 80 characters or fewer.';
        }
        if (strlen($barcode) > 80) {
            $errors['barcode'] = 'Barcode must be 80 characters or fewer.';
        }
        if (strlen($hsn) > 20) {
            $errors['hsn_code'] = 'HSN code must be 20 characters or fewer.';
        }
        if ($itemType === '' || strlen($itemType) > 40) {
            $errors['item_type'] = 'Item type must be between 1 and 40 characters.';
        }
        if ($baseUnitId < 1 || !Unit::find($pdo, $baseUnitId)) {
            $errors['base_unit_id'] = 'Select a valid base unit.';
        }
        if ($categoryId > 0 && !Category::find($pdo, $categoryId)) {
            $errors['category_id'] = 'Selected category does not exist.';
        }
        if ($brandId > 0 && !Brand::find($pdo, $brandId)) {
            $errors['brand_id'] = 'Selected brand does not exist.';
        }

        $numbers = [
            'gst_percent' => ['GST percent', 0, 100],
            'purchase_price' => ['Purchase price', 0, null],
            'retail_price' => ['Retail selling price', 0, null],
            'wholesale_price' => ['Wholesale selling price', 0, null],
            'mrp' => ['MRP', 0, null],
            'min_stock' => ['Minimum stock', 0, null],
        ];
        $cleanNumbers = [];
        foreach ($numbers as $field => [$label, $min, $max]) {
            $raw = self::text($input[$field] ?? ($existing[$field] ?? '0'));
            if (!is_numeric($raw) || (float) $raw < $min || ($max !== null && (float) $raw > $max)) {
                $errors[$field] = $label . ' is invalid.';
                continue;
            }
            $cleanNumbers[$field] = (float) $raw;
        }

        // The purchase price is GST-inclusive: retail is auto-filled using the
        // configured hike (25% by default) unless the user explicitly edited it;
        // an increased purchase price always re-prices from the revised cost.
        // MRP always follows retail.
        $postedManual = $input['retail_price_manual'] ?? null;
        $cleanNumbers['retail_price_manual'] = $postedManual === null
            ? ((string) ($existing['retail_price_manual'] ?? '0') === '1' ? '1' : '0')
            : ((string) $postedManual === '1' ? '1' : '0');
        $previousPurchase = $existing === null ? null : (float) ($existing['purchase_price'] ?? 0);
        $cleanNumbers = ProductPricingService::normalizeProductPrices($cleanNumbers, $pdo, $previousPurchase);

        $openingRaw = self::text($input['opening_stock'] ?? '0');
        if (!is_numeric($openingRaw) || (float) $openingRaw < 0) {
            $errors['opening_stock'] = 'Opening stock must be zero or more.';
        }
        $openingStock = (float) $openingRaw;

        $status = (int) ($input['status'] ?? ($existing['status'] ?? 1));
        if (!in_array($status, [0, 1], true)) {
            $errors['status'] = 'Invalid status.';
        }

        [$unitRows, $unitErrors] = self::validateUnitRows(
            $pdo,
            $input['units'] ?? [],
            $baseUnitId,
            $cleanNumbers['purchase_price'],
            $cleanNumbers['retail_price']
        );
        [$tierRows, $tierErrors] = self::validateTierRows($pdo, $input['tiers'] ?? [], $baseUnitId);
        foreach (array_merge($unitErrors, $tierErrors) as $key => $message) {
            $errors[$key] = $message;
        }

        // Reuse an active duplicate by exact name; archived duplicates must be
        // restored deliberately so old invoices keep pointing at the same item.
        if ($existing === null && $name !== '' && !isset($errors['name'])) {
            $duplicate = self::matchingProduct($pdo, $name);
            if ($duplicate !== null) {
                if ((int) $duplicate['status'] === 1) {
                    $payload = self::detail($pdo, (int) $duplicate['id'], $source, $customerId, $saleType);
                    $payload['created'] = false;
                    $payload['message'] = 'Existing item added to the bill.';
                    return $payload;
                }
                return self::failure(['An archived item with this name already exists. Restore it from Products first.']);
            }
        }

        if ($sku !== '') {
            $skuOwner = Product::findBySku($pdo, $sku, $productId);
            if ($skuOwner !== null) {
                if (settings_get($pdo, 'sku_duplicate_action', 'reject') === 'auto') {
                    $sku = Product::generateSku($pdo, $productId);
                } else {
                    $errors['sku'] = 'This SKU is already used by ' . $skuOwner['name'] . '.';
                }
            }
        }
        if ($sku === '') {
            $sku = Product::generateSku($pdo, $productId);
        }

        $unitBarcodes = [];
        foreach ($unitRows as $unitRow) {
            $unitCode = self::text($unitRow['barcode'] ?? '');
            if ($unitCode !== '') {
                $unitBarcodes[$unitCode] = true;
            }
        }
        $seenBarcodes = [];
        $forceBarcodeRegeneration = false;
        foreach (array_merge([['barcode' => $barcode]], $unitRows) as $index => $row) {
            $code = self::text($row['barcode'] ?? '');
            if ($code === '') {
                continue;
            }
            $duplicateInItem = $index === 0
                ? isset($unitBarcodes[$code])
                : isset($seenBarcodes[$code]);
            if ($duplicateInItem) {
                if ($index === 0 && ($barcodeMode === 'auto' || settings_get($pdo, 'barcode_duplicate_action', 'reject') === 'auto')) {
                    // Let the post-loop auto branch generate exactly one new code.
                    $forceBarcodeRegeneration = true;
                    continue;
                }
                $errors[$index === 0 ? 'barcode' : 'units'] = 'This barcode is entered more than once on this item.';
                continue;
            }
            $seenBarcodes[$code] = true;
            $owner = Product::findByBarcode($pdo, $code, $productId);
            if ($owner === null) {
                continue;
            }
            if ($index === 0 && settings_get($pdo, 'barcode_duplicate_action', 'reject') === 'auto') {
                $forceBarcodeRegeneration = true;
                continue;
            }
            $errors[$index === 0 ? 'barcode' : 'units'] = 'This barcode is already assigned to ' . $owner['name'] . '.';
        }

        $generateUniqueBarcode = static function (array $seen, array $unitCodes) use ($pdo, $productId): string {
            for ($attempt = 0; $attempt < 20; $attempt++) {
                $candidate = Product::generateBarcode($pdo, $productId);
                if (!isset($seen[$candidate]) && !isset($unitCodes[$candidate])) {
                    return $candidate;
                }
            }
            return Product::generateBarcode($pdo, $productId);
        };
        if ($existing !== null
            && ($barcodeMode === 'auto' || $barcode === '')
            && !$forceBarcodeRegeneration
            && (string) ($existing['barcode'] ?? '') !== ''
        ) {
            // Editing an existing item must keep its printed barcode stable.
            $barcode = (string) $existing['barcode'];
        } elseif ($barcodeMode === 'auto' || $barcode === '' || $forceBarcodeRegeneration) {
            $barcode = $generateUniqueBarcode($seenBarcodes, $unitBarcodes);
        }

        $allowNegative = $source === 'sales' ? 0 : 1;
        if ($existing !== null) {
            $allowNegative = (int) ($existing['allow_negative_stock'] ?? 1);
        }
        if ($canManageNegativeStock && isset($input['allow_negative_stock'])) {
            $allowNegative = (int) ((bool) $input['allow_negative_stock']);
        }

        if ($errors !== []) {
            return self::failure(array_values($errors), $errors);
        }

        $values = [
            'name' => $name,
            'sku' => $sku,
            'barcode' => $barcode,
            'category_id' => $categoryId,
            'brand_id' => $brandId,
            'country_origin' => (string) ($input['country_origin'] ?? ($existing['country_origin'] ?? '')),
            'hsn_code' => $hsn,
            'item_type' => $itemType,
            'created_source' => $existing['created_source'] ?? $source,
            'allow_negative_stock' => $allowNegative,
            'gst_percent' => $cleanNumbers['gst_percent'],
            'base_unit_id' => $baseUnitId,
            'purchase_price' => $cleanNumbers['purchase_price'],
            'retail_price' => $cleanNumbers['retail_price'],
            'retail_price_manual' => $cleanNumbers['retail_price_manual'],
            'wholesale_price' => $cleanNumbers['wholesale_price'],
            'mrp' => $cleanNumbers['mrp'] > 0
                ? $cleanNumbers['mrp']
                : max($cleanNumbers['retail_price'], $cleanNumbers['purchase_price']),
            'min_stock' => $cleanNumbers['min_stock'],
            'max_stock' => (float) ($existing['max_stock'] ?? 0),
            'label_discount_percent' => (float) ($existing['label_discount_percent'] ?? 0),
            'best_before' => (string) ($input['best_before'] ?? ($existing['best_before'] ?? '')),
            'best_before_alert_days' => $input['best_before_alert_days'] ?? ($existing['best_before_alert_days'] ?? ''),
            'description' => self::text($input['description'] ?? ($existing['description'] ?? '')),
            'status' => $status,
        ];

        $ownsTransaction = !$pdo->inTransaction();
        $savepoint = null;
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        } else {
            // Nested calls must not commit or discard the caller's work; a
            // savepoint keeps a failed quick create atomic in both cases.
            $savepoint = 'quick_item_' . bin2hex(random_bytes(6));
            $pdo->exec('SAVEPOINT ' . $savepoint);
        }
        try {
            if ($existing !== null) {
                $productId = (int) $existing['id'];
                $imagePath = !empty($existing['image_path']) ? (string) $existing['image_path'] : null;
                Product::update($pdo, $productId, $values, $imagePath);
                $action = 'update';
                $message = 'Item updated and added to the bill.';
            } else {
                $productId = Product::create($pdo, $values, $userId);
                $action = 'create';
                $message = 'Item created and added to the bill.';
            }

            $baseRow = [
                'unit_id' => $baseUnitId,
                'conversion_factor' => 1,
                'is_base' => 1,
                'purchase_price' => $values['purchase_price'],
                'selling_price' => $values['retail_price'],
                'barcode' => $barcode,
                'status' => 1,
            ];
            Product::syncUnits($pdo, $productId, array_merge([$baseRow], $unitRows));
            Barcode::assignMissingUnitBarcodes($pdo, $productId);
            Product::syncWholesaleTiers($pdo, $productId, $tierRows);

            if ($existing === null && $openingStock > 0) {
                self::recordOpeningStock($pdo, $productId, $openingStock, $values['purchase_price'], $userId);
            }

            if ($ownsTransaction) {
                $pdo->commit();
            } else {
                $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
            }
        } catch (Throwable $exception) {
            if ($ownsTransaction) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            } else {
                $pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
            }
            return self::failure(['Item could not be saved. Check duplicate SKU, barcode and unit mappings.']);
        }

        AuditLog::log(
            $pdo,
            $userId,
            $action,
            'products',
            (string) $productId,
            'Product ' . ($action === 'create' ? 'created' : 'updated') . ' from ' . $source . ' bill: ' . $name
        );

        $payload = self::detail($pdo, $productId, $source, $customerId, $saleType);
        $payload['created'] = $action === 'create';
        $payload['message'] = $message;
        return $payload;
    }

    /**
     * @return array<string,mixed>
     */
    public static function detail(
        PDO $pdo,
        int $productId,
        string $context = 'purchase',
        int $customerId = 0,
        string $saleType = 'retail'
    ): array
    {
        $stmt = $pdo->prepare(
            'SELECT p.*, u.name AS unit_name, u.symbol AS unit_symbol,
                    c.name AS category_name,
                    COALESCE((SELECT tr.gst_percent FROM tax_rates tr
                              WHERE tr.hsn_code = p.hsn_code AND tr.status = 1
                              ORDER BY tr.effective_from DESC, tr.id DESC LIMIT 1), p.gst_percent) AS effective_gst,
                    COALESCE(p.label_discount_percent, 0) AS item_discount_percent,
                    COALESCE(c.label_discount_percent, 0) AS category_discount_percent
             FROM products p
             JOIN units u ON u.id = p.base_unit_id
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE p.id = ? LIMIT 1'
        );
        $stmt->execute([$productId]);
        $product = $stmt->fetch();
        if (!$product) {
            return [];
        }

        $context = $context === 'sales' ? 'sales' : 'purchase';
        $saleType = in_array($saleType, ['retail', 'wholesale'], true) ? $saleType : 'retail';

        $units = UnitConversionService::productUnits($pdo, $productId);
        $packedCounts = Stock::packedPackagesByUnit($pdo, $productId);
        $units = Stock::withPackedPackageCounts($units, $packedCounts);
        $unitId = (int) $product['base_unit_id'];
        $factor = 1.0;
        $selectedUnit = null;
        foreach ($units as $unit) {
            if ((int) $unit['unit_id'] === $unitId) {
                $factor = (float) $unit['conversion_factor'];
                $selectedUnit = $unit;
                break;
            }
        }

        if ($context === 'sales') {
            $effectivePrice = UnitConversionService::priceFor(
                $pdo,
                $productId,
                $unitId,
                1.0,
                $saleType === 'wholesale' ? 'wholesale' : 'retail',
                $customerId
            );
        } else {
            // Purchase bills always default to the purchase price; sale tiers
            // and customer contract prices must never leak into purchases.
            $effectivePrice = (string) ($selectedUnit['purchase_price'] ?? $product['purchase_price']);
        }
        $discount = (float) $product['item_discount_percent'] > 0
            ? (float) $product['item_discount_percent']
            : (float) $product['category_discount_percent'];

        $gstRate = (float) ($product['effective_gst'] ?? $product['gst_percent'] ?? 0);
        $gstEnabled = settings_get($pdo, 'gst_enabled', '1') === '1';
        $gstInclusive = settings_get($pdo, 'gst_inclusive_pricing', '0') === '1';
        $gstFactor = ($gstEnabled && !$gstInclusive) ? 1 + ($gstRate / 100) : 1;
        $retailIncl = round((float) $product['retail_price'] * $gstFactor, 2);
        $wholesaleIncl = round((float) $product['wholesale_price'] * $gstFactor, 2);
        $defaultIncl = round((float) $effectivePrice * $gstFactor, 2);
        return [
            'ok' => true,
            'id' => $productId,
            'product_id' => $productId,
            'name' => (string) $product['name'],
            'sku' => (string) ($product['sku'] ?? ''),
            'barcode' => (string) ($product['barcode'] ?? ''),
            'hsn_code' => (string) ($product['hsn_code'] ?? ''),
            'item_type' => (string) ($product['item_type'] ?? 'product'),
            'created_source' => (string) ($product['created_source'] ?? 'manual'),
            'allow_negative_stock' => (int) ($product['allow_negative_stock'] ?? 1),
            'gst_percent' => (string) $product['gst_percent'],
            'effective_gst' => (string) $product['effective_gst'],
            'unit_id' => $unitId,
            'unit_name' => (string) $product['unit_name'],
            'unit_symbol' => (string) $product['unit_symbol'],
            'conversion_factor' => number_format($factor, 6, '.', ''),
            'price' => (string) $product['purchase_price'],
            'purchase_price' => (string) $product['purchase_price'],
            'retail_price' => (string) $product['retail_price'],
            'retail_price_manual' => (string) (int) ($product['retail_price_manual'] ?? 0),
            'wholesale_price' => (string) $product['wholesale_price'],
            'retail_price_incl_gst' => number_format($retailIncl, 2, '.', ''),
            'wholesale_price_incl_gst' => number_format($wholesaleIncl, 2, '.', ''),
            'default_price_incl_gst' => number_format($defaultIncl, 2, '.', ''),
            'mrp' => (string) ($product['mrp'] ?? '0.00'),
            'min_stock' => (string) ($product['min_stock'] ?? '0.0000'),
            'brand_id' => (int) ($product['brand_id'] ?? 0),
            'country_origin' => (string) ($product['country_origin'] ?? ''),
            'description' => (string) ($product['description'] ?? ''),
            'best_before_alert_days' => (string) ($product['best_before_alert_days'] ?? ''),
            'default_price' => $effectivePrice,
            'discount_percent' => (string) $discount,
            'item_discount_percent' => (string) $product['item_discount_percent'],
            'category_discount_percent' => (string) $product['category_discount_percent'],
            'stock_qty' => (string) $product['stock_qty'],
            'available_qty' => number_format((float) $product['stock_qty'] / max(0.000001, $factor), 4, '.', ''),
            'packed_packages' => $packedCounts,
            'category_id' => (int) ($product['category_id'] ?? 0),
            'category_name' => (string) ($product['category_name'] ?? ''),
            'best_before' => (string) ($product['best_before'] ?? ''),
            'status' => (int) $product['status'],
            'sale_type' => $saleType,
            'units' => $units,
            'tiers' => UnitConversionService::allTiers($pdo, $productId),
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public static function search(
        PDO $pdo,
        string $term,
        string $context,
        int $customerId = 0,
        string $saleType = 'retail'
    ): array
    {
        $context = $context === 'sales' ? 'sales' : 'purchase';
        $like = '%' . trim($term) . '%';
        $stmt = $pdo->prepare(
            'SELECT p.*, u.name AS unit_name, u.symbol AS unit_symbol,
                    c.name AS category_name,
                    COALESCE((SELECT tr.gst_percent FROM tax_rates tr
                              WHERE tr.hsn_code = p.hsn_code AND tr.status = 1
                              ORDER BY tr.effective_from DESC, tr.id DESC LIMIT 1), p.gst_percent) AS effective_gst,
                    COALESCE(p.label_discount_percent, 0) AS item_discount_percent,
                    COALESCE(c.label_discount_percent, 0) AS category_discount_percent
             FROM products p
             JOIN units u ON u.id = p.base_unit_id
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE p.status = 1 AND (p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?
                 OR EXISTS (SELECT 1 FROM product_units pu
                            WHERE pu.product_id = p.id AND pu.barcode LIKE ?))
             ORDER BY p.name LIMIT 20'
        );
        $stmt->execute([$like, $like, $like, $like]);

        $items = [];
        foreach ($stmt->fetchAll() as $product) {
            $productId = (int) $product['id'];
            $units = UnitConversionService::productUnits($pdo, $productId);
            $packedCounts = Stock::packedPackagesByUnit($pdo, $productId);
            $units = Stock::withPackedPackageCounts($units, $packedCounts);
            $unitId = (int) $product['base_unit_id'];
            $factor = 1.0;
            foreach ($units as $unit) {
                if ((int) $unit['unit_id'] === $unitId) {
                    $factor = (float) $unit['conversion_factor'];
                    break;
                }
            }
            $available = (float) $product['stock_qty'] / max(0.000001, $factor);
            $discount = (float) $product['item_discount_percent'] > 0
                ? (float) $product['item_discount_percent']
                : (float) $product['category_discount_percent'];
            $defaultPrice = $context === 'sales'
                ? UnitConversionService::priceFor($pdo, $productId, $unitId, 1.0, $saleType === 'wholesale' ? 'wholesale' : 'retail', $customerId)
                : (string) $product['purchase_price'];
            $gstRate = (float) ($product['effective_gst'] ?? $product['gst_percent'] ?? 0);
            $gstEnabled = settings_get($pdo, 'gst_enabled', '1') === '1';
            $gstInclusive = settings_get($pdo, 'gst_inclusive_pricing', '0') === '1';
            $gstFactor = ($gstEnabled && !$gstInclusive) ? 1 + ($gstRate / 100) : 1;
            $items[] = [
                'id' => $productId,
                'product_id' => $productId,
                'name' => (string) $product['name'],
                'sku' => (string) ($product['sku'] ?? ''),
                'barcode' => (string) ($product['barcode'] ?? ''),
                'hsn_code' => (string) ($product['hsn_code'] ?? ''),
                'item_type' => (string) ($product['item_type'] ?? 'product'),
                'gst_percent' => (string) $product['gst_percent'],
                'effective_gst' => (string) $product['effective_gst'],
                'unit_id' => $unitId,
                'unit_name' => (string) $product['unit_name'],
                'unit_symbol' => (string) $product['unit_symbol'],
                'conversion_factor' => number_format($factor, 6, '.', ''),
                'price' => (string) $product['purchase_price'],
                'purchase_price' => (string) $product['purchase_price'],
                'retail_price' => (string) $product['retail_price'],
                'retail_price_manual' => (string) (int) ($product['retail_price_manual'] ?? 0),
                'wholesale_price' => (string) $product['wholesale_price'],
                'retail_price_incl_gst' => number_format(round((float)$product['retail_price'] * $gstFactor, 2), 2, '.', ''),
                'wholesale_price_incl_gst' => number_format(round((float)$product['wholesale_price'] * $gstFactor, 2), 2, '.', ''),
                'default_price_incl_gst' => number_format(round((float)$defaultPrice * $gstFactor, 2), 2, '.', ''),
                'default_price' => $defaultPrice,
                'discount_percent' => (string) $discount,
                'item_discount_percent' => (string) $product['item_discount_percent'],
                'category_discount_percent' => (string) $product['category_discount_percent'],
                'stock_qty' => (string) $product['stock_qty'],
                'available_qty' => number_format($available, 4, '.', ''),
                'packed_packages' => $packedCounts,
                'category_id' => (int) ($product['category_id'] ?? 0),
                'category_name' => (string) ($product['category_name'] ?? ''),
                'best_before' => (string) ($product['best_before'] ?? ''),
                'status' => (int) $product['status'],
                'units' => $units,
                'tiers' => UnitConversionService::allTiers($pdo, $productId),
            ];
        }
        return $items;
    }

    /** @return array{0:array<int,array<string,mixed>>,1:array<string,string>} */
    private static function validateUnitRows(
        PDO $pdo,
        mixed $raw,
        int $baseUnitId,
        float $basePurchasePrice = 0,
        float $baseRetailPrice = 0
    ): array
    {
        $rows = [];
        $errors = [];
        $seen = [];
        if (!is_array($raw)) {
            return [$rows, $errors];
        }
        foreach ($raw as $index => $row) {
            if (!is_array($row) || (int) ($row['unit_id'] ?? 0) < 1) {
                continue;
            }
            $label = 'Alternative unit ' . ($index + 1);
            $unitId = (int) $row['unit_id'];
            if ($unitId === $baseUnitId) {
                $errors['units'] = $label . ': choose a unit other than the base unit.';
                continue;
            }
            if (!Unit::find($pdo, $unitId)) {
                $errors['units'] = $label . ': selected unit does not exist.';
                continue;
            }
            if (isset($seen[$unitId])) {
                $errors['units'] = $label . ': this unit is already listed.';
                continue;
            }
            $seen[$unitId] = true;
            $derived = UnitConversionService::derivePackValues(
                $pdo,
                $baseUnitId,
                $unitId,
                $basePurchasePrice,
                $baseRetailPrice
            );
            if ($derived !== null) {
                foreach ($derived as $field => $value) {
                    if (self::text($row[$field] ?? '') === '') {
                        $row[$field] = $value;
                    }
                }
            }
            $factor = self::text($row['conversion_factor'] ?? '0');
            if (!is_numeric($factor) || (float) $factor <= 0) {
                $errors['units'] = $label . ': conversion factor must be greater than zero.';
                continue;
            }
            $purchase = self::text($row['purchase_price'] ?? '0');
            $selling = self::text($row['selling_price'] ?? '0');
            if (!is_numeric($purchase) || (float) $purchase < 0 || !is_numeric($selling) || (float) $selling < 0) {
                $errors['units'] = $label . ': prices must be zero or more.';
                continue;
            }
            $rows[] = [
                'unit_id' => $unitId,
                'conversion_factor' => (float) $factor,
                'purchase_price' => (float) $purchase,
                'selling_price' => (float) $selling,
                'is_base' => 0,
                'barcode' => self::text($row['barcode'] ?? ''),
                'status' => 1,
            ];
        }
        return [$rows, $errors];
    }

    /** @return array{0:array<int,array<string,mixed>>,1:array<string,string>} */
    private static function validateTierRows(PDO $pdo, mixed $raw, int $baseUnitId): array
    {
        $rows = [];
        $errors = [];
        $seen = [];
        if (!is_array($raw)) {
            return [$rows, $errors];
        }
        foreach ($raw as $index => $row) {
            if (!is_array($row)) {
                continue;
            }
            $label = 'Wholesale tier ' . ($index + 1);
            $unitId = (int) ($row['unit_id'] ?? $baseUnitId);
            if ($unitId < 1 || !Unit::find($pdo, $unitId)) {
                $errors['tiers'] = $label . ': select a valid unit.';
                continue;
            }
            $minQty = self::text($row['min_qty'] ?? '0');
            $price = self::text($row['price'] ?? '0');
            if (!is_numeric($minQty) || (float) $minQty <= 0) {
                $errors['tiers'] = $label . ': minimum quantity must be greater than zero.';
                continue;
            }
            if (!is_numeric($price) || (float) $price < 0) {
                $errors['tiers'] = $label . ': price must be zero or more.';
                continue;
            }
            $key = $unitId . ':' . number_format((float) $minQty, 4, '.', '');
            if (isset($seen[$key])) {
                $errors['tiers'] = $label . ': this quantity tier is already listed.';
                continue;
            }
            $seen[$key] = true;
            $rows[] = [
                'unit_id' => $unitId,
                'min_qty' => (float) $minQty,
                'price' => (float) $price,
                'status' => 1,
            ];
        }
        return [$rows, $errors];
    }

    private static function matchingProduct(PDO $pdo, string $name): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT * FROM products WHERE name = ? ORDER BY status DESC, id DESC LIMIT 1'
        );
        $stmt->execute([$name]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private static function recordOpeningStock(
        PDO $pdo,
        int $productId,
        float $quantity,
        float $purchasePrice,
        int $userId
    ): void {
        $stmt = $pdo->prepare(
            'INSERT INTO stock_batches(
                product_id, batch_no, expiry_date, received_date, initial_quantity,
                quantity, purchase_price, location, status, created_at
             ) VALUES (?,?,NULL,?,?,?,?,\'Main Store\',\'active\',NOW())'
        );
        $stmt->execute([
            $productId,
            'OPEN-' . $productId,
            date('Y-m-d'),
            $quantity,
            $quantity,
            $purchasePrice,
        ]);
        $batchId = (int) $pdo->lastInsertId();
        Stock::syncProductStock($pdo, $productId);
        Stock::recordMovement(
            $pdo,
            $productId,
            $batchId,
            'opening',
            $quantity,
            $purchasePrice,
            'product',
            (string) $productId,
            date('Y-m-d'),
            $userId,
            'Opening stock entered with new product'
        );
    }

    /** @param array<int,string> $errors @param array<string,string> $fields */
    private static function failure(array $errors, array $fields = []): array
    {
        $messages = array_values($errors);
        return [
            'ok' => false,
            'message' => $messages !== [] ? $messages[0] : 'Validation failed.',
            'errors' => $messages,
            'fields' => $fields,
        ];
    }

    private static function text(mixed $value): string
    {
        return trim((string) $value);
    }
}
