<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\BranchContext;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Location;
use App\Models\Stock;
use App\Models\User;
use App\Services\UnitConversionService;
use PDO;
use Throwable;

final class BranchApiController extends ApiController
{
    // -------------------------------------------------------------------------
    // 1. BRANCH OPERATIONS & DETAIL VIEWS
    // -------------------------------------------------------------------------

    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'branch.view');

        $isHub = BranchContext::isHub($pdo);
        $locationId = $isHub ? null : BranchContext::locationId($pdo);

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => Branch::overview($pdo, $locationId),
                'is_hub' => $isHub,
                'support' => BranchContext::support($pdo),
                'sessions' => $isHub ? Branch::supportSessions($pdo) : [],
                'can_edit_locations' => Auth::hasPermission($pdo, 'branch.locations.edit'),
                'can_support' => $isHub && Auth::hasPermission($pdo, 'branch.support'),
            ],
        ]);
    }

    public function show(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'branch.review');

        $location = $this->locationOrFail($pdo, (int) ($params['id'] ?? 0));
        $id = (int) $location['id'];

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'location' => $location,
                'summary' => Branch::summary($pdo, $location),
                'transactions' => Branch::transactions($pdo, $location, 30),
                'transfers' => Branch::transfers($pdo, $id),
                'support' => Branch::activeSupportForLocation($pdo, $id),
                'stock' => Branch::stock($pdo, $location),
                'accounts' => Auth::hasPermission($pdo, 'branch.accounts.view') ? Branch::accounts($pdo, $location) : [],
                'users' => User::all($pdo, $id),
                'can_view_accounts' => Auth::hasPermission($pdo, 'branch.accounts.view'),
                'can_manage_users' => Auth::hasPermission($pdo, 'branch.users'),
                'is_hub' => BranchContext::isHub($pdo),
            ],
        ]);
    }

    public function supportStart(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'branch.support');
        $this->hubOrFail($pdo);

        $location = $this->locationOrFail($pdo, (int) ($params['id'] ?? 0));
        $body = $this->jsonBody();
        $reason = trim((string) ($body['reason'] ?? ''));
        if ($reason === '') {
            $this->jsonResponse(['ok' => false, 'message' => 'Enter a reason before entering support mode.'], 422);
        }
        if (!BranchContext::enterSupport($pdo, (int) $location['id'], $reason)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Another support session is already active for this account.'], 422);
        }
        $this->jsonResponse(['ok' => true, 'message' => 'You are now operating ' . $location['name'] . '. All actions are audited.']);
    }

    public function supportStop(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiAuth();

        BranchContext::exitSupport($pdo);
        $this->jsonResponse(['ok' => true, 'message' => 'Branch support mode closed. You are back at the head office.']);
    }

    // -------------------------------------------------------------------------
    // 2. BRANCH LOCATIONS
    // -------------------------------------------------------------------------

    public function locations(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'branch.locations.edit');
        $this->hubOrFail($pdo);

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => Location::all($pdo),
            ],
        ]);
    }

    public function saveLocation(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'branch.locations.edit');
        $this->hubOrFail($pdo);

        $id = (int) ($params['id'] ?? 0);
        $isEdit = $id > 0;
        if ($isEdit && !Location::find($pdo, $id)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Location not found.'], 404);
        }

        $body = $this->jsonBody();
        $values = [
            'name' => trim((string) ($body['name'] ?? '')),
            'code' => strtoupper(trim((string) ($body['code'] ?? ''))),
            'type' => (string) ($body['type'] ?? 'branch'),
            'address' => trim((string) ($body['address'] ?? '')),
            'phone' => trim((string) ($body['phone'] ?? '')),
            'gstin' => trim((string) ($body['gstin'] ?? '')),
            'status' => (int) ($body['status'] ?? 1) === 1 ? 1 : 0,
        ];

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
        if (Location::nameExists($pdo, (string) $values['name'], $id)) {
            $errors[] = 'Location name is already in use.';
        }
        if (Location::codeExists($pdo, (string) $values['code'], $id)) {
            $errors[] = 'Location code is already in use.';
        }
        if ($values['phone'] !== '' && !preg_match('/^[0-9+\-\s]{7,20}$/', (string) $values['phone'])) {
            $errors[] = 'Phone number is invalid.';
        }
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        try {
            if ($isEdit) {
                Location::update($pdo, $id, $values);
                AuditLog::log($pdo, Auth::id(), 'update', 'branches', (string) $id, 'Location updated: ' . $values['name']);
                $this->jsonResponse(['ok' => true, 'id' => $id, 'message' => 'Branch location updated.']);
            } else {
                $newId = Location::create($pdo, $values);
                AuditLog::log($pdo, Auth::id(), 'create', 'branches', (string) $newId, 'Location created: ' . $values['name']);
                $this->jsonResponse(['ok' => true, 'id' => $newId, 'message' => 'Branch location created.']);
            }
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Location could not be saved: ' . $e->getMessage()], 422);
        }
    }

    // -------------------------------------------------------------------------
    // 3. BRANCH STOCK TRANSFERS
    // -------------------------------------------------------------------------

    public function transfers(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'branch.transfer');

        $isHub = BranchContext::isHub($pdo);
        $locationId = $isHub ? null : BranchContext::locationId($pdo);

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => Branch::transfers($pdo, $locationId),
                'is_hub' => $isHub,
                'can_dispatch' => Auth::hasPermission($pdo, 'branch.transfer'),
            ],
        ]);
    }

    public function transferInit(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'branch.transfer');

        $isHub = BranchContext::isHub($pdo);
        $defaultFromId = $isHub ? $this->hubLocationId($pdo) : (int) BranchContext::locationId($pdo);

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'is_hub' => $isHub,
                'default_from_location_id' => $defaultFromId,
                'from_options' => $this->fromOptions($pdo),
                'to_options' => $this->toOptions($pdo, $defaultFromId),
                'products' => Stock::transferProducts($pdo),
            ],
        ]);
    }

    public function transferShow(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'branch.transfer');

        $transfer = $this->transferOrFail($pdo, (int) ($params['id'] ?? 0));
        $items = !empty($transfer['dispatch_stock_transfer_id'])
            ? Branch::transferItems($pdo, (int) $transfer['dispatch_stock_transfer_id'])
            : [];

        $canCancel = (string) ($transfer['status'] ?? '') === 'dispatched'
            && !empty($transfer['dispatch_stock_transfer_id'])
            && (BranchContext::isHub($pdo) || (int) $transfer['from_location_id'] === BranchContext::locationId($pdo));

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'transfer' => $transfer,
                'items' => $items,
                'can_receive' => $this->canReceiveTransfer($pdo, $transfer),
                'can_cancel' => $canCancel,
            ],
        ]);
    }

    public function transferStore(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'branch.transfer');

        $body = $this->jsonBody();
        $fromId = (int) ($body['from_location_id'] ?? 0);
        $toId = (int) ($body['to_location_id'] ?? 0);
        $transferDate = trim((string) ($body['transfer_date'] ?? date('Y-m-d')));
        $notes = trim((string) ($body['notes'] ?? ''));
        $rawItems = is_array($body['items'] ?? null) ? $body['items'] : [];

        $errors = [];
        $from = Location::find($pdo, $fromId);
        $to = Location::find($pdo, $toId);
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

        $parsed = date_parse($transferDate);
        if ($transferDate === '' || $parsed['error_count'] !== 0 || $parsed['warning_count'] !== 0
            || !checkdate((int) $parsed['month'], (int) $parsed['day'], (int) $parsed['year'])) {
            $errors[] = 'Enter a valid transfer date.';
        }
        if ($rawItems === []) {
            $errors[] = 'Add at least one transfer row.';
        }

        $items = [];
        foreach ($rawItems as $index => $row) {
            if (!is_array($row)) {
                continue;
            }
            $label = 'Transfer row ' . ($index + 1);
            $productId = (int) ($row['product_id'] ?? 0);
            $unitId = (int) ($row['unit_id'] ?? 0);
            $qty = $row['quantity'] ?? '';
            if ($productId < 1 || $unitId < 1) {
                $errors[] = $label . ': select a product and unit.';
                continue;
            }
            if (!is_numeric($qty) || (float) $qty <= 0) {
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
                'quantity' => (float) $qty,
            ];
        }

        $transit = $this->transitLocation($pdo);
        if (!$transit) {
            $errors[] = 'In Transit location was not found.';
        }
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        $branchTransferId = 0;
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO branch_transfers(
                    transfer_no, from_location_id, to_location_id, transfer_date, status, notes,
                    created_by, created_at
                 ) VALUES(?,?,?,?,'dispatched',?,?,NOW())"
            );
            $stmt->execute([
                Branch::nextTransferNo($pdo),
                (int) $from['id'],
                (int) $to['id'],
                $transferDate,
                mb_substr($notes, 0, 500),
                Auth::id(),
            ]);
            $branchTransferId = (int) $pdo->lastInsertId();

            $dispatchId = Stock::transfer($pdo, [
                'from_location' => (string) $from['name'],
                'to_location' => (string) $transit['name'],
                'transfer_date' => $transferDate,
                'notes' => 'Branch dispatch to ' . $to['name'] . '. ' . $notes,
                'transfer_type' => 'transfer',
            ], $items, Auth::id());

            $pdo->prepare('UPDATE branch_transfers SET dispatch_stock_transfer_id = ? WHERE id = ?')
                ->execute([$dispatchId, $branchTransferId]);

            BranchContext::audit(
                $pdo,
                Auth::id(),
                'branch_transfer_dispatch',
                'branches',
                (string) $branchTransferId,
                'Dispatched ' . count($items) . ' product line(s) from ' . $from['name'] . ' to ' . $to['name'] . ' via In Transit.'
            );
            $this->jsonResponse([
                'ok' => true,
                'id' => $branchTransferId,
                'message' => 'Stock dispatched to In Transit. The destination location must receive it before it becomes available there.',
            ]);
        } catch (Throwable $e) {
            if ($branchTransferId > 0) {
                $pdo->prepare('DELETE FROM branch_transfers WHERE id = ? AND dispatch_stock_transfer_id IS NULL')
                    ->execute([$branchTransferId]);
            }
            $this->jsonResponse(['ok' => false, 'message' => 'Transfer could not be dispatched: ' . $e->getMessage()], 422);
        }
    }

    public function transferReceive(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'branch.transfer');

        $transfer = $this->transferOrFail($pdo, (int) ($params['id'] ?? 0));
        if ((string) $transfer['status'] !== 'dispatched') {
            $this->jsonResponse(['ok' => false, 'message' => 'Only dispatched transfers can be received.'], 422);
        }
        if (!$this->canReceiveTransfer($pdo, $transfer)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Only the destination location can receive this transfer.'], 403);
        }

        $rows = Branch::transferItems($pdo, (int) $transfer['dispatch_stock_transfer_id']);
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
        if ($items === []) {
            $this->jsonResponse(['ok' => false, 'message' => 'This transfer has no items to receive.'], 422);
        }

        $transit = $this->transitLocation($pdo);
        $to = Location::find($pdo, (int) $transfer['to_location_id']);
        if (!$transit || !$to) {
            $this->jsonResponse(['ok' => false, 'message' => 'Receiving location was not found.'], 422);
        }

        $claim = $pdo->prepare(
            "UPDATE branch_transfers SET received_by = ?, received_at = NOW()
              WHERE id = ? AND status = 'dispatched' AND received_by IS NULL"
        );
        $claim->execute([Auth::id(), (int) $transfer['id']]);
        if ($claim->rowCount() !== 1) {
            $this->jsonResponse(['ok' => false, 'message' => 'This transfer is already being received.'], 422);
        }

        try {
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

            BranchContext::audit(
                $pdo,
                Auth::id(),
                'branch_transfer_receive',
                'branches',
                (string) $transfer['id'],
                'Received ' . $transfer['transfer_no'] . ' into ' . $to['name'] . '.'
            );
            $this->jsonResponse(['ok' => true, 'message' => 'Transfer received. Stock is now available at ' . $to['name'] . '.']);
        } catch (Throwable $e) {
            $pdo->prepare(
                "UPDATE branch_transfers SET received_by = NULL, received_at = NULL
                  WHERE id = ? AND status = 'dispatched'"
            )->execute([(int) $transfer['id']]);
            $this->jsonResponse(['ok' => false, 'message' => 'Transfer could not be received: ' . $e->getMessage()], 422);
        }
    }

    public function transferCancel(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'branch.transfer');

        $transfer = $this->transferOrFail($pdo, (int) ($params['id'] ?? 0));
        if ((string) $transfer['status'] !== 'dispatched' || empty($transfer['dispatch_stock_transfer_id'])) {
            $this->jsonResponse(['ok' => false, 'message' => 'Only dispatched transfers can be cancelled.'], 422);
        }
        if (!BranchContext::isHub($pdo)
            && (int) $transfer['from_location_id'] !== BranchContext::locationId($pdo)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Only the sending location can cancel this transfer.'], 403);
        }

        $body = $this->jsonBody();
        $reason = trim((string) ($body['reason'] ?? 'Branch transfer cancelled'));
        if ($reason === '') {
            $reason = 'Branch transfer cancelled';
        }

        try {
            Stock::deleteTransfer($pdo, (int) $transfer['dispatch_stock_transfer_id'], $reason, Auth::id());
            $pdo->prepare(
                "UPDATE branch_transfers
                    SET status = 'cancelled', cancelled_at = NOW(), cancelled_by = ?, cancel_reason = ?
                  WHERE id = ?"
            )->execute([Auth::id(), mb_substr($reason, 0, 255), (int) $transfer['id']]);

            BranchContext::audit(
                $pdo,
                Auth::id(),
                'branch_transfer_cancel',
                'branches',
                (string) $transfer['id'],
                'Cancelled dispatched transfer ' . $transfer['transfer_no'] . '. Reason: ' . $reason
            );
            $this->jsonResponse(['ok' => true, 'message' => 'Transfer cancelled and stock returned to the sending location.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Transfer could not be cancelled: ' . $e->getMessage()], 422);
        }
    }

    // -------------------------------------------------------------------------
    // HELPERS
    // -------------------------------------------------------------------------

    /** @return array<string,mixed> */
    private function locationOrFail(PDO $pdo, int $id): array
    {
        $location = Location::find($pdo, $id);
        if (!$location) {
            $this->jsonResponse(['ok' => false, 'message' => 'Branch location not found.'], 404);
        }
        if (!BranchContext::canAccess($pdo, $id)) {
            $this->jsonResponse(['ok' => false, 'message' => 'You do not have access to this branch.'], 403);
        }
        return $location;
    }

    /** @return array<string,mixed> */
    private function transferOrFail(PDO $pdo, int $id): array
    {
        $transfer = Branch::transfer($pdo, $id);
        if (!$transfer) {
            $this->jsonResponse(['ok' => false, 'message' => 'Branch transfer not found.'], 404);
        }
        if (!BranchContext::isHub($pdo)) {
            $currentId = BranchContext::locationId($pdo);
            if ((int) $transfer['from_location_id'] !== $currentId && (int) $transfer['to_location_id'] !== $currentId) {
                $this->jsonResponse(['ok' => false, 'message' => 'This transfer belongs to another branch.'], 403);
            }
        }
        return $transfer;
    }

    /** @param array<string,mixed> $transfer */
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
            $this->jsonResponse(['ok' => false, 'message' => 'Head office access required.'], 403);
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
            "SELECT * FROM locations WHERE status = 1 AND type = 'branch' AND id <> ? ORDER BY name"
        );
        $stmt->execute([$fromId]);
        return $stmt->fetchAll();
    }
}
