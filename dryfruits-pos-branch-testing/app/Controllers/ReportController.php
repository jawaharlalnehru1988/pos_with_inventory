<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\Report;
use App\Services\ReportExportService;

final class ReportController extends Controller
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

    private const PRODUCT_COLUMNS = [
        ['key' => 'product', 'label' => 'Product', 'format' => 'text'],
        ['key' => 'sku', 'label' => 'SKU', 'format' => 'text'],
        ['key' => 'unit', 'label' => 'Unit', 'format' => 'text'],
        ['key' => 'stock', 'label' => 'Stock', 'format' => 'number'],
        ['key' => 'sale_qty', 'label' => 'Sale Qty', 'format' => 'number'],
        ['key' => 'sale_value', 'label' => 'Sale Value', 'format' => 'money'],
        ['key' => 'purchase_qty', 'label' => 'Purchase Qty', 'format' => 'number'],
        ['key' => 'purchase_value', 'label' => 'Purchase Value', 'format' => 'money'],
    ];

    private const PROFIT_COLUMNS = [
        ['key' => 'product', 'label' => 'Product', 'format' => 'text'],
        ['key' => 'sku', 'label' => 'SKU', 'format' => 'text'],
        ['key' => 'qty', 'label' => 'Qty', 'format' => 'number'],
        ['key' => 'revenue', 'label' => 'Revenue', 'format' => 'money'],
        ['key' => 'cost', 'label' => 'Cost', 'format' => 'money'],
        ['key' => 'profit', 'label' => 'Profit', 'format' => 'money'],
        ['key' => 'margin', 'label' => 'Margin %', 'format' => 'number'],
    ];

    private const BILL_PROFIT_COLUMNS = [
        ['key' => 'invoice_no', 'label' => 'Bill No', 'format' => 'text'],
        ['key' => 'date', 'label' => 'Date', 'format' => 'date'],
        ['key' => 'customer', 'label' => 'Customer', 'format' => 'text'],
        ['key' => 'sale_type', 'label' => 'Type', 'format' => 'text'],
        ['key' => 'items', 'label' => 'Qty', 'format' => 'number'],
        ['key' => 'revenue', 'label' => 'Revenue', 'format' => 'money'],
        ['key' => 'cost', 'label' => 'Cost', 'format' => 'money'],
        ['key' => 'profit', 'label' => 'Profit / Loss', 'format' => 'money'],
        ['key' => 'margin', 'label' => 'Margin %', 'format' => 'number'],
        ['key' => 'status', 'label' => 'Result', 'format' => 'text'],
    ];

    private const INVENTORY_COLUMNS = [
        ['key' => 'product', 'label' => 'Product', 'format' => 'text'],
        ['key' => 'sku', 'label' => 'SKU', 'format' => 'text'],
        ['key' => 'unit', 'label' => 'Unit', 'format' => 'text'],
        ['key' => 'qty', 'label' => 'Qty', 'format' => 'number'],
        ['key' => 'avg_cost', 'label' => 'Avg Cost', 'format' => 'money'],
        ['key' => 'value', 'label' => 'Value', 'format' => 'money'],
    ];

    private const GST_COLUMNS = [
        ['key' => 'type', 'label' => 'Type', 'format' => 'text'],
        ['key' => 'rate', 'label' => 'Rate %', 'format' => 'number'],
        ['key' => 'taxable', 'label' => 'Taxable', 'format' => 'money'],
        ['key' => 'cgst', 'label' => 'CGST', 'format' => 'money'],
        ['key' => 'sgst', 'label' => 'SGST', 'format' => 'money'],
        ['key' => 'igst', 'label' => 'IGST', 'format' => 'money'],
        ['key' => 'total', 'label' => 'Total GST', 'format' => 'money'],
    ];

    private const EXPENSE_COLUMNS = [
        ['key' => 'category', 'label' => 'Category', 'format' => 'text'],
        ['key' => 'entries', 'label' => 'Entries', 'format' => 'number'],
        ['key' => 'amount', 'label' => 'Amount', 'format' => 'money'],
        ['key' => 'gst', 'label' => 'GST', 'format' => 'money'],
        ['key' => 'total', 'label' => 'Total', 'format' => 'money'],
    ];

    private const CUSTOMER_COLUMNS = [
        ['key' => 'customer', 'label' => 'Customer', 'format' => 'text'],
        ['key' => 'phone', 'label' => 'Phone', 'format' => 'text'],
        ['key' => 'sales', 'label' => 'Sales', 'format' => 'money'],
        ['key' => 'returns', 'label' => 'Returns', 'format' => 'money'],
        ['key' => 'credit_notes', 'label' => 'Credit Notes', 'format' => 'money'],
        ['key' => 'receipts', 'label' => 'Receipts', 'format' => 'money'],
        ['key' => 'outstanding', 'label' => 'Outstanding', 'format' => 'money'],
    ];

    private const SUPPLIER_COLUMNS = [
        ['key' => 'supplier', 'label' => 'Supplier', 'format' => 'text'],
        ['key' => 'phone', 'label' => 'Phone', 'format' => 'text'],
        ['key' => 'purchases', 'label' => 'Purchases', 'format' => 'money'],
        ['key' => 'returns', 'label' => 'Returns', 'format' => 'money'],
        ['key' => 'payments', 'label' => 'Payments', 'format' => 'money'],
        ['key' => 'outstanding', 'label' => 'Outstanding', 'format' => 'money'],
    ];

    private const CASH_FLOW_COLUMNS = [
        ['key' => 'date', 'label' => 'Date', 'format' => 'date'],
        ['key' => 'direction', 'label' => 'Direction', 'format' => 'text'],
        ['key' => 'source', 'label' => 'Source', 'format' => 'text'],
        ['key' => 'reference', 'label' => 'Reference', 'format' => 'text'],
        ['key' => 'account', 'label' => 'Account', 'format' => 'text'],
        ['key' => 'amount', 'label' => 'Amount', 'format' => 'money'],
    ];

    private const REPORTS = [
        'report-sales' => [
            'method' => 'sales',
            'title' => 'Sales Reports',
            'description' => 'Completed sales with tax, payments and balances.',
            'dateFilter' => true,
            'columns' => self::BILL_COLUMNS,
        ],
        'report-purchase' => [
            'method' => 'purchases',
            'title' => 'Purchase Reports',
            'description' => 'Received purchase bills with tax, payments and balances.',
            'dateFilter' => true,
            'columns' => self::BILL_COLUMNS,
        ],
        'report-retail' => [
            'method' => 'retailSales',
            'title' => 'Retail Sales Reports',
            'description' => 'Counter sales from real completed bills.',
            'dateFilter' => true,
            'columns' => self::BILL_COLUMNS,
        ],
        'report-wholesale' => [
            'method' => 'wholesaleSales',
            'title' => 'Wholesale Sales Reports',
            'description' => 'Wholesale sales from real completed bills.',
            'dateFilter' => true,
            'columns' => self::BILL_COLUMNS,
        ],
        'report-products' => [
            'method' => 'products',
            'title' => 'Product-wise Reports',
            'description' => 'Stock and movement by product.',
            'dateFilter' => true,
            'columns' => self::PRODUCT_COLUMNS,
        ],
        'report-profit' => [
            'method' => 'profit',
            'title' => 'Profit Reports',
            'description' => 'Sale value, cost and margin by product.',
            'dateFilter' => true,
            'columns' => self::PROFIT_COLUMNS,
        ],
        'report-bill-profit' => [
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
        'report-inventory' => [
            'method' => 'inventory',
            'title' => 'Inventory Reports',
            'description' => 'Current stock quantity and valuation.',
            'dateFilter' => false,
            'columns' => self::INVENTORY_COLUMNS,
        ],
        'report-gst' => [
            'method' => 'gst',
            'title' => 'GST Reports',
            'description' => 'Taxable value and GST split by rate and direction.',
            'dateFilter' => true,
            'columns' => self::GST_COLUMNS,
        ],
        'report-expense' => [
            'method' => 'expenses',
            'title' => 'Expense Reports',
            'description' => 'Posted expenses by category.',
            'dateFilter' => true,
            'columns' => self::EXPENSE_COLUMNS,
        ],
        'report-customer-outstanding' => [
            'method' => 'customerOutstanding',
            'title' => 'Customer Outstanding',
            'description' => 'Amounts due from customers after returns, credit notes and receipts.',
            'dateFilter' => false,
            'columns' => self::CUSTOMER_COLUMNS,
        ],
        'report-supplier-outstanding' => [
            'method' => 'supplierOutstanding',
            'title' => 'Supplier Outstanding',
            'description' => 'Amounts payable to suppliers after returns and payments.',
            'dateFilter' => false,
            'columns' => self::SUPPLIER_COLUMNS,
        ],
        'report-cash-flow' => [
            'method' => 'cashFlow',
            'title' => 'Cash Flow',
            'description' => 'Recorded cash account movements.',
            'dateFilter' => true,
            'columns' => self::CASH_FLOW_COLUMNS,
        ],
    ];

    public function show(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'reports.view');

        $slug = ltrim($request->route(), '/');
        $definition = self::REPORTS[$slug] ?? null;
        if ($definition === null) {
            $this->notFound();
            return;
        }

        [$from, $to] = $this->range($request);
        $method = $definition['method'];
        $report = Report::$method($pdo, $from, $to);

        $this->view('reports/show', $this->pageData($pdo, $definition['title'], $slug, [
            'slug' => $slug,
            'report' => $definition,
            'rows' => $report['rows'],
            'totals' => $report['totals'],
            'chart' => $report['chart'],
            'from' => $from,
            'to' => $to,
            'canExport' => Auth::hasPermission($pdo, 'reports.export'),
        ]));
    }

    public function export(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'reports.export');

        $slug = trim((string) $request->input('report', ''));
        $definition = self::REPORTS[$slug] ?? null;
        if ($definition === null) {
            $this->notFound();
            return;
        }

        [$from, $to] = $this->range($request);
        $method = $definition['method'];
        $report = Report::$method($pdo, $from, $to);
        $shop = $pdo->query('SELECT shop_name, gstin, address, city, state, pincode, phone FROM shop_settings WHERE id = 1')->fetch() ?: [];

        ReportExportService::download(
            (string) $request->input('format', 'csv'),
            $definition['title'],
            $definition['columns'],
            $report['rows'] ?? [],
            $slug . '-' . date('Y-m-d'),
            $report['totals'] ?? [],
            [
                'shop' => $shop,
                'from' => !empty($definition['dateFilter']) ? $from : '',
                'to' => !empty($definition['dateFilter']) ? $to : '',
            ]
        );
    }

    /** @return array{0:string,1:string} */
    private function range(Request $request): array
    {
        return [trim((string) $request->input('from', '')), trim((string) $request->input('to', ''))];
    }

    private function notFound(): void
    {
        http_response_code(404);
        echo '<!doctype html><title>Report not found</title><div style="font-family:sans-serif;padding:40px">'
            . '<h1>404</h1><p>Report not found.</p><a href="' . e(url('dashboard')) . '">Go to dashboard</a></div>';
        exit;
    }
}
