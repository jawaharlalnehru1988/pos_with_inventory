-- Phase 4 add-on: configurable best-before alerts.
-- Run after phase4_customer_details.sql on an existing installation.

SET NAMES utf8mb4;

ALTER TABLE products
    ADD COLUMN best_before_alert_days SMALLINT UNSIGNED NULL DEFAULT NULL AFTER best_before;

INSERT IGNORE INTO settings (setting_key, setting_value, group_name, description) VALUES
    ('best_before_alert_enabled', '1', 'best_before', 'Enable best-before alerts'),
    ('best_before_alert_days', '30', 'best_before', 'Global alert window in days before best-before or expiry'),
    ('best_before_critical_days', '7', 'best_before', 'Days remaining that count as critical'),
    ('best_before_alert_pos', '1', 'best_before', 'Show best-before warnings on the POS screen'),
    ('best_before_include_expired', '1', 'best_before', 'Include already expired batches in alerts'),
    ('best_before_alert_message', '', 'best_before', 'Custom message shown with best-before alerts');
