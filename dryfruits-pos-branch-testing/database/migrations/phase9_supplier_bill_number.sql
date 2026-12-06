-- Add an editable supplier bill number to purchases.
-- Safe to run more than once.

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE purchases ADD COLUMN supplier_bill_no VARCHAR(100) NULL AFTER purchase_no',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchases' AND COLUMN_NAME = 'supplier_bill_no'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
