<?php
declare(strict_types=1);

/**
 * Phase 5 architecture smoke test.
 * Run with: php tests/smoke.php
 */

$root = dirname(__DIR__);
$failures = [];

$requiredFiles = [
    'composer.json',
    'composer.lock',
    'vendor/autoload.php',
    '.env.example',
    '.htaccess',
    'config/app.php',
    'config/database.php',
    'config/modules.php',
    'database/schema.sql',
    'database/migrations/phase3.sql',
    'database/migrations/phase3_discounts.sql',
    'database/migrations/phase3_best_before.sql',
    'database/migrations/phase4.sql',
    'database/migrations/phase4_customer_details.sql',
    'database/migrations/phase4_best_before_alerts.sql',
    'database/migrations/phase4_negative_stock.sql',
    'database/migrations/phase5.sql',
    'database/migrations/phase6_non_gst.sql',
    'database/migrations/phase7_bill_soft_delete.sql',
    'database/migrations/phase8_dynamic_items.sql',
    'database/migrations/phase8_stock_edit_delete.sql',
    'database/migrations/phase9_packing_wastage.sql',
    'database/migrations/phase9_supplier_bill_number.sql',
    'database/migrations/phase12_forgot_password.sql',
    'database/migrations/phase15_financial_year.sql',
    'database/migrations/phase16_pricing_units.sql',
    'database/seeders/seed.sql',
    'database/seeders/demo.sql',
    'public/index.php',
    'public/install.php',
    'public/assets/css/app.css',
    'public/assets/js/app.js',
    'public/assets/js/item-picker.js',
    'app/Services/UnitConversionService.php',
    'app/Services/ProductService.php',
    'app/Services/Captcha.php',
    'app/Services/MailService.php',
    'app/Services/PasswordResetService.php',
    'app/Services/FinancialYearService.php',
    'app/Services/ProductPricingService.php',
    'tests/product_pricing_test.php',
    'tests/product_pricing_http_test.php',
    'tests/change_password_http_test.php',
    'tests/attendance_date_http_test.php',
    'public/assets/uploads/.htaccess',
    'public/assets/uploads/products/.htaccess',
    'public/assets/uploads/shop/.htaccess',
    'app/Core/Router.php',
    'app/Core/Controller.php',
    'app/Core/Auth.php',
    'app/Helpers/helpers.php',
    'app/Validators/Validator.php',
    'app/Controllers/AuthController.php',
    'app/Controllers/CategoryController.php',
    'app/Controllers/BrandController.php',
    'app/Controllers/UnitController.php',
    'app/Controllers/ProductController.php',
    'app/Controllers/CustomerController.php',
    'app/Controllers/SupplierController.php',
    'app/Controllers/SettingsController.php',
    'app/Controllers/BarcodeController.php',
    'app/Controllers/StockController.php',
    'app/Controllers/PosController.php',
    'app/Controllers/SaleController.php',
    'app/Controllers/QuotationController.php',
    'app/Controllers/SalesReturnController.php',
    'app/Controllers/CreditNoteController.php',
    'app/Controllers/PurchaseController.php',
    'app/Controllers/PurchaseOrderController.php',
    'app/Controllers/PurchaseReturnController.php',
    'app/Controllers/SupplierPaymentController.php',
    'app/Controllers/ExpenseCategoryController.php',
    'app/Controllers/ExpenseController.php',
    'app/Controllers/IncomeController.php',
    'app/Controllers/CashAccountController.php',
    'app/Controllers/BankAccountController.php',
    'app/Controllers/CustomerPaymentController.php',
    'app/Controllers/LedgerController.php',
    'app/Controllers/AccountingController.php',
    'app/Controllers/ReportController.php',
    'app/Controllers/EmployeeController.php',
    'app/Controllers/AttendanceController.php',
    'app/Controllers/SalaryController.php',
    'app/Controllers/UserController.php',
    'app/Controllers/RoleController.php',
    'app/Controllers/BackupController.php',
    'app/Controllers/AuditLogController.php',
    'app/Models/Category.php',
    'app/Models/Brand.php',
    'app/Models/Unit.php',
    'app/Models/Product.php',
    'app/Models/Customer.php',
    'app/Models/Supplier.php',
    'app/Models/TaxRate.php',
    'app/Models/AuditLog.php',
    'app/Models/Barcode.php',
    'app/Models/Stock.php',
    'app/Models/Sale.php',
    'app/Models/Quotation.php',
    'app/Models/SalesReturn.php',
    'app/Models/CreditNote.php',
    'app/Models/Purchase.php',
    'app/Models/PurchaseOrder.php',
    'app/Models/PurchaseReturn.php',
    'app/Models/PaymentMethod.php',
    'app/Models/ExpenseCategory.php',
    'app/Models/Expense.php',
    'app/Models/Income.php',
    'app/Models/CashAccount.php',
    'app/Models/BankAccount.php',
    'app/Models/CustomerPayment.php',
    'app/Models/Ledger.php',
    'app/Models/Accounting.php',
    'app/Models/Report.php',
    'app/Models/Employee.php',
    'app/Models/Attendance.php',
    'app/Models/Salary.php',
    'app/Models/Role.php',
    'app/Models/Permission.php',
    'app/Models/Backup.php',
    'app/Services/ReportExportService.php',
    'app/Services/BackupService.php',
    'resources/views/layouts/main.php',
    'resources/views/layouts/auth.php',
    'resources/views/auth/forgot_password.php',
    'resources/views/auth/reset_password.php',
    'resources/views/account/change_password.php',
    'resources/views/settings/email.php',
    'resources/views/dashboard/index.php',
    'resources/views/roadmap/show.php',
    'resources/views/partials/errors.php',
    'resources/views/partials/item_quick_modal.php',
    'resources/views/categories/index.php',
    'resources/views/categories/form.php',
    'resources/views/brands/index.php',
    'resources/views/brands/form.php',
    'resources/views/units/index.php',
    'resources/views/units/form.php',
    'resources/views/products/index.php',
    'resources/views/products/form.php',
    'resources/views/customers/index.php',
    'resources/views/customers/form.php',
    'resources/views/suppliers/index.php',
    'resources/views/suppliers/form.php',
    'resources/views/settings/_tabs.php',
    'resources/views/settings/shop.php',
    'resources/views/settings/financial_year.php',
    'resources/views/settings/invoice.php',
    'resources/views/settings/gst.php',
    'resources/views/settings/barcode.php',
    'resources/views/layouts/print.php',
    'resources/views/barcodes/index.php',
    'resources/views/barcodes/form.php',
    'resources/views/barcodes/print.php',
    'resources/views/stock/_tabs.php',
    'resources/views/stock/summary.php',
    'resources/views/stock/opening.php',
    'resources/views/stock/adjustments.php',
    'resources/views/stock/adjustment_form.php',
    'resources/views/stock/transfers.php',
    'resources/views/stock/transfer_form.php',
    'resources/views/stock/transfer_view.php',
    'resources/views/stock/batches.php',
    'resources/views/stock/batch_form.php',
    'resources/views/stock/expiry.php',
    'resources/views/stock/low_stock.php',
    'resources/views/stock/valuation.php',
    'resources/views/stock/movements.php',
    'resources/views/stock/movement_form.php',
    'resources/views/pos/form.php',
    'resources/views/sales/index.php',
    'resources/views/sales/hold_bills.php',
    'resources/views/sales/show.php',
    'resources/views/sales/print.php',
    'resources/views/quotations/index.php',
    'resources/views/quotations/form.php',
    'resources/views/quotations/show.php',
    'resources/views/quotations/print.php',
    'resources/views/purchases/index.php',
    'resources/views/purchases/form.php',
    'resources/views/purchases/show.php',
    'resources/views/purchases/print.php',
    'resources/views/purchase_orders/index.php',
    'resources/views/purchase_orders/form.php',
    'resources/views/purchase_orders/show.php',
    'resources/views/purchase_orders/receive.php',
    'resources/views/purchase_returns/index.php',
    'resources/views/purchase_returns/form.php',
    'resources/views/purchase_returns/show.php',
    'resources/views/sales_returns/index.php',
    'resources/views/sales_returns/form.php',
    'resources/views/sales_returns/show.php',
    'resources/views/credit_notes/index.php',
    'resources/views/credit_notes/form.php',
    'resources/views/credit_notes/show.php',
    'resources/views/supplier_payments/index.php',
    'resources/views/supplier_payments/form.php',
    'resources/views/expense_categories/index.php',
    'resources/views/expense_categories/form.php',
    'resources/views/expenses/index.php',
    'resources/views/expenses/form.php',
    'resources/views/income/index.php',
    'resources/views/income/form.php',
    'resources/views/cash_accounts/index.php',
    'resources/views/cash_accounts/form.php',
    'resources/views/cash_accounts/transfer.php',
    'resources/views/bank_accounts/index.php',
    'resources/views/bank_accounts/form.php',
    'resources/views/customer_payments/index.php',
    'resources/views/customer_payments/form.php',
    'resources/views/ledgers/customer.php',
    'resources/views/ledgers/supplier.php',
    'resources/views/accounting/payments.php',
    'resources/views/accounting/receipts.php',
    'resources/views/accounting/day_book.php',
    'resources/views/accounting/general_ledger.php',
    'resources/views/accounting/profit_loss.php',
    'resources/views/accounting/balance_sheet.php',
    'resources/views/reports/show.php',
    'resources/views/gst_returns/index.php',
    'app/Controllers/GstReturnController.php',
    'app/Services/GstReturnService.php',
    'tests/gst_return_test.php',
    'tests/gst_return_http_test.php',
    'resources/views/employees/index.php',
    'resources/views/employees/form.php',
    'resources/views/attendance/index.php',
    'resources/views/attendance/form.php',
    'resources/views/salaries/index.php',
    'resources/views/salaries/form.php',
    'resources/views/users/index.php',
    'resources/views/users/form.php',
    'resources/views/roles/index.php',
    'resources/views/roles/form.php',
    'resources/views/roles/permissions.php',
    'resources/views/backups/index.php',
    'resources/views/audit_logs/index.php',
    'resources/views/settings/best_before.php',
    'resources/views/settings/printer.php',
    'resources/views/settings/payment_methods.php',
    'resources/views/whatsapp/settings.php',
    'resources/views/whatsapp/logs.php',
    'resources/views/whatsapp/_cloud_send.php',
    'app/Services/WhatsAppCloudService.php',
    'app/Models/WhatsAppMessage.php',
    'app/Controllers/WhatsAppCloudController.php',
    'database/migrations/phase10_whatsapp_cloud.sql',
    'database/migrations/phase11_branches.sql',
    'app/Core/BranchContext.php',
    'app/Models/Location.php',
    'app/Models/Branch.php',
    'app/Controllers/BranchController.php',
    'resources/views/branches/index.php',
    'resources/views/branches/show.php',
    'resources/views/branches/stock.php',
    'resources/views/branches/accounts.php',
    'resources/views/branches/users.php',
    'resources/views/branches/support.php',
    'resources/views/branches/locations.php',
    'resources/views/branches/location_form.php',
    'resources/views/branches/transfers.php',
    'resources/views/branches/transfer_form.php',
    'resources/views/branches/transfer_view.php',
    'resources/views/branches/receive.php',
    'resources/views/branches/_support_banner.php',
    'tests/branch_http_test.php',
    'tests/whatsapp_cloud_test.php',
    'app/Models/BestBefore.php',
    'database/migrations/phase4_best_before_alerts.sql',
    'routes/web.php',
];

foreach ($requiredFiles as $file) {
    if (!is_file($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file))) {
        $failures[] = "Missing file: {$file}";
    }
}

$schema = (string) file_get_contents($root . '/database/schema.sql');
preg_match_all('/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`?([a-z0-9_]+)`?/i', $schema, $matches);
$tables = array_map('strtolower', $matches[1] ?? []);

$requiredTables = [
    'users', 'roles', 'permissions', 'role_permissions', 'login_attempts',
    'password_reset_tokens', 'mail_log',
    'shop_settings', 'settings', 'document_sequences', 'financial_years', 'financial_year_balances',
    'categories', 'brands', 'units', 'products', 'product_units',
    'stock_batches', 'stock_movements',
    'customers', 'customer_prices', 'suppliers',
    'sales', 'sale_items', 'sale_stock_allocations', 'sale_payments', 'sales_returns', 'sales_return_items',
    'purchases', 'purchase_items', 'purchase_orders', 'purchase_order_items',
    'purchase_payments', 'purchase_returns', 'purchase_return_items',
    'quotations', 'quotation_items',
    'expense_categories', 'expenses', 'income', 'cash_accounts', 'bank_accounts',
    'payment_methods', 'cash_transactions', 'chart_of_accounts',
    'journal_entries', 'journal_entry_lines',
    'tax_rates', 'employees', 'attendance', 'salaries',
    'stock_adjustments', 'stock_transfers', 'stock_transfer_items', 'stock_transfer_allocations',
    'credit_notes', 'credit_note_items', 'debit_notes', 'debit_note_items',
    'audit_logs', 'backups',
    'locations', 'branch_transfers', 'branch_support_sessions',
];

foreach ($requiredTables as $table) {
    if (!in_array(strtolower($table), $tables, true)) {
        $failures[] = "Missing schema table: {$table}";
    }
}

if (!str_contains($schema, 'DECIMAL(18,2)')) {
    $failures[] = 'Financial DECIMAL columns were not found in the schema.';
}
if (!str_contains($schema, 'best_before DATE NULL')) {
    $failures[] = 'Schema is missing the product best-before date column.';
}
if (!str_contains($schema, 'best_before_alert_days SMALLINT UNSIGNED NULL DEFAULT NULL')) {
    $failures[] = 'Schema is missing the per-product best-before alert window.';
}
if (!str_contains($schema, 'label_discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00')) {
    $failures[] = 'Schema is missing product/category label discount columns.';
}
if (substr_count($schema, 'batch_id INT UNSIGNED NULL') < 4) {
    $failures[] = 'Schema is missing Phase 4 batch tracking columns.';
}
if (substr_count($schema, 'sale_id INT UNSIGNED NULL') < 2) {
    $failures[] = 'Schema is missing quotation-to-sale traceability.';
}
if (!str_contains($schema, 'CONSTRAINT fk_si_batch') || !str_contains($schema, 'CONSTRAINT fk_quotations_sale')) {
    $failures[] = 'Phase 4 foreign keys are missing from the schema.';
}
if (!str_contains($schema, 'reward_points INT UNSIGNED NOT NULL DEFAULT 0')) {
    $failures[] = 'Schema is missing the customer reward-points column.';
}
if (!str_contains($schema, 'customer_name VARCHAR(150) NULL') || !str_contains($schema, 'customer_phone VARCHAR(30) NULL')) {
    $failures[] = 'Schema is missing the sale customer snapshot columns.';
}
if (!str_contains($schema, "ENUM('active','expired','exhausted','damaged','negative')")) {
    $failures[] = 'Schema is missing the negative batch status.';
}
if (!str_contains($schema, 'CREATE TABLE IF NOT EXISTS sale_stock_allocations')
    || !str_contains($schema, 'fk_ssa_batch')) {
    $failures[] = 'Schema is missing precise sale stock allocations.';
}
if (!str_contains($schema, 'CREATE TABLE IF NOT EXISTS purchase_orders')
    || !str_contains($schema, 'CREATE TABLE IF NOT EXISTS purchase_order_items')) {
    $failures[] = 'Schema is missing Phase 5 purchase order tables.';
}
foreach (["'purchase_return_deduct'", "'sale_return_add'", "'purchase_add'"] as $needle) {
    if (!str_contains($schema, $needle)) {
        $failures[] = "Schema is missing Phase 5 stock movement type: {$needle}";
    }
}

if (!str_contains($schema, 'CREATE TABLE IF NOT EXISTS locations')
    || !str_contains($schema, 'CREATE TABLE IF NOT EXISTS branch_transfers')
    || !str_contains($schema, 'CREATE TABLE IF NOT EXISTS branch_support_sessions')) {
    $failures[] = 'Phase 11 branch tables are missing from the schema.';
}
foreach (['ADD COLUMN location_id INT UNSIGNED NULL AFTER role_id', 'ADD COLUMN location VARCHAR(120) NULL AFTER user_id'] as $needle) {
    if (!str_contains($schema, $needle)) {
        $failures[] = 'Schema is missing the branch column: ' . $needle;
    }
}

$seed = (string) file_get_contents($root . '/database/seeders/seed.sql');
foreach (['branch.view', 'branch.review', 'branch.transfer', 'branch.support', 'branch.users', 'branch.accounts.view',
          'mail.view', 'mail.configure', 'financial_year.change',
          'Branch Admin', 'Branch Billing', 'Branch Inventory', 'Branch Accountant'] as $needle) {
    if (!str_contains($seed, $needle)) {
        $failures[] = 'Seed data is missing: ' . $needle;
    }
}

if (!is_dir($root . '/storage/backups')) {
    $failures[] = 'Storage backup directory is missing.';
}

$routes = (string) file_get_contents($root . '/routes/web.php');
$routeChecks = [
    "'/forgot-password' => 'AuthController@forgotForm'",
    "'/reset-password' => 'AuthController@resetForm'",
    "'/account/change-password' => 'AuthController@changePasswordForm'",
    "'/settings/email' => 'SettingsController@email'",
    "'/categories' => 'CategoryController@index'",
    "'/brands' => 'BrandController@index'",
    "'/units' => 'UnitController@index'",
    "'/products' => 'ProductController@index'",
    "'/products/search' => 'ProductController@search'",
    "'/products/{id}/detail' => 'ProductController@detail'",
    "'/products/quick-item' => 'ProductController@quickStore'",
    "'/customers' => 'CustomerController@index'",
    "'/customers/lookup' => 'PosController@customerLookup'",
    "'/suppliers' => 'SupplierController@index'",
    "'/settings/shop' => 'SettingsController@shop'",
    "'/settings/financial-year' => 'SettingsController@financialYear'",
    "'/settings/email' => 'SettingsController@email'",
    "'/expense-categories' => 'ExpenseCategoryController@index'",
    "'/expenses' => 'ExpenseController@index'",
    "'/income' => 'IncomeController@index'",
    "'/cash-accounts' => 'CashAccountController@index'",
    "'/bank-accounts' => 'BankAccountController@index'",
    "'/customer-payments' => 'CustomerPaymentController@index'",
    "'/customer-ledger' => 'LedgerController@customer'",
    "'/supplier-ledger' => 'LedgerController@supplier'",
    "'/payments' => 'AccountingController@payments'",
    "'/receipts' => 'AccountingController@receipts'",
    "'/day-book' => 'AccountingController@dayBook'",
    "'/general-ledger' => 'AccountingController@generalLedger'",
    "'/profit-loss' => 'AccountingController@profitLoss'",
    "'/balance-sheet' => 'AccountingController@balanceSheet'",
    "'/report-sales' => 'ReportController@show'",
    "'/report-purchase' => 'ReportController@show'",
    "'/report-retail' => 'ReportController@show'",
    "'/report-wholesale' => 'ReportController@show'",
    "'/report-products' => 'ReportController@show'",
    "'/report-profit' => 'ReportController@show'",
    "'/report-inventory' => 'ReportController@show'",
    "'/report-gst' => 'ReportController@show'",
    "'/report-expense' => 'ReportController@show'",
    "'/report-customer-outstanding' => 'ReportController@show'",
    "'/report-supplier-outstanding' => 'ReportController@show'",
    "'/report-cash-flow' => 'ReportController@show'",
    "'/reports/export' => 'ReportController@export'",
    "'/gst-returns' => 'GstReturnController@index'",
    "'/gst-returns/download/gstr1' => 'GstReturnController@downloadGstr1'",
    "'/gst-returns/download/gstr3b' => 'GstReturnController@downloadGstr3b'",
    "'/settings/invoice' => 'SettingsController@invoice'",
    "'/settings/gst' => 'SettingsController@gst'",
    "'/barcodes' => 'BarcodeController@index'",
    "'/barcodes/create' => 'BarcodeController@create'",
    "'/barcodes/print' => 'BarcodeController@print'",
    "'/stock' => 'StockController@index'",
    "'/stock/opening' => 'StockController@openingForm'",
    "'/stock/adjustments/create' => 'StockController@adjustmentForm'",
    "'/stock/transfers/create' => 'StockController@transferForm'",
    "'/stock/batches' => 'StockController@batches'",
    "'/stock/expiry' => 'StockController@expiry'",
    "'/stock/low-stock' => 'StockController@lowStock'",
    "'/stock/valuation' => 'StockController@valuation'",
    "'/stock/movements' => 'StockController@movements'",
    "'/categories' => 'CategoryController@store'",
    "'/brands' => 'BrandController@store'",
    "'/units' => 'UnitController@store'",
    "'/products' => 'ProductController@store'",
    "'/customers' => 'CustomerController@store'",
    "'/suppliers' => 'SupplierController@store'",
    "'/forgot-password' => 'AuthController@forgot'",
    "'/reset-password' => 'AuthController@reset'",
    "'/account/change-password' => 'AuthController@changePassword'",
    "'/settings/email' => 'SettingsController@emailUpdate'",
    "'/settings/email/test' => 'SettingsController@emailTest'",
    "'/settings/shop' => 'SettingsController@shopUpdate'",
    "'/settings/financial-year/change' => 'SettingsController@financialYearChange'",
    "'/settings/invoice' => 'SettingsController@invoiceUpdate'",
    "'/settings/gst' => 'SettingsController@gstUpdate'",
    "'/settings/barcode' => 'SettingsController@barcodeUpdate'",
    "'/barcodes' => 'BarcodeController@store'",
    "'/barcodes/save-row' => 'BarcodeController@saveRow'",
    "'/barcodes/auto-assign-units' => 'BarcodeController@autoAssignUnits'",
    "'/barcodes/print' => 'BarcodeController@print'",
    "'/barcodes/product/{id}/clear' => 'BarcodeController@clearProduct'",
    "'/barcodes/unit/{id}/clear' => 'BarcodeController@clearUnit'",
    "'/stock/opening' => 'StockController@openingStore'",
    "'/stock/adjustments' => 'StockController@adjustmentStore'",
    "'/stock/transfers' => 'StockController@transferStore'",
    "'/stock/batches/{id}/edit' => 'StockController@batchUpdate'",
    "'/settings/tax-rates' => 'SettingsController@taxStore'",
    "'/pos' => 'PosController@form'",
    "'/pos/quick-item' => 'PosController@quickItemStore'",
    "'/pos/product-search' => 'PosController@productSearch'",
    "'/pos/barcode-lookup' => 'PosController@barcodeLookup'",
    "'/pos/{id}/resume' => 'PosController@resume'",
    "'/sales' => 'SaleController@index'",
    "'/sales/{id}/print' => 'SaleController@print'",
    "'/hold-bills' => 'SaleController@holdBills'",
    "'/quotations' => 'QuotationController@index'",
    "'/quotations/{id}/print' => 'QuotationController@print'",
    "'/settings/best-before' => 'SettingsController@bestBefore'",
    "'/settings/printer' => 'SettingsController@printer'",
    "'/settings/payment-methods' => 'SettingsController@paymentMethods'",
    "'/whatsapp/settings' => 'WhatsAppCloudController@settings'",
    "'/whatsapp/logs' => 'WhatsAppCloudController@logs'",
    "'/whatsapp/webhook' => 'WhatsAppCloudController@webhook'",
    "'/pos' => 'PosController@store'",
    "'/sales/{id}/cancel' => 'SaleController@cancel'",
    "'/quotations' => 'QuotationController@store'",
    "'/quotations/{id}/status' => 'QuotationController@setStatus'",
    "'/sales-returns' => 'SalesReturnController@index'",
    "'/sales-returns/create' => 'SalesReturnController@create'",
    "'/sales-returns/items' => 'SalesReturnController@items'",
    "'/sales-returns' => 'SalesReturnController@store'",
    "'/credit-notes' => 'CreditNoteController@index'",
    "'/credit-notes/create' => 'CreditNoteController@create'",
    "'/credit-notes' => 'CreditNoteController@store'",
    "'/credit-notes/{id}/status' => 'CreditNoteController@setStatus'",
    "'/purchases' => 'PurchaseController@index'",
    "'/purchases/create' => 'PurchaseController@create'",
    "'/purchases/product-search' => 'PurchaseController@productSearch'",
    "'/purchases/quick-item' => 'PurchaseController@quickItemStore'",
    "'/purchases/{id}/print' => 'PurchaseController@print'",
    "'/purchases' => 'PurchaseController@store'",
    "'/purchases/{id}/receive' => 'PurchaseController@receive'",
    "'/purchases/{id}/cancel' => 'PurchaseController@cancel'",
    "'/purchase-orders' => 'PurchaseOrderController@index'",
    "'/purchase-orders/create' => 'PurchaseOrderController@create'",
    "'/purchase-orders/{id}/receive' => 'PurchaseOrderController@receiveForm'",
    "'/purchase-orders' => 'PurchaseOrderController@store'",
    "'/purchase-orders/{id}/status' => 'PurchaseOrderController@setStatus'",
    "'/purchase-orders/{id}/receive' => 'PurchaseOrderController@receiveStore'",
    "'/purchase-returns' => 'PurchaseReturnController@index'",
    "'/purchase-returns/create' => 'PurchaseReturnController@create'",
    "'/purchase-returns/items' => 'PurchaseReturnController@items'",
    "'/purchase-returns' => 'PurchaseReturnController@store'",
    "'/supplier-payments' => 'SupplierPaymentController@index'",
    "'/supplier-payments/create' => 'SupplierPaymentController@create'",
    "'/supplier-payments' => 'SupplierPaymentController@store'",
    "'/settings/best-before' => 'SettingsController@bestBeforeUpdate'",
    "'/settings/printer' => 'SettingsController@printerUpdate'",
    "'/settings/payment-methods/{id}/edit' => 'SettingsController@paymentMethodUpdate'",
    "'/employees' => 'EmployeeController@index'",
    "'/employees/create' => 'EmployeeController@create'",
    "'/employees/{id}/edit' => 'EmployeeController@edit'",
    "'/employees/{id}/status' => 'EmployeeController@toggleStatus'",
    "'/attendance' => 'AttendanceController@index'",
    "'/attendance/create' => 'AttendanceController@create'",
    "'/attendance/{id}/edit' => 'AttendanceController@edit'",
    "'/salary' => 'SalaryController@index'",
    "'/salary/create' => 'SalaryController@create'",
    "'/salary/{id}/edit' => 'SalaryController@edit'",
    "'/salary/{id}/pay' => 'SalaryController@markPaid'",
    "'/users' => 'UserController@index'",
    "'/users/create' => 'UserController@create'",
    "'/users/{id}/edit' => 'UserController@edit'",
    "'/users/{id}/status' => 'UserController@toggleStatus'",
    "'/roles' => 'RoleController@index'",
    "'/roles/create' => 'RoleController@create'",
    "'/roles/{id}/edit' => 'RoleController@edit'",
    "'/roles/{id}/permissions' => 'RoleController@permissions'",
    "'/backup' => 'BackupController@index'",
    "'/backup/{id}/download' => 'BackupController@download'",
    "'/backup/upload' => 'BackupController@upload'",
    "'/backup/{id}/restore' => 'BackupController@restore'",
    "'/audit-logs' => 'AuditLogController@index'",
    "'/whatsapp/settings' => 'WhatsAppCloudController@settingsUpdate'",
    "'/whatsapp/send/sale/{id}' => 'WhatsAppCloudController@sendSale'",
    "'/whatsapp/send/purchase/{id}' => 'WhatsAppCloudController@sendPurchase'",
    "'/whatsapp/send/offer/{id}' => 'WhatsAppCloudController@sendOffer'",
    "'/whatsapp/send/test' => 'WhatsAppCloudController@sendTest'",
    "'/whatsapp/webhook' => 'WhatsAppCloudController@webhook'",
    "'/branches' => 'BranchController@index'",
    "'/branches/transfers' => 'BranchController@transfers'",
    "'/branches/transfers/create' => 'BranchController@transferForm'",
    "'/branches/transfers/{id}' => 'BranchController@transferView'",
    "'/branches/transfers/{id}/receive' => 'BranchController@receiveForm'",
    "'/branches/locations' => 'BranchController@locations'",
    "'/branches/{id}' => 'BranchController@show'",
    "'/branches/{id}/stock' => 'BranchController@stock'",
    "'/branches/{id}/accounts' => 'BranchController@accounts'",
    "'/branches/{id}/users' => 'BranchController@users'",
    "'/branches/{id}/support' => 'BranchController@supportForm'",
    "'/branches/support/stop' => 'BranchController@supportStop'",
    "'/branches/transfers' => 'BranchController@transferStore'",
    "'/branches/transfers/{id}/receive' => 'BranchController@receiveStore'",
    "'/branches/transfers/{id}/cancel' => 'BranchController@cancelTransfer'",
    "'/branches/locations' => 'BranchController@locationStore'",
    "'/branches/locations/{id}/edit' => 'BranchController@locationUpdate'",
    "'/branches/{id}/support' => 'BranchController@supportStart'",
];
foreach ($routeChecks as $needle) {
    if (!str_contains($routes, $needle)) {
        $failures[] = "Missing route definition: {$needle}";
    }
}

// Ledger/report queries must use columns that exist in the schema.
$ledgerModel = (string) file_get_contents($root . '/app/Models/Ledger.php');
$accountingModel = (string) file_get_contents($root . '/app/Models/Accounting.php');
foreach (['sr.deleted_at', 'pr.deleted_at', 'cn.credit_note_date', 'cn.credit_note_no', 'cn.total'] as $badColumn) {
    if (str_contains($ledgerModel, $badColumn)) {
        $failures[] = "Ledger model uses a non-existent column: {$badColumn}";
    }
}
if (str_contains($accountingModel, 'sr.deleted_at')) {
    $failures[] = 'Accounting model uses non-existent column sr.deleted_at';
}
foreach (["sr.status = 'completed'", "pr.status = 'completed'", 'cn.note_date', 'cn.note_no', 'cn.amount'] as $goodColumn) {
    if (!str_contains($ledgerModel, $goodColumn)) {
        $failures[] = "Ledger model is missing expected column/filter: {$goodColumn}";
    }
}

$modules = (string) file_get_contents($root . '/config/modules.php');
foreach (['categories', 'brands', 'units', 'products', 'customers', 'suppliers', 'settings/shop', 'settings/email',
    'barcodes', 'stock', 'stock/opening', 'stock/adjustments', 'stock/transfers',
    'stock/batches', 'stock/expiry', 'stock/low-stock', 'stock/valuation',
    'stock/movements', 'settings/barcode', 'settings/best-before', 'pos', 'sales/retail', 'sales/wholesale',
    'sales', 'quotations', 'hold-bills', 'settings/printer', 'settings/payment-methods',
    'sales-returns', 'credit-notes', 'purchases/create', 'purchases',
    'purchase-orders', 'purchase-returns', 'supplier-payments',
    'report-sales', 'report-purchase', 'report-retail', 'report-wholesale', 'report-products',
    'report-profit', 'report-inventory', 'report-gst', 'gst-returns', 'report-expense',
    'report-customer-outstanding', 'report-supplier-outstanding', 'report-cash-flow',
    'employees', 'attendance', 'salary', 'users', 'roles', 'backup', 'audit-logs',
    'whatsapp/settings', 'whatsapp/logs', 'branches', 'branches/transfers', 'branches/locations'] as $route) {
    if (!str_contains($modules, "'route' => '{$route}'")) {
        $failures[] = "Sidebar module route is missing: {$route}";
    }
}

$js = (string) file_get_contents($root . '/public/assets/js/app.js');
foreach (['data-add-row-target', 'dataset.template', 'data-remove-row', '__INDEX__', 'row:added'] as $needle) {
    if (!str_contains($js, $needle)) {
        $failures[] = "Dynamic row JavaScript marker is missing: {$needle}";
    }
}

// Stock transfer packed-unit support.
$transferForm = (string) file_get_contents($root . '/resources/views/stock/transfer_form.php');
foreach (['js-transfer-product', 'js-transfer-unit', 'js-transfer-batch', 'data-transfer-unit',
    'Auto (oldest first)'] as $needle) {
    if (!str_contains($transferForm, $needle)) {
        $failures[] = "Stock transfer product-unit marker is missing: {$needle}";
    }
}
$stockModel = (string) file_get_contents($root . '/app/Models/Stock.php');
foreach (['transferProducts', 'allocateBatches', 'base_quantity', 'stock_transfer_allocations'] as $needle) {
    if (!str_contains($stockModel, $needle)) {
        $failures[] = "Stock transfer model marker is missing: {$needle}";
    }
}
$migration = (string) file_get_contents($root . '/database/migrations/phase8_transfer_units.sql');
foreach (['base_quantity', 'stock_transfer_allocations', 'REGEXP_SUBSTR'] as $needle) {
    if (!str_contains($migration, $needle)) {
        $failures[] = "Stock transfer migration marker is missing: {$needle}";
    }
}

// Stock-safe edit and cancellation for adjustments, transfers and movements.
$stockEditMigration = (string) file_get_contents($root . '/database/migrations/phase8_stock_edit_delete.sql');
foreach (['correction_add', 'correction_deduct', 'reversal_of_id', 'destination_batch_id',
    'out_movement_id', 'in_movement_id', 'delete_reason', 'ix_sta_status'] as $needle) {
    if (!str_contains($stockEditMigration, $needle)) {
        $failures[] = "Stock edit/delete migration marker is missing: {$needle}";
    }
}
$stockSchema = (string) file_get_contents($root . '/database/schema.sql');
foreach (['correction_add', 'reversal_of_id', 'delete_reason', 'explicit_batch',
    'destination_batch_id', 'out_movement_id', 'in_movement_id'] as $needle) {
    if (!str_contains($stockSchema, $needle)) {
        $failures[] = "Stock edit/delete schema marker is missing: {$needle}";
    }
}
$routesFile = (string) file_get_contents($root . '/routes/web.php');
foreach (['stock/adjustments/{id}/edit', 'stock/adjustments/{id}/delete',
    'stock/movements/{id}/edit', 'stock/movements/{id}/delete',
    'stock/transfers/{id}/edit', 'stock/transfers/{id}/delete'] as $needle) {
    if (!str_contains($routesFile, $needle)) {
        $failures[] = "Stock edit/delete route is missing: {$needle}";
    }
}
$stockController = (string) file_get_contents($root . '/app/Controllers/StockController.php');
foreach (['adjustmentUpdate', 'adjustmentDelete', 'movementUpdate', 'movementDelete',
    'transferUpdate', 'transferDelete', 'Stock::updateAdjustment', 'Stock::deleteAdjustment',
    'Stock::updateTransfer', 'Stock::deleteTransfer', 'Stock::updateMovement',
    'Stock::deleteMovement'] as $needle) {
    if (!str_contains($stockController, $needle)) {
        $failures[] = "Stock edit/delete controller marker is missing: {$needle}";
    }
}

// Top menu search.
$topMenu = (string) file_get_contents($root . '/resources/views/partials/sidebar.php');
$css = (string) file_get_contents($root . '/public/assets/css/app.css');
foreach (['id="appTopMenu"', 'class="app-topmenu"', 'topmenu-nav', 'dropdown-item nav-link',
    'id="menuSearch"', 'id="menuSearchEmpty"', 'data-menu-search', 'No menu items found.'] as $needle) {
    if (!str_contains($topMenu, $needle)) {
        $failures[] = "Top menu marker is missing: {$needle}";
    }
}
foreach (['menuSearch', 'applyMenuSearch', 'setMenuGroupOpen', '.app-topmenu .nav-group'] as $needle) {
    if (!str_contains($js, $needle)) {
        $failures[] = "Menu search JavaScript marker is missing: {$needle}";
    }
}
foreach (['.app-topmenu', '.topmenu-nav', '.sidebar-search', '.sidebar-search-empty', 'body.sidebar-collapsed .sidebar-search'] as $needle) {
    if (!str_contains($css, $needle)) {
        $failures[] = "Menu search CSS marker is missing: {$needle}";
    }
}

// Top alert notification must link to the real low-stock screen.
$headerPartial = (string) file_get_contents($root . '/resources/views/partials/header.php');
if (!str_contains($headerPartial, "url('stock/low-stock')")) {
    $failures[] = 'Notification dropdown is missing the stock/low-stock link.';
}
if (str_contains($headerPartial, "url('roadmap/low-stock')")) {
    $failures[] = 'Notification dropdown still points to the missing roadmap/low-stock route.';
}

// Phase 8 shared item picker: autocomplete, scanner, modal and dynamic units.
$itemPickerJs = (string) file_get_contents($root . '/public/assets/js/item-picker.js');
foreach (['bill-product-search', 'Create New Item', 'data-new-item', 'quickItemErrors',
    'quickItemConfig', 'ArrowDown', 'window.ItemPicker', 'data-conversion', 'sale_type',
    'syncPurchaseDetails', 'clearSelection', '.pos-gst', '.pos-mode', 'price_inclusive'] as $needle) {
    if (!str_contains($itemPickerJs, $needle)) {
        $failures[] = "Phase 8 item picker marker is missing: {$needle}";
    }
}
$itemModal = (string) file_get_contents($root . '/resources/views/partials/item_quick_modal.php');
foreach (['quickItemUnits', 'quickItemTiers', 'base_unit_id', 'wholesale_price',
    'allow_negative_stock', 'detailUrlTemplate'] as $needle) {
    if (!str_contains($itemModal, $needle)) {
        $failures[] = "Phase 8 quick item modal marker is missing: {$needle}";
    }
}
$purchaseBillForm = (string) file_get_contents($root . '/resources/views/purchases/form.php');
foreach (['item_quick_modal.php', 'p-new-item', 'p-name', 'purchaseQuickItemStatus',
    'bill-product-search', 'bill-product-suggestions', 'p-product d-none'] as $needle) {
    if (!str_contains($purchaseBillForm, $needle)) {
        $failures[] = "Phase 8 purchase bill form marker is missing: {$needle}";
    }
}
$posFormSource = (string) file_get_contents($root . '/resources/views/pos/form.php');
if (!str_contains($posFormSource, 'item_quick_modal.php')
    || !str_contains($posFormSource, 'bill-product-search')
    || !str_contains($posFormSource, 'posQuickItemStatus')) {
    $failures[] = 'Phase 8 POS bill form is missing the shared item picker.';
}
foreach (['pos-gst', 'pos-mode', 'items[__INDEX__][gst_percent]', 'items[__INDEX__][price_inclusive]',
    'pos-gst-split', "productRate > 0 ? '1' : '0'", 'row:added'] as $needle) {
    if (!str_contains($posFormSource, $needle)) {
        $failures[] = "POS bill form marker is missing: {$needle}";
    }
}
foreach (['posCashCalculator', 'posCashGiven', 'posCalcBill', 'posChangeDue', 'posChangeHint',
    'Remaining Amount', '>Received<', 'Balance (return)', 'data-calc-key="clear"',
    'function updateCashCalculator', 'updateCashCalculator(total)'] as $needle) {
    if (!str_contains($posFormSource, $needle)) {
        $failures[] = "POS cash settlement marker is missing: {$needle}";
    }
}
$appCssSource = (string) file_get_contents($root . '/public/assets/css/app.css');
if (!str_contains($appCssSource, '.pos-calc-pad')) {
    $failures[] = 'POS cash calculator keypad styles are missing.';
}
$productServiceSource = (string) file_get_contents($root . '/app/Services/ProductService.php');
$unitServiceSource = (string) file_get_contents($root . '/app/Services/UnitConversionService.php');
foreach (['quickCreate', 'detail', 'search'] as $method) {
    if (!str_contains($productServiceSource, 'function ' . $method)) {
        $failures[] = "ProductService is missing method: {$method}";
    }
}
foreach (['priceFor', 'allTiers', 'productUnits'] as $method) {
    if (!str_contains($unitServiceSource, 'function ' . $method)) {
        $failures[] = "UnitConversionService is missing method: {$method}";
    }
}

// GST is applied to sale/barcode prices; barcode captions stay clean.
$gstPriceSources = [
    [$productServiceSource, 'incl_gst', 'ProductService returns GST-inclusive prices'],
    [(string) file_get_contents($root . '/app/Models/Sale.php'), 'incl_gst', 'POS search returns GST-inclusive prices'],
    [(string) file_get_contents($root . '/resources/views/pos/form.php'), 'incl. GST', 'POS product options show GST-inclusive price'],
    [(string) file_get_contents($root . '/resources/views/products/index.php'), 'incl. GST', 'Product list shows GST-inclusive price'],
    [(string) file_get_contents($root . '/resources/views/barcodes/index.php'), 'priceGstFactor', 'Barcode list applies GST to displayed price'],
    [(string) file_get_contents($root . '/resources/views/barcodes/print.php'), "label['sale_price']", 'Barcode label prints the GST-applied sale price'],
    [(string) file_get_contents($root . '/app/Controllers/BarcodeController.php'), 'gstFactor', 'Barcode controller includes GST in label price'],
    [$itemPickerJs, 'incl. GST', 'Item picker suggestions show GST-inclusive price'],
];
foreach ($gstPriceSources as [$source, $needle, $message]) {
    if (!str_contains($source, $needle)) {
        $failures[] = $message;
    }
}
foreach (['barcodes/index.php', 'barcodes/print.php'] as $barcodeView) {
    if (str_contains((string) file_get_contents($root . '/resources/views/' . $barcodeView), 'incl. GST')) {
        $failures[] = "Barcode view must not show an incl. GST caption: {$barcodeView}";
    }
}

// Additional units get editable, unique barcodes and gram-based price defaults.
$barcodeIndexView = (string) file_get_contents($root . '/resources/views/barcodes/index.php');
foreach (['barcode-inline-input', 'data-barcode-save="custom"', 'data-barcode-save="auto"',
          'generateMissingUnitBarcodes', 'barcodes/auto-assign-units'] as $needle) {
    if (!str_contains($barcodeIndexView, $needle)) {
        $failures[] = "Barcode management view is missing control: {$needle}";
    }
}
foreach (['managementRows', 'assignMissingUnitBarcodes'] as $method) {
    if (!str_contains((string) file_get_contents($root . '/app/Models/Barcode.php'), 'function ' . $method)) {
        $failures[] = "Barcode model is missing method: {$method}";
    }
}
foreach (['derivePackValues'] as $method) {
    if (!str_contains($unitServiceSource, 'function ' . $method)) {
        $failures[] = "UnitConversionService is missing method: {$method}";
    }
}
foreach (['data-barcode-save', 'generateMissingUnitBarcodes', 'setupProductUnitDefaults'] as $needle) {
    if (!str_contains($js, $needle)) {
        $failures[] = "Barcode/JavaScript wiring is missing: {$needle}";
    }
}
foreach (['conversion_to_base', 'SELECT id, name, symbol, conversion_to_base FROM units'] as $needle) {
    $billSources = (string) file_get_contents($root . '/app/Controllers/PosController.php')
        . (string) file_get_contents($root . '/app/Controllers/PurchaseController.php');
    if (!str_contains($billSources, $needle)) {
        $failures[] = "Bill form unit payload is missing: {$needle}";
    }
}
foreach (['quickGrams', 'recalcQuickUnit'] as $needle) {
    if (!str_contains($itemPickerJs, $needle)) {
        $failures[] = "Quick-create unit defaults are missing: {$needle}";
    }
}

$productForm = (string) file_get_contents($root . '/resources/views/products/form.php');
$customerForm = (string) file_get_contents($root . '/resources/views/customers/form.php');
if (!str_contains($productForm, 'data-template="unitRowTemplate"')) {
    $failures[] = 'Product unit row template is missing.';
}
if (!str_contains($productForm, 'data-conversion-to-base')) {
    $failures[] = 'Product unit options are missing gram-conversion metadata.';
}
if (!str_contains((string) file_get_contents($root . '/resources/views/partials/item_quick_modal.php'), 'data-conversion-to-base')) {
    $failures[] = 'Quick-create unit options are missing gram-conversion metadata.';
}
if (!str_contains($customerForm, 'data-template="priceRowTemplate"')) {
    $failures[] = 'Customer price row template is missing.';
}

$productModel = (string) file_get_contents($root . '/app/Models/Product.php');
foreach (['sales_return_items', 'stock_adjustments', 'stock_transfer_items', 'credit_note_items', 'debit_note_items'] as $table) {
    if (!str_contains($productModel, $table)) {
        $failures[] = "Product usage guard is missing table: {$table}";
    }
}

$customerModel = (string) file_get_contents($root . '/app/Models/Customer.php');
if (!str_contains($customerModel, 'customer_prices')) {
    $failures[] = 'Customer model does not manage negotiated prices.';
}
foreach (['resolveForPos', 'findByPhone', 'findByName', 'function search'] as $needle) {
    if (!str_contains($customerModel, $needle)) {
        $failures[] = "Customer model is missing POS lookup method: {$needle}";
    }
}
$posForm = (string) file_get_contents($root . '/resources/views/pos/form.php');
foreach (['posCustomerName', 'posCustomerPhone', 'posCustomerId', 'blank = Cash Sales', 'customerLookupUrl'] as $needle) {
    if (!str_contains($posForm, $needle)) {
        $failures[] = "POS form is missing customer capture control: {$needle}";
    }
}

$uploadHtaccess = (string) file_get_contents($root . '/public/assets/uploads/.htaccess');
if (!str_contains($uploadHtaccess, 'Require all denied') || str_contains($uploadHtaccess, 'php_flag engine off')) {
    $failures[] = 'Upload directory PHP protection is missing or uses an unsafe php_flag directive.';
}

foreach (['barcode_mode', 'Auto assign', 'Custom barcode', 'barcodeCustomWrap'] as $needle) {
    if (!str_contains($productForm, $needle)) {
        $failures[] = "Product form is missing barcode control: {$needle}";
    }
}
if (!str_contains($js, 'syncBarcodeMode')) {
    $failures[] = 'Barcode mode JavaScript toggle is missing.';
}
foreach (['emptyTable', 'row.cells[0].colSpan > 1'] as $needle) {
    if (!str_contains($js, $needle)) {
        $failures[] = "DataTables empty-state warning fix is missing: {$needle}";
    }
}
foreach (['generateBarcode', 'ean13CheckDigit'] as $needle) {
    if (!str_contains($productModel, $needle)) {
        $failures[] = "Product model is missing barcode generator: {$needle}";
    }
}

$fontAwesomeCss = (string) file_get_contents($root . '/public/assets/vendor/fontawesome/all.min.css');
if (!str_contains($fontAwesomeCss, 'url(webfonts/') || str_contains($fontAwesomeCss, '../webfonts/')) {
    $failures[] = 'Font Awesome webfont paths are incorrect.';
}

if (!str_contains($schema, 'location VARCHAR(120) NOT NULL DEFAULT \'Main Store\'')) {
    $failures[] = 'Stock batches are missing the location column.';
}
if (!str_contains($schema, 'ix_batches_location')) {
    $failures[] = 'Stock batches are missing the location index.';
}

// Phase 8 dynamic item and unit rules.
foreach (['item_type', 'created_source', 'allow_negative_stock'] as $column) {
    if (!str_contains($schema, $column)) {
        $failures[] = "Phase 8 products column is missing: {$column}";
    }
}
foreach (['unit_name', 'conversion_factor', 'sku', 'barcode'] as $column) {
    if (!str_contains($schema, $column)) {
        $failures[] = "Phase 8 purchase item snapshot column is missing: {$column}";
    }
}
if (!str_contains($schema, 'CREATE TABLE IF NOT EXISTS product_wholesale_tiers')) {
    $failures[] = 'Phase 8 wholesale tier table is missing from the schema.';
}
$phase8Migration = (string) file_get_contents($root . '/database/migrations/phase8_dynamic_items.sql');
foreach (['sku_prefix', 'sku_duplicate_action', 'barcode_duplicate_action'] as $setting) {
    if (!str_contains($phase8Migration, $setting)) {
        $failures[] = "Phase 8 migration is missing setting: {$setting}";
    }
}

$stockModel = (string) file_get_contents($root . '/app/Models/Stock.php');
foreach (['addOpening', 'adjust', 'transfer', 'recordMovement', 'syncProductStock', 'updateBatch'] as $needle) {
    if (!str_contains($stockModel, 'function ' . $needle)) {
        $failures[] = "Stock model is missing operation: {$needle}";
    }
}
foreach (["'opening'", "'adjustment_add'", "'adjustment_deduct'", "'transfer_out'", "'transfer_in'"] as $needle) {
    if (!str_contains($stockModel, $needle)) {
        $failures[] = "Stock movement type is missing: {$needle}";
    }
}

$barcodeModel = (string) file_get_contents($root . '/app/Models/Barcode.php');
foreach (['inUse', 'assign', 'clear', 'labelSettings'] as $needle) {
    if (!str_contains($barcodeModel, 'function ' . $needle)) {
        $failures[] = "Barcode model is missing operation: {$needle}";
    }
}
if (!str_contains($barcodeModel, 'company_name') || !str_contains($barcodeModel, 'label_discount_percent')) {
    $failures[] = 'Barcode model is missing company or label-discount data for printed labels.';
}
if (!str_contains($barcodeModel, 'category_discount_percent')) {
    $failures[] = 'Barcode model is missing category-discount fallback data.';
}
foreach (['beginTransaction', 'current_barcode'] as $needle) {
    if (!str_contains($barcodeModel, $needle)) {
        $failures[] = "Barcode model is missing safe assignment marker: {$needle}";
    }
}

$categoryModel = (string) file_get_contents($root . '/app/Models/Category.php');
$categoryControllerSource = (string) file_get_contents($root . '/app/Controllers/CategoryController.php');
$categoryForm = (string) file_get_contents($root . '/resources/views/categories/form.php');
foreach ([$categoryModel, $categoryControllerSource, $categoryForm] as $source) {
    if (!str_contains($source, 'label_discount_percent')) {
        $failures[] = 'Category discount is missing from model/controller/form.';
    }
}
if (!str_contains($categoryModel, 'function activeOptions')) {
    $failures[] = 'Category model is missing active POS discount options.';
}

$barcodeControllerSource = (string) file_get_contents($root . '/app/Controllers/BarcodeController.php');
foreach (['labelItemName', 'labelWeight', 'discount_source', 'offer_price'] as $needle) {
    if (!str_contains($barcodeControllerSource, $needle)) {
        $failures[] = "Barcode controller is missing label content logic: {$needle}";
    }
}
foreach (['1.2, 24', '100000 + $targetId'] as $needle) {
    if (!str_contains($barcodeControllerSource, $needle)) {
        $failures[] = "Barcode controller is missing larger/assign-stable barcode logic: {$needle}";
    }
}
foreach (['requestedCopies', 'copiesForRow', 'totalLabels'] as $needle) {
    if (!str_contains($barcodeControllerSource, $needle)) {
        $failures[] = "Barcode controller is missing per-row label count logic: {$needle}";
    }
}
foreach (['PHP_ROUND_HALF_UP', '$rawSalePrice'] as $needle) {
    if (!str_contains($barcodeControllerSource, $needle)) {
        $failures[] = "Barcode controller is missing nearest-rupee price rounding: {$needle}";
    }
}

$barcodeIndexView = (string) file_get_contents($root . '/resources/views/barcodes/index.php');
foreach (['barcode-copies', 'applyBarcodeCopies', 'copies[<?='] as $needle) {
    if (!str_contains($barcodeIndexView, $needle)) {
        $failures[] = "Barcode list is missing per-row label count input: {$needle}";
    }
}

$barcodeFormView = (string) file_get_contents($root . '/resources/views/barcodes/form.php');
foreach (['barcodeTarget', 'data-current', 'barcodeCurrent'] as $needle) {
    if (!str_contains($barcodeFormView, $needle)) {
        $failures[] = "Barcode assignment form is missing current-status preview: {$needle}";
    }
}

$barcodePrintView = (string) file_get_contents($root . '/resources/views/barcodes/print.php');
foreach (['p3-company', 'Sale Price Rs', 'Discount ', 'Offer Price Rs'] as $needle) {
    if (!str_contains($barcodePrintView, $needle)) {
        $failures[] = "Barcode print view is missing label content: {$needle}";
    }
}
foreach (['number_format((float) $label[\'sale_price\'], 0)', 'number_format((float) $label[\'offer_price\'], 0)'] as $needle) {
    if (!str_contains($barcodePrintView, $needle)) {
        $failures[] = "Barcode print view is missing whole-rupee price formatting: {$needle}";
    }
}
foreach (['@page', 'size: <?=', 'p3-label--thermal', 'margin: 0', 'font-size:7pt', 'font-size:6pt', 'font-size:8pt', 'padding: 0', 'height:7.5mm', 'width:auto', 'padding: 1.2mm 0 0'] as $needle) {
    if (!str_contains($barcodePrintView, $needle)) {
        $failures[] = "Barcode print view is missing 50x25 thermal layout: {$needle}";
    }
}
if (str_contains($barcodePrintView, 'padding: 0.4mm 0.6mm')) {
    $failures[] = 'Barcode thermal layout still applies a four-side inset.';
}
if (!str_contains($barcodePrintView, "\$label['copies']") || !str_contains($barcodePrintView, 'totalLabels')) {
    $failures[] = 'Barcode print view is missing per-row label count rendering.';
}

$productFormView = (string) file_get_contents($root . '/resources/views/products/form.php');
if (!str_contains($productFormView, 'name="best_before"')) {
    $failures[] = 'Product form is missing the editable best-before date.';
}
if (!str_contains($productFormView, 'name="best_before_alert_days"')) {
    $failures[] = 'Product form is missing the customized best-before alert window.';
}
$productIndexView = (string) file_get_contents($root . '/resources/views/products/index.php');
if (!str_contains($productIndexView, 'Best before')) {
    $failures[] = 'Product list is missing the best-before column.';
}
if (!str_contains($barcodeControllerSource, 'labelDate') || !str_contains($barcodeModel, 'p.best_before')) {
    $failures[] = 'Barcode label data is missing the best-before date.';
}
foreach (['p3-best', 'Best before ', 'p3-label--best'] as $needle) {
    if (!str_contains($barcodePrintView, $needle)) {
        $failures[] = "Barcode print view is missing best-before rendering: {$needle}";
    }
}
$migrationBestBefore = (string) file_get_contents($root . '/database/migrations/phase3_best_before.sql');
if (!str_contains($migrationBestBefore, 'ADD COLUMN best_before DATE NULL')) {
    $failures[] = 'Best-before migration is invalid.';
}

$barcodeSettingsView = (string) file_get_contents($root . '/resources/views/settings/barcode.php');
foreach (['barcode_prefix', 'barcode_symbology', 'barcode_label_size', 'barcode_label_copies'] as $needle) {
    if (!str_contains($barcodeSettingsView, $needle)) {
        $failures[] = "Barcode settings view is missing control: {$needle}";
    }
}

foreach (['syncBatchAvailability', 'syncAdjustmentBatches', 'barcode-check', 'applyBarcodeCopies'] as $needle) {
    if (!str_contains($js, $needle)) {
        $failures[] = "Phase 3 JavaScript marker is missing: {$needle}";
    }
}

$seed = (string) file_get_contents($root . '/database/seeders/seed.sql');
foreach (['barcode_prefix', 'adjustment_prefix', 'transfer_prefix'] as $needle) {
    if (!str_contains($seed, $needle)) {
        $failures[] = "Seed data is missing setting: {$needle}";
    }
}
foreach (['sku_prefix', 'sku_duplicate_action', 'barcode_duplicate_action'] as $needle) {
    if (!str_contains($seed, $needle)) {
        $failures[] = "Phase 8 seed data is missing setting: {$needle}";
    }
}
foreach (['invoice_print_format', 'thermal_paper_size', 'invoice_print_copies', 'show_gstin_on_invoice'] as $needle) {
    if (!str_contains($seed, $needle)) {
        $failures[] = "Seed data is missing Phase 4 setting: {$needle}";
    }
}
foreach (['purchase_order_prefix', 'purchase_return_prefix', 'sales_return_prefix', 'credit_note_prefix'] as $needle) {
    if (!str_contains($seed, $needle)) {
        $failures[] = "Seed data is missing Phase 5 setting: {$needle}";
    }
}
$saleModel = (string) file_get_contents($root . '/app/Models/Sale.php');
foreach (['createFromPos', 'calculateTotals', 'deductStock', 'nextNumber', 'cancel',
    'searchProducts', 'findByBarcode', 'productOptions'] as $needle) {
    if (!str_contains($saleModel, 'function ' . $needle)) {
        $failures[] = "Sale model is missing operation: {$needle}";
    }
}
foreach (["'sale_deduct'", "'sale_return_add'", "'cgst_amount'", "'igst_amount'", 'document_sequences',
    "'negative_stock'", 'sale_stock_allocations', '$shortfalls'] as $needle) {
    if (!str_contains($saleModel, $needle)) {
        $failures[] = "Sale model is missing billing marker: {$needle}";
    }
}

$quotationModel = (string) file_get_contents($root . '/app/Models/Quotation.php');
foreach (['create', 'update', 'setStatus', 'find', 'items'] as $needle) {
    if (!str_contains($quotationModel, 'function ' . $needle)) {
        $failures[] = "Quotation model is missing operation: {$needle}";
    }
}
$paymentMethodModel = (string) file_get_contents($root . '/app/Models/PaymentMethod.php');
foreach (['all', 'find', 'codeExists', 'create', 'update', 'usedInSales'] as $needle) {
    if (!str_contains($paymentMethodModel, 'function ' . $needle)) {
        $failures[] = "PaymentMethod model is missing operation: {$needle}";
    }
}

$posForm = (string) file_get_contents($root . '/resources/views/pos/form.php');
foreach (['data-disc=', 'pos-disc', 'pos-product', 'pos-payment-method', 'posHold',
    'posBarcode', 'posBarcodeStatus', 'barcodeLookupUrl', 'scanBarcode',
    'posBestBeforeStatus', 'bestBeforeAlerts', 'showBestBefore'] as $needle) {
    if (!str_contains($posForm, $needle)) {
        $failures[] = "POS form is missing control: {$needle}";
    }
}
$invoicePrintView = (string) file_get_contents($root . '/resources/views/sales/print.php');
foreach (['invoice-items', 'CGST', 'SGST', 'IGST', 'Thank you for your business', 'You Save:',
    'invoice_right_margin_mm', '@page { margin: 0; }', 'padding: 6px <?= $rightMarginCss ?>mm 6px 0'] as $needle) {
    if (!str_contains($invoicePrintView, $needle)) {
        $failures[] = "Invoice print view is missing marker: {$needle}";
    }
}
$quotationPrintView = (string) file_get_contents($root . '/resources/views/quotations/print.php');
if (!str_contains($quotationPrintView, 'QUOTATION') || !str_contains($quotationPrintView, 'q-totals')) {
    $failures[] = 'Quotation print view is incomplete.';
}
$printerSettingsView = (string) file_get_contents($root . '/resources/views/settings/printer.php');
foreach (['invoice_print_format', 'thermal_paper_size', 'invoice_print_copies', 'invoice_show_logo',
    'invoice_right_margin_mm', 'Thermal invoice right margin'] as $needle) {
    if (!str_contains($printerSettingsView, $needle)) {
        $failures[] = "Printer settings view is missing control: {$needle}";
    }
}
$bestBeforeView = (string) file_get_contents($root . '/resources/views/settings/best_before.php');
foreach (['best_before_alert_enabled', 'best_before_alert_days', 'best_before_critical_days',
    'best_before_alert_pos', 'best_before_include_expired', 'best_before_alert_message'] as $needle) {
    if (!str_contains($bestBeforeView, $needle)) {
        $failures[] = "Best Before settings view is missing control: {$needle}";
    }
}
$bestBeforeModel = (string) file_get_contents($root . '/app/Models/BestBefore.php');
foreach (['function settings', 'function watch', 'function byProduct', 'function summary'] as $needle) {
    if (!str_contains($bestBeforeModel, $needle)) {
        $failures[] = "BestBefore model is missing operation: {$needle}";
    }
}
$dashboardModel = (string) file_get_contents($root . '/app/Models/Dashboard.php');
if (!str_contains($dashboardModel, 'function negativeStock')) {
    $failures[] = 'Dashboard model is missing negative-stock detection.';
}
$dashboardView = (string) file_get_contents($root . '/resources/views/dashboard/index.php');
foreach (['homeAlertModal', 'Negative Stock Items', 'Stock and Best Before alerts'] as $needle) {
    if (!str_contains($dashboardView, $needle)) {
        $failures[] = "Dashboard view is missing home-screen alert marker: {$needle}";
    }
}
$posForm = (string) file_get_contents($root . '/resources/views/pos/form.php');
foreach (['posStockStatus', 'negative stock will be recorded', 'availableForRow'] as $needle) {
    if (!str_contains($posForm, $needle)) {
        $failures[] = "POS form is missing negative-stock warning marker: {$needle}";
    }
}
foreach (['posCategoryDiscountCategory', 'posCategoryDiscountPercent', 'posApplyCategoryDiscount',
    'posResetCategoryDiscount', 'applyCategoryDiscount', 'data-category-id'] as $needle) {
    if (!str_contains($posForm, $needle)) {
        $failures[] = "POS form is missing category-wise discount marker: {$needle}";
    }
}
$posControllerSource = (string) file_get_contents($root . '/app/Controllers/PosController.php');
if (!str_contains($posControllerSource, 'categoryOptions')) {
    $failures[] = 'POS controller is not passing category discount options.';
}
foreach (['item_discount_percent', 'category_discount_percent', 'category_name'] as $needle) {
    if (!str_contains($saleModel, $needle)) {
        $failures[] = "Sale model is missing category-wise discount marker: {$needle}";
    }
}
foreach (['data-pos-payment-auto', 'applyAutoPayment', 'paymentAutofill',
    'Cash, UPI and Card only'] as $needle) {
    if (!str_contains($posForm, $needle)) {
        $failures[] = "POS form is missing payment method marker: {$needle}";
    }
}
if (str_contains($posForm, '[reference_no]')) {
    $failures[] = 'POS form still asks for a payment reference number.';
}
foreach (['POS_PAYMENT_METHODS', "'cash', 'upi', 'card'", 'select Cash, UPI or Card',
    "'reference_no' => ''"] as $needle) {
    if (!str_contains($posControllerSource, $needle)) {
        $failures[] = "POS controller is missing payment restriction marker: {$needle}";
    }
}
if (str_contains($posControllerSource, 'requires_reference')) {
    $failures[] = 'POS controller still requires a payment reference.';
}

$paymentMethodsView = (string) file_get_contents($root . '/resources/views/settings/payment_methods.php');
if (!str_contains($paymentMethodsView, 'requires_reference') || !str_contains($paymentMethodsView, 'data-edit-method')) {
    $failures[] = 'Payment methods settings view is incomplete.';
}
$migrationPhase4 = (string) file_get_contents($root . '/database/migrations/phase4.sql');
foreach (['ADD COLUMN batch_id', 'ADD COLUMN sale_id', 'invoice_print_format', 'show_gstin_on_invoice'] as $needle) {
    if (!str_contains($migrationPhase4, $needle)) {
        $failures[] = "Phase 4 migration is missing marker: {$needle}";
    }
}
$migrationBestBeforeAlerts = (string) file_get_contents($root . '/database/migrations/phase4_best_before_alerts.sql');
foreach (['best_before_alert_days', 'best_before_alert_message', 'best_before_critical_days'] as $needle) {
    if (!str_contains($migrationBestBeforeAlerts, $needle)) {
        $failures[] = "Best Before alerts migration is missing marker: {$needle}";
    }
}
$migrationNegativeStock = (string) file_get_contents($root . '/database/migrations/phase4_negative_stock.sql');
foreach (["'negative'", 'sale_stock_allocations', 'fk_ssa_batch'] as $needle) {
    if (!str_contains($migrationNegativeStock, $needle)) {
        $failures[] = "Negative-stock migration is missing marker: {$needle}";
    }
}

$migrationPhase5 = (string) file_get_contents($root . '/database/migrations/phase5.sql');
foreach (['CREATE TABLE IF NOT EXISTS purchase_orders', 'CREATE TABLE IF NOT EXISTS purchase_order_items',
    'purchase_order_prefix', 'credit_note_prefix'] as $needle) {
    if (!str_contains($migrationPhase5, $needle)) {
        $failures[] = "Phase 5 migration is missing marker: {$needle}";
    }
}

$migrationNonGst = (string) file_get_contents($root . '/database/migrations/phase6_non_gst.sql');
foreach (['purchases', 'gst_mode', 'information_schema.COLUMNS', "ENUM(''intra'',''inter'',''none'')"] as $needle) {
    if (!str_contains($migrationNonGst, $needle)) {
        $failures[] = "Non-GST migration is missing marker: {$needle}";
    }
}
if (!str_contains($schema, "gst_mode ENUM('intra','inter','none') NOT NULL DEFAULT 'intra'")) {
    $failures[] = 'Schema is missing purchases.gst_mode';
}
foreach ([
    'app/Controllers/PosController.php' => "'gst_applicable'",
    'app/Controllers/PurchaseController.php' => "'gst_applicable'",
    'app/Models/Sale.php' => "'gst_applicable'",
    'app/Models/Purchase.php' => "'gst_mode'",
    'resources/views/pos/form.php' => 'name="gst_applicable"',
    'resources/views/purchases/form.php' => 'name="gst_applicable"',
    'resources/views/sales/print.php' => 'Non-GST Bill',
    'resources/views/purchases/print.php' => 'Non-GST Bill',
] as $file => $needle) {
    $source = (string) file_get_contents($root . '/' . $file);
    if (!str_contains($source, $needle)) {
        $failures[] = "Non-GST support is missing marker in {$file}: {$needle}";
    }
}

if (!str_contains($routes, "'/purchases/quick-item' => 'PurchaseController@quickItemStore'")) {
    $failures[] = 'Quick item route is missing from routes/web.php';
}
foreach ([
    'app/Controllers/PurchaseController.php' => 'function quickItemStore',
    'resources/views/purchases/form.php' => 'id="purchaseQuickItemModal"',
    'resources/views/purchases/form.php' => 'data-new-item',
    'public/assets/css/app.css' => '.bill-product-field',
] as $file => $needle) {
    $source = (string) file_get_contents($root . '/' . $file);
    if (!str_contains($source, $needle)) {
        $failures[] = "Quick item support is missing marker in {$file}: {$needle}";
    }
}

if (!str_contains($routes, "'/sales/{id}/delete' => 'SaleController@delete'")) {
    $failures[] = 'Sale delete route is missing from routes/web.php';
}
if (!str_contains($routes, "'/purchases/{id}/delete' => 'PurchaseController@delete'")) {
    $failures[] = 'Purchase delete route is missing from routes/web.php';
}
$migrationSoftDelete = (string) file_get_contents($root . '/database/migrations/phase7_bill_soft_delete.sql');
foreach (['purchases', 'sales', 'deleted_at', 'deleted_by', 'delete_reason', 'ix_sales_deleted_at'] as $needle) {
    if (!str_contains($migrationSoftDelete, $needle)) {
        $failures[] = "Bill soft-delete migration is missing marker: {$needle}";
    }
}
foreach (['deleted_at DATETIME NULL DEFAULT NULL', 'ix_sales_deleted_at (deleted_at)'] as $needle) {
    if (!str_contains($schema, $needle)) {
        $failures[] = "Schema is missing sales soft-delete marker: {$needle}";
    }
}
foreach ([
    'app/Controllers/SaleController.php' => 'function delete',
    'app/Controllers/PurchaseController.php' => 'function delete',
    'app/Models/Sale.php' => 'function softDelete',
    'app/Models/Purchase.php' => 'function softDelete',
    'app/Models/Dashboard.php' => 'deleted_at IS NULL',
    'resources/views/sales/show.php' => 'Delete sale bill',
    'resources/views/purchases/show.php' => 'Delete purchase bill',
    'resources/views/sales/index.php' => 'Deleted from sales list',
    'resources/views/purchases/index.php' => 'Deleted from purchase list',
] as $file => $needle) {
    $source = (string) file_get_contents($root . '/' . $file);
    if (!str_contains($source, $needle)) {
        $failures[] = "Bill soft delete is missing marker in {$file}: {$needle}";
    }
}
foreach ([
    ['app/Models/Purchase.php', 'function permanentDelete'],
    ['app/Controllers/PurchaseController.php', 'Purchase::permanentDelete'],
    ['resources/views/purchases/show.php', 'PERMANENTLY delete purchase bill'],
    ['resources/views/purchases/index.php', 'PERMANENTLY delete purchase bill'],
] as $markerCheck) {
    [$file, $needle] = $markerCheck;
    $source = (string) file_get_contents($root . '/' . $file);
    if (!str_contains($source, $needle)) {
        $failures[] = "Permanent purchase deletion is missing marker in {$file}: {$needle}";
    }
}
foreach ([
    ['app/Controllers/BranchController.php', 'function canReceiveTransfer'],
    ['app/Models/Branch.php', 'lf.type AS from_type'],
    ['resources/views/branches/transfer_form.php', 'Return Stock to Head Office'],
    ['resources/views/branches/transfers.php', 'Branch &rarr; Hub'],
    ['resources/views/branches/transfer_view.php', 'Branch return to head office'],
] as $markerCheck) {
    [$file, $needle] = $markerCheck;
    $source = (string) file_get_contents($root . '/' . $file);
    if (!str_contains($source, $needle)) {
        $failures[] = "Branch-to-hub transfer is missing marker in {$file}: {$needle}";
    }
}

// Phase 7 report screens, charts and exports.
$reportModel = (string) file_get_contents($root . '/app/Models/Report.php');
foreach (['function sales', 'function purchases', 'function retailSales', 'function wholesaleSales',
    'function products', 'function profit', 'function inventory', 'function gst',
    'function expenses', 'function customerOutstanding', 'function supplierOutstanding',
    'function cashFlow', 'function df', 's.deleted_at IS NULL', 'p.deleted_at IS NULL',
    "'rows' => \$rows", "'totals' => \$totals", "'chart' =>"] as $needle) {
    if (!str_contains($reportModel, $needle)) {
        $failures[] = "Report model is missing marker: {$needle}";
    }
}
$reportController = (string) file_get_contents($root . '/app/Controllers/ReportController.php');
foreach (['function show', 'function export', 'reports.view', 'reports.export',
    'Report::$method', 'ReportExportService::download'] as $needle) {
    if (!str_contains($reportController, $needle)) {
        $failures[] = "Report controller is missing marker: {$needle}";
    }
}
$reportView = (string) file_get_contents($root . '/resources/views/reports/show.php');
foreach (['reports/export', 'reportChart', 'No records found.', 'datatable'] as $needle) {
    if (!str_contains($reportView, $needle)) {
        $failures[] = "Report view is missing marker: {$needle}";
    }
}
$gstReturnService = (string) file_get_contents($root . '/app/Services/GstReturnService.php');
foreach (['function build', 'function gstr1', 'function gstr3b', "'b2b'", "'b2cl'", "'b2cs'",
    "'hsn'", "'doc_issue'", "'sup_details'", "'itc_elg'", "'tx_pmt'", 'B2CL_THRESHOLD'] as $needle) {
    if (!str_contains($gstReturnService, $needle)) {
        $failures[] = "GST return service is missing marker: {$needle}";
    }
}
$gstReturnController = (string) file_get_contents($root . '/app/Controllers/GstReturnController.php');
foreach (['function index', 'function downloadGstr1', 'function downloadGstr3b',
    'reports.view', 'reports.export', 'Content-Disposition'] as $needle) {
    if (!str_contains($gstReturnController, $needle)) {
        $failures[] = "GST return controller is missing marker: {$needle}";
    }
}
$gstReturnView = (string) file_get_contents($root . '/resources/views/gst_returns/index.php');
foreach (['GSTR-1', 'GSTR-3B', 'gst-returns/download/gstr1', 'gst-returns/download/gstr3b',
    'JSON preview', 'Set GSTIN / state'] as $needle) {
    if (!str_contains($gstReturnView, $needle)) {
        $failures[] = "GST return view is missing marker: {$needle}";
    }
}
$reportExporter = (string) file_get_contents($root . '/app/Services/ReportExportService.php');
foreach (['PhpOffice\\PhpSpreadsheet\\Spreadsheet', 'Dompdf\\Dompdf', 'function headers', 'function value'] as $needle) {
    if (!str_contains($reportExporter, $needle)) {
        $failures[] = "Report exporter is missing marker: {$needle}";
    }
}

$purchaseModel = (string) file_get_contents($root . '/app/Models/Purchase.php');
foreach (['function create', 'function receive', 'function cancel', 'function addPayment',
    'stock_batches', 'purchase_return_deduct', 'beginTransaction'] as $needle) {
    if (!str_contains($purchaseModel, $needle)) {
        $failures[] = "Purchase model is missing marker: {$needle}";
    }
}
foreach (['SalesReturn.php' => 'sale_return_add', 'PurchaseReturn.php' => 'purchase_return_deduct',
    'CreditNote.php' => 'customers SET balance', 'PurchaseOrder.php' => 'function receive'] as $file => $needle) {
    $source = (string) file_get_contents($root . '/app/Models/' . $file);
    if (!str_contains($source, $needle)) {
        $failures[] = "{$file} is missing marker: {$needle}";
    }
}

foreach ([
    'resources/views/purchases/show.php' => '$canPay',
    'resources/views/purchases/form.php' => 'items[<?=',
    'resources/views/purchase_returns/form.php' => 'purchase-returns/items',
    'resources/views/sales_returns/form.php' => 'sales-returns/items',
    'resources/views/credit_notes/form.php' => 'creditNoteItems',
    'resources/views/supplier_payments/form.php' => 'paymentBalance',
    'resources/views/purchase_orders/receive.php' => 'batch_no_<?=',
] as $file => $needle) {
    $source = (string) file_get_contents($root . '/' . $file);
    if (!str_contains($source, $needle)) {
        $failures[] = "Phase 5 view is missing marker: {$file}";
    }
}

// Phase 8 staff, access control and system tools.
foreach ([
    'app/Models/Employee.php' => ['function nextCode', 'function userExists', 'function setStatus'],
    'app/Models/Attendance.php' => ['function exists', 'function create', 'function update'],
    'app/Models/Salary.php' => ['function net', 'function markPaid', 'net_salary'],
    'app/Models/Role.php' => ['function permissionIds', 'function replacePermissions', 'Administrator access cannot be changed'],
    'app/Models/Permission.php' => ['function grouped'],
    'app/Models/Backup.php' => ['function record', 'function pruneCandidates', 'function markRestored'],
    'app/Models/User.php' => ['function usernameExists', 'function emailExists', 'password_hash'],
    'app/Models/AuditLog.php' => ['function search', 'function distinct', 'user_agent'],
    'app/Services/BackupService.php' => ['function isStoredPath', 'function importUpload', 'MAX_UPLOAD_BYTES', 'function verify', 'function restore', 'function autoBackupIfDue'],
    'app/Controllers/EmployeeController.php' => ["'employees.view'", "'employees.create'", "'employees.edit'"],
    'app/Controllers/AttendanceController.php' => ["'attendance.view'", "'attendance.create'"],
    'app/Controllers/SalaryController.php' => ["'salary.view'", "'salary.create'"],
    'app/Controllers/UserController.php' => ["'users.view'", "'users.create'", "'users.edit'", 'Password must be at least 6 characters.'],
    'app/Controllers/RoleController.php' => ["'roles.view'", "'roles.edit'", 'Role permissions updated'],
    'app/Controllers/BackupController.php' => ["'backup.create'", "'backup.download'", "'backup.restore'", "'backup_file'", "'confirm'"],
    'app/Controllers/AuditLogController.php' => ["'audit.view'", 'AuditLog::search'],
] as $file => $needles) {
    $source = (string) file_get_contents($root . '/' . $file);
    foreach ($needles as $needle) {
        if (!str_contains($source, $needle)) {
            $failures[] = "Phase 8 marker is missing in {$file}: {$needle}";
        }
    }
}
foreach ([
    'resources/views/employees/index.php' => 'deactivated, never hard-deleted',
    'resources/views/attendance/index.php' => 'overtime_hours',
    'resources/views/salaries/index.php' => 'net_salary',
    'resources/views/users/index.php' => 'secure hashes',
    'resources/views/roles/permissions.php' => 'permissions[]',
    'resources/views/backups/index.php' => 'expected_checksum',
    'resources/views/audit_logs/index.php' => 'user_agent',
] as $file => $needle) {
    $source = (string) file_get_contents($root . '/' . $file);
    if (!str_contains($source, $needle)) {
        $failures[] = "Phase 8 view is missing marker: {$file}";
    }
}
foreach (['employees.view', 'employees.create', 'employees.edit', 'attendance.view', 'attendance.create',
    'salary.view', 'salary.create', 'users.view', 'users.create', 'users.edit', 'roles.view', 'roles.edit',
    'backup.create', 'backup.restore', 'backup.download', 'audit.view', 'auto_backup', 'backup_retention_days'] as $needle) {
    if (!str_contains($seed, $needle)) {
        $failures[] = "Phase 8 seed data is missing permission or setting: {$needle}";
    }
}

// Packing and wastage workflow.
foreach ([
    "'/stock/packing' => 'StockController@packing'",
    "'/stock/packing/create' => 'StockController@packingForm'",
    "'/stock/packing/{id}/edit' => 'StockController@packingEdit'",
    "'/stock/packing/{id}' => 'StockController@packingView'",
    "'/stock/wastage' => 'StockController@wastages'",
    "'/stock/wastage/create' => 'StockController@wastageForm'",
    "'/stock/wastage/{id}/edit' => 'StockController@wastageEdit'",
] as $needle) {
    if (!str_contains($routes, $needle)) {
        $failures[] = "Missing packing/wastage route: {$needle}";
    }
}
foreach (['stock/packing', 'stock/wastage'] as $route) {
    if (!str_contains($modules, "'route' => '{$route}'")) {
        $failures[] = "Packing/wastage sidebar route is missing: {$route}";
    }
}
foreach (['packingProducts', 'packingBatches', 'wastageBatches', 'adjustmentConversion',
    'bulkOnly', 'pack_unit_id', 'wastage_deduct', 'PACKED_LOCATION',
    'packedPackageCounts', 'withPackedPackageCounts'] as $needle) {
    if (!str_contains($stockModel, $needle)) {
        $failures[] = "Stock model is missing packing/wastage marker: {$needle}";
    }
}
foreach (['pack_unit_id = ?', 'pack_unit_id IS NULL'] as $needle) {
    if (!str_contains($saleModel, $needle)) {
        $failures[] = "Sale model is missing packed-first marker: {$needle}";
    }
}
foreach ([
    'resources/views/stock/packing.php' => 'Stock Packing',
    'resources/views/stock/packing_form.php' => 'js-packing-product',
    'resources/views/stock/summary.php' => 'Packs available',
    'resources/views/stock/wastages.php' => 'Stock Wastage',
    'resources/views/stock/wastage_form.php' => 'js-wastage',
    'resources/views/stock/_tabs.php' => "url('stock/packing')",
] as $file => $needle) {
    $source = (string) file_get_contents($root . '/' . $file);
    if (!str_contains($source, $needle)) {
        $failures[] = "Packing/wastage view is missing marker in {$file}: {$needle}";
    }
}
foreach (['data-packed-counts', 'packs ready', 'packedForRow'] as $needle) {
    if (!str_contains($posForm, $needle)) {
        $failures[] = "POS screen is missing packed-count marker: {$needle}";
    }
}
foreach (['data-packed-counts', 'available_packs'] as $needle) {
    if (!str_contains($itemPickerJs, $needle)) {
        $failures[] = "Shared item picker is missing packed-count marker: {$needle}";
    }
}
foreach (['pack_unit_id INT UNSIGNED NULL', "transfer_type ENUM('transfer','packing')",
    "adjustment_type ENUM('add','deduct','wastage')",
    'base_quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000'] as $needle) {
    if (!str_contains($schema, $needle)) {
        $failures[] = "Schema is missing packing/wastage marker: {$needle}";
    }
}
$migrationPacking = (string) file_get_contents($root . '/database/migrations/phase9_packing_wastage.sql');
foreach (['pack_unit_id', 'transfer_type', 'adjustment_type', 'wastage_prefix',
    'packing_prefix', 'base_quantity'] as $needle) {
    if (!str_contains($migrationPacking, $needle)) {
        $failures[] = "Packing/wastage migration is missing marker: {$needle}";
    }
}
foreach (['wastage_prefix', 'packing_prefix'] as $needle) {
    if (!str_contains($seed, $needle)) {
        $failures[] = "Seed data is missing packing/wastage setting: {$needle}";
    }
}

// Editable supplier bill number on purchases.
$supplierBillNoMigration = (string) file_get_contents($root . '/database/migrations/phase9_supplier_bill_number.sql');
foreach (['supplier_bill_no', 'VARCHAR(100) NULL', 'AFTER purchase_no'] as $needle) {
    if (!str_contains($supplierBillNoMigration, $needle)) {
        $failures[] = "Supplier bill number migration is missing marker: {$needle}";
    }
}
if (!str_contains($schema, 'supplier_bill_no VARCHAR(100) NULL')) {
    $failures[] = 'Schema is missing supplier_bill_no column.';
}
foreach ([
    'app/Controllers/PurchaseController.php' => ['supplier_bill_no', 'Supplier bill number must be 100 characters or fewer.', "values['supplier_bill_no'] = substr((string) (\$supplier['bill_no'] ?? '')"],
    'app/Models/Purchase.php' => ['supplier_bill_no', 'UPDATE purchases SET supplier_bill_no=?'],
    'app/Services/PurchaseImportService.php' => ["'bill_no' => ''", "(?:bill|invoice)\\s*(?:no\\.?|number|#)"],
    'resources/views/purchases/form.php' => ['name="supplier_bill_no"', 'Supplier bill no.'],
    'resources/views/purchases/show.php' => ['Supplier bill no.'],
    'resources/views/purchases/print.php' => ['Supplier Bill No.:'],
    'resources/views/purchases/index.php' => ['Supplier bill no.'],
    'resources/views/purchases/import_preview.php' => ['name="supplier_bill_no"'],
] as $file => $needles) {
    $contents = (string) file_get_contents($root . '/' . $file);
    foreach ($needles as $needle) {
        if (!str_contains($contents, $needle)) {
            $failures[] = "Supplier bill number marker missing in {$file}: {$needle}";
        }
    }
}

// Reward points, customer claims and pay-later sales.
$rewardMigration = (string) file_get_contents($root . '/database/migrations/phase9_reward_points.sql');
foreach (['reward_points_earned', 'reward_claims', 'reward_points_ledger',
    'reward_points_enabled', 'reward_points_rate', 'reward_point_value',
    'reward_points_expiry_days', 'reward_claim_prefix',
    "'rewards.view'", "'rewards.claim'", "'rewards.approve'"] as $needle) {
    if (!str_contains($rewardMigration, $needle)) {
        $failures[] = "Reward migration is missing marker: {$needle}";
    }
}
foreach (['reward_points_earned', 'reward_claims', 'reward_points_ledger',
    'reward_points_enabled', 'rewards.approve'] as $needle) {
    if (!str_contains($schema, $needle) && !str_contains($seed, $needle)) {
        $failures[] = "Fresh schema/seed data is missing reward marker: {$needle}";
    }
}
foreach ([
    'app/Models/Reward.php' => ['function settings', 'function pointsForAmount', 'function eligiblePoints',
        'function availablePoints', 'function availableForClaim', 'function recordSaleEarning',
        'function reverseSaleEarning', 'function createClaim', 'function approveClaim', 'function rejectClaim'],
    'app/Controllers/RewardClaimController.php' => ['rewards.view', 'rewards.claim', 'rewards.approve',
        'AuditLog::log', 'function approve', 'function reject'],
    'app/Controllers/SettingsController.php' => ['Reward::settings', 'Reward::syncAllCustomers',
        'settings/rewards', 'function rewardsUpdate'],
    'app/Models/Sale.php' => ['Reward::pointsForAmount', 'Reward::recordSaleEarning',
        'Reward::reverseSaleEarning', 'creditAlertCount', 'payment_status'],
    'app/Controllers/SaleController.php' => ['paymentFilter', 'payment_status'],
    'app/Controllers/PosController.php' => ["'pay_later'", 'canPayLater', 'sales.credit', 'pay_later'],
    'app/Core/Controller.php' => ['creditAlertCount'],
    'resources/views/pos/form.php' => ['posPayLater', 'posPayLaterNotice', 'data-pos-payment-section'],
    'resources/views/settings/rewards.php' => ['reward_points_rate', 'reward_point_value',
        'reward_points_expiry_days', 'reward_claim_prefix'],
    'resources/views/settings/_tabs.php' => ['reward-settings', 'settings/rewards'],
    'resources/views/reward_claims/index.php' => ['Reward Claims', 'pendingCount', 'approve', 'reject'],
    'resources/views/reward_claims/form.php' => ['claimCustomer', 'claimPoints', 'Submit Claim'],
    'resources/views/sales/show.php' => ['Reward points earned'],
    'resources/views/sales/print.php' => ['Reward points earned'],
    'resources/views/sales/index.php' => ['payment_status', 'payment_status_badge', 'table-warning'],
    'resources/views/partials/header.php' => ['creditSaleCount', 'bg-warning text-dark', 'payment_status=credit'],
    'config/modules.php' => ['reward-settings', 'reward-claims'],
] as $file => $needles) {
    $contents = (string) file_get_contents($root . '/' . $file);
    foreach ($needles as $needle) {
        if (!str_contains($contents, $needle)) {
            $failures[] = "Reward/pay-later marker missing in {$file}: {$needle}";
        }
    }
}
foreach ([
    "'/reward-claims' => 'RewardClaimController@index'",
    "'/reward-claims/create' => 'RewardClaimController@create'",
    "'/reward-claims' => 'RewardClaimController@store'",
    "'/reward-claims/{id}/approve' => 'RewardClaimController@approve'",
    "'/reward-claims/{id}/reject' => 'RewardClaimController@reject'",
    "'/settings/rewards' => 'SettingsController@rewards'",
    "'/settings/rewards' => 'SettingsController@rewardsUpdate'",
] as $needle) {
    if (!str_contains($routes, $needle)) {
        $failures[] = "Missing reward route: {$needle}";
    }
}
foreach ([
    'app/Models/Sale.php' => ['function summary', 'function listSelect', 'function appendListFilters', 'payment_type'],
    'app/Models/Reward.php' => ['function redeemedValue'],
    'app/Controllers/SaleController.php' => ['function renderSalesList', 'function salesFilters', 'function validDate'],
    'resources/views/sales/index.php' => ['Sale Invoices', 'sales-stat-card', 'sales-history-table',
        'exportSalesCsv', 'Total Loyalty Points Rewarded', 'Total Discount Redeemed'],
    'public/assets/css/app.css' => ['.sales-stat-card', '.sales-history-table', '.sales-row-actions'],
] as $file => $needles) {
    $contents = (string) file_get_contents($root . '/' . $file);
    foreach ($needles as $needle) {
        if (!str_contains($contents, $needle)) {
            $failures[] = "Sales history marker missing in {$file}: {$needle}";
        }
    }
}
foreach ([
    'app/Models/Dashboard.php' => ['si.taxable_value - si.cost_price * si.base_quantity', 'e.status="posted"'],
    'app/Models/Report.php' => ['SUM(si.cost_price * si.base_quantity)', 'ret.return_revenue'],
    'app/Models/Accounting.php' => ['SUM(s.taxable_amount)', 'si.cost_price*si.base_quantity', 'returnCogs'],
    'tests/profit_calculation_test.php' => ['Dashboard gross profit uses base quantity', 'P&L net profit deducts posted expenses'],
    'README.md' => ['### 3.12 Profit calculation fix'],
] as $file => $needles) {
    $contents = (string) file_get_contents($root . '/' . $file);
    foreach ($needles as $needle) {
        if (!str_contains($contents, $needle)) {
            $failures[] = "Profit marker missing in {$file}: {$needle}";
        }
    }
}
foreach ([
    'app/Helpers/helpers.php' => ['function bill_round_off', 'function payment_status_badge'],
    'app/Models/Sale.php' => ['bill_round_off($beforeRound)'],
    'app/Models/Purchase.php' => ['bill_round_off($beforeRound)'],
    'resources/views/pos/form.php' => ['function roundBill', 'paise >= 50'],
    'resources/views/purchases/form.php' => ['function roundBill', 'paise >= 50', 'purchaseRoundOff'],
] as $file => $needles) {
    $contents = (string) file_get_contents($root . '/' . $file);
    foreach ($needles as $needle) {
        if (!str_contains($contents, $needle)) {
            $failures[] = "Round-off marker missing in {$file}: {$needle}";
        }
    }
}

// Official Meta WhatsApp Cloud API integration.
$cloudMigration = (string) file_get_contents($root . '/database/migrations/phase10_whatsapp_cloud.sql');
foreach (['whatsapp_opt_in', 'whatsapp_app_secret', 'CREATE TABLE IF NOT EXISTS whatsapp_messages',
    'whatsapp_auto_send_sale', "'whatsapp.configure'"] as $needle) {
    if (!str_contains($cloudMigration, $needle)) {
        $failures[] = "Cloud migration is missing marker: {$needle}";
    }
}
foreach (['whatsapp_opt_in TINYINT(1) NOT NULL DEFAULT 1', 'CREATE TABLE IF NOT EXISTS whatsapp_messages'] as $needle) {
    if (!str_contains($schema, $needle)) {
        $failures[] = "Fresh schema is missing Cloud marker: {$needle}";
    }
}
foreach (['whatsapp_access_token', 'whatsapp_app_secret', "'whatsapp.view'", "'whatsapp.configure'"] as $needle) {
    if (!str_contains($seed, $needle)) {
        $failures[] = "Seed data is missing Cloud marker: {$needle}";
    }
}
foreach ([
    'app/Helpers/helpers.php' => ['function whatsapp_cloud_graph_url', 'function whatsapp_cloud_mask_token', 'function &settings_cache'],
    'app/Services/WhatsAppCloudService.php' => ['TOKEN_PREFIX', 'function encryptToken', 'function decryptToken',
        'function webhookSignatureValid', 'function handleWebhook', 'function sendSaleBill',
        'function sendPurchaseBill', 'function sendProductOffer'],
    'app/Models/WhatsAppMessage.php' => ['function create', 'function markStatus',
        'function updateStatusByMessageId', 'function all'],
    'app/Controllers/WhatsAppCloudController.php' => ['function settingsUpdate', 'function sendOffer',
        'function webhook', 'whatsapp.configure', 'whatsapp.send'],
    'resources/views/whatsapp/settings.php' => ['whatsapp_access_token', 'whatsapp_app_secret',
        'X-Hub-Signature-256', 'Approved templates'],
    'resources/views/whatsapp/logs.php' => ['Delivery Logs', 'Meta message ID'],
    'resources/views/whatsapp/_cloud_send.php' => ['whatsapp/send/', 'csrf_field'],
    'resources/views/settings/_tabs.php' => ["url('whatsapp/settings')", 'WhatsApp Cloud API'],
    'app/Controllers/PosController.php' => ['sendSaleBill', 'whatsapp_auto_failed'],
    'app/Controllers/PurchaseController.php' => ['sendPurchaseBillSafely', 'whatsapp_auto_failed'],
    'app/Controllers/SaleController.php' => ['canWhatsappSend'],
    'app/Controllers/ProductController.php' => ['canWhatsappSend'],
    'app/Controllers/CustomerController.php' => ["'whatsapp_opt_in'"],
    'app/Controllers/SupplierController.php' => ["'whatsapp_opt_in'"],
    'app/Models/Customer.php' => ['whatsapp_opt_in'],
    'app/Models/Supplier.php' => ['whatsapp_opt_in'],
    'resources/views/customers/form.php' => ['name="whatsapp_opt_in"'],
    'resources/views/suppliers/form.php' => ['name="whatsapp_opt_in"'],
    'resources/views/products/index.php' => ['whatsappOfferModal', 'send/offer'],
    'tests/whatsapp_cloud_test.php' => ['Cloud migration is idempotent', 'Webhook status updates the delivery log'],
    'README.md' => ['### 3.14 WhatsApp Cloud API'],
] as $file => $needles) {
    $contents = (string) file_get_contents($root . '/' . $file);
    foreach ($needles as $needle) {
        if (!str_contains($contents, $needle)) {
            $failures[] = "Cloud API marker missing in {$file}: {$needle}";
        }
    }
}

// The manual WhatsApp Web fallback was removed; Cloud API is the only sender.
foreach ([
    'app/Controllers/WhatsAppWebController.php',
    'resources/views/whatsapp/web.php',
    'tests/whatsapp_share_test.php',
] as $file) {
    if (file_exists($root . '/' . $file)) {
        $failures[] = "Removed WhatsApp Web file still exists: {$file}";
    }
}
foreach ([
    'config/modules.php' => 'WhatsApp Web',
    'routes/web.php' => "'/whatsapp/web'",
    'app/Helpers/helpers.php' => 'whatsapp_web_panel_url',
    'resources/views/whatsapp/settings.php' => 'Manual WhatsApp Web',
] as $file => $needle) {
    if (str_contains((string) file_get_contents($root . '/' . $file), $needle)) {
        $failures[] = "Removed WhatsApp Web marker still present in {$file}: {$needle}";
    }
}

// Provider-neutral GSTIN address lookup and purchase supplier-state fix.
$gstinMigration = (string) file_get_contents($root . '/database/migrations/phase13_gstin_lookup.sql');
foreach (['suppliers', 'city VARCHAR(120)', 'pincode VARCHAR(20)', 'gstin_lookup_enabled',
    'gstin_lookup_url', 'gstin_lookup_api_key', 'gst_lookup', 'INSERT IGNORE'] as $needle) {
    if (!str_contains($gstinMigration, $needle)) {
        $failures[] = "GSTIN lookup migration is missing marker: {$needle}";
    }
}
foreach (['city VARCHAR(120) NULL', 'pincode VARCHAR(20) NULL'] as $needle) {
    if (!str_contains($schema, $needle)) {
        $failures[] = "Fresh schema is missing GSTIN supplier marker: {$needle}";
    }
}
foreach ([
    'app/Services/GstinLookupService.php' => ['function lookup', 'function isValidGstin', 'function stateCodeFromGstin',
        '{gstin}', 'ENC1:', 'function encryptSecret', 'function decryptSecret', 'function stateNames'],
    'app/Helpers/helpers.php' => ['function gstin_lookup_mask_secret'],
    'app/Controllers/SupplierController.php' => ['function gstinLookup', 'GstinLookupService',
        'csrf_check()', 'suppliers.create', 'suppliers.edit'],
    'app/Controllers/SettingsController.php' => ['gstin_lookup_enabled', 'gstin_lookup_url',
        'gstin_lookup_api_key', 'gstin_lookup_auth_header', 'gstin_lookup_auth_prefix', 'maskedSecret'],
    'app/Models/Supplier.php' => ['city, pincode', "self::nullable(\$data['city'] ?? '')", "self::nullable(\$data['pincode'] ?? '')"],
    'resources/views/settings/gst.php' => ['gstin_lookup_enabled', 'gstin_lookup_url',
        'gstin_lookup_api_key', 'clear_gstin_lookup_api_key', '{gstin}'],
    'resources/views/suppliers/form.php' => ['id="supplierGstin"', 'id="supplierGstinFetch"',
        'id="supplierCity"', 'id="supplierPincode"', 'suppliers/gstin-lookup',
        'Address fetched. Review and save the supplier.'],
    'app/Controllers/PurchaseController.php' => ['GstinLookupService', 'function supplierStateCode',
        'function stateCodeFromSupplierRow', 'function supplierOptions', 'shopStateCode'],
    'resources/views/purchases/form.php' => ['data-supplier-state', 'data-supplier-gstin',
        'option.dataset.supplierState', 'id="purchaseState"'],
    'tests/gstin_lookup_test.php' => ['function check', 'injected fake HTTPS client'],
    'tests/gstin_lookup_http_test.php' => ['Supplier GSTIN state 33 replaces the shop state KA', 'inter-state GST'],
    'README.md' => ['### 3.17 GSTIN address lookup for suppliers'],
] as $file => $needles) {
    $contents = (string) file_get_contents($root . '/' . $file);
    foreach ($needles as $needle) {
        if (!str_contains($contents, $needle)) {
            $failures[] = "GSTIN lookup marker missing in {$file}: {$needle}";
        }
    }
}
foreach ([
    "'/suppliers/gstin-lookup' => 'SupplierController@gstinLookup'",
] as $needle) {
    if (!str_contains($routes, $needle)) {
        $failures[] = "Missing GSTIN lookup route: {$needle}";
    }
}

// Per-user approval for simultaneous logins.
$multiLoginMigration = (string) file_get_contents($root . '/database/migrations/phase14_multi_login.sql');
foreach (['allow_multiple_logins', 'user_sessions', 'users.multilogin.approve', 'fk_user_sessions_user'] as $needle) {
    if (!str_contains($multiLoginMigration, $needle)) {
        $failures[] = "Multi-login migration is missing marker: {$needle}";
    }
}
foreach (['allow_multiple_logins TINYINT(1) NOT NULL DEFAULT 0', 'CREATE TABLE IF NOT EXISTS user_sessions'] as $needle) {
    if (!str_contains($schema, $needle)) {
        $failures[] = "Fresh schema is missing multi-login marker: {$needle}";
    }
}
foreach ([
    'app/Services/LoginSessionService.php' => ['class LoginSessionService', 'function begin', 'function touch',
        'function end', 'isMainOwner', 'activeCount', 'login_blocked'],
    'app/Core/Auth.php' => ['LoginSessionService::begin', 'LoginSessionService::end'],
    'public/index.php' => ['LoginSessionService::touch'],
    'app/Models/User.php' => ['allow_multiple_logins'],
    'app/Controllers/UserController.php' => ['canApproveMultiLogin', 'multiLoginValue',
        'users.multilogin.approve', 'activeCounts', 'multilogin.approve', 'multilogin.revoke'],
    'resources/views/users/form.php' => ['name="allow_multiple_logins"', 'Always allowed (main shop owner)'],
    'resources/views/users/index.php' => ['Multi-login approved', 'Active logins'],
    'tests/multi_login_test.php' => ['Hub Administrator is recognised as the main shop owner', 'function check'],
    'tests/multi_login_http_test.php' => ['Unapproved branch admin second login is blocked', 'Branch admin cannot grant multi-login approval'],
    'README.md' => ['### 3.18 Simultaneous login approval'],
] as $file => $needles) {
    $contents = (string) file_get_contents($root . '/' . $file);
    foreach ($needles as $needle) {
        if (!str_contains($contents, $needle)) {
            $failures[] = "Multi-login marker missing in {$file}: {$needle}";
        }
    }
}

// Financial-year rollover (1 April to 31 March).
$fyMigration = (string) file_get_contents($root . '/database/migrations/phase15_financial_year.sql');
foreach (['CREATE TABLE IF NOT EXISTS financial_years', 'CREATE TABLE IF NOT EXISTS financial_year_balances',
          'financial_year.change', 'uq_financial_year_balance', 'start_date = @fy_start'] as $needle) {
    if (!str_contains($fyMigration, $needle)) {
        $failures[] = "Financial-year migration is missing marker: {$needle}";
    }
}
foreach (['CREATE TABLE IF NOT EXISTS financial_years', 'CREATE TABLE IF NOT EXISTS financial_year_balances',
          'carried_from_id BIGINT UNSIGNED NULL', 'uq_financial_year_balance'] as $needle) {
    if (!str_contains($schema, $needle)) {
        $failures[] = "Fresh schema is missing financial-year marker: {$needle}";
    }
}
foreach ([
    'app/Services/FinancialYearService.php' => ['class FinancialYearService', 'function boundaries',
        'function rollover', 'financial_year.changed', 'openingRows'],
    'app/Controllers/SettingsController.php' => ['financialYearChange', 'assertFinancialYearAdmin',
        'FinancialYearService::nextBoundaries'],
    'app/Core/BranchContext.php' => ["'financial_year.change'"],
    'config/modules.php' => ["'financial-year'"],
    'resources/views/settings/financial_year.php' => ['Balances that will be carried forward', 'name="confirm"',
        'Financial year history'],
    'resources/views/ledgers/supplier.php' => ['financial_year_id'],
    'app/Models/Ledger.php' => ['Opening Balance', 'withOpeningRows'],
    'tests/financial_year_test.php' => ['function check', 'idempotent'],
    'tests/financial_year_http_test.php' => ['function check', 'Branch admin cannot change the financial year'],
    'README.md' => ['### 3.19 Financial year change and opening balances'],
] as $file => $needles) {
    $contents = (string) file_get_contents($root . '/' . $file);
    foreach ($needles as $needle) {
        if (!str_contains($contents, $needle)) {
            $failures[] = "Financial-year marker missing in {$file}: {$needle}";
        }
    }
}

// Retail price rule: configurable hike, MRP parity and retail-only rounded packs.
$pricingMigration = (string) file_get_contents($root . '/database/migrations/phase16_pricing_units.sql');
foreach (["'20 Gram'", "'50 Gram'", '20.000000', '50.000000', 'gst_inclusive_pricing',
          "setting_value = '1'"] as $needle) {
    if (!str_contains($pricingMigration, $needle)) {
        $failures[] = "Pricing-units migration is missing marker: {$needle}";
    }
}
foreach ([
    'database/migrations/phase18_25g_unit.sql' => ['25 Gram', '25.000000'],
    'database/migrations/phase19_retail_hike_percent.sql' => ['retail_hike_percent', "'25'"],
] as $file => $needles) {
    $contents = (string) file_get_contents($root . '/' . $file);
    foreach ($needles as $needle) {
        if (!str_contains($contents, $needle)) {
            $failures[] = "Pricing migration marker missing in {$file}: {$needle}";
        }
    }
}
if (!str_contains((string) file_get_contents($root . '/database/seeders/seed.sql'),
    "('gst_inclusive_pricing', '1', 'gst'")) {
    $failures[] = 'Fresh seed must default gst_inclusive_pricing to 1';
}
if (!str_contains((string) file_get_contents($root . '/database/seeders/seed.sql'),
    "('retail_hike_percent', '25', 'pricing'")) {
    $failures[] = 'Fresh seed must default retail_hike_percent to 25';
}
foreach ([
    'app/Services/ProductPricingService.php' => ['class ProductPricingService', 'function retail',
        'function mrp', 'function packSelling', 'function packValues', 'function hikePercent',
        'retail_hike_percent', '0.06', 'retail / 40 + 5', '($hundredGrams - 2) * 2.5',
        '($hundredGrams - 6) * 5', 'retail_price_manual'],
    'app/Services/UnitConversionService.php' => ['ProductPricingService::packValues'],
    'app/Models/Purchase.php' => ['ProductPricingService::retail', 'inclusiveBaseCost', 'manualRetail'],
    'app/Models/Product.php' => ['retail_price_manual'],
    'app/Services/ProductService.php' => ['ProductPricingService::normalizeProductPrices', 'retail_price_manual'],
    'app/Controllers/ProductController.php' => ['ProductPricingService::normalizeProductPrices', 'retail_price_manual',
        'ProductPricingService::hikePercent'],
    'database/schema.sql' => ['retail_price_manual'],
    'database/migrations/phase17_retail_price_manual.sql' => ['retail_price_manual', 'information_schema.COLUMNS'],
    'app/Controllers/SettingsController.php' => ['retail_hike_percent', 'Retail hike percent must be a number'],
    'resources/views/settings/gst.php' => ['Retail hike %', 'name="retail_hike_percent"'],
    'resources/views/products/form.php' => ['Purchase price (incl. GST)', 'Retail price (+<?= e($hikeText) ?>% default)',
        'MRP (= retail)', '100g = retail/10', '1kg = retail−6%', 'name="retail_price_manual"', 'you can edit it'],

    'public/assets/js/app.js' => ['packSellingPrice', 'recalcBasePrices', 'retailChanged', 'retailIsManual',
        'retailHikePercent'],
    'public/assets/js/item-picker.js' => ['packSellingPrice', 'recalcQuickBasePrices', 'quickRetailChanged',
        'quickItemRetailManual', 'quickRetailHikePercent'],
    'resources/views/partials/item_quick_modal.php' => ['quickItemRetailManual',
        'Retail (+<?= e($quickHikeText) ?>% default)'],
    'tests/product_pricing_test.php' => ['function check', 'packSelling', 'manual retail', 'configurable'],
    'tests/product_pricing_http_test.php' => ['function check', 'Retail price is purchase plus 25%', 'manual retail',
        'Custom retail hike setting saves'],
    'README.md' => ['### 3.20 Retail price calculation', 'retail price − (retail price × 6%)',
        '(100 g price − 2) × 2.5', 'remains editable', 'invoice line total **including GST**',
        'Settings → GST Settings → Retail hike %'],
] as $file => $needles) {
    $contents = (string) file_get_contents($root . '/' . $file);
    foreach ($needles as $needle) {
        if (!str_contains($contents, $needle)) {
            $failures[] = "Pricing marker missing in {$file}: {$needle}";
        }
    }
}

foreach ([
    'app/Controllers/AuthController.php' => ['function changePasswordForm', 'function changePassword',
        'AuthMiddleware::requireLogin()', 'password_verify($current', "'password_changed'"],
    'resources/views/account/change_password.php' => ['name="current_password"', 'name="new_password"',
        'name="new_password_confirmation"'],
    'resources/views/partials/header.php' => ["url('account/change-password')", 'Change Password'],
    'tests/change_password_http_test.php' => ['function check', 'hub Administrator', 'Branch Admin',
        'Branch Billing', 'old password no longer logs in'],
    'README.md' => ['user menu → **Change Password**'],
] as $file => $needles) {
    $contents = (string) file_get_contents($root . '/' . $file);
    foreach ($needles as $needle) {
        if (!str_contains($contents, $needle)) {
            $failures[] = "Change-password marker missing in {$file}: {$needle}";
        }
    }
}

foreach ([
    'app/Controllers/AttendanceController.php' => ['Attendance date cannot be in the future.', "preg_match('/^\\d{4}-\\d{2}-\\d{2}$/'"],
    'resources/views/attendance/form.php' => ['max="<?= e(date(\'Y-m-d\')) ?>"'],
    'tests/attendance_date_http_test.php' => ['Future attendance is rejected', 'Previous-day attendance is accepted'],
    'README.md' => ['Only today or an earlier date can be recorded'],
] as $file => $needles) {
    $contents = (string) file_get_contents($root . '/' . $file);
    foreach ($needles as $needle) {
        if (!str_contains($contents, $needle)) {
            $failures[] = "Attendance date marker missing in {$file}: {$needle}";
        }
    }
}

if ($failures) {
    echo "FAIL\n";
    foreach ($failures as $failure) {
        echo " - {$failure}\n";
    }
    exit(1);
}

echo 'PASS - Phase 8 files, routes, modules, views and ' . count($requiredTables) . " schema tables verified.\n";
