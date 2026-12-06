<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use PDO;

final class PermissionMiddleware
{
    public static function require(PDO $pdo, string $permission): void
    {
        AuthMiddleware::requireLogin();
        if (!Auth::hasPermission($pdo, $permission)) {
            http_response_code(403);
            $isAjax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
                || str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'message' => 'You do not have permission for this action.', 'errors' => ['You do not have permission for this action.']], JSON_UNESCAPED_SLASHES);
                exit;
            }
            echo '<!doctype html><title>Access denied</title><div style="font-family:sans-serif;padding:40px"><h1>403</h1><p>You do not have permission for this action.</p></div>';
            exit;
        }
    }
}
