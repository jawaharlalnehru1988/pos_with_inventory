-- Provider-neutral GSTIN address lookup.
-- Adds supplier city/pincode storage and encrypted provider settings.
-- Safe to run more than once.

SET @gstin_city_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'suppliers' AND COLUMN_NAME = 'city'
);
SET @gstin_city_sql = IF(@gstin_city_exists = 0,
    'ALTER TABLE suppliers ADD COLUMN city VARCHAR(120) NULL AFTER state_code',
    'SELECT 1'
);
PREPARE gstin_city_stmt FROM @gstin_city_sql;
EXECUTE gstin_city_stmt;
DEALLOCATE PREPARE gstin_city_stmt;

SET @gstin_pincode_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'suppliers' AND COLUMN_NAME = 'pincode'
);
SET @gstin_pincode_sql = IF(@gstin_pincode_exists = 0,
    'ALTER TABLE suppliers ADD COLUMN pincode VARCHAR(20) NULL AFTER city',
    'SELECT 1'
);
PREPARE gstin_pincode_stmt FROM @gstin_pincode_sql;
EXECUTE gstin_pincode_stmt;
DEALLOCATE PREPARE gstin_pincode_stmt;

INSERT IGNORE INTO settings (setting_key, setting_value, group_name, description) VALUES
    ('gstin_lookup_enabled', '0', 'gst_lookup', 'Enable GSTIN address lookup on supplier forms'),
    ('gstin_lookup_url', '', 'gst_lookup', 'HTTPS provider endpoint containing the {gstin} placeholder'),
    ('gstin_lookup_api_key', '', 'gst_lookup', 'GSTIN provider API key, encrypted at rest by the application'),
    ('gstin_lookup_auth_header', 'Authorization', 'gst_lookup', 'HTTP header used to send the provider API key'),
    ('gstin_lookup_auth_prefix', 'Bearer', 'gst_lookup', 'Prefix before the API key: Bearer, Token, blank for raw, or None'),
    ('gstin_lookup_crypto_key', '', 'gst_lookup', 'Application-generated key used to encrypt the provider API key');
