-- Dry Fruits POS - optional realistic demo data
-- Run only on a fresh test install. Do not load into a live shop database.

SET NAMES utf8mb4;

-- Sample products (prices are stored per base unit = gram) ------------------

INSERT IGNORE INTO products (
    id, name, sku, barcode, category_id, brand_id, country_origin, hsn_code, gst_percent,
    base_unit_id, purchase_price, retail_price, wholesale_price, mrp,
    min_stock, max_stock, stock_qty, label_discount_percent, description, status, created_at
) VALUES
    (1,  'Almonds',         'ALM-001', '8900000000011', 2, 2, 'India',     '0802', 5.00, 1, 0.40, 0.80, 0.70, 0.95, 1000.0000, 50000.0000, 5000.0000, 0.00, 'California variety almonds', 1, NOW()),
    (2,  'Cashews',         'CAS-001', '8900000000028', 2, 2, 'India',     '0802', 5.00, 1, 0.45, 0.90, 0.78, 1.05, 1000.0000, 50000.0000, 3000.0000, 0.00, 'Whole cashew nuts', 1, NOW()),
    (3,  'Pistachios',      'PIS-001', '8900000000035', 2, 3, 'Iran',      '0802', 5.00, 1, 0.70, 1.20, 1.05, 1.40, 1000.0000, 30000.0000,  800.0000, 0.00, 'Salted pistachios', 1, NOW()),
    (4,  'Walnuts',         'WAL-001', '8900000000042', 2, 2, 'India',     '0802', 5.00, 1, 0.40, 0.75, 0.65, 0.90, 1000.0000, 30000.0000, 2500.0000, 0.00, 'Kashmiri walnut kernels', 1, NOW()),
    (5,  'Raisins',         'RAI-001', '8900000000059', 1, 1, 'India',     '0813', 5.00, 1, 0.15, 0.30, 0.25, 0.38, 2000.0000, 80000.0000, 12000.0000, 0.00, 'Seedless golden raisins', 1, NOW()),
    (6,  'Dates',           'DAT-001', '8900000000066', 3, 2, 'Saudi Arabia', '0804', 5.00, 1, 0.22, 0.40, 0.34, 0.50, 1500.0000, 50000.0000, 6000.0000, 0.00, 'Medjool dates', 1, NOW()),
    (7,  'Figs',            'FIG-001', '8900000000073', 3, 3, 'Turkey',   '0804', 5.00, 1, 0.35, 0.60, 0.52, 0.72, 1000.0000, 30000.0000, 4000.0000, 0.00, 'Dried black figs', 1, NOW()),
    (8,  'Brazil Nuts',     'BRA-001', '8900000000080', 2, 3, 'Brazil',   '0802', 5.00, 1, 0.60, 1.10, 0.95, 1.30, 1000.0000, 20000.0000,  900.0000, 0.00, 'Raw Brazil nuts', 1, NOW()),
    (9,  'Macadamia Nuts',  'MAC-001', '8900000000097', 2, 3, 'Australia','0802', 5.00, 1, 0.85, 1.50, 1.30, 1.75,  800.0000, 20000.0000, 1500.0000, 0.00, 'Roasted macadamia nuts', 1, NOW()),
    (10, 'Hazelnuts',       'HAZ-001', '8900000000103', 2, 2, 'Turkey',   '0802', 5.00, 1, 0.48, 0.85, 0.74, 1.00, 1000.0000, 30000.0000, 2200.0000, 0.00, 'Whole hazelnuts', 1, NOW());

-- Product unit conversions --------------------------------------------------

INSERT IGNORE INTO product_units (product_id, unit_id, conversion_factor, is_base, purchase_price, selling_price, barcode, status)
SELECT id, 1, 1.000000, 1, purchase_price, retail_price, barcode, 1 FROM products WHERE id BETWEEN 1 AND 10;

INSERT IGNORE INTO product_units (product_id, unit_id, conversion_factor, is_base, purchase_price, selling_price, barcode, status)
SELECT id, 2, 1000.000000, 0, purchase_price * 1000, retail_price * 1000, NULL, 1 FROM products WHERE id BETWEEN 1 AND 10;

INSERT IGNORE INTO product_units (product_id, unit_id, conversion_factor, is_base, purchase_price, selling_price, barcode, status)
SELECT id, 3, 100.000000, 0, purchase_price * 100, retail_price * 100, NULL, 1 FROM products WHERE id BETWEEN 1 AND 10;

INSERT IGNORE INTO product_units (product_id, unit_id, conversion_factor, is_base, purchase_price, selling_price, barcode, status)
SELECT id, 4, 250.000000, 0, purchase_price * 250, retail_price * 250, NULL, 1 FROM products WHERE id BETWEEN 1 AND 10;

INSERT IGNORE INTO product_units (product_id, unit_id, conversion_factor, is_base, purchase_price, selling_price, barcode, status)
SELECT id, 5, 500.000000, 0, purchase_price * 500, retail_price * 500, NULL, 1 FROM products WHERE id BETWEEN 1 AND 10;

INSERT IGNORE INTO product_units (product_id, unit_id, conversion_factor, is_base, purchase_price, selling_price, barcode, status)
SELECT id, 6, 200.000000, 0, purchase_price * 200, retail_price * 200, NULL, 1 FROM products WHERE id BETWEEN 1 AND 10;

INSERT IGNORE INTO product_units (product_id, unit_id, conversion_factor, is_base, purchase_price, selling_price, barcode, status)
SELECT id, 7, 1000.000000, 0, purchase_price * 1000, retail_price * 1000, NULL, 1 FROM products WHERE id BETWEEN 1 AND 10;

-- Demo parties --------------------------------------------------------------

INSERT IGNORE INTO customers (id, name, phone, address, gstin, state, state_code, customer_type, credit_limit, opening_balance, balance, status, created_at) VALUES
    (1, 'Anand Traders', '9876500001', 'MG Road, Bengaluru', '00AAAAA0000A1ZT', 'Karnataka', 'KA', 'wholesale', 5000.00, 0.00, 500.00, 1, NOW()),
    (2, 'Walk-in Customer', '', '', '', 'Karnataka', 'KA', 'retail', 0.00, 0.00, 0.00, 1, NOW());

INSERT IGNORE INTO suppliers (id, name, phone, address, gstin, state, state_code, opening_balance, balance, status, created_at) VALUES
    (1, 'Karnataka Dry Fruits Suppliers', '9876500002', 'Wholesale Market, Bengaluru', '00BBBBB0000B1ZT', 'Karnataka', 'KA', 0.00, 0.00, 1, NOW()),
    (2, 'Delhi Nut Importers', '9876500003', 'Azadpur, Delhi', '00CCCCC0000C1ZT', 'Delhi', 'DL', 0.00, 0.00, 1, NOW());

INSERT IGNORE INTO customer_prices (customer_id, product_id, min_qty, price, effective_from, effective_to, status)
VALUES (1, 2, 500.0000, 0.65, CURDATE(), NULL, 1);

-- Demo purchase -------------------------------------------------------------

INSERT IGNORE INTO purchases (
    id, purchase_no, supplier_id, purchase_date, status, subtotal, discount_amount,
    taxable_amount, cgst_amount, sgst_amount, igst_amount, freight, additional_charges,
    round_off, total, paid_amount, balance, payment_status, place_of_supply, notes, created_by, created_at
) VALUES (
    1, 'PUR-2026-0001', 1, CURDATE(), 'received', 2000.00, 0.00,
    2000.00, 50.00, 50.00, 0.00, 50.00, 0.00,
    0.00, 2150.00, 2150.00, 0.00, 'paid', 'KA', 'Opening purchase of almonds', 1, NOW()
);

INSERT IGNORE INTO purchase_items (
    id, purchase_id, product_id, product_name, hsn_code, batch_no, expiry_date, unit_id,
    quantity, base_quantity, unit_price, discount_percent, discount_amount, taxable_value,
    cgst_rate, cgst_amount, sgst_rate, sgst_amount, igst_rate, igst_amount, total
) VALUES (
    1, 1, 1, 'Almonds', '0802', 'ALM-2601', '2027-04-30', 1,
    5000.0000, 5000.0000, 0.40, 0.00, 0.00, 2000.00,
    2.50, 50.00, 2.50, 50.00, 0.00, 0.00, 2100.00
);

INSERT IGNORE INTO purchase_payments (id, purchase_id, account_id, payment_method, amount, reference_no, payment_date, created_by, created_at)
VALUES (1, 1, 3, 'bank', 2150.00, 'NEFT-0001', NOW(), 1, NOW());

-- Demo stock batches --------------------------------------------------------

INSERT IGNORE INTO stock_batches (id, product_id, batch_no, purchase_item_id, expiry_date, received_date, initial_quantity, quantity, purchase_price, status, created_at) VALUES
    (1, 1, 'ALM-2601', 1, '2027-04-30', CURDATE(), 5000.0000, 5000.0000, 0.40, 'active', NOW()),
    (2, 2, 'CAS-2601', NULL, '2027-06-30', CURDATE(), 3000.0000, 3000.0000, 0.45, 'active', NOW());

-- Demo sale -----------------------------------------------------------------

INSERT IGNORE INTO sales (
    id, invoice_no, sale_date, customer_id, sale_type, status, subtotal, discount_amount,
    taxable_amount, cgst_amount, sgst_amount, igst_amount, round_off, total, paid_amount,
    balance, payment_status, gst_mode, place_of_supply, notes, user_id, created_by, created_at
) VALUES (
    1, 'INV-2026-0001', NOW(), 1, 'retail', 'completed', 1500.00, 0.00,
    1500.00, 37.50, 37.50, 0.00, 0.00, 1575.00, 1075.00,
    500.00, 'partial', 'intra', 'KA', 'Sample retail invoice with partial payment', 1, 1, NOW()
);

INSERT IGNORE INTO sale_items (
    id, sale_id, product_id, product_name, sku, barcode, hsn_code, unit_name,
    quantity, base_quantity, unit_price, cost_price, discount_percent, discount_amount,
    taxable_value, cgst_rate, cgst_amount, sgst_rate, sgst_amount, igst_rate, igst_amount, total, batch_no
) VALUES
    (1, 1, 1, 'Almonds', 'ALM-001', '8900000000011', '0802', 'g',
     1000.0000, 1000.0000, 0.80, 0.40, 0.00, 0.00,
     800.00, 2.50, 20.00, 2.50, 20.00, 0.00, 0.00, 840.00, 'ALM-2601'),
    (2, 1, 2, 'Cashews', 'CAS-001', '8900000000028', '0802', 'g',
     1000.0000, 1000.0000, 0.70, 0.45, 0.00, 0.00,
     700.00, 2.50, 17.50, 2.50, 17.50, 0.00, 0.00, 735.00, 'CAS-2601');

INSERT IGNORE INTO sale_payments (id, sale_id, account_id, payment_method, amount, reference_no, paid_at, created_by, created_at) VALUES
    (1, 1, 1, 'cash', 1000.00, '', NOW(), 1, NOW()),
    (2, 1, 2, 'upi',    75.00, 'UPI-0001', NOW(), 1, NOW());

-- Reconcile demo stock after the sale ---------------------------------------

UPDATE products SET stock_qty = 4500.0000 WHERE id = 1;
UPDATE products SET stock_qty = 2500.0000 WHERE id = 2;
UPDATE stock_batches SET quantity = 4500.0000 WHERE id = 1;
UPDATE stock_batches SET quantity = 2500.0000 WHERE id = 2;

INSERT IGNORE INTO stock_movements (product_id, batch_id, movement_type, quantity, balance_after, unit_cost, reference_type, reference_id, movement_date, created_by, notes) VALUES
    (1, 1, 'purchase_add', 5000.0000, 5000.0000, 0.40, 'purchase', '1', NOW(), 1, 'Demo purchase receipt'),
    (2, 2, 'opening',      3000.0000, 3000.0000, 0.45, 'opening', 'DEMO', NOW(), 1, 'Demo opening stock'),
    (1, 1, 'sale_deduct',  -500.0000, 4500.0000, 0.40, 'sale', '1', NOW(), 1, 'Demo sale INV-2026-0001'),
    (2, 2, 'sale_deduct',  -500.0000, 2500.0000, 0.45, 'sale', '1', NOW(), 1, 'Demo sale INV-2026-0001');

-- Demo expense --------------------------------------------------------------

INSERT IGNORE INTO expenses (id, expense_no, expense_date, category_id, amount, gst_amount, payment_method, account_id, supplier_id, description, status, created_by, created_at)
VALUES (1, 'EXP-2026-0001', CURDATE(), 1, 1000.00, 0.00, 'bank', 3, NULL, 'Shop rent', 'posted', 1, NOW());

-- Cash account movements ----------------------------------------------------

INSERT IGNORE INTO cash_transactions (account_id, transaction_date, direction, amount, reference_type, reference_id, description, balance_after, created_by) VALUES
    (1, NOW(), 'in',  1000.00, 'sale', '1', 'Cash received against INV-2026-0001', 11000.00, 1),
    (2, NOW(), 'in',    75.00, 'sale', '1', 'UPI received against INV-2026-0001',  5075.00, 1),
    (3, NOW(), 'out', 2150.00, 'purchase', '1', 'Paid against PUR-2026-0001', 47850.00, 1),
    (3, NOW(), 'out', 1000.00, 'expense', '1', 'Shop rent payment', 46850.00, 1);

UPDATE cash_accounts SET current_balance = 11000.00 WHERE id = 1;
UPDATE cash_accounts SET current_balance =  5075.00 WHERE id = 2;
UPDATE cash_accounts SET current_balance = 46850.00 WHERE id = 3;

UPDATE chart_of_accounts SET current_balance = 11000.00 WHERE id = 1;
UPDATE chart_of_accounts SET current_balance = 46850.00 WHERE id = 2;
UPDATE chart_of_accounts SET current_balance =  5075.00 WHERE id = 3;
UPDATE chart_of_accounts SET current_balance =   500.00 WHERE id = 4;
UPDATE chart_of_accounts SET current_balance =  1500.00 WHERE id = 6;
UPDATE chart_of_accounts SET current_balance =  2000.00 WHERE id = 7;
UPDATE chart_of_accounts SET current_balance =  1000.00 WHERE id = 11;
UPDATE chart_of_accounts SET current_balance =    75.00 WHERE id = 13;
UPDATE chart_of_accounts SET current_balance =   100.00 WHERE id = 14;
UPDATE chart_of_accounts SET current_balance =    50.00 WHERE id = 16;

-- Balanced double-entry journal records -------------------------------------

INSERT IGNORE INTO journal_entries (id, entry_no, entry_date, reference_type, reference_id, description, total_amount, status, created_by, created_at) VALUES
    (1, 'JV-2026-0001', CURDATE(), 'sale', '1', 'Sale invoice INV-2026-0001', 1575.00, 'posted', 1, NOW()),
    (2, 'JV-2026-0002', CURDATE(), 'purchase', '1', 'Purchase invoice PUR-2026-0001', 2150.00, 'posted', 1, NOW()),
    (3, 'JV-2026-0003', CURDATE(), 'expense', '1', 'Shop rent expense', 1000.00, 'posted', 1, NOW());

INSERT IGNORE INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, description) VALUES
    (1, 1, 1000.00,   0.00, 'Cash received'),
    (1, 3,   75.00,   0.00, 'UPI received'),
    (1, 4,  500.00,   0.00, 'Customer balance'),
    (1, 6,    0.00, 1500.00, 'Sales income'),
    (1, 13,   0.00,   75.00, 'Output GST'),
    (2, 7, 2000.00,   0.00, 'Purchase Cost of goods'),
    (2, 14, 100.00,   0.00, 'Input GST'),
    (2, 16,  50.00,   0.00, 'Freight'),
    (2, 2,    0.00, 2150.00, 'Bank payment'),
    (3, 11, 1000.00,  0.00, 'Rent expense'),
    (3, 2,    0.00, 1000.00, 'Bank payment');

-- Keep sequence counters ahead of demo documents ---------------------------

UPDATE document_sequences SET next_number = 2 WHERE document_type IN ('sale','purchase','expense');

INSERT IGNORE INTO audit_logs (user_id, action, module, reference_id, details, ip_address, created_at)
VALUES (NULL, 'demo_data_loaded', 'system', NULL, 'Optional demo dataset loaded', 'CLI', NOW());
