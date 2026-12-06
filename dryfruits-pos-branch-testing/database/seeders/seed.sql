-- Dry Fruits POS - mandatory reference data
-- Safe to run on a fresh install. Contains no sales, stock or customer transactions.

SET NAMES utf8mb4;

-- Roles ---------------------------------------------------------------------

INSERT IGNORE INTO roles (id, name, description, is_system) VALUES
    (1, 'Administrator', 'Full access to every module and setting', 1),
    (2, 'Manager', 'Day-to-day operations, approvals and reports', 1),
    (3, 'Billing Staff', 'POS billing, printing and customer payments', 1),
    (4, 'Inventory Staff', 'Products, stock, batches and purchase entry', 1),
    (5, 'Accountant', 'Expenses, accounts, ledgers and reports', 1),
    (6, 'Branch Admin', 'Manages one branch: staff, stock receipts, billing and branch review', 1),
    (7, 'Branch Billing', 'Creates bills, prints invoices and records customer payments at a branch', 1),
    (8, 'Branch Inventory', 'Receives stock, manages products, batches, packing and wastage at a branch', 1),
    (9, 'Branch Accountant', 'Reviews branch accounts, expenses, income, ledgers and reports', 1);

-- Branch test users ----------------------------------------------------------
-- All testing accounts use the password "admin123". Change these before real use.

INSERT IGNORE INTO users (id, name, username, email, phone, password_hash, role_id, location_id, status, created_at) VALUES
    (2, 'Bangalore Branch Admin', 'blr_admin', 'blr_admin@example.test', '9876500011', '$2y$10$PUz9fIOXT3afm2zjJ0zMq.0P6jmFPtu3iB5144TweuDuCdp2/qD16', 6, 4, 1, NOW()),
    (3, 'Bangalore Billing Staff', 'blr_billing', 'blr_billing@example.test', '9876500012', '$2y$10$PUz9fIOXT3afm2zjJ0zMq.0P6jmFPtu3iB5144TweuDuCdp2/qD16', 7, 4, 1, NOW()),
    (4, 'Bangalore Inventory Staff', 'blr_inventory', 'blr_inventory@example.test', '9876500013', '$2y$10$PUz9fIOXT3afm2zjJ0zMq.0P6jmFPtu3iB5144TweuDuCdp2/qD16', 8, 4, 1, NOW()),
    (5, 'Mysore Accountant', 'mys_accountant', 'mys_accountant@example.test', '9876500014', '$2y$10$PUz9fIOXT3afm2zjJ0zMq.0P6jmFPtu3iB5144TweuDuCdp2/qD16', 9, 5, 1, NOW());

-- Permissions ---------------------------------------------------------------

INSERT IGNORE INTO permissions (id, name, module, description) VALUES
    (1,  'dashboard.view',           'dashboard', 'View business overview'),
    (2,  'dashboard.daily.view',     'dashboard', 'View daily summary'),
    (3,  'pos.create',               'sales',     'Create retail and wholesale bills'),
    (4,  'sales.view',               'sales',     'View sales'),
    (5,  'sales.create',             'sales',     'Create sales'),
    (6,  'sales.edit',               'sales',     'Edit sales'),
    (7,  'sales.print',              'sales',     'Print invoices'),
    (8,  'sales.cancel',             'sales',     'Cancel invoices'),
    (9,  'sales.credit',             'sales',     'Allow credit sales'),
    (10, 'quotations.view',          'sales',     'View quotations'),
    (11, 'quotations.create',        'sales',     'Create quotations'),
    (12, 'quotations.edit',          'sales',     'Edit quotations'),
    (13, 'sales_returns.view',       'sales',     'View sales returns'),
    (14, 'sales_returns.create',     'sales',     'Create sales returns'),
    (15, 'credit_notes.view',        'sales',     'View credit notes'),
    (16, 'credit_notes.create',      'sales',     'Create credit notes'),
    (17, 'hold_bills.view',          'sales',     'View held bills'),
    (18, 'customer_payments.view',   'sales',     'View customer payments'),
    (19, 'customer_payments.create', 'sales',     'Record customer payments'),
    (20, 'purchases.view',           'purchase',  'View purchases'),
    (21, 'purchases.create',         'purchase',  'Create purchases'),
    (22, 'purchases.edit',           'purchase',  'Edit purchases'),
    (23, 'purchase_returns.view',    'purchase',  'View purchase returns'),
    (24, 'purchase_returns.create',  'purchase',  'Create purchase returns'),
    (25, 'supplier_payments.view',   'purchase',  'View supplier payments'),
    (26, 'supplier_payments.create', 'purchase',  'Record supplier payments'),
    (27, 'products.view',            'inventory', 'View products'),
    (28, 'products.create',          'inventory', 'Create products'),
    (29, 'products.edit',            'inventory', 'Edit products'),
    (30, 'products.delete',          'inventory', 'Delete products'),
    (31, 'categories.view',          'inventory', 'View categories'),
    (32, 'categories.create',        'inventory', 'Create categories'),
    (33, 'categories.edit',          'inventory', 'Edit categories'),
    (34, 'categories.delete',        'inventory', 'Delete categories'),
    (35, 'brands.view',              'inventory', 'View brands'),
    (36, 'brands.create',            'inventory', 'Create brands'),
    (37, 'brands.edit',              'inventory', 'Edit brands'),
    (38, 'brands.delete',            'inventory', 'Delete brands'),
    (39, 'units.view',               'inventory', 'View units'),
    (40, 'units.create',             'inventory', 'Create units'),
    (41, 'units.edit',               'inventory', 'Edit units'),
    (42, 'units.delete',             'inventory', 'Delete units'),
    (43, 'barcodes.view',            'inventory', 'View barcodes'),
    (44, 'barcodes.create',          'inventory', 'Assign barcodes'),
    (45, 'barcodes.print',           'inventory', 'Print barcode labels'),
    (46, 'stock.view',               'inventory', 'View stock'),
    (47, 'stock.adjust',             'inventory', 'Adjust stock'),
    (48, 'stock.transfer',           'inventory', 'Transfer stock'),
    (49, 'customers.view',           'parties',   'View customers'),
    (50, 'customers.create',         'parties',   'Create customers'),
    (51, 'customers.edit',           'parties',   'Edit customers'),
    (52, 'suppliers.view',           'parties',   'View suppliers'),
    (53, 'suppliers.create',         'parties',   'Create suppliers'),
    (54, 'suppliers.edit',           'parties',   'Edit suppliers'),
    (55, 'expenses.view',            'accounts',  'View expenses'),
    (56, 'expenses.create',          'accounts',  'Create expenses'),
    (57, 'expenses.edit',            'accounts',  'Edit expenses'),
    (58, 'income.view',              'accounts',  'View other income'),
    (59, 'income.create',            'accounts',  'Record other income'),
    (60, 'accounts.view',            'accounts',  'View accounts and ledgers'),
    (61, 'reports.view',             'reports',   'View reports'),
    (62, 'reports.export',           'reports',   'Export reports'),
    (63, 'employees.view',           'staff',     'View employees'),
    (64, 'employees.create',         'staff',     'Create employees'),
    (65, 'employees.edit',           'staff',     'Edit employees'),
    (66, 'attendance.view',          'staff',     'View attendance'),
    (67, 'attendance.create',        'staff',     'Record attendance'),
    (68, 'salary.view',              'staff',     'View salaries'),
    (69, 'salary.create',            'staff',     'Create salary records'),
    (70, 'users.view',               'staff',     'View user accounts'),
    (71, 'users.create',             'staff',     'Create user accounts'),
    (72, 'users.edit',               'staff',     'Edit user accounts'),
    (73, 'roles.view',               'staff',     'View roles and permissions'),
    (74, 'roles.edit',               'staff',     'Edit role permissions'),
    (75, 'settings.view',            'settings',  'View settings'),
    (76, 'settings.edit',            'settings',  'Change settings'),
    (77, 'backup.create',            'settings',  'Create backups'),
    (78, 'backup.restore',           'settings',  'Restore backups'),
    (79, 'backup.download',          'settings',  'Download backups'),
    (80, 'audit.view',               'settings',  'View audit logs'),
    (81, 'rewards.view',             'sales',     'View customer reward points and claims'),
    (82, 'rewards.claim',            'sales',     'Create customer reward claims'),
    (83, 'rewards.approve',          'sales',     'Approve or reject customer reward claims'),
    (84, 'whatsapp.view',            'settings', 'View WhatsApp Cloud API delivery logs'),
    (85, 'whatsapp.send',            'sales',    'Send bills and offers through the WhatsApp Cloud API'),
    (86, 'whatsapp.configure',       'settings', 'Configure WhatsApp Cloud API credentials and templates'),
    (87, 'branch.view',              'branches', 'View branch workspace and branch list'),
    (88, 'branch.review',            'branches', 'Review branch stock and transactions'),
    (89, 'branch.transfer',          'branches', 'Dispatch and receive branch stock transfers'),
    (90, 'branch.support',           'branches', 'Enter a branch through audited remote support'),
    (91, 'branch.users',             'branches', 'Manage users inside the assigned branch'),
    (92, 'branch.locations.edit',    'branches', 'Create and edit hub/branch locations'),
    (93, 'branch.accounts.view',     'branches', 'Review branch cash, bank and outstanding accounts'),
    (94, 'mail.view',                'settings', 'View email settings and delivery log'),
    (95, 'mail.configure',           'settings', 'Configure email settings and send test messages'),
    (96, 'users.multilogin.approve', 'users',    'Approve simultaneous logins for individual users'),
    (97, 'financial_year.change',    'settings', 'Change the active financial year and carry forward opening balances');

-- Role permissions ----------------------------------------------------------

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions WHERE name IN ('users.multilogin.approve', 'financial_year.change');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 2, id FROM permissions WHERE name IN (
    'dashboard.view','dashboard.daily.view','pos.create','sales.view','sales.create',
    'sales.edit','sales.print','sales.credit','sales.cancel','quotations.view',
    'quotations.create','quotations.edit','sales_returns.view','sales_returns.create',
    'credit_notes.view','credit_notes.create','hold_bills.view','customer_payments.view',
    'customer_payments.create','purchases.view','purchases.create','purchases.edit',
    'purchase_returns.view','purchase_returns.create','supplier_payments.view',
    'supplier_payments.create','products.view','products.create','products.edit',
    'categories.view','categories.create','categories.edit','brands.view',
    'brands.create','brands.edit','units.view','units.create','units.edit',
    'barcodes.view','barcodes.create','barcodes.print','stock.view','stock.adjust',
    'stock.transfer','customers.view','customers.create','customers.edit',
    'suppliers.view','suppliers.create','suppliers.edit','expenses.view',
    'expenses.create','expenses.edit','income.view','income.create','accounts.view',
    'reports.view','reports.export','employees.view','employees.create','employees.edit',
    'attendance.view','attendance.create','salary.view','salary.create',
    'users.view','roles.view','settings.view','audit.view',
    'rewards.view','rewards.claim','rewards.approve',
    'whatsapp.view','whatsapp.send',
    'branch.view','branch.review','branch.transfer','branch.support','branch.accounts.view'
);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 3, id FROM permissions WHERE name IN (
    'dashboard.view','pos.create','sales.view','sales.create','sales.print',
    'hold_bills.view','customer_payments.view','customer_payments.create',
    'customers.view','products.view','products.create','barcodes.view','quotations.view','reports.view',
    'rewards.view','rewards.claim','whatsapp.view','whatsapp.send'
);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 4, id FROM permissions WHERE name IN (
    'dashboard.view','products.view','products.create','products.edit',
    'categories.view','categories.create','categories.edit','brands.view',
    'brands.create','brands.edit','units.view','units.create','units.edit',
    'barcodes.view','barcodes.create','barcodes.print','stock.view','stock.adjust',
    'stock.transfer','purchases.view','purchases.create','purchase_returns.view',
    'purchase_returns.create','suppliers.view','reports.view','rewards.view',
    'whatsapp.view','whatsapp.send'
);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 5, id FROM permissions WHERE name IN (
    'dashboard.view','dashboard.daily.view','sales.view','purchases.view',
    'customer_payments.view','customer_payments.create','supplier_payments.view',
    'supplier_payments.create','credit_notes.view','credit_notes.create',
    'expenses.view','expenses.create','expenses.edit','income.view','income.create',
    'accounts.view','reports.view','reports.export','settings.view','audit.view','rewards.view',
    'whatsapp.view'
);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 6, id FROM permissions WHERE name IN (
    'dashboard.view','dashboard.daily.view','pos.create','sales.view','sales.create',
    'sales.edit','sales.print','sales.cancel','sales.credit','quotations.view',
    'quotations.create','quotations.edit','sales_returns.view','sales_returns.create',
    'credit_notes.view','credit_notes.create','hold_bills.view','customer_payments.view',
    'customer_payments.create','purchases.view','purchases.create','purchases.edit',
    'purchase_returns.view','purchase_returns.create','supplier_payments.view',
    'supplier_payments.create','products.view','products.create','products.edit',
    'categories.view','categories.create','categories.edit','brands.view','brands.create',
    'units.view','units.create','units.edit','barcodes.view','barcodes.create','barcodes.print',
    'stock.view','stock.adjust','stock.transfer','customers.view','customers.create','customers.edit',
    'suppliers.view','suppliers.create','suppliers.edit','expenses.view','expenses.create',
    'income.view','income.create','accounts.view','reports.view','reports.export',
    'users.view','users.create','users.edit','rewards.view','rewards.claim','rewards.approve',
    'whatsapp.view','whatsapp.send','branch.view','branch.review','branch.transfer',
    'branch.users','branch.accounts.view'
);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 7, id FROM permissions WHERE name IN (
    'dashboard.view','pos.create','sales.view','sales.create','sales.print',
    'hold_bills.view','customer_payments.view','customer_payments.create',
    'customers.view','customers.create','products.view','barcodes.view','quotations.view',
    'reports.view','rewards.view','rewards.claim','whatsapp.view','whatsapp.send',
    'branch.view'
);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 8, id FROM permissions WHERE name IN (
    'dashboard.view','products.view','products.create','products.edit','categories.view',
    'categories.create','brands.view','units.view','barcodes.view','barcodes.create',
    'stock.view','stock.adjust','stock.transfer','purchases.view','purchases.create',
    'purchase_returns.view','suppliers.view','reports.view','rewards.view',
    'whatsapp.view','branch.view','branch.review','branch.transfer'
);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 9, id FROM permissions WHERE name IN (
    'dashboard.view','dashboard.daily.view','sales.view','purchases.view',
    'customer_payments.view','supplier_payments.view','credit_notes.view',
    'expenses.view','expenses.create','income.view','income.create','accounts.view',
    'reports.view','reports.export','audit.view','rewards.view','whatsapp.view',
    'branch.view','branch.review','branch.accounts.view'
);

-- Shop and settings ---------------------------------------------------------

INSERT IGNORE INTO shop_settings (
    id, shop_name, legal_name, gstin, phone, email, address, city, state, state_code,
    pincode, invoice_prefix, purchase_prefix, invoice_footer, return_policy
) VALUES (
    1, 'Sri Raani Dry Fruits Traders', 'Sri Raani Dry Fruits Traders', '', '', '',
    '', '', 'Karnataka', 'KA', '', 'INV', 'PUR',
    'Thank you for shopping with us.',
    'Goods once sold will not be taken back except for quality issues reported within 24 hours.'
);

INSERT IGNORE INTO settings (setting_key, setting_value, group_name, description) VALUES
    ('invoice_prefix', 'INV', 'invoicing', 'Sales invoice number prefix'),
    ('purchase_prefix', 'PUR', 'invoicing', 'Purchase number prefix'),
    ('purchase_order_prefix', 'PO', 'invoicing', 'Purchase order number prefix'),
    ('purchase_return_prefix', 'PR', 'invoicing', 'Purchase return number prefix'),
    ('sales_return_prefix', 'SR', 'invoicing', 'Sales return number prefix'),
    ('credit_note_prefix', 'CN', 'invoicing', 'Credit note number prefix'),
    ('quotation_prefix', 'QUT', 'invoicing', 'Quotation number prefix'),
    ('expense_prefix', 'EXP', 'invoicing', 'Expense number prefix'),
    ('income_prefix', 'INC', 'invoicing', 'Income number prefix'),
    ('journal_prefix', 'JV', 'accounts', 'Journal entry prefix'),
    ('gst_enabled', '1', 'gst', 'Enable GST calculations'),
    ('gst_inclusive_pricing', '1', 'gst', 'Retail, MRP and pack prices already include GST'),
    ('retail_hike_percent', '25', 'pricing', 'Retail hike over the GST-inclusive purchase price'),
    ('shop_state_code', 'KA', 'gst', 'Place of supply for the shop'),
    ('barcode_symbology', 'C128', 'barcode', 'Default barcode symbology'),
    ('barcode_label_size', '50x25', 'barcode', 'Default thermal label size in mm'),
    ('barcode_prefix', '890', 'barcode', 'Country prefix used by auto-assigned EAN-13 barcodes'),
    ('barcode_show_name', '1', 'barcode', 'Print item name with gram or pack size on barcode labels'),
    ('barcode_show_price', '1', 'barcode', 'Print sale price, discount and offer price on barcode labels'),
    ('barcode_label_copies', '1', 'barcode', 'Default label copies per barcode'),
    ('adjustment_prefix', 'ADJ', 'inventory', 'Stock adjustment number prefix'),
    ('wastage_prefix', 'WST', 'inventory', 'Stock wastage number prefix'),
    ('transfer_prefix', 'TRF', 'inventory', 'Stock transfer number prefix'),
    ('packing_prefix', 'PCK', 'inventory', 'Stock packing number prefix'),
    ('sku_prefix', 'SKU', 'inventory', 'Prefix for automatically generated item SKUs'),
    ('sku_duplicate_action', 'reject', 'inventory', 'reject or auto when a duplicate SKU is entered'),
    ('barcode_duplicate_action', 'reject', 'inventory', 'reject or auto when a duplicate barcode is entered'),
    ('thermal_paper_size', '80mm', 'printer', 'Default thermal receipt width'),
    ('invoice_print_format', 'thermal', 'printer', 'Invoice print format: thermal or a4'),
    ('invoice_print_copies', '1', 'printer', 'Number of invoice copies to print'),
    ('invoice_show_logo', '1', 'printer', 'Show shop logo on printed invoices'),
    ('invoice_terms', '', 'invoicing', 'Terms printed on invoices'),
    ('invoice_note', '', 'invoicing', 'Note printed on invoices'),
    ('show_gstin_on_invoice', '1', 'invoicing', 'Print GSTIN on invoices'),
    ('sale_round_off', '1', 'invoicing', 'Round invoice totals to the nearest rupee'),
    ('reward_points_enabled', '1', 'rewards', 'Enable reward points on completed sales'),
    ('reward_points_rate', '100', 'rewards', 'Rupees spent per 1 reward point'),
    ('reward_point_value', '1', 'rewards', 'Rupee value of 1 reward point when claimed'),
    ('reward_points_expiry_days', '365', 'rewards', 'Days after a sale before its reward points expire'),
    ('reward_claim_prefix', 'RCL', 'rewards', 'Reward claim number prefix'),
    ('default_sale_type', 'retail', 'sales', 'Default POS sale type'),
    ('currency', 'INR', 'general', 'Display currency'),
    ('date_format', 'Y-m-d', 'general', 'Display date format'),
    ('low_stock_alert', '1', 'inventory', 'Enable low-stock notifications'),
    ('best_before_alert_enabled', '1', 'best_before', 'Enable best-before alerts'),
    ('best_before_alert_days', '30', 'best_before', 'Global alert window in days before best-before or expiry'),
    ('best_before_critical_days', '7', 'best_before', 'Days remaining that count as critical'),
    ('best_before_alert_pos', '1', 'best_before', 'Show best-before warnings on the POS screen'),
    ('best_before_include_expired', '1', 'best_before', 'Include already expired batches in alerts'),
    ('best_before_alert_message', '', 'best_before', 'Custom message shown with best-before alerts'),
    ('whatsapp_enabled', '1', 'whatsapp', 'Enable official WhatsApp Cloud API sending'),
    ('whatsapp_access_token', '', 'whatsapp', 'Meta access token, encrypted at rest by the application'),
    ('whatsapp_phone_number_id', '', 'whatsapp', 'Meta WhatsApp business phone number ID'),
    ('whatsapp_business_account_id', '', 'whatsapp', 'WhatsApp Business Account ID shown in the webhook payload'),
    ('whatsapp_api_version', 'v24.0', 'whatsapp', 'Meta Graph API version'),
    ('whatsapp_webhook_verify_token', '', 'whatsapp', 'Secret token used to verify the Meta webhook'),
    ('whatsapp_app_secret', '', 'whatsapp', 'Meta app secret used to verify webhook signatures'),
    ('whatsapp_sale_template', 'sale_bill', 'whatsapp', 'Approved utility template used for sale bills'),
    ('whatsapp_purchase_template', 'purchase_bill', 'whatsapp', 'Approved utility template used for purchase bills'),
    ('whatsapp_offer_template', 'product_offer', 'whatsapp', 'Approved template used for product offers'),
    ('whatsapp_language_code', 'en', 'whatsapp', 'Language code of the approved templates'),
    ('whatsapp_require_opt_in', '1', 'whatsapp', 'Only send to customers and suppliers marked as opted in'),
    ('whatsapp_auto_send_sale', '1', 'whatsapp', 'Automatically send a sale bill after a completed POS sale'),
    ('whatsapp_auto_send_purchase', '1', 'whatsapp', 'Automatically send a purchase bill after recording a purchase'),
    ('auto_backup', '0', 'backup', 'Create a backup when the server starts'),
    ('backup_retention_days', '30', 'backup', 'Automatic backup retention period'),
    ('app_public_url', '', 'email', 'Public URL used in emailed password-reset links'),
    ('mail_transport', 'smtp', 'email', 'Email transport: smtp or log'),
    ('mail_from_address', '', 'email', 'Sender email address'),
    ('mail_from_name', 'Dry Fruits POS', 'email', 'Sender display name'),
    ('mail_smtp_host', '', 'email', 'SMTP server host'),
    ('mail_smtp_port', '587', 'email', 'SMTP server port'),
    ('mail_smtp_security', 'tls', 'email', 'SMTP security: none, tls or ssl'),
    ('mail_smtp_auth', '1', 'email', 'Authenticate with the SMTP server'),
    ('mail_smtp_username', '', 'email', 'SMTP username'),
    ('mail_smtp_password', '', 'email', 'SMTP password, encrypted at rest by the application'),
    ('mail_crypto_key', '', 'email', 'Application-generated key used to encrypt the SMTP password'),
    ('password_reset_ttl', '30', 'email', 'Password reset link lifetime in minutes'),
    ('theme', 'light', 'ui', 'Default interface theme');

INSERT IGNORE INTO document_sequences (document_type, prefix, sequence_year, next_number) VALUES
    ('sale', 'INV', YEAR(CURDATE()), 1),
    ('purchase', 'PUR', YEAR(CURDATE()), 1),
    ('quotation', 'QUT', YEAR(CURDATE()), 1),
    ('expense', 'EXP', YEAR(CURDATE()), 1),
    ('income', 'INC', YEAR(CURDATE()), 1),
    ('adjustment', 'ADJ', YEAR(CURDATE()), 1),
    ('transfer', 'TRF', YEAR(CURDATE()), 1),
    ('journal', 'JV', YEAR(CURDATE()), 1);

-- Units ---------------------------------------------------------------------

INSERT IGNORE INTO units (id, name, symbol, conversion_to_base, description, status) VALUES
    (1, 'Gram',       'g',    1.000000, 'Base weighing unit', 1),
    (2, 'Kilogram',   'kg',   1000.000000, '1 kg = 1000 g', 1),
    (3, '100 Gram',   '100g', 100.000000, '100 g pack', 1),
    (4, '250 Gram',   '250g', 250.000000, '250 g pack', 1),
    (5, '500 Gram',   '500g', 500.000000, '500 g pack', 1),
    (6, 'Packet',     'pkt',  1.000000, 'Product-specific packet conversion', 1),
    (7, 'Box',        'box',  1.000000, 'Product-specific box conversion', 1),
    (8, 'Piece',      'pc',   1.000000, 'Single piece', 1),
    (9, '20 Gram',    '20g', 20.000000, '20 g pack', 1),
    (10, '50 Gram',   '50g', 50.000000, '50 g pack', 1),
    (11, '25 Gram',   '25g', 25.000000, '25 g pack', 1);

-- Categories and brands -----------------------------------------------------

INSERT IGNORE INTO categories (id, name, description, status) VALUES
    (1, 'Dry Fruits',  'Raisins, dates, figs and other dried fruits', 1),
    (2, 'Nuts',        'Almonds, cashews, pistachios and walnuts', 1),
    (3, 'Dates & Figs', 'Imported and local dates and figs', 1),
    (4, 'Seeds',       'Edible seeds and kernels', 1),
    (5, 'Packaging',   'Pouches, boxes and labels', 1);

INSERT IGNORE INTO brands (id, name, description, status) VALUES
    (1, 'Local',     'Locally sourced products', 1),
    (2, 'Premium',   'Premium quality selection', 1),
    (3, 'Organic',   'Certified organic products', 1);

-- GST tax rates (administrator configurable in later settings modules) ------

INSERT IGNORE INTO tax_rates (id, hsn_code, description, gst_percent, cgst_percent, sgst_percent, igst_percent, effective_from, status) VALUES
    (1, '0802', 'Other nuts, fresh or dried',        5.00, 2.50, 2.50, 5.00, '2020-01-01', 1),
    (2, '0804', 'Dates, figs, pineapples, avocados', 5.00, 2.50, 2.50, 5.00, '2020-01-01', 1),
    (3, '0813', 'Dried fruit other than 0801-0806',  5.00, 2.50, 2.50, 5.00, '2020-01-01', 1),
    (4, '2106', 'Other food preparations',          12.00, 6.00, 6.00, 12.00, '2020-01-01', 1);

-- Cash, bank and payment methods --------------------------------------------

INSERT IGNORE INTO cash_accounts (id, name, account_type, opening_balance, current_balance, is_active) VALUES
    (1, 'Cash Counter',       'cash', 10000.00, 10000.00, 1),
    (2, 'UPI Collections',    'upi',   5000.00,  5000.00, 1),
    (3, 'HDFC Bank Current',  'bank', 50000.00, 50000.00, 1);

INSERT IGNORE INTO bank_accounts (id, account_name, bank_name, account_number, ifsc, branch, opening_balance, current_balance, cash_account_id, is_active) VALUES
    (1, 'HDFC Current', 'HDFC Bank', '000000000001', 'HDFC0000001', 'Main Branch', 50000.00, 50000.00, 3, 1);

INSERT IGNORE INTO payment_methods (id, code, name, description, requires_reference, is_active) VALUES
    (1, 'cash',   'Cash',             'Cash counter payment', 0, 1),
    (2, 'upi',    'UPI',              'UPI / QR code payment', 1, 1),
    (3, 'card',   'Card',             'Debit or credit card', 1, 1),
    (4, 'bank',   'Bank Transfer',    'NEFT, RTGS or IMPS', 1, 1),
    (5, 'credit', 'Credit / Udhaar',  'Customer or supplier credit', 0, 1);

-- Chart of accounts ---------------------------------------------------------

INSERT IGNORE INTO chart_of_accounts (id, code, name, account_type, opening_balance, current_balance, is_active) VALUES
    (1,  '1000', 'Cash',                 'asset',     10000.00, 10000.00, 1),
    (2,  '1100', 'Bank',                 'asset',     50000.00, 50000.00, 1),
    (3,  '1200', 'UPI',                  'asset',      5000.00,  5000.00, 1),
    (4,  '1300', 'Accounts Receivable',  'asset',         0.00,     0.00, 1),
    (5,  '2100', 'Accounts Payable',     'liability',     0.00,     0.00, 1),
    (6,  '4000', 'Sales Income',         'income',        0.00,     0.00, 1),
    (7,  '5000', 'Purchases',            'expense',       0.00,     0.00, 1),
    (8,  '4100', 'Sales Returns',        'expense',       0.00,     0.00, 1),
    (9,  '5100', 'Purchase Returns',     'income',        0.00,     0.00, 1),
    (10, '6000', 'Other Expenses',       'expense',       0.00,     0.00, 1),
    (11, '6100', 'Rent Expense',         'expense',       0.00,     0.00, 1),
    (12, '6200', 'Salary Expense',       'expense',       0.00,     0.00, 1),
    (13, '2200', 'Output GST',           'liability',     0.00,     0.00, 1),
    (14, '1400', 'Input GST',            'asset',         0.00,     0.00, 1),
    (15, '3000', 'Capital',              'equity',        0.00,     0.00, 1),
    (16, '6300', 'Freight Expense',      'expense',       0.00,     0.00, 1);

INSERT IGNORE INTO expense_categories (id, name, is_active) VALUES
    (1, 'Shop Rent', 1),
    (2, 'Salary', 1),
    (3, 'Electricity', 1),
    (4, 'Transport', 1),
    (5, 'Packing', 1),
    (6, 'Other', 1);
