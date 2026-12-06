-- Email password reset: single-use tokens, CAPTCHA-protected forms,
-- SMTP settings and delivery log. Safe to run twice.

CREATE TABLE IF NOT EXISTS password_reset_tokens (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    email VARCHAR(150) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    requested_ip VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_password_reset_token_hash (token_hash),
    KEY ix_password_reset_user (user_id, created_at),
    KEY ix_password_reset_email (email, created_at),
    KEY ix_password_reset_expiry (expires_at),
    CONSTRAINT fk_password_reset_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mail_log (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    recipient VARCHAR(150) NOT NULL,
    subject VARCHAR(200) NOT NULL,
    body TEXT NOT NULL,
    purpose VARCHAR(40) NOT NULL DEFAULT 'general',
    transport VARCHAR(20) NOT NULL DEFAULT 'smtp',
    status ENUM('sent','failed','logged') NOT NULL DEFAULT 'failed',
    error_message TEXT NULL,
    sent_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_mail_log_recipient (recipient),
    KEY ix_mail_log_purpose (purpose),
    KEY ix_mail_log_status (status),
    KEY ix_mail_log_created (created_at),
    KEY fk_mail_log_sender (sent_by),
    CONSTRAINT fk_mail_log_sender FOREIGN KEY (sent_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (setting_key, setting_value, group_name, description) VALUES
    ('app_public_url', '', 'email', 'Public URL used in emailed password-reset links'),
    ('mail_transport', 'smtp', 'email', 'Email transport: smtp or log'),
    ('mail_from_address', '', 'email', 'Sender email address'),
    ('mail_from_name', 'Dry Fruits POS', 'email', 'Sender display name'),
    ('mail_smtp_host', '', 'email', 'SMTP server host'),
    ('mail_smtp_port', '587', 'email', 'SMTP server port'),
    ('mail_smtp_security', 'tls', 'email', 'SMTP security: none, tls or ssl'),
    ('mail_smtp_auth', '1', 'email', 'Authenticate with the SMTP server'),
    ('mail_smtp_username', '', 'email', 'SMTP username'),
    ('mail_smtp_password', '', 'email', 'SMTP password, encrypted at rest by the application'),
    ('mail_crypto_key', '', 'email', 'Application-generated key used to encrypt the SMTP password'),
    ('password_reset_ttl', '30', 'email', 'Password reset link lifetime in minutes');

INSERT IGNORE INTO permissions (id, name, module, description) VALUES
    (94, 'mail.view',      'settings', 'View email settings and delivery log'),
    (95, 'mail.configure', 'settings', 'Configure email settings and send test messages');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions WHERE name IN ('mail.view', 'mail.configure');
