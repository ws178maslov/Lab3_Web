CREATE DATABASE IF NOT EXISTS ryadom_l3 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ryadom_l3;

CREATE TABLE IF NOT EXISTS categories (
 id INT PRIMARY KEY AUTO_INCREMENT, name VARCHAR(120) NOT NULL, alias VARCHAR(100) NOT NULL UNIQUE
);
CREATE TABLE IF NOT EXISTS manufacturers (
 id INT PRIMARY KEY AUTO_INCREMENT, name VARCHAR(120) NOT NULL
);
CREATE TABLE IF NOT EXISTS products (
 id INT PRIMARY KEY AUTO_INCREMENT,
 manufacturer_id INT NOT NULL, category_id INT NOT NULL,
 name VARCHAR(120) NOT NULL, alias VARCHAR(100) NOT NULL UNIQUE,
 short_description VARCHAR(500) NOT NULL, description TEXT NOT NULL,
 price DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK(price >= 0),
 image VARCHAR(500), available BOOLEAN NOT NULL DEFAULT TRUE,
 meta_keywords VARCHAR(255), meta_description VARCHAR(500), meta_title VARCHAR(120),
 FOREIGN KEY (manufacturer_id) REFERENCES manufacturers(id),
 FOREIGN KEY (category_id) REFERENCES categories(id)
);
CREATE TABLE IF NOT EXISTS product_properties (
 id INT PRIMARY KEY AUTO_INCREMENT, product_id INT NOT NULL,
 property_name VARCHAR(120) NOT NULL, property_value VARCHAR(255) NOT NULL,
 property_price DECIMAL(10,2) NOT NULL DEFAULT 0,
 FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS product_images (
 id INT PRIMARY KEY AUTO_INCREMENT, product_id INT NOT NULL, image VARCHAR(500) NOT NULL, title VARCHAR(120) NOT NULL,
 FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS users (
 id INT PRIMARY KEY AUTO_INCREMENT, name VARCHAR(80) NOT NULL, email VARCHAR(254) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL, role ENUM('user','admin') NOT NULL DEFAULT 'user',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, last_login DATETIME
);
CREATE TABLE IF NOT EXISTS feedback (
 id INT PRIMARY KEY AUTO_INCREMENT, user_id INT NULL, name VARCHAR(80) NOT NULL, email VARCHAR(254) NOT NULL,
 subject VARCHAR(80) NOT NULL, message TEXT NOT NULL, rating TINYINT CHECK(rating BETWEEN 1 AND 5),
 status ENUM('new','in_progress','resolved') NOT NULL DEFAULT 'new',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL
);
CREATE TABLE IF NOT EXISTS user_sessions (
 id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 session_data MEDIUMBLOB NOT NULL, expires_at BIGINT NOT NULL, INDEX (expires_at)
);
CREATE TABLE IF NOT EXISTS user_actions (
 id INT PRIMARY KEY AUTO_INCREMENT, user_id INT NOT NULL, action VARCHAR(120) NOT NULL,
 page VARCHAR(120) NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS cart_items (
 user_id INT NOT NULL, product_id INT NOT NULL,
 PRIMARY KEY (user_id, product_id),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE CASCADE
);

INSERT IGNORE INTO categories VALUES (1,'Помощь детям','children'),(2,'Забота о старших','seniors'),(3,'Адресная помощь','direct');
INSERT IGNORE INTO manufacturers VALUES (1,'Фонд Рядом');

INSERT IGNORE INTO products (id,manufacturer_id,category_id,name,alias,short_description,description,image) VALUES
(1,1,1,'Школьный набор','school-kit','Собираем рюкзаки, тетради и канцелярию.','Помощь семьям к началу учебного года.','first'),
(2,1,1,'Семейная гостиная','family-room','Бесплатные занятия для детей и встречи для родителей.','Организация регулярных занятий и встреч.','first'),
(3,1,1,'Наставник рядом','mentor','Помогаем подросткам с учёбой и выбором профессии.','Индивидуальные встречи с наставником.','first'),
(4,1,2,'Добрый звонок','good-call','Волонтёры созваниваются с одинокими людьми.','Регулярное общение и поддержка по телефону.','second'),
(5,1,2,'Помощь на дому','home-aid','Доставляем продукты и помогаем с бытовыми делами.','Поддержка пожилых людей на дому.','second'),
(6,1,2,'Клуб общения','social-club','Устраиваем встречи и совместные занятия.','Совместные прогулки, встречи и творческие занятия.','second'),
(7,1,3,'Продуктовая корзина','food-basket','Собираем продукты длительного хранения.','Формируем и передаём продуктовые наборы.','third'),
(8,1,3,'Тёплый склад','warm-warehouse','Принимаем сезонную одежду и обувь.','Передаём одежду и обувь в хорошем состоянии.','third'),
(9,1,3,'Экстренная поддержка','urgent-aid','Помогаем семьям с вещами первой необходимости.','Поддержка после чрезвычайных ситуаций.','third');

INSERT INTO product_properties (product_id, property_name, property_value)
SELECT p.id,'Формат участия','Волонтёрство' FROM products p
WHERE p.id BETWEEN 1 AND 9 AND NOT EXISTS
(SELECT 1 FROM product_properties x WHERE x.product_id = p.id AND x.property_name = 'Формат участия');

INSERT INTO product_images (product_id, image, title)
SELECT p.id,p.image,p.name FROM products p
WHERE p.id BETWEEN 1 AND 9 AND p.image IS NOT NULL AND NOT EXISTS
(SELECT 1 FROM product_images x WHERE x.product_id = p.id AND x.image = p.image);
