-- Phase 16: pack units required by the retail price calculation.
-- conversion_to_base is the gram weight of one unit, so the new rows also
-- feed the pack-price formula used by ProductPricingService.
INSERT IGNORE INTO units (id, name, symbol, conversion_to_base, description, status) VALUES
    (9, '20 Gram',  '20g', 20.000000, '20 g pack', 1),
    (10, '50 Gram', '50g', 50.000000, '50 g pack', 1);

-- Retail, MRP and pack prices are derived from a GST-inclusive purchase price,
-- so catalogue prices must not have GST added a second time.
INSERT INTO settings (setting_key, setting_value, group_name, description)
VALUES ('gst_inclusive_pricing', '1', 'gst', 'Retail, MRP and pack prices already include GST')
ON DUPLICATE KEY UPDATE
    setting_value = '1',
    description = VALUES(description);
