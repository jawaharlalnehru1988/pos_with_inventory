-- Dry Fruits POS - complete schema (Phases 1-8, including dynamic items)
-- MySQL 8+ / MariaDB 10.5+ (XAMPP). Run on a fresh database.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------------
-- Authentication and access control
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS roles (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(60) NOT NULL,
    description VARCHAR(255) NULL,
    is_system TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_roles_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS permissions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    module VARCHAR(60) NOT NULL,
    description VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_permissions_name (name),
    KEY ix_permissions_module (module)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS role_permissions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_id INT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_role_permissions (role_id, permission_id),
    KEY ix_role_permissions_permission (permission_id),
    CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    username VARCHAR(60) NOT NULL,
    email VARCHAR(150) NULL,
    phone VARCHAR(30) NULL,
    password_hash VARCHAR(255) NOT NULL,
    role_id INT UNSIGNED NOT NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    allow_multiple_logins TINYINT(1) NOT NULL DEFAULT 0,
    last_login_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email),
    KEY ix_users_role (role_id),
    KEY ix_users_status (status),
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(60) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until DATETIME NULL,
    last_attempt_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_login_attempts (username, ip_address),
    KEY ix_login_attempts_lock (locked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_sessions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    session_token CHAR(64) NOT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    logged_in_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    logged_out_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_sessions_token (session_token),
    KEY ix_user_sessions_active (user_id, logged_out_at, last_seen_at),
    CONSTRAINT fk_user_sessions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_reset_tokens (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    email VARCHAR(150) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    requested_ip VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_password_reset_token_hash (token_hash),
    KEY ix_password_reset_user (user_id, created_at),
    KEY ix_password_reset_email (email, created_at),
    KEY ix_password_reset_expiry (expires_at),
    CONSTRAINT fk_password_reset_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mail_log (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    recipient VARCHAR(150) NOT NULL,
    subject VARCHAR(200) NOT NULL,
    body TEXT NOT NULL,
    purpose VARCHAR(40) NOT NULL DEFAULT 'general',
    transport VARCHAR(20) NOT NULL DEFAULT 'smtp',
    status ENUM('sent','failed','logged') NOT NULL DEFAULT 'failed',
    error_message TEXT NULL,
    sent_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_mail_log_recipient (recipient),
    KEY ix_mail_log_purpose (purpose),
    KEY ix_mail_log_status (status),
    KEY ix_mail_log_created (created_at),
    KEY fk_mail_log_sender (sent_by),
    CONSTRAINT fk_mail_log_sender FOREIGN KEY (sent_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Business configuration
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS shop_settings (
    id TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    shop_name VARCHAR(180) NOT NULL,
    legal_name VARCHAR(180) NULL,
    gstin VARCHAR(20) NULL,
    phone VARCHAR(30) NULL,
    email VARCHAR(150) NULL,
    address TEXT NULL,
    city VARCHAR(100) NULL,
    state VARCHAR(100) NULL,
    state_code VARCHAR(10) NULL,
    pincode VARCHAR(20) NULL,
    invoice_prefix VARCHAR(20) NOT NULL DEFAULT 'INV',
    purchase_prefix VARCHAR(20) NOT NULL DEFAULT 'PUR',
    logo_path VARCHAR(255) NULL,
    invoice_footer TEXT NULL,
    return_policy TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    setting_key VARCHAR(100) NOT NULL,
    setting_value TEXT NULL,
    group_name VARCHAR(60) NOT NULL DEFAULT 'general',
    description VARCHAR(255) NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_settings_key (setting_key),
    KEY ix_settings_group (group_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS financial_years (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    label VARCHAR(20) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    status ENUM('active','closed') NOT NULL DEFAULT 'closed',
    opened_by INT UNSIGNED NULL,
    opened_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_financial_years_start (start_date),
    UNIQUE KEY uq_financial_years_label (label),
    KEY ix_financial_years_status (status),
    CONSTRAINT fk_financial_years_opener FOREIGN KEY (opened_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS financial_year_balances (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    financial_year_id INT UNSIGNED NOT NULL,
    entity_type ENUM('customer','supplier','cash_account','bank_account','chart_of_account') NOT NULL,
    entity_id INT UNSIGNED NOT NULL,
    opening_balance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    closing_balance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    carried_from_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_financial_year_balance (financial_year_id, entity_type, entity_id),
    KEY ix_financial_year_balance_entity (entity_type, entity_id),
    KEY ix_financial_year_balance_carried (carried_from_id),
    CONSTRAINT fk_fyb_year FOREIGN KEY (financial_year_id) REFERENCES financial_years(id) ON DELETE CASCADE,
    CONSTRAINT fyb_carried FOREIGN KEY (carried_from_id) REFERENCES financial_year_balances(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_sequences (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    document_type VARCHAR(40) NOT NULL,
    prefix VARCHAR(20) NOT NULL,
    sequence_year SMALLINT UNSIGNED NOT NULL,
    next_number BIGINT UNSIGNED NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_document_sequence (document_type, prefix, sequence_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Product reference data
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    parent_id INT UNSIGNED NULL,
    description TEXT NULL,
    label_discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categories_name (name),
    KEY ix_categories_parent (parent_id),
    CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL,
    CONSTRAINT fk_categories_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS brands (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    description TEXT NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_brands_name (name),
    CONSTRAINT fk_brands_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS units (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(60) NOT NULL,
    symbol VARCHAR(20) NOT NULL,
    conversion_to_base DECIMAL(18,6) NOT NULL DEFAULT 1.000000,
    description VARCHAR(255) NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_units_name (name),
    UNIQUE KEY uq_units_symbol (symbol)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tax_rates (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    hsn_code VARCHAR(20) NOT NULL,
    description VARCHAR(180) NULL,
    gst_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    cgst_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    sgst_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    igst_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    effective_from DATE NOT NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_tax_rates_hsn (hsn_code),
    KEY ix_tax_rates_effective (effective_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Accounts reference data
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS cash_accounts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    account_type ENUM('cash','bank','upi') NOT NULL DEFAULT 'cash',
    account_number VARCHAR(60) NULL,
    bank_name VARCHAR(120) NULL,
    branch VARCHAR(120) NULL,
    ifsc VARCHAR(30) NULL,
    opening_balance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    current_balance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cash_accounts_name (name),
    KEY ix_cash_accounts_type (account_type),
    CONSTRAINT fk_cash_accounts_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bank_accounts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    account_name VARCHAR(120) NOT NULL,
    bank_name VARCHAR(120) NOT NULL,
    account_number VARCHAR(60) NOT NULL,
    ifsc VARCHAR(30) NULL,
    branch VARCHAR(120) NULL,
    opening_balance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    current_balance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    cash_account_id INT UNSIGNED NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bank_accounts_number (account_number),
    KEY ix_bank_accounts_cash (cash_account_id),
    CONSTRAINT fk_bank_accounts_cash FOREIGN KEY (cash_account_id) REFERENCES cash_accounts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_methods (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(30) NOT NULL,
    name VARCHAR(80) NOT NULL,
    description VARCHAR(255) NULL,
    requires_reference TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payment_methods_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chart_of_accounts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(30) NOT NULL,
    name VARCHAR(150) NOT NULL,
    account_type ENUM('asset','liability','equity','income','expense') NOT NULL,
    parent_id INT UNSIGNED NULL,
    opening_balance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    current_balance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_chart_accounts_code (code),
    KEY ix_chart_accounts_parent (parent_id),
    KEY ix_chart_accounts_type (account_type),
    CONSTRAINT fk_chart_accounts_parent FOREIGN KEY (parent_id) REFERENCES chart_of_accounts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS expense_categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    parent_id INT UNSIGNED NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_expense_categories_name (name),
    KEY ix_expense_categories_parent (parent_id),
    CONSTRAINT fk_expense_categories_parent FOREIGN KEY (parent_id) REFERENCES expense_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Parties and products
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS customers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    phone VARCHAR(30) NULL,
    whatsapp_opt_in TINYINT(1) NOT NULL DEFAULT 1,
    email VARCHAR(150) NULL,
    address TEXT NULL,
    gstin VARCHAR(20) NULL,
    state VARCHAR(100) NULL,
    state_code VARCHAR(10) NULL,
    customer_type ENUM('retail','wholesale','both') NOT NULL DEFAULT 'retail',
    credit_limit DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    opening_balance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    balance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    reward_points INT UNSIGNED NOT NULL DEFAULT 0,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_customers_name (name),
    KEY ix_customers_phone (phone),
    KEY ix_customers_type (customer_type),
    KEY ix_customers_balance (balance),
    CONSTRAINT fk_customers_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS suppliers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    phone VARCHAR(30) NULL,
    whatsapp_opt_in TINYINT(1) NOT NULL DEFAULT 1,
    email VARCHAR(150) NULL,
    address TEXT NULL,
    gstin VARCHAR(20) NULL,
    state VARCHAR(100) NULL,
    state_code VARCHAR(10) NULL,
    city VARCHAR(120) NULL,
    pincode VARCHAR(20) NULL,
    opening_balance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    balance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_suppliers_phone (phone),
    KEY ix_suppliers_balance (balance),
    CONSTRAINT fk_suppliers_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(180) NOT NULL,
    sku VARCHAR(80) NULL,
    barcode VARCHAR(80) NULL,
    category_id INT UNSIGNED NULL,
    brand_id INT UNSIGNED NULL,
    country_origin VARCHAR(100) NULL,
    hsn_code VARCHAR(20) NULL,
    item_type VARCHAR(40) NOT NULL DEFAULT 'product',
    created_source VARCHAR(20) NOT NULL DEFAULT 'manual',
    allow_negative_stock TINYINT(1) NOT NULL DEFAULT 0,
    gst_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    base_unit_id INT UNSIGNED NOT NULL,
    purchase_price DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    retail_price DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    retail_price_manual TINYINT(1) NOT NULL DEFAULT 0,
    wholesale_price DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    mrp DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    min_stock DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    max_stock DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    stock_qty DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    image_path VARCHAR(255) NULL,
    label_discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    best_before DATE NULL,
    best_before_alert_days SMALLINT UNSIGNED NULL DEFAULT NULL,
    description TEXT NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_products_sku (sku),
    UNIQUE KEY uq_products_barcode (barcode),
    KEY ix_products_name (name),
    KEY ix_products_category (category_id),
    KEY ix_products_brand (brand_id),
    KEY ix_products_hsn (hsn_code),
    KEY ix_products_stock (stock_qty),
    KEY ix_products_status (status),
    CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
    CONSTRAINT fk_products_brand FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE SET NULL,
    CONSTRAINT fk_products_base_unit FOREIGN KEY (base_unit_id) REFERENCES units(id) ON DELETE RESTRICT,
    CONSTRAINT fk_products_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_units (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id INT UNSIGNED NOT NULL,
    unit_id INT UNSIGNED NOT NULL,
    conversion_factor DECIMAL(18,6) NOT NULL DEFAULT 1.000000,
    is_base TINYINT(1) NOT NULL DEFAULT 0,
    purchase_price DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    selling_price DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    barcode VARCHAR(80) NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_product_units (product_id, unit_id),
    UNIQUE KEY uq_product_units_barcode (barcode),
    KEY ix_product_units_unit (unit_id),
    CONSTRAINT fk_pu_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    CONSTRAINT fk_pu_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_wholesale_tiers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id INT UNSIGNED NOT NULL,
    unit_id INT UNSIGNED NOT NULL,
    min_qty DECIMAL(18,4) NOT NULL,
    price DECIMAL(18,2) NOT NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_product_wholesale_tier (product_id, unit_id, min_qty),
    KEY ix_pwt_product_status (product_id, status),
    KEY ix_pwt_lookup (product_id, unit_id, status, min_qty),
    CONSTRAINT fk_pwt_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    CONSTRAINT fk_pwt_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_prices (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    min_qty DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    price DECIMAL(18,2) NOT NULL,
    effective_from DATE NOT NULL,
    effective_to DATE NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_customer_prices (customer_id, product_id, effective_from, min_qty),
    KEY ix_customer_prices_product (product_id),
    CONSTRAINT fk_cp_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_cp_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Purchases (created before stock batches so batch rows can reference items)
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS purchases (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    purchase_no VARCHAR(50) NOT NULL,
    supplier_bill_no VARCHAR(100) NULL,
    supplier_id INT UNSIGNED NULL,
    purchase_date DATE NOT NULL,
    status ENUM('draft','received','cancelled','returned') NOT NULL DEFAULT 'draft',
    subtotal DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    discount_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    taxable_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    cgst_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    sgst_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    igst_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    freight DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    additional_charges DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    round_off DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    paid_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    balance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    payment_status ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
    place_of_supply VARCHAR(10) NULL,
    gst_mode ENUM('intra','inter','none') NOT NULL DEFAULT 'intra',
    notes TEXT NULL,
    supplier_bill_path VARCHAR(255) NULL,
    supplier_bill_name VARCHAR(255) NULL,
    supplier_bill_mime VARCHAR(100) NULL,
    supplier_bill_size INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    deleted_at DATETIME NULL DEFAULT NULL,
    deleted_by INT UNSIGNED NULL,
    delete_reason VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_purchases_number (purchase_no),
    KEY ix_purchases_date (purchase_date),
    KEY ix_purchases_status (status),
    KEY ix_purchases_supplier (supplier_id),
    KEY ix_purchases_deleted_at (deleted_at),
    CONSTRAINT fk_purchases_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
    CONSTRAINT fk_purchases_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_purchases_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    purchase_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    product_name VARCHAR(180) NOT NULL,
    sku VARCHAR(80) NULL,
    barcode VARCHAR(80) NULL,
    hsn_code VARCHAR(20) NULL,
    batch_no VARCHAR(80) NULL,
    expiry_date DATE NULL,
    unit_id INT UNSIGNED NULL,
    unit_name VARCHAR(60) NULL,
    conversion_factor DECIMAL(18,6) NOT NULL DEFAULT 1.000000,
    quantity DECIMAL(18,4) NOT NULL,
    base_quantity DECIMAL(18,4) NOT NULL,
    unit_price DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    discount_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    taxable_value DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    cgst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    cgst_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    sgst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    sgst_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    igst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    igst_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_purchase_items_purchase (purchase_id),
    KEY ix_purchase_items_product (product_id),
    KEY ix_purchase_items_batch (batch_no),
    KEY ix_purchase_items_expiry (expiry_date),
    CONSTRAINT fk_pi_purchase FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE CASCADE,
    CONSTRAINT fk_pi_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pi_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_orders (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_no VARCHAR(50) NOT NULL,
    supplier_id INT UNSIGNED NULL,
    order_date DATE NOT NULL,
    expected_date DATE NULL,
    status ENUM('draft','ordered','received','cancelled') NOT NULL DEFAULT 'draft',
    subtotal DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    notes TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_purchase_orders_number (order_no),
    KEY ix_purchase_orders_date (order_date),
    KEY ix_purchase_orders_status (status),
    KEY ix_purchase_orders_supplier (supplier_id),
    CONSTRAINT fk_purchase_orders_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
    CONSTRAINT fk_purchase_orders_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_order_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    purchase_order_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    product_name VARCHAR(180) NOT NULL,
    unit_id INT UNSIGNED NULL,
    quantity DECIMAL(18,4) NOT NULL,
    unit_price DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_purchase_order_items_order (purchase_order_id),
    KEY ix_purchase_order_items_product (product_id),
    CONSTRAINT fk_poi_order FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_poi_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    CONSTRAINT fk_poi_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_payments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    purchase_id INT UNSIGNED NOT NULL,
    account_id INT UNSIGNED NULL,
    payment_method VARCHAR(30) NOT NULL,
    amount DECIMAL(18,2) NOT NULL,
    reference_no VARCHAR(100) NULL,
    payment_date DATETIME NOT NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_purchase_payments_purchase (purchase_id),
    KEY ix_purchase_payments_date (payment_date),
    CONSTRAINT fk_pp_purchase FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE CASCADE,
    CONSTRAINT fk_pp_account FOREIGN KEY (account_id) REFERENCES cash_accounts(id) ON DELETE SET NULL,
    CONSTRAINT fk_pp_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_returns (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    return_no VARCHAR(50) NOT NULL,
    purchase_id INT UNSIGNED NOT NULL,
    supplier_id INT UNSIGNED NULL,
    return_date DATE NOT NULL,
    reason VARCHAR(255) NULL,
    total DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    refund_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    status ENUM('draft','completed','cancelled') NOT NULL DEFAULT 'draft',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_purchase_returns_number (return_no),
    KEY ix_purchase_returns_purchase (purchase_id),
    KEY ix_purchase_returns_supplier (supplier_id),
    CONSTRAINT fk_pr_purchase FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pr_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
    CONSTRAINT fk_pr_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_return_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    purchase_return_id INT UNSIGNED NOT NULL,
    purchase_item_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    quantity DECIMAL(18,4) NOT NULL,
    base_quantity DECIMAL(18,4) NOT NULL,
    unit_price DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    tax_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (id),
    KEY ix_pri_return (purchase_return_id),
    KEY ix_pri_item (purchase_item_id),
    KEY ix_pri_product (product_id),
    CONSTRAINT fk_pri_return FOREIGN KEY (purchase_return_id) REFERENCES purchase_returns(id) ON DELETE CASCADE,
    CONSTRAINT fk_pri_item FOREIGN KEY (purchase_item_id) REFERENCES purchase_items(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pri_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS debit_notes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    note_no VARCHAR(50) NOT NULL,
    supplier_id INT UNSIGNED NULL,
    purchase_id INT UNSIGNED NULL,
    note_date DATE NOT NULL,
    amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    reason VARCHAR(255) NULL,
    status ENUM('draft','issued','cancelled') NOT NULL DEFAULT 'draft',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_debit_notes_number (note_no),
    KEY ix_debit_notes_supplier (supplier_id),
    CONSTRAINT fk_dn_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
    CONSTRAINT fk_dn_purchase FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE SET NULL,
    CONSTRAINT fk_dn_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS debit_note_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    debit_note_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NULL,
    description VARCHAR(255) NOT NULL,
    quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (id),
    KEY ix_dni_note (debit_note_id),
    CONSTRAINT fk_dni_note FOREIGN KEY (debit_note_id) REFERENCES debit_notes(id) ON DELETE CASCADE,
    CONSTRAINT fk_dni_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Inventory
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS stock_batches (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id INT UNSIGNED NOT NULL,
    batch_no VARCHAR(80) NOT NULL,
    purchase_item_id INT UNSIGNED NULL,
    expiry_date DATE NULL,
    received_date DATE NOT NULL,
    initial_quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    purchase_price DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    location VARCHAR(120) NOT NULL DEFAULT 'Main Store',
    pack_unit_id INT UNSIGNED NULL COMMENT 'Set for packed stock batches created by a packing record',
    status ENUM('active','expired','exhausted','damaged','negative') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_batches_product (product_id),
    KEY ix_batches_batch_no (batch_no),
    KEY ix_batches_expiry (expiry_date),
    KEY ix_batches_status (status),
    KEY ix_batches_location (location),
    KEY ix_batches_pack_unit (pack_unit_id),
    KEY ix_batches_purchase_item (purchase_item_id),
    CONSTRAINT fk_batches_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    CONSTRAINT fk_batches_pack_unit FOREIGN KEY (pack_unit_id) REFERENCES units(id) ON DELETE SET NULL,
    CONSTRAINT fk_batches_purchase_item FOREIGN KEY (purchase_item_id) REFERENCES purchase_items(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_movements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id INT UNSIGNED NOT NULL,
    batch_id INT UNSIGNED NULL,
    movement_type ENUM(
        'opening','purchase_add','sale_deduct','purchase_return_deduct',
        'sale_return_add','adjustment_add','adjustment_deduct',
        'damage_deduct','wastage_deduct','transfer_in','transfer_out',
        'correction_add','correction_deduct'
    ) NOT NULL,
    quantity DECIMAL(18,4) NOT NULL COMMENT 'Signed: positive inward, negative outward',
    balance_after DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    unit_cost DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    reference_type VARCHAR(50) NULL,
    reference_id VARCHAR(80) NULL,
    movement_date DATETIME NOT NULL,
    created_by INT UNSIGNED NULL,
    notes TEXT NULL,
    status ENUM('posted','cancelled') NOT NULL DEFAULT 'posted',
    cancelled_at DATETIME NULL DEFAULT NULL,
    cancelled_by INT UNSIGNED NULL,
    cancel_reason VARCHAR(255) NULL,
    reversal_of_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    updated_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY ix_movements_product (product_id),
    KEY ix_movements_batch (batch_id),
    KEY ix_movements_type (movement_type),
    KEY ix_movements_date (movement_date),
    KEY ix_movements_reference (reference_type, reference_id),
    KEY ix_movements_status (status),
    KEY ix_movements_reversal (reversal_of_id),
    CONSTRAINT fk_movements_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    CONSTRAINT fk_movements_batch FOREIGN KEY (batch_id) REFERENCES stock_batches(id) ON DELETE SET NULL,
    CONSTRAINT fk_movements_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_movements_cancelled_by FOREIGN KEY (cancelled_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_movements_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_movements_reversal FOREIGN KEY (reversal_of_id) REFERENCES stock_movements(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_adjustments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    adjustment_no VARCHAR(50) NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    batch_id INT UNSIGNED NULL,
    adjustment_type ENUM('add','deduct','wastage') NOT NULL,
    quantity DECIMAL(18,4) NOT NULL COMMENT 'Quantity as entered in the selected unit',
    unit_id INT UNSIGNED NULL,
    conversion_factor DECIMAL(18,6) NOT NULL DEFAULT 1.000000,
    base_quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000 COMMENT 'Actual base-unit stock effect',
    reason VARCHAR(255) NOT NULL,
    adjustment_date DATE NOT NULL,
    status ENUM('draft','completed','cancelled') NOT NULL DEFAULT 'completed',
    cancelled_at DATETIME NULL DEFAULT NULL,
    cancelled_by INT UNSIGNED NULL,
    delete_reason VARCHAR(255) NULL,
    movement_id BIGINT UNSIGNED NULL,
    adjusted_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    updated_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_stock_adjustments_number (adjustment_no),
    KEY ix_adjustments_product (product_id),
    KEY ix_adjustments_date (adjustment_date),
    KEY ix_adjustments_status (status),
    KEY ix_adjustments_type (adjustment_type),
    CONSTRAINT fk_adjustments_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    CONSTRAINT fk_adjustments_batch FOREIGN KEY (batch_id) REFERENCES stock_batches(id) ON DELETE SET NULL,
    CONSTRAINT fk_adjustments_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE SET NULL,
    CONSTRAINT fk_adjustments_user FOREIGN KEY (adjusted_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_adjustments_movement FOREIGN KEY (movement_id) REFERENCES stock_movements(id) ON DELETE SET NULL,
    CONSTRAINT fk_adjustments_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_transfers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    transfer_no VARCHAR(50) NOT NULL,
    from_location VARCHAR(120) NOT NULL,
    to_location VARCHAR(120) NOT NULL,
    transfer_date DATE NOT NULL,
    status ENUM('draft','completed','cancelled') NOT NULL DEFAULT 'draft',
    transfer_type ENUM('transfer','packing') NOT NULL DEFAULT 'transfer',
    cancelled_at DATETIME NULL DEFAULT NULL,
    cancelled_by INT UNSIGNED NULL,
    delete_reason VARCHAR(255) NULL,
    notes TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    updated_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_stock_transfers_number (transfer_no),
    KEY ix_transfers_date (transfer_date),
    KEY ix_transfers_status (status),
    KEY ix_transfers_type (transfer_type),
    CONSTRAINT fk_transfers_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_transfers_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_transfer_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    transfer_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    unit_id INT UNSIGNED NULL,
    conversion_factor DECIMAL(18,6) NOT NULL DEFAULT 1.000000,
    batch_id INT UNSIGNED NULL,
    quantity DECIMAL(18,4) NOT NULL,
    base_quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    cancelled_at DATETIME NULL DEFAULT NULL,
    explicit_batch TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY ix_transfer_items_transfer (transfer_id),
    KEY ix_transfer_items_product (product_id),
    KEY ix_transfer_items_cancelled (cancelled_at),
    CONSTRAINT fk_ti_transfer FOREIGN KEY (transfer_id) REFERENCES stock_transfers(id) ON DELETE CASCADE,
    CONSTRAINT fk_ti_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ti_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE SET NULL,
    CONSTRAINT fk_ti_batch FOREIGN KEY (batch_id) REFERENCES stock_batches(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_transfer_allocations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    transfer_item_id INT UNSIGNED NOT NULL,
    batch_id INT UNSIGNED NOT NULL,
    destination_batch_id INT UNSIGNED NULL,
    out_movement_id BIGINT UNSIGNED NULL,
    in_movement_id BIGINT UNSIGNED NULL,
    quantity DECIMAL(18,4) NOT NULL,
    status ENUM('posted','cancelled') NOT NULL DEFAULT 'posted',
    cancelled_at DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY ix_sta_item (transfer_item_id),
    KEY ix_sta_batch (batch_id),
    KEY ix_sta_status (status),
    CONSTRAINT fk_sta_item FOREIGN KEY (transfer_item_id) REFERENCES stock_transfer_items(id) ON DELETE CASCADE,
    CONSTRAINT fk_sta_batch FOREIGN KEY (batch_id) REFERENCES stock_batches(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sta_destination_batch FOREIGN KEY (destination_batch_id) REFERENCES stock_batches(id) ON DELETE SET NULL,
    CONSTRAINT fk_sta_out_movement FOREIGN KEY (out_movement_id) REFERENCES stock_movements(id) ON DELETE SET NULL,
    CONSTRAINT fk_sta_in_movement FOREIGN KEY (in_movement_id) REFERENCES stock_movements(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Sales
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS sales (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    invoice_no VARCHAR(50) NOT NULL,
    sale_date DATETIME NOT NULL,
    customer_id INT UNSIGNED NULL,
    customer_name VARCHAR(150) NULL,
    customer_phone VARCHAR(30) NULL,
    sale_type ENUM('retail','wholesale') NOT NULL DEFAULT 'retail',
    status ENUM('held','completed','cancelled','returned') NOT NULL DEFAULT 'held',
    subtotal DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    discount_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    taxable_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    cgst_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    sgst_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    igst_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    round_off DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    reward_points_earned INT UNSIGNED NOT NULL DEFAULT 0,
    total DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    paid_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    balance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    payment_status ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
    gst_mode ENUM('intra','inter','none') NOT NULL DEFAULT 'intra',
    place_of_supply VARCHAR(10) NULL,
    notes TEXT NULL,
    cancelled_reason VARCHAR(255) NULL,
    user_id INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    deleted_at DATETIME NULL DEFAULT NULL,
    deleted_by INT UNSIGNED NULL,
    delete_reason VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sales_invoice_no (invoice_no),
    KEY ix_sales_date (sale_date),
    KEY ix_sales_status (status),
    KEY ix_sales_type (sale_type),
    KEY ix_sales_customer (customer_id),
    KEY ix_sales_customer_name (customer_name),
    KEY ix_sales_customer_phone (customer_phone),
    KEY ix_sales_payment_status (payment_status),
    KEY ix_sales_deleted_at (deleted_at),
    CONSTRAINT fk_sales_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    CONSTRAINT fk_sales_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_sales_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_sales_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sale_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sale_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NULL,
    batch_id INT UNSIGNED NULL,
    unit_id INT UNSIGNED NULL,
    conversion_factor DECIMAL(18,6) NOT NULL DEFAULT 1.000000,
    product_name VARCHAR(180) NOT NULL,
    sku VARCHAR(80) NULL,
    barcode VARCHAR(80) NULL,
    hsn_code VARCHAR(20) NULL,
    unit_name VARCHAR(60) NULL,
    quantity DECIMAL(18,4) NOT NULL,
    base_quantity DECIMAL(18,4) NOT NULL,
    unit_price DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    cost_price DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    discount_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    taxable_value DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    cgst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    cgst_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    sgst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    sgst_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    igst_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    igst_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    batch_no VARCHAR(80) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_sale_items_sale (sale_id),
    KEY ix_sale_items_product (product_id),
    KEY ix_sale_items_batch (batch_id),
    KEY ix_sale_items_unit (unit_id),
    KEY ix_sale_items_hsn (hsn_code),
    KEY ix_sale_items_name (product_name),
    CONSTRAINT fk_si_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
    CONSTRAINT fk_si_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    CONSTRAINT fk_si_batch FOREIGN KEY (batch_id) REFERENCES stock_batches(id) ON DELETE SET NULL,
    CONSTRAINT fk_si_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sale_stock_allocations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sale_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    batch_id INT UNSIGNED NOT NULL,
    quantity DECIMAL(18,4) NOT NULL COMMENT 'Signed stock-batch change: negative deduction, negative shortfall',
    unit_cost DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_ssa_sale (sale_id),
    KEY ix_ssa_product (product_id),
    KEY ix_ssa_batch (batch_id),
    CONSTRAINT fk_ssa_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
    CONSTRAINT fk_ssa_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ssa_batch FOREIGN KEY (batch_id) REFERENCES stock_batches(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sale_payments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    sale_id INT UNSIGNED NOT NULL,
    account_id INT UNSIGNED NULL,
    payment_method VARCHAR(30) NOT NULL,
    amount DECIMAL(18,2) NOT NULL,
    reference_no VARCHAR(100) NULL,
    paid_at DATETIME NOT NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_sale_payments_sale (sale_id),
    KEY ix_sale_payments_method (payment_method),
    KEY ix_sale_payments_date (paid_at),
    CONSTRAINT fk_sp_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
    CONSTRAINT fk_sp_account FOREIGN KEY (account_id) REFERENCES cash_accounts(id) ON DELETE SET NULL,
    CONSTRAINT fk_sp_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sales_returns (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    return_no VARCHAR(50) NOT NULL,
    sale_id INT UNSIGNED NOT NULL,
    customer_id INT UNSIGNED NULL,
    return_date DATE NOT NULL,
    reason VARCHAR(255) NULL,
    total DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    refund_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    status ENUM('draft','completed','cancelled') NOT NULL DEFAULT 'draft',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sales_returns_number (return_no),
    KEY ix_sales_returns_sale (sale_id),
    KEY ix_sales_returns_customer (customer_id),
    KEY ix_sales_returns_date (return_date),
    CONSTRAINT fk_sr_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sr_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    CONSTRAINT fk_sr_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sales_return_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    sales_return_id INT UNSIGNED NOT NULL,
    sale_item_id BIGINT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    quantity DECIMAL(18,4) NOT NULL,
    base_quantity DECIMAL(18,4) NOT NULL,
    unit_price DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    tax_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (id),
    KEY ix_sri_return (sales_return_id),
    KEY ix_sri_item (sale_item_id),
    KEY ix_sri_product (product_id),
    CONSTRAINT fk_sri_return FOREIGN KEY (sales_return_id) REFERENCES sales_returns(id) ON DELETE CASCADE,
    CONSTRAINT fk_sri_item FOREIGN KEY (sale_item_id) REFERENCES sale_items(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sri_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS credit_notes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    note_no VARCHAR(50) NOT NULL,
    customer_id INT UNSIGNED NULL,
    sale_id INT UNSIGNED NULL,
    note_date DATE NOT NULL,
    amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    reason VARCHAR(255) NULL,
    status ENUM('draft','issued','cancelled') NOT NULL DEFAULT 'draft',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_credit_notes_number (note_no),
    KEY ix_credit_notes_customer (customer_id),
    CONSTRAINT fk_cn_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    CONSTRAINT fk_cn_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE SET NULL,
    CONSTRAINT fk_cn_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS credit_note_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    credit_note_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NULL,
    description VARCHAR(255) NOT NULL,
    quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (id),
    KEY ix_cni_note (credit_note_id),
    CONSTRAINT fk_cni_note FOREIGN KEY (credit_note_id) REFERENCES credit_notes(id) ON DELETE CASCADE,
    CONSTRAINT fk_cni_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Quotations
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS quotations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    sale_id INT UNSIGNED NULL,
    quotation_no VARCHAR(50) NOT NULL,
    quotation_date DATE NOT NULL,
    expiry_date DATE NULL,
    customer_id INT UNSIGNED NULL,
    status ENUM('draft','sent','accepted','rejected','converted','cancelled') NOT NULL DEFAULT 'draft',
    subtotal DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    discount_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    taxable_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    cgst_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    sgst_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    igst_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    notes TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_quotations_number (quotation_no),
    KEY ix_quotations_date (quotation_date),
    KEY ix_quotations_customer (customer_id),
    KEY ix_quotations_status (status),
    KEY ix_quotations_sale (sale_id),
    CONSTRAINT fk_quotations_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    CONSTRAINT fk_quotations_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE SET NULL,
    CONSTRAINT fk_quotations_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS quotation_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    quotation_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NULL,
    product_name VARCHAR(180) NOT NULL,
    hsn_code VARCHAR(20) NULL,
    quantity DECIMAL(18,4) NOT NULL,
    unit_name VARCHAR(60) NULL,
    unit_price DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    discount_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    taxable_value DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    tax_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (id),
    KEY ix_quotation_items_quotation (quotation_id),
    KEY ix_quotation_items_product (product_id),
    CONSTRAINT fk_qi_quotation FOREIGN KEY (quotation_id) REFERENCES quotations(id) ON DELETE CASCADE,
    CONSTRAINT fk_qi_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Expenses, income and double-entry accounting
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS expenses (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    expense_no VARCHAR(50) NOT NULL,
    expense_date DATE NOT NULL,
    category_id INT UNSIGNED NULL,
    amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    gst_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    payment_method VARCHAR(30) NULL,
    account_id INT UNSIGNED NULL,
    supplier_id INT UNSIGNED NULL,
    description VARCHAR(255) NULL,
    status ENUM('draft','posted','cancelled') NOT NULL DEFAULT 'posted',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_expenses_number (expense_no),
    KEY ix_expenses_date (expense_date),
    KEY ix_expenses_category (category_id),
    KEY ix_expenses_account (account_id),
    KEY ix_expenses_status (status),
    CONSTRAINT fk_expenses_category FOREIGN KEY (category_id) REFERENCES expense_categories(id) ON DELETE SET NULL,
    CONSTRAINT fk_expenses_account FOREIGN KEY (account_id) REFERENCES cash_accounts(id) ON DELETE SET NULL,
    CONSTRAINT fk_expenses_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
    CONSTRAINT fk_expenses_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS income (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    income_no VARCHAR(50) NOT NULL,
    income_date DATE NOT NULL,
    source VARCHAR(120) NOT NULL,
    amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    payment_method VARCHAR(30) NULL,
    account_id INT UNSIGNED NULL,
    customer_id INT UNSIGNED NULL,
    description VARCHAR(255) NULL,
    status ENUM('draft','posted','cancelled') NOT NULL DEFAULT 'posted',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_income_number (income_no),
    KEY ix_income_date (income_date),
    KEY ix_income_account (account_id),
    CONSTRAINT fk_income_account FOREIGN KEY (account_id) REFERENCES cash_accounts(id) ON DELETE SET NULL,
    CONSTRAINT fk_income_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    CONSTRAINT fk_income_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cash_transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    account_id INT UNSIGNED NOT NULL,
    transaction_date DATETIME NOT NULL,
    direction ENUM('in','out') NOT NULL,
    amount DECIMAL(18,2) NOT NULL,
    reference_type VARCHAR(50) NULL,
    reference_id VARCHAR(80) NULL,
    description VARCHAR(255) NULL,
    balance_after DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_cash_transactions_account (account_id),
    KEY ix_cash_transactions_date (transaction_date),
    KEY ix_cash_transactions_reference (reference_type, reference_id),
    KEY ix_cash_transactions_direction (direction),
    CONSTRAINT fk_cash_transactions_account FOREIGN KEY (account_id) REFERENCES cash_accounts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_transactions_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS journal_entries (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    entry_no VARCHAR(50) NOT NULL,
    entry_date DATE NOT NULL,
    reference_type VARCHAR(50) NULL,
    reference_id VARCHAR(80) NULL,
    description VARCHAR(255) NULL,
    total_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    status ENUM('draft','posted','cancelled') NOT NULL DEFAULT 'posted',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_journal_entries_number (entry_no),
    KEY ix_journal_entries_date (entry_date),
    KEY ix_journal_entries_reference (reference_type, reference_id),
    KEY ix_journal_entries_status (status),
    CONSTRAINT fk_journal_entries_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS journal_entry_lines (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    journal_entry_id INT UNSIGNED NOT NULL,
    account_id INT UNSIGNED NOT NULL,
    debit DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    credit DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    description VARCHAR(255) NULL,
    PRIMARY KEY (id),
    KEY ix_journal_lines_entry (journal_entry_id),
    KEY ix_journal_lines_account (account_id),
    CONSTRAINT fk_journal_lines_entry FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id) ON DELETE CASCADE,
    CONSTRAINT fk_journal_lines_account FOREIGN KEY (account_id) REFERENCES chart_of_accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Staff
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS employees (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    employee_code VARCHAR(50) NOT NULL,
    user_id INT UNSIGNED NULL,
    name VARCHAR(150) NOT NULL,
    phone VARCHAR(30) NULL,
    email VARCHAR(150) NULL,
    address TEXT NULL,
    designation VARCHAR(100) NULL,
    department VARCHAR(100) NULL,
    joining_date DATE NULL,
    salary_monthly DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_employees_code (employee_code),
    UNIQUE KEY uq_employees_user (user_id),
    KEY ix_employees_status (status),
    CONSTRAINT fk_employees_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    employee_id INT UNSIGNED NOT NULL,
    attendance_date DATE NOT NULL,
    status ENUM('present','absent','leave','half_day') NOT NULL DEFAULT 'present',
    check_in TIME NULL,
    check_out TIME NULL,
    overtime_hours DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    notes VARCHAR(255) NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_attendance (employee_id, attendance_date),
    KEY ix_attendance_date (attendance_date),
    KEY ix_attendance_status (status),
    CONSTRAINT fk_attendance_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT fk_attendance_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salaries (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    employee_id INT UNSIGNED NOT NULL,
    month_year DATE NOT NULL,
    basic DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    allowance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    deduction DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    net_salary DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    payment_date DATE NULL,
    payment_method VARCHAR(30) NULL,
    status ENUM('pending','paid') NOT NULL DEFAULT 'pending',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_salaries (employee_id, month_year),
    KEY ix_salaries_status (status),
    CONSTRAINT fk_salaries_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT fk_salaries_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- System
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NULL,
    action VARCHAR(80) NOT NULL,
    module VARCHAR(80) NOT NULL,
    reference_id VARCHAR(80) NULL,
    details TEXT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_audit_logs_user (user_id),
    KEY ix_audit_logs_action (action),
    KEY ix_audit_logs_module (module),
    KEY ix_audit_logs_created (created_at),
    CONSTRAINT fk_audit_logs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS whatsapp_messages (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    direction ENUM('outbound','inbound') NOT NULL DEFAULT 'outbound',
    recipient VARCHAR(20) NOT NULL,
    reference_type ENUM('sale','purchase','offer','test','status') NOT NULL,
    reference_id INT UNSIGNED NOT NULL DEFAULT 0,
    customer_id INT UNSIGNED NULL,
    supplier_id INT UNSIGNED NULL,
    template_name VARCHAR(100) NOT NULL DEFAULT '',
    message_id VARCHAR(150) NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'queued',
    error_message TEXT NULL,
    request_payload TEXT NULL,
    response_payload TEXT NULL,
    sent_by INT UNSIGNED NULL,
    sent_at DATETIME NOT NULL,
    status_updated_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY ix_whatsapp_messages_message_id (message_id),
    KEY ix_whatsapp_messages_recipient (recipient),
    KEY ix_whatsapp_messages_reference (reference_type, reference_id),
    KEY ix_whatsapp_messages_status (status),
    KEY ix_whatsapp_messages_sent_at (sent_at),
    KEY fk_whatsapp_messages_sender (sent_by),
    CONSTRAINT fk_whatsapp_messages_sender FOREIGN KEY (sent_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS backups (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    filename VARCHAR(180) NOT NULL,
    file_path TEXT NOT NULL,
    size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
    checksum VARCHAR(128) NULL,
    backup_type ENUM('manual','auto') NOT NULL DEFAULT 'manual',
    status ENUM('created','verified','failed','restored') NOT NULL DEFAULT 'created',
    notes TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    restored_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_backups_filename (filename),
    KEY ix_backups_created (created_at),
    KEY ix_backups_status (status),
    CONSTRAINT fk_backups_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reward_claims (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    claim_no VARCHAR(50) NOT NULL,
    customer_id INT UNSIGNED NOT NULL,
    points INT UNSIGNED NOT NULL,
    claim_date DATE NOT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    approved_points INT UNSIGNED NULL,
    approved_by INT UNSIGNED NULL,
    approved_at DATETIME NULL,
    rejection_reason VARCHAR(255) NULL,
    notes TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reward_claims_number (claim_no),
    KEY ix_reward_claims_customer (customer_id),
    KEY ix_reward_claims_status (status),
    CONSTRAINT fk_reward_claims_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reward_points_ledger (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id INT UNSIGNED NOT NULL,
    sale_id INT UNSIGNED NULL,
    claim_id INT UNSIGNED NULL,
    type ENUM('earn','adjust','claim','expire') NOT NULL,
    points INT NOT NULL,
    description VARCHAR(255) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_reward_ledger_customer (customer_id),
    KEY ix_reward_ledger_sale (sale_id),
    KEY ix_reward_ledger_claim (claim_id),
    KEY ix_reward_ledger_type (type),
    CONSTRAINT fk_reward_ledger_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_reward_ledger_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE RESTRICT,
    CONSTRAINT fk_reward_ledger_claim FOREIGN KEY (claim_id) REFERENCES reward_claims(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Phase 11: hub and branch operations.
-- Safe on a fresh or already upgraded database, and safe to run more than once.

CREATE TABLE IF NOT EXISTS locations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    code VARCHAR(30) NOT NULL,
    type ENUM('hub','branch','internal') NOT NULL DEFAULT 'branch',
    address VARCHAR(255) NULL,
    phone VARCHAR(30) NULL,
    gstin VARCHAR(20) NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_locations_code (code),
    UNIQUE KEY uq_locations_name (name),
    KEY ix_locations_type (type),
    KEY ix_locations_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS branch_support_sessions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    hub_user_id INT UNSIGNED NOT NULL,
    location_id INT UNSIGNED NOT NULL,
    reason VARCHAR(255) NOT NULL,
    started_at DATETIME NOT NULL,
    ended_at DATETIME NULL DEFAULT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    PRIMARY KEY (id),
    KEY ix_support_hub_user (hub_user_id),
    KEY ix_support_location (location_id),
    KEY ix_support_dates (started_at, ended_at),
    CONSTRAINT fk_support_hub_user FOREIGN KEY (hub_user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_support_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS branch_transfers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    transfer_no VARCHAR(50) NOT NULL,
    from_location_id INT UNSIGNED NOT NULL,
    to_location_id INT UNSIGNED NOT NULL,
    transfer_date DATE NOT NULL,
    status ENUM('dispatched','received','cancelled') NOT NULL DEFAULT 'dispatched',
    notes TEXT NULL,
    dispatch_stock_transfer_id INT UNSIGNED NULL,
    receive_stock_transfer_id INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    received_by INT UNSIGNED NULL,
    received_at DATETIME NULL DEFAULT NULL,
    cancelled_at DATETIME NULL DEFAULT NULL,
    cancelled_by INT UNSIGNED NULL,
    cancel_reason VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_branch_transfers_number (transfer_no),
    KEY ix_branch_transfers_from (from_location_id),
    KEY ix_branch_transfers_to (to_location_id),
    KEY ix_branch_transfers_date (transfer_date),
    KEY ix_branch_transfers_status (status),
    CONSTRAINT fk_branch_transfers_from FOREIGN KEY (from_location_id) REFERENCES locations(id) ON DELETE RESTRICT,
    CONSTRAINT fk_branch_transfers_to FOREIGN KEY (to_location_id) REFERENCES locations(id) ON DELETE RESTRICT,
    CONSTRAINT fk_branch_transfers_dispatch FOREIGN KEY (dispatch_stock_transfer_id) REFERENCES stock_transfers(id) ON DELETE SET NULL,
    CONSTRAINT fk_branch_transfers_receive FOREIGN KEY (receive_stock_transfer_id) REFERENCES stock_transfers(id) ON DELETE SET NULL,
    CONSTRAINT fk_branch_transfers_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_branch_transfers_receiver FOREIGN KEY (received_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_branch_transfers_cancelled_by FOREIGN KEY (cancelled_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Location assigned to a login. NULL means the head office / hub.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE users ADD COLUMN location_id INT UNSIGNED NULL AFTER role_id',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'location_id'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'CREATE INDEX ix_users_location ON users (location_id)',
        'SELECT 1')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'ix_users_location'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE users ADD CONSTRAINT fk_users_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL',
        'SELECT 1')
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND CONSTRAINT_NAME = 'fk_users_location'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Audit rows record which branch was active when the action happened.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE audit_logs ADD COLUMN location_id INT UNSIGNED NULL AFTER user_id',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'audit_logs' AND COLUMN_NAME = 'location_id'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'CREATE INDEX ix_audit_logs_location ON audit_logs (location_id)',
        'SELECT 1')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'audit_logs' AND INDEX_NAME = 'ix_audit_logs_location'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Transaction location tags allow branch review and branch-scoped lists.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE sales ADD COLUMN location VARCHAR(120) NULL AFTER user_id',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales' AND COLUMN_NAME = 'location'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE purchases ADD COLUMN location VARCHAR(120) NULL AFTER created_by',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchases' AND COLUMN_NAME = 'location'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE expenses ADD COLUMN location VARCHAR(120) NULL AFTER created_by',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND COLUMN_NAME = 'location'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE income ADD COLUMN location VARCHAR(120) NULL AFTER created_by',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'income' AND COLUMN_NAME = 'location'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE sales SET location = 'Main Store' WHERE location IS NULL OR location = '';
UPDATE purchases SET location = 'Main Store' WHERE location IS NULL OR location = '';
UPDATE expenses SET location = 'Main Store' WHERE location IS NULL OR location = '';
UPDATE income SET location = 'Main Store' WHERE location IS NULL OR location = '';

SET @sql = (
    SELECT IF(COUNT(*) = 0, 'CREATE INDEX ix_sales_location ON sales (location)', 'SELECT 1')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales' AND INDEX_NAME = 'ix_sales_location'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0, 'CREATE INDEX ix_purchases_location ON purchases (location)', 'SELECT 1')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchases' AND INDEX_NAME = 'ix_purchases_location'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0, 'CREATE INDEX ix_expenses_location ON expenses (location)', 'SELECT 1')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND INDEX_NAME = 'ix_expenses_location'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0, 'CREATE INDEX ix_income_location ON income (location)', 'SELECT 1')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'income' AND INDEX_NAME = 'ix_income_location'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Hub and internal locations. 'Main Store' is the hub's operational stock name,
-- so existing stock batches remain valid without a data rewrite.
INSERT IGNORE INTO locations (id, name, code, type, status) VALUES
    (1, 'Main Store', 'HUB', 'hub', 1),
    (2, 'Packed Stock', 'PACKED', 'internal', 1),
    (3, 'In Transit', 'TRANSIT', 'internal', 1),
    (4, 'Bangalore Branch', 'BLR', 'branch', 1),
    (5, 'Mysore Branch', 'MYS', 'branch', 1);

-- Permissions and branch-specific roles.
INSERT IGNORE INTO permissions (id, name, module, description) VALUES
    (87, 'branch.view',             'branches', 'View branch workspace and branch list'),
    (88, 'branch.review',           'branches', 'Review branch stock and transactions'),
    (89, 'branch.transfer',         'branches', 'Dispatch and receive branch stock transfers'),
    (90, 'branch.support',          'branches', 'Enter a branch through audited remote support'),
    (91, 'branch.users',            'branches', 'Manage users inside the assigned branch'),
    (92, 'branch.locations.edit',   'branches', 'Create and edit hub/branch locations'),
    (93, 'branch.accounts.view',    'branches', 'Review branch cash, bank and outstanding accounts'),
    (96, 'users.multilogin.approve', 'users', 'Approve simultaneous logins for individual users'),
    (97, 'financial_year.change',   'settings', 'Change the active financial year and carry forward opening balances');

INSERT IGNORE INTO roles (id, name, description, is_system) VALUES
    (6, 'Branch Admin',      'Manages one branch: staff, stock receipts, billing and branch review', 1),
    (7, 'Branch Billing',    'Creates bills, prints invoices and records customer payments at a branch', 1),
    (8, 'Branch Inventory',  'Receives stock, manages products, batches, packing and wastage at a branch', 1),
    (9, 'Branch Accountant', 'Reviews branch accounts, expenses,income,ledgers and reports', 1);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions WHERE name IN ('users.multilogin.approve', 'financial_year.change');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 2, id FROM permissions WHERE name IN (
    'branch.view','branch.review','branch.transfer','branch.support','branch.accounts.view'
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


SET FOREIGN_KEY_CHECKS = 1;
