<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Barcode;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Services\ProductPricingService;
use App\Services\UnitConversionService;
use App\Validators\Validator;
use PDO;
use PDOException;

final class ProductApiController extends ApiController
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'products.view');

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'products' => Product::all($pdo),
                'categories' => $pdo->query('SELECT id, name, label_discount_percent FROM categories WHERE status = 1 ORDER BY name')->fetchAll(),
                'brands' => $pdo->query('SELECT id, name FROM brands WHERE status = 1 ORDER BY name')->fetchAll(),
                'units' => $pdo->query('SELECT id, name, symbol, conversion_to_base FROM units WHERE status = 1 ORDER BY name')->fetchAll(),
                'retail_hike_percent' => ProductPricingService::hikePercent($pdo),
                'gst_enabled' => settings_get($pdo, 'gst_enabled', '1') === '1',
                'gst_inclusive' => settings_get($pdo, 'gst_inclusive_pricing', '0') === '1',
                'permissions' => [
                    'create' => Auth::hasPermission($pdo, 'products.create'),
                    'edit' => Auth::hasPermission($pdo, 'products.edit'),
                    'delete' => Auth::hasPermission($pdo, 'products.delete'),
                ],
            ],
        ]);
    }

    public function show(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'products.view');

        $id = (int) ($params['id'] ?? 0);
        $product = Product::find($pdo, $id);
        if (!$product) {
            $this->jsonResponse(['ok' => false, 'message' => 'Product not found.'], 404);
        }

        $unitRows = array_values(array_filter(
            Product::units($pdo, $id),
            static fn ($row) => (int) $row['is_base'] !== 1
        ));
        $product['unit_rows'] = $unitRows;

        $this->jsonResponse(['ok' => true, 'data' => $product]);
    }

    public function store(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'products.create');

        $body = $this->jsonBody();
        $values = $this->extractValues($body, $pdo, null);
        $values = $this->resolveBarcode($pdo, $values, 0);
        [$unitRows, $unitErrors] = $this->validateUnitRows(
            $pdo,
            is_array($body['unit_rows'] ?? null) ? $body['unit_rows'] : [],
            (int) $values['base_unit_id'],
            0,
            (string) $values['barcode'],
            (float) $values['purchase_price'],
            (float) $values['retail_price']
        );

        $errors = array_merge($this->validateProduct($pdo, $values, 0), $unitErrors);
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        try {
            $values['image_path'] = null;
            $id = Product::create($pdo, $values, Auth::id());
            Product::syncUnits($pdo, $id, $this->finalUnitRows($values, $unitRows));
            Barcode::assignMissingUnitBarcodes($pdo, $id);
            AuditLog::log($pdo, Auth::id(), 'create', 'products', (string) $id, 'Product created (React): ' . $values['name']);

            $this->jsonResponse([
                'ok' => true,
                'message' => 'Product created successfully.',
                'data' => Product::find($pdo, $id),
            ], 201);
        } catch (PDOException) {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Product could not be saved. Check duplicate SKU, barcode and unit mappings.',
            ], 422);
        }
    }

    public function update(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'products.edit');

        $id = (int) ($params['id'] ?? 0);
        $existing = Product::find($pdo, $id);
        if (!$existing) {
            $this->jsonResponse(['ok' => false, 'message' => 'Product not found.'], 404);
        }

        $body = $this->jsonBody();
        $values = $this->extractValues($body, $pdo, $existing);
        $values = $this->resolveBarcode($pdo, $values, $id);
        if (!Auth::hasPermission($pdo, 'settings.edit')) {
            $values['allow_negative_stock'] = (int) ($existing['allow_negative_stock'] ?? 1);
        }

        [$unitRows, $unitErrors] = $this->validateUnitRows(
            $pdo,
            is_array($body['unit_rows'] ?? null) ? $body['unit_rows'] : [],
            (int) $values['base_unit_id'],
            $id,
            (string) $values['barcode'],
            (float) $values['purchase_price'],
            (float) $values['retail_price']
        );

        $errors = array_merge($this->validateProduct($pdo, $values, $id), $unitErrors);
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        try {
            $imagePath = !empty($existing['image_path']) ? (string) $existing['image_path'] : null;
            Product::update($pdo, $id, $values, $imagePath);
            Product::syncUnits($pdo, $id, $this->finalUnitRows($values, $unitRows));
            Barcode::assignMissingUnitBarcodes($pdo, $id);
            AuditLog::log($pdo, Auth::id(), 'update', 'products', (string) $id, 'Product updated (React): ' . $values['name']);

            $this->jsonResponse([
                'ok' => true,
                'message' => 'Product updated successfully.',
                'data' => Product::find($pdo, $id),
            ]);
        } catch (PDOException) {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Product could not be updated. Check duplicate SKU, barcode and unit mappings.',
            ], 422);
        }
    }

    public function uploadImage(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'products.edit');

        $id = (int) ($params['id'] ?? 0);
        $existing = Product::find($pdo, $id);
        if (!$existing) {
            $this->jsonResponse(['ok' => false, 'message' => 'Product not found.'], 404);
        }

        $file = $_FILES['image'] ?? null;
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $this->jsonResponse(['ok' => false, 'message' => 'Select an image file to upload.'], 422);
        }
        if ((int) ($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $this->jsonResponse(['ok' => false, 'message' => 'Product image upload failed.'], 422);
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > 5 * 1024 * 1024) {
            $this->jsonResponse(['ok' => false, 'message' => 'Product image must be under 5 MB.'], 422);
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $tmpName !== '' ? (string) $finfo->file($tmpName) : '';
        $extMap = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];
        if (!isset($extMap[$mime])) {
            $this->jsonResponse(['ok' => false, 'message' => 'Product image must be JPG, PNG, GIF or WebP.'], 422);
        }

        $directory = dirname(__DIR__, 3) . '/public/assets/uploads/products';
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Could not create product uploads directory.'], 500);
        }

        $filename = 'prod_' . $id . '_' . bin2hex(random_bytes(8)) . '.' . $extMap[$mime];
        $target = $directory . '/' . $filename;
        if (!move_uploaded_file($tmpName, $target)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Could not store uploaded product image.'], 500);
        }
        @chmod($target, 0644);

        $newRelativePath = 'uploads/products/' . $filename;
        $oldPath = trim((string) ($existing['image_path'] ?? ''));

        $stmt = $pdo->prepare('UPDATE products SET image_path = ?, updated_at = NOW() WHERE id = ?');
        $stmt->execute([$newRelativePath, $id]);

        if ($oldPath !== '' && str_starts_with($oldPath, 'uploads/products/')) {
            $oldFull = dirname(__DIR__, 3) . '/public/assets/' . ltrim($oldPath, '/');
            if (is_file($oldFull) && realpath($oldFull) !== realpath($target)) {
                @unlink($oldFull);
            }
        }

        AuditLog::log($pdo, Auth::id(), 'update', 'products', (string) $id, 'Product image uploaded (React): ' . (string) $existing['name']);

        $this->jsonResponse([
            'ok' => true,
            'message' => 'Product image uploaded successfully.',
            'image_path' => $newRelativePath,
            'data' => Product::find($pdo, $id),
        ]);
    }

    public function delete(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'products.delete');

        $id = (int) ($params['id'] ?? 0);
        $product = Product::find($pdo, $id);
        if (!$product) {
            $this->jsonResponse(['ok' => false, 'message' => 'Product not found.'], 404);
        }

        if (Product::usageCount($pdo, $id) > 0) {
            Product::archive($pdo, $id);
            AuditLog::log($pdo, Auth::id(), 'archive', 'products', (string) $id, 'Product archived (React): ' . $product['name']);
            $this->jsonResponse([
                'ok' => true,
                'archived' => true,
                'message' => 'Product has transaction history, so it was archived instead of deleted.',
            ]);
        }

        try {
            Product::delete($pdo, $id);
            AuditLog::log($pdo, Auth::id(), 'delete', 'products', (string) $id, 'Product deleted (React): ' . $product['name']);
            $this->jsonResponse([
                'ok' => true,
                'archived' => false,
                'message' => 'Product deleted successfully.',
            ]);
        } catch (PDOException) {
            $this->jsonResponse(['ok' => false, 'message' => 'Product could not be deleted.'], 422);
        }
    }

    /** @param array<string,mixed> $body @param ?array<string,mixed> $existing @return array<string,mixed> */
    private function extractValues(array $body, PDO $pdo, ?array $existing): array
    {
        $values = [
            'name' => trim((string) ($body['name'] ?? '')),
            'sku' => trim((string) ($body['sku'] ?? '')),
            'barcode_mode' => trim((string) ($body['barcode_mode'] ?? 'auto')),
            'barcode' => trim((string) ($body['barcode'] ?? '')),
            'category_id' => (int) ($body['category_id'] ?? 0),
            'brand_id' => (int) ($body['brand_id'] ?? 0),
            'country_origin' => trim((string) ($body['country_origin'] ?? '')),
            'hsn_code' => trim((string) ($body['hsn_code'] ?? '')),
            'gst_percent' => trim((string) ($body['gst_percent'] ?? '5')),
            'base_unit_id' => (int) ($body['base_unit_id'] ?? 1),
            'purchase_price' => trim((string) ($body['purchase_price'] ?? '0')),
            'retail_price' => trim((string) ($body['retail_price'] ?? '0')),
            'retail_price_manual' => !empty($body['retail_price_manual']) ? '1' : '0',
            'wholesale_price' => trim((string) ($body['wholesale_price'] ?? '0')),
            'mrp' => trim((string) ($body['mrp'] ?? '0')),
            'min_stock' => trim((string) ($body['min_stock'] ?? '0')),
            'max_stock' => trim((string) ($body['max_stock'] ?? '0')),
            'allow_negative_stock' => isset($body['allow_negative_stock']) ? ((int) $body['allow_negative_stock'] ? 1 : 0) : 1,
            'label_discount_percent' => trim((string) ($body['label_discount_percent'] ?? '0')),
            'best_before' => trim((string) ($body['best_before'] ?? '')),
            'best_before_alert_days' => trim((string) ($body['best_before_alert_days'] ?? '')),
            'description' => trim((string) ($body['description'] ?? '')),
            'status' => isset($body['status']) ? ((int) $body['status'] ? 1 : 0) : 1,
        ];

        $previousPurchase = $existing !== null ? (float) ($existing['purchase_price'] ?? 0) : null;
        return ProductPricingService::normalizeProductPrices($values, $pdo, $previousPurchase);
    }

    /** @param array<string,mixed> $values @return array<string,mixed> */
    private function resolveBarcode(PDO $pdo, array $values, int $productId): array
    {
        if ($values['barcode_mode'] === 'auto' && $values['barcode'] === '') {
            $values['barcode'] = Product::generateBarcode($pdo, $productId);
        }
        return $values;
    }

    /** @param array<string,mixed> $values @return array<int,string> */
    private function validateProduct(PDO $pdo, array $values, int $productId): array
    {
        $validator = (new Validator())
            ->required($values, 'name', 'Product name')
            ->unique($pdo, 'products', 'name', (string) $values['name'], 'Product name', $productId)
            ->inArray((string) $values['status'], [0, 1], 'Status');

        if ($values['barcode_mode'] === 'custom' && (string) $values['barcode'] === '') {
            $validator->add('Enter a custom barcode or choose auto assign.');
        }
        if ((string) $values['sku'] !== '') {
            $validator->unique($pdo, 'products', 'sku', (string) $values['sku'], 'SKU', $productId);
        }
        if ((string) $values['barcode'] !== '' && Product::barcodeInUse($pdo, (string) $values['barcode'], $productId)) {
            $validator->add('Barcode is already assigned to another product or unit.');
        }
        if ((int) $values['base_unit_id'] < 1 || !Unit::find($pdo, (int) $values['base_unit_id'])) {
            $validator->add('Select a valid base unit.');
        }
        if ((int) $values['category_id'] > 0 && !Category::find($pdo, (int) $values['category_id'])) {
            $validator->add('Selected category does not exist.');
        }
        if ((int) $values['brand_id'] > 0 && !Brand::find($pdo, (int) $values['brand_id'])) {
            $validator->add('Selected brand does not exist.');
        }
        foreach (['purchase_price', 'retail_price', 'wholesale_price', 'mrp', 'min_stock', 'max_stock'] as $field) {
            $validator->numeric((string) $values[$field], ucfirst(str_replace('_', ' ', $field)));
        }
        $validator->numeric((string) $values['gst_percent'], 'GST percent')
            ->numeric((string) $values['label_discount_percent'], 'Label discount');
        if ((float) $values['gst_percent'] > 100) {
            $validator->add('GST percent cannot exceed 100.');
        }
        if ((float) $values['label_discount_percent'] > 100) {
            $validator->add('Label discount cannot exceed 100.');
        }
        if ((float) $values['max_stock'] > 0 && (float) $values['max_stock'] < (float) $values['min_stock']) {
            $validator->add('Maximum stock cannot be lower than minimum stock.');
        }

        return $validator->errors();
    }

    /**
     * @param array<int,mixed> $rawRows
     * @return array{0:array<int,array<string,mixed>>,1:array<int,string>}
     */
    private function validateUnitRows(
        PDO $pdo,
        array $rawRows,
        int $baseUnitId,
        int $productId,
        string $baseBarcode,
        float $basePurchasePrice,
        float $baseRetailPrice
    ): array {
        $clean = [];
        $errors = [];
        $seenUnits = [];
        $seenBarcodes = $baseBarcode !== '' ? [$baseBarcode => true] : [];

        foreach ($rawRows as $index => $row) {
            if (!is_array($row)) {
                continue;
            }
            $unitId = (int) ($row['unit_id'] ?? 0);
            if ($unitId < 1) {
                continue;
            }
            $label = 'Unit row ' . ($index + 1);
            if ($unitId === $baseUnitId) {
                $errors[] = $label . ': the base unit is saved automatically; choose another unit.';
                continue;
            }
            if (!Unit::find($pdo, $unitId)) {
                $errors[] = $label . ': selected unit does not exist.';
                continue;
            }
            if (isset($seenUnits[$unitId])) {
                $errors[] = $label . ': this unit is already listed.';
                continue;
            }
            $seenUnits[$unitId] = true;

            $derived = UnitConversionService::derivePackValues($pdo, $baseUnitId, $unitId, $basePurchasePrice, $baseRetailPrice);
            $conv = trim((string) ($row['conversion_factor'] ?? ($derived['conversion_factor'] ?? '')));
            $purchase = trim((string) ($row['purchase_price'] ?? ($derived['purchase_price'] ?? '')));
            $selling = trim((string) ($row['selling_price'] ?? ($derived['selling_price'] ?? '')));
            $barcode = trim((string) ($row['barcode'] ?? ''));

            if (!is_numeric($conv) || (float) $conv <= 0) {
                $errors[] = $label . ': conversion factor must be greater than zero.';
            }
            if (!is_numeric($purchase) || (float) $purchase < 0) {
                $errors[] = $label . ': purchase price must be zero or more.';
            }
            if (!is_numeric($selling) || (float) $selling < 0) {
                $errors[] = $label . ': selling price must be zero or more.';
            }
            if ($barcode !== '') {
                if (isset($seenBarcodes[$barcode]) || Product::barcodeInUse($pdo, $barcode, $productId)) {
                    $errors[] = $label . ': barcode is already in use.';
                }
                $seenBarcodes[$barcode] = true;
            }

            $clean[] = [
                'unit_id' => $unitId,
                'conversion_factor' => $conv,
                'purchase_price' => $purchase,
                'selling_price' => $selling,
                'barcode' => $barcode,
                'status' => isset($row['status']) ? ((int) $row['status'] ? 1 : 0) : 1,
                'is_base' => 0,
            ];
        }

        return [$clean, $errors];
    }

    /**
     * @param array<string,mixed> $values
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private function finalUnitRows(array $values, array $rows): array
    {
        return array_merge([[
            'unit_id' => (int) $values['base_unit_id'],
            'conversion_factor' => 1,
            'is_base' => 1,
            'purchase_price' => $values['purchase_price'],
            'selling_price' => $values['retail_price'],
            'barcode' => (string) $values['barcode'],
            'status' => 1,
        ]], $rows);
    }
}
