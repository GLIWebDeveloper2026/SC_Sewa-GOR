-- =====================================================
-- Sports Court Reservation System Database
-- MySQL / XAMPP
-- =====================================================

CREATE DATABASE IF NOT EXISTS court_reservation
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE court_reservation;

SET FOREIGN_KEY_CHECKS=0;

DROP TABLE IF EXISTS approval_logs;
DROP TABLE IF EXISTS cancellation_requests;
DROP TABLE IF EXISTS event_courts;
DROP TABLE IF EXISTS recurring_exceptions;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS bookings;
DROP TABLE IF EXISTS recurring_bookings;
DROP TABLE IF EXISTS events;
DROP TABLE IF EXISTS pricing_rules;
DROP TABLE IF EXISTS courts;
DROP TABLE IF EXISTS court_types;
DROP TABLE IF EXISTS customers;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS=1;

CREATE TABLE users (
    id_user BIGINT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('owner','admin','cashier') NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE customers (
    id_customer BIGINT AUTO_INCREMENT PRIMARY KEY,
    customer_name VARCHAR(100) NOT NULL,
    phone VARCHAR(20),
    email VARCHAR(100),
    member_type ENUM('regular','member','club') DEFAULT 'regular',
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE court_types (
    id_court_type BIGINT AUTO_INCREMENT PRIMARY KEY,
    court_type_name VARCHAR(100) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE courts (
    id_court BIGINT AUTO_INCREMENT PRIMARY KEY,
    id_court_type BIGINT NOT NULL,
    court_name VARCHAR(100) NOT NULL,
    is_indoor BOOLEAN DEFAULT TRUE,
    status ENUM('active','inactive') DEFAULT 'active',
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_courts_type FOREIGN KEY (id_court_type)
        REFERENCES court_types(id_court_type)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE pricing_rules (
    id_pricing_rule BIGINT AUTO_INCREMENT PRIMARY KEY,
    id_court_type BIGINT NOT NULL,
    day_type ENUM('weekday','weekend','holiday') NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    priority INT NOT NULL DEFAULT 1,
    price DECIMAL(12,2) NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_pricing_type FOREIGN KEY (id_court_type)
        REFERENCES court_types(id_court_type)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE events (
    id_event BIGINT AUTO_INCREMENT PRIMARY KEY,
    event_name VARCHAR(150) NOT NULL,
    event_type ENUM('tournament','maintenance','holiday') NOT NULL,
    start_datetime DATETIME NOT NULL,
    end_datetime DATETIME NOT NULL,
    description TEXT,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE recurring_bookings (
    id_recurring_booking BIGINT AUTO_INCREMENT PRIMARY KEY,
    id_customer BIGINT NOT NULL,
    id_court BIGINT NOT NULL,
    weekday TINYINT NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    status ENUM('active','inactive') DEFAULT 'active',
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_rb_customer FOREIGN KEY (id_customer) REFERENCES customers(id_customer),
    CONSTRAINT fk_rb_court FOREIGN KEY (id_court) REFERENCES courts(id_court)
) ENGINE=InnoDB;

CREATE TABLE bookings (
    id_booking BIGINT AUTO_INCREMENT PRIMARY KEY,
    id_customer BIGINT NOT NULL,
    id_court BIGINT NOT NULL,
    id_pricing_rule BIGINT NOT NULL,
    id_user BIGINT NOT NULL,
    id_event BIGINT NULL,
    booking_type ENUM('regular','recurring') DEFAULT 'regular',
    start_datetime DATETIME NOT NULL,
    end_datetime DATETIME NOT NULL,
    duration INT NOT NULL,
    price_per_hour DECIMAL(12,2) NOT NULL,
    total_price DECIMAL(12,2) NOT NULL,
    status ENUM('pending','confirmed','completed','cancelled','rescheduled') DEFAULT 'pending',
    notes TEXT,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_booking_time(id_court,start_datetime,end_datetime),
    CONSTRAINT fk_booking_customer FOREIGN KEY (id_customer) REFERENCES customers(id_customer),
    CONSTRAINT fk_booking_court FOREIGN KEY (id_court) REFERENCES courts(id_court),
    CONSTRAINT fk_booking_pricing FOREIGN KEY (id_pricing_rule) REFERENCES pricing_rules(id_pricing_rule),
    CONSTRAINT fk_booking_user FOREIGN KEY (id_user) REFERENCES users(id_user),
    CONSTRAINT fk_booking_event FOREIGN KEY (id_event) REFERENCES events(id_event)
) ENGINE=InnoDB;

CREATE TABLE payments (
    id_payment BIGINT AUTO_INCREMENT PRIMARY KEY,
    id_booking BIGINT NOT NULL,
    payment_type ENUM('dp','settlement','refund') NOT NULL,
    payment_method ENUM('cash','transfer','qris') NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    payment_date DATETIME NOT NULL,
    payment_proof VARCHAR(255),
    status ENUM('pending','verified','rejected','refunded') DEFAULT 'pending',
    notes TEXT,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_payment_booking(id_booking),
    CONSTRAINT fk_payment_booking FOREIGN KEY (id_booking) REFERENCES bookings(id_booking)
) ENGINE=InnoDB;

CREATE TABLE recurring_exceptions (
    id_recurring_exception BIGINT AUTO_INCREMENT PRIMARY KEY,
    id_recurring_booking BIGINT NOT NULL,
    exception_date DATE NOT NULL,
    action ENUM('skip','reschedule','cancel') NOT NULL,
    reason TEXT,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_exception_recurring FOREIGN KEY (id_recurring_booking)
    REFERENCES recurring_bookings(id_recurring_booking)
) ENGINE=InnoDB;

CREATE TABLE event_courts (
    id_event_court BIGINT AUTO_INCREMENT PRIMARY KEY,
    id_event BIGINT NOT NULL,
    id_court BIGINT NOT NULL,
    CONSTRAINT fk_ec_event FOREIGN KEY (id_event) REFERENCES events(id_event),
    CONSTRAINT fk_ec_court FOREIGN KEY (id_court) REFERENCES courts(id_court)
) ENGINE=InnoDB;

CREATE TABLE cancellation_requests (
    id_cancellation_request BIGINT AUTO_INCREMENT PRIMARY KEY,
    id_booking BIGINT NOT NULL,
    reason TEXT NOT NULL,
    refund_amount DECIMAL(12,2) DEFAULT 0,
    status ENUM('pending','approved','rejected') DEFAULT 'pending',
    id_user BIGINT NOT NULL,
    requested_at DATETIME NOT NULL,
    approved_at DATETIME NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_cancel_booking FOREIGN KEY (id_booking) REFERENCES bookings(id_booking),
    CONSTRAINT fk_cancel_user FOREIGN KEY (id_user) REFERENCES users(id_user)
) ENGINE=InnoDB;

CREATE TABLE approval_logs (
    id_approval_log BIGINT AUTO_INCREMENT PRIMARY KEY,
    id_booking BIGINT NOT NULL,
    id_user BIGINT NOT NULL,
    action VARCHAR(100) NOT NULL,
    reason TEXT,
    approved_at DATETIME NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_log_booking FOREIGN KEY (id_booking) REFERENCES bookings(id_booking),
    CONSTRAINT fk_log_user FOREIGN KEY (id_user) REFERENCES users(id_user)
) ENGINE=InnoDB;

INSERT INTO users(full_name,email,password,role)
VALUES
('Owner','owner@example.com','owner123','owner'),
('Administrator','admin@example.com','admin123','admin'),
('Cashier','cashier@example.com','cashier123','cashier');


-- =========================
-- DUMMY MASTER DATA
-- =========================

INSERT INTO court_types (court_type_name) VALUES
('Badminton'),
('Futsal');

INSERT INTO courts (id_court_type,court_name,is_indoor,status) VALUES
(1,'Badminton Court A',1,'active'),
(1,'Badminton Court B',1,'active'),
(1,'Badminton Court C',1,'active'),
(2,'Futsal Indoor',1,'active'),
(2,'Futsal Outdoor',0,'active');

INSERT INTO customers (customer_name,phone,email,member_type) VALUES
('Budi Santoso','081234567801','budi@mail.com','regular'),
('Andi Wijaya','081234567802','andi@mail.com','member'),
('Rina Putri','081234567803','rina@mail.com','regular'),
('Kevin Tan','081234567804','kevin@mail.com','club'),
('Dimas Pratama','081234567805','dimas@mail.com','member'),
('Salsa','081234567806','salsa@mail.com','regular');

INSERT INTO pricing_rules
(id_court_type,day_type,start_time,end_time,priority,price)
VALUES
(1,'weekday','06:00:00','16:59:59',2,50000),
(1,'weekday','17:00:00','23:00:00',1,70000),
(1,'weekend','06:00:00','23:00:00',1,80000),
(2,'weekday','06:00:00','16:59:59',2,120000),
(2,'weekday','17:00:00','23:00:00',1,150000),
(2,'weekend','06:00:00','23:00:00',1,180000);

INSERT INTO events
(event_name,event_type,start_datetime,end_datetime,description)
VALUES
('Independence Cup','tournament','2026-08-17 08:00:00','2026-08-17 20:00:00','Annual Tournament');

INSERT INTO event_courts(id_event,id_court)
VALUES
(1,1),
(1,2);

INSERT INTO bookings
(id_customer,id_court,id_pricing_rule,id_user,id_event,booking_type,start_datetime,end_datetime,duration,price_per_hour,total_price,status,notes)
VALUES
(1,3,2,2,NULL,'regular','2026-08-05 18:00:00','2026-08-05 20:00:00',2,70000,140000,'confirmed','Evening session'),
(2,4,5,2,NULL,'regular','2026-08-06 19:00:00','2026-08-06 21:00:00',2,150000,300000,'pending','Waiting payment'),
(3,1,3,2,1,'regular','2026-08-17 09:00:00','2026-08-17 11:00:00',2,80000,160000,'rescheduled','Affected by tournament'),
(4,2,3,2,NULL,'regular','2026-08-09 08:00:00','2026-08-09 10:00:00',2,80000,160000,'completed','Weekend'),
(5,5,6,2,NULL,'regular','2026-08-10 19:00:00','2026-08-10 21:00:00',2,180000,360000,'confirmed','Futsal');

INSERT INTO payments
(id_booking,payment_type,payment_method,amount,payment_date,payment_proof,status,notes)
VALUES
(1,'dp','transfer',70000,'2026-08-01 10:00:00','uploads/payment-proof/dp1.jpg','verified','Deposit'),
(1,'settlement','cash',70000,'2026-08-05 17:30:00',NULL,'verified','Paid'),
(2,'dp','qris',100000,'2026-08-02 11:00:00','uploads/payment-proof/dp2.jpg','pending','Waiting verification'),
(4,'settlement','cash',160000,'2026-08-09 07:45:00',NULL,'verified','Full payment'),
(5,'dp','transfer',180000,'2026-08-03 09:00:00','uploads/payment-proof/dp3.jpg','verified','Deposit');

INSERT INTO recurring_bookings
(id_customer,id_court,weekday,start_time,end_time,start_date,end_date,status)
VALUES
(2,3,2,'19:00:00','21:00:00','2026-08-01','2026-10-31','active');

INSERT INTO recurring_exceptions
(id_recurring_booking,exception_date,action,reason)
VALUES
(1,'2026-08-17','reschedule','Tournament');

INSERT INTO cancellation_requests
(id_booking,reason,refund_amount,status,id_user,requested_at,approved_at)
VALUES
(2,'Cannot attend',100000,'approved',2,'2026-08-03 09:00:00','2026-08-03 10:00:00');

INSERT INTO approval_logs
(id_booking,id_user,action,reason,approved_at)
VALUES
(2,2,'Cancellation Approved','Customer request','2026-08-03 10:00:00'),
(3,2,'Rescheduled','Tournament conflict','2026-08-15 08:00:00');
