-- ============================================================
--  INVENTORY SYSTEM - DATABASE SETUP SCRIPT
-- ============================================================
--  Author      : Clarence Santiago
--  Title       : Inventory System
--  Database    : inventory_system
--  Version     : 1.0
--  Description : Complete MySQL schema for a simple inventory
--                system covering products, stock levels,
--                purchasing, sales, customers, suppliers,
--                returns, and user accounts with roles.
--
--  HOW TO USE (phpMyAdmin):
--    1. Open phpMyAdmin.
--    2. Click the "SQL" tab (you do NOT need to create the
--       database first - the script creates it for you).
--    3. Paste this entire file.
--    4. Click "Go".
--
--  TABLES (19):
--    Core       : users, categories, suppliers, item_units,
--                 items, locations, inventory_balances,
--                 inventory_transactions
--    Purchasing : purchase_orders, purchase_order_lines,
--                 goods_receipts, goods_receipt_lines
--    Sales      : customers, sales_orders, sales_order_lines
--    Extras     : returns, password_resets, settings,
--                 activity_logs
--
--  NOTES:
--    - All tables use InnoDB with utf8mb4 encoding.
--    - Foreign keys keep data consistent (with cascading).
--    - users.role: admin / manager / staff / viewer
--      (tracks who created/approved POs and adjustments)
--    - users.is_active: online status - 1 = online (currently
--      logged in), 0 = offline
-- ============================================================

CREATE DATABASE IF NOT EXISTS inventory_system
    CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE inventory_system;

-- ------------------------------------------------------------
-- Table: users
-- User accounts with roles (who created/approved POs and adjustments)
-- ------------------------------------------------------------
CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    nickname VARCHAR(50) NULL, -- optional display name shown in the app
    email VARCHAR(100) NULL UNIQUE, -- NULL until the admin sets it on first login
    profile_picture VARCHAR(255) NULL, -- filename inside /uploads/avatars
    password VARCHAR(255) NOT NULL,
    temp_password VARCHAR(100) NULL, -- temporary password shown to the admin until the user sets their own
    role ENUM('admin', 'manager', 'staff', 'viewer') NOT NULL DEFAULT 'staff',
    is_active BOOLEAN DEFAULT FALSE, -- 1 = online (currently logged in), 0 = offline
    must_change_password BOOLEAN DEFAULT FALSE, -- 1 = must change password on next login (temporary password)
    last_login TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_users_role (role)
);

-- ------------------------------------------------------------
-- Table: categories
-- Product categories for grouping items
-- ------------------------------------------------------------
CREATE TABLE categories (
    category_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ------------------------------------------------------------
-- Table: suppliers
-- Supplier / vendor information
-- ------------------------------------------------------------
CREATE TABLE suppliers (
    supplier_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    contact_person VARCHAR(100),
    phone VARCHAR(20),
    email VARCHAR(100),
    address TEXT,
    website VARCHAR(255),
    is_active BOOLEAN DEFAULT TRUE,
    rating DECIMAL(3,2) DEFAULT 5.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ------------------------------------------------------------
-- Table: item_units
-- Units of measurement (pcs, kg, liter, box, etc.)
-- ------------------------------------------------------------
CREATE TABLE item_units (
    unit_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(20) NOT NULL UNIQUE,
    symbol VARCHAR(10),
    is_decimal BOOLEAN DEFAULT FALSE,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
-- ------------------------------------------------------------
-- Table: items
-- Main product / inventory items (quantity comes from inventory_balances)
-- ------------------------------------------------------------
CREATE TABLE items (
    item_id INT AUTO_INCREMENT PRIMARY KEY,
    sku VARCHAR(50) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    category_id INT,
    supplier_id INT,
    unit_id INT NOT NULL,
    reorder_point INT DEFAULT 0,
    maximum_stock INT DEFAULT 0,
    cost_price DECIMAL(12,2) DEFAULT 0.00,
    sale_price DECIMAL(12,2) DEFAULT 0.00,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(category_id) ON DELETE SET NULL,
    FOREIGN KEY (supplier_id) REFERENCES suppliers(supplier_id) ON DELETE SET NULL,
    FOREIGN KEY (unit_id) REFERENCES item_units(unit_id)
);

-- ------------------------------------------------------------
-- Table: locations
-- Storage locations (Warehouse A, Shelf 1, Cooler, etc.)
-- ------------------------------------------------------------
CREATE TABLE locations (
    location_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE,
    code VARCHAR(20),
    type ENUM('warehouse', 'shelf', 'cooler', 'rack', 'freezer', 'other') DEFAULT 'warehouse',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ------------------------------------------------------------
-- Table: inventory_balances
-- Current stock level per item per location
-- ------------------------------------------------------------
CREATE TABLE inventory_balances (
    balance_id INT AUTO_INCREMENT PRIMARY KEY,
    item_id INT NOT NULL,
    location_id INT NOT NULL,
    current_quantity DECIMAL(12,2) DEFAULT 0.00,
    reserved_quantity DECIMAL(12,2) DEFAULT 0.00,
    last_stock_take DATE,
    last_updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE (item_id, location_id),
    FOREIGN KEY (item_id) REFERENCES items(item_id) ON DELETE CASCADE,
    FOREIGN KEY (location_id) REFERENCES locations(location_id) ON DELETE CASCADE
);

-- ------------------------------------------------------------
-- Table: inventory_transactions
-- All stock movements (product id + location id on every row)
-- ------------------------------------------------------------
CREATE TABLE inventory_transactions (
    transaction_id INT AUTO_INCREMENT PRIMARY KEY,
    item_id INT NOT NULL,
    location_id INT NOT NULL,
    transaction_type ENUM('PURCHASE', 'SALE', 'ADJUSTMENT', 'TRANSFER', 'RETURN', 'LOSS') NOT NULL,
    transaction_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    quantity DECIMAL(12,2) NOT NULL,
    unit_cost DECIMAL(12,2) DEFAULT 0.00,
    reference_type ENUM('PO', 'GRN', 'SO', 'INVOICE', 'RETURN', 'ADJUSTMENT', 'TRANSFER'),
    reference_id INT,
    user_id INT NOT NULL,
    notes TEXT,
    FOREIGN KEY (item_id) REFERENCES items(item_id) ON DELETE RESTRICT,
    FOREIGN KEY (location_id) REFERENCES locations(location_id) ON DELETE RESTRICT,
    FOREIGN KEY (user_id) REFERENCES users(user_id),
    INDEX idx_item_loc (item_id, location_id),
    INDEX idx_ref_type (reference_type, reference_id),
    INDEX idx_transactions_date (transaction_date)
);

-- ------------------------------------------------------------
-- Table: customers
-- Customer information for sales and returns
-- ------------------------------------------------------------
CREATE TABLE customers (
    customer_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100),
    phone VARCHAR(20),
    tax_id VARCHAR(50),
    credit_limit DECIMAL(12,2),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
-- ------------------------------------------------------------
-- Table: sales_orders
-- Sales orders / invoices header
-- ------------------------------------------------------------
CREATE TABLE sales_orders (
    order_id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT,
    order_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    due_date DATE,
    status ENUM('DRAFT', 'CONFIRMED', 'PROCESSING', 'SHIPPED', 'DELIVERED', 'CANCELLED', 'REFUNDED') DEFAULT 'DRAFT',
    subtotal DECIMAL(12,2) DEFAULT 0.00,
    tax_amount DECIMAL(12,2) DEFAULT 0.00,
    discount_percent DECIMAL(5,2) DEFAULT 0.00,
    total_amount DECIMAL(12,2) DEFAULT 0.00,
    shipped_date DATE,
    delivered_date DATE,
    notes TEXT,
    user_id INT,
    FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON DELETE SET NULL,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
);

-- ------------------------------------------------------------
-- Table: sales_order_lines
-- Sales order / invoice line items
-- ------------------------------------------------------------
CREATE TABLE sales_order_lines (
    line_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    item_id INT NOT NULL,
    quantity DECIMAL(12,2) NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL,
    discount_percent DECIMAL(5,2) DEFAULT 0.00,
    line_total DECIMAL(12,2) DEFAULT 0.00,
    FOREIGN KEY (order_id) REFERENCES sales_orders(order_id) ON DELETE CASCADE,
    FOREIGN KEY (item_id) REFERENCES items(item_id) ON DELETE RESTRICT
);

-- ------------------------------------------------------------
-- Table: purchase_orders
-- Purchase orders header
-- ------------------------------------------------------------
CREATE TABLE purchase_orders (
    po_id INT AUTO_INCREMENT PRIMARY KEY,
    supplier_id INT NOT NULL,
    order_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expected_date DATE,
    status ENUM('DRAFT', 'SUBMITTED', 'APPROVED', 'RECEIVING', 'RECEIVED', 'CANCELLED') DEFAULT 'DRAFT',
    subtotal DECIMAL(12,2) DEFAULT 0.00,
    tax_amount DECIMAL(12,2) DEFAULT 0.00,
    total_amount DECIMAL(12,2) DEFAULT 0.00,
    delivered_date DATE,
    notes TEXT,
    user_id INT,
    FOREIGN KEY (supplier_id) REFERENCES suppliers(supplier_id) ON DELETE RESTRICT,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
);

-- ------------------------------------------------------------
-- Table: purchase_order_lines
-- Purchase order line items
-- ------------------------------------------------------------
CREATE TABLE purchase_order_lines (
    line_id INT AUTO_INCREMENT PRIMARY KEY,
    po_id INT NOT NULL,
    item_id INT NOT NULL,
    quantity_ordered DECIMAL(12,2) NOT NULL,
    quantity_received DECIMAL(12,2) DEFAULT 0.00,
    unit_price DECIMAL(12,2) NOT NULL,
    line_total DECIMAL(12,2) DEFAULT 0.00,
    FOREIGN KEY (po_id) REFERENCES purchase_orders(po_id) ON DELETE CASCADE,
    FOREIGN KEY (item_id) REFERENCES items(item_id) ON DELETE RESTRICT
);
-- ------------------------------------------------------------
-- Table: goods_receipts
-- Goods receipts (what actually arrived against a PO)
-- ------------------------------------------------------------
CREATE TABLE goods_receipts (
    gr_id INT AUTO_INCREMENT PRIMARY KEY,
    po_id INT,
    receipt_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    location_id INT,
    user_id INT,
    status ENUM('PARTIAL', 'COMPLETE') DEFAULT 'PARTIAL',
    total_items INT DEFAULT 0,
    FOREIGN KEY (po_id) REFERENCES purchase_orders(po_id) ON DELETE SET NULL,
    FOREIGN KEY (location_id) REFERENCES locations(location_id) ON DELETE SET NULL,
    FOREIGN KEY (user_id) REFERENCES users(user_id)
);

-- ------------------------------------------------------------
-- Table: goods_receipt_lines
-- Goods receipt line items (quantities actually received)
-- ------------------------------------------------------------
CREATE TABLE goods_receipt_lines (
    line_id INT AUTO_INCREMENT PRIMARY KEY,
    gr_id INT NOT NULL,
    item_id INT NOT NULL,
    quantity_received DECIMAL(12,2) NOT NULL,
    unit_price DECIMAL(12,2) DEFAULT 0.00,
    line_total DECIMAL(12,2) DEFAULT 0.00,
    FOREIGN KEY (gr_id) REFERENCES goods_receipts(gr_id) ON DELETE CASCADE,
    FOREIGN KEY (item_id) REFERENCES items(item_id) ON DELETE RESTRICT
);

-- ------------------------------------------------------------
-- Table: returns
-- Product returns (customer, supplier, internal, damaged, expired)
-- ------------------------------------------------------------
CREATE TABLE returns (
    return_id INT AUTO_INCREMENT PRIMARY KEY,
    return_type ENUM('CUSTOMER', 'SUPPLIER', 'INTERNAL', 'DAMAGED', 'EXPIRED') NOT NULL,
    customer_id INT,
    po_id INT,
    item_id INT NOT NULL,
    quantity DECIMAL(12,2) NOT NULL,
    reason ENUM('DEFECTIVE', 'DAMAGED', 'EXPIRED', 'WRONG_ITEM', 'CUSTOMER_REQUEST', 'OVERSTOCK', 'OTHER') NOT NULL,
    return_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status ENUM('PENDING', 'APPROVED', 'RECEIVED', 'PROCESSED', 'REJECTED') DEFAULT 'PENDING',
    user_id INT,
    notes TEXT,
    FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON DELETE SET NULL,
    FOREIGN KEY (po_id) REFERENCES purchase_orders(po_id) ON DELETE SET NULL,
    FOREIGN KEY (item_id) REFERENCES items(item_id) ON DELETE RESTRICT,
    FOREIGN KEY (user_id) REFERENCES users(user_id)
);

-- ------------------------------------------------------------
-- Table: password_resets
-- Single-use password reset tokens (for "Forgot Password")
-- token_hash = SHA-256 of the token sent by email; 30-min expiry
-- ------------------------------------------------------------
CREATE TABLE password_resets (
    reset_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_token_hash (token_hash),
    INDEX idx_user (user_id)
);

-- ------------------------------------------------------------
-- Table: settings
-- System-wide settings (company name, currency, tax, etc.)
-- ------------------------------------------------------------
CREATE TABLE settings (
    setting_key VARCHAR(50) PRIMARY KEY,
    setting_value VARCHAR(255) NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- ------------------------------------------------------------
-- Table: activity_logs
-- Audit trail: who did what (logins, edits, deletes, ...)
-- ------------------------------------------------------------
CREATE TABLE activity_logs (
    log_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    username VARCHAR(50) NULL,
    action VARCHAR(20) NOT NULL,
    module VARCHAR(30) NOT NULL,
    description VARCHAR(255) NULL,
    changes_json TEXT NULL, -- before/after values as JSON (what exactly changed)
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    INDEX idx_logs_date (created_at),
    INDEX idx_logs_module (module)
);
-- Already installed? The app adds the changes_json column automatically the
-- first time it writes a log entry (equivalent to running the statement below).
-- ALTER TABLE activity_logs ADD COLUMN changes_json TEXT NULL AFTER description;

-- ============================================================
-- DEFAULT SYSTEM SETTINGS
-- ============================================================
INSERT INTO settings (setting_key, setting_value) VALUES
    ('company_name', 'Inventory System'),
    ('currency_symbol', '₱'),
    ('currency_code', 'PHP'),
    ('low_stock_threshold', '5'),
    ('default_tax_rate', '0');

-- ============================================================
-- DEFAULT ADMIN ACCOUNT (created automatically - no coding needed)
-- ============================================================
-- Username: Admin  |  Password: Admin123 (stored as a bcrypt hash,
-- works with PHP password_verify)  |  Email: NULL and
-- must_change_password = TRUE - on first login the app asks for the
-- admin's personal email, then forces setting a new password.
INSERT INTO users (username, email, password, role, is_active, must_change_password) VALUES
    ('Admin', NULL, '$2y$10$fgtyznbr6Yi2qubr3dIVE.F8Jf7ZEUsivDoMu/k1Eq22IwPhQjQUK', 'admin', FALSE, TRUE);

-- ============================================================
-- OPTIONAL: sample starter data (uncomment to use)
-- ============================================================
-- INSERT INTO item_units (name, symbol, is_decimal) VALUES
--     ('pcs', 'pc', FALSE), ('kg', 'kg', TRUE), ('liter', 'l', TRUE), ('box', 'bx', FALSE);
-- INSERT INTO categories (name) VALUES ('Electronics'), ('Food'), ('Clothing');
-- INSERT INTO locations (name, code, type) VALUES
--     ('Main Warehouse', 'WH-01', 'warehouse'), ('Shelf A', 'SH-01', 'shelf');
-- INSERT INTO suppliers (name, contact_person, phone, email) VALUES
--     ('Test Supplier', 'John Doe', '555-1234', 'john@test.com');
