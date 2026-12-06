-- Reward points on completed sales, customer claims and admin approval.
-- Safe to run on a fresh or already upgraded database, and safe to run twice.

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE sales ADD COLUMN reward_points_earned INT UNSIGNED NOT NULL DEFAULT 0 AFTER round_off',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales' AND COLUMN_NAME = 'reward_points_earned'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO settings (setting_key, setting_value, group_name, description) VALUES
    ('reward_points_enabled', '1', 'rewards', 'Enable reward points on completed sales'),
    ('reward_points_rate', '100', 'rewards', 'Rupees spent per 1 reward point'),
    ('reward_point_value', '1', 'rewards', 'Rupee value of 1 reward point when claimed'),
    ('reward_points_expiry_days', '365', 'rewards', 'Days after a sale before its reward points expire'),
    ('reward_claim_prefix', 'RCL', 'rewards', 'Reward claim number prefix');

CREATE TABLE IF NOT EXISTS reward_claims (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    claim_no VARCHAR(50) NOT NULL,
    customer_id INT UNSIGNED NOT NULL,
    points INT UNSIGNED NOT NULL,
    claim_date DATE NOT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    approved_points INT UNSIGNED NULL,
    approved_by INT UNSIGNED NULL,
    approved_at DATETIME NULL,
    rejection_reason VARCHAR(255) NULL,
    notes TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reward_claims_number (claim_no),
    KEY ix_reward_claims_customer (customer_id),
    KEY ix_reward_claims_status (status),
    CONSTRAINT fk_reward_claims_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reward_points_ledger (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id INT UNSIGNED NOT NULL,
    sale_id INT UNSIGNED NULL,
    claim_id INT UNSIGNED NULL,
    type ENUM('earn','adjust','claim','expire') NOT NULL,
    points INT NOT NULL,
    description VARCHAR(255) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_reward_ledger_customer (customer_id),
    KEY ix_reward_ledger_sale (sale_id),
    KEY ix_reward_ledger_claim (claim_id),
    KEY ix_reward_ledger_type (type),
    CONSTRAINT fk_reward_ledger_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE RESTRICT,
    CONSTRAINT fk_reward_ledger_sale FOREIGN KEY (sale_id) REFERENCES sales (id) ON DELETE RESTRICT,
    CONSTRAINT fk_reward_ledger_claim FOREIGN KEY (claim_id) REFERENCES reward_claims (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (id, name, module, description) VALUES
    (81, 'rewards.view',    'sales', 'View customer reward points and claims'),
    (82, 'rewards.claim',   'sales', 'Create customer reward claims'),
    (83, 'rewards.approve', 'sales', 'Approve or reject customer reward claims');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 2, id FROM permissions WHERE name IN ('rewards.view', 'rewards.claim', 'rewards.approve');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 3, id FROM permissions WHERE name IN ('rewards.view', 'rewards.claim');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 4, id FROM permissions WHERE name IN ('rewards.view');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 5, id FROM permissions WHERE name IN ('rewards.view');
