-- =============================================================
--  ReSell Hub — Second-Hand Marketplace
--  Full schema + demo data for phpMyAdmin / MySQL / MariaDB
--
--  Import this file (phpMyAdmin → Import), then open:
--      http://localhost/resell-hub/
--
--  Demo accounts (passwords shown in login page too):
--    Admin    admin@resellhub.test      admin123
--    Seller   rohan@resellhub.test      seller123
--    Seller   meera@resellhub.test      seller123
--    Customer neha@resellhub.test       customer123
-- =============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS resell_hub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE resell_hub;

DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS reports;
DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS wishlist;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS offers;
DROP TABLE IF EXISTS product_checklist;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS users;

-- -------------------------------------------------------------
-- users : one table for all roles (admin / seller / customer)
-- -------------------------------------------------------------
CREATE TABLE users (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(100) NOT NULL,
  email      VARCHAR(120) NOT NULL UNIQUE,
  password   VARCHAR(255) NOT NULL,                     -- bcrypt hash (password_hash)
  phone      VARCHAR(15)  NOT NULL,
  city       VARCHAR(60)  NOT NULL DEFAULT 'Nagpur',
  role       ENUM('admin','seller','customer') NOT NULL DEFAULT 'customer',
  status     ENUM('active','blocked') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- categories : managed by admin, used for filters + fair price
-- -------------------------------------------------------------
CREATE TABLE categories (
  id   INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL UNIQUE,
  icon VARCHAR(10) NOT NULL DEFAULT '📦',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- products : every listing, with moderation status
-- -------------------------------------------------------------
CREATE TABLE products (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  seller_id       INT NOT NULL,
  category_id     INT NOT NULL,
  title           VARCHAR(150) NOT NULL,
  description     TEXT NULL,
  price           DECIMAL(10,2) NOT NULL,
  item_condition  ENUM('excellent','good','fair') NOT NULL DEFAULT 'good',
  city            VARCHAR(60) NOT NULL,
  image           VARCHAR(255) NULL,
  status          ENUM('pending','approved','rejected','sold','removed') NOT NULL DEFAULT 'pending',
  admin_note      VARCHAR(255) NULL,                    -- rejection reason / removal note
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sold_at         DATETIME NULL,
  INDEX idx_status (status),
  INDEX idx_category (category_id),
  INDEX idx_seller (seller_id),
  CONSTRAINT fk_product_seller   FOREIGN KEY (seller_id)   REFERENCES users(id)      ON DELETE CASCADE,
  CONSTRAINT fk_product_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- product_checklist : one row per product, green ticks / red crosses
-- -------------------------------------------------------------
CREATE TABLE product_checklist (
  product_id     INT PRIMARY KEY,
  is_working     TINYINT(1) NOT NULL DEFAULT 0,
  no_scratches   TINYINT(1) NOT NULL DEFAULT 0,
  bill_available TINYINT(1) NOT NULL DEFAULT 0,
  warranty_left  TINYINT(1) NOT NULL DEFAULT 0,
  original_box   TINYINT(1) NOT NULL DEFAULT 0,
  CONSTRAINT fk_checklist_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- offers : customer makes an offer, seller accepts / rejects
-- -------------------------------------------------------------
CREATE TABLE offers (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  product_id    INT NOT NULL,
  customer_id   INT NOT NULL,
  offered_price DECIMAL(10,2) NOT NULL,
  message       VARCHAR(255) NULL,
  status        ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  responded_at  DATETIME NULL,
  INDEX idx_offer_status (status),
  CONSTRAINT fk_offer_product  FOREIGN KEY (product_id)  REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_offer_customer FOREIGN KEY (customer_id) REFERENCES users(id)    ON DELETE CASCADE
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- orders : order requests; final_price = listed price or accepted offer
-- -------------------------------------------------------------
CREATE TABLE orders (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  product_id  INT NOT NULL,
  customer_id INT NOT NULL,
  seller_id   INT NOT NULL,
  offer_id    INT NULL,
  final_price DECIMAL(10,2) NOT NULL,
  meet_note   VARCHAR(255) NULL,
  status      ENUM('placed','completed','cancelled') NOT NULL DEFAULT 'placed',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_order_seller (seller_id),
  INDEX idx_order_customer (customer_id),
  CONSTRAINT fk_order_product  FOREIGN KEY (product_id)  REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_order_customer FOREIGN KEY (customer_id) REFERENCES users(id)    ON DELETE CASCADE,
  CONSTRAINT fk_order_seller   FOREIGN KEY (seller_id)   REFERENCES users(id)    ON DELETE CASCADE
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- wishlist : with price-drop alerts (notifications)
-- -------------------------------------------------------------
CREATE TABLE wishlist (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  customer_id INT NOT NULL,
  product_id  INT NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_wishlist (customer_id, product_id),
  CONSTRAINT fk_wish_customer FOREIGN KEY (customer_id) REFERENCES users(id)    ON DELETE CASCADE,
  CONSTRAINT fk_wish_product  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- reviews : one per completed order, powers the trust badge
-- -------------------------------------------------------------
CREATE TABLE reviews (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  order_id    INT NOT NULL UNIQUE,
  product_id  INT NOT NULL,
  customer_id INT NOT NULL,
  seller_id   INT NOT NULL,
  rating      TINYINT NOT NULL CHECK (rating BETWEEN 1 AND 5),
  comment     VARCHAR(500) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_review_order    FOREIGN KEY (order_id)    REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_review_product  FOREIGN KEY (product_id)  REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_review_customer FOREIGN KEY (customer_id) REFERENCES users(id)  ON DELETE CASCADE,
  CONSTRAINT fk_review_seller   FOREIGN KEY (seller_id)   REFERENCES users(id)  ON DELETE CASCADE
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- reports : customers report fake listings, admin reviews them
-- -------------------------------------------------------------
CREATE TABLE reports (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  product_id   INT NOT NULL,
  customer_id  INT NOT NULL,
  reason       VARCHAR(100) NOT NULL,
  details      VARCHAR(500) NULL,
  status       ENUM('open','resolved') NOT NULL DEFAULT 'open',
  admin_action VARCHAR(150) NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_report_product  FOREIGN KEY (product_id)  REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_report_customer FOREIGN KEY (customer_id) REFERENCES users(id)    ON DELETE CASCADE
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- notifications : in-app bell, stored in the database
-- -------------------------------------------------------------
CREATE TABLE notifications (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT NOT NULL,
  message    VARCHAR(255) NOT NULL,
  link       VARCHAR(255) NULL,
  is_read    TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notif_user (user_id, is_read),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- =============================================================
--  DEMO DATA
-- =============================================================

INSERT INTO users (id, name, email, password, phone, city, role, status, created_at) VALUES
(1,  'Priya Sharma',   'admin@resellhub.test',   '$2y$12$669RVSK1ZaUn/FAOjc6FmOO0NvmMKHn1BWd6vEGIOym2jZ.kKEiji', '9822000001', 'Nagpur', 'admin',    'active',  DATE_SUB(NOW(), INTERVAL 70 DAY)),
(2,  'Rohan Verma',    'rohan@resellhub.test',   '$2y$12$Rvmq9uBQby7ZdTXHt0/WWewAMr9kf0xEnQ87XuXzHvPTYOQgP5/DK', '9823011111', 'Nagpur', 'seller',   'active',  DATE_SUB(NOW(), INTERVAL 60 DAY)),
(3,  'Aisha Khan',     'aisha@resellhub.test',   '$2y$12$Rvmq9uBQby7ZdTXHt0/WWewAMr9kf0xEnQ87XuXzHvPTYOQgP5/DK', '9823022222', 'Nagpur', 'seller',   'active',  DATE_SUB(NOW(), INTERVAL 45 DAY)),
(4,  'Vikram Patil',   'vikram@resellhub.test',  '$2y$12$Rvmq9uBQby7ZdTXHt0/WWewAMr9kf0xEnQ87XuXzHvPTYOQgP5/DK', '9823033333', 'Mumbai', 'seller',   'active',  DATE_SUB(NOW(), INTERVAL 30 DAY)),
(5,  'Meera Iyer',     'meera@resellhub.test',   '$2y$12$Rvmq9uBQby7ZdTXHt0/WWewAMr9kf0xEnQ87XuXzHvPTYOQgP5/DK', '9823044444', 'Nagpur', 'seller',   'active',  DATE_SUB(NOW(), INTERVAL 90 DAY)),
(6,  'Neha Joshi',     'neha@resellhub.test',    '$2y$12$dyS2kyMlN70m.z8CgP8PMu8/IP3BXOEfn4O/gkkNetgHhF61MyAKq', '9823055555', 'Nagpur', 'customer', 'active',  DATE_SUB(NOW(), INTERVAL 40 DAY)),
(7,  'Arjun Mehta',    'arjun@resellhub.test',   '$2y$12$dyS2kyMlN70m.z8CgP8PMu8/IP3BXOEfn4O/gkkNetgHhF61MyAKq', '9823066666', 'Nagpur', 'customer', 'active',  DATE_SUB(NOW(), INTERVAL 21 DAY)),
(8,  'Sneha Rao',      'sneha@resellhub.test',   '$2y$12$dyS2kyMlN70m.z8CgP8PMu8/IP3BXOEfn4O/gkkNetgHhF61MyAKq', '9823077777', 'Pune',   'customer', 'active',  DATE_SUB(NOW(), INTERVAL 14 DAY)),
(9,  'Kunal Deshmukh', 'kunal@resellhub.test',   '$2y$12$dyS2kyMlN70m.z8CgP8PMu8/IP3BXOEfn4O/gkkNetgHhF61MyAKq', '9823088888', 'Nagpur', 'customer', 'active',  DATE_SUB(NOW(), INTERVAL 7 DAY)),
(10, 'Diya Patel',     'diya@resellhub.test',    '$2y$12$dyS2kyMlN70m.z8CgP8PMu8/IP3BXOEfn4O/gkkNetgHhF61MyAKq', '9823099999', 'Nagpur', 'customer', 'active',  DATE_SUB(NOW(), INTERVAL 2 DAY)),
(11, 'Spam Account',   'spam@resellhub.test',    '$2y$12$dyS2kyMlN70m.z8CgP8PMu8/IP3BXOEfn4O/gkkNetgHhF61MyAKq', '9800000000', 'Nagpur', 'customer', 'blocked', DATE_SUB(NOW(), INTERVAL 12 DAY));

INSERT INTO categories (id, name, icon, created_at) VALUES
(1, 'Books',       '📚', DATE_SUB(NOW(), INTERVAL 80 DAY)),
(2, 'Mobiles',     '📱', DATE_SUB(NOW(), INTERVAL 80 DAY)),
(3, 'Laptops',     '💻', DATE_SUB(NOW(), INTERVAL 80 DAY)),
(4, 'Furniture',   '🪑', DATE_SUB(NOW(), INTERVAL 80 DAY)),
(5, 'Bikes',       '🚲', DATE_SUB(NOW(), INTERVAL 80 DAY)),
(6, 'Electronics', '🔌', DATE_SUB(NOW(), INTERVAL 80 DAY)),
(7, 'Sports',      '🏏', DATE_SUB(NOW(), INTERVAL 80 DAY)),
(8, 'Other',       '📦', DATE_SUB(NOW(), INTERVAL 80 DAY));

-- Products: 1-10 sold novels (Meera — Gold badge demo, spread over 5 months)
--           11+ current marketplace listings in various states
INSERT INTO products (id, seller_id, category_id, title, description, price, item_condition, city, image, status, admin_note, created_at, sold_at) VALUES
(1,  5, 1, 'The Alchemist — Paulo Coelho',      'Paperback, gently read. No torn pages.',                                            180.00, 'fair',      'Nagpur', NULL, 'sold',    NULL, DATE_SUB(NOW(), INTERVAL 155 DAY), DATE_SUB(NOW(), INTERVAL 150 DAY)),
(2,  5, 1, 'Atomic Habits — James Clear',       'Best-seller, almost new condition. Great for exam-season motivation.',             320.00, 'good',      'Nagpur', NULL, 'sold',    NULL, DATE_SUB(NOW(), INTERVAL 140 DAY), DATE_SUB(NOW(), INTERVAL 135 DAY)),
(3,  5, 1, 'Rich Dad Poor Dad',                 'Classic personal finance book. Spine intact, minimal wear.',                       250.00, 'good',      'Nagpur', NULL, 'sold',    NULL, DATE_SUB(NOW(), INTERVAL 125 DAY), DATE_SUB(NOW(), INTERVAL 120 DAY)),
(4,  5, 1, 'Ikigai — The Japanese Secret',      'Hardcover in very good shape. Makes a nice gift too.',                             220.00, 'good',      'Nagpur', NULL, 'sold',    NULL, DATE_SUB(NOW(), INTERVAL 110 DAY), DATE_SUB(NOW(), INTERVAL 105 DAY)),
(5,  5, 1, 'The God of Small Things',           'Arundhati Roy. Cover slightly faded, pages perfect.',                              150.00, 'fair',      'Nagpur', NULL, 'sold',    NULL, DATE_SUB(NOW(), INTERVAL 95 DAY),  DATE_SUB(NOW(), INTERVAL 90 DAY)),
(6,  5, 1, 'Sapiens — A Brief History of Humankind', 'Thick paperback, read once. Highlighting on a few pages.',                     380.00, 'good',      'Nagpur', NULL, 'sold',    NULL, DATE_SUB(NOW(), INTERVAL 80 DAY),  DATE_SUB(NOW(), INTERVAL 75 DAY)),
(7,  5, 1, 'Thinking, Fast and Slow',           'Daniel Kahneman. Some pencil notes in margins.',                                   300.00, 'fair',      'Nagpur', NULL, 'sold',    NULL, DATE_SUB(NOW(), INTERVAL 65 DAY),  DATE_SUB(NOW(), INTERVAL 60 DAY)),
(8,  5, 1, 'Wings of Fire — A.P.J. Abdul Kalam','Autobiography, inspiring read. Clean copy.',                                       200.00, 'good',      'Nagpur', NULL, 'sold',    NULL, DATE_SUB(NOW(), INTERVAL 50 DAY),  DATE_SUB(NOW(), INTERVAL 45 DAY)),
(9,  5, 1, 'Deep Work — Cal Newport',           'Productivity must-read. Like new.',                                                260.00, 'good',      'Nagpur', NULL, 'sold',    NULL, DATE_SUB(NOW(), INTERVAL 35 DAY),  DATE_SUB(NOW(), INTERVAL 30 DAY)),
(10, 5, 1, 'Half Girlfriend — Chetan Bhagat',   'Light read, cover has a small crease.',                                            120.00, 'fair',      'Nagpur', NULL, 'sold',    NULL, DATE_SUB(NOW(), INTERVAL 20 DAY),  DATE_SUB(NOW(), INTERVAL 15 DAY)),
(11, 2, 1, 'Engineering Mechanics — S. Ramamrutham (Sem 1)', 'Standard first-year textbook. Slightly worn cover, all pages intact.',  350.00, 'good',      'Nagpur', 'seed_book.jpg',        'approved', NULL, DATE_SUB(NOW(), INTERVAL 10 DAY), NULL),
(12, 2, 1, 'Data Structures & Algorithms in C++', 'Sahni textbook. A few pencil notes, binding strong.',                             200.00, 'fair',      'Nagpur', 'seed_dsa.jpg',                   'approved', NULL, DATE_SUB(NOW(), INTERVAL 9 DAY),  NULL),
(13, 3, 2, 'iPhone 11 64GB (Black)',            'Battery health 87%. Always used with case and screen guard. No scratches on screen.', 18500.00, 'good',    'Nagpur', 'seed_phone.jpg',       'approved', NULL, DATE_SUB(NOW(), INTERVAL 6 DAY),  NULL),
(14, 2, 2, 'Redmi Note 10 Pro 6/128GB',         'Small dent on frame (see checklist). Screen and camera flawless. Selling as I upgraded.', 8500.00, 'fair', 'Nagpur', 'seed_redmi.jpg',                'sold',     NULL, DATE_SUB(NOW(), INTERVAL 80 DAY), DATE_SUB(NOW(), INTERVAL 60 DAY)),
(15, 4, 3, 'HP Pavilion 15 (i5 10th Gen, 8GB/512GB SSD)', 'Battery backup 4+ hrs. Ideal for college work and coding. Fresh Windows 11.', 32000.00, 'good', 'Mumbai', 'seed_laptop.jpg',  'approved', NULL, DATE_SUB(NOW(), INTERVAL 5 DAY),  NULL),
(16, 3, 6, 'Dell S2419H 24-inch Monitor',       'Full HD IPS panel, speakers built in. Perfect for WFH or gaming setup.',           4200.00, 'good',      'Nagpur', 'seed_monitor.jpg',                   'approved', NULL, DATE_SUB(NOW(), INTERVAL 5 DAY),  NULL),
(17, 2, 4, 'Godrej Study Table with Drawer',    'Sturdy wooden table, ideal for students. Moving out of hostel so selling.',        2200.00, 'good',      'Nagpur', 'seed_table.jpg',       'approved', NULL, DATE_SUB(NOW(), INTERVAL 4 DAY),  NULL),
(18, 3, 4, 'Plastic moulded chairs (set of 2)', 'Strong everyday-use chairs. Light scratches from regular use.',                   900.00,  'fair',      'Nagpur', 'seed_chairs.jpg',                   'pending',  NULL, DATE_SUB(NOW(), INTERVAL 1 DAY),  NULL),
(19, 2, 5, 'Hercules MTB 26-inch Cycle (5 gears)', 'Well maintained, recent brake service. New front tyre. Lock included.',         4200.00, 'good',      'Nagpur', 'seed_cycle.jpg',       'approved', NULL, DATE_SUB(NOW(), INTERVAL 3 DAY),  NULL),
(20, 4, 6, 'Sony WH-CH710N Wireless Headphones','Noise cancellation, 35 hr battery. Comes with case and cable.',                   2600.00, 'excellent', 'Mumbai', 'seed_headphones.jpg',  'approved', NULL, DATE_SUB(NOW(), INTERVAL 2 DAY),  NULL),
(21, 3, 7, 'SS English Willow Cricket Bat with Stumps', 'Used for one season of college matches. Grip recently changed.',            1200.00, 'good',      'Nagpur', 'seed_bat.jpg',                   'sold',     NULL, DATE_SUB(NOW(), INTERVAL 9 DAY),  DATE_SUB(NOW(), INTERVAL 6 DAY)),
(22, 2, 6, 'JBL Go 2 Portable Speaker',         'Loud little speaker, battery still holds well.',                                  1500.00, 'fair',      'Nagpur', 'seed_jbl.jpg',         'rejected', 'Photos unclear — please upload clear photos of the actual item.', DATE_SUB(NOW(), INTERVAL 8 DAY), NULL),
(23, 4, 6, 'Prestige Induction Cooktop (1900W)', 'Barely used, bought last year. Includes original cookware.',                     1100.00, 'fair',      'Mumbai', 'seed_cooktop.jpg',                   'pending',  NULL, DATE_SUB(NOW(), INTERVAL 1 DAY),  NULL),
(24, 2, 1, 'Class 12 PCM Book Combo (NCERT + References)', 'Full set for Physics, Chemistry, Maths. Previous year papers included.',  600.00, 'good',      'Nagpur', 'seed_pcm.jpg',                   'sold',     NULL, DATE_SUB(NOW(), INTERVAL 40 DAY), DATE_SUB(NOW(), INTERVAL 34 DAY)),
(25, 2, 8, 'AmazonBasics 60L Travel Duffel Bag','Spacious, zips smooth, no tears. Used on two trips only.',                       700.00,  'good',      'Nagpur', NULL,                   'sold',     NULL, DATE_SUB(NOW(), INTERVAL 25 DAY), DATE_SUB(NOW(), INTERVAL 19 DAY)),
(26, 3, 2, 'Samsung Galaxy M32 6/128GB',        'Clean device, screen guard applied since day one. Under warranty till March.',    9500.00, 'good',      'Nagpur', 'seed_galaxy.jpg',                   'approved', NULL, DATE_SUB(NOW(), INTERVAL 3 DAY),  NULL),
(27, 3, 6, 'boAt Aavante 160 Soundbar',         '120W soundbar with wired subwoofer. Great TV upgrade for hostels.',               4500.00, 'good',      'Nagpur', 'seed_soundbar.jpg',    'approved', NULL, DATE_SUB(NOW(), INTERVAL 2 DAY),  NULL);

INSERT INTO product_checklist (product_id, is_working, no_scratches, bill_available, warranty_left, original_box) VALUES
(1,1,1,0,0,0),(2,1,1,0,0,0),(3,1,1,0,0,0),(4,1,1,0,0,0),(5,1,1,0,0,0),
(6,1,1,0,0,0),(7,1,1,0,0,0),(8,1,1,0,0,0),(9,1,1,0,0,0),(10,1,1,0,0,0),
(11,1,0,0,0,0),
(12,1,0,0,0,0),
(13,1,1,1,0,1),
(14,1,0,0,0,0),
(15,1,1,1,1,0),
(16,1,1,1,1,1),
(17,1,1,0,0,0),
(18,1,0,0,0,0),
(19,1,1,1,0,0),
(20,1,1,1,0,1),
(21,1,0,0,0,1),
(22,1,0,0,0,0),
(23,1,1,1,0,1),
(24,1,0,0,0,0),
(25,1,1,0,0,1),
(26,1,1,1,1,1),
(27,1,1,1,0,1);

INSERT INTO offers (id, product_id, customer_id, offered_price, message, status, created_at, responded_at) VALUES
(1, 14, 6,  7500.00, 'There is a small dent on the frame, offering accordingly.',   'accepted', DATE_SUB(NOW(), INTERVAL 63 DAY), DATE_SUB(NOW(), INTERVAL 62 DAY)),
(2, 21, 7,  1000.00, 'Can pick up from campus today evening.',                      'accepted', DATE_SUB(NOW(), INTERVAL 7 DAY),  DATE_SUB(NOW(), INTERVAL 6 DAY)),
(3, 19, 8,  3800.00, 'That is my budget, hope it works. Can pay cash on meet!',     'pending',  DATE_SUB(NOW(), INTERVAL 5 HOUR), NULL),
(4, 13, 10, 16500.00, 'If you include the phone cover I can do 16,500.',            'pending',  DATE_SUB(NOW(), INTERVAL 10 HOUR), NULL),
(5, 13, 9,  16000.00, NULL,                                                          'rejected', DATE_SUB(NOW(), INTERVAL 2 DAY),  DATE_SUB(NOW(), INTERVAL 1 DAY)),
(6, 17, 7,  1900.00, 'Any student discount? :)',                                     'rejected', DATE_SUB(NOW(), INTERVAL 3 DAY),  DATE_SUB(NOW(), INTERVAL 2 DAY));

INSERT INTO orders (id, product_id, customer_id, seller_id, offer_id, final_price, meet_note, status, created_at) VALUES
(1,  14, 6,  2, 1,    7500.00, 'Library gate, 5 PM',            'completed', DATE_SUB(NOW(), INTERVAL 62 DAY)),
(2,  24, 9,  2, NULL, 600.00,  'Hostel reception',              'completed', DATE_SUB(NOW(), INTERVAL 34 DAY)),
(3,  25, 8,  2, NULL, 700.00,  NULL,                            'completed', DATE_SUB(NOW(), INTERVAL 19 DAY)),
(4,  21, 7,  3, 2,    1000.00, 'Cafe near main gate',           'completed', DATE_SUB(NOW(), INTERVAL 6 DAY)),
(5,  17, 7,  2, NULL, 2200.00, 'Can pick up Sunday morning',    'placed',    DATE_SUB(NOW(), INTERVAL 1 DAY)),
(6,  1,  6,  5, NULL, 180.00,  'Canteen, 4 PM',                 'completed', DATE_SUB(NOW(), INTERVAL 150 DAY)),
(7,  2,  7,  5, NULL, 320.00,  NULL,                            'completed', DATE_SUB(NOW(), INTERVAL 135 DAY)),
(8,  3,  8,  5, NULL, 250.00,  'Metro station',                 'completed', DATE_SUB(NOW(), INTERVAL 120 DAY)),
(9,  4,  9,  5, NULL, 220.00,  NULL,                            'completed', DATE_SUB(NOW(), INTERVAL 105 DAY)),
(10, 5,  10, 5, NULL, 150.00,  'College parking',               'completed', DATE_SUB(NOW(), INTERVAL 90 DAY)),
(11, 6,  6,  5, NULL, 380.00,  NULL,                            'completed', DATE_SUB(NOW(), INTERVAL 75 DAY)),
(12, 7,  7,  5, NULL, 300.00,  'Library gate',                  'completed', DATE_SUB(NOW(), INTERVAL 60 DAY)),
(13, 8,  8,  5, NULL, 200.00,  NULL,                            'completed', DATE_SUB(NOW(), INTERVAL 45 DAY)),
(14, 9,  9,  5, NULL, 260.00,  'Hostel mess',                   'completed', DATE_SUB(NOW(), INTERVAL 30 DAY)),
(15, 10, 10, 5, NULL, 120.00,  NULL,                            'completed', DATE_SUB(NOW(), INTERVAL 15 DAY));

INSERT INTO reviews (order_id, product_id, customer_id, seller_id, rating, comment, created_at) VALUES
(1,  14, 6,  2, 5, 'Phone exactly as described. Smooth deal, met near campus. Highly recommended seller!', DATE_SUB(NOW(), INTERVAL 61 DAY)),
(2,  24, 9,  2, 4, 'Books in good condition, a few pencil marks as mentioned in the listing.',             DATE_SUB(NOW(), INTERVAL 33 DAY)),
(3,  25, 8,  2, 5, 'Bag was clean and sturdy. Friendly seller, on time.',                                 DATE_SUB(NOW(), INTERVAL 18 DAY)),
(4,  21, 7,  3, 4, 'Good bat, grip slightly worn but plays well.',                                        DATE_SUB(NOW(), INTERVAL 5 DAY)),
(6,  1,  6,  5, 5, 'Book almost new. Quick meetup, very polite seller.',                                   DATE_SUB(NOW(), INTERVAL 149 DAY)),
(7,  2,  7,  5, 5, 'Great condition and fair price. Thank you!',                                           DATE_SUB(NOW(), INTERVAL 134 DAY)),
(8,  3,  8,  5, 4, 'Book as shown, smooth deal.',                                                         DATE_SUB(NOW(), INTERVAL 119 DAY)),
(9,  4,  9,  5, 5, 'Lovely copy, seller was flexible about the meeting point.',                            DATE_SUB(NOW(), INTERVAL 104 DAY)),
(10, 5,  10, 5, 4, 'Slight fade on cover but pages perfect, as listed.',                                   DATE_SUB(NOW(), INTERVAL 89 DAY)),
(11, 6,  6,  5, 4, 'Heavy book, glad I did not buy new!',                                                  DATE_SUB(NOW(), INTERVAL 74 DAY)),
(12, 7,  7,  5, 5, 'Prompt replies and honest about the pencil notes.',                                    DATE_SUB(NOW(), INTERVAL 59 DAY)),
(13, 8,  8,  5, 4, 'Inspiring book, smooth transaction.',                                                  DATE_SUB(NOW(), INTERVAL 44 DAY)),
(14, 9,  9,  5, 5, 'Like-new copy. One of the best sellers here.',                                         DATE_SUB(NOW(), INTERVAL 29 DAY)),
(15, 10, 10, 5, 4, 'Quick and easy deal.',                                                                 DATE_SUB(NOW(), INTERVAL 14 DAY));

INSERT INTO wishlist (id, customer_id, product_id, created_at) VALUES
(1, 6,  15, DATE_SUB(NOW(), INTERVAL 3 DAY)),
(2, 10, 13, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(3, 9,  19, DATE_SUB(NOW(), INTERVAL 1 DAY));

INSERT INTO reports (id, product_id, customer_id, reason, details, status, admin_action, created_at) VALUES
(1, 20, 7, 'Fake or misleading listing', 'Photos look like stock images from the internet. Seller refused to share real photos on a video call.', 'open', NULL, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(2, 11, 8, 'Price seems wrong', '₹350 for a thick semester book seemed too cheap — turned out to be genuine. Please ignore this report.',           'resolved', 'Dismissed — listing verified by admin', DATE_SUB(NOW(), INTERVAL 5 DAY));

INSERT INTO notifications (id, user_id, message, link, is_read, created_at) VALUES
(1,  3,  'New offer of ₹16,500 received from Diya Patel for “iPhone 11 64GB (Black)”',                          'seller/offers.php',            0, DATE_SUB(NOW(), INTERVAL 10 HOUR)),
(2,  2,  'New order request from Arjun Mehta for “Godrej Study Table with Drawer” at ₹2,200',                   'seller/orders.php',            0, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(3,  2,  'New offer of ₹3,800 received from Sneha Rao for “Hercules MTB 26-inch Cycle (5 gears)”',              'seller/offers.php',            0, DATE_SUB(NOW(), INTERVAL 5 HOUR)),
(4,  6,  'Price drop! “HP Pavilion 15 (i5 10th Gen, 8GB/512GB SSD)” fell from ₹34,000 to ₹32,000',              'product.php?id=15',            0, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(5,  1,  'New listing awaiting approval: “Plastic moulded chairs (set of 2)” by Aisha Khan',                    'admin/listings.php?status=pending', 0, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(6,  1,  'New listing awaiting approval: “Prestige Induction Cooktop (1900W)” by Vikram Patil',                 'admin/listings.php?status=pending', 0, DATE_SUB(NOW(), INTERVAL 4 HOUR)),
(7,  1,  'New report on “Sony WH-CH710N Wireless Headphones”: Fake or misleading listing',                      'admin/reports.php',            0, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(8,  2,  'Your listing “JBL Go 2 Portable Speaker” was rejected: Photos unclear — please upload clear photos of the actual item.', 'seller/products.php', 1, DATE_SUB(NOW(), INTERVAL 6 DAY)),
(9,  6,  'Great news! Your offer of ₹7,500 for “Redmi Note 10 Pro 6/128GB” was accepted 🎉',                    'customer/orders.php',          1, DATE_SUB(NOW(), INTERVAL 62 DAY)),
(10, 3,  'Your listing “iPhone 11 64GB (Black)” was approved and is now live 🎉',                               'seller/products.php',          1, DATE_SUB(NOW(), INTERVAL 5 DAY)),
(11, 7,  'Deal completed! You bought “SS English Willow Cricket Bat with Stumps” — please rate the seller ⭐',   'customer/orders.php',          1, DATE_SUB(NOW(), INTERVAL 5 DAY)),
(12, 2,  'You received a 5★ review from Neha Joshi for “Redmi Note 10 Pro 6/128GB”',                            'seller/reviews.php',           1, DATE_SUB(NOW(), INTERVAL 61 DAY));
