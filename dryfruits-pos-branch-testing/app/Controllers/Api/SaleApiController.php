<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\BranchContext;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Reward;
use App\Models\Sale;
use App\Models\User;
use Throwable;

final class SaleApiController extends ApiController
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'sales.view');

        $saleType = (string) $request->input('sale_type', '');
        $status = (string) $request->input('status', 'completed');
        if (!in_array($status, ['completed', 'cancelled', 'held', ''], true)) {
            $status = 'completed';
        }
        $paymentStatus = (string) $request->input('payment_status', '');
        $from = (string) $request->input('from', '');
        $to = (string) $request->input('to', '');
        $userId = max(0, (int) $request->input('user_id', 0));

        $shop = $pdo->query('SELECT shop_name FROM shop_settings WHERE id = 1')->fetch() ?: [];
        $locationId = BranchContext::isHub($pdo) ? null : BranchContext::locationId($pdo);
        $users = array_map(
            static fn (array $u): array => ['id' => (int) $u['id'], 'name' => (string) $u['name']],
            User::all($pdo, $locationId)
        );

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'sales' => Sale::all($pdo, $saleType, $status, $paymentStatus, $from, $to, $userId),
                'summary' => Sale::summary($pdo, $saleType, $status, $paymentStatus, $from, $to, $userId),
                'redeemed_value' => Reward::redeemedValue($pdo, $from, $to),
                'held' => Sale::heldBills($pdo),
                'users' => $users,
                'shop_name' => (string) ($shop['shop_name'] ?? 'Sri Raani Dry Fruits Traders'),
                'permissions' => [
                    'create' => Auth::hasPermission($pdo, 'pos.create'),
                    'edit' => Auth::hasPermission($pdo, 'sales.edit'),
                    'delete' => Auth::hasPermission($pdo, 'sales.cancel'),
                    'print' => Auth::hasPermission($pdo, 'sales.print'),
                ],
            ],
        ]);
    }

    public function held(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'hold_bills.view');
        $this->jsonResponse([
            'ok' => true,
            'data' => ['held' => Sale::heldBills($pdo)],
        ]);
    }

    public function show(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'sales.view');

        $id = (int) ($params['id'] ?? 0);
        $sale = Sale::find($pdo, $id);
        if (!$sale) {
            $this->jsonResponse(['ok' => false, 'message' => 'Sale not found.'], 404);
        }

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'sale' => $sale,
                'items' => Sale::items($pdo, $id),
                'payments' => Sale::payments($pdo, $id),
            ],
        ]);
    }

    public function discardHold(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'pos.create');

        $id = (int) ($params['id'] ?? 0);
        $sale = Sale::find($pdo, $id);
        if (!$sale || ($sale['status'] ?? '') !== 'held') {
            $this->jsonResponse(['ok' => false, 'message' => 'Held bill not found.'], 404);
        }
        Sale::deleteHeld($pdo, $id, Auth::id());
        AuditLog::log($pdo, Auth::id(), 'delete', 'sales', (string) $id, 'Held bill discarded (React)');
        $this->jsonResponse(['ok' => true, 'message' => 'Held bill discarded.']);
    }

    public function deleteSale(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'sales.cancel');

        $id = (int) ($params['id'] ?? 0);
        $body = $this->jsonBody();
        $reason = trim((string) ($body['reason'] ?? 'Deleted from sales list'));
        try {
            Sale::softDelete($pdo, $id, $reason, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'soft_delete', 'sales', (string) $id, $reason);
            $this->jsonResponse(['ok' => true, 'message' => 'Sale bill deleted.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }
}
