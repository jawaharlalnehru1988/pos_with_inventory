<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\BranchContext;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Location;
use App\Models\Stock;
use App\Services\UnitConversionService;
use PDO;
use Throwable;

final class BranchController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.view');
        $locationId = BranchContext::isHub($pdo) ? null : BranchContext::locationId($pdo);
        $this->view('branches/index', $this->pageData($pdo, 'Branch Operations', 'branches', [
            'rows' => Branch::overview($pdo, $locationId),
            'isHub' => BranchContext::isHub($pdo),
            'support' => BranchContext::support($pdo),
            'sessions' => BranchContext::isHub($pdo) ? Branch::supportSessions($pdo) : [],
            'canEditLocations' => Auth::hasPermission($pdo, 'branch.locations.edit'),
        ]));
    }

    public function show(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.review');
        $location = $this->locationOrFail($pdo, (int) ($params['id'] ?? 0));
        $this->view('branches/show', $this->pageData($pdo, $location['name'], 'branches', [
            'location' => $location,
            'summary' => Branch::summary($pdo, $location),
            'transactions' => Branch::transactions($pdo, $location, 30),
            'transfers' => Branch::transfers($pdo, (int) $location['id']),
            'support' => Branch::activeSupportForLocation($pdo, (int) $location['id']),
        ]));
    }

    public function stock(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.review');
        $location = $this->locationOrFail($pdo, (int) ($params['id'] ?? 0));
        $this->view('branches/stock', $this->pageData($pdo, $location['name'] . ' Stock', 'branches', [
            'location' => $location,
            'rows' => Branch::stock($pdo, $location),
        ]));
    }

    public function accounts(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.accounts.view');
        $location = $this->locationOrFail($pdo, (int) ($params['id'] ?? 0));
        $this->view('branches/accounts', $this->pageData($pdo, $location['name'] . ' Accounts', 'branches', [
            'location' => $location,
            'summary' => Branch::summary($pdo, $location),
            'accounts' => Branch::accounts($pdo, $location),
            'transactions' => Branch::transactions($pdo, $location, 60),
        ]));
    }

    public function users(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.view');
        $location = $this->locationOrFail($pdo, (int) ($params['id'] ?? 0));
        $this->view('branches/users', $this->pageData($pdo, $location['name'] . ' Users', 'branches', [
            'location' => $location,
            'rows' => \App\Models\User::all($pdo, (int) $location['id']),
            'canManage' => Auth::hasPermission($pdo, 'branch.users'),
        ]));
    }

    public function supportForm(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.support');
        $this->hubOrFail($pdo);
        $location = $this->locationOrFail($pdo, (int) ($params['id'] ?? 0));
        $this->view('branches/support', $this->pageData($pdo, 'Remote Support - ' . $location['name'], 'branches', [
            'location' => $location,
            'errors' => [],
        ]));
    }

    public function supportStart(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.support');
        $this->hubOrFail($pdo);
        $location = $this->locationOrFail($pdo, (int) ($params['id'] ?? 0));
        $reason = trim((string) $request->input('reason', ''));
        if ($reason === '') {
            $this->view('branches/support', $this->pageData($pdo, 'Remote Support - ' . $location['name'], 'branches', [
                'location' => $location,
                'errors' => ['Enter a reason before entering support mode.'],
            ]));
            return;
        }
        if (!BranchContext::enterSupport($pdo, (int) $location['id'], $reason)) {
            $this->view('branches/support', $this->pageData($pdo, 'Remote Support - ' . $location['name'], 'branches', [
                'location' => $location,
                'errors' => ['Another support session is already active for this account.'],
            ]));
            return;
        }
        flash('You are now operating ' . $location['name'] . '. All actions are audited.');
        $this->redirect('branches');
    }

    public function supportStop(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        BranchContext::exitSupport($pdo);
        flash('Branch support mode closed. You are back at the head office.');
        $this->redirect('branches');
    }

    public function locations(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.locations.edit');
        $this->hubOrFail($pdo);
        $this->view('branches/locations', $this->pageData($pdo, 'Branch Locations', 'branches', [
            'rows' => Location::all($pdo),
        ]));
    }

    public function locationForm(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.locations.edit');
        $this->hubOrFail($pdo);
        $this->renderLocationForm($pdo, [
            'name' => '', 'code' => '', 'type' => 'branch', 'address' => '',
            'phone' => '', 'gstin' => '', 'status' => 1,
        ], []);
    }

    public function locationStore(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.locations.edit');
        $this->hubOrFail($pdo);
        $values = $this->locationValues($request);
        $errors = $this->locationErrors($pdo, $values);
        if ($errors !== []) {
            $this->renderLocationForm($pdo, $values, $errors);
            return;
        }
        try {
            $id = Location::create($pdo, $values);
            AuditLog::log($pdo, Auth::id(), 'create', 'branches', (string) $id, 'Location created: ' . $values['name']);
            flash('Branch location created.');
            $this->redirect('branches/locations');
        } catch (Throwable $e) {
            $this->renderLocationForm($pdo, $values, ['Location could not be saved: ' . $e->getMessage()]);
        }
    }

    public function locationEdit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.locations.edit');
        $this->hubOrFail($pdo);
        $row = Location::find($pdo, (int) ($params['id'] ?? 0));
        if (!$row) {
            $this->redirect('branches/locations');
        }
        $this->renderLocationForm($pdo, $row, [], (int) $row['id']);
    }

    public function locationUpdate(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.locations.edit');
        $this->hubOrFail($pdo);
        $id = (int) ($params['id'] ?? 0);
        if (!Location::find($pdo, $id)) {
            $this->redirect('branches/locations');
        }
        $values = $this->locationValues($request);
        $errors = $this->locationErrors($pdo, $values, $id);
        if ($errors !== []) {
            $this->renderLocationForm($pdo, $values, $errors, $id);
            return;
        }
        try {
            Location::update($pdo, $id, $values);
            AuditLog::log($pdo, Auth::id(), 'update', 'branches', (string) $id, 'Location updated: ' . $values['name']);
            flash('Branch location updated.');
            $this->redirect('branches/locations');
        } catch (Throwable $e) {
            $this->renderLocationForm($pdo, $values, ['Location could not be saved: ' . $e->getMessage()], $id);
        }
    }

    public function transfers(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.transfer');
        $locationId = BranchContext::isHub($pdo) ? null : BranchContext::locationId($pdo);
        $this->view('branches/transfers', $this->pageData($pdo, 'Branch Stock Transfers', 'branches', [
            'rows' => Branch::transfers($pdo, $locationId),
            'isHub' => BranchContext::isHub($pdo),
            'canDispatch' => Auth::hasPermission($pdo, 'branch.transfer'),
        ]));
    }

    public function transferForm(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.transfer');
        $this->renderTransferForm($pdo, [
            'from_location_id' => BranchContext::isHub($pdo) ? $this->hubLocationId($pdo) : BranchContext::locationId($pdo),
            'to_location_id' => '',
            'transfer_date' => date('Y-m-d'),
            'notes' => '',
            'rows' => [['product_id' => '', 'unit_id' => '', 'quantity' => '']],
        ], []);
    }

    public function transferStore(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.transfer');

        $values = [
            'from_location_id' => (int) $request->input('from_location_id', 0),
            'to_location_id' => (int) $request->input('to_location_id', 0),
            'transfer_date' => trim((string) $request->input('transfer_date', '')),
            'notes' => trim((string) $request->input('notes', '')),
            'rows' => $this->postedRows($request, 'items', ['product_id', 'unit_id', 'quantity']),
        ];
        [$values, $items, $errors] = $this->parseTransferInput($pdo, $values);
        if ($errors !== []) {
            $this->renderTransferForm($pdo, $values, $errors);
            return;
        }

        $from = Location::find($pdo, $values['from_location_id']);
        $to = Location::find($pdo, $values['to_location_id']);
        $transit = $this->transitLocation($pdo);
        if (!$from || !$to || !$transit) {
            $this->renderTransferForm($pdo, $values, ['Selected location was not found.']);
            return;
        }

        $branchTransferId = 0;
        try {
            // Stock::transfer() owns its transaction, so the branch header is
            // written first and linked once the stock movement has committed.
            $stmt = $pdo->prepare(
                'INSERT INTO branch_transfers(
                    transfer_no, from_location_id, to_location_id, transfer_date, status, notes,
                    created_by, created_at
                 ) VALUES(?,?,?,?,\'dispatched\',?,?,NOW())'
            );
            $stmt->execute([
                Branch::nextTransferNo($pdo),
                (int) $from['id'],
                (int) $to['id'],
                $values['transfer_date'],
                mb_substr($values['notes'], 0, 500),
                Auth::id(),
            ]);
            $branchTransferId = (int) $pdo->lastInsertId();

            $dispatchId = Stock::transfer($pdo, [
                'from_location' => (string) $from['name'],
                'to_location' => (string) $transit['name'],
                'transfer_date' => $values['transfer_date'],
                'notes' => 'Branch dispatch to ' . $to['name'] . '. ' . $values['notes'],
                'transfer_type' => 'transfer',
            ], $items, Auth::id());

            $pdo->prepare('UPDATE branch_transfers SET dispatch_stock_transfer_id = ? WHERE id = ?')
                ->execute([$dispatchId, $branchTransferId]);

            BranchContext::audit($pdo, Auth::id(), 'branch_transfer_dispatch', 'branches', (string) $branchTransferId,
                'Dispatched ' . count($items) . ' product line(s) from ' . $from['name'] . ' to ' . $to['name'] . ' via In Transit.');
            flash('Stock dispatched to In Transit. The destination location must receive it before it becomes available there.');
            $this->redirect('branches/transfers');
        } catch (Throwable $e) {
            if ($branchTransferId > 0) {
                $pdo->prepare('DELETE FROM branch_transfers WHERE id = ? AND dispatch_stock_transfer_id IS NULL')
                    ->execute([$branchTransferId]);
            }
            $this->renderTransferForm($pdo, $values, ['Transfer could not be dispatched: ' . $e->getMessage()]);
        }
    }

    public function transferView(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.transfer');
        $transfer = $this->transferOrFail($pdo, (int) ($params['id'] ?? 0));
        $this->view('branches/transfer_view', $this->pageData($pdo, 'Transfer ' . $transfer['transfer_no'], 'branches', [
            'transfer' => $transfer,
            'items' => $transfer['dispatch_stock_transfer_id']
                ? Branch::transferItems($pdo, (int) $transfer['dispatch_stock_transfer_id'])
                : [],
            'canReceive' => $this->canReceiveTransfer($pdo, $transfer),
        ]));
    }

    public function receiveForm(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.transfer');
        $transfer = $this->transferOrFail($pdo, (int) ($params['id'] ?? 0));
        if ((string) $transfer['status'] !== 'dispatched') {
            $this->redirect('branches/transfers');
        }
        if (!BranchContext::canAccess($pdo, (int) $transfer['to_location_id'])
            && !BranchContext::isHub($pdo)) {
            http_response_code(403);
            echo '403 Forbidden - this transfer belongs to another branch.';
            exit;
        }
        if (!$this->canReceiveTransfer($pdo, $transfer)) {
            http_response_code(403);
            echo '403 Forbidden - only the destination location can receive this transfer.';
            exit;
        }
        $this->view('branches/receive', $this->pageData($pdo, 'Receive ' . $transfer['transfer_no'], 'branches', [
            'transfer' => $transfer,
            'items' => Branch::transferItems($pdo, (int) $transfer['dispatch_stock_transfer_id']),
        ]));
    }

    public function receiveStore(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.transfer');
        $transfer = $this->transferOrFail($pdo, (int) ($params['id'] ?? 0));
        if ((string) $transfer['status'] !== 'dispatched') {
            $this->redirect('branches/transfers');
        }
        if (!$this->canReceiveTransfer($pdo, $transfer)) {
            http_response_code(403);
            echo '403 Forbidden - only the destination location can receive this transfer.';
            exit;
        }

        $items = $this->dispatchItems($pdo, (int) $transfer['dispatch_stock_transfer_id']);
        if ($items === []) {
            flash('This transfer has no items to receive.', 'error');
            $this->redirect('branches/transfers');
        }
        $transit = $this->transitLocation($pdo);
        $to = Location::find($pdo, (int) $transfer['to_location_id']);
        if (!$transit || !$to) {
            flash('Receiving location was not found.', 'error');
            $this->redirect('branches/transfers');
        }

        // Claim the transfer first so two users cannot receive the same stock.
        $claim = $pdo->prepare(
            "UPDATE branch_transfers SET received_by = ?, received_at = NOW()
              WHERE id = ? AND status = 'dispatched' AND received_by IS NULL"
        );
        $claim->execute([Auth::id(), (int) $transfer['id']]);
        if ($claim->rowCount() !== 1) {
            flash('This transfer is already being received.', 'error');
            $this->redirect('branches/transfers');
        }

        try {
            // Stock::transfer() owns its transaction; link the receipt afterwards.
            $receiveId = Stock::transfer($pdo, [
                'from_location' => (string) $transit['name'],
                'to_location' => (string) $to['name'],
                'transfer_date' => date('Y-m-d'),
                'notes' => 'Received branch transfer ' . $transfer['transfer_no'],
                'transfer_type' => 'transfer',
            ], $items, Auth::id());
            $pdo->prepare(
                "UPDATE branch_transfers
                    SET status = 'received', receive_stock_transfer_id = ?
                  WHERE id = ? AND status = 'dispatched'"
            )->execute([$receiveId, (int) $transfer['id']]);

            BranchContext::audit($pdo, Auth::id(), 'branch_transfer_receive', 'branches', (string) $transfer['id'],
                'Received ' . $transfer['transfer_no'] . ' into ' . $to['name'] . '.');
            flash('Transfer received. Stock is now available at ' . $to['name'] . '.');
            $this->redirect('branches/transfers');
        } catch (Throwable $e) {
            $pdo->prepare(
                "UPDATE branch_transfers SET received_by = NULL, received_at = NULL
                  WHERE id = ? AND status = 'dispatched'"
            )->execute([(int) $transfer['id']]);
            flash('Transfer could not be received: ' . $e->getMessage(), 'error');
            $this->redirect('branches/transfers');
        }
    }

    public function cancelTransfer(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'branch.transfer');
        $transfer = $this->transferOrFail($pdo, (int) ($params['id'] ?? 0));
        if ((string) $transfer['status'] !== 'dispatched' || !$transfer['dispatch_stock_transfer_id']) {
            flash('Only dispatched transfers can be cancelled.', 'error');
            $this->redirect('branches/transfers');
        }
        if (!BranchContext::isHub($pdo)
            && (int) $transfer['from_location_id'] !== BranchContext::locationId($pdo)) {
            http_response_code(403);
            echo '403 Forbidden - only the sending location can cancel this transfer.';
            exit;
        }
        $reason = trim((string) $request->input('reason', 'Branch transfer cancelled'));
        try {
            Stock::deleteTransfer($pdo, (int) $transfer['dispatch_stock_transfer_id'], $reason, Auth::id());
            $update = $pdo->prepare(
                "UPDATE branch_transfers
                    SET status = 'cancelled', cancelled_at = NOW(), cancelled_by = ?, cancel_reason = ?
                  WHERE id = ?"
            );
            $update->execute([Auth::id(), mb_substr($reason, 0, 255), (int) $transfer['id']]);
            BranchContext::audit($pdo, Auth::id(), 'branch_transfer_cancel', 'branches', (string) $transfer['id'],
                'Cancelled dispatched transfer ' . $transfer['transfer_no'] . '. Reason: ' . $reason);
            flash('Transfer cancelled and stock returned to the sending location.');
        } catch (Throwable $e) {
            flash('Transfer could not be cancelled: ' . $e->getMessage(), 'error');
        }
        $this->redirect('branches/transfers');
    }

    /** @return array<string,mixed> */
    private function locationOrFail(PDO $pdo, int $id): array
    {
        $location = Location::find($pdo, $id);
        if (!$location) {
            $this->redirect('branches');
        }
        BranchContext::assertAccess($pdo, $id);
        return $location;
    }

    /** @return array<string,mixed> */
    private function transferOrFail(PDO $pdo, int $id): array
    {
        $transfer = Branch::transfer($pdo, $id);
        if (!$transfer) {
            $this->redirect('branches/transfers');
        }
        if (!BranchContext::isHub($pdo)) {
            $currentId = BranchContext::locationId($pdo);
            if ((int) $transfer['from_location_id'] !== $currentId && (int) $transfer['to_location_id'] !== $currentId) {
                http_response_code(403);
                echo '403 Forbidden - this transfer belongs to another branch.';
                exit;
            }
        }
        return $transfer;
    }

    /**
     * A hub receives only branch returns addressed to it; a branch receives
     * only stock addressed to its own location. Direction is derived from the
     * location type, so no schema change is needed.
     *
     * @param array<string,mixed> $transfer
     */
    private function canReceiveTransfer(PDO $pdo, array $transfer): bool
    {
        if ((string) ($transfer['status'] ?? '') !== 'dispatched') {
            return false;
        }
        $to = Location::find($pdo, (int) ($transfer['to_location_id'] ?? 0));
        if (!$to) {
            return false;
        }
        if (BranchContext::isHub($pdo)) {
            return (string) ($to['type'] ?? '') === 'hub'
                && (int) ($transfer['from_location_id'] ?? 0) !== (int) $to['id'];
        }
        return (int) ($transfer['to_location_id'] ?? 0) === BranchContext::locationId($pdo);
    }

    private function hubOrFail(PDO $pdo): void
    {
        if (!BranchContext::isHub($pdo)) {
            http_response_code(403);
            echo '403 Forbidden - head office access required.';
            exit;
        }
    }

    private function hubLocationId(PDO $pdo): int
    {
        $stmt = $pdo->query("SELECT id FROM locations WHERE type = 'hub' AND status = 1 ORDER BY id LIMIT 1");
        return (int) $stmt->fetchColumn();
    }

    /** @return array<string,mixed>|null */
    private function transitLocation(PDO $pdo): ?array
    {
        $stmt = $pdo->query("SELECT * FROM locations WHERE code = 'TRANSIT' LIMIT 1");
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @param array<string,mixed> $values */
    private function renderTransferForm(PDO $pdo, array $values, array $errors): void
    {
        $this->view('branches/transfer_form', $this->pageData($pdo, 'Dispatch Branch Stock', 'branches', [
            'values' => $values,
            'errors' => $errors,
            'products' => Stock::transferProducts($pdo),
            'fromOptions' => $this->fromOptions($pdo),
            'toOptions' => $this->toOptions($pdo, (int) ($values['from_location_id'] ?? 0)),
            'isHub' => BranchContext::isHub($pdo),
        ]));
    }

    /** @return array<int,array<string,mixed>> */
    private function fromOptions(PDO $pdo): array
    {
        if (BranchContext::isHub($pdo)) {
            return $pdo->query(
                "SELECT * FROM locations WHERE status = 1 AND type IN ('hub','branch') ORDER BY FIELD(type,'hub','branch'), name"
            )->fetchAll();
        }
        $location = Location::find($pdo, (int) BranchContext::locationId($pdo));
        return $location ? [$location] : [];
    }

    /** @return array<int,array<string,mixed>> */
    private function toOptions(PDO $pdo, int $fromId): array
    {
        if (!BranchContext::isHub($pdo)) {
            return $pdo->query("SELECT * FROM locations WHERE status = 1 AND type = 'hub' ORDER BY name")->fetchAll();
        }
        $stmt = $pdo->prepare(
            'SELECT * FROM locations WHERE status = 1 AND type = \'branch\' AND id <> ? ORDER BY name'
        );
        $stmt->execute([$fromId]);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string,mixed> $values
     * @return array{0:array<string,mixed>,1:array<int,array<string,mixed>>,2:array<int,string>}
     */
    private function parseTransferInput(PDO $pdo, array $values): array
    {
        $errors = [];
        $from = Location::find($pdo, $values['from_location_id']);
        $to = Location::find($pdo, $values['to_location_id']);
        if (!$from || !$to) {
            $errors[] = 'Select valid source and destination locations.';
        } elseif ((int) $from['id'] === (int) $to['id']) {
            $errors[] = 'Source and destination locations must be different.';
        } elseif (BranchContext::isHub($pdo)) {
            if ((string) $from['type'] !== 'hub' || (string) $to['type'] !== 'branch') {
                $errors[] = 'The head office may dispatch from the hub to a branch only.';
            }
        } else {
            if ((int) $from['id'] !== BranchContext::locationId($pdo)) {
                $errors[] = 'A branch may dispatch only its own stock.';
            }
            if ((string) $to['type'] !== 'hub') {
                $errors[] = 'A branch may return stock to the head office only.';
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
            if ($productId < 1 || $unitId < 1) {
                $errors[] = $label . ': select a product and unit.';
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
            $items[] = [
                'product_id' => $productId,
                'unit_id' => $unitId,
                'conversion_factor' => (float) $unit['conversion_factor'],
                'batch_id' => 0,
                'quantity' => (float) $row['quantity'],
            ];
        }
        return [$values, $items, $errors];
    }

    /** @return array<int,array<string,mixed>> */
    private function dispatchItems(PDO $pdo, int $stockTransferId): array
    {
        $rows = Branch::transferItems($pdo, $stockTransferId);
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'product_id' => (int) $row['product_id'],
                'unit_id' => (int) $row['unit_id'],
                'conversion_factor' => (float) $row['conversion_factor'],
                'batch_id' => 0,
                'quantity' => (float) $row['quantity'],
            ];
        }
        return $items;
    }

    private function validDate(string $value): bool
    {
        if ($value === '') {
            return false;
        }
        $parsed = date_parse($value);
        return $parsed['error_count'] === 0 && $parsed['warning_count'] === 0
            && checkdate((int) $parsed['month'], (int) $parsed['day'], (int) $parsed['year']);
    }

    /** @param array<string,mixed> $values */
    private function renderLocationForm(PDO $pdo, array $values, array $errors, int $id = 0): void
    {
        $this->view('branches/location_form', $this->pageData($pdo, $id > 0 ? 'Edit Location' : 'New Location', 'branches', [
            'row' => $values,
            'errors' => $errors,
            'isEdit' => $id > 0,
            'formAction' => $id > 0 ? 'branches/locations/' . $id . '/edit' : 'branches/locations',
        ]));
    }

    /** @return array<string,mixed> */
    private function locationValues(Request $request): array
    {
        return [
            'name' => trim((string) $request->input('name', '')),
            'code' => strtoupper(trim((string) $request->input('code', ''))),
            'type' => (string) $request->input('type', 'branch'),
            'address' => trim((string) $request->input('address', '')),
            'phone' => trim((string) $request->input('phone', '')),
            'gstin' => trim((string) $request->input('gstin', '')),
            'status' => (int) $request->input('status', 1) === 1 ? 1 : 0,
        ];
    }

    /** @param array<string,mixed> $values */
    private function locationErrors(PDO $pdo, array $values, int $excludeId = 0): array
    {
        $errors = [];
        if ($values['name'] === '') {
            $errors[] = 'Location name is required.';
        }
        if (!preg_match('/^[A-Z0-9_-]{2,30}$/', (string) $values['code'])) {
            $errors[] = 'Code must be 2-30 uppercase letters, numbers, hyphens or underscores.';
        }
        if (!in_array((string) $values['type'], ['hub', 'branch', 'internal'], true)) {
            $errors[] = 'Select a valid location type.';
        }
        if (Location::nameExists($pdo, (string) $values['name'], $excludeId)) {
            $errors[] = 'Location name is already in use.';
        }
        if (Location::codeExists($pdo, (string) $values['code'], $excludeId)) {
            $errors[] = 'Location code is already in use.';
        }
        if ($values['phone'] !== '' && !preg_match('/^[0-9+\-\s]{7,20}$/', (string) $values['phone'])) {
            $errors[] = 'Phone number is invalid.';
        }
        return $errors;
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
}
