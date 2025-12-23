-- Create Database
CREATE DATABASE IF NOT EXISTS `hotel_reservation` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `hotel_reservation`;

-- Table: users
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('customer','admin','receptionist') DEFAULT 'customer',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Table: room_types
CREATE TABLE `room_types` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `description` text DEFAULT NULL,
  `base_price` decimal(10,2) NOT NULL,
  `max_occupancy` int(11) NOT NULL,
  `amenities` text DEFAULT NULL,
  `image_url` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Вставка типов номеров
INSERT INTO `room_types` (`name`, `description`, `base_price`, `max_occupancy`, `amenities`, `image_url`) VALUES
-- 1. Стандартный номер
('Стандартный одноместный', 
 'Простой и комфортный номер с одной кроватью для одного человека. Идеально подходит для деловых поездок.',
 2500.00, 
 1, 
 'Wi-Fi, Телевизор, Мини-бар, Кондиционер, Сейф',
 '/images/standard_single.jpg'),
-- 2. Стандартный двухместный
('Стандартный двухместный', 
 'Уютный номер с двумя раздельными кроватями для двух человек. Отличное соотношение цены и качества.',
 3500.00, 
 2, 
 'Wi-Fi, Телевизор, Мини-бар, Кондиционер, Фен, Сейф',
 '/images/standard_double.jpg'),
-- 3. Полулюкс
('Полулюкс', 
 'Просторный номер с гостиной зоной и отдельной спальней. Подходит для семей или длительного проживания.',
 5500.00, 
 3, 
 'Wi-Fi, Телевизор Smart TV, Мини-бар, Кондиционер, Фен, Халаты, Тапочки, Кофемашина',
 '/images/junior_suite.jpg'),
-- 4. Люкс
('Люкс', 
 'Роскошный номер с панорамным видом, гостиной, спальней и ванной комнатой с джакузи.',
 8500.00, 
 2, 
 'Wi-Fi, Телевизор Smart TV 4K, Мини-бар премиум, Кондиционер, Джакузи, Сауна, Халаты, Тапочки, Кофемашина Nespresso, Доступ в лаунж',
 '/images/suite.jpg'),
-- 5. Семейный номер
('Семейный номер', 
 'Просторный номер для семьи с детьми. Включает основную кровать и две односпальные кровати для детей.',
 6000.00, 
 4, 
 'Wi-Fi, Два телевизора, Мини-бар, Кондиционер, Детские принадлежности, Игровая зона для детей',
 '/images/family_room.jpg'),
-- 6. Делюкс
('Номер Делюкс', 
 'Просторный номер улучшенной категории с зоной для отдыха и рабочим столом.',
 4500.00, 
 2, 
 'Wi-Fi, Телевизор Smart TV, Мини-бар, Кондиционер, Рабочий стол, Кофемашина, Вид на город',
 '/images/deluxe.jpg'),
-- 7. Номер для людей с ограниченными возможностями
('Доступный номер', 
 'Специально оборудованный номер для гостей с ограниченными возможностями.',
 3000.00, 
 2, 
 'Wi-Fi, Телевизор, Широкие дверные проемы, Поручни в ванной, Кнопка вызова персонала, Низкие раковины',
 '/images/accessible.jpg'),
-- 8. Бизнес-номер
('Бизнес-номер', 
 'Номер для деловых поездок с расширенной рабочей зоной и офисным оборудованием.',
 5000.00, 
 1, 
 'Wi-Fi высокоскоростной, Принтер/сканер/копир, Рабочий стол, Телефон с прямой линией, Кофемашина, Доступ в бизнес-центр',
 '/images/business_room.jpg'),
-- 9. Номер с видом на море
('Номер с видом на море', 
 'Романтичный номер с балконом и панорамным видом на море.',
 7000.00, 
 2, 
 'Wi-Fi, Телевизор, Мини-бар, Кондиционер, Балкон, Шезлонги, Романтическое украшение по запросу',
 '/images/sea_view.jpg'),
-- 10. Апартаменты
('Апартаменты', 
 'Просторные апартаменты с кухней, гостиной и спальней для длительного проживания.',
 9500.00, 
 4, 
 'Wi-Fi, Полностью оборудованная кухня, Гостиная, Два телевизора, Стиральная машина, Посудомоечная машина',
 '/images/apartment.jpg');

-- Table: rooms
CREATE TABLE `rooms` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `room_number` varchar(10) NOT NULL,
  `room_type_id` int(11) NOT NULL,
  `floor` int(11) DEFAULT NULL,
  `status` enum('available','occupied','maintenance') DEFAULT 'available',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `room_number` (`room_number`),
  KEY `room_type_id` (`room_type_id`),
  CONSTRAINT `rooms_ibfk_1` FOREIGN KEY (`room_type_id`) REFERENCES `room_types` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Вставка номеров
INSERT INTO `rooms` (`room_number`, `room_type_id`, `floor`, `status`) VALUES
-- 1 этаж: Стандартные номера (101-110)
('101', 1, 1, 'available'), -- Стандартный одноместный
('102', 1, 1, 'available'),
('103', 2, 1, 'available'), -- Стандартный двухместный
('104', 2, 1, 'available'),
('105', 2, 1, 'available'),
('106', 6, 1, 'available'), -- Делюкс
('107', 6, 1, 'available'),
('108', 7, 1, 'available'), -- Доступный номер
('109', 8, 1, 'available'), -- Бизнес-номер
('110', 8, 1, 'occupied'),
-- 2 этаж: Номера среднего класса (201-210)
('201', 2, 2, 'available'), -- Стандартный двухместный
('202', 2, 2, 'available'),
('203', 6, 2, 'available'), -- Делюкс
('204', 6, 2, 'maintenance'),
('205', 6, 2, 'available'),
('206', 9, 2, 'available'), -- Вид на море
('207', 9, 2, 'occupied'),
('208', 3, 2, 'available'), -- Полулюкс
('209', 3, 2, 'available'),
('210', 5, 2, 'available'), -- Семейный номер
-- 3 этаж: Премиум номера (301-310)
('301', 3, 3, 'available'), -- Полулюкс
('302', 3, 3, 'available'),
('303', 4, 3, 'available'), -- Люкс
('304', 4, 3, 'available'),
('305', 4, 3, 'occupied'),
('306', 5, 3, 'available'), -- Семейный номер
('307', 5, 3, 'available'),
('308', 9, 3, 'available'), -- Вид на море
('309', 9, 3, 'available'),
('310', 10, 3, 'available'), -- Апартаменты
-- 4 этаж: Люксы и апартаменты (401-410)
('401', 4, 4, 'available'), -- Люкс
('402', 4, 4, 'available'),
('403', 4, 4, 'available'),
('404', 10, 4, 'maintenance'), -- Апартаменты
('405', 10, 4, 'available'),
('406', 10, 4, 'available'),
('407', 9, 4, 'available'), -- Вид на море
('408', 9, 4, 'available'),
('409', 3, 4, 'available'), -- Полулюкс
('410', 3, 4, 'available'),
-- 5 этаж: Президентские номера (501-510)
('501', 4, 5, 'available'), -- Люкс (президентский)
('502', 4, 5, 'available'),
('503', 10, 5, 'available'), -- Апартаменты премиум
('504', 10, 5, 'available'),
('505', 10, 5, 'available'),
('506', 9, 5, 'available'), -- Вид на море (премиум)
('507', 9, 5, 'available'),
('508', 3, 5, 'available'), -- Полулюкс
('509', 6, 5, 'available'), -- Делюкс
('510', 6, 5, 'available'),
-- Дополнительные номера (601-615) для большей гибкости
('601', 1, 6, 'available'), -- Стандартный одноместный
('602', 1, 6, 'available'),
('603', 2, 6, 'available'), -- Стандартный двухместный
('604', 2, 6, 'available'),
('605', 2, 6, 'available'),
('606', 5, 6, 'available'), -- Семейный номер
('607', 5, 6, 'available'),
('608', 7, 6, 'available'), -- Доступный номер
('609', 8, 6, 'available'), -- Бизнес-номер
('610', 8, 6, 'available'),
('611', 6, 6, 'available'), -- Делюкс
('612', 6, 6, 'available'),
('613', 9, 6, 'available'), -- Вид на море
('614', 3, 6, 'available'), -- Полулюкс
('615', 4, 6, 'available'); -- Люкс


-- Table: reservations
CREATE TABLE `reservations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `room_id` int(11) NOT NULL,
  `check_in_date` date NOT NULL,
  `check_out_date` date NOT NULL,
  `guests` int(11) NOT NULL,
  `total_amount` decimal(10,2) NOT NULL,
  `status` enum('pending','confirmed','cancelled','completed') DEFAULT 'pending',
  `special_requests` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `room_id` (`room_id`),
  CONSTRAINT `reservations_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `reservations_ibfk_2` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Table: payments
CREATE TABLE `payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `reservation_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` enum('credit_card','debit_card','cash','online') NOT NULL,
  `payment_status` enum('pending','completed','failed','refunded') DEFAULT 'pending',
  `transaction_id` varchar(100) DEFAULT NULL,
  `payment_date` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `reservation_id` (`reservation_id`),
  CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `users` (`id`, `first_name`, `last_name`, `email`, `phone`, `password`, `role`, `created_at`) VALUES
(1, 'Admin', 'User', 'admin@hotel.com', '019875687758', '$2y$10$oUzONsdkmyUct4zReda.9uImUSIpQ.s23R../PPnY8IzB.cslXmDy', 'admin', '2025-06-14 15:17:58'),
(2, 'Reception', 'Staff', 'receptionist@hotel.com', '01589756987', '$2y$10$TwnL53tuYFoB2jo9JzTDaeu5SnN.R3smgsMp..jQXLQs/y./HQgJ2', 'receptionist', '2025-06-29 21:29:59');

select * from users;