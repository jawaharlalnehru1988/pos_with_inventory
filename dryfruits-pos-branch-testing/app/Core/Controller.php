<?php
declare(strict_types=1);

namespace App\Core;

use App\Middleware\PermissionMiddleware;
use PDO;

abstract class Controller
{
    protected function view(string $template, array $data = [], string $layout = 'main'): void
    {
        View::render($template, $data, $layout);
    }

    protected function redirect(string $path): void
    {
        redirect($path);
    }

    protected function db(): PDO
    {
        return Database::connect();
    }

    protected function authorize(PDO $pdo, string $permission): void
    {
        PermissionMiddleware::require($pdo, $permission);
        BranchContext::guardPermission($pdo, $permission);
    }

    /** @param array<string,mixed> $extra */
    protected function pageData(PDO $pdo, string $title, string $activeMenu, array $extra = []): array
    {
        return array_merge([
            'pageTitle' => $title,
            'activeMenu' => $activeMenu,
            'notificationCount' => count(\App\Models\Dashboard::lowStock($pdo)),
            'creditSaleCount' => \App\Models\Sale::creditAlertCount($pdo),
            'canChangeFinancialYear' => Auth::hasPermission($pdo, 'financial_year.change')
                && BranchContext::support($pdo) === null
                && BranchContext::isHub($pdo),
        ], $extra);
    }

    /** @param array<string,mixed> $payload */
    protected function jsonResponse(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
        exit;
    }
}
