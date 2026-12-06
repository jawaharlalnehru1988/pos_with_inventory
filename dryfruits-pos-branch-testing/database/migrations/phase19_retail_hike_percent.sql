-- Phase 19: configurable retail hike percentage (default 25%).
INSERT INTO settings (setting_key, setting_value, group_name, description)
VALUES ('retail_hike_percent', '25', 'pricing', 'Retail hike over the GST-inclusive purchase price')
ON DUPLICATE KEY UPDATE
    description = VALUES(description);
