<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\BranchContext;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\BestBefore;
use App\Models\Location;
use App\Models\Stock;
use App\Services\UnitConversionService;
use RuntimeException;
use Throwable;

final class StockController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.view');
        $this->view('stock/summary', $this->pageData($pdo, 'Stock Summary', 'stock-summary', [
            'rows' => Stock::summary($pdo),
            'transferDetails' => Stock::summaryTransferDetails(
                $pdo,
                BranchContext::isHub($pdo) ? null : BranchContext::locationName($pdo)
            ),
            'canViewBranchTransfers' => Auth::hasPermission($pdo, 'branch.transfer'),
            'activeTab' => 'summary',
        ]));
    }

    public function movements(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.view');
        $this->view('stock/movements', $this->pageData($pdo, 'Stock Movements', 'stock-movements', [
            'rows' => Stock::movements($pdo),
            'canEdit' => Auth::hasPermission($pdo, 'stock.adjust'),
            'canDelete' => Auth::hasPermission($pdo, 'stock.adjust'),
            'activeTab' => 'movements',
        ]));
    }

    public function openingForm(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.adjust');
        $this->renderOpening($pdo, [
            'received_date' => date('Y-m-d'),
            'location' => 'Main Store',
            'rows' => [['product_id' => '', 'batch_no' => '', 'quantity' => '', 'purchase_price' => '0', 'expiry_date' => '']],
        ], []);
    }

    public function openingStore(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.adjust');

        $values = [
            'received_date' => trim((string) $request->input('received_date', '')),
            'location' => trim((string) $request->input('location', 'Main Store')),
            'rows' => $this->postedRows($request, 'rows', ['product_id', 'batch_no', 'quantity', 'purchase_price', 'expiry_date']),
        ];
        $errors = [];

        if (!$this->validDate($values['received_date'])) {
            $errors[] = 'Enter a valid received date.';
        }
        if ($values['location'] === '') {
            $errors[] = 'Location is required.';
        }
        if ($values['rows'] === []) {
            $errors[] = 'Add at least one opening stock row.';
        }

        $rows = [];
        foreach ($values['rows'] as $index => $row) {
            $label = 'Opening stock row ' . ($index + 1);
            if ((int) $row['product_id'] < 1) {
                $errors[] = $label . ': select a product.';
            }
            if (trim((string) $row['batch_no']) === '') {
                $errors[] = $label . ': batch number is required.';
            }
            if (!is_numeric($row['quantity']) || (float) $row['quantity'] <= 0) {
                $errors[] = $label . ': quantity must be greater than zero.';
            }
            if (!is_numeric($row['purchase_price']) || (float) $row['purchase_price'] < 0) {
                $errors[] = $label . ': purchase rate cannot be negative.';
            }
            if (trim((string) $row['expiry_date']) !== '' && !$this->validDate((string) $row['expiry_date'])) {
                $errors[] = $label . ': expiry date is invalid.';
            }
            if (mb_strlen(trim((string) $row['batch_no'])) > 80) {
                $errors[] = $label . ': batch number is too long.';
            }
            $rows[] = [
                'product_id' => (int) $row['product_id'],
                'batch_no' => trim((string) $row['batch_no']),
                'quantity' => (float) $row['quantity'],
                'purchase_price' => (float) $row['purchase_price'],
                'expiry_date' => trim((string) $row['expiry_date']),
                'location' => $values['location'],
                'received_date' => $values['received_date'],
            ];
        }

        if ($errors !== []) {
            $this->renderOpening($pdo, $values, $errors);
            return;
        }

        try {
            $batchIds = Stock::addOpening($pdo, $rows, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'create',
                'stock',
                'opening:' . implode(',', $batchIds),
                'Opening stock posted for ' . count($rows) . ' batch(es) at ' . $values['location']
            );
            flash('Opening stock posted successfully.');
            $this->redirect('stock/opening');
        } catch (Throwable $exception) {
            $this->renderOpening($pdo, $values, ['Opening stock could not be posted: ' . $exception->getMessage()]);
        }
    }

    public function adjustments(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.view');
        $this->view('stock/adjustments', $this->pageData($pdo, 'Stock Adjustments', 'stock-adjustment', [
            'rows' => Stock::adjustments($pdo),
            'canEdit' => Auth::hasPermission($pdo, 'stock.adjust'),
            'canDelete' => Auth::hasPermission($pdo, 'stock.adjust'),
            'activeTab' => 'adjustments',
        ]));
    }

    public function adjustmentForm(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.adjust');
        $this->renderAdjustment($pdo, [
            'product_id' => (int) $request->input('product_id', 0),
            'batch_id' => (int) $request->input('batch_id', 0),
            'adjustment_type' => 'deduct',
            'quantity' => '',
            'reason' => '',
            'adjustment_date' => date('Y-m-d'),
        ], []);
    }

    public function adjustmentStore(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.adjust');

        $values = [
            'product_id' => (int) $request->input('product_id', 0),
            'batch_id' => (int) $request->input('batch_id', 0),
            'adjustment_type' => (string) $request->input('adjustment_type', 'deduct'),
            'quantity' => trim((string) $request->input('quantity', '')),
            'reason' => trim((string) $request->input('reason', '')),
            'adjustment_date' => trim((string) $request->input('adjustment_date', '')),
        ];
        $errors = $this->adjustmentErrors($pdo, $values);

        if ($errors !== []) {
            $this->renderAdjustment($pdo, $values, $errors);
            return;
        }

        try {
            $id = Stock::adjust($pdo, $values, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'adjust',
                'stock',
                (string) $id,
                'Stock ' . $values['adjustment_type'] . ' of ' . $values['quantity'] . ' for ' . $values['reason']
            );
            flash('Stock adjustment saved successfully.');
            $this->redirect('stock/adjustments');
        } catch (Throwable $exception) {
            $this->renderAdjustment($pdo, $values, ['Stock adjustment could not be saved: ' . $exception->getMessage()]);
        }
    }

    public function adjustmentEdit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.adjust');
        $id = (int) $params['id'];
        $row = Stock::adjustmentFind($pdo, $id);
        if (!$row) {
            $this->redirect('stock/adjustments');
        }
        $this->renderAdjustment($pdo, [
            'product_id' => (int) $row['product_id'],
            'batch_id' => (int) $row['batch_id'],
            'adjustment_type' => (string) $row['adjustment_type'],
            'quantity' => (string) $row['quantity'],
            'reason' => (string) $row['reason'],
            'adjustment_date' => (string) $row['adjustment_date'],
        ], [], $id);
    }

    public function adjustmentUpdate(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.adjust');
        $id = (int) $params['id'];
        if (!Stock::adjustmentFind($pdo, $id)) {
            $this->redirect('stock/adjustments');
        }

        $values = [
            'product_id' => (int) $request->input('product_id', 0),
            'batch_id' => (int) $request->input('batch_id', 0),
            'adjustment_type' => (string) $request->input('adjustment_type', 'deduct'),
            'quantity' => trim((string) $request->input('quantity', '')),
            'reason' => trim((string) $request->input('reason', '')),
            'adjustment_date' => trim((string) $request->input('adjustment_date', '')),
        ];
        $errors = $this->adjustmentErrors($pdo, $values);
        if ($errors !== []) {
            $this->renderAdjustment($pdo, $values, $errors, $id);
            return;
        }

        try {
            Stock::updateAdjustment($pdo, $id, $values, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'update',
                'stock',
                'stock_adjustment:' . $id,
                'Corrected stock adjustment to ' . $values['adjustment_type'] . ' '
                    . $values['quantity'] . ' for ' . $values['reason']
            );
            flash('Stock adjustment corrected. Previous stock effect was reversed safely.');
            $this->redirect('stock/adjustments');
        } catch (Throwable $exception) {
            $this->renderAdjustment(
                $pdo,
                $values,
                ['Stock adjustment could not be corrected: ' . $exception->getMessage()],
                $id
            );
        }
    }

    public function adjustmentDelete(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.adjust');
        $id = (int) $params['id'];
        $row = Stock::adjustmentFind($pdo, $id);
        if (!$row) {
            $this->redirect('stock/adjustments');
        }
        $reason = $this->deleteReason($request);
        try {
            Stock::deleteAdjustment($pdo, $id, $reason, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'cancel',
                'stock',
                'stock_adjustment:' . $id,
                'Cancelled adjustment ' . $row['adjustment_no'] . ' and reversed its stock effect. Reason: ' . $reason
            );
            flash('Stock adjustment cancelled and its stock effect reversed.');
        } catch (Throwable $exception) {
            flash('Stock adjustment could not be cancelled: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('stock/adjustments');
    }

    public function packing(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.view');
        $this->view('stock/packing', $this->pageData($pdo, 'Stock Packing', 'stock-packing', [
            'rows' => Stock::transfers($pdo, 'packing'),
            'canEdit' => Auth::hasPermission($pdo, 'stock.transfer'),
            'canDelete' => Auth::hasPermission($pdo, 'stock.transfer'),
            'activeTab' => 'packing',
        ]));
    }

    public function packingForm(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.transfer');
        $prefillProduct = (int) $request->input('product_id', 0);
        $prefillUnit = (int) $request->input('unit_id', 0);
        $prefillQty = (float) $request->input('qty', 0);
        $this->renderPacking($pdo, [
            'from_location' => Stock::BULK_LOCATION,
            'packing_date' => date('Y-m-d'),
            'notes' => '',
            'rows' => [[
                'product_id' => $prefillProduct > 0 ? (string) $prefillProduct : '',
                'unit_id' => $prefillUnit > 0 ? (string) $prefillUnit : '',
                'batch_id' => '',
                'quantity' => $prefillQty > 0 ? rtrim(rtrim(number_format($prefillQty, 4, '.', ''), '0'), '.') : '',
            ]],
        ], []);
    }

    public function packingStore(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.transfer');

        [$values, $items, $errors] = $this->parsePackingInput($request, $pdo);
        if ($errors !== []) {
            $this->renderPacking($pdo, $values, $errors);
            return;
        }

        $header = [
            'from_location' => $values['from_location'],
            'to_location' => Stock::PACKED_LOCATION,
            'transfer_date' => $values['packing_date'],
            'transfer_type' => 'packing',
            'notes' => $values['notes'],
        ];

        try {
            $id = Stock::transfer($pdo, $header, $items, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'create',
                'stock',
                'stock_packing:' . $id,
                'Packed ' . count($items) . ' line(s) from ' . $values['from_location'] . ' into Packed Stock'
            );
            flash('Packing recorded. Pack stock is now available for sale before bulk stock.');
            $this->redirect('stock/packing');
        } catch (Throwable $exception) {
            $this->renderPacking($pdo, $values, ['Packing could not be recorded: ' . $exception->getMessage()]);
        }
    }

    public function packingView(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.view');
        $transfer = Stock::transferFind($pdo, (int) $params['id']);
        if (!$transfer || (string) ($transfer['transfer_type'] ?? '') !== 'packing') {
            $this->redirect('stock/packing');
        }
        $this->view('stock/transfer_view', $this->pageData($pdo, 'Packing ' . $transfer['transfer_no'], 'stock-packing', [
            'transfer' => $transfer,
            'items' => Stock::transferItems($pdo, (int) $transfer['id']),
            'canEdit' => Auth::hasPermission($pdo, 'stock.transfer'),
            'canDelete' => Auth::hasPermission($pdo, 'stock.transfer'),
            'isPacking' => true,
            'activeTab' => 'packing',
        ]));
    }

    public function packingEdit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.transfer');
        $transfer = Stock::transferFind($pdo, (int) $params['id']);
        if (!$transfer || (string) ($transfer['transfer_type'] ?? '') !== 'packing') {
            $this->redirect('stock/packing');
        }
        $rows = Stock::transferItemFormRows($pdo, (int) $transfer['id']);
        $this->renderPacking($pdo, [
            'from_location' => (string) $transfer['from_location'],
            'packing_date' => (string) $transfer['transfer_date'],
            'notes' => (string) ($transfer['notes'] ?? ''),
            'rows' => $rows,
        ], [], (int) $transfer['id'], array_column($rows, 'batch_id'));
    }

    public function packingUpdate(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.transfer');
        $id = (int) $params['id'];
        $transfer = Stock::transferFind($pdo, $id);
        if (!$transfer || (string) ($transfer['transfer_type'] ?? '') !== 'packing') {
            $this->redirect('stock/packing');
        }

        [$values, $items, $errors] = $this->parsePackingInput($request, $pdo);
        if ($errors !== []) {
            $this->renderPacking($pdo, $values, $errors, $id);
            return;
        }

        $header = [
            'from_location' => $values['from_location'],
            'to_location' => Stock::PACKED_LOCATION,
            'transfer_date' => $values['packing_date'],
            'transfer_type' => 'packing',
            'notes' => $values['notes'],
        ];

        try {
            Stock::updateTransfer($pdo, $id, $header, $items, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'update',
                'stock',
                'stock_packing:' . $id,
                'Corrected packing ' . $transfer['transfer_no'] . '. Previous stock effect was reversed safely.'
            );
            flash('Packing corrected. Previous stock effect was reversed safely.');
            $this->redirect('stock/packing');
        } catch (Throwable $exception) {
            $this->renderPacking($pdo, $values, ['Packing could not be corrected: ' . $exception->getMessage()], $id);
        }
    }

    public function packingDelete(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.transfer');
        $id = (int) $params['id'];
        $transfer = Stock::transferFind($pdo, $id);
        if (!$transfer || (string) ($transfer['transfer_type'] ?? '') !== 'packing') {
            $this->redirect('stock/packing');
        }
        $reason = $this->deleteReason($request);
        try {
            Stock::deleteTransfer($pdo, $id, $reason, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'cancel',
                'stock',
                'stock_packing:' . $id,
                'Cancelled packing ' . $transfer['transfer_no'] . ' and restored bulk stock. Reason: ' . $reason
            );
            flash('Packing cancelled and bulk stock restored.');
        } catch (Throwable $exception) {
            flash('Packing could not be cancelled: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('stock/packing');
    }

    public function wastages(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.view');
        $this->view('stock/wastages', $this->pageData($pdo, 'Stock Wastage', 'stock-wastage', [
            'rows' => Stock::adjustments($pdo, 'wastage'),
            'canEdit' => Auth::hasPermission($pdo, 'stock.adjust'),
            'canDelete' => Auth::hasPermission($pdo, 'stock.adjust'),
            'activeTab' => 'wastage',
        ]));
    }

    public function wastageForm(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.adjust');
        $this->renderWastage($pdo, [
            'product_id' => (int) $request->input('product_id', 0),
            'unit_id' => (int) $request->input('unit_id', 0),
            'batch_id' => (int) $request->input('batch_id', 0),
            'quantity' => '',
            'reason' => '',
            'adjustment_date' => date('Y-m-d'),
        ], []);
    }

    public function wastageStore(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.adjust');

        $values = [
            'product_id' => (int) $request->input('product_id', 0),
            'unit_id' => (int) $request->input('unit_id', 0),
            'batch_id' => (int) $request->input('batch_id', 0),
            'adjustment_type' => 'wastage',
            'quantity' => trim((string) $request->input('quantity', '')),
            'reason' => trim((string) $request->input('reason', '')),
            'adjustment_date' => trim((string) $request->input('adjustment_date', '')),
        ];
        $errors = $this->wastageErrors($pdo, $values);
        if ($errors !== []) {
            $this->renderWastage($pdo, $values, $errors);
            return;
        }

        try {
            $id = Stock::adjust($pdo, $values, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'adjust',
                'stock',
                'stock_wastage:' . $id,
                'Wastage of ' . $values['quantity'] . ' recorded with reason: ' . $values['reason']
            );
            flash('Wastage recorded and base stock reduced safely.');
            $this->redirect('stock/wastage');
        } catch (Throwable $exception) {
            $this->renderWastage($pdo, $values, ['Wastage could not be recorded: ' . $exception->getMessage()]);
        }
    }

    public function wastageEdit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.adjust');
        $row = Stock::adjustmentFind($pdo, (int) $params['id']);
        if (!$row || (string) $row['adjustment_type'] !== 'wastage') {
            $this->redirect('stock/wastage');
        }
        $this->renderWastage($pdo, [
            'product_id' => (int) $row['product_id'],
            'unit_id' => (int) ($row['unit_id'] ?? 0),
            'batch_id' => (int) $row['batch_id'],
            'quantity' => (string) $row['quantity'],
            'reason' => (string) $row['reason'],
            'adjustment_date' => (string) $row['adjustment_date'],
        ], [], (int) $row['id']);
    }

    public function wastageUpdate(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.adjust');
        $id = (int) $params['id'];
        $row = Stock::adjustmentFind($pdo, $id);
        if (!$row || (string) $row['adjustment_type'] !== 'wastage') {
            $this->redirect('stock/wastage');
        }

        $values = [
            'product_id' => (int) $request->input('product_id', 0),
            'unit_id' => (int) $request->input('unit_id', 0),
            'batch_id' => (int) $request->input('batch_id', 0),
            'adjustment_type' => 'wastage',
            'quantity' => trim((string) $request->input('quantity', '')),
            'reason' => trim((string) $request->input('reason', '')),
            'adjustment_date' => trim((string) $request->input('adjustment_date', '')),
        ];
        $errors = $this->wastageErrors($pdo, $values);
        if ($errors !== []) {
            $this->renderWastage($pdo, $values, $errors, $id);
            return;
        }

        try {
            Stock::updateAdjustment($pdo, $id, $values, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'update',
                'stock',
                'stock_wastage:' . $id,
                'Corrected wastage to ' . $values['quantity'] . '. Previous stock effect was reversed safely.'
            );
            flash('Wastage corrected. Previous stock effect was reversed safely.');
            $this->redirect('stock/wastage');
        } catch (Throwable $exception) {
            $this->renderWastage($pdo, $values, ['Wastage could not be corrected: ' . $exception->getMessage()], $id);
        }
    }

    public function wastageDelete(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.adjust');
        $id = (int) $params['id'];
        $row = Stock::adjustmentFind($pdo, $id);
        if (!$row || (string) $row['adjustment_type'] !== 'wastage') {
            $this->redirect('stock/wastage');
        }
        $reason = $this->deleteReason($request);
        try {
            Stock::deleteAdjustment($pdo, $id, $reason, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'cancel',
                'stock',
                'stock_wastage:' . $id,
                'Cancelled wastage ' . $row['adjustment_no'] . ' and restored stock. Reason: ' . $reason
            );
            flash('Wastage cancelled and stock restored.');
        } catch (Throwable $exception) {
            flash('Wastage could not be cancelled: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('stock/wastage');
    }

    public function transfers(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.view');
        $this->view('stock/transfers', $this->pageData($pdo, 'Stock Transfers', 'stock-transfer', [
            'rows' => Stock::transfers($pdo, 'transfer'),
            'canEdit' => Auth::hasPermission($pdo, 'stock.transfer'),
            'canDelete' => Auth::hasPermission($pdo, 'stock.transfer'),
            'activeTab' => 'transfers',
        ]));
    }

    public function transferForm(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.transfer');
        $this->renderTransfer($pdo, [
            'from_location' => 'Main Store',
            'to_location' => '',
            'transfer_date' => date('Y-m-d'),
            'notes' => '',
            'rows' => [['product_id' => '', 'unit_id' => '', 'batch_id' => '', 'quantity' => '']],
        ], []);
    }

    public function transferStore(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.transfer');

        $values = [
            'from_location' => trim((string) $request->input('from_location', '')),
            'to_location' => trim((string) $request->input('to_location', '')),
            'transfer_date' => trim((string) $request->input('transfer_date', '')),
            'notes' => trim((string) $request->input('notes', '')),
            'rows' => $this->postedRows($request, 'items', ['product_id', 'unit_id', 'batch_id', 'quantity']),
        ];
        [$values, $items, $errors] = $this->parseTransferInput($request, $pdo);

        if ($errors !== []) {
            $this->renderTransfer($pdo, $values, $errors);
            return;
        }

        try {
            $id = Stock::transfer($pdo, $values, $items, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'transfer',
                'stock',
                (string) $id,
                'Transferred ' . count($items) . ' batch(es) from ' . $values['from_location'] . ' to ' . $values['to_location']
            );
            flash('Stock transfer completed successfully.');
            $this->redirect('stock/transfers');
        } catch (Throwable $exception) {
            $this->renderTransfer($pdo, $values, ['Stock transfer could not be completed: ' . $exception->getMessage()]);
        }
    }

    public function transferView(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.view');
        $id = (int) $params['id'];
        $transfer = Stock::transferFind($pdo, $id);
        if (!$transfer) {
            $this->redirect('stock/transfers');
        }
        $this->view('stock/transfer_view', $this->pageData($pdo, 'Transfer ' . $transfer['transfer_no'], 'stock-transfer', [
            'transfer' => $transfer,
            'items' => Stock::transferItems($pdo, $id),
            'canEdit' => Auth::hasPermission($pdo, 'stock.transfer'),
            'canDelete' => Auth::hasPermission($pdo, 'stock.transfer'),
            'activeTab' => 'transfers',
        ]));
    }

    public function transferEdit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.transfer');
        $id = (int) $params['id'];
        $transfer = Stock::transferFind($pdo, $id);
        if (!$transfer) {
            $this->redirect('stock/transfers');
        }
        $rows = Stock::transferItemFormRows($pdo, $id);
        $batchIds = [];
        foreach ($rows as $row) {
            if ((int) ($row['batch_id'] ?? 0) > 0) {
                $batchIds[] = (int) $row['batch_id'];
            }
        }
        $this->renderTransfer($pdo, [
            'from_location' => (string) $transfer['from_location'],
            'to_location' => (string) $transfer['to_location'],
            'transfer_date' => (string) $transfer['transfer_date'],
            'notes' => (string) ($transfer['notes'] ?? ''),
            'rows' => $rows,
        ], [], $id, $batchIds);
    }

    public function transferUpdate(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.transfer');
        $id = (int) $params['id'];
        $transfer = Stock::transferFind($pdo, $id);
        if (!$transfer) {
            $this->redirect('stock/transfers');
        }

        [$values, $items, $errors] = $this->parseTransferInput($request, $pdo);
        if ($errors !== []) {
            $this->renderTransfer($pdo, $values, $errors, $id);
            return;
        }

        try {
            Stock::updateTransfer($pdo, $id, $values, $items, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'update',
                'stock',
                'stock_transfer:' . $id,
                'Corrected transfer ' . $transfer['transfer_no'] . ' from '
                    . $values['from_location'] . ' to ' . $values['to_location']
                    . '. Original stock effect was reversed safely.'
            );
            flash('Stock transfer corrected. Previous stock effect was reversed safely.');
            $this->redirect('stock/transfers');
        } catch (Throwable $exception) {
            $this->renderTransfer(
                $pdo,
                $values,
                ['Stock transfer could not be corrected: ' . $exception->getMessage()],
                $id
            );
        }
    }

    public function transferDelete(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.transfer');
        $id = (int) $params['id'];
        $transfer = Stock::transferFind($pdo, $id);
        if (!$transfer) {
            $this->redirect('stock/transfers');
        }
        $reason = $this->deleteReason($request);
        try {
            Stock::deleteTransfer($pdo, $id, $reason, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'cancel',
                'stock',
                'stock_transfer:' . $id,
                'Cancelled transfer ' . $transfer['transfer_no'] . ' and reversed its stock effect. Reason: ' . $reason
            );
            flash('Stock transfer cancelled and its stock effect reversed.');
        } catch (Throwable $exception) {
            flash('Stock transfer could not be cancelled: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('stock/transfers');
    }

    public function movementEdit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.adjust');
        $id = (int) $params['id'];
        $movement = Stock::movementFind($pdo, $id);
        if (!$movement) {
            $this->redirect('stock/movements');
        }
        $this->renderMovementForm($pdo, [
            'product_id' => (int) $movement['product_id'],
            'batch_id' => (int) $movement['batch_id'],
            'movement_type' => (string) $movement['movement_type'],
            'quantity' => (string) abs((float) $movement['quantity']),
            'unit_cost' => (string) $movement['unit_cost'],
            'movement_date' => substr((string) $movement['movement_date'], 0, 10),
            'notes' => (string) ($movement['notes'] ?? ''),
        ], [], $id);
    }

    public function movementUpdate(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.adjust');
        $id = (int) $params['id'];
        if (!Stock::movementFind($pdo, $id)) {
            $this->redirect('stock/movements');
        }

        $values = [
            'product_id' => (int) $request->input('product_id', 0),
            'batch_id' => (int) $request->input('batch_id', 0),
            'movement_type' => (string) $request->input('movement_type', ''),
            'quantity' => trim((string) $request->input('quantity', '')),
            'unit_cost' => trim((string) $request->input('unit_cost', '0')),
            'movement_date' => trim((string) $request->input('movement_date', '')),
            'notes' => trim((string) $request->input('notes', '')),
        ];
        $errors = $this->movementErrors($pdo, $values);
        if ($errors !== []) {
            $this->renderMovementForm($pdo, $values, $errors, $id);
            return;
        }

        try {
            Stock::updateMovement($pdo, $id, $values, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'update',
                'stock',
                'stock_movement:' . $id,
                'Corrected ledger movement #' . $id . ' to ' . $values['movement_type']
                    . ' ' . $values['quantity'] . '. Original effect was reversed safely.'
            );
            flash('Stock movement corrected. Previous stock effect was reversed safely.');
            $this->redirect('stock/movements');
        } catch (Throwable $exception) {
            $this->renderMovementForm(
                $pdo,
                $values,
                ['Stock movement could not be corrected: ' . $exception->getMessage()],
                $id
            );
        }
    }

    public function movementDelete(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.adjust');
        $id = (int) $params['id'];
        $movement = Stock::movementFind($pdo, $id);
        if (!$movement) {
            $this->redirect('stock/movements');
        }
        $reason = $this->deleteReason($request);
        try {
            Stock::deleteMovement($pdo, $id, $reason, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'cancel',
                'stock',
                'stock_movement:' . $id,
                'Cancelled ledger movement #' . $id . ' and reversed its stock effect. Reason: ' . $reason
            );
            flash('Stock movement cancelled and its stock effect reversed.');
        } catch (Throwable $exception) {
            flash('Stock movement could not be cancelled: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('stock/movements');
    }

    public function batches(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.view');
        $this->view('stock/batches', $this->pageData($pdo, 'Batch Management', 'batches', [
            'rows' => Stock::batches($pdo),
            'activeTab' => 'batches',
        ]));
    }

    public function batchEdit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.adjust');
        $batch = Stock::batchFind($pdo, (int) $params['id']);
        if (!$batch) {
            $this->redirect('stock/batches');
        }
        $this->renderBatchForm($pdo, $batch, []);
    }

    public function batchUpdate(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.adjust');
        $id = (int) $params['id'];
        $existing = Stock::batchFind($pdo, $id);
        if (!$existing) {
            $this->redirect('stock/batches');
        }

        $values = [
            'batch_no' => trim((string) $request->input('batch_no', '')),
            'expiry_date' => trim((string) $request->input('expiry_date', '')),
            'location' => trim((string) $request->input('location', '')),
            'status' => (string) $request->input('status', 'active'),
        ];
        $errors = [];
        if ($values['batch_no'] === '' || mb_strlen($values['batch_no']) > 80) {
            $errors[] = 'Batch number is required and cannot exceed 80 characters.';
        }
        if ($values['location'] === '' || mb_strlen($values['location']) > 120) {
            $errors[] = 'Location is required and cannot exceed 120 characters.';
        }
        if ($values['expiry_date'] !== '' && !$this->validDate($values['expiry_date'])) {
            $errors[] = 'Enter a valid expiry date.';
        }
        if (!in_array($values['status'], ['active', 'expired', 'exhausted', 'damaged', 'negative'], true)) {
            $errors[] = 'Batch status is invalid.';
        }
        if ($errors !== []) {
            $this->renderBatchForm($pdo, array_merge($existing, $values), $errors);
            return;
        }

        Stock::updateBatch($pdo, $id, $values);
        AuditLog::log($pdo, Auth::id(), 'update', 'stock', (string) $id, 'Batch updated: ' . $values['batch_no']);
        flash('Batch details updated successfully.');
        $this->redirect('stock/batches');
    }

    public function expiry(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.view');
        $settings = BestBefore::settings($pdo);
        $days = (int) $request->input('days', $settings['days']);
        if ($days < 1 || $days > 365) {
            $days = $settings['days'];
        }
        $watch = BestBefore::watch($pdo, $settings);
        $this->view('stock/expiry', $this->pageData($pdo, 'Expiry Management', 'expiry', [
            'rows' => Stock::expiring($pdo, $days),
            'days' => $days,
            'activeTab' => 'batches',
            'bestBeforeSettings' => $settings,
            'bestBeforeSummary' => BestBefore::summary($watch),
        ]));
    }

    public function lowStock(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.view');
        $rows = $pdo->query(
            'SELECT p.*, u.name AS unit_name, u.symbol AS unit_symbol,
                    c.name AS category_name
             FROM products p
             JOIN units u ON u.id = p.base_unit_id
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE p.status = 1
               AND ((p.min_stock > 0 AND p.stock_qty <= p.min_stock) OR p.stock_qty <= 0)
             ORDER BY p.stock_qty, p.name'
        )->fetchAll();
        $this->view('stock/low_stock', $this->pageData($pdo, 'Low Stock Alerts', 'low-stock', [
            'rows' => $rows,
            'activeTab' => 'summary',
        ]));
    }

    public function valuation(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'stock.view');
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
        $this->view('stock/valuation', $this->pageData($pdo, 'Stock Valuation', 'stock-valuation', [
            'rows' => $rows,
            'total' => $total,
            'activeTab' => 'summary',
        ]));
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    private function renderOpening(\PDO $pdo, array $values, array $errors): void
    {
        $this->view('stock/opening', $this->pageData($pdo, 'Opening Stock', 'opening-stock', [
            'products' => Stock::activeProducts($pdo),
            'values' => $values,
            'errors' => $errors,
            'activeTab' => 'opening',
        ]));
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    private function renderAdjustment(\PDO $pdo, array $values, array $errors, ?int $editId = null): void
    {
        $batchId = (int) ($values['batch_id'] ?? 0);
        $this->view('stock/adjustment_form', $this->pageData(
            $pdo,
            $editId ? 'Edit Stock Adjustment' : 'New Stock Adjustment',
            'stock-adjustment',
            [
                'products' => Stock::activeProducts($pdo),
                'batches' => Stock::availableBatches($pdo, $batchId > 0 ? $batchId : null),
                'values' => $values,
                'errors' => $errors,
                'editId' => $editId,
                'formAction' => $editId ? url('stock/adjustments/' . $editId . '/edit') : url('stock/adjustments'),
                'heading' => $editId ? 'Edit Stock Adjustment' : 'New Stock Adjustment',
                'submitLabel' => $editId ? 'Save Correction' : 'Save Adjustment',
                'activeTab' => 'adjustments',
            ]
        ));
    }

    /**
     * @param array<string,mixed> $values
     * @param array<int,string> $errors
     * @param array<int,int> $includeBatchIds
     */
    private function renderPacking(
        \PDO $pdo,
        array $values,
        array $errors,
        ?int $editId = null,
        array $includeBatchIds = []
    ): void {
        $batches = Stock::packingBatches($pdo);
        foreach ($includeBatchIds as $includeBatchId) {
            $includeBatchId = (int) $includeBatchId;
            if ($includeBatchId < 1) {
                continue;
            }
            foreach (Stock::availableBatches($pdo, $includeBatchId) as $batch) {
                if ((int) ($batch['pack_unit_id'] ?? 0) === 0) {
                    $batches[(int) $batch['id']] = $batch;
                }
            }
        }
        $this->view('stock/packing_form', $this->pageData(
            $pdo,
            $editId ? 'Edit Packing' : 'New Packing',
            'stock-packing',
            [
                'products' => Stock::packingProducts($pdo),
                'batches' => array_values($batches),
                'values' => $values,
                'errors' => $errors,
                'editId' => $editId,
                'formAction' => $editId ? url('stock/packing/' . $editId . '/edit') : url('stock/packing'),
                'heading' => $editId ? 'Edit Packing' : 'New Packing',
                'submitLabel' => $editId ? 'Save Correction' : 'Record Packing',
                'activeTab' => 'packing',
            ]
        ));
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    private function renderWastage(
        \PDO $pdo,
        array $values,
        array $errors,
        ?int $editId = null
    ): void {
        $batchId = (int) ($values['batch_id'] ?? 0);
        $this->view('stock/wastage_form', $this->pageData(
            $pdo,
            $editId ? 'Edit Wastage' : 'Record Wastage',
            'stock-wastage',
            [
                'products' => Stock::transferProducts($pdo),
                'batches' => Stock::wastageBatches($pdo),
                'values' => $values,
                'errors' => $errors,
                'editId' => $editId,
                'formAction' => $editId ? url('stock/wastage/' . $editId . '/edit') : url('stock/wastage'),
                'heading' => $editId ? 'Edit Wastage' : 'Record Wastage',
                'submitLabel' => $editId ? 'Save Correction' : 'Record Wastage',
                'activeTab' => 'wastage',
            ]
        ));
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    private function renderTransfer(
        \PDO $pdo,
        array $values,
        array $errors,
        ?int $editId = null,
        array $includeBatchIds = []
    ): void {
        $batches = Stock::availableBatches($pdo);
        foreach ($includeBatchIds as $includeBatchId) {
            $includeBatchId = (int) $includeBatchId;
            if ($includeBatchId < 1) {
                continue;
            }
            foreach (Stock::availableBatches($pdo, $includeBatchId) as $batch) {
                $batches[(int) $batch['id']] = $batch;
            }
        }
        $this->view('stock/transfer_form', $this->pageData(
            $pdo,
            $editId ? 'Edit Stock Transfer' : 'New Stock Transfer',
            'stock-transfer',
            [
                'products' => Stock::transferProducts($pdo),
                'batches' => array_values($batches),
                'locations' => Location::all($pdo),
                'values' => $values,
                'errors' => $errors,
                'editId' => $editId,
                'formAction' => $editId ? url('stock/transfers/' . $editId . '/edit') : url('stock/transfers'),
                'heading' => $editId ? 'Edit Stock Transfer' : 'New Stock Transfer',
                'submitLabel' => $editId ? 'Save Correction' : 'Complete Transfer',
                'activeTab' => 'transfers',
            ]
        ));
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    private function renderMovementForm(\PDO $pdo, array $values, array $errors, ?int $editId = null): void
    {
        $batchId = (int) ($values['batch_id'] ?? 0);
        $this->view('stock/movement_form', $this->pageData(
            $pdo,
            $editId ? 'Edit Stock Movement' : 'Stock Movement',
            'stock-movements',
            [
                'products' => Stock::activeProducts($pdo),
                'batches' => Stock::availableBatches($pdo, $batchId > 0 ? $batchId : null),
                'movementTypes' => Stock::movementTypeLabels(),
                'values' => $values,
                'errors' => $errors,
                'editId' => $editId,
                'formAction' => $editId ? url('stock/movements/' . $editId . '/edit') : url('stock/movements'),
                'activeTab' => 'movements',
            ]
        ));
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    private function renderBatchForm(\PDO $pdo, array $values, array $errors): void
    {
        $this->view('stock/batch_form', $this->pageData($pdo, 'Edit Batch', 'batches', [
            'values' => $values,
            'errors' => $errors,
            'activeTab' => 'batches',
        ]));
    }

    /** @param array<string,mixed> $values @return array<int,string> */
    private function adjustmentErrors(\PDO $pdo, array $values): array
    {
        $errors = [];
        if ((int) $values['product_id'] < 1) {
            $errors[] = 'Select a product.';
        }
        if ((int) $values['batch_id'] < 1) {
            $errors[] = 'Select a stock batch.';
        } elseif (($batch = Stock::batchFind($pdo, (int) $values['batch_id'])) && (int) $batch['product_id'] !== (int) $values['product_id']) {
            $errors[] = 'The selected batch does not belong to this product.';
        }
        if (!in_array((string) $values['adjustment_type'], ['add', 'deduct'], true)) {
            $errors[] = 'Adjustment type is invalid.';
        }
        if (!is_numeric($values['quantity']) || (float) $values['quantity'] <= 0) {
            $errors[] = 'Quantity must be greater than zero.';
        }
        $reason = trim((string) $values['reason']);
        if ($reason === '' || mb_strlen($reason) > 255) {
            $errors[] = 'Reason is required and cannot exceed 255 characters.';
        }
        if (!$this->validDate((string) $values['adjustment_date'])) {
            $errors[] = 'Enter a valid adjustment date.';
        }
        return $errors;
    }

    /** @param array<string,mixed> $values @return array<int,string> */
    private function movementErrors(\PDO $pdo, array $values): array
    {
        $errors = [];
        if ((int) $values['product_id'] < 1) {
            $errors[] = 'Select a product.';
        }
        if ((int) $values['batch_id'] < 1) {
            $errors[] = 'Select a stock batch.';
        } elseif (($batch = Stock::batchFind($pdo, (int) $values['batch_id'])) && (int) $batch['product_id'] !== (int) $values['product_id']) {
            $errors[] = 'The selected batch does not belong to this product.';
        }
        if (!array_key_exists((string) $values['movement_type'], Stock::movementTypes())) {
            $errors[] = 'Select a valid movement type.';
        }
        if (!is_numeric($values['quantity']) || (float) $values['quantity'] <= 0) {
            $errors[] = 'Quantity must be greater than zero.';
        }
        if (!is_numeric($values['unit_cost']) || (float) $values['unit_cost'] < 0) {
            $errors[] = 'Unit cost cannot be negative.';
        }
        if (!$this->validDate((string) $values['movement_date'])) {
            $errors[] = 'Enter a valid movement date.';
        }
        if (mb_strlen(trim((string) $values['notes'])) > 255) {
            $errors[] = 'Notes cannot exceed 255 characters.';
        }
        return $errors;
    }

    /**
     * @return array{0:array<string,mixed>,1:array<int,array<string,mixed>>,2:array<int,string>}
     */
    private function parsePackingInput(Request $request, \PDO $pdo): array
    {
        $values = [
            'from_location' => trim((string) $request->input('from_location', Stock::BULK_LOCATION)),
            'packing_date' => trim((string) $request->input('packing_date', '')),
            'notes' => trim((string) $request->input('notes', '')),
            'rows' => $this->postedRows($request, 'items', ['product_id', 'unit_id', 'batch_id', 'quantity']),
        ];
        $errors = [];

        if ($values['from_location'] === '') {
            $errors[] = 'Source bulk location is required.';
        } elseif (strcasecmp($values['from_location'], Stock::PACKED_LOCATION) === 0) {
            $errors[] = 'Packed Stock cannot be used as the source for packing.';
        }
        if (!$this->validDate($values['packing_date'])) {
            $errors[] = 'Enter a valid packing date.';
        }
        if ($values['rows'] === []) {
            $errors[] = 'Add at least one packing row.';
        }

        $items = [];
        foreach ($values['rows'] as $index => $row) {
            $label = 'Packing row ' . ($index + 1);
            $productId = (int) $row['product_id'];
            $unitId = (int) $row['unit_id'];
            if ($productId < 1) {
                $errors[] = $label . ': select a product.';
                continue;
            }
            if ($unitId < 1) {
                $errors[] = $label . ': select a pack unit.';
                continue;
            }
            if (!is_numeric($row['quantity']) || (float) $row['quantity'] <= 0) {
                $errors[] = $label . ': number of packs must be greater than zero.';
                continue;
            }
            $unit = UnitConversionService::resolve($pdo, $productId, $unitId);
            if ((int) $unit['unit_id'] !== $unitId || (int) ($unit['is_base'] ?? 0) === 1) {
                $errors[] = $label . ': select an additional/pack unit for this product.';
                continue;
            }
            $batchId = (int) $row['batch_id'];
            if ($batchId > 0) {
                $batchStmt = $pdo->prepare('SELECT product_id, pack_unit_id FROM stock_batches WHERE id = ? LIMIT 1');
                $batchStmt->execute([$batchId]);
                $batch = $batchStmt->fetch();
                if (!$batch || (int) $batch['product_id'] !== $productId) {
                    $errors[] = $label . ': the selected batch does not belong to this product.';
                    continue;
                }
                if ((int) ($batch['pack_unit_id'] ?? 0) > 0) {
                    $errors[] = $label . ': packed stock cannot be used as the source for packing.';
                    continue;
                }
            }
            $items[] = [
                'product_id' => $productId,
                'unit_id' => $unitId,
                'conversion_factor' => (float) $unit['conversion_factor'],
                'batch_id' => $batchId,
                'quantity' => (float) $row['quantity'],
            ];
        }

        return [$values, $items, $errors];
    }

    /** @param array<string,mixed> $values @return array<int,string> */
    private function wastageErrors(\PDO $pdo, array $values): array
    {
        $errors = [];
        $productId = (int) $values['product_id'];
        $unitId = (int) $values['unit_id'];
        $batchId = (int) $values['batch_id'];
        if ($productId < 1) {
            $errors[] = 'Select a product.';
        }
        if ($unitId < 1) {
            $errors[] = 'Select the unit the wastage was measured in.';
        }
        if ($batchId < 1) {
            $errors[] = 'Select a stock batch.';
        }
        $batch = $batchId > 0 ? Stock::batchFind($pdo, $batchId) : null;
        if (!$batch) {
            if ($batchId > 0) {
                $errors[] = 'Select a valid stock batch.';
            }
        } elseif ((int) $batch['product_id'] !== $productId) {
            $errors[] = 'The selected batch does not belong to this product.';
        }

        if ($productId > 0 && $unitId > 0) {
            $unit = UnitConversionService::resolve($pdo, $productId, $unitId);
            if ((int) $unit['unit_id'] !== $unitId) {
                $errors[] = 'The selected unit is not available for this product.';
            }
            if ($batch && (int) ($batch['pack_unit_id'] ?? 0) > 0
                && (int) $batch['pack_unit_id'] !== $unitId) {
                $errors[] = 'This batch is packed as ' . (string) ($batch['pack_unit_name'] ?: 'another unit')
                    . '. Select the same unit or choose a bulk batch.';
            }
        }
        if (!is_numeric($values['quantity']) || (float) $values['quantity'] <= 0) {
            $errors[] = 'Wastage quantity must be greater than zero.';
        }
        $reason = trim((string) $values['reason']);
        if ($reason === '' || mb_strlen($reason) > 255) {
            $errors[] = 'Reason is required and cannot exceed 255 characters.';
        }
        if (!$this->validDate((string) $values['adjustment_date'])) {
            $errors[] = 'Enter a valid wastage date.';
        }
        return $errors;
    }

    /**
     * @return array{0:array<string,mixed>,1:array<int,array<string,mixed>>,2:array<int,string>}
     */
    private function parseTransferInput(Request $request, \PDO $pdo): array
    {
        $values = [
            'from_location' => trim((string) $request->input('from_location', '')),
            'to_location' => trim((string) $request->input('to_location', '')),
            'transfer_date' => trim((string) $request->input('transfer_date', '')),
            'notes' => trim((string) $request->input('notes', '')),
            'transfer_type' => 'transfer',
            'rows' => $this->postedRows($request, 'items', ['product_id', 'unit_id', 'batch_id', 'quantity']),
        ];
        $errors = [];

        if ($values['from_location'] === '' || $values['to_location'] === '') {
            $errors[] = 'Both source and destination locations are required.';
        } elseif (strcasecmp($values['from_location'], $values['to_location']) === 0) {
            $errors[] = 'Source and destination locations must be different.';
        } else {
            if (!$this->knownLocation($pdo, $values['from_location'])) {
                $errors[] = 'Source location is not in the branch location master.';
            }
            if (!$this->knownLocation($pdo, $values['to_location'])) {
                $errors[] = 'Destination location is not in the branch location master.';
            }
            if (!\App\Core\BranchContext::canAccess($pdo, $values['from_location'])) {
                $errors[] = 'A branch may transfer only its own stock.';
            }
        }
        if (!$this->validDate($values['transfer_date'])) {
            $errors[] = 'Enter a valid transfer date.';
        }
        if ($values['rows'] === []) {
            $errors[] = 'Add at least one transfer row.';
        }

        $items = [];
        foreach ($values['rows'] as $index => $row) {
            $label = 'Transfer row ' . ($index + 1);
            $productId = (int) $row['product_id'];
            $unitId = (int) $row['unit_id'];
            if ($productId < 1) {
                $errors[] = $label . ': select a product.';
                continue;
            }
            if ($unitId < 1) {
                $errors[] = $label . ': select a unit.';
                continue;
            }
            if (!is_numeric($row['quantity']) || (float) $row['quantity'] <= 0) {
                $errors[] = $label . ': quantity must be greater than zero.';
                continue;
            }
            $unit = UnitConversionService::resolve($pdo, $productId, $unitId);
            if ((int) $unit['unit_id'] !== $unitId) {
                $errors[] = $label . ': the selected unit is not available for this product.';
                continue;
            }
            $batchId = (int) $row['batch_id'];
            if ($batchId > 0) {
                $batchStmt = $pdo->prepare('SELECT product_id FROM stock_batches WHERE id = ? LIMIT 1');
                $batchStmt->execute([$batchId]);
                $batchProductId = $batchStmt->fetchColumn();
                if ($batchProductId === false || (int) $batchProductId !== $productId) {
                    $errors[] = $label . ': the selected batch does not belong to this product.';
                    continue;
                }
            }
            $items[] = [
                'product_id' => $productId,
                'unit_id' => $unitId,
                'conversion_factor' => (float) $unit['conversion_factor'],
                'batch_id' => $batchId,
                'quantity' => (float) $row['quantity'],
            ];
        }

        return [$values, $items, $errors];
    }

    private function deleteReason(Request $request): string
    {
        $reason = trim((string) $request->input('reason', ''));
        return $reason === '' ? 'Deleted from stock screen' : mb_substr($reason, 0, 255);
    }

    /**
     * @param array<int,string> $fields
     * @return array<int,array<string,string>>
     */
    private function postedRows(Request $request, string $key, array $fields): array
    {
        $raw = $request->input($key, []);
        if (!is_array($raw)) {
            return [];
        }
        $rows = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $clean = [];
            foreach ($fields as $field) {
                $clean[$field] = trim((string) ($row[$field] ?? ''));
            }
            $rows[] = $clean;
        }
        return $rows;
    }

    /**
     * Location names must exist in the master list. Names already used by
     * historical stock rows remain valid so old transfers can still be edited.
     */
    private function knownLocation(\PDO $pdo, string $name): bool
    {
        $name = trim($name);
        if ($name === '') {
            return false;
        }
        $stmt = $pdo->prepare(
            'SELECT
                (SELECT COUNT(*) FROM locations WHERE name = ?)
              + (SELECT COUNT(*) FROM stock_batches WHERE location = ?)
              + (SELECT COUNT(*) FROM stock_transfers WHERE from_location = ? OR to_location = ?)'
        );
        $stmt->execute([$name, $name, $name, $name]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function validDate(string $value): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }
        $parsed = date_create_from_format('Y-m-d', $value);
        return $parsed !== false && $parsed->format('Y-m-d') === $value;
    }
}
