-- Phase 4 negative-stock sales, precise batch allocations and home-screen alerts.
-- Import once on databases created before this feature. Fresh installs use schema.sql.

ALTER TABLE stock_batches
    MODIFY COLUMN status ENUM('active','expired','exhausted','damaged','negative') NOT NULL DEFAULT 'active';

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
