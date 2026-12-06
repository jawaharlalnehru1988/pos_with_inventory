-- Phase 5 upgrade: purchase orders and document prefixes.
-- Import once on an existing Phase 4 database. Fresh Phase 5 installs already
-- contain these tables in database/schema.sql and the settings in seed.sql.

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

INSERT IGNORE INTO settings(setting_key, setting_value, group_name, description) VALUES
    ('purchase_order_prefix', 'PO', 'invoicing', 'Purchase order number prefix'),
    ('purchase_return_prefix', 'PR', 'invoicing', 'Purchase return number prefix'),
    ('sales_return_prefix', 'SR', 'invoicing', 'Sales return number prefix'),
    ('credit_note_prefix', 'CN', 'invoicing', 'Credit note number prefix');
