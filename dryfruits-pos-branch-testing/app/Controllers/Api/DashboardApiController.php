<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Database;
use App\Core\Request;
use App\Models\BestBefore;
use App\Models\Dashboard;

final class DashboardApiController extends ApiController
{
    public function index(Request $request): void
    {
        $this->requireApiAuth();
        $pdo = Database::connect();

        $dailyOnly = (string) $request->input('mode', '') === 'daily';
        $stats = Dashboard::stats($pdo);
        $bestBeforeSettings = BestBefore::settings($pdo);
        $bestBeforeRows = BestBefore::watch($pdo, $bestBeforeSettings);
        $bestBeforeSummary = BestBefore::summary($bestBeforeRows);
        $stats['expiring_batches'] = $bestBeforeSummary['total'];
        $stats['expired_batches'] = $bestBeforeSummary['expired'];
        $lowStock = Dashboard::lowStock($pdo);
        $negativeStock = Dashboard::negativeStock($pdo);
        $stats['negative_stock'] = count($negativeStock);

        $expiring = [];
        foreach (array_slice($bestBeforeRows, 0, 8) as $row) {
            $expiring[] = [
                'product_name' => $row['product_name'],
                'batch_no' => $row['batch_no'] !== null ? $row['batch_no'] : $row['source_label'],
                'expiry_date' => $row['alert_date'],
                'days_left' => (int) $row['days_left'],
                'status' => $row['status'],
            ];
        }

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'daily_only' => $dailyOnly,
                'stats' => $stats,
                'weekly' => Dashboard::weeklySales($pdo),
                'mix' => Dashboard::saleMix($pdo),
                'top_products' => Dashboard::topProducts($pdo),
                'recent_sales' => Dashboard::recentSales($pdo),
                'recent_purchases' => Dashboard::recentPurchases($pdo),
                'low_stock' => $lowStock,
                'negative_stock' => $negativeStock,
                'expiring' => $expiring,
                'best_before_settings' => $bestBeforeSettings,
                'best_before_summary' => $bestBeforeSummary,
            ],
        ]);
    }
}
