-- Stock adjustments, transfers and ledger movements: safe edit and cancel support.
-- Safe to run on a fresh or already upgraded database, and safe to run twice.
-- Cancelled rows are retained for audit but hidden from normal stock screens.

-- Movements gain a posted/cancelled state and optional links to the correction
-- that superseded them. Correction movement types let reversals stay in the
-- ledger without pretending to be original purchases, sales or transfers.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        "ALTER TABLE stock_movements ADD COLUMN status ENUM('posted','cancelled') NOT NULL DEFAULT 'posted' AFTER notes",
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_movements' AND COLUMN_NAME = 'status'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_movements ADD COLUMN cancelled_at DATETIME NULL DEFAULT NULL AFTER status',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_movements' AND COLUMN_NAME = 'cancelled_at'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_movements ADD COLUMN cancelled_by INT UNSIGNED NULL AFTER cancelled_at',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_movements' AND COLUMN_NAME = 'cancelled_by'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_movements ADD COLUMN cancel_reason VARCHAR(255) NULL AFTER cancelled_by',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_movements' AND COLUMN_NAME = 'cancel_reason'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_movements ADD COLUMN reversal_of_id BIGINT UNSIGNED NULL AFTER cancel_reason',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_movements' AND COLUMN_NAME = 'reversal_of_id'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_movements ADD COLUMN updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP AFTER created_at',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_movements' AND COLUMN_NAME = 'updated_at'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_movements ADD COLUMN updated_by INT UNSIGNED NULL AFTER updated_at',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_movements' AND COLUMN_NAME = 'updated_by'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

ALTER TABLE stock_movements
    MODIFY COLUMN movement_type ENUM(
        'opening','purchase_add','sale_deduct','purchase_return_deduct',
        'sale_return_add','adjustment_add','adjustment_deduct',
        'damage_deduct','wastage_deduct','transfer_in','transfer_out',
        'correction_add','correction_deduct'
    ) NOT NULL;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'CREATE INDEX ix_movements_status ON stock_movements (status)',
        'SELECT 1')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_movements' AND INDEX_NAME = 'ix_movements_status'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'CREATE INDEX ix_movements_reversal ON stock_movements (reversal_of_id)',
        'SELECT 1')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_movements' AND INDEX_NAME = 'ix_movements_reversal'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_movements ADD CONSTRAINT fk_movements_cancelled_by FOREIGN KEY (cancelled_by) REFERENCES users(id) ON DELETE SET NULL',
        'SELECT 1')
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_movements' AND CONSTRAINT_NAME = 'fk_movements_cancelled_by'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_movements ADD CONSTRAINT fk_movements_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL',
        'SELECT 1')
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_movements' AND CONSTRAINT_NAME = 'fk_movements_updated_by'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_movements ADD CONSTRAINT fk_movements_reversal FOREIGN KEY (reversal_of_id) REFERENCES stock_movements(id) ON DELETE SET NULL',
        'SELECT 1')
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_movements' AND CONSTRAINT_NAME = 'fk_movements_reversal'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Adjustment cancellation metadata. movement_id points to the original posted
-- ledger row so an edit can cancel exactly that entry.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_adjustments ADD COLUMN cancelled_at DATETIME NULL DEFAULT NULL AFTER status',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_adjustments' AND COLUMN_NAME = 'cancelled_at'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_adjustments ADD COLUMN cancelled_by INT UNSIGNED NULL AFTER cancelled_at',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_adjustments' AND COLUMN_NAME = 'cancelled_by'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_adjustments ADD COLUMN delete_reason VARCHAR(255) NULL AFTER cancelled_by',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_adjustments' AND COLUMN_NAME = 'delete_reason'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_adjustments ADD COLUMN movement_id BIGINT UNSIGNED NULL AFTER delete_reason',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_adjustments' AND COLUMN_NAME = 'movement_id'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_adjustments ADD COLUMN updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP AFTER created_at',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_adjustments' AND COLUMN_NAME = 'updated_at'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_adjustments ADD COLUMN updated_by INT UNSIGNED NULL AFTER updated_at',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_adjustments' AND COLUMN_NAME = 'updated_by'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'CREATE INDEX ix_adjustments_status ON stock_adjustments (status)',
        'SELECT 1')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_adjustments' AND INDEX_NAME = 'ix_adjustments_status'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_adjustments ADD CONSTRAINT fk_adjustments_movement FOREIGN KEY (movement_id) REFERENCES stock_movements(id) ON DELETE SET NULL',
        'SELECT 1')
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_adjustments' AND CONSTRAINT_NAME = 'fk_adjustments_movement'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_adjustments ADD CONSTRAINT fk_adjustments_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL',
        'SELECT 1')
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_adjustments' AND CONSTRAINT_NAME = 'fk_adjustments_updated_by'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Transfer cancellation metadata.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfers ADD COLUMN cancelled_at DATETIME NULL DEFAULT NULL AFTER status',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfers' AND COLUMN_NAME = 'cancelled_at'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfers ADD COLUMN cancelled_by INT UNSIGNED NULL AFTER cancelled_at',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfers' AND COLUMN_NAME = 'cancelled_by'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfers ADD COLUMN delete_reason VARCHAR(255) NULL AFTER cancelled_by',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfers' AND COLUMN_NAME = 'delete_reason'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfers ADD COLUMN updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP AFTER created_at',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfers' AND COLUMN_NAME = 'updated_at'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfers ADD COLUMN updated_by INT UNSIGNED NULL AFTER updated_at',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfers' AND COLUMN_NAME = 'updated_by'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'CREATE INDEX ix_transfers_status ON stock_transfers (status)',
        'SELECT 1')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfers' AND INDEX_NAME = 'ix_transfers_status'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfers ADD CONSTRAINT fk_transfers_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL',
        'SELECT 1')
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfers' AND CONSTRAINT_NAME = 'fk_transfers_updated_by'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Old transfer rows are cancelled on edit; new rows replace them. cancelled_at
-- lets the detail view show only the current line set. explicit_batch preserves
-- whether the user chose a source batch or requested automatic allocation.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfer_items ADD COLUMN cancelled_at DATETIME NULL DEFAULT NULL AFTER base_quantity',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_items' AND COLUMN_NAME = 'cancelled_at'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfer_items ADD COLUMN explicit_batch TINYINT(1) NOT NULL DEFAULT 0 AFTER cancelled_at',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_items' AND COLUMN_NAME = 'explicit_batch'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'CREATE INDEX ix_transfer_items_cancelled ON stock_transfer_items (cancelled_at)',
        'SELECT 1')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_items' AND INDEX_NAME = 'ix_transfer_items_cancelled'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Existing rows predate the explicit_batch flag. New automatic transfers have
-- their allocation references recorded, so only untouched old rows are flagged.
UPDATE stock_transfer_items sti
SET sti.explicit_batch = 1
WHERE sti.explicit_batch = 0
  AND sti.batch_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM stock_transfer_allocations sta
      WHERE sta.transfer_item_id = sti.id
        AND sta.destination_batch_id IS NOT NULL
  );

-- Each allocation remembers the destination batch and the two ledger rows it
-- created, so a transfer can be reversed without guessing which batch to touch.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfer_allocations ADD COLUMN destination_batch_id INT UNSIGNED NULL AFTER batch_id',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_allocations' AND COLUMN_NAME = 'destination_batch_id'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfer_allocations ADD COLUMN out_movement_id BIGINT UNSIGNED NULL AFTER destination_batch_id',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_allocations' AND COLUMN_NAME = 'out_movement_id'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfer_allocations ADD COLUMN in_movement_id BIGINT UNSIGNED NULL AFTER out_movement_id',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_allocations' AND COLUMN_NAME = 'in_movement_id'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        "ALTER TABLE stock_transfer_allocations ADD COLUMN status ENUM('posted','cancelled') NOT NULL DEFAULT 'posted' AFTER quantity",
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_allocations' AND COLUMN_NAME = 'status'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfer_allocations ADD COLUMN cancelled_at DATETIME NULL DEFAULT NULL AFTER status',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_allocations' AND COLUMN_NAME = 'cancelled_at'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'CREATE INDEX ix_sta_status ON stock_transfer_allocations (status)',
        'SELECT 1')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_allocations' AND INDEX_NAME = 'ix_sta_status'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfer_allocations ADD CONSTRAINT fk_sta_destination_batch FOREIGN KEY (destination_batch_id) REFERENCES stock_batches(id) ON DELETE SET NULL',
        'SELECT 1')
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_allocations' AND CONSTRAINT_NAME = 'fk_sta_destination_batch'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfer_allocations ADD CONSTRAINT fk_sta_out_movement FOREIGN KEY (out_movement_id) REFERENCES stock_movements(id) ON DELETE SET NULL',
        'SELECT 1')
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_allocations' AND CONSTRAINT_NAME = 'fk_sta_out_movement'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE stock_transfer_allocations ADD CONSTRAINT fk_sta_in_movement FOREIGN KEY (in_movement_id) REFERENCES stock_movements(id) ON DELETE SET NULL',
        'SELECT 1')
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_allocations' AND CONSTRAINT_NAME = 'fk_sta_in_movement'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Backfill existing allocations from their paired ledger rows.
UPDATE stock_transfer_allocations sta
JOIN stock_transfer_items sti ON sti.id = sta.transfer_item_id
SET sta.destination_batch_id = (
    SELECT sm.batch_id
    FROM stock_movements sm
    WHERE sm.reference_type = 'stock_transfer'
      AND sm.reference_id = CAST(sti.transfer_id AS CHAR)
      AND sm.movement_type = 'transfer_in'
      AND sm.quantity = sta.quantity
    ORDER BY sm.id
    LIMIT 1
)
WHERE sta.destination_batch_id IS NULL;

UPDATE stock_transfer_allocations sta
JOIN stock_transfer_items sti ON sti.id = sta.transfer_item_id
SET sta.out_movement_id = (
    SELECT sm.id
    FROM stock_movements sm
    WHERE sm.reference_type = 'stock_transfer'
      AND sm.reference_id = CAST(sti.transfer_id AS CHAR)
      AND sm.movement_type = 'transfer_out'
      AND sm.batch_id = sta.batch_id
      AND sm.quantity = -sta.quantity
      AND sm.status = 'posted'
    ORDER BY sm.id
    LIMIT 1
)
WHERE sta.out_movement_id IS NULL;

UPDATE stock_transfer_allocations sta
JOIN stock_transfer_items sti ON sti.id = sta.transfer_item_id
SET sta.in_movement_id = (
    SELECT sm.id
    FROM stock_movements sm
    WHERE sm.reference_type = 'stock_transfer'
      AND sm.reference_id = CAST(sti.transfer_id AS CHAR)
      AND sm.movement_type = 'transfer_in'
      AND sm.batch_id = sta.destination_batch_id
      AND sm.quantity = sta.quantity
      AND sm.status = 'posted'
    ORDER BY sm.id
    LIMIT 1
)
WHERE sta.in_movement_id IS NULL;

UPDATE stock_adjustments sa
JOIN stock_movements sm ON sm.reference_type = 'stock_adjustment'
    AND sm.reference_id = CAST(sa.id AS CHAR)
    AND sm.movement_type IN ('adjustment_add', 'adjustment_deduct')
SET sa.movement_id = sm.id
WHERE sa.movement_id IS NULL;
