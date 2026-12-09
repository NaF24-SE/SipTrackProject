-- SipTrack System Database
-- Run this in phpMyAdmin or MySQL

CREATE DATABASE IF NOT EXISTS siptrack_db;
USE siptrack_db;

-- USER ROLES
CREATE TABLE user_role (
    role_id INT AUTO_INCREMENT PRIMARY KEY,
    role_name VARCHAR(50) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO user_role (role_name) VALUES ('Barista'), ('Manager'), ('Owner');

-- USERS
CREATE TABLE users (
    user_id VARCHAR(12) PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    phone_number VARCHAR(15),
    role_id INT NOT NULL,
    registration_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (role_id) REFERENCES user_role(role_id)
);

-- Default users (password = "password123" hashed)
INSERT INTO users (user_id, name, email, password, role_id) VALUES
('USR000000001', 'Ahmad Barista', 'barista@siptrack.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1),
('USR000000002', 'Siti Manager', 'manager@siptrack.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 2),
('USR000000003', 'Cafe Owner', 'owner@siptrack.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 3);

-- INVENTORY STOCK
CREATE TABLE inventory_stock (
    ingredient_id VARCHAR(20) PRIMARY KEY,
    ingredient_name VARCHAR(100) NOT NULL,
    remaining_qty DECIMAL(10,2) NOT NULL DEFAULT 0,
    unit VARCHAR(10) NOT NULL DEFAULT 'ml',
    safety_threshold DECIMAL(10,2) NOT NULL DEFAULT 0,
    supplier_unit_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    last_invoice_ref VARCHAR(20),
    last_updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT INTO inventory_stock VALUES
('ING001', 'Espresso Beans', 5000, 'g', 500, 0.05, NULL, NOW()),
('ING002', 'Full Cream Milk', 10000, 'ml', 1000, 0.008, NULL, NOW()),
('ING003', 'Oat Milk', 5000, 'ml', 500, 0.012, NULL, NOW()),
('ING004', 'Chocolate Syrup', 3000, 'ml', 300, 0.015, NULL, NOW()),
('ING005', 'Caramel Syrup', 3000, 'ml', 300, 0.015, NULL, NOW()),
('ING006', 'Vanilla Syrup', 3000, 'ml', 300, 0.015, NULL, NOW()),
('ING007', 'Whipping Cream', 2000, 'ml', 200, 0.02, NULL, NOW()),
('ING008', 'Sugar', 5000, 'g', 500, 0.002, NULL, NOW());

-- MENU ITEMS
CREATE TABLE menu_items (
    item_id INT AUTO_INCREMENT PRIMARY KEY,
    item_name VARCHAR(100) NOT NULL,
    price_12oz DECIMAL(8,2) NOT NULL,
    price_16oz DECIMAL(8,2) NOT NULL,
    category VARCHAR(50) NOT NULL,
    is_available TINYINT(1) DEFAULT 1
);

INSERT INTO menu_items (item_name, price_12oz, price_16oz, category) VALUES
('Latte', 12.00, 14.00, 'Hot Coffee'),
('Cappuccino', 12.00, 14.00, 'Hot Coffee'),
('Americano', 10.00, 12.00, 'Hot Coffee'),
('Flat White', 13.00, 15.00, 'Hot Coffee'),
('Iced Latte', 13.00, 15.00, 'Iced Coffee'),
('Iced Americano', 11.00, 13.00, 'Iced Coffee'),
('Iced Mocha', 14.00, 16.00, 'Iced Coffee'),
('Hot Chocolate', 12.00, 14.00, 'Non-Coffee'),
('Matcha Latte', 14.00, 16.00, 'Non-Coffee');

-- RECIPE FORMULAS (ingredient per item per size)
CREATE TABLE recipe_formula (
    recipe_id INT AUTO_INCREMENT PRIMARY KEY,
    item_id INT NOT NULL,
    ingredient_id VARCHAR(20) NOT NULL,
    qty_12oz DECIMAL(8,2) NOT NULL DEFAULT 0,
    qty_16oz DECIMAL(8,2) NOT NULL DEFAULT 0,
    FOREIGN KEY (item_id) REFERENCES menu_items(item_id),
    FOREIGN KEY (ingredient_id) REFERENCES inventory_stock(ingredient_id)
);

INSERT INTO recipe_formula (item_id, ingredient_id, qty_12oz, qty_16oz) VALUES
-- Latte (item 1)
(1, 'ING001', 18, 22), (1, 'ING002', 200, 280),
-- Cappuccino (item 2)
(2, 'ING001', 18, 22), (2, 'ING002', 150, 200),
-- Americano (item 3)
(3, 'ING001', 18, 22),
-- Flat White (item 4)
(4, 'ING001', 22, 26), (4, 'ING002', 180, 250),
-- Iced Latte (item 5)
(5, 'ING001', 18, 22), (5, 'ING002', 200, 280),
-- Iced Americano (item 6)
(6, 'ING001', 18, 22),
-- Iced Mocha (item 7)
(7, 'ING001', 18, 22), (7, 'ING002', 150, 200), (7, 'ING004', 30, 40),
-- Hot Chocolate (item 8)
(8, 'ING004', 40, 55), (8, 'ING002', 200, 280),
-- Matcha Latte (item 9)
(9, 'ING002', 200, 280);

-- TRANSACTION STATUS
CREATE TABLE transaction_status (
    status_id INT AUTO_INCREMENT PRIMARY KEY,
    status_name VARCHAR(50) NOT NULL
);

INSERT INTO transaction_status (status_name) VALUES ('Completed'), ('Pending'), ('Cancelled');

-- TRANSACTIONS
CREATE TABLE transactions (
    transaction_number VARCHAR(12) PRIMARY KEY,
    user_id VARCHAR(12) NOT NULL,
    status_id INT NOT NULL DEFAULT 1,
    total_price DECIMAL(10,2) NOT NULL,
    payment_type VARCHAR(15) NOT NULL,
    transaction_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id),
    FOREIGN KEY (status_id) REFERENCES transaction_status(status_id)
);

-- ORDER ITEMS
CREATE TABLE order_items (
    order_item_id INT AUTO_INCREMENT PRIMARY KEY,
    transaction_number VARCHAR(12) NOT NULL,
    item_id INT NOT NULL,
    item_name VARCHAR(100) NOT NULL,
    cup_size VARCHAR(10) NOT NULL,
    add_on_selection VARCHAR(100),
    unit_price DECIMAL(8,2) NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    subtotal DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (transaction_number) REFERENCES transactions(transaction_number),
    FOREIGN KEY (item_id) REFERENCES menu_items(item_id)
);

-- SUPPLIER INVOICES
CREATE TABLE supplier_invoice (
    invoice_no VARCHAR(20) PRIMARY KEY,
    supplier_name VARCHAR(100) NOT NULL,
    invoice_date DATE NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL,
    created_by VARCHAR(12),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(user_id)
);

-- FINANCIAL REPORTS (cached)
CREATE TABLE financial_report (
    report_id INT AUTO_INCREMENT PRIMARY KEY,
    report_type VARCHAR(20) NOT NULL,
    generate_date DATE NOT NULL,
    total_revenue DECIMAL(12,2) DEFAULT 0,
    total_expenses DECIMAL(12,2) DEFAULT 0,
    net_profit DECIMAL(12,2) DEFAULT 0,
    manager_id VARCHAR(12),
    FOREIGN KEY (manager_id) REFERENCES users(user_id)
);
