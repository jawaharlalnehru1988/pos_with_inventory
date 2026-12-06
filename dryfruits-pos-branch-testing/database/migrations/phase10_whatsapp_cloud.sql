-- Official Meta WhatsApp Cloud API: credentials, delivery log, opt-in flags,
-- automatic sale/purchase bill sending and permissions. Safe to run twice.

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE customers ADD COLUMN whatsapp_opt_in TINYINT(1) NOT NULL DEFAULT 1 AFTER phone',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers' AND COLUMN_NAME = 'whatsapp_opt_in'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE suppliers ADD COLUMN whatsapp_opt_in TINYINT(1) NOT NULL DEFAULT 1 AFTER phone',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'suppliers' AND COLUMN_NAME = 'whatsapp_opt_in'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO settings (setting_key, setting_value, group_name, description, updated_at) VALUES
    ('whatsapp_enabled', '1', 'whatsapp', 'Enable official WhatsApp Cloud API sending', NOW()),
    ('whatsapp_access_token', '', 'whatsapp', 'Meta access token, encrypted at rest by the application', NULL),
    ('whatsapp_phone_number_id', '', 'whatsapp', 'Meta WhatsApp business phone number ID', NULL),
    ('whatsapp_business_account_id', '', 'whatsapp', 'WhatsApp Business Account ID shown in the webhook payload', NULL),
    ('whatsapp_api_version', 'v24.0', 'whatsapp', 'Meta Graph API version', NULL),
    ('whatsapp_webhook_verify_token', '', 'whatsapp', 'Secret token used to verify the Meta webhook', NULL),
    ('whatsapp_app_secret', '', 'whatsapp', 'Meta app secret used to verify webhook signatures', NULL),
    ('whatsapp_sale_template', 'sale_bill', 'whatsapp', 'Approved utility template used for sale bills', NULL),
    ('whatsapp_purchase_template', 'purchase_bill', 'whatsapp', 'Approved utility template used for purchase bills', NULL),
    ('whatsapp_offer_template', 'product_offer', 'whatsapp', 'Approved template used for product offers', NULL),
    ('whatsapp_language_code', 'en', 'whatsapp', 'Language code of the approved templates', NULL),
    ('whatsapp_require_opt_in', '1', 'whatsapp', 'Only send to customers and suppliers marked as opted in', NULL),
    ('whatsapp_auto_send_sale', '1', 'whatsapp', 'Automatically send a sale bill after a completed POS sale', NULL),
    ('whatsapp_auto_send_purchase', '1', 'whatsapp', 'Automatically send a purchase bill after recording a purchase', NULL);

CREATE TABLE IF NOT EXISTS whatsapp_messages (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    direction ENUM('outbound','inbound') NOT NULL DEFAULT 'outbound',
    recipient VARCHAR(20) NOT NULL,
    reference_type ENUM('sale','purchase','offer','test','status') NOT NULL,
    reference_id INT UNSIGNED NOT NULL DEFAULT 0,
    customer_id INT UNSIGNED NULL,
    supplier_id INT UNSIGNED NULL,
    template_name VARCHAR(100) NOT NULL DEFAULT '',
    message_id VARCHAR(150) NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'queued',
    error_message TEXT NULL,
    request_payload TEXT NULL,
    response_payload TEXT NULL,
    sent_by INT UNSIGNED NULL,
    sent_at DATETIME NOT NULL,
    status_updated_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY ix_whatsapp_messages_message_id (message_id),
    KEY ix_whatsapp_messages_recipient (recipient),
    KEY ix_whatsapp_messages_reference (reference_type, reference_id),
    KEY ix_whatsapp_messages_status (status),
    KEY ix_whatsapp_messages_sent_at (sent_at),
    KEY fk_whatsapp_messages_sender (sent_by),
    CONSTRAINT fk_whatsapp_messages_sender FOREIGN KEY (sent_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (id, name, module, description) VALUES
    (84, 'whatsapp.view',      'settings', 'View WhatsApp Cloud API delivery logs'),
    (85, 'whatsapp.send',      'sales',    'Send bills and offers through the WhatsApp Cloud API'),
    (86, 'whatsapp.configure', 'settings', 'Configure WhatsApp Cloud API credentials and templates');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 2, id FROM permissions WHERE name IN ('whatsapp.view', 'whatsapp.send');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 3, id FROM permissions WHERE name IN ('whatsapp.view', 'whatsapp.send');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 4, id FROM permissions WHERE name IN ('whatsapp.view', 'whatsapp.send');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 5, id FROM permissions WHERE name IN ('whatsapp.view');
