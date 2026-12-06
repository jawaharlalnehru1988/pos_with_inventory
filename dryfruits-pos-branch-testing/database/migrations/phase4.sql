-- Dry Fruits POS - Phase 4 billing upgrade
-- Import this file once into a database created with the Phase 3 package.
-- Fresh installs already contain these changes in schema.sql.

ALTER TABLE sale_items
    ADD COLUMN batch_id INT UNSIGNED NULL AFTER product_id,
    ADD COLUMN unit_id INT UNSIGNED NULL AFTER batch_id;

ALTER TABLE sale_items
    ADD KEY ix_sale_items_batch (batch_id),
    ADD KEY ix_sale_items_unit (unit_id);

ALTER TABLE sale_items
    ADD CONSTRAINT fk_si_batch FOREIGN KEY (batch_id) REFERENCES stock_batches(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_si_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE SET NULL;

ALTER TABLE quotations
    ADD COLUMN sale_id INT UNSIGNED NULL AFTER id;

ALTER TABLE quotations
    ADD KEY ix_quotations_sale (sale_id);

ALTER TABLE quotations
    ADD CONSTRAINT fk_quotations_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE SET NULL;

INSERT IGNORE INTO settings (setting_key, setting_value, group_name, description) VALUES
    ('invoice_terms', '', 'invoicing', 'Terms printed on invoices'),
    ('invoice_note', '', 'invoicing', 'Note printed on invoices'),
    ('show_gstin_on_invoice', '1', 'invoicing', 'Print GSTIN on invoices'),
    ('sale_round_off', '1', 'invoicing', 'Round invoice totals to the nearest rupee'),
    ('thermal_paper_size', '80mm', 'printer', 'Default thermal receipt width'),
    ('invoice_print_format', 'thermal', 'printer', 'Invoice print format: thermal or a4'),
    ('invoice_print_copies', '1', 'printer', 'Number of invoice copies to print'),
    ('invoice_show_logo', '1', 'printer', 'Show shop logo on printed invoices'),
    ('default_sale_type', 'retail', 'sales', 'Default POS sale type');
