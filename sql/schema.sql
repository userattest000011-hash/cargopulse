-- CargoPulse schema
-- Database: smart_shipment_db

CREATE DATABASE IF NOT EXISTS smart_shipment_db
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE smart_shipment_db;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS audit_log;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS ratings;
DROP TABLE IF EXISTS events;
DROP TABLE IF EXISTS messages;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS locations;
DROP TABLE IF EXISTS tracking;
DROP TABLE IF EXISTS shipments;
DROP TABLE IF EXISTS rates;
DROP TABLE IF EXISTS materials;
DROP TABLE IF EXISTS vehicles;
DROP TABLE IF EXISTS drivers;
DROP TABLE IF EXISTS transporters;
DROP TABLE IF EXISTS industries;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role ENUM('customer','transporter','driver','admin') NOT NULL,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  phone VARCHAR(20) DEFAULT NULL,
  password_hash VARCHAR(255) NOT NULL,
  status ENUM('active','pending','suspended','rejected') NOT NULL DEFAULT 'active',
  avatar_path VARCHAR(255) DEFAULT NULL,
  last_login_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_users_role (role),
  INDEX idx_users_status (status)
) ENGINE=InnoDB;

CREATE TABLE industries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL UNIQUE,
  company_name VARCHAR(150) NOT NULL,
  gst_number VARCHAR(30) DEFAULT NULL,
  address TEXT DEFAULT NULL,
  city VARCHAR(80) DEFAULT NULL,
  state VARCHAR(80) DEFAULT NULL,
  pincode VARCHAR(10) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_industries_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE transporters (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL UNIQUE,
  company_name VARCHAR(150) NOT NULL,
  gst_number VARCHAR(30) DEFAULT NULL,
  license_number VARCHAR(60) DEFAULT NULL,
  address TEXT DEFAULT NULL,
  city VARCHAR(80) DEFAULT NULL,
  state VARCHAR(80) DEFAULT NULL,
  pincode VARCHAR(10) DEFAULT NULL,
  approved_at DATETIME DEFAULT NULL,
  approved_by INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_transporters_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_transporters_approved_by FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_transporters_approved (approved_at)
) ENGINE=InnoDB;

CREATE TABLE drivers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL UNIQUE,
  transporter_id INT UNSIGNED NOT NULL,
  license_number VARCHAR(60) DEFAULT NULL,
  phone VARCHAR(20) DEFAULT NULL,
  is_available TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_drivers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_drivers_transporter FOREIGN KEY (transporter_id) REFERENCES transporters(id) ON DELETE CASCADE,
  INDEX idx_drivers_transporter (transporter_id),
  INDEX idx_drivers_available (is_available)
) ENGINE=InnoDB;

CREATE TABLE vehicles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transporter_id INT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  vehicle_type VARCHAR(60) NOT NULL,
  reg_number VARCHAR(40) NOT NULL,
  capacity_kg DECIMAL(10,2) NOT NULL,
  rate_per_tonne_km DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  base_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  min_charge DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  avg_speed_kmph DECIMAL(6,2) NOT NULL DEFAULT 40.00,
  status ENUM('active','inactive','maintenance') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_vehicles_transporter FOREIGN KEY (transporter_id) REFERENCES transporters(id) ON DELETE CASCADE,
  UNIQUE KEY uq_vehicle_reg_transporter (transporter_id, reg_number),
  INDEX idx_vehicles_transporter (transporter_id),
  INDEX idx_vehicles_status (status),
  INDEX idx_vehicles_capacity (capacity_kg)
) ENGINE=InnoDB;

CREATE TABLE materials (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  description VARCHAR(255) DEFAULT NULL,
  surcharge_percent DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE rates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transporter_id INT UNSIGNED NOT NULL,
  material_id INT UNSIGNED DEFAULT NULL,
  vehicle_id INT UNSIGNED DEFAULT NULL,
  rate_per_tonne_km DECIMAL(10,2) NOT NULL,
  base_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  min_charge DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  express_surcharge_percent DECIMAL(6,2) NOT NULL DEFAULT 15.00,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_rates_transporter FOREIGN KEY (transporter_id) REFERENCES transporters(id) ON DELETE CASCADE,
  CONSTRAINT fk_rates_material FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE SET NULL,
  CONSTRAINT fk_rates_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE SET NULL,
  INDEX idx_rates_transporter (transporter_id),
  INDEX idx_rates_material (material_id),
  INDEX idx_rates_vehicle (vehicle_id)
) ENGINE=InnoDB;

CREATE TABLE shipments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tracking_id VARCHAR(20) NOT NULL UNIQUE,
  customer_id INT UNSIGNED NOT NULL,
  transporter_id INT UNSIGNED NOT NULL,
  driver_id INT UNSIGNED DEFAULT NULL,
  vehicle_id INT UNSIGNED DEFAULT NULL,
  material_id INT UNSIGNED DEFAULT NULL,
  pickup_address TEXT NOT NULL,
  pickup_city VARCHAR(80) DEFAULT NULL,
  pickup_lat DECIMAL(10,7) NOT NULL,
  pickup_lng DECIMAL(10,7) NOT NULL,
  drop_address TEXT NOT NULL,
  drop_city VARCHAR(80) DEFAULT NULL,
  drop_lat DECIMAL(10,7) NOT NULL,
  drop_lng DECIMAL(10,7) NOT NULL,
  distance_km DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  distance_source ENUM('osrm','estimated') NOT NULL DEFAULT 'estimated',
  actual_weight_kg DECIMAL(10,2) NOT NULL,
  length_cm DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  width_cm DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  height_cm DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  packages INT UNSIGNED NOT NULL DEFAULT 1,
  chargeable_weight_kg DECIMAL(10,2) NOT NULL,
  is_express TINYINT(1) NOT NULL DEFAULT 0,
  price_breakdown_json JSON NOT NULL,
  total_amount DECIMAL(12,2) NOT NULL,
  status ENUM('REQUESTED','ACCEPTED','ASSIGNED','PICKED_UP','IN_TRANSIT','OUT_FOR_DELIVERY','DELIVERED','REJECTED','CANCELLED') NOT NULL DEFAULT 'REQUESTED',
  delivery_otp CHAR(6) DEFAULT NULL,
  delivery_photo_path VARCHAR(255) DEFAULT NULL,
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  accepted_at DATETIME DEFAULT NULL,
  assigned_at DATETIME DEFAULT NULL,
  picked_up_at DATETIME DEFAULT NULL,
  delivered_at DATETIME DEFAULT NULL,
  cancelled_at DATETIME DEFAULT NULL,
  expected_delivery_at DATETIME DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_shipments_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_shipments_transporter FOREIGN KEY (transporter_id) REFERENCES transporters(id) ON DELETE RESTRICT,
  CONSTRAINT fk_shipments_driver FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE SET NULL,
  CONSTRAINT fk_shipments_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE SET NULL,
  CONSTRAINT fk_shipments_material FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE SET NULL,
  INDEX idx_shipments_tracking (tracking_id),
  INDEX idx_shipments_status (status),
  INDEX idx_shipments_customer (customer_id),
  INDEX idx_shipments_transporter (transporter_id),
  INDEX idx_shipments_driver (driver_id),
  INDEX idx_shipments_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE tracking (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  shipment_id INT UNSIGNED NOT NULL,
  status ENUM('REQUESTED','ACCEPTED','ASSIGNED','PICKED_UP','IN_TRANSIT','OUT_FOR_DELIVERY','DELIVERED','REJECTED','CANCELLED') NOT NULL,
  note VARCHAR(255) DEFAULT NULL,
  lat DECIMAL(10,7) DEFAULT NULL,
  lng DECIMAL(10,7) DEFAULT NULL,
  actor_user_id INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_tracking_shipment FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE CASCADE,
  CONSTRAINT fk_tracking_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_tracking_shipment (shipment_id),
  INDEX idx_tracking_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE locations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  shipment_id INT UNSIGNED NOT NULL,
  driver_id INT UNSIGNED NOT NULL,
  lat DECIMAL(10,7) NOT NULL,
  lng DECIMAL(10,7) NOT NULL,
  speed_kmph DECIMAL(6,2) DEFAULT NULL,
  heading_deg DECIMAL(6,2) DEFAULT NULL,
  recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_locations_shipment FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE CASCADE,
  CONSTRAINT fk_locations_driver FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE,
  INDEX idx_locations_shipment_time (shipment_id, recorded_at),
  INDEX idx_locations_driver (driver_id)
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  shipment_id INT UNSIGNED DEFAULT NULL,
  type VARCHAR(50) NOT NULL,
  title VARCHAR(150) NOT NULL,
  message TEXT NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_notifications_shipment FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE CASCADE,
  INDEX idx_notifications_user_read (user_id, is_read),
  INDEX idx_notifications_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  shipment_id INT UNSIGNED NOT NULL,
  sender_user_id INT UNSIGNED NOT NULL,
  message TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_messages_shipment FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE CASCADE,
  CONSTRAINT fk_messages_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_messages_shipment_time (shipment_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  shipment_id INT UNSIGNED DEFAULT NULL,
  type VARCHAR(50) NOT NULL,
  payload_json JSON NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_events_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_events_shipment FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE CASCADE,
  INDEX idx_events_user_id (user_id, id),
  INDEX idx_events_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE ratings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  shipment_id INT UNSIGNED NOT NULL UNIQUE,
  customer_id INT UNSIGNED NOT NULL,
  transporter_id INT UNSIGNED NOT NULL,
  driver_id INT UNSIGNED DEFAULT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  review TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_ratings_shipment FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE CASCADE,
  CONSTRAINT fk_ratings_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_ratings_transporter FOREIGN KEY (transporter_id) REFERENCES transporters(id) ON DELETE CASCADE,
  CONSTRAINT fk_ratings_driver FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE SET NULL,
  INDEX idx_ratings_transporter (transporter_id)
) ENGINE=InnoDB;

CREATE TABLE payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  shipment_id INT UNSIGNED NOT NULL UNIQUE,
  customer_id INT UNSIGNED NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  method ENUM('simulated_upi','simulated_card','simulated_netbanking','cash') NOT NULL DEFAULT 'simulated_upi',
  status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  reference VARCHAR(60) DEFAULT NULL,
  paid_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_payments_shipment FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE CASCADE,
  CONSTRAINT fk_payments_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_payments_status (status)
) ENGINE=InnoDB;

CREATE TABLE settings (
  `key` VARCHAR(80) PRIMARY KEY,
  `value` VARCHAR(255) NOT NULL,
  description VARCHAR(255) DEFAULT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE audit_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_user_id INT UNSIGNED DEFAULT NULL,
  action VARCHAR(100) NOT NULL,
  entity_type VARCHAR(50) DEFAULT NULL,
  entity_id VARCHAR(50) DEFAULT NULL,
  details_json JSON DEFAULT NULL,
  ip_address VARCHAR(45) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_audit_actor (actor_user_id),
  INDEX idx_audit_action (action),
  INDEX idx_audit_created (created_at)
) ENGINE=InnoDB;
