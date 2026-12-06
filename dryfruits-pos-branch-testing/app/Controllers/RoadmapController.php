<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Middleware\AuthMiddleware;
use App\Models\Dashboard;

final class RoadmapController extends Controller
{
    public function show(Request $request): void
    {
        AuthMiddleware::requireLogin();
        $slug = basename((string) ($_GET['r'] ?? ''));
        $module = module_info($slug);

        if (!$module) {
            http_response_code(404);
            echo 'Module not found.';
            return;
        }

        $pdo = Database::connect();

        $this->view('roadmap/show', [
            'pageTitle' => (string) $module['label'],
            'activeMenu' => $slug,
            'module' => $module,
            'notificationCount' => count(Dashboard::lowStock($pdo)),
        ]);
    }
}
