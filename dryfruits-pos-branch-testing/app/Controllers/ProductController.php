<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Barcode;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Services\ProductPricingService;
use App\Services\ProductService;
use App\Services\UnitConversionService;
use App\Validators\Validator;
use PDOException;

final class ProductController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'products.view');
        $this->view('products/index', $this->pageData($pdo, 'Products', 'products', [
            'rows' => Product::all($pdo),
            'shop' => $pdo->query('SELECT * FROM shop_settings WHERE id = 1')->fetch() ?: [],
            'gstEnabled' => settings_get($pdo, 'gst_enabled', '1') === '1',
            'gstInclusive' => settings_get($pdo, 'gst_inclusive_pricing', '0') === '1',
            'canWhatsappSend' => Auth::hasPermission($pdo, 'whatsapp.send'),
        ]));
    }

    /** AJAX product creation used by Purchase and POS bill screens. */
    public function quickStore(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $source = (string) $request->input('source', 'purchase');
        if (!in_array($source, ['purchase', 'sales'], true)) {
            $source = 'purchase';
        }
        $this->authorize($pdo, $source === 'sales' ? 'pos.create' : 'purchases.create');

        $productId = (int) $request->input('product_id', 0);
        $this->authorize($pdo, $productId > 0 ? 'products.edit' : 'products.create');

        $input = $_POST;
        $input['customer_id'] = (int) $request->input('customer_id', 0);
        $input['sale_type'] = (string) $request->input('sale_type', 'retail');
        $payload = ProductService::quickCreate(
            $pdo,
            $input,
            Auth::id() ?? 0,
            $source,
            Auth::hasPermission($pdo, 'products.create'),
            Auth::hasPermission($pdo, 'products.edit'),
            Auth::hasPermission($pdo, 'settings.edit')
        );
        $this->jsonResponse($payload, ($payload['ok'] ?? false) ? 200 : 422);
    }

    /** AJAX autocomplete used by both compact bill screens. */
    public function search(Request $request): void
    {
        $pdo = $this->db();
        $context = (string) $request->input('context', 'purchase');
        if (!in_array($context, ['purchase', 'sales'], true)) {
            $context = 'purchase';
        }
        $this->authorize($pdo, $context === 'sales' ? 'pos.create' : 'purchases.create');
        $this->jsonResponse([
            'items' => ProductService::search(
                $pdo,
                (string) $request->input('q', ''),
                $context,
                (int) $request->input('customer_id', 0),
                (string) $request->input('sale_type', 'retail')
            ),
        ]);
    }

    /** Product detail used by bill rows to refresh unit and price options. */
    public function detail(Request $request, array $params): void
    {
        $pdo = $this->db();
        $context = (string) $request->input('context', 'purchase');
        $context = in_array($context, ['purchase', 'sales'], true) ? $context : 'purchase';
        $this->authorize($pdo, $context === 'sales' ? 'pos.create' : 'purchases.create');
        $payload = ProductService::detail(
            $pdo,
            (int) ($params['id'] ?? 0),
            $context,
            (int) $request->input('customer_id', 0),
            (string) $request->input('sale_type', 'retail')
        );
        $this->jsonResponse($payload, $payload === [] ? 404 : 200);
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'products.create');
        $values = [
            'status' => 1,
            'gst_percent' => 5,
            'base_unit_id' => 1,
            'min_stock' => 0,
            'max_stock' => 0,
            'barcode_mode' => 'auto',
            '_unit_rows' => [],
        ];
        $this->renderForm($pdo, $values, [], 'products', false);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'products.create');

        $values = $this->resolveBarcode($pdo, $this->values($request, $pdo));
        $values['_unit_rows'] = $this->postedUnitRows($request);
        [$unitRows, $unitErrors] = $this->validateUnitRows(
            $pdo,
            $values['_unit_rows'],
            (int) $values['base_unit_id'],
            0,
            (string) $values['barcode'],
            (float) $values['purchase_price'],
            (float) $values['retail_price']
        );

        $validator = (new Validator())
            ->required($values, 'name', 'Product name')
            ->unique($pdo, 'products', 'name', (string) $values['name'], 'Product name')
            ->inArray((string) $values['status'], [0, 1], 'Status');

        if ($values['barcode_mode'] === 'custom' && (string) $values['barcode'] === '') {
            $validator->add('Enter a custom barcode or choose auto assign.');
        }
        if ((string) $values['sku'] !== '') {
            $validator->unique($pdo, 'products', 'sku', (string) $values['sku'], 'SKU');
        }
        if ((string) $values['barcode'] !== '' && Product::barcodeInUse($pdo, (string) $values['barcode'])) {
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
        if ((string) $values['best_before'] !== '' && !$this->validDate((string) $values['best_before'])) {
            $validator->add('Enter a valid best-before date.');
        }
        $alertDays = trim((string) ($values['best_before_alert_days'] ?? ''));
        if ($alertDays !== '' && (!ctype_digit($alertDays) || (int) $alertDays < 1 || (int) $alertDays > 365)) {
            $validator->add('Best-before alert days must be blank or a number between 1 and 365.');
        }
        if ((float) $values['max_stock'] > 0 && (float) $values['max_stock'] < (float) $values['min_stock']) {
            $validator->add('Maximum stock cannot be lower than minimum stock.');
        }

        [$uploadedPath, $uploadError] = $this->handleImage();
        if ($uploadError !== '') {
            $validator->add($uploadError);
        }

        $errors = array_merge($validator->errors(), $unitErrors);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors, 'products', false);
            return;
        }

        try {
            $values['image_path'] = $uploadedPath;
            $id = Product::create($pdo, $values, Auth::id());
            Product::syncUnits($pdo, $id, $this->finalUnitRows($values, $unitRows));
            Barcode::assignMissingUnitBarcodes($pdo, $id);
            AuditLog::log($pdo, Auth::id(), 'create', 'products', (string) $id, 'Product created: ' . $values['name']);
            flash('Product created successfully.');
            $this->redirect('products');
        } catch (PDOException $exception) {
            if ($uploadedPath !== null) {
                $this->deleteImage($uploadedPath);
            }
            $this->renderForm($pdo, $values, ['Product could not be saved. Check duplicate SKU, barcode and unit mappings.'], 'products', false);
        }
    }

    public function edit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'products.edit');
        $id = (int) $params['id'];
        $product = Product::find($pdo, $id);
        if (!$product) {
            $this->redirect('products');
        }

        $unitRows = array_values(array_filter(
            Product::units($pdo, $id),
            static fn($row) => (int) $row['is_base'] !== 1
        ));
        $product['_unit_rows'] = $unitRows;
        $this->renderForm($pdo, $product, [], 'products/' . $id . '/edit', true, $id);
    }

    public function update(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'products.edit');
        $id = (int) $params['id'];
        $existing = Product::find($pdo, $id);
        if (!$existing) {
            $this->redirect('products');
        }

        $values = $this->resolveBarcode($pdo, $this->values($request, $pdo, $existing), $id);
        if (!Auth::hasPermission($pdo, 'settings.edit')) {
            $values['allow_negative_stock'] = (int) ($existing['allow_negative_stock'] ?? 1);
        }
        $values['image_path'] = (string) $request->input('existing_image_path', '');
        $values['_unit_rows'] = $this->postedUnitRows($request);
        [$unitRows, $unitErrors] = $this->validateUnitRows(
            $pdo,
            $values['_unit_rows'],
            (int) $values['base_unit_id'],
            $id,
            (string) $values['barcode'],
            (float) $values['purchase_price'],
            (float) $values['retail_price']
        );

        $validator = (new Validator())
            ->required($values, 'name', 'Product name')
            ->unique($pdo, 'products', 'name', (string) $values['name'], 'Product name', $id)
            ->inArray((string) $values['status'], [0, 1], 'Status');

        if ($values['barcode_mode'] === 'custom' && (string) $values['barcode'] === '') {
            $validator->add('Enter a custom barcode or choose auto assign.');
        }
        if ((string) $values['sku'] !== '') {
            $validator->unique($pdo, 'products', 'sku', (string) $values['sku'], 'SKU', $id);
        }
        if ((string) $values['barcode'] !== '' && Product::barcodeInUse($pdo, (string) $values['barcode'], $id)) {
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
        if ((string) $values['best_before'] !== '' && !$this->validDate((string) $values['best_before'])) {
            $validator->add('Enter a valid best-before date.');
        }
        $alertDays = trim((string) ($values['best_before_alert_days'] ?? ''));
        if ($alertDays !== '' && (!ctype_digit($alertDays) || (int) $alertDays < 1 || (int) $alertDays > 365)) {
            $validator->add('Best-before alert days must be blank or a number between 1 and 365.');
        }
        if ((float) $values['max_stock'] > 0 && (float) $values['max_stock'] < (float) $values['min_stock']) {
            $validator->add('Maximum stock cannot be lower than minimum stock.');
        }

        [$uploadedPath, $uploadError] = $this->handleImage();
        if ($uploadError !== '') {
            $validator->add($uploadError);
        }

        $errors = array_merge($validator->errors(), $unitErrors);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors, 'products/' . $id . '/edit', true, $id);
            return;
        }

        $finalPath = $uploadedPath ?? ($values['image_path'] !== '' ? $values['image_path'] : null);
        try {
            Product::update($pdo, $id, $values, $finalPath);
            Product::syncUnits($pdo, $id, $this->finalUnitRows($values, $unitRows));
            Barcode::assignMissingUnitBarcodes($pdo, $id);
            if ($uploadedPath !== null && $existing['image_path'] && $existing['image_path'] !== $uploadedPath) {
                $this->deleteImage((string) $existing['image_path']);
            }
            AuditLog::log($pdo, Auth::id(), 'update', 'products', (string) $id, 'Product updated: ' . $values['name']);
            flash('Product updated successfully.');
            $this->redirect('products');
        } catch (PDOException $exception) {
            error_log('Product update failed for id ' . $id . ': ' . $exception->getMessage());
            if ($uploadedPath !== null) {
                $this->deleteImage($uploadedPath);
            }
            $this->renderForm($pdo, $values, ['Product could not be updated. Check duplicate SKU, barcode and unit mappings.'], 'products/' . $id . '/edit', true, $id);
        }
    }

    public function delete(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'products.delete');
        $id = (int) $params['id'];
        $product = Product::find($pdo, $id);
        if (!$product) {
            $this->redirect('products');
        }

        if (Product::usageCount($pdo, $id) > 0) {
            Product::archive($pdo, $id);
            AuditLog::log($pdo, Auth::id(), 'archive', 'products', (string) $id, 'Product archived because it has transaction history: ' . $product['name']);
            flash('Product has transaction history, so it was archived instead of deleted.');
        } else {
            try {
                Product::delete($pdo, $id);
                if (!empty($product['image_path'])) {
                    $this->deleteImage((string) $product['image_path']);
                }
                AuditLog::log($pdo, Auth::id(), 'delete', 'products', (string) $id, 'Product deleted: ' . $product['name']);
                flash('Product deleted successfully.');
            } catch (PDOException) {
                flash('Product could not be deleted.', 'error');
            }
        }
        $this->redirect('products');
    }

    /** @return array<string,mixed> */
    private function values(Request $request, ?\PDO $pdo = null, ?array $existing = null): array
    {
        $values = [
            'name' => trim((string) $request->input('name', '')),
            'sku' => trim((string) $request->input('sku', '')),
            'barcode_mode' => trim((string) $request->input('barcode_mode', '')),
            'barcode' => trim((string) $request->input('barcode', '')),
            'category_id' => (int) $request->input('category_id', 0),
            'brand_id' => (int) $request->input('brand_id', 0),
            'country_origin' => trim((string) $request->input('country_origin', '')),
            'hsn_code' => trim((string) $request->input('hsn_code', '')),
            'item_type' => trim((string) $request->input('item_type', 'product')),
            'allow_negative_stock' => (int) $request->input('allow_negative_stock', 1),
            'gst_percent' => trim((string) $request->input('gst_percent', '0')),
            'base_unit_id' => (int) $request->input('base_unit_id', 0),
            'purchase_price' => trim((string) $request->input('purchase_price', '0')),
            'retail_price' => trim((string) $request->input('retail_price', '0')),
            'retail_price_manual' => (string) $request->input('retail_price_manual', '0') === '1' ? '1' : '0',
            'wholesale_price' => trim((string) $request->input('wholesale_price', '0')),
            'mrp' => trim((string) $request->input('mrp', '0')),
            'min_stock' => trim((string) $request->input('min_stock', '0')),
            'max_stock' => trim((string) $request->input('max_stock', '0')),
            'label_discount_percent' => trim((string) $request->input('label_discount_percent', '0')),
            'best_before' => trim((string) $request->input('best_before', '')),
            'best_before_alert_days' => trim((string) $request->input('best_before_alert_days', '')),
            'description' => trim((string) $request->input('description', '')),
            'status' => (int) $request->input('status', 1),
        ];
        $previousPurchase = $existing === null ? null : (float) ($existing['purchase_price'] ?? 0);
        return ProductPricingService::normalizeProductPrices($values, $pdo, $previousPurchase);
    }

    /** @param array<string,mixed> $values @return array<string,mixed> */
    private function resolveBarcode(\PDO $pdo, array $values, int $excludeProductId = 0): array
    {
        $mode = $this->barcodeMode($values);
        $values['barcode_mode'] = $mode;
        if ($mode === 'auto') {
            $values['barcode'] = Product::generateBarcode($pdo, $excludeProductId);
        }
        return $values;
    }

    /** @param array<string,mixed> $values */
    private function barcodeMode(array $values): string
    {
        $mode = (string) ($values['barcode_mode'] ?? '');
        if ($mode === 'auto' || $mode === 'custom') {
            return $mode;
        }
        return (string) ($values['barcode'] ?? '') === '' ? 'auto' : 'custom';
    }

    private function validDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value));
        return checkdate($month, $day, $year);
    }

    /** @return array<int,array<string,mixed>> */
    private function postedUnitRows(Request $request): array
    {
        $raw = $request->input('units', []);
        if (!is_array($raw)) {
            return [];
        }
        $rows = [];
        foreach ($raw as $row) {
            if (!is_array($row) || (int) ($row['unit_id'] ?? 0) < 1) {
                continue;
            }
            $rows[] = [
                'unit_id' => (int) $row['unit_id'],
                'conversion_factor' => trim((string) ($row['conversion_factor'] ?? '')),
                'purchase_price' => trim((string) ($row['purchase_price'] ?? '')),
                'selling_price' => trim((string) ($row['selling_price'] ?? '')),
                'barcode' => trim((string) ($row['barcode'] ?? '')),
                'status' => (int) ($row['status'] ?? 1),
            ];
        }
        return $rows;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array{0:array<int,array<string,mixed>>,1:array<int,string>}
     */
    private function validateUnitRows(
        \PDO $pdo,
        array $rows,
        int $baseUnitId,
        int $productId = 0,
        string $productBarcode = '',
        float $basePurchasePrice = 0,
        float $baseRetailPrice = 0
    ): array
    {
        $clean = [];
        $errors = [];
        $seenUnits = [];
        $seenBarcodes = $productBarcode !== '' ? [$productBarcode => true] : [];

        foreach ($rows as $index => $row) {
            $label = 'Unit row ' . ($index + 1);
            $unitId = (int) $row['unit_id'];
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

            $derived = UnitConversionService::derivePackValues(
                $pdo,
                $baseUnitId,
                $unitId,
                $basePurchasePrice,
                $baseRetailPrice
            );
            if ($derived !== null) {
                foreach ($derived as $field => $value) {
                    if (trim((string) ($row[$field] ?? '')) === '') {
                        $row[$field] = $value;
                    }
                }
            }

            if (!is_numeric($row['conversion_factor']) || (float) $row['conversion_factor'] <= 0) {
                $errors[] = $label . ': conversion factor must be greater than zero.';
            }
            foreach (['purchase_price', 'selling_price'] as $field) {
                if (!is_numeric($row[$field]) || (float) $row[$field] < 0) {
                    $errors[] = $label . ': ' . str_replace('_', ' ', $field) . ' must be zero or more.';
                }
            }

            $barcode = (string) $row['barcode'];
            if ($barcode !== '') {
                if (isset($seenBarcodes[$barcode])) {
                    $errors[] = $label . ': barcode is duplicated in this product or matches the product barcode.';
                }
                $seenBarcodes[$barcode] = true;
                if (Product::barcodeInUse($pdo, $barcode, $productId)) {
                    $errors[] = $label . ': barcode is already assigned to another product or unit.';
                }
            }

            $clean[] = [
                'unit_id' => $unitId,
                'conversion_factor' => $row['conversion_factor'],
                'purchase_price' => $row['purchase_price'],
                'selling_price' => $row['selling_price'],
                'barcode' => $barcode,
                'status' => (int) $row['status'],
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
        $baseBarcode = (string) $values['barcode'];

        $final = [[
            'unit_id' => (int) $values['base_unit_id'],
            'conversion_factor' => 1,
            'is_base' => 1,
            'purchase_price' => $values['purchase_price'],
            'selling_price' => $values['retail_price'],
            'barcode' => $baseBarcode,
            'status' => 1,
        ]];

        return array_merge($final, $rows);
    }

    /** @return array{0:?string,1:string} */
    private function handleImage(): array
    {
        if (!isset($_FILES['image']) || (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [null, ''];
        }
        if ((int) $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            return [null, 'Image upload failed. Please try a smaller JPG, PNG, GIF or WebP file.'];
        }
        if ((int) $_FILES['image']['size'] > 2 * 1024 * 1024) {
            return [null, 'Product image must be 2 MB or smaller.'];
        }

        $tmp = (string) $_FILES['image']['tmp_name'];
        $info = @getimagesize($tmp);
        if ($info === false) {
            return [null, 'Uploaded file is not a valid image.'];
        }

        $extension = match ((int) ($info[2] ?? 0)) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_GIF => 'gif',
            IMAGETYPE_WEBP => 'webp',
            default => '',
        };
        if ($extension === '') {
            return [null, 'Only JPG, PNG, GIF and WebP images are allowed.'];
        }

        $directory = dirname(__DIR__, 2) . '/public/assets/uploads/products';
        if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
            return [null, 'Upload directory could not be created.'];
        }

        $filename = 'product_' . bin2hex(random_bytes(10)) . '.' . $extension;
        if (!move_uploaded_file($tmp, $directory . '/' . $filename)) {
            return [null, 'Uploaded image could not be stored.'];
        }
        return ['uploads/products/' . $filename, ''];
    }

    private function deleteImage(string $path): void
    {
        $full = dirname(__DIR__, 2) . '/public/assets/' . ltrim($path, '/');
        if (is_file($full)) {
            @unlink($full);
        }
    }

    private function renderForm(\PDO $pdo, array $values, array $errors, string $action, bool $isEdit, int $excludeId = 0): void
    {
        $this->view('products/form', $this->pageData($pdo, $isEdit ? 'Edit Product' : 'New Product', 'products', [
            'row' => $values,
            'errors' => $errors,
            'categories' => Category::all($pdo),
            'brands' => Brand::all($pdo),
            'units' => Unit::active($pdo),
            'unitRows' => $values['_unit_rows'] ?? [],
            'barcodeMode' => $this->barcodeMode($values),
            'formAction' => $action,
            'isEdit' => $isEdit,
            'excludeId' => $excludeId,
            'canManageNegativeStock' => Auth::hasPermission($pdo, 'settings.edit'),
            'retailHikePercent' => ProductPricingService::hikePercent($pdo),
        ]));
    }


}
