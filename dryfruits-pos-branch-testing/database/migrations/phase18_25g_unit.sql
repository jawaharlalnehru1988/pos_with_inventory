-- Phase 18: 25 g pack unit used by the retail price rule
-- (25 g selling price = retail / 40 + 5, rounded to the nearest rupee).
INSERT IGNORE INTO units (id, name, symbol, conversion_to_base, description, status) VALUES
    (11, '25 Gram', '25g', 25.000000, '25 g pack', 1);
