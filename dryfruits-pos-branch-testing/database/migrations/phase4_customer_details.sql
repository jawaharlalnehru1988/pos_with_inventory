-- Dry Fruits POS - Phase 4 customer details upgrade
-- Import this file once into a database created with the Phase 4 package.
-- Fresh installs already contain these changes in schema.sql.

ALTER TABLE customers
    ADD COLUMN reward_points INT UNSIGNED NOT NULL DEFAULT 0 AFTER balance,
    ADD KEY ix_customers_name (name);

ALTER TABLE sales
    ADD COLUMN customer_name VARCHAR(150) NULL AFTER customer_id,
    ADD COLUMN customer_phone VARCHAR(30) NULL AFTER customer_name;

ALTER TABLE sales
    ADD KEY ix_sales_customer_name (customer_name),
    ADD KEY ix_sales_customer_phone (customer_phone);

-- Preserve the customer shown on existing invoices.
UPDATE sales s
JOIN customers c ON c.id = s.customer_id
SET s.customer_name = c.name,
    s.customer_phone = c.phone
WHERE s.customer_name IS NULL;

-- Old walk-in bills are now shown consistently as Cash Sales.
UPDATE sales
SET customer_name = 'Cash Sales'
WHERE customer_name IS NULL OR customer_name = '';
