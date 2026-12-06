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
use PDOException;
use RuntimeException;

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
