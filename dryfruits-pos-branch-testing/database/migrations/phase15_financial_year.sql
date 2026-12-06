-- Tally-style financial years: 1 April to 31 March.
-- Stores per-FY opening/closing snapshots and the active FY setting.
-- Safe to run more than once. Historical transactions are never copied.

CREATE TABLE IF NOT EXISTS financial_years (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    label VARCHAR(20) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    status ENUM('active','closed') NOT NULL DEFAULT 'closed',
    opened_by INT UNSIGNED NULL,
    opened_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_financial_years_start (start_date),
    UNIQUE KEY uq_financial_years_label (label),
    KEY ix_financial_years_status (status),
    CONSTRAINT fk_financial_years_opener FOREIGN KEY (opened_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS financial_year_balances (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    financial_year_id INT UNSIGNED NOT NULL,
    entity_type ENUM('customer','supplier','cash_account','bank_account','chart_of_account') NOT NULL,
    entity_id INT UNSIGNED NOT NULL,
    opening_balance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    closing_balance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    carried_from_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_financial_year_balance (financial_year_id, entity_type, entity_id),
    KEY ix_financial_year_balance_entity (entity_type, entity_id),
    KEY ix_financial_year_balance_carried (carried_from_id),
    CONSTRAINT fk_fyb_year FOREIGN KEY (financial_year_id) REFERENCES financial_years(id) ON DELETE CASCADE,
    CONSTRAINT fyb_carried FOREIGN KEY (carried_from_id) REFERENCES financial_year_balances(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (id, name, module, description) VALUES
    (97, 'financial_year.change', 'settings', 'Change the active financial year and carry forward opening balances');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions WHERE name = 'financial_year.change';

-- Baseline FY for installations upgrading mid-year. The live party/account
-- balances become that FY's opening and closing snapshot; earlier years cannot
-- be reconstructed from denormalized balances and are intentionally not split.
SET @fy_year = YEAR(CURDATE()) - IF(MONTH(CURDATE()) < 4, 1, 0);
SET @fy_start = STR_TO_DATE(CONCAT(@fy_year, '-04-01'), '%Y-%m-%d');
SET @fy_end = STR_TO_DATE(CONCAT(@fy_year + 1, '-03-31'), '%Y-%m-%d');
SET @fy_label = CONCAT(@fy_year, '-', LPAD((@fy_year + 1) % 100, 2, '0'));

INSERT INTO financial_years(label, start_date, end_date, status, opened_at)
SELECT @fy_label, @fy_start, @fy_end, 'active', NOW()
WHERE NOT EXISTS (SELECT 1 FROM financial_years WHERE start_date = @fy_start);

INSERT INTO settings(setting_key, setting_value, group_name, description)
SELECT 'current_financial_year_id', CAST(id AS CHAR), 'accounting', 'Active financial year'
  FROM financial_years
 WHERE start_date = @fy_start
   AND NOT EXISTS (SELECT 1 FROM settings WHERE BINARY setting_key = BINARY 'current_financial_year_id');

UPDATE settings s
   SET s.setting_value = (SELECT CAST(fy.id AS CHAR) FROM financial_years fy WHERE fy.start_date = @fy_start)
 WHERE BINARY s.setting_key = BINARY 'current_financial_year_id'
   AND NOT EXISTS (
       SELECT 1 FROM financial_years fy2 WHERE fy2.id = CAST(s.setting_value AS UNSIGNED)
   );

UPDATE financial_years
   SET status = CASE
       WHEN id = (SELECT CAST(setting_value AS UNSIGNED) FROM settings WHERE BINARY setting_key = BINARY 'current_financial_year_id')
       THEN 'active' ELSE 'closed'
   END;

INSERT INTO financial_year_balances(financial_year_id, entity_type, entity_id, opening_balance, closing_balance)
SELECT fy.id, 'customer', c.id, c.opening_balance, c.balance
  FROM financial_years fy CROSS JOIN customers c
 WHERE fy.start_date = @fy_start
   AND NOT EXISTS (
       SELECT 1 FROM financial_year_balances fyb
        WHERE fyb.financial_year_id = fy.id AND fyb.entity_type = 'customer' AND fyb.entity_id = c.id
   );

INSERT INTO financial_year_balances(financial_year_id, entity_type, entity_id, opening_balance, closing_balance)
SELECT fy.id, 'supplier', s.id, s.opening_balance, s.balance
  FROM financial_years fy CROSS JOIN suppliers s
 WHERE fy.start_date = @fy_start
   AND NOT EXISTS (
       SELECT 1 FROM financial_year_balances fyb
        WHERE fyb.financial_year_id = fy.id AND fyb.entity_type = 'supplier' AND fyb.entity_id = s.id
   );

INSERT INTO financial_year_balances(financial_year_id, entity_type, entity_id, opening_balance, closing_balance)
SELECT fy.id, 'cash_account', ca.id, ca.opening_balance, ca.current_balance
  FROM financial_years fy CROSS JOIN cash_accounts ca
 WHERE fy.start_date = @fy_start
   AND NOT EXISTS (
       SELECT 1 FROM financial_year_balances fyb
        WHERE fyb.financial_year_id = fy.id AND fyb.entity_type = 'cash_account' AND fyb.entity_id = ca.id
   );

INSERT INTO financial_year_balances(financial_year_id, entity_type, entity_id, opening_balance, closing_balance)
SELECT fy.id, 'bank_account', ba.id, ba.opening_balance, ba.current_balance
  FROM financial_years fy CROSS JOIN bank_accounts ba
 WHERE fy.start_date = @fy_start
   AND NOT EXISTS (
       SELECT 1 FROM financial_year_balances fyb
        WHERE fyb.financial_year_id = fy.id AND fyb.entity_type = 'bank_account' AND fyb.entity_id = ba.id
   );

INSERT INTO financial_year_balances(financial_year_id, entity_type, entity_id, opening_balance, closing_balance)
SELECT fy.id, 'chart_of_account', coa.id, coa.opening_balance, coa.current_balance
  FROM financial_years fy CROSS JOIN chart_of_accounts coa
 WHERE fy.start_date = @fy_start
   AND NOT EXISTS (
       SELECT 1 FROM financial_year_balances fyb
        WHERE fyb.financial_year_id = fy.id AND fyb.entity_type = 'chart_of_account' AND fyb.entity_id = coa.id
   );
