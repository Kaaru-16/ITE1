-- Teyvat Travel Services: database schema 
-- uns on MySQL 8 and on the MariaDB that ships with XAMPP.
-- Load this first, then seed.sql. Existing tables are left untouched.

CREATE DATABASE IF NOT EXISTS teyvat_travel CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE teyvat_travel;

CREATE TABLE IF NOT EXISTS nations (
    nation_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nation_name VARCHAR(80) NOT NULL,
    PRIMARY KEY (nation_id),
    UNIQUE KEY uq_nations_name (nation_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS packages (
    package_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    package_name VARCHAR(80) NOT NULL,
    package_price DECIMAL(10,2) NOT NULL,
    nation_id BIGINT UNSIGNED NOT NULL,
    description VARCHAR(500) NOT NULL DEFAULT '',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (package_id),
    UNIQUE KEY uq_packages_name (package_name),
    KEY fk_packages_nation (nation_id),
    CONSTRAINT fk_packages_nation FOREIGN KEY (nation_id) REFERENCES nations (nation_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Guild Portal accounts. role: director, admin, or staff.
-- access_status: pending, approved, rejected, disabled, or deleted. booking_access: view, review, view_all, or review_all.
CREATE TABLE IF NOT EXISTS users (
    user_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    display_name VARCHAR(120) NOT NULL,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(50) NOT NULL,
    access_status VARCHAR(12) NOT NULL DEFAULT 'approved',
    profile_photo MEDIUMTEXT DEFAULT NULL,
    booking_access VARCHAR(10) NOT NULL DEFAULT 'review',
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Traveler accounts. delete_after is set when the traveler asks to delete the account.
CREATE TABLE IF NOT EXISTS customer_data (
    customer_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_name VARCHAR(120) NOT NULL,
    customer_email VARCHAR(254) NOT NULL,
    customer_cell VARCHAR(32) DEFAULT NULL,
    password_hash VARCHAR(255) DEFAULT NULL,
    profile_photo MEDIUMTEXT DEFAULT NULL,
    delete_after DATETIME DEFAULT NULL,
    PRIMARY KEY (customer_id),
    KEY customer_data_email_idx (customer_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Scheduled tour departures (seat slots) for a package.
CREATE TABLE IF NOT EXISTS departures (
    departure_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    package_id BIGINT UNSIGNED NOT NULL,
    tour_code VARCHAR(40) NOT NULL,
    itinerary VARCHAR(160) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    departure_city VARCHAR(100) NOT NULL,
    destination_city VARCHAR(100) NOT NULL,
    category VARCHAR(80) NOT NULL DEFAULT '',
    carrier VARCHAR(100) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    downpayment DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    commission DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    capacity INT UNSIGNED NOT NULL,
    handler_id BIGINT UNSIGNED DEFAULT NULL,
    operations_note VARCHAR(240) NOT NULL DEFAULT '',
    published TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (departure_id),
    UNIQUE KEY tour_code (tour_code),
    KEY departures_schedule (published, start_date),
    KEY departures_package_fk (package_id),
    KEY departures_handler_fk (handler_id),
    CONSTRAINT departures_handler_fk FOREIGN KEY (handler_id) REFERENCES users (user_id) ON DELETE SET NULL,
    CONSTRAINT departures_package_fk FOREIGN KEY (package_id) REFERENCES packages (package_id),
    CONSTRAINT departures_capacity_ck CHECK (capacity > 0),
    CONSTRAINT departures_costs_ck CHECK (price >= 0 AND downpayment BETWEEN 0 AND price AND commission BETWEEN 0 AND price),
    CONSTRAINT departures_dates_ck CHECK (end_date >= start_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bookings with their invoice. order_status: Pending, In review, or Confirmed.
-- passengers holds the passenger list as JSON, lead traveler first.
CREATE TABLE IF NOT EXISTS order_details (
    order_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id BIGINT UNSIGNED NOT NULL,
    package_id BIGINT UNSIGNED NOT NULL,
    pax_number INT NOT NULL,
    travel_date VARCHAR(10) NOT NULL,
    order_status CHAR(15) NOT NULL DEFAULT 'Pending',
    order_req TEXT DEFAULT NULL,
    assigned_user_id BIGINT UNSIGNED DEFAULT NULL,
    departure_id BIGINT UNSIGNED DEFAULT NULL,
    departure_rate DECIMAL(10,2) DEFAULT NULL,
    departure_downpayment DECIMAL(10,2) DEFAULT NULL,
    payment_total DECIMAL(16,2) DEFAULT NULL,
    payment_due_date DATE DEFAULT NULL,
    payment_preference ENUM('instructions','later') DEFAULT NULL,
    preferred_payment_method VARCHAR(20) DEFAULT NULL,
    invoice_no VARCHAR(24) DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    addons VARCHAR(100) NOT NULL DEFAULT '',
    passengers JSON DEFAULT NULL,
    PRIMARY KEY (order_id),
    UNIQUE KEY order_details_invoice_uq (invoice_no),
    KEY fk_order_details_customer (customer_id),
    KEY fk_order_details_package (package_id),
    KEY fk_order_details_user (assigned_user_id),
    KEY orders_departure_status_idx (departure_id, order_status),
    CONSTRAINT fk_order_details_customer FOREIGN KEY (customer_id) REFERENCES customer_data (customer_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_order_details_package FOREIGN KEY (package_id) REFERENCES packages (package_id),
    CONSTRAINT fk_order_details_user FOREIGN KEY (assigned_user_id) REFERENCES users (user_id),
    CONSTRAINT orders_departure_fk FOREIGN KEY (departure_id) REFERENCES departures (departure_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Payments recorded against a booking. request_key stops a double submit from saving twice.
CREATE TABLE IF NOT EXISTS order_payments (
    payment_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(16,2) NOT NULL,
    received_on DATE NOT NULL,
    method VARCHAR(20) NOT NULL,
    receipt_reference VARCHAR(100) NOT NULL,
    recorded_by BIGINT UNSIGNED DEFAULT NULL,
    request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    recorded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (payment_id),
    UNIQUE KEY payment_request (order_id, request_key),
    KEY payment_recorder_fk (recorded_by),
    CONSTRAINT payment_order_fk FOREIGN KEY (order_id) REFERENCES order_details (order_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT payment_recorder_fk FOREIGN KEY (recorded_by) REFERENCES users (user_id) ON DELETE SET NULL,
    CONSTRAINT payment_positive CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
