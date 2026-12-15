
CREATE DATABASE IF NOT EXISTS warsztat
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE warsztat;

CREATE TABLE IF NOT EXISTS services (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    duration_minutes INT NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    depends_on_car_type TINYINT(1) NOT NULL DEFAULT 0,
    depends_on_wheel_size TINYINT(1) NOT NULL DEFAULT 0,
    CHECK (duration_minutes > 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS car_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_car_types_name (name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wheel_sizes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    size_inch TINYINT NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    CHECK (size_inch > 0),
    UNIQUE KEY uq_wheel_sizes_size (size_inch)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS service_variants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    service_id INT NOT NULL,
    car_type_id INT NULL,
    wheel_size_id INT NULL,
    duration_minutes INT NOT NULL,
    car_key INT AS (IFNULL(car_type_id, 0)) STORED,
    wheel_key INT AS (IFNULL(wheel_size_id, 0)) STORED,
    FOREIGN KEY (service_id) REFERENCES services(id),
    FOREIGN KEY (car_type_id) REFERENCES car_types(id),
    FOREIGN KEY (wheel_size_id) REFERENCES wheel_sizes(id),
    CHECK (duration_minutes > 0),
    UNIQUE KEY uq_service_variant (service_id, car_key, wheel_key)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS workstations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS workstation_hours (
    id INT AUTO_INCREMENT PRIMARY KEY,
    workstation_id INT NOT NULL,
    weekday TINYINT NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    FOREIGN KEY (workstation_id)
        REFERENCES workstations(id),
    CHECK (weekday BETWEEN 1 AND 7),
    CHECK (start_time < end_time),
    INDEX idx_hours_day (workstation_id, weekday)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(70) NOT NULL,
    last_name VARCHAR(70) NOT NULL,
    email VARCHAR(254) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    failed_logins INT NOT NULL DEFAULT 0,
    locked_until DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_customers_email (email),
    UNIQUE KEY uq_customers_phone (phone)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS appointments (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    service_id INT NOT NULL,
    workstation_id INT NOT NULL,
    customer_id INT NULL,
    customer_name VARCHAR(150) NOT NULL,
    customer_email VARCHAR(254) NOT NULL,
    car_type_id INT NULL,
    wheel_size_id INT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    status ENUM(
        'pending', 'confirmed', 'cancelled', 'completed'
    ) NOT NULL DEFAULT 'confirmed',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (service_id) REFERENCES services(id),
    FOREIGN KEY (workstation_id) REFERENCES workstations(id),
    FOREIGN KEY (customer_id) REFERENCES customers(id),
    FOREIGN KEY (car_type_id) REFERENCES car_types(id),
    FOREIGN KEY (wheel_size_id) REFERENCES wheel_sizes(id),
    CHECK (starts_at < ends_at),
    INDEX idx_appointments_overlap
        (workstation_id, status, starts_at, ends_at),
    INDEX idx_appointments_customer (customer_id, starts_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    failed_logins INT NOT NULL DEFAULT 0,
    locked_until DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_admins_username (username)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS days_off (
    day_date DATE NOT NULL PRIMARY KEY,
    note VARCHAR(255) NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS employees (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    first_name VARCHAR(70) NOT NULL,
    last_name VARCHAR(70) NOT NULL,
    address VARCHAR(255) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    workstation_id INT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    failed_logins INT NOT NULL DEFAULT 0,
    locked_until DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_employees_username (username),
    UNIQUE KEY uq_employees_email (email),
    FOREIGN KEY (workstation_id) REFERENCES workstations(id)
) ENGINE=InnoDB;
