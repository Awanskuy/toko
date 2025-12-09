-- =============================================
-- MARKETPLACE UAS DATABASE SCHEMA
-- Database: marketplace_uas
-- =============================================

-- Create database
CREATE DATABASE IF NOT EXISTS marketplace_uas;
USE marketplace_uas;

-- =============================================
-- TABLE: users
-- Stores all user data (seller, reseller, buyer)
-- =============================================
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('seller', 'reseller', 'buyer') NOT NULL,
    phone VARCHAR(20) DEFAULT NULL,
    address TEXT DEFAULT NULL,
    status ENUM('active', 'inactive', 'banned') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email (email),
    INDEX idx_role (role),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- TABLE: categories
-- Product categories
-- =============================================
CREATE TABLE IF NOT EXISTS categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- TABLE: products
-- Products owned by sellers
-- =============================================
CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    seller_id INT NOT NULL,
    category_id INT DEFAULT NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT DEFAULT NULL,
    price DECIMAL(15, 2) NOT NULL,
    stock INT NOT NULL DEFAULT 0,
    image VARCHAR(255) DEFAULT NULL,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
    INDEX idx_seller (seller_id),
    INDEX idx_category (category_id),
    INDEX idx_status (status),
    INDEX idx_price (price)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- TABLE: reseller_products
-- Products taken by resellers with markup price
-- =============================================
CREATE TABLE IF NOT EXISTS reseller_products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reseller_id INT NOT NULL,
    product_id INT NOT NULL,
    markup_price DECIMAL(15, 2) NOT NULL,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (reseller_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    UNIQUE KEY unique_reseller_product (reseller_id, product_id),
    INDEX idx_reseller (reseller_id),
    INDEX idx_product (product_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- TABLE: orders
-- Customer orders
-- =============================================
CREATE TABLE IF NOT EXISTS orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    buyer_id INT NOT NULL,
    order_number VARCHAR(50) NOT NULL UNIQUE,
    total_amount DECIMAL(15, 2) NOT NULL,
    status ENUM('pending', 'paid', 'processing', 'shipped', 'completed', 'cancelled') DEFAULT 'pending',
    shipping_address TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (buyer_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_buyer (buyer_id),
    INDEX idx_order_number (order_number),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- TABLE: order_items
-- Items in each order
-- =============================================
CREATE TABLE IF NOT EXISTS order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    product_id INT NOT NULL,
    reseller_id INT DEFAULT NULL,
    quantity INT NOT NULL,
    price DECIMAL(15, 2) NOT NULL,
    subtotal DECIMAL(15, 2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (reseller_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_order (order_id),
    INDEX idx_product (product_id),
    INDEX idx_reseller (reseller_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- SEED DATA: Categories
-- =============================================
INSERT INTO categories (name, description) VALUES
('Elektronik', 'Perangkat elektronik dan gadget'),
('Fashion Pria', 'Pakaian dan aksesoris pria'),
('Fashion Wanita', 'Pakaian dan aksesoris wanita'),
('Makanan & Minuman', 'Produk makanan dan minuman'),
('Kesehatan & Kecantikan', 'Produk kesehatan dan kecantikan'),
('Rumah Tangga', 'Peralatan dan perlengkapan rumah tangga'),
('Olahraga', 'Peralatan dan perlengkapan olahraga'),
('Otomotif', 'Aksesoris dan sparepart kendaraan'),
('Buku & Alat Tulis', 'Buku, majalah, dan alat tulis'),
('Hobi & Mainan', 'Mainan dan perlengkapan hobi');

-- =============================================
-- SEED DATA: Demo Users
-- Password: password123 (hashed)
-- =============================================
INSERT INTO users (username, email, password, full_name, role, phone, status) VALUES
('seller1', 'seller@demo.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Demo Seller', 'seller', '081234567890', 'active'),
('reseller1', 'reseller@demo.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Demo Reseller', 'reseller', '081234567891', 'active'),
('buyer1', 'buyer@demo.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Demo Buyer', 'buyer', '081234567892', 'active');

-- =============================================
-- SEED DATA: Sample Products
-- =============================================
INSERT INTO products (seller_id, category_id, name, description, price, stock, status) VALUES
(1, 1, 'Smartphone Android 6.5 inch', 'Smartphone Android dengan layar 6.5 inch, RAM 4GB, ROM 64GB. Kamera 48MP, baterai 5000mAh.', 2500000, 50, 'active'),
(1, 1, 'Wireless Earbuds TWS', 'Earbuds wireless dengan noise cancellation, battery life 24 jam, water resistant IPX4.', 350000, 100, 'active'),
(1, 1, 'Smartwatch Sport Edition', 'Smartwatch dengan fitur health monitoring, GPS, water resistant 5ATM.', 1200000, 30, 'active'),
(1, 2, 'Kaos Polos Premium', 'Kaos polos bahan cotton combed 30s, nyaman dipakai sehari-hari. Tersedia berbagai ukuran.', 85000, 200, 'active'),
(1, 2, 'Celana Jeans Slim Fit', 'Celana jeans slim fit bahan denim stretch, nyaman dan stylish.', 250000, 75, 'active'),
(1, 3, 'Dress Casual Wanita', 'Dress casual bahan katun, cocok untuk santai atau semi formal.', 175000, 60, 'active'),
(1, 4, 'Kopi Arabika Premium 250gr', 'Kopi arabika single origin dari Aceh Gayo, roasting medium.', 95000, 150, 'active'),
(1, 5, 'Skincare Set Complete', 'Set skincare lengkap: cleanser, toner, serum, moisturizer, sunscreen.', 450000, 40, 'active'),
(1, 6, 'Blender Portable USB', 'Blender portable dengan charging USB, kapasitas 400ml.', 175000, 80, 'active'),
(1, 7, 'Dumbbell Set 10kg', 'Set dumbbell adjustable 10kg dengan case, cocok untuk home gym.', 350000, 25, 'active');

-- =============================================
-- SEED DATA: Sample Reseller Products
-- =============================================
INSERT INTO reseller_products (reseller_id, product_id, markup_price, status) VALUES
(2, 1, 2750000, 'active'),
(2, 2, 400000, 'active'),
(2, 4, 100000, 'active'),
(2, 7, 110000, 'active'),
(2, 8, 525000, 'active');

-- =============================================
-- VIEWS (Optional - for easier queries)
-- =============================================

-- View: All available products (seller + reseller)
CREATE OR REPLACE VIEW v_available_products AS
SELECT
    p.id as product_id,
    NULL as reseller_product_id,
    NULL as reseller_id,
    'seller' as source,
    p.name,
    p.description,
    p.image,
    p.price as display_price,
    p.price as original_price,
    p.stock,
    c.name as category_name,
    u.full_name as seller_name,
    NULL as reseller_name,
    p.created_at
FROM products p
LEFT JOIN categories c ON p.category_id = c.id
JOIN users u ON p.seller_id = u.id
WHERE p.status = 'active' AND p.stock > 0

UNION ALL

SELECT
    p.id as product_id,
    rp.id as reseller_product_id,
    rp.reseller_id,
    'reseller' as source,
    p.name,
    p.description,
    p.image,
    rp.markup_price as display_price,
    p.price as original_price,
    p.stock,
    c.name as category_name,
    us.full_name as seller_name,
    ur.full_name as reseller_name,
    rp.created_at
FROM reseller_products rp
JOIN products p ON rp.product_id = p.id
LEFT JOIN categories c ON p.category_id = c.id
JOIN users us ON p.seller_id = us.id
JOIN users ur ON rp.reseller_id = ur.id
WHERE p.status = 'active' AND rp.status = 'active' AND p.stock > 0;

-- =============================================
-- END OF SCHEMA
-- =============================================
