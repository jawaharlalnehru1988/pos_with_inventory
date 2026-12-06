-- Phase 17: remember when a retail price was entered manually so received
-- purchase bills do not overwrite it with the automatic configured-hike value.
SET @columnExists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'products'
      AND COLUMN_NAME = 'retail_price_manual'
);
SET @addColumn = IF(
    @columnExists = 0,
    'ALTER TABLE products ADD COLUMN retail_price_manual TINYINT(1) NOT NULL DEFAULT 0 AFTER retail_price',
    'SELECT 1'
);
PREPARE stmt FROM @addColumn;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
