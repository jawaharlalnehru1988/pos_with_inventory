<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\BranchContext;
use App\Core\Database;
use App\Core\Request;
use App\Models\BestBefore;
use App\Models\Dashboard;
use App\Models\Sale;
use App\Services\ProductPricingService;
use App\Validators\LoginValidator;

final class AuthApiController extends ApiController
{
    public function me(Request $request): void
    {
        if (!Database::isInstalled()) {
            $this->jsonResponse([
                'ok' => true,
                'installed' => false,
                'authenticated' => false,
                'csrf_token' => csrf_token(),
            ]);
        }

        $pdo = Database::connect();
        $shop = $pdo->query('SELECT shop_name, gstin, phone, address, logo_path FROM shop_settings WHERE id = 1')->fetch() ?: [];
        if (!empty($shop['logo_path'])) {
            $logoFile = dirname(__DIR__, 3) . '/public/assets/' . ltrim((string) $shop['logo_path'], '/');
            if (!is_file($logoFile)) {
                $shop['logo_path'] = null;
            }
        }

        if (!Auth::check()) {
            $this->jsonResponse([
                'ok' => true,
                'installed' => true,
                'authenticated' => false,
                'csrf_token' => csrf_token(),
                'shop' => $shop,
            ]);
        }

        $user = Auth::user();
        $permStmt = $pdo->prepare(
            'SELECT p.name
               FROM permissions p
               JOIN role_permissions rp ON rp.permission_id = p.id
              WHERE rp.role_id = ?'
        );
        $permStmt->execute([(int) ($user['role_id'] ?? 0)]);
        $permissions = array_column($permStmt->fetchAll(), 'name');

        $lowStockCount = count(Dashboard::lowStock($pdo));
        $negativeStockCount = count(Dashboard::negativeStock($pdo));
        $bestBeforeRows = BestBefore::watch($pdo, BestBefore::settings($pdo));

        $this->jsonResponse([
            'ok' => true,
            'installed' => true,
            'authenticated' => true,
            'csrf_token' => csrf_token(),
            'user' => [
                'id' => (int) $user['id'],
                'name' => (string) $user['name'],
                'username' => (string) $user['username'],
                'role_id' => (int) $user['role_id'],
                'role_name' => (string) ($user['role_name'] ?? ''),
                'is_hub' => BranchContext::isHub($pdo),
                'location_name' => BranchContext::locationName($pdo),
                'support_branch' => BranchContext::support($pdo),
            ],
            'permissions' => $permissions,
            'shop' => $shop,
            'alerts' => [
                'low_stock' => $lowStockCount,
                'negative_stock' => $negativeStockCount,
                'best_before' => count($bestBeforeRows),
                'total' => $lowStockCount + $negativeStockCount + count($bestBeforeRows),
                'credit_sales' => Sale::creditAlertCount($pdo),
            ],
            'retail_hike_percent' => ProductPricingService::hikePercent($pdo),
        ]);
    }

    public function login(Request $request): void
    {
        $this->verifyApiCsrf();
        $body = $this->jsonBody();
        [$data, $error] = LoginValidator::validate($body);
        if ($error !== '') {
            $this->jsonResponse(['ok' => false, 'message' => $error], 422);
        }

        $pdo = Database::connect();
        [$ok, $message] = Auth::attempt($pdo, $data['username'], $data['password']);
        if (!$ok) {
            $this->jsonResponse(['ok' => false, 'message' => $message], 401);
        }

        $this->jsonResponse([
            'ok' => true,
            'message' => $message,
            'csrf_token' => csrf_token(),
        ]);
    }

    public function logout(Request $request): void
    {
        $this->verifyApiCsrf();
        if (Auth::check()) {
            Auth::logout(Database::connect());
        }
        $this->jsonResponse([
            'ok' => true,
            'message' => 'Logged out successfully.',
            'csrf_token' => csrf_token(),
        ]);
    }
}
