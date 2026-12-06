-- Phase 6 upgrade: per-bill GST / Non-GST mode.
-- Import once on databases created before this feature. Fresh installs use schema.sql.
-- Non-GST bills keep the same number series, but store gst_mode = 'none' so tax
-- amounts and GST-specific print details are suppressed.

SET @columnExists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'purchases'
      AND COLUMN_NAME = 'gst_mode'
);
SET @addColumn = IF(
    @columnExists = 0,
    'ALTER TABLE purchases ADD COLUMN gst_mode ENUM(''intra'',''inter'',''none'') NOT NULL DEFAULT ''intra'' AFTER place_of_supply',
    'SELECT 1'
);
PREPARE stmt FROM @addColumn;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
