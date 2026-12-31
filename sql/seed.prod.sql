-- CargoPulse production seed (no demo users)
USE smart_shipment_db;

INSERT INTO settings (`key`, `value`, description) VALUES
('volumetric_divisor', '5000', 'Divisor for volumetric weight (cm^3/kg)'),
('tax_percent', '5.00', 'Tax percent applied to subtotal'),
('demo_mode_enabled', '0', 'Admin demo mode toggle (SIMULATED)'),
('default_currency', 'INR', 'Currency code'),
('otp_expiry_minutes', '30', 'Delivery OTP validity window (informational)'),
('company_name', 'CargoPulse', 'Display name'),
('support_email', '', 'Support contact')
ON DUPLICATE KEY UPDATE `value`=VALUES(`value`);

INSERT INTO materials (id, name, description, surcharge_percent, is_active) VALUES
(1, 'General Goods', 'Standard packaged goods', 0.00, 1),
(2, 'Electronics', 'Sensitive electronic equipment', 8.00, 1),
(3, 'Perishable', 'Food / temperature-sensitive items', 12.00, 1),
(4, 'Fragile', 'Glass, ceramics, delicate items', 10.00, 1),
(5, 'Machinery', 'Industrial machinery and parts', 6.00, 1)
ON DUPLICATE KEY UPDATE name=VALUES(name);
