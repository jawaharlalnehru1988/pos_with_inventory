-- Dry Fruits POS - Phase 3 best-before upgrade
-- Import this file once into a database created with an earlier Phase 3 package.
-- Fresh installs already contain this column in schema.sql.

ALTER TABLE products
    ADD COLUMN best_before DATE NULL AFTER label_discount_percent;
