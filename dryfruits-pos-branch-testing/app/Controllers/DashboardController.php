<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Models\BestBefore;
use App\Models\Dashboard;
use App\Middleware\AuthMiddleware;

final class DashboardController extends Controller
{
    public function index(Request $request): void
    {
        AuthMiddleware::requireLogin();
        $pdo = Database::connect();

        $stats = Dashboard::stats($pdo);
        $bestBeforeSettings = BestBefore::settings($pdo);
        $bestBeforeRows = BestBefore::watch($pdo, $bestBeforeSettings);
        $bestBeforeSummary = BestBefore::summary($bestBeforeRows);
        $stats['expiring_batches'] = $bestBeforeSummary['total'];
        $stats['expired_batches'] = $bestBeforeSummary['expired'];
        $lowStock = Dashboard::lowStock($pdo);
        $negativeStock = Dashboard::negativeStock($pdo);
        $stats['negative_stock'] = count($negativeStock);

        $this->view('dashboard/index', [
            'pageTitle' => 'Business Overview',
            'activeMenu' => 'dashboard',
            'notificationCount' => count($lowStock) + count($negativeStock) + count($bestBeforeRows),
            'dailyOnly' => false,
            'stats' => $stats,
            'weekly' => Dashboard::weeklySales($pdo),
            'mix' => Dashboard::saleMix($pdo),
            'topProducts' => Dashboard::topProducts($pdo),
            'recentSales' => Dashboard::recentSales($pdo),
            'recentPurchases' => Dashboard::recentPurchases($pdo),
            'lowStock' => $lowStock,
            'negativeStock' => $negativeStock,
            'expiring' => $this->dashboardAlerts($bestBeforeRows),
            'bestBeforeSettings' => $bestBeforeSettings,
            'bestBeforeSummary' => $bestBeforeSummary,
        ]);
    }

    public function daily(Request $request): void
    {
        AuthMiddleware::requireLogin();
        $pdo = Database::connect();

        $stats = Dashboard::stats($pdo);
        $bestBeforeSettings = BestBefore::settings($pdo);
        $bestBeforeRows = BestBefore::watch($pdo, $bestBeforeSettings);
        $bestBeforeSummary = BestBefore::summary($bestBeforeRows);
        $stats['expiring_batches'] = $bestBeforeSummary['total'];
        $stats['expired_batches'] = $bestBeforeSummary['expired'];
        $lowStock = Dashboard::lowStock($pdo);
        $negativeStock = Dashboard::negativeStock($pdo);
        $stats['negative_stock'] = count($negativeStock);

        $this->view('dashboard/index', [
            'pageTitle' => 'Daily Summary',
            'activeMenu' => 'dashboard-daily',
            'notificationCount' => count($lowStock) + count($negativeStock) + count($bestBeforeRows),
            'dailyOnly' => true,
            'stats' => $stats,
            'weekly' => Dashboard::weeklySales($pdo),
            'mix' => Dashboard::saleMix($pdo),
            'topProducts' => Dashboard::topProducts($pdo),
            'recentSales' => Dashboard::recentSales($pdo),
            'recentPurchases' => Dashboard::recentPurchases($pdo),
            'lowStock' => $lowStock,
            'negativeStock' => $negativeStock,
            'expiring' => $this->dashboardAlerts($bestBeforeRows),
            'bestBeforeSettings' => $bestBeforeSettings,
            'bestBeforeSummary' => $bestBeforeSummary,
        ]);
    }

    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private function dashboardAlerts(array $rows): array
    {
        $out = [];
        foreach (array_slice($rows, 0, 8) as $row) {
            $out[] = [
                'product_name' => $row['product_name'],
                'batch_no' => $row['batch_no'] !== null ? $row['batch_no'] : $row['source_label'],
                'expiry_date' => $row['alert_date'],
                'days_left' => (int) $row['days_left'],
                'status' => $row['status'],
            ];
        }
        return $out;
    }
}
