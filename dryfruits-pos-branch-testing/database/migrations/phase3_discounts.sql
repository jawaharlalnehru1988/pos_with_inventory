-- Dry Fruits POS - Phase 3 discount upgrade
-- Import this file once into a database created with the earlier Phase 3 package.
-- Fresh installs already contain this column in schema.sql.
-- Databases upgraded from Phase 2 with the latest phase3.sql do not need it.

ALTER TABLE categories
    ADD COLUMN label_discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER description;

-- The new label format prints sale price, discount and offer price. Enable that
-- block on databases where it was previously switched off.
UPDATE settings SET setting_value = '1' WHERE setting_key = 'barcode_show_price';

-- Set the requested direct-thermal roll size for existing Phase 3 databases.
UPDATE settings SET setting_value = '50x25' WHERE setting_key = 'barcode_label_size';
