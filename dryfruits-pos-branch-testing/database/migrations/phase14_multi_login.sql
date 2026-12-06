-- Per-user approval for simultaneous logins.
-- Hub Administrator accounts are always allowed; every other account is limited
-- to one active session until the hub Administrator approves multiple logins.
-- Safe to run more than once.

SET @multilogin_column_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'allow_multiple_logins'
);
SET @multilogin_column_sql = IF(@multilogin_column_exists = 0,
    'ALTER TABLE users ADD COLUMN allow_multiple_logins TINYINT(1) NOT NULL DEFAULT 0 AFTER status',
    'SELECT 1'
);
PREPARE multilogin_column_stmt FROM @multilogin_column_sql;
EXECUTE multilogin_column_stmt;
DEALLOCATE PREPARE multilogin_column_stmt;

CREATE TABLE IF NOT EXISTS user_sessions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    session_token CHAR(64) NOT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    logged_in_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    logged_out_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_sessions_token (session_token),
    KEY ix_user_sessions_active (user_id, logged_out_at, last_seen_at),
    CONSTRAINT fk_user_sessions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (id, name, module, description) VALUES
    (96, 'users.multilogin.approve', 'users', 'Approve simultaneous logins for individual users');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
  FROM roles r
  JOIN permissions p ON p.name = 'users.multilogin.approve'
 WHERE r.name = 'Administrator';
