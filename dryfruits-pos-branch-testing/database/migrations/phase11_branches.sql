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
    (93, 'branch.accounts.view',    'branches', 'Review branch cash, bank and outstanding accounts');

INSERT IGNORE INTO roles (id, name, description, is_system) VALUES
    (6, 'Branch Admin',      'Manages one branch: staff, stock receipts, billing and branch review', 1),
    (7, 'Branch Billing',    'Creates bills, prints invoices and records customer payments at a branch', 1),
    (8, 'Branch Inventory',  'Receives stock, manages products, batches, packing and wastage at a branch', 1),
    (9, 'Branch Accountant', 'Reviews branch accounts, expenses,income,ledgers and reports', 1);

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
