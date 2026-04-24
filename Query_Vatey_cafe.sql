CREATE DATABASE IF NOT EXISTS `vatey_cafe11`;
USE `vatey_cafe11`;

CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) UNIQUE NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `role` ENUM('admin','menu_editor','seller') NOT NULL DEFAULT 'seller',
    `shift_type` ENUM('mon-fri','sat-sun') DEFAULT NULL
);

CREATE TABLE IF NOT EXISTS `products` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `price` DECIMAL(10,2) NOT NULL,
    `category` VARCHAR(50) NOT NULL,
    `description` TEXT
);

CREATE TABLE IF NOT EXISTS `sales` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `invoice_number` VARCHAR(200) NOT NULL,
    `cashier_id` INT NOT NULL,
    `cashier_name` VARCHAR(200) NOT NULL,
    `wait_number` INT NOT NULL,
    `subtotal` DECIMAL(10,2) NOT NULL,
    `discount_global` DECIMAL(10,2) DEFAULT 0,
    `tax_amount` DECIMAL(10,2) NOT NULL,
    `total_amount` DECIMAL(10,2) NOT NULL,
    `paid_usd` DECIMAL(10,2),
    `paid_khr` DECIMAL(10,2),
    `change_usd` DECIMAL(10,2),
    `change_khr` DECIMAL(10,2),
    `payment_method` ENUM('cash','qr') NOT NULL,
    `sale_date` DATE NOT NULL,
    `sale_time` TIME NOT NULL
);
UPDATE sales SET sale_time = ADDTIME(sale_time, '07:00:00');

ALTER TABLE `qr_codes` MODIFY `base64_image` LONGTEXT NOT NULL;

CREATE TABLE IF NOT EXISTS `sale_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `sale_id` INT NOT NULL,
    `product_id` INT NOT NULL,
    `product_name` VARCHAR(200) NOT NULL,
    `description` TEXT,
    `quantity` INT NOT NULL,
    `price` DECIMAL(10,2) NOT NULL,
    `discount_percent` DECIMAL(5,2) DEFAULT 0,
    `line_total` DECIMAL(10,2) NOT NULL
);


ALTER TABLE `settings` ADD COLUMN `last_invoice_number` INT NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS `qr_codes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `base128_image` TEXT NOT NULL,
    `shift` ENUM('mon-fri','sat-sun') NOT NULL
);
USE vatey_cafe11;

-- Insert sophea as a seller (password: 123456)
INSERT INTO users (username, PASSWORD, role, shift_type) 
VALUES ('sophea', MD5('123456'), 'seller', 'mon-fri');

-- Verify
SELECT * FROM users;
CREATE TABLE IF NOT EXISTS `settings` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `tax_rate` DECIMAL(5,2) NOT NULL DEFAULT 10,
    `exchange_rate` DECIMAL(10,2) NOT NULL DEFAULT 4100,
    `shift_mon_fri_start` TIME NOT NULL DEFAULT '00:00:00',
    `shift_mon_fri_end` TIME NOT NULL DEFAULT '23:59:59',
    `shift_sat_sun_start` TIME NOT NULL DEFAULT '00:00:00',
    `shift_sat_sun_end` TIME NOT NULL DEFAULT '23:59:59'
);
SELECT * FROM sales ORDER BY id DESC LIMIT 10;

ALTER TABLE `settings` ADD COLUMN `last_invoice_number` INT NOT NULL DEFAULT 0;

INSERT INTO `users` (`username`, `password`, `role`, `shift_type`) VALUES
('admin', MD5('admin123'), 'admin', NULL),
('sokha', MD5('seller123'), 'seller', 'mon-fri'),
('dara', MD5('editor123'), 'menu_editor', 'sat-sun')
ON DUPLICATE KEY UPDATE id=id;

INSERT INTO `products` (`name`, `price`, `category`, `description`) VALUES
('Americano', 2.50, 'Hot Drinks', 'Hot Americano'),
('Hot Latte', 3.20, 'Hot Drinks', 'Smooth Latte'),
('Iced Americano', 3.00, 'Iced Drinks', 'Iced Americano'),
('Iced Caramel Macchiato', 3.80, 'Iced Drinks', 'Sweet & creamy'),
('Fruit Shake', 4.50, 'ក្រឡុក', 'Fruit Shake'),
('Smoothie', 4.00, 'ក្រឡុក', 'Creamy Smoothie'),

INSERT INTO `settings` (`id`) VALUES (1);