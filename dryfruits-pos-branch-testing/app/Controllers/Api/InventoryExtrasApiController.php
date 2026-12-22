<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\BranchContext;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Barcode;
use App\Models\Branch;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReturn;
use App\Models\Stock;
use App\Services\UnitConversionService;
use PDOException;
use RuntimeException;
use Throwable;

final class InventoryExtrasApiController extends ApiController
{
    public function barcodes(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'barcodes.view');

        $rows = Barcode::managementRows($pdo);
        $missingUnitCount = 0;
        foreach ($rows as $row) {
            if (($row['scope'] ?? '') === 'unit' && trim((string) ($row['barcode'] ?? '')) === '') {
                $missingUnitCount++;
            }
        }
        $targets = Barcode::targets($pdo);
        $settings = Barcode::labelSettings($pdo);

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => $rows,
                'targets' => $targets,
                'target_count' => count($targets),
                'missing_unit_count' => $missingUnitCount,
                'gst_enabled' => settings_get($pdo, 'gst_enabled', '1') === '1',
                'gst_inclusive' => settings_get($pdo, 'gst_inclusive_pricing', '0') === '1',
                'default_copies' => max(1, min(50, (int) ($settings['barcode_label_copies'] ?? 1))),
                'settings' => $settings,
                'can_create' => Auth::hasPermission($pdo, 'barcodes.create'),
                'can_print' => Auth::hasPermission($pdo, 'barcodes.print'),
                'can_pack' => Auth::hasPermission($pdo, 'stock.transfer'),
            ],
        ]);
    }

    public function saveBarcode(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'barcodes.create');

        $body = $this->jsonBody();
        $target = trim((string) ($body['target'] ?? ''));
        $mode = (string) ($body['barcode_mode'] ?? 'auto') === 'custom' ? 'custom' : 'auto';
        $barcode = trim((string) ($body['barcode'] ?? ''));

        $parts = explode(':', $target, 2);
        if (count($parts) !== 2 || !in_array($parts[0], ['product', 'unit'], true) || (int) $parts[1] < 1) {
            $this->jsonResponse(['ok' => false, 'message' => 'Select a product or unit barcode target.'], 422);
        }
        $scope = $parts[0];
        $targetId = (int) $parts[1];
        if ($scope === 'product') {
            $row = Barcode::productTarget($pdo, $targetId);
            if (!$row) {
                $this->jsonResponse(['ok' => false, 'message' => 'Selected product target not found.'], 404);
            }
            $productId = (int) $row['id'];
            $productName = (string) $row['name'];
            $unitLabel = 'Base';
        } else {
            $row = Barcode::unitTarget($pdo, $targetId);
            if (!$row) {
                $this->jsonResponse(['ok' => false, 'message' => 'Selected unit target not found.'], 404);
            }
            $productId = (int) $row['product_id'];
            $productName = (string) $row['product_name'];
            $unitLabel = (string) $row['unit_name'];
        }

        if ($mode === 'custom' && $barcode === '') {
            $this->jsonResponse(['ok' => false, 'message' => 'Enter a custom barcode or choose auto assign.'], 422);
        }
        if ($barcode !== '' && preg_match('/^[A-Za-z0-9._-]{1,80}$/', $barcode) !== 1) {
            $this->jsonResponse(['ok' => false, 'message' => 'Barcode may contain letters, numbers, dots, hyphens and underscores only.'], 422);
        }

        try {
            if ($mode === 'auto') {
                $seed = $scope === 'unit' ? 100000 + $targetId : 0;
                $generated = '';
                for ($attempt = 0; $attempt < 10; $attempt++) {
                    $candidate = Product::generateBarcode($pdo, $productId, $seed + $attempt);
                    if (!Barcode::inUse($pdo, $candidate, $scope, $targetId, $productId)) {
                        $generated = $candidate;
                        break;
                    }
                }
                if ($generated === '') {
                    throw new RuntimeException('A unique barcode could not be generated.');
                }
                $barcode = $generated;
            } elseif (Barcode::inUse($pdo, $barcode, $scope, $targetId, $productId)) {
                $this->jsonResponse(['ok' => false, 'message' => 'Barcode is already assigned to another product or unit.'], 422);
            }

            Barcode::assign($pdo, $scope, $targetId, $barcode);
            AuditLog::log($pdo, Auth::id(), 'assign', 'barcodes', $scope . ':' . $targetId, 'Assigned barcode ' . $barcode . ' to ' . $productName . ' (' . $unitLabel . ') (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Barcode saved successfully: ' . $barcode, 'barcode' => $barcode]);
        } catch (PDOException|RuntimeException $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage() ?: 'Barcode could not be saved.'], 422);
        }
    }

    public function clearBarcode(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'barcodes.create');

        $body = $this->jsonBody();
        $scope = (string) ($body['scope'] ?? '');
        $targetId = (int) ($body['target_id'] ?? 0);
        if (!in_array($scope, ['product', 'unit'], true) || $targetId < 1) {
            $this->jsonResponse(['ok' => false, 'message' => 'Invalid barcode target.'], 422);
        }

        Barcode::clear($pdo, $scope, $targetId);
        AuditLog::log($pdo, Auth::id(), 'clear', 'barcodes', $scope . ':' . $targetId, 'Cleared barcode (React)');
        $this->jsonResponse(['ok' => true, 'message' => 'Barcode cleared.']);
    }

    public function assignMissingBarcodes(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'barcodes.create');

        $count = Barcode::assignMissingUnitBarcodes($pdo);
        AuditLog::log($pdo, Auth::id(), 'barcode_auto_assign', 'barcodes', null, "Auto-assigned {$count} missing barcodes (React)");
        $this->jsonResponse([
            'ok' => true,
            'message' => $count > 0 ? "Assigned {$count} missing barcode(s)." : 'All product and pack units already have barcodes.',
            'assigned' => $count,
        ]);
    }

    public function packInline(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.transfer');

        $body = $this->jsonBody();
        $rawItems = is_array($body['items'] ?? null) ? $body['items'] : [];
        if ($rawItems === [] && isset($body['target'])) {
            $rawItems = [[
                'target' => $body['target'],
                'quantity' => $body['quantity'] ?? 0,
            ]];
        }
        if ($rawItems === []) {
            $this->jsonResponse(['ok' => false, 'message' => 'Select at least one pack unit row to pack.'], 422);
        }

        $itemsByLocation = [];
        $summaryParts = [];

        foreach ($rawItems as $idx => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $target = trim((string) ($entry['target'] ?? ''));
            $qty = round((float) ($entry['quantity'] ?? 0), 4);
            if ($qty <= 0) {
                $this->jsonResponse(['ok' => false, 'message' => 'Pack count must be greater than zero.'], 422);
            }

            $parts = explode(':', $target, 2);
            if (count($parts) !== 2 || $parts[0] !== 'unit' || (int) $parts[1] < 1) {
                $this->jsonResponse([
                    'ok' => false,
                    'message' => 'Only pack unit rows (e.g., 100g, 250g, 500g) can be packed from bulk stock.',
                ], 422);
            }

            $unitTargetId = (int) $parts[1];
            $unitRow = Barcode::unitTarget($pdo, $unitTargetId);
            if (!$unitRow) {
                $this->jsonResponse(['ok' => false, 'message' => 'Selected pack unit was not found.'], 404);
            }

            $productId = (int) $unitRow['product_id'];
            $unitId = (int) $unitRow['unit_id'];
            $productName = (string) $unitRow['product_name'];
            $unitName = (string) ($unitRow['unit_symbol'] ?: $unitRow['unit_name']);

            // Auto-assign barcode if missing so label printing works right away
            if (trim((string) ($unitRow['barcode'] ?? '')) === '' && Auth::hasPermission($pdo, 'barcodes.create')) {
                Barcode::assignMissingUnitBarcodes($pdo, $productId);
            }

            $resolved = UnitConversionService::resolve($pdo, $productId, $unitId);
            if ((int) ($resolved['unit_id'] ?? 0) !== $unitId || (int) ($resolved['is_base'] ?? 0) === 1) {
                $this->jsonResponse([
                    'ok' => false,
                    'message' => "{$productName} ({$unitName}) is a base unit and cannot be packed.",
                ], 422);
            }
            $factor = max(0.000001, (float) $resolved['conversion_factor']);
            $neededBase = round($qty * $factor, 4);

            // Find the bulk location holding sufficient stock (preferring Main Store)
            $locStmt = $pdo->prepare(
                'SELECT location, SUM(quantity) AS avail
                 FROM stock_batches
                 WHERE product_id = ? AND pack_unit_id IS NULL AND quantity > 0 AND status <> \'damaged\'
                 GROUP BY location
                 ORDER BY CASE WHEN LOWER(TRIM(location)) = LOWER(TRIM(?)) THEN 0 ELSE 1 END, avail DESC'
            );
            $locStmt->execute([$productId, Stock::BULK_LOCATION]);
            $locRows = $locStmt->fetchAll();

            if ($locRows === []) {
                $this->jsonResponse([
                    'ok' => false,
                    'message' => "No bulk purchase stock is available for {$productName}.",
                ], 422);
            }

            $chosenLocation = '';
            $totalBulkAvail = 0.0;
            foreach ($locRows as $lr) {
                $avail = round((float) $lr['avail'], 4);
                $totalBulkAvail += $avail;
                if ($chosenLocation === '' && $avail + 0.0001 >= $neededBase) {
                    $chosenLocation = (string) $lr['location'];
                }
            }

            $baseSymStmt = $pdo->prepare('SELECT u.symbol FROM products p JOIN units u ON u.id = p.base_unit_id WHERE p.id = ?');
            $baseSymStmt->execute([$productId]);
            $baseSym = (string) ($baseSymStmt->fetchColumn() ?: 'kg');

            if ($chosenLocation === '') {
                $this->jsonResponse([
                    'ok' => false,
                    'message' => sprintf(
                        'Insufficient bulk stock for %s (%s): needs %s %s, available %s %s.',
                        $productName,
                        $unitName,
                        rtrim(rtrim(number_format($neededBase, 4, '.', ''), '0'), '.'),
                        $baseSym,
                        rtrim(rtrim(number_format($totalBulkAvail, 4, '.', ''), '0'), '.'),
                        $baseSym
                    ),
                ], 422);
            }

            $itemsByLocation[$chosenLocation][] = [
                'product_id' => $productId,
                'unit_id' => $unitId,
                'conversion_factor' => $factor,
                'batch_id' => null,
                'quantity' => $qty,
            ];
            $cleanQty = rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.');
            $cleanBase = rtrim(rtrim(number_format($neededBase, 4, '.', ''), '0'), '.');
            $summaryParts[] = "{$cleanQty} × {$productName} ({$unitName}) [-{$cleanBase} {$baseSym}]";
        }

        try {
            $transferIds = [];
            foreach ($itemsByLocation as $fromLocation => $locItems) {
                $header = [
                    'from_location' => $fromLocation,
                    'to_location' => Stock::PACKED_LOCATION,
                    'transfer_date' => date('Y-m-d'),
                    'transfer_type' => 'packing',
                    'notes' => 'Inline packed from Barcode Management',
                ];
                $newId = Stock::transfer($pdo, $header, $locItems, Auth::id());
                $transferIds[] = $newId;
                AuditLog::log(
                    $pdo,
                    Auth::id(),
                    'create',
                    'stock',
                    'stock_packing:' . $newId,
                    'Inline packed from Barcode Management: ' . implode(', ', $summaryParts)
                );
            }

            $this->jsonResponse([
                'ok' => true,
                'message' => 'Packed successfully: ' . implode(', ', $summaryParts) . '.',
                'transfer_ids' => $transferIds,
            ]);
        } catch (Throwable $e) {
            $this->jsonResponse([
                'ok' => false,
                'message' => 'Inline packing failed: ' . $e->getMessage(),
            ], 422);
        }
    }

    public function transfers(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.view');

        $locationId = BranchContext::isHub($pdo) ? null : BranchContext::locationId($pdo);
        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'stock_transfers' => Stock::transfers($pdo),
                'branch_transfers' => Branch::transfers($pdo, $locationId),
            ],
        ]);
    }

    public function purchaseExtras(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiAuth();

        $supplierPayments = Auth::hasPermission($pdo, 'supplier_payments.view')
            ? $pdo->query(
                'SELECT pp.*, p.purchase_no, s.name AS supplier_name
                   FROM purchase_payments pp
                   JOIN purchases p ON p.id = pp.purchase_id
                   LEFT JOIN suppliers s ON s.id = p.supplier_id
                  ORDER BY pp.payment_date DESC, pp.id DESC
                  LIMIT 200'
            )->fetchAll()
            : [];

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'purchase_orders' => Auth::hasPermission($pdo, 'purchases.view') ? PurchaseOrder::all($pdo) : [],
                'purchase_returns' => Auth::hasPermission($pdo, 'purchase_returns.view') ? PurchaseReturn::all($pdo) : [],
                'supplier_payments' => $supplierPayments,
            ],
        ]);
    }
}
