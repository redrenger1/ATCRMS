-- ============================================================
-- ATCRMS — Automated Tax Compliance & Revenue Monitoring System
-- Database Schema + Seed Data  |  NTA 2025
-- ============================================================
CREATE DATABASE IF NOT EXISTS atcrms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE atcrms;

CREATE TABLE IF NOT EXISTS users (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    username   VARCHAR(60) NOT NULL UNIQUE,
    email      VARCHAR(120) NOT NULL UNIQUE,
    password   VARCHAR(255) NOT NULL,
    role       ENUM('admin','employer') NOT NULL DEFAULT 'employer',
    last_login DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS employers (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL UNIQUE,
    company    VARCHAR(200) NOT NULL,
    tin        VARCHAR(60) NOT NULL UNIQUE,
    rc_number  VARCHAR(60) DEFAULT NULL,
    industry   VARCHAR(100) DEFAULT NULL,
    state      VARCHAR(80) DEFAULT NULL,
    phone      VARCHAR(20) DEFAULT NULL,
    compliance ENUM('compliant','non-compliant','pending') NOT NULL DEFAULT 'pending',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS employees (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    employer_id   INT NOT NULL,
    first_name    VARCHAR(80) NOT NULL,
    last_name     VARCHAR(80) NOT NULL,
    email         VARCHAR(120) DEFAULT NULL,
    nin           VARCHAR(20) DEFAULT NULL,
    department    VARCHAR(100) DEFAULT NULL,
    job_title     VARCHAR(100) DEFAULT NULL,
    annual_salary DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    annual_rent_paid DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    rra_eligible  TINYINT(1) NOT NULL DEFAULT 0,
    date_of_hire  DATE DEFAULT NULL,
    active        TINYINT(1) NOT NULL DEFAULT 1,
    created_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (employer_id) REFERENCES employers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS paye_records (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    employer_id INT NOT NULL,
    pay_month   VARCHAR(7) NOT NULL,
    total_due   DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    total_paid  DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    pay_date    DATE DEFAULT NULL,
    reference   VARCHAR(80) DEFAULT NULL,
    status      ENUM('paid','unpaid','overdue','partial') NOT NULL DEFAULT 'unpaid',
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_emp_month (employer_id, pay_month),
    FOREIGN KEY (employer_id) REFERENCES employers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_log (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT DEFAULT NULL,
    action     VARCHAR(200) NOT NULL,
    details    TEXT DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ── SEED DATA ────────────────────────────────────────────────
-- Passwords stored as bcrypt. Plain-text for reference:
--   admin    → Admin@1234
--   techhub  → Employer@1234
--   zenith   → Zenith@1234
INSERT IGNORE INTO users (id,username,email,password,role) VALUES
(1,'admin',  'admin@atcrms.gov.ng',       '$2y$12$LCApDcREpPLT7i9MZq0tR.2zJeMd3YgjlE8VqNsHJDLnvF0Goa8by','admin'),
(2,'techhub','hr@techhubnigeria.com',     '$2y$12$LCApDcREpPLT7i9MZq0tR.2zJeMd3YgjlE8VqNsHJDLnvF0Goa8by','employer'),
(3,'zenith', 'admin@zenithplastics.com',  '$2y$12$LCApDcREpPLT7i9MZq0tR.2zJeMd3YgjlE8VqNsHJDLnvF0Goa8by','employer');

INSERT IGNORE INTO employers (id,user_id,company,tin,rc_number,industry,state,phone,compliance) VALUES
(1,2,'TechHub Nigeria Ltd', 'TIN-001-234567','RC-456789','Information Technology','Lagos','08012345678','compliant'),
(2,3,'Zenith Plastics Ltd', 'TIN-002-891234','RC-789012','Manufacturing',         'Kano', '08098765432','non-compliant');

INSERT IGNORE INTO employees (id,employer_id,first_name,last_name,email,nin,department,job_title,annual_salary,date_of_hire,active) VALUES
(1,1,'Amina', 'Musa',     'amina@tech.ng', '12345678901','Engineering','Senior Engineer',   4800000,'2022-03-15',1),
(2,1,'Emeka', 'Okafor',   'emeka@tech.ng', '23456789012','Product',    'Product Manager',   3600000,'2021-07-01',1),
(3,1,'Fatima','Bello',    'fatima@tech.ng','34567890123','Design',     'UI/UX Designer',    2400000,'2023-01-10',1),
(4,2,'Yusuf', 'Abdullahi','yusuf@zenith.ng','45678901234','Operations','Operations Manager',3000000,'2020-05-20',1),
(5,2,'Grace', 'Okoro',    'grace@zenith.ng','56789012345','Finance',   'Finance Officer',   1800000,'2022-11-01',1);

INSERT IGNORE INTO paye_records (employer_id,pay_month,total_due,total_paid,pay_date,reference,status) VALUES
(1,'2026-01',143283.33,143283.33,'2026-01-28','REM-2026-001','paid'),
(1,'2026-02',143283.33,143283.33,'2026-02-25','REM-2026-002','paid'),
(1,'2026-03',143283.33,143283.33,'2026-03-03','REM-2026-003','paid'),
(2,'2026-01',57816.67, 0.00,NULL,'','overdue'),
(2,'2026-02',57816.67, 0.00,NULL,'','overdue'),
(2,'2026-03',57816.67, 0.00,NULL,'','unpaid');
