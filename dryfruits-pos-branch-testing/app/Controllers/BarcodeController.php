<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Barcode;
use App\Models\Product;
use PDOException;
use Picqer\Barcode\BarcodeGeneratorSVG;
use RuntimeException;

final class BarcodeController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'barcodes.view');
        $rows = Barcode::managementRows($pdo);
        $missingUnitCount = 0;
        foreach ($rows as $row) {
            if ($row['scope'] === 'unit' && trim((string) ($row['barcode'] ?? '')) === '') {
                $missingUnitCount++;
            }
        }
        $this->view('barcodes/index', $this->pageData($pdo, 'Barcode Management', 'barcodes', [
            'rows' => $rows,
            'targetCount' => count(Barcode::targets($pdo)),
            'missingUnitCount' => $missingUnitCount,
            'gstEnabled' => settings_get($pdo, 'gst_enabled', '1') === '1',
            'gstInclusive' => settings_get($pdo, 'gst_inclusive_pricing', '0') === '1',
            'defaultCopies' => max(1, min(50, (int) Barcode::labelSettings($pdo)['barcode_label_copies'])),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'barcodes.create');
        $this->renderForm($pdo, [
            'target' => '',
            'barcode_mode' => 'auto',
            'barcode' => '',
        ], []);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'barcodes.create');

        [$values, $errors, $barcode, $scope, $targetId, $productName, $unitLabel] = $this->prepareAssignment($request);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors);
            return;
        }

        try {
            Barcode::assign($pdo, $scope, $targetId, $barcode);
            AuditLog::log(
                $pdo,
                Auth::id(),
                'assign',
                'barcodes',
                $scope . ':' . $targetId,
                'Assigned barcode ' . $barcode . ' to ' . $productName . ' (' . $unitLabel . ')'
            );
            flash('Barcode assigned successfully: ' . $barcode);
            $this->redirect('barcodes');
        } catch (PDOException) {
            $this->renderForm($pdo, $values, ['Barcode could not be saved. Check that it is not already in use.']);
        }
    }

    public function saveRow(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'barcodes.create');

        [$values, $errors, $barcode, $scope, $targetId, $productName, $unitLabel] = $this->prepareAssignment($request);
        if ($errors !== []) {
            flash(implode(' ', $errors), 'error');
            $this->redirect('barcodes');
            return;
        }

        try {
            Barcode::assign($pdo, $scope, $targetId, $barcode);
            AuditLog::log(
                $pdo,
                Auth::id(),
                'assign',
                'barcodes',
                $scope . ':' . $targetId,
                'Updated barcode ' . $barcode . ' for ' . $productName . ' (' . $unitLabel . ')'
            );
            flash('Barcode saved successfully: ' . $barcode);
        } catch (PDOException) {
            flash('Barcode could not be saved. Check that it is not already in use.', 'error');
        }
        $this->redirect('barcodes');
    }

    public function autoAssignUnits(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'barcodes.create');
        $count = Barcode::assignMissingUnitBarcodes($pdo);
        AuditLog::log(
            $pdo,
            Auth::id(),
            'assign',
            'barcodes',
            'unit:auto',
            'Auto-assigned ' . $count . ' missing additional-unit barcode(s)'
        );
        flash($count > 0
            ? 'Generated ' . $count . ' additional-unit barcode(s).'
            : 'All additional units already have a barcode.');
        $this->redirect('barcodes');
    }

    public function clearProduct(Request $request, array $params): void
    {
        $this->clear($request, 'product', (int) $params['id']);
    }

    public function clearUnit(Request $request, array $params): void
    {
        $this->clear($request, 'unit', (int) $params['id']);
    }

    public function print(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'barcodes.print');
        $selected = $request->input('ids', []);
        if (!is_array($selected)) {
            $selected = [];
        }
        $selected = array_values(array_map('strval', $selected));
        $requestedCopies = $request->input('copies', []);
        if (!is_array($requestedCopies)) {
            $requestedCopies = [];
        }

        $rows = [];
        foreach (Barcode::all($pdo) as $row) {
            $key = $row['scope'] . ':' . $row['target_id'];
            if ($selected === [] || in_array($key, $selected, true)) {
                $rows[] = $row;
            }
        }

        $settings = Barcode::labelSettings($pdo);
        $gstEnabled = settings_get($pdo, 'gst_enabled', '1') === '1';
        $gstInclusive = settings_get($pdo, 'gst_inclusive_pricing', '0') === '1';
        $defaultCopies = max(1, min(50, (int) $settings['barcode_label_copies']));
        $totalLabels = 0;
        $labels = [];
        foreach ($rows as $row) {
            $key = $row['scope'] . ':' . $row['target_id'];
            $copiesForRow = isset($requestedCopies[$key])
                ? max(1, min(500, (int) $requestedCopies[$key]))
                : $defaultCopies;
            $totalLabels += $copiesForRow;
            $barcode = (string) $row['barcode'];
            $type = $this->symbology($settings['barcode_symbology'], $barcode);
            try {
                $generator = new BarcodeGeneratorSVG();
                $svg = $generator->getBarcode($barcode, $type, 1.2, 24);
            } catch (\Throwable) {
                $generator = new BarcodeGeneratorSVG();
                $svg = $generator->getBarcode($barcode, BarcodeGeneratorSVG::TYPE_CODE_128, 1.2, 24);
            }

            $gstRate = $gstEnabled ? (float) ($row['gst_percent'] ?? 0) : 0;
            $gstFactor = ($gstEnabled && !$gstInclusive) ? 1 + $gstRate / 100 : 1;
            $rawSalePrice = round((float) ($row['retail_price'] ?? 0) * $gstFactor, 2);
            $salePrice = (int) round($rawSalePrice, 0, PHP_ROUND_HALF_UP);
            $basePrice = (int) round((float) ($row['retail_price'] ?? 0), 0, PHP_ROUND_HALF_UP);
            $itemDiscount = round((float) ($row['label_discount_percent'] ?? 0), 2);
            $categoryDiscount = round((float) ($row['category_discount_percent'] ?? 0), 2);
            $discount = $itemDiscount > 0 ? $itemDiscount : $categoryDiscount;
            $discountSource = $itemDiscount > 0 ? 'item' : ($categoryDiscount > 0 ? 'category' : '');
            if ($discount < 0) {
                $discount = 0.0;
            }
            if ($discount > 100) {
                $discount = 100.0;
            }
            $offerPrice = $discount > 0
                ? (int) round($rawSalePrice * (1 - $discount / 100), 0, PHP_ROUND_HALF_UP)
                : null;

            $labels[] = [
                'row' => $row,
                'copies' => $copiesForRow,
                'svg' => $svg,
                'company' => trim((string) ($row['company_name'] ?? '')) !== ''
                    ? trim((string) $row['company_name'])
                    : 'Sri Raani Dry Fruits Traders',
                'item_name' => $this->labelItemName($row),
                'sale_price' => $salePrice,
                'base_price' => $basePrice,
                'gst_percent' => $gstRate,
                'discount_percent' => $discount,
                'discount_source' => $discountSource,
                'offer_price' => $offerPrice,
                'best_before' => $this->labelDate($row['best_before'] ?? null),
            ];
        }

        $size = explode('x', strtolower((string) $settings['barcode_label_size']));
        $labelWidth = max(30, min(100, (int) ($size[0] ?? 50)));
        $labelHeight = max(15, min(60, (int) ($size[1] ?? 25)));
        $this->view('barcodes/print', $this->pageData($pdo, 'Barcode Labels', 'barcodes', [
            'labels' => $labels,
            'labelWidth' => $labelWidth,
            'labelHeight' => $labelHeight,
            'totalLabels' => $totalLabels,
            'settings' => $settings,
        ]), 'print');
    }

    /**
     * Shared validation for the assignment form and inline barcode editing.
     *
     * @return array{0:array<string,string>,1:array<int,string>,2:string,3:string,4:int,5:string,6:string}
     */
    private function prepareAssignment(Request $request): array
    {
        $pdo = $this->db();
        $target = trim((string) $request->input('target', ''));
        $mode = trim((string) $request->input('barcode_mode', 'auto'));
        $barcode = trim((string) $request->input('barcode', ''));
        $values = [
            'target' => $target,
            'barcode_mode' => $mode === 'custom' ? 'custom' : 'auto',
            'barcode' => $barcode,
        ];

        [$scope, $targetId, $productId, $productName, $unitLabel] = $this->resolveTarget($target);
        $errors = [];
        if ($scope === '') {
            $errors[] = 'Select a product or unit barcode target.';
        }
        if ($values['barcode_mode'] === 'custom' && $barcode === '') {
            $errors[] = 'Enter a custom barcode or choose auto assign.';
        }
        if ($barcode !== '' && preg_match('/^[A-Za-z0-9._-]{1,80}$/', $barcode) !== 1) {
            $errors[] = 'Barcode may contain letters, numbers, dots, hyphens and underscores only.';
        }

        if ($errors === []) {
            if ($values['barcode_mode'] === 'auto') {
                $barcode = $this->uniqueGeneratedBarcode($pdo, $scope, $targetId, $productId);
            } elseif (Barcode::inUse($pdo, $barcode, $scope, $targetId, $productId)) {
                $errors[] = 'Barcode is already assigned to another product or unit.';
            }
        }

        return [$values, $errors, $barcode, $scope, $targetId, $productName, $unitLabel];
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    private function renderForm(\PDO $pdo, array $values, array $errors): void
    {
        $this->view('barcodes/form', $this->pageData($pdo, 'Assign Barcode', 'barcodes', [
            'values' => $values,
            'targets' => Barcode::targets($pdo),
            'errors' => $errors,
        ]));
    }

    /** @return array{0:string,1:int,2:int,3:string,4:string} */
    private function resolveTarget(string $target): array
    {
        $parts = explode(':', $target, 2);
        if (count($parts) !== 2 || !in_array($parts[0], ['product', 'unit'], true) || (int) $parts[1] < 1) {
            return ['', 0, 0, '', ''];
        }

        $pdo = $this->db();
        if ($parts[0] === 'product') {
            $row = Barcode::productTarget($pdo, (int) $parts[1]);
            if (!$row) {
                return ['', 0, 0, '', ''];
            }
            return ['product', (int) $row['id'], (int) $row['id'], (string) $row['name'], 'Base'];
        }

        $row = Barcode::unitTarget($pdo, (int) $parts[1]);
        if (!$row) {
            return ['', 0, 0, '', ''];
        }
        return ['unit', (int) $row['id'], (int) $row['product_id'], (string) $row['product_name'], (string) $row['unit_name']];
    }

    private function uniqueGeneratedBarcode(\PDO $pdo, string $scope, int $targetId, int $productId): string
    {
        // Pack units use a separate seed range so their auto barcode is not tied
        // to the next product id and cannot look like a base-product barcode.
        $seed = $scope === 'unit' ? 100000 + $targetId : 0;
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $barcode = Product::generateBarcode($pdo, $productId, $seed + $attempt);
            if (!Barcode::inUse($pdo, $barcode, $scope, $targetId, $productId)) {
                return $barcode;
            }
        }
        throw new RuntimeException('A unique barcode could not be generated.');
    }

    private function labelDate(mixed $value): string
    {
        $date = trim((string) $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return '';
        }
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        if (!checkdate($month, $day, $year)) {
            return '';
        }
        return sprintf('%02d/%02d/%04d', $day, $month, $year);
    }

    /** @param array<string,mixed> $row */
    private function labelItemName(array $row): string
    {
        $name = trim((string) ($row['name'] ?? ''));
        $weight = $this->labelWeight($row);
        if ($name === '' || $weight === '') {
            return $name;
        }

        $nameKey = preg_replace('/\s+/', '', strtolower($name)) ?? '';
        $weightKey = preg_replace('/\s+/', '', strtolower($weight)) ?? '';
        if ($weightKey !== '' && str_contains($nameKey, $weightKey)) {
            return $name;
        }

        return $name . ' ' . $weight;
    }

    /** @param array<string,mixed> $row */
    private function labelWeight(array $row): string
    {
        $symbol = strtolower(trim((string) ($row['unit_symbol'] ?? '')));
        $unitName = trim((string) ($row['unit_name'] ?? ''));

        if ($symbol !== '' && preg_match('/^\d+(?:\.\d+)?\s*(?:g|kg|gram|grams)$/i', $symbol) === 1) {
            return preg_replace('/\s+/', '', $symbol) ?? '';
        }

        if (preg_match('/(?<![\d.])(\d+(?:\.\d+)?)\s*(kg|g|grams?|kilograms?)\b/i', $unitName, $match) === 1) {
            $number = rtrim(rtrim($match[1], '0'), '.');
            if ($number === '') {
                $number = '1';
            }
            $unit = strtolower($match[2]);
            $suffix = str_starts_with($unit, 'k') ? 'kg' : 'g';
            return $number . $suffix;
        }

        if (in_array($symbol, ['g', 'gram', 'grams'], true)) {
            return '1g';
        }
        if (in_array($symbol, ['kg', 'kilogram', 'kilograms'], true)) {
            return '1kg';
        }
        if (str_contains($symbol, 'kg') || preg_match('/\bkg\b/i', $unitName) === 1) {
            return '1kg';
        }
        if (str_contains($symbol, 'gram') || preg_match('/\bgrams?\b/i', $unitName) === 1) {
            return '1g';
        }

        return '';
    }

    private function symbology(string $type, string $barcode): string
    {
        $allowed = [
            BarcodeGeneratorSVG::TYPE_CODE_128,
            BarcodeGeneratorSVG::TYPE_CODE_39,
            BarcodeGeneratorSVG::TYPE_EAN_13,
            BarcodeGeneratorSVG::TYPE_EAN_8,
            BarcodeGeneratorSVG::TYPE_UPC_A,
        ];
        if (!in_array($type, $allowed, true)) {
            return BarcodeGeneratorSVG::TYPE_CODE_128;
        }
        if ($type === BarcodeGeneratorSVG::TYPE_EAN_13 && preg_match('/^\d{13}$/', $barcode) !== 1) {
            return BarcodeGeneratorSVG::TYPE_CODE_128;
        }
        if ($type === BarcodeGeneratorSVG::TYPE_EAN_8 && preg_match('/^\d{8}$/', $barcode) !== 1) {
            return BarcodeGeneratorSVG::TYPE_CODE_128;
        }
        if ($type === BarcodeGeneratorSVG::TYPE_UPC_A && preg_match('/^\d{12}$/', $barcode) !== 1) {
            return BarcodeGeneratorSVG::TYPE_CODE_128;
        }
        return $type;
    }

    private function clear(Request $request, string $scope, int $targetId): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'barcodes.create');

        $label = $scope . ':' . $targetId;
        if ($scope === 'product' && Barcode::productTarget($pdo, $targetId)) {
            Barcode::clear($pdo, $scope, $targetId);
        } elseif ($scope === 'unit' && Barcode::unitTarget($pdo, $targetId)) {
            Barcode::clear($pdo, $scope, $targetId);
        } else {
            flash('Barcode target was not found.', 'error');
            $this->redirect('barcodes');
        }

        AuditLog::log($pdo, Auth::id(), 'clear', 'barcodes', $label, 'Barcode cleared from ' . $label);
        flash('Barcode cleared successfully.');
        $this->redirect('barcodes');
    }
}
