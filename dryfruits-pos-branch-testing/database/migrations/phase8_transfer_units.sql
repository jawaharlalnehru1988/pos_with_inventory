-- Stock transfers: bill additional/pack units and convert them to base stock.
-- Safe to run on a fresh or already upgraded database, and safe to run twice.

-- Transfer lines keep the quantity as entered (in the selected unit) and store
-- the base-unit quantity that was actually removed from stock. batch_id is kept
-- for lines that target one specific batch; auto lines use the allocations table.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfer_items ADD COLUMN unit_id INT UNSIGNED NULL AFTER product_id',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_items' AND COLUMN_NAME = 'unit_id'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfer_items ADD COLUMN conversion_factor DECIMAL(18,6) NOT NULL DEFAULT 1.000000 AFTER unit_id',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_items' AND COLUMN_NAME = 'conversion_factor'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfer_items ADD COLUMN base_quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000 AFTER quantity',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_items' AND COLUMN_NAME = 'base_quantity'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfer_items ADD CONSTRAINT fk_ti_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE SET NULL',
        'SELECT 1')
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_items' AND CONSTRAINT_NAME = 'fk_ti_unit'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- One transfer line can consume several source batches when the source is
-- automatic. Each allocation records the exact batch and base quantity used.
CREATE TABLE IF NOT EXISTS stock_transfer_allocations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    transfer_item_id INT UNSIGNED NOT NULL,
    batch_id INT UNSIGNED NOT NULL,
    quantity DECIMAL(18,4) NOT NULL,
    PRIMARY KEY (id),
    KEY ix_sta_item (transfer_item_id),
    KEY ix_sta_batch (batch_id),
    CONSTRAINT fk_sta_item FOREIGN KEY (transfer_item_id) REFERENCES stock_transfer_items(id) ON DELETE CASCADE,
    CONSTRAINT fk_sta_batch FOREIGN KEY (batch_id) REFERENCES stock_batches(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Older data stored gram pack factors as grams even though the product base
-- unit is kilogram (100g -> 100 instead of 0.1). Only correct rows where the
-- stored value exactly matches the gram count in the unit name, so prices and
-- correctly configured conversions are never touched.
UPDATE product_units pu
JOIN products p ON p.id = pu.product_id
JOIN units bu ON bu.id = p.base_unit_id
JOIN units u ON u.id = pu.unit_id
SET pu.conversion_factor = ROUND(CAST(REGEXP_SUBSTR(u.name, '^[0-9]+') AS DECIMAL(18,6)) / 1000, 6)
WHERE LOWER(bu.name) IN ('kilogram', 'kg')
  AND u.name REGEXP '^[0-9]+ Gram$'
  AND pu.conversion_factor = CAST(REGEXP_SUBSTR(u.name, '^[0-9]+') AS DECIMAL(18,6));
