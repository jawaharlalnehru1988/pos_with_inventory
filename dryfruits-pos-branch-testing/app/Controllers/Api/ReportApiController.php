<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Models\Report;
use App\Services\ReportExportService;

final class ReportApiController extends ApiController
{
    private const BILL_COLUMNS = [
        ['key' => 'date', 'label' => 'Date', 'format' => 'date'],
        ['key' => 'reference', 'label' => 'Reference', 'format' => 'text'],
        ['key' => 'party', 'label' => 'Party', 'format' => 'text'],
        ['key' => 'kind', 'label' => 'Kind', 'format' => 'text'],
        ['key' => 'subtotal', 'label' => 'Subtotal', 'format' => 'money'],
        ['key' => 'discount', 'label' => 'Discount', 'format' => 'money'],
        ['key' => 'taxable', 'label' => 'Taxable', 'format' => 'money'],
        ['key' => 'gst', 'label' => 'GST', 'format' => 'money'],
        ['key' => 'total', 'label' => 'Total', 'format' => 'money'],
        ['key' => 'paid', 'label' => 'Paid', 'format' => 'money'],
        ['key' => 'balance', 'label' => 'Balance', 'format' => 'money'],
    ];

    private const DEFINITIONS = [
        'sales' => [
            'slug' => 'report-sales',
            'method' => 'sales',
            'title' => 'Sales Reports',
            'description' => 'Completed sales with tax, payments and balances.',
            'dateFilter' => true,
            'columns' => self::BILL_COLUMNS,
        ],
        'purchases' => [
            'slug' => 'report-purchase',
            'method' => 'purchases',
            'title' => 'Purchase Reports',
            'description' => 'Received purchase bills with tax, payments and balances.',
            'dateFilter' => true,
            'columns' => self::BILL_COLUMNS,
        ],
        'retail' => [
            'slug' => 'report-retail',
            'method' => 'retailSales',
            'title' => 'Retail Sales Reports',
            'description' => 'Counter sales from real completed bills.',
            'dateFilter' => true,
            'columns' => self::BILL_COLUMNS,
        ],
        'wholesale' => [
            'slug' => 'report-wholesale',
            'method' => 'wholesaleSales',
            'title' => 'Wholesale Sales Reports',
            'description' => 'Wholesale sales from real completed bills.',
            'dateFilter' => true,
            'columns' => self::BILL_COLUMNS,
        ],
        'products' => [
            'slug' => 'report-products',
            'method' => 'products',
            'title' => 'Product-wise Reports',
            'description' => 'Stock and movement by product.',
            'dateFilter' => true,
            'columns' => [
                ['key' => 'product', 'label' => 'Product', 'format' => 'text'],
                ['key' => 'sku', 'label' => 'SKU', 'format' => 'text'],
                ['key' => 'unit', 'label' => 'Unit', 'format' => 'text'],
                ['key' => 'stock', 'label' => 'Stock', 'format' => 'number'],
                ['key' => 'sale_qty', 'label' => 'Sale Qty', 'format' => 'number'],
                ['key' => 'sale_value', 'label' => 'Sale Value', 'format' => 'money'],
                ['key' => 'purchase_qty', 'label' => 'Purchase Qty', 'format' => 'number'],
                ['key' => 'purchase_value', 'label' => 'Purchase Value', 'format' => 'money'],
            ],
        ],
        'profit' => [
            'slug' => 'report-profit',
            'method' => 'profit',
            'title' => 'Profit Reports',
            'description' => 'Sale value, cost and margin by product.',
            'dateFilter' => true,
            'columns' => [
                ['key' => 'product', 'label' => 'Product', 'format' => 'text'],
                ['key' => 'sku', 'label' => 'SKU', 'format' => 'text'],
                ['key' => 'qty', 'label' => 'Qty', 'format' => 'number'],
                ['key' => 'revenue', 'label' => 'Revenue', 'format' => 'money'],
                ['key' => 'cost', 'label' => 'Cost', 'format' => 'money'],
                ['key' => 'profit', 'label' => 'Profit', 'format' => 'money'],
                ['key' => 'margin', 'label' => 'Margin %', 'format' => 'number'],
            ],
        ],
        'bill-profit' => [
            'slug' => 'report-bill-profit',
            'method' => 'billProfit',
            'title' => 'Bill-wise Profit and Loss',
            'description' => 'Profit = Sales (incl. GST) − Purchase (incl. GST) for every completed sale bill.',
            'dateFilter' => true,
            'columns' => [
                ['key' => 'invoice_no', 'label' => 'Bill No', 'format' => 'text'],
                ['key' => 'date', 'label' => 'Date', 'format' => 'date'],
                ['key' => 'customer', 'label' => 'Customer', 'format' => 'text'],
                ['key' => 'sale_type', 'label' => 'Type', 'format' => 'text'],
                ['key' => 'items', 'label' => 'Qty', 'format' => 'number'],
                ['key' => 'revenue', 'label' => 'Sales (Incl. GST)', 'format' => 'money'],
                ['key' => 'cost', 'label' => 'Purchase (Incl. GST)', 'format' => 'money'],
                ['key' => 'profit', 'label' => 'Profit / Loss', 'format' => 'money'],
                ['key' => 'margin', 'label' => 'Margin %', 'format' => 'number'],
                ['key' => 'status', 'label' => 'Result', 'format' => 'text'],
            ],
        ],
        'inventory' => [
            'slug' => 'report-inventory',
            'method' => 'inventory',
            'title' => 'Inventory Reports',
            'description' => 'Current stock quantity and valuation.',
            'dateFilter' => false,
            'columns' => [
                ['key' => 'product', 'label' => 'Product', 'format' => 'text'],
                ['key' => 'sku', 'label' => 'SKU', 'format' => 'text'],
                ['key' => 'unit', 'label' => 'Unit', 'format' => 'text'],
                ['key' => 'qty', 'label' => 'Qty', 'format' => 'number'],
                ['key' => 'avg_cost', 'label' => 'Avg Cost', 'format' => 'money'],
                ['key' => 'value', 'label' => 'Value', 'format' => 'money'],
            ],
        ],
        'gst' => [
            'slug' => 'report-gst',
            'method' => 'gst',
            'title' => 'GST Reports',
            'description' => 'Taxable value and GST split by rate and direction.',
            'dateFilter' => true,
            'columns' => [
                ['key' => 'type', 'label' => 'Type', 'format' => 'text'],
                ['key' => 'rate', 'label' => 'Rate %', 'format' => 'number'],
                ['key' => 'taxable', 'label' => 'Taxable', 'format' => 'money'],
                ['key' => 'cgst', 'label' => 'CGST', 'format' => 'money'],
                ['key' => 'sgst', 'label' => 'SGST', 'format' => 'money'],
                ['key' => 'igst', 'label' => 'IGST', 'format' => 'money'],
                ['key' => 'total', 'label' => 'Total GST', 'format' => 'money'],
            ],
        ],
        'expenses' => [
            'slug' => 'report-expense',
            'method' => 'expenses',
            'title' => 'Expense Reports',
            'description' => 'Posted expenses by category.',
            'dateFilter' => true,
            'columns' => [
                ['key' => 'category', 'label' => 'Category', 'format' => 'text'],
                ['key' => 'entries', 'label' => 'Entries', 'format' => 'number'],
                ['key' => 'amount', 'label' => 'Amount', 'format' => 'money'],
                ['key' => 'gst', 'label' => 'GST', 'format' => 'money'],
                ['key' => 'total', 'label' => 'Total', 'format' => 'money'],
            ],
        ],
        'customer_outstanding' => [
            'slug' => 'report-customer-outstanding',
            'method' => 'customerOutstanding',
            'title' => 'Customer Outstanding',
            'description' => 'Amounts due from customers after returns, credit notes and receipts.',
            'dateFilter' => false,
            'columns' => [
                ['key' => 'customer', 'label' => 'Customer', 'format' => 'text'],
                ['key' => 'phone', 'label' => 'Phone', 'format' => 'text'],
                ['key' => 'sales', 'label' => 'Sales', 'format' => 'money'],
                ['key' => 'returns', 'label' => 'Returns', 'format' => 'money'],
                ['key' => 'credit_notes', 'label' => 'Credit Notes', 'format' => 'money'],
                ['key' => 'receipts', 'label' => 'Receipts', 'format' => 'money'],
                ['key' => 'outstanding', 'label' => 'Outstanding', 'format' => 'money'],
            ],
        ],
        'supplier_outstanding' => [
            'slug' => 'report-supplier-outstanding',
            'method' => 'supplierOutstanding',
            'title' => 'Supplier Outstanding',
            'description' => 'Amounts payable to suppliers after returns and payments.',
            'dateFilter' => false,
            'columns' => [
                ['key' => 'supplier', 'label' => 'Supplier', 'format' => 'text'],
                ['key' => 'phone', 'label' => 'Phone', 'format' => 'text'],
                ['key' => 'purchases', 'label' => 'Purchases', 'format' => 'money'],
                ['key' => 'returns', 'label' => 'Returns', 'format' => 'money'],
                ['key' => 'payments', 'label' => 'Payments', 'format' => 'money'],
                ['key' => 'outstanding', 'label' => 'Outstanding', 'format' => 'money'],
            ],
        ],
        'cash_flow' => [
            'slug' => 'report-cash-flow',
            'method' => 'cashFlow',
            'title' => 'Cash Flow',
            'description' => 'Recorded cash account movements.',
            'dateFilter' => true,
            'columns' => [
                ['key' => 'date', 'label' => 'Date', 'format' => 'date'],
                ['key' => 'direction', 'label' => 'Direction', 'format' => 'text'],
                ['key' => 'source', 'label' => 'Source', 'format' => 'text'],
                ['key' => 'reference', 'label' => 'Reference', 'format' => 'text'],
                ['key' => 'account', 'label' => 'Account', 'format' => 'text'],
                ['key' => 'amount', 'label' => 'Amount', 'format' => 'money'],
            ],
        ],
    ];

    public function show(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'reports.view');

        $type = (string) $request->input('type', 'sales');
        $from = trim((string) $request->input('from', ''));
        $to = trim((string) $request->input('to', ''));

        $def = self::DEFINITIONS[$type] ?? self::DEFINITIONS['sales'];
        $method = $def['method'];
        $report = Report::$method($pdo, $from, $to);

        $this->jsonResponse([
            'ok' => true,
            'type' => $type,
            'data' => [
                'slug' => $def['slug'],
                'title' => $def['title'],
                'description' => $def['description'],
                'dateFilter' => $def['dateFilter'],
                'columns' => $def['columns'],
                'rows' => $report['rows'] ?? [],
                'totals' => $report['totals'] ?? [],
                'chart' => $report['chart'] ?? ['labels' => [], 'values' => [], 'label' => ''],
                'can_export' => Auth::hasPermission($pdo, 'reports.export'),
            ],
        ]);
    }

    public function export(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'reports.export');

        $type = trim((string) $request->input('type', ''));
        $slugParam = trim((string) $request->input('report', ''));
        $def = null;
        if ($type !== '' && isset(self::DEFINITIONS[$type])) {
            $def = self::DEFINITIONS[$type];
        } elseif ($slugParam !== '') {
            foreach (self::DEFINITIONS as $candidate) {
                if ($candidate['slug'] === $slugParam) {
                    $def = $candidate;
                    break;
                }
            }
        }
        if ($def === null) {
            $def = self::DEFINITIONS['sales'];
        }

        $from = !empty($def['dateFilter']) ? trim((string) $request->input('from', '')) : '';
        $to = !empty($def['dateFilter']) ? trim((string) $request->input('to', '')) : '';

        $method = $def['method'];
        $report = Report::$method($pdo, $from, $to);
        $shop = $pdo->query('SELECT shop_name, gstin, address, city, state, pincode, phone FROM shop_settings WHERE id = 1')->fetch() ?: [];

        ReportExportService::download(
            (string) $request->input('format', 'csv'),
            $def['title'],
            $def['columns'],
            $report['rows'] ?? [],
            $def['slug'] . '-' . date('Y-m-d'),
            $report['totals'] ?? [],
            [
                'shop' => $shop,
                'from' => $from,
                'to' => $to,
            ]
        );
    }
}
