<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\BranchContext;
use App\Core\Controller;
use PDO;

abstract class ApiController extends Controller
{
    /** @return array<string,mixed> */
    protected function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return $_POST;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : $_POST;
    }

    protected function requireApiAuth(): void
    {
        if (!Auth::check()) {
            $this->jsonResponse(['ok' => false, 'message' => 'Authentication required.'], 401);
        }
    }

    protected function requireApiPermission(PDO $pdo, string $permission): void
    {
        $this->requireApiAuth();
        if (!Auth::hasPermission($pdo, $permission)) {
            $this->jsonResponse(['ok' => false, 'message' => 'You do not have permission for this action.'], 403);
        }
        if (BranchContext::support($pdo) !== null && in_array($permission, [
            'backup.create', 'backup.restore', 'backup.download',
            'settings.edit', 'roles.edit', 'whatsapp.configure',
            'financial_year.change', 'branch.locations.edit',
        ], true)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Action is restricted during branch support mode.'], 403);
        }
    }

    protected function verifyApiCsrf(): void
    {
        $header = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $body = $this->jsonBody();
        $token = $header !== '' ? $header : (string) ($body['_csrf'] ?? $_POST['_csrf'] ?? '');
        if ($token === '' || !hash_equals(csrf_token(), $token)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Invalid or expired security token. Please refresh.'], 403);
        }
    }
}
