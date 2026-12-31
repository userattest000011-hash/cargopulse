-- CargoPulse seed data
USE smart_shipment_db;

-- Settings (admin-configurable)
INSERT INTO settings (`key`, `value`, description) VALUES
('volumetric_divisor', '5000', 'Divisor for volumetric weight (cm^3/kg)'),
('tax_percent', '5.00', 'Tax percent applied to subtotal'),
('demo_mode_enabled', '0', 'Admin demo mode toggle (SIMULATED)'),
('default_currency', 'INR', 'Currency code'),
('otp_expiry_minutes', '30', 'Delivery OTP validity window (informational)'),
('company_name', 'CargoPulse', 'Display name'),
('support_email', 'support@cargopulse.local', 'Support contact');

-- Users (one per role)
INSERT INTO users (id, role, name, email, phone, password_hash, status) VALUES
(1, 'admin', 'System Admin', 'admin@cargopulse.local', '9000000001', '$2y$10$1chhKksllr76QBFy.AL4FO0Eg0LxlElGgDgRr7k0pOVbQhVx6eihS', 'active'),
(2, 'customer', 'Anita Desai', 'customer@cargopulse.local', '9000000002', '$2y$10$9F7wX754zQ7/YyZhid31g.Jm.69yDuO4S2JpeMKhUcNNkm3gt2cTa', 'active'),
(3, 'transporter', 'Ravi Kulkarni', 'transporter@cargopulse.local', '9000000003', '$2y$10$jSJ5wvh0AFyMTCpAfh3FAe4W8Yh/YTeBgBivJvd/lHXFtYErsb3uq', 'active'),
(4, 'driver', 'Suresh Patil', 'driver@cargopulse.local', '9000000004', '$2y$10$g02bLvjbNjCl7jqfxo01euKpm3Iamx2Vj01r2ejfnMJQjxxMiL8SW', 'active'),
(5, 'transporter', 'Meera Logistics', 'transporter2@cargopulse.local', '9000000005', '$2y$10$jSJ5wvh0AFyMTCpAfh3FAe4W8Yh/YTeBgBivJvd/lHXFtYErsb3uq', 'pending');

-- Customer profile
INSERT INTO industries (id, user_id, company_name, gst_number, address, city, state, pincode) VALUES
(1, 2, 'Desai Manufacturing Pvt Ltd', '29ABCDE1234F1Z5', 'Plot 12, Udyambag Industrial Estate', 'Belagavi', 'Karnataka', '590008');

-- Transporter profiles
INSERT INTO transporters (id, user_id, company_name, gst_number, license_number, address, city, state, pincode, approved_at, approved_by) VALUES
(1, 3, 'Kulkarni Transports', '29KLMNO5678P1Z2', 'KA-T-2024-1188', 'MG Road, Near RTO Circle', 'Hubballi', 'Karnataka', '580020', NOW(), 1),
(2, 5, 'Meera Logistics Services', '29PQRST9012Q1Z9', 'KA-T-2025-0455', 'Industrial Area, Peenya', 'Bengaluru', 'Karnataka', '560058', NULL, NULL);

-- Driver profile (belongs to transporter 1)
INSERT INTO drivers (id, user_id, transporter_id, license_number, phone, is_available) VALUES
(1, 4, 1, 'KA-22-2020-004321', '9000000004', 1);

-- Materials
INSERT INTO materials (id, name, description, surcharge_percent, is_active) VALUES
(1, 'General Goods', 'Standard packaged goods', 0.00, 1),
(2, 'Electronics', 'Sensitive electronic equipment', 8.00, 1),
(3, 'Perishable', 'Food / temperature-sensitive items', 12.00, 1),
(4, 'Fragile', 'Glass, ceramics, delicate items', 10.00, 1),
(5, 'Machinery', 'Industrial machinery and parts', 6.00, 1);

-- Vehicles (transporter 1) - sample fleet (sample rates for demo)
INSERT INTO vehicles (id, transporter_id, name, vehicle_type, reg_number, capacity_kg, rate_per_tonne_km, base_fee, min_charge, avg_speed_kmph, status) VALUES
(1, 1, 'Tata Ace', 'Mini Truck', 'KA-22-MG-1122', 1000.00, 12.00, 250.00, 600.00, 35.00, 'active'),
(2, 1, 'Eicher 14ft', 'Light Truck', 'KA-25-TR-3344', 4000.00, 8.00, 500.00, 1200.00, 40.00, 'active'),
(3, 1, 'Ashok Leyland 20ft', 'Medium Truck', 'KA-01-AB-7788', 9000.00, 6.00, 900.00, 2500.00, 45.00, 'active');

-- Rates (sample rates, labelled as sample for demo)
-- These are transporter-specific rate cards; pricing engine can also fall back to vehicle rates.
INSERT INTO rates (id, transporter_id, material_id, vehicle_id, rate_per_tonne_km, base_fee, min_charge, express_surcharge_percent, is_active) VALUES
(1, 1, 1, 1, 12.00, 250.00, 600.00, 15.00, 1),
(2, 1, 1, 2, 8.00, 500.00, 1200.00, 15.00, 1),
(3, 1, 1, 3, 6.00, 900.00, 2500.00, 15.00, 1),
(4, 1, 5, 3, 7.00, 1000.00, 2800.00, 18.00, 1);

-- Sample shipments (Karnataka routes) for demo/analytics
INSERT INTO shipments (
  id, tracking_id, customer_id, transporter_id, driver_id, vehicle_id, material_id,
  pickup_address, pickup_city, pickup_lat, pickup_lng,
  drop_address, drop_city, drop_lat, drop_lng,
  distance_km, distance_source, actual_weight_kg, length_cm, width_cm, height_cm, packages,
  chargeable_weight_kg, is_express, price_breakdown_json, total_amount, status,
  delivery_otp, requested_at, accepted_at, assigned_at, picked_up_at, delivered_at, expected_delivery_at, notes
) VALUES
(1, 'CP-2026-100001', 2, 1, 1, 2, 1,
 'Udyambag Industrial Estate, Belagavi', 'Belagavi', 15.8497, 74.4977,
 'Navanagar, Hubballi', 'Hubballi', 15.3647, 75.1240,
 105.00, 'estimated', 1200.00, 180.00, 120.00, 100.00, 4,
 1728.00, 0,
 '{"actual_kg": 1200, "volumetric_kg": 1728, "chargeable_kg": 1728, "volumetric_divisor": 5000, "distance_km": 105, "distance_source": "estimated", "rate_per_tonne_km": 8, "base_fee": 500, "min_charge": 1200, "freight": 1951.52, "material_surcharge_percent": 0, "material_surcharge": 0, "express_fee": 0, "tax_percent": 5, "tax_amount": 97.58, "total": 2049.1, "currency": "INR", "vehicle_name": "Eicher 14ft", "is_sample_rate": true}',
 2049.10, 'DELIVERED',
 '482913', DATE_SUB(NOW(), INTERVAL 5 DAY), DATE_SUB(NOW(), INTERVAL 5 DAY), DATE_SUB(NOW(), INTERVAL 4 DAY), DATE_SUB(NOW(), INTERVAL 4 DAY), DATE_SUB(NOW(), INTERVAL 3 DAY), DATE_SUB(NOW(), INTERVAL 4 DAY),
 'Sample delivered shipment (Belagavi to Hubballi)'),
(2, 'CP-2026-100002', 2, 1, 1, 3, 5,
 'Udyambag Industrial Estate, Belagavi', 'Belagavi', 15.8497, 74.4977,
 'Peenya Industrial Area, Bengaluru', 'Bengaluru', 13.0285, 77.5150,
 505.00, 'estimated', 3500.00, 220.00, 140.00, 120.00, 2,
 3500.00, 1,
 '{"actual_kg": 3500, "volumetric_kg": 1478.4, "chargeable_kg": 3500, "volumetric_divisor": 5000, "distance_km": 505, "distance_source": "estimated", "rate_per_tonne_km": 7, "base_fee": 1000, "min_charge": 2800, "freight": 13372.5, "material_surcharge_percent": 6, "material_surcharge": 802.35, "express_fee": 2407.05, "express_surcharge_percent": 18, "tax_percent": 5, "tax_amount": 829.1, "total": 17411.0, "currency": "INR", "vehicle_name": "Ashok Leyland 20ft", "is_sample_rate": true}',
 17411.00, 'IN_TRANSIT',
 '731204', DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY), NULL, DATE_ADD(NOW(), INTERVAL 1 DAY),
 'Sample in-transit shipment (Belagavi to Bengaluru)'),
(3, 'CP-2026-100003', 2, 1, NULL, 1, 1,
 'Desai Warehouse, Hubballi', 'Hubballi', 15.3647, 75.1240,
 'MG Road, Belagavi', 'Belagavi', 15.8609, 74.5120,
 100.00, 'estimated', 300.00, 60.00, 50.00, 40.00, 2,
 300.00, 0,
 '{"actual_kg": 300, "volumetric_kg": 48, "chargeable_kg": 300, "volumetric_divisor": 5000, "distance_km": 100, "distance_source": "estimated", "rate_per_tonne_km": 12, "base_fee": 250, "min_charge": 600, "freight": 610, "material_surcharge_percent": 0, "material_surcharge": 0, "express_fee": 0, "tax_percent": 5, "tax_amount": 30.5, "total": 640.5, "currency": "INR", "vehicle_name": "Tata Ace", "is_sample_rate": true}',
 640.50, 'REQUESTED',
 '119204', DATE_SUB(NOW(), INTERVAL 3 HOUR), NULL, NULL, NULL, NULL, DATE_ADD(NOW(), INTERVAL 1 DAY),
 'Sample requested shipment (Hubballi to Belagavi)');

-- Tracking history for sample shipments
INSERT INTO tracking (shipment_id, status, note, lat, lng, actor_user_id, created_at) VALUES
(1, 'REQUESTED', 'Booking created', 15.8497, 74.4977, 2, DATE_SUB(NOW(), INTERVAL 5 DAY)),
(1, 'ACCEPTED', 'Accepted by transporter', 15.8497, 74.4977, 3, DATE_SUB(NOW(), INTERVAL 5 DAY)),
(1, 'ASSIGNED', 'Driver Suresh Patil assigned', 15.8497, 74.4977, 3, DATE_SUB(NOW(), INTERVAL 4 DAY)),
(1, 'PICKED_UP', 'Pickup confirmed', 15.8497, 74.4977, 4, DATE_SUB(NOW(), INTERVAL 4 DAY)),
(1, 'IN_TRANSIT', 'On the way to Hubballi', 15.6000, 74.8000, 4, DATE_SUB(NOW(), INTERVAL 4 DAY)),
(1, 'OUT_FOR_DELIVERY', 'Out for delivery', 15.3700, 75.1100, 4, DATE_SUB(NOW(), INTERVAL 3 DAY)),
(1, 'DELIVERED', 'Delivered (OTP verified)', 15.3647, 75.1240, 4, DATE_SUB(NOW(), INTERVAL 3 DAY)),
(2, 'REQUESTED', 'Booking created', 15.8497, 74.4977, 2, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 'ACCEPTED', 'Accepted by transporter', 15.8497, 74.4977, 3, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 'ASSIGNED', 'Driver Suresh Patil assigned', 15.8497, 74.4977, 3, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 'PICKED_UP', 'Pickup confirmed', 15.8497, 74.4977, 4, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(2, 'IN_TRANSIT', 'Moving towards Bengaluru', 14.8000, 75.5000, 4, DATE_SUB(NOW(), INTERVAL 20 HOUR)),
(3, 'REQUESTED', 'Booking created', 15.3647, 75.1240, 2, DATE_SUB(NOW(), INTERVAL 3 HOUR));

-- Sample location pings for in-transit shipment
INSERT INTO locations (shipment_id, driver_id, lat, lng, speed_kmph, heading_deg, recorded_at) VALUES
(2, 1, 15.8497, 74.4977, 0.00, 120.00, DATE_SUB(NOW(), INTERVAL 20 HOUR)),
(2, 1, 15.4000, 75.0000, 42.00, 120.00, DATE_SUB(NOW(), INTERVAL 18 HOUR)),
(2, 1, 14.8000, 75.5000, 45.00, 130.00, DATE_SUB(NOW(), INTERVAL 16 HOUR)),
(2, 1, 14.2000, 76.1000, 48.00, 130.00, DATE_SUB(NOW(), INTERVAL 12 HOUR));

-- Sample notification
INSERT INTO notifications (user_id, shipment_id, type, title, message, is_read) VALUES
(2, 2, 'shipment_status', 'Shipment in transit', 'Your shipment CP-2026-100002 is now in transit towards Bengaluru.', 0),
(3, 3, 'new_booking', 'New booking request', 'New booking CP-2026-100003 (Hubballi to Belagavi) is waiting for your action.', 0);

-- Audit log seed
INSERT INTO audit_log (actor_user_id, action, entity_type, entity_id, details_json, ip_address) VALUES
(1, 'seed.loaded', 'system', NULL, '{"note":"Initial CargoPulse seed data loaded"}', '127.0.0.1');
