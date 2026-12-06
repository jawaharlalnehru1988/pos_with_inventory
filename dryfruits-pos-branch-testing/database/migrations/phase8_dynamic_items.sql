-- Phase 8 upgrade: dynamic item creation, unit pricing and invoice snapshots.
-- Safe to run on a fresh or already upgraded database, and safe to run twice.

-- Products gain item type, source and an explicit negative-stock switch. Sales-created
-- products start with the switch off (default 0); an administrator can turn it on
-- from Products. Manually created items get an explicit value from the application.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE products ADD COLUMN item_type VARCHAR(40) NOT NULL DEFAULT ''product'' AFTER hsn_code',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'item_type'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE products ADD COLUMN created_source VARCHAR(20) NOT NULL DEFAULT ''manual'' AFTER item_type',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'created_source'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE products ADD COLUMN allow_negative_stock TINYINT(1) NOT NULL DEFAULT 0 AFTER created_source',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'allow_negative_stock'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Purchase lines snapshot the identity and conversion used at the time of billing.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE purchase_items ADD COLUMN sku VARCHAR(80) NULL AFTER product_name',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_items' AND COLUMN_NAME = 'sku'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE purchase_items ADD COLUMN barcode VARCHAR(80) NULL AFTER sku',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_items' AND COLUMN_NAME = 'barcode'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE purchase_items ADD COLUMN unit_name VARCHAR(60) NULL AFTER unit_id',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_items' AND COLUMN_NAME = 'unit_name'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE purchase_items ADD COLUMN conversion_factor DECIMAL(18,6) NOT NULL DEFAULT 1.000000 AFTER unit_name',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_items' AND COLUMN_NAME = 'conversion_factor'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Sale lines already snapshot identity and price; keep the conversion immutable too.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE sale_items ADD COLUMN conversion_factor DECIMAL(18,6) NOT NULL DEFAULT 1.000000 AFTER unit_id',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sale_items' AND COLUMN_NAME = 'conversion_factor'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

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

INSERT IGNORE INTO settings (setting_key, setting_value, group_name, description) VALUES
    ('sku_prefix', 'SKU', 'inventory', 'Prefix for automatically generated item SKUs'),
    ('sku_duplicate_action', 'reject', 'inventory', 'reject or auto when a duplicate SKU is entered'),
    ('barcode_duplicate_action', 'reject', 'inventory', 'reject or auto when a duplicate barcode is entered');

-- Billing Staff may create a missing item from a bill, but price edits still need
-- products.edit. No new permission is introduced by this feature.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 3, id FROM permissions WHERE name = 'products.create';
