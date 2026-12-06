-- Packing and wastage: convert additional/pack units into base stock safely.
-- Safe to run on a fresh or already upgraded database, and safe to run twice.

INSERT IGNORE INTO settings (setting_key, setting_value, group_name, description) VALUES
    ('wastage_prefix', 'WST', 'inventory', 'Stock wastage number prefix'),
    ('packing_prefix', 'PCK', 'inventory', 'Stock packing number prefix');

-- Packed batches remember which sellable pack unit they were created for.
-- Bulk batches keep this NULL, so POS can consume matching packed stock first.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_batches ADD COLUMN pack_unit_id INT UNSIGNED NULL AFTER location',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_batches' AND COLUMN_NAME = 'pack_unit_id'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'CREATE INDEX ix_batches_pack_unit ON stock_batches (pack_unit_id)',
        'SELECT 1')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_batches' AND INDEX_NAME = 'ix_batches_pack_unit'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_batches ADD CONSTRAINT fk_batches_pack_unit FOREIGN KEY (pack_unit_id) REFERENCES units(id) ON DELETE SET NULL',
        'SELECT 1')
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_batches' AND CONSTRAINT_NAME = 'fk_batches_pack_unit'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Packing uses the audited transfer ledger but is listed separately.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        "ALTER TABLE stock_transfers ADD COLUMN transfer_type ENUM('transfer','packing') NOT NULL DEFAULT 'transfer' AFTER status",
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfers' AND COLUMN_NAME = 'transfer_type'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'CREATE INDEX ix_transfers_type ON stock_transfers (transfer_type)',
        'SELECT 1')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfers' AND INDEX_NAME = 'ix_transfers_type'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Wastage uses the audited adjustment ledger. quantity stays as entered in the
-- selected unit; base_quantity is the actual base-stock deduction.
SET @sql = (
    SELECT IF(COUNT(*) > 0,
        "ALTER TABLE stock_adjustments MODIFY COLUMN adjustment_type ENUM('add','deduct','wastage') NOT NULL",
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'stock_adjustments'
      AND COLUMN_NAME = 'adjustment_type'
      AND COLUMN_TYPE NOT LIKE '%wastage%'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_adjustments ADD COLUMN unit_id INT UNSIGNED NULL AFTER batch_id',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_adjustments' AND COLUMN_NAME = 'unit_id'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_adjustments ADD COLUMN conversion_factor DECIMAL(18,6) NOT NULL DEFAULT 1.000000 AFTER unit_id',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_adjustments' AND COLUMN_NAME = 'conversion_factor'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_adjustments ADD COLUMN base_quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000 AFTER quantity',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_adjustments' AND COLUMN_NAME = 'base_quantity'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE stock_adjustments
   SET base_quantity = quantity,
       conversion_factor = 1.000000
 WHERE base_quantity = 0
   AND conversion_factor = 1.000000
   AND adjustment_type IN ('add', 'deduct');

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_adjustments ADD CONSTRAINT fk_adjustments_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE SET NULL',
        'SELECT 1')
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_adjustments' AND CONSTRAINT_NAME = 'fk_adjustments_unit'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
