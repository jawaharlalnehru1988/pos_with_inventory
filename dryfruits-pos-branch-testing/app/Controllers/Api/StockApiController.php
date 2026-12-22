<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\BranchContext;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\BestBefore;
use App\Models\Dashboard;
use App\Models\Location;
use App\Models\Stock;
use App\Services\UnitConversionService;
use Throwable;

final class StockApiController extends ApiController
{
    public function overview(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.view');

        $days = max(1, min(365, (int) $request->input('expiry_days', 60)));

        $lowStockRows = $pdo->query(
            'SELECT p.id, p.name, p.sku, p.stock_qty, p.min_stock, p.retail_price,
                    u.name AS unit_name, u.symbol AS unit_symbol,
                    c.name AS category_name
             FROM products p
             JOIN units u ON u.id = p.base_unit_id
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE p.status = 1
               AND ((p.min_stock > 0 AND p.stock_qty <= p.min_stock) OR p.stock_qty <= 0)
             ORDER BY p.stock_qty, p.name'
        )->fetchAll();

        $summaryRows = array_map(static function (array $row): array {
            if (isset($row['packed_packages']) && is_array($row['packed_packages'])) {
                $row['packed_packages'] = array_values($row['packed_packages']);
            }
            return $row;
        }, Stock::summary($pdo));

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'summary' => $summaryRows,
                'batches' => Stock::batches($pdo),
                'expiring' => Stock::expiring($pdo, $days),
                'low_stock' => $lowStockRows,
                'movements' => Stock::movements($pdo, 120),
                'transfer_details' => Stock::summaryTransferDetails(
                    $pdo,
                    BranchContext::isHub($pdo) ? null : BranchContext::locationName($pdo)
                ),
                'can_view_branch_transfers' => Auth::hasPermission($pdo, 'branch.transfer'),
                'products' => Stock::activeProducts($pdo),
                'default_location' => BranchContext::tagLocation($pdo),
                'permissions' => [
                    'adjust' => Auth::hasPermission($pdo, 'stock.adjust'),
                    'transfer' => Auth::hasPermission($pdo, 'stock.transfer'),
                ],
            ],
        ]);
    }

    public function addOpening(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.adjust');

        $body = $this->jsonBody();
        $receivedDate = trim((string) ($body['received_date'] ?? date('Y-m-d')));
        $location = trim((string) ($body['location'] ?? BranchContext::tagLocation($pdo)));
        if ($location === '') {
            $location = 'Main Store';
        }

        $rawRows = is_array($body['rows'] ?? null)
            ? $body['rows']
            : [[
                'product_id' => $body['product_id'] ?? 0,
                'batch_no' => $body['batch_no'] ?? '',
                'quantity' => $body['quantity'] ?? 0,
                'purchase_price' => $body['purchase_price'] ?? 0,
                'expiry_date' => $body['expiry_date'] ?? '',
            ]];

        $rows = [];
        foreach ($rawRows as $index => $r) {
            if (!is_array($r)) {
                continue;
            }
            $productId = (int) ($r['product_id'] ?? 0);
            $batchNo = trim((string) ($r['batch_no'] ?? ''));
            $quantity = (float) ($r['quantity'] ?? 0);
            $purchasePrice = max(0.0, (float) ($r['purchase_price'] ?? 0));
            $expiryDate = trim((string) ($r['expiry_date'] ?? ''));
            if ($productId < 1 || $batchNo === '' || $quantity <= 0) {
                $this->jsonResponse([
                    'ok' => false,
                    'message' => 'Opening stock row ' . ($index + 1) . ': product, batch number, and positive quantity are required.',
                ], 422);
            }
            $rows[] = [
                'product_id' => $productId,
                'batch_no' => $batchNo,
                'quantity' => $quantity,
                'purchase_price' => $purchasePrice,
                'received_date' => $receivedDate,
                'expiry_date' => $expiryDate,
                'location' => $location,
            ];
        }

        if ($rows === []) {
            $this->jsonResponse(['ok' => false, 'message' => 'Add at least one opening stock row.'], 422);
        }

        try {
            $ids = Stock::addOpening($pdo, $rows, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'opening_stock',
                'stock',
                'opening:' . implode(',', $ids),
                'Opening stock posted (React) for ' . count($rows) . ' batch(es) at ' . $location
            );
            $this->jsonResponse(['ok' => true, 'message' => 'Opening stock posted successfully.'], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Opening stock could not be posted: ' . $e->getMessage()], 422);
        }
    }

    public function adjust(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.adjust');

        $body = $this->jsonBody();
        $productId = (int) ($body['product_id'] ?? 0);
        $batchId = (int) ($body['batch_id'] ?? 0);
        $type = in_array((string) ($body['adjustment_type'] ?? ''), ['add', 'deduct', 'wastage'], true)
            ? (string) $body['adjustment_type']
            : '';
        $quantity = (float) ($body['quantity'] ?? 0);
        $reason = trim((string) ($body['reason'] ?? ''));
        $date = trim((string) ($body['adjustment_date'] ?? date('Y-m-d')));

        if ($productId < 1 || $batchId < 1 || $type === '' || $quantity <= 0 || $reason === '') {
            $this->jsonResponse(['ok' => false, 'message' => 'Product, batch, adjustment type, positive quantity, and reason are required.'], 422);
        }

        try {
            $id = Stock::adjust($pdo, [
                'product_id' => $productId,
                'batch_id' => $batchId,
                'adjustment_type' => $type,
                'quantity' => $quantity,
                'reason' => $reason,
                'adjustment_date' => $date,
            ], Auth::id());

            AuditLog::log($pdo, Auth::id(), 'stock_adjust', 'stock', (string) $id, "Stock {$type} (React): {$reason}");
            $this->jsonResponse(['ok' => true, 'message' => 'Stock adjusted successfully.'], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function adjustments(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.view');

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => Stock::adjustments($pdo),
                'products' => Stock::activeProducts($pdo),
                'batches' => Stock::batches($pdo),
                'can_edit' => Auth::hasPermission($pdo, 'stock.adjust'),
                'can_delete' => Auth::hasPermission($pdo, 'stock.adjust'),
            ],
        ]);
    }

    public function updateAdjustment(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.adjust');

        $id = (int) ($params['id'] ?? 0);
        if (!Stock::adjustmentFind($pdo, $id)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Stock adjustment not found.'], 404);
        }

        $body = $this->jsonBody();
        $productId = (int) ($body['product_id'] ?? 0);
        $batchId = (int) ($body['batch_id'] ?? 0);
        $type = in_array((string) ($body['adjustment_type'] ?? ''), ['add', 'deduct', 'wastage'], true)
            ? (string) $body['adjustment_type']
            : '';
        $quantity = (float) ($body['quantity'] ?? 0);
        $reason = trim((string) ($body['reason'] ?? ''));
        $date = trim((string) ($body['adjustment_date'] ?? date('Y-m-d')));

        if ($productId < 1 || $batchId < 1 || $type === '' || $quantity <= 0 || $reason === '') {
            $this->jsonResponse(['ok' => false, 'message' => 'Product, batch, adjustment type, positive quantity, and reason are required.'], 422);
        }

        try {
            Stock::updateAdjustment($pdo, $id, [
                'product_id' => $productId,
                'batch_id' => $batchId,
                'adjustment_type' => $type,
                'quantity' => $quantity,
                'reason' => $reason,
                'adjustment_date' => $date,
            ], Auth::id());
            AuditLog::log($pdo, Auth::id(), 'update', 'stock', 'stock_adjustment:' . $id, "Corrected stock adjustment (React): {$type} {$quantity}");
            $this->jsonResponse(['ok' => true, 'message' => 'Stock adjustment corrected. Previous stock effect was reversed safely.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Stock adjustment could not be corrected: ' . $e->getMessage()], 422);
        }
    }

    public function deleteAdjustment(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.adjust');

        $id = (int) ($params['id'] ?? 0);
        $row = Stock::adjustmentFind($pdo, $id);
        if (!$row) {
            $this->jsonResponse(['ok' => false, 'message' => 'Stock adjustment not found.'], 404);
        }
        $body = $this->jsonBody();
        $reason = trim((string) ($body['reason'] ?? 'Cancelled from adjustment list'));
        if ($reason === '') {
            $reason = 'Cancelled from adjustment list';
        }

        try {
            Stock::deleteAdjustment($pdo, $id, $reason, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'cancel', 'stock', 'stock_adjustment:' . $id, 'Cancelled adjustment ' . ($row['adjustment_no'] ?? $id) . ' (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Stock adjustment cancelled and its stock effect reversed.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Stock adjustment could not be cancelled: ' . $e->getMessage()], 422);
        }
    }

    public function packing(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.view');

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => Stock::transfers($pdo, 'packing'),
                'products' => Stock::packingProducts($pdo),
                'batches' => array_values(Stock::packingBatches($pdo)),
                'default_from_location' => Stock::BULK_LOCATION,
                'can_edit' => Auth::hasPermission($pdo, 'stock.transfer'),
                'can_delete' => Auth::hasPermission($pdo, 'stock.transfer'),
            ],
        ]);
    }

    public function showPacking(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.view');

        $id = (int) ($params['id'] ?? 0);
        $transfer = Stock::transferFind($pdo, $id);
        if (!$transfer || (string) ($transfer['transfer_type'] ?? '') !== 'packing') {
            $this->jsonResponse(['ok' => false, 'message' => 'Packing record not found.'], 404);
        }

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'transfer' => $transfer,
                'items' => Stock::transferItems($pdo, $id),
            ],
        ]);
    }

    public function savePacking(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.transfer');

        $id = (int) ($params['id'] ?? 0);
        $body = $this->jsonBody();
        $fromLocation = trim((string) ($body['from_location'] ?? Stock::BULK_LOCATION));
        $packingDate = trim((string) ($body['packing_date'] ?? date('Y-m-d')));
        $notes = trim((string) ($body['notes'] ?? ''));

        if ($fromLocation === '') {
            $this->jsonResponse(['ok' => false, 'message' => 'Source bulk location is required.'], 422);
        }

        $rawItems = is_array($body['items'] ?? null) ? $body['items'] : [];
        $items = [];
        foreach ($rawItems as $index => $row) {
            if (!is_array($row)) {
                continue;
            }
            $productId = (int) ($row['product_id'] ?? 0);
            $unitId = (int) ($row['unit_id'] ?? 0);
            $qty = (float) ($row['quantity'] ?? 0);
            $batchId = (int) ($row['batch_id'] ?? 0);
            if ($productId < 1 || $unitId < 1 || $qty <= 0) {
                $this->jsonResponse([
                    'ok' => false,
                    'message' => 'Packing row ' . ($index + 1) . ': product, pack unit, and positive pack count are required.',
                ], 422);
            }
            $unit = UnitConversionService::resolve($pdo, $productId, $unitId);
            if ((int) ($unit['unit_id'] ?? 0) !== $unitId || (int) ($unit['is_base'] ?? 0) === 1) {
                $this->jsonResponse([
                    'ok' => false,
                    'message' => 'Packing row ' . ($index + 1) . ': select an additional/pack unit for this product.',
                ], 422);
            }
            $items[] = [
                'product_id' => $productId,
                'unit_id' => $unitId,
                'conversion_factor' => (float) $unit['conversion_factor'],
                'batch_id' => $batchId > 0 ? $batchId : null,
                'quantity' => $qty,
            ];
        }

        if ($items === []) {
            $this->jsonResponse(['ok' => false, 'message' => 'Add at least one packing row.'], 422);
        }

        $header = [
            'from_location' => $fromLocation,
            'to_location' => Stock::PACKED_LOCATION,
            'transfer_date' => $packingDate,
            'transfer_type' => 'packing',
            'notes' => $notes,
        ];

        try {
            if ($id > 0) {
                Stock::updateTransfer($pdo, $id, $header, $items, Auth::id());
                AuditLog::log($pdo, Auth::id(), 'update', 'stock', 'stock_packing:' . $id, 'Corrected packing (React)');
                $this->jsonResponse(['ok' => true, 'message' => 'Packing corrected. Previous stock effect was reversed safely.', 'id' => $id]);
            }
            $newId = Stock::transfer($pdo, $header, $items, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'stock', 'stock_packing:' . $newId, 'Packed ' . count($items) . ' line(s) from ' . $fromLocation . ' into Packed Stock (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Packing recorded. Pack stock is now available for sale before bulk stock.', 'id' => $newId], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Packing could not be recorded: ' . $e->getMessage()], 422);
        }
    }

    public function deletePacking(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.transfer');

        $id = (int) ($params['id'] ?? 0);
        $transfer = Stock::transferFind($pdo, $id);
        if (!$transfer || (string) ($transfer['transfer_type'] ?? '') !== 'packing') {
            $this->jsonResponse(['ok' => false, 'message' => 'Packing record not found.'], 404);
        }
        $body = $this->jsonBody();
        $reason = trim((string) ($body['reason'] ?? 'Cancelled from packing list'));
        if ($reason === '') {
            $reason = 'Cancelled from packing list';
        }

        try {
            Stock::deleteTransfer($pdo, $id, $reason, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'cancel', 'stock', 'stock_packing:' . $id, 'Cancelled packing ' . ($transfer['transfer_no'] ?? $id) . ' (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Packing cancelled and bulk stock restored.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Packing could not be cancelled: ' . $e->getMessage()], 422);
        }
    }

    public function transfers(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.view');

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => Stock::transfers($pdo, 'transfer'),
                'products' => Stock::transferProducts($pdo),
                'batches' => array_values(Stock::availableBatches($pdo)),
                'locations' => Location::all($pdo),
                'can_edit' => Auth::hasPermission($pdo, 'stock.transfer'),
                'can_delete' => Auth::hasPermission($pdo, 'stock.transfer'),
            ],
        ]);
    }

    public function showTransfer(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.view');

        $id = (int) ($params['id'] ?? 0);
        $transfer = Stock::transferFind($pdo, $id);
        if (!$transfer) {
            $this->jsonResponse(['ok' => false, 'message' => 'Stock transfer not found.'], 404);
        }

        $formRows = Stock::transferItemFormRows($pdo, $id);
        $batches = Stock::availableBatches($pdo);
        foreach ($formRows as $row) {
            $includeBatchId = (int) ($row['batch_id'] ?? 0);
            if ($includeBatchId > 0) {
                foreach (Stock::availableBatches($pdo, $includeBatchId) as $batch) {
                    $batches[(int) $batch['id']] = $batch;
                }
            }
        }

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'transfer' => $transfer,
                'items' => Stock::transferItems($pdo, $id),
                'form_rows' => $formRows,
                'batches' => array_values($batches),
                'can_edit' => Auth::hasPermission($pdo, 'stock.transfer'),
                'can_delete' => Auth::hasPermission($pdo, 'stock.transfer'),
            ],
        ]);
    }

    public function saveTransfer(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.transfer');

        $id = (int) ($params['id'] ?? 0);
        $body = $this->jsonBody();
        $fromLocation = trim((string) ($body['from_location'] ?? ''));
        $toLocation = trim((string) ($body['to_location'] ?? ''));
        $transferDate = trim((string) ($body['transfer_date'] ?? date('Y-m-d')));
        $notes = trim((string) ($body['notes'] ?? ''));

        if ($fromLocation === '' || $toLocation === '') {
            $this->jsonResponse(['ok' => false, 'message' => 'From location and To location are required.'], 422);
        }
        if (strcasecmp($fromLocation, $toLocation) === 0) {
            $this->jsonResponse(['ok' => false, 'message' => 'Source and destination locations must be different.'], 422);
        }

        $rawItems = is_array($body['items'] ?? null) ? $body['items'] : [];
        $items = [];
        foreach ($rawItems as $index => $row) {
            if (!is_array($row)) {
                continue;
            }
            $productId = (int) ($row['product_id'] ?? 0);
            $unitId = (int) ($row['unit_id'] ?? 0);
            $qty = (float) ($row['quantity'] ?? 0);
            $batchId = (int) ($row['batch_id'] ?? 0);
            if ($productId < 1 || $unitId < 1 || $qty <= 0) {
                $this->jsonResponse([
                    'ok' => false,
                    'message' => 'Transfer row ' . ($index + 1) . ': product, unit, and positive quantity are required.',
                ], 422);
            }
            $unit = UnitConversionService::resolve($pdo, $productId, $unitId);
            if ((int) ($unit['unit_id'] ?? 0) !== $unitId) {
                $this->jsonResponse([
                    'ok' => false,
                    'message' => 'Transfer row ' . ($index + 1) . ': selected unit is not available for this product.',
                ], 422);
            }
            $items[] = [
                'product_id' => $productId,
                'unit_id' => $unitId,
                'conversion_factor' => (float) $unit['conversion_factor'],
                'batch_id' => $batchId > 0 ? $batchId : null,
                'quantity' => $qty,
            ];
        }

        if ($items === []) {
            $this->jsonResponse(['ok' => false, 'message' => 'Add at least one transfer row.'], 422);
        }

        $header = [
            'from_location' => $fromLocation,
            'to_location' => $toLocation,
            'transfer_date' => $transferDate,
            'transfer_type' => 'transfer',
            'notes' => $notes,
        ];

        try {
            if ($id > 0) {
                Stock::updateTransfer($pdo, $id, $header, $items, Auth::id());
                AuditLog::log($pdo, Auth::id(), 'update', 'stock', 'stock_transfer:' . $id, 'Corrected stock transfer (React)');
                $this->jsonResponse(['ok' => true, 'message' => 'Stock transfer corrected. Previous stock effect was reversed safely.', 'id' => $id]);
            }
            $newId = Stock::transfer($pdo, $header, $items, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'stock', 'stock_transfer:' . $newId, 'Transferred ' . count($items) . ' line(s) from ' . $fromLocation . ' to ' . $toLocation . ' (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Stock transfer completed successfully.', 'id' => $newId], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Stock transfer could not be completed: ' . $e->getMessage()], 422);
        }
    }

    public function deleteTransfer(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.transfer');

        $id = (int) ($params['id'] ?? 0);
        $transfer = Stock::transferFind($pdo, $id);
        if (!$transfer) {
            $this->jsonResponse(['ok' => false, 'message' => 'Stock transfer not found.'], 404);
        }
        $body = $this->jsonBody();
        $reason = trim((string) ($body['reason'] ?? 'Cancelled from transfer list'));
        if ($reason === '') {
            $reason = 'Cancelled from transfer list';
        }

        try {
            Stock::deleteTransfer($pdo, $id, $reason, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'cancel', 'stock', 'stock_transfer:' . $id, 'Cancelled transfer ' . ($transfer['transfer_no'] ?? $id) . ' (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Stock transfer cancelled and stock restored.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Stock transfer could not be cancelled: ' . $e->getMessage()], 422);
        }
    }

    public function wastage(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.view');

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => Stock::adjustments($pdo, 'wastage'),
                'products' => Stock::transferProducts($pdo),
                'batches' => array_values(Stock::wastageBatches($pdo)),
                'can_edit' => Auth::hasPermission($pdo, 'stock.adjust'),
                'can_delete' => Auth::hasPermission($pdo, 'stock.adjust'),
            ],
        ]);
    }

    public function saveWastage(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.adjust');

        $id = (int) ($params['id'] ?? 0);
        $body = $this->jsonBody();
        $productId = (int) ($body['product_id'] ?? 0);
        $batchId = (int) ($body['batch_id'] ?? 0);
        $unitId = (int) ($body['unit_id'] ?? 0);
        $quantity = (float) ($body['quantity'] ?? 0);
        $reason = trim((string) ($body['reason'] ?? ''));
        $date = trim((string) ($body['adjustment_date'] ?? date('Y-m-d')));

        if ($productId < 1 || $batchId < 1 || $quantity <= 0 || $reason === '') {
            $this->jsonResponse(['ok' => false, 'message' => 'Product, batch, positive quantity, and reason are required.'], 422);
        }

        $payload = [
            'product_id' => $productId,
            'batch_id' => $batchId,
            'unit_id' => $unitId > 0 ? $unitId : null,
            'adjustment_type' => 'wastage',
            'quantity' => $quantity,
            'reason' => $reason,
            'adjustment_date' => $date,
        ];

        try {
            if ($id > 0) {
                $existing = Stock::adjustmentFind($pdo, $id);
                if (!$existing || (string) $existing['adjustment_type'] !== 'wastage') {
                    $this->jsonResponse(['ok' => false, 'message' => 'Wastage record not found.'], 404);
                }
                Stock::updateAdjustment($pdo, $id, $payload, Auth::id());
                AuditLog::log($pdo, Auth::id(), 'update', 'stock', 'stock_wastage:' . $id, "Corrected wastage (React): {$quantity}");
                $this->jsonResponse(['ok' => true, 'message' => 'Wastage record corrected safely.', 'id' => $id]);
            }
            $newId = Stock::adjust($pdo, $payload, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'stock_wastage', 'stock', 'stock_wastage:' . $newId, "Recorded wastage (React): {$reason}");
            $this->jsonResponse(['ok' => true, 'message' => 'Stock wastage recorded successfully.', 'id' => $newId], 201);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function deleteWastage(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.adjust');

        $id = (int) ($params['id'] ?? 0);
        $row = Stock::adjustmentFind($pdo, $id);
        if (!$row || (string) $row['adjustment_type'] !== 'wastage') {
            $this->jsonResponse(['ok' => false, 'message' => 'Wastage record not found.'], 404);
        }
        $body = $this->jsonBody();
        $reason = trim((string) ($body['reason'] ?? 'Cancelled from wastage list')) ?: 'Cancelled from wastage list';

        try {
            Stock::deleteAdjustment($pdo, $id, $reason, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'cancel', 'stock', 'stock_wastage:' . $id, 'Cancelled wastage ' . ($row['adjustment_no'] ?? $id) . ' (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Wastage cancelled and stock restored.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function expiry(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.view');

        $settings = BestBefore::settings($pdo);
        $days = (int) $request->input('days', $settings['days']);
        if ($days < 1 || $days > 365) {
            $days = (int) $settings['days'];
        }
        $watch = BestBefore::watch($pdo, $settings);

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => Stock::expiring($pdo, $days),
                'days' => $days,
                'best_before_settings' => $settings,
                'best_before_summary' => BestBefore::summary($watch),
            ],
        ]);
    }

    public function valuation(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.view');

        $rows = $pdo->query(
            'SELECT p.id, p.name, p.sku, p.stock_qty, u.symbol AS unit_symbol,
                    c.name AS category_name,
                    COALESCE(SUM(sb.quantity * sb.purchase_price), 0) AS stock_value,
                    COALESCE(AVG(NULLIF(sb.purchase_price, 0)), p.purchase_price) AS avg_cost
             FROM products p
             JOIN units u ON u.id = p.base_unit_id
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN stock_batches sb ON sb.product_id = p.id
             GROUP BY p.id, p.name, p.sku, p.stock_qty, u.symbol, c.name, p.purchase_price
             HAVING p.stock_qty > 0
             ORDER BY stock_value DESC'
        )->fetchAll();

        $total = 0.0;
        foreach ($rows as $row) {
            $total += (float) $row['stock_value'];
        }

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => $rows,
                'total' => $total,
            ],
        ]);
    }

    public function showBatch(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.adjust');

        $id = (int) ($params['id'] ?? 0);
        $batch = Stock::batchFind($pdo, $id);
        if (!$batch) {
            $this->jsonResponse(['ok' => false, 'message' => 'Batch not found.'], 404);
        }

        $this->jsonResponse(['ok' => true, 'data' => ['batch' => $batch]]);
    }

    public function updateBatch(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.adjust');

        $id = (int) ($params['id'] ?? 0);
        if (!Stock::batchFind($pdo, $id)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Batch not found.'], 404);
        }

        $body = $this->jsonBody();
        $values = [
            'batch_no' => trim((string) ($body['batch_no'] ?? '')),
            'location' => trim((string) ($body['location'] ?? '')),
            'expiry_date' => trim((string) ($body['expiry_date'] ?? '')),
            'status' => (string) ($body['status'] ?? 'active'),
        ];

        if ($values['batch_no'] === '' || $values['location'] === '') {
            $this->jsonResponse(['ok' => false, 'message' => 'Batch number and location are required.'], 422);
        }
        if (!in_array($values['status'], ['active', 'expired', 'exhausted', 'damaged', 'negative'], true)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Batch status is invalid.'], 422);
        }

        Stock::updateBatch($pdo, $id, $values);
        AuditLog::log($pdo, Auth::id(), 'update', 'stock', (string) $id, 'Batch updated (React): ' . $values['batch_no']);
        $this->jsonResponse(['ok' => true, 'message' => 'Batch details updated successfully.']);
    }

    public function showMovement(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.adjust');

        $id = (int) ($params['id'] ?? 0);
        $movement = Stock::movementFind($pdo, $id);
        if (!$movement) {
            $this->jsonResponse(['ok' => false, 'message' => 'Stock movement not found.'], 404);
        }

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'movement' => $movement,
                'products' => Stock::activeProducts($pdo),
                'batches' => array_values(Stock::adjustmentBatches($pdo)),
                'movement_types' => [
                    'opening' => 'Opening (+)',
                    'purchase_add' => 'Purchase add (+)',
                    'sale_deduct' => 'Sale deduct (-)',
                    'adjustment_add' => 'Adjustment add (+)',
                    'adjustment_deduct' => 'Adjustment deduct (-)',
                    'wastage' => 'Wastage (-)',
                    'transfer_in' => 'Transfer in (+)',
                    'transfer_out' => 'Transfer out (-)',
                    'sales_return_in' => 'Sales return in (+)',
                    'purchase_return_out' => 'Purchase return out (-)',
                ],
            ],
        ]);
    }

    public function updateMovement(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.adjust');

        $id = (int) ($params['id'] ?? 0);
        if (!Stock::movementFind($pdo, $id)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Stock movement not found.'], 404);
        }

        $body = $this->jsonBody();
        $values = [
            'product_id' => (int) ($body['product_id'] ?? 0),
            'batch_id' => (int) ($body['batch_id'] ?? 0),
            'movement_type' => (string) ($body['movement_type'] ?? ''),
            'quantity' => (float) ($body['quantity'] ?? 0),
            'unit_cost' => max(0.0, (float) ($body['unit_cost'] ?? 0)),
            'movement_date' => trim((string) ($body['movement_date'] ?? date('Y-m-d'))),
            'notes' => trim((string) ($body['notes'] ?? '')),
        ];

        if ($values['product_id'] < 1 || $values['batch_id'] < 1 || $values['movement_type'] === '' || $values['quantity'] <= 0) {
            $this->jsonResponse(['ok' => false, 'message' => 'Product, batch, movement type, and positive quantity are required.'], 422);
        }

        try {
            Stock::updateMovement($pdo, $id, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'update', 'stock', 'stock_movement:' . $id, 'Corrected stock movement (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Stock movement corrected safely.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function deleteMovement(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'stock.adjust');

        $id = (int) ($params['id'] ?? 0);
        if (!Stock::movementFind($pdo, $id)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Stock movement not found.'], 404);
        }

        $body = $this->jsonBody();
        $reason = trim((string) ($body['reason'] ?? 'Cancelled from movement list')) ?: 'Cancelled from movement list';

        try {
            Stock::deleteMovement($pdo, $id, $reason, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'cancel', 'stock', 'stock_movement:' . $id, 'Cancelled movement #' . $id . ' (React)');
            $this->jsonResponse(['ok' => true, 'message' => 'Stock movement cancelled and reversed safely.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }
}
