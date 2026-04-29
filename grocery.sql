-- 1. admin table
CREATE TABLE admin (
    admin_id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL 
);

-- 2. users table
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL
);

-- 3. product table
CREATE TABLE product (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    price DECIMAL(10, 2) NOT NULL,
    category VARCHAR(50),
    stock INT NOT NULL DEFAULT 0
);

-- 4. orders table (FK: user_id)
CREATE TABLE orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL, -- Foreign Key to users table (jaisa ki ER Diagram mein hai)
    total_amount DECIMAL(10, 2) NOT NULL,
    card_number VARCHAR(20) NOT NULL, -- 9 digits card number
    status VARCHAR(20) DEFAULT 'Pending',
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- 5. order_details table (FK: order_id)
CREATE TABLE order_details (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL, -- Foreign Key to orders table
    product_name VARCHAR(100) NOT NULL,
    quantity INT NOT NULL,
    price DECIMAL(10, 2) NOT NULL,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
);

-- 6. contact table
CREATE TABLE contact (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    phone VARCHAR(20),
    subject VARCHAR(255),
    message TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Admin data (username: superadmin, password: admin123)
INSERT INTO admin (username, password) VALUES ('admin', '1234');

-- User data (2 users)
INSERT INTO users (name, email, password) VALUES 
('Umar', 'umar@gamil.com', '1234'),
('Zain', 'zain@gmail.com', '1234');

-- Product data (12 entries)
INSERT INTO product (name, description, price, category, stock) VALUES
('Fresh Milk (1L)', 'Pure and fresh full cream milk', 120.00, 'Dairy', 50),
('Basmati Rice (5kg)', 'Premium quality long grain rice', 950.00, 'Grains', 30),
('Red Apples (1kg)', 'Crisp and juicy Red Delicious apples', 250.00, 'Fruits', 80),
('Detergent Powder (2kg)', 'Extra power cleaning detergent', 300.00, 'Cleaning', 15),
('Cooking Oil (3L)', 'Healthy blended cooking oil', 1100.00, 'Cooking', 25),
('Whole Wheat Bread', 'Soft and healthy whole wheat bread', 85.00, 'Bakery', 60),
('Chicken Breast (500g)', 'Boneless, skinless fresh chicken breast', 550.00, 'Meat', 40),
('Potatoes (2kg)', 'Fresh, large potatoes for all dishes', 180.00, 'Vegetables', 120),
('Mineral Water (1.5L)', 'Filtered and purified mineral water bottle', 70.00, 'Beverages', 100),
('Instant Coffee Jar (50g)', 'Rich and aromatic instant coffee powder', 450.00, 'Beverages', 45),
('Toothpaste (150g)', 'Fluoride protection toothpaste', 150.00, 'Personal Care', 90),
('Chocolate Cookies (200g)', 'Delicious chocolate chip cookies', 190.00, 'Snacks', 75);
ALTER TABLE product
ADD COLUMN image_url VARCHAR(255);

UPDATE product SET image_url = 'milk.jpg' WHERE name = 'Fresh Milk (1L)';
UPDATE product SET image_url = 'rice.jpg' WHERE name = 'Basmati Rice (5kg)';
UPDATE product SET image_url = 'apples.jpg' WHERE name = 'Red Apples (1kg)';
UPDATE product SET image_url = 'detergent.jpg' WHERE name = 'Detergent Powder (2kg)';
UPDATE product SET image_url = 'cooking_oil.jpg' WHERE name = 'Cooking Oil (3L)';
UPDATE product SET image_url = 'bread.jpg' WHERE name = 'Whole Wheat Bread';
UPDATE product SET image_url = 'chicken.jpg' WHERE name = 'Chicken Breast (500g)';
UPDATE product SET image_url = 'potatoes.jpg' WHERE name = 'Potatoes (2kg)';
UPDATE product SET image_url = 'water.jpg' WHERE name = 'Mineral Water (1.5L)';
UPDATE product SET image_url = 'coffee.jpg' WHERE name = 'Instant Coffee Jar (50g)';
UPDATE product SET image_url = 'toothpaste.jpg' WHERE name = 'Toothpaste (150g)';
UPDATE product SET image_url = 'cookies.jpg' WHERE name = 'Chocolate Cookies (200g)';