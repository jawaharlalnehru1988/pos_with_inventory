-- Dry Fruits POS - Phase 3 upgrade
-- Import this file once into an existing Phase 2 database.
-- Fresh installations do not need it because schema.sql already contains these changes.

ALTER TABLE stock_batches
    ADD COLUMN location VARCHAR(120) NOT NULL DEFAULT 'Main Store' AFTER purchase_price;

ALTER TABLE stock_batches
    ADD KEY ix_batches_location (location);

ALTER TABLE categories
    ADD COLUMN label_discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER description;

ALTER TABLE products
    ADD COLUMN best_before DATE NULL AFTER image_path;

INSERT IGNORE INTO settings (setting_key, setting_value, group_name, description) VALUES
    ('barcode_prefix', '890', 'barcode', 'Country prefix used by auto-assigned EAN-13 barcodes'),
    ('barcode_show_name', '1', 'barcode', 'Print item name with gram or pack size on barcode labels'),
    ('barcode_show_price', '1', 'barcode', 'Print sale price, discount and offer price on barcode labels'),
    ('barcode_label_copies', '1', 'barcode', 'Default label copies per barcode'),
    ('adjustment_prefix', 'ADJ', 'inventory', 'Stock adjustment number prefix'),
    ('transfer_prefix', 'TRF', 'inventory', 'Stock transfer number prefix');

INSERT IGNORE INTO document_sequences (document_type, prefix, sequence_year, next_number) VALUES
    ('adjustment', 'ADJ', YEAR(CURDATE()), 1),
    ('transfer', 'TRF', YEAR(CURDATE()), 1);
