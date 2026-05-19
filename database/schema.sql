-- ============================================================
--  Moctra Teashop — Schema đầy đủ (All-in-one)
--  Database: teashop  |  Engine: InnoDB  |  Charset: utf8mb4
--  Tạo lại: DROP database rồi chạy file này (không cần migrate thêm)
--  Cập nhật lần cuối: 2026-04-30
-- ============================================================

CREATE DATABASE IF NOT EXISTS `teashop`
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_unicode_ci;

USE `teashop`;

-- ------------------------------------------------------------
-- 1. users
-- ------------------------------------------------------------
CREATE TABLE `users` (
  `id`              INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  `username`        VARCHAR(30)      NOT NULL,
  `password`        VARCHAR(255)     NOT NULL,
  `email`           VARCHAR(150)     NOT NULL DEFAULT '',
  `phone`           VARCHAR(20)      NOT NULL DEFAULT '',
  `address`         TEXT,
  `role`            ENUM('customer','admin') NOT NULL DEFAULT 'customer',
  `is_locked`       TINYINT(1)       NOT NULL DEFAULT 0,
  `failed_attempts` INT              NOT NULL DEFAULT 0,
  `created_at`      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tài khoản admin mặc định (password: admin123)
INSERT INTO `users` (`username`, `password`, `email`, `phone`, `role`) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin@moctra.vn', '0900000000', 'admin');

-- ------------------------------------------------------------
-- 2. categories
-- ------------------------------------------------------------
CREATE TABLE `categories` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(100) NOT NULL,
  `slug`       VARCHAR(100) NOT NULL,
  `icon`       VARCHAR(50)  NOT NULL DEFAULT 'fa-solid fa-mug-hot',
  `sort_order` INT          NOT NULL DEFAULT 0,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `categories` (`name`, `slug`, `icon`, `sort_order`) VALUES
('Trà xanh',     'tra-xanh',     'fa-solid fa-leaf',        1),
('Trà oolong',   'tra-oolong',   'fa-solid fa-seedling',    2),
('Trà đen',      'tra-den',      'fa-solid fa-mug-hot',     3),
('Trà thảo mộc', 'tra-thao-moc', 'fa-solid fa-mortar-pestle', 4),
('Hộp quà',      'hop-qua',      'fa-solid fa-gift',        5);

-- ------------------------------------------------------------
-- 3. products  (bao gồm cost_price từ migrate_cost_price.sql)
-- ------------------------------------------------------------
CREATE TABLE `products` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(255) NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `price`       INT UNSIGNED NOT NULL DEFAULT 0,
  `cost_price`  INT UNSIGNED NOT NULL DEFAULT 0
                COMMENT 'Giá vốn nhập hàng (VND) — dùng để tính lợi nhuận',
  `price_old`   INT UNSIGNED          DEFAULT NULL,
  `origin`      VARCHAR(100)          DEFAULT NULL,
  `weight`      VARCHAR(50)           DEFAULT NULL,
  `type`        ENUM('la','tui_loc','bot','hop_qua') DEFAULT NULL,
  `is_featured` TINYINT(1)   NOT NULL DEFAULT 0,
  `is_new`      TINYINT(1)   NOT NULL DEFAULT 0,
  `stock`       INT          NOT NULL DEFAULT 0,
  `image`       VARCHAR(255)          DEFAULT NULL,
  `description` TEXT,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_category` (`category_id`),
  KEY `idx_featured` (`is_featured`),
  KEY `idx_new`      (`is_new`),
  CONSTRAINT `fk_product_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. coupons  (tạo trước orders vì orders có FK coupon_id)
--    Bao gồm các cột từ migrate_coupons.sql + migrate_coupon_roles.sql
-- ------------------------------------------------------------
CREATE TABLE `coupons` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`             VARCHAR(50)  NOT NULL,
  `discount_type`    ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  `discount_value`   INT UNSIGNED NOT NULL DEFAULT 0,
  `min_order`        INT UNSIGNED NOT NULL DEFAULT 0,
  `max_uses`         INT          NOT NULL DEFAULT 0,
  `used_count`       INT          NOT NULL DEFAULT 0,
  `expires_at`       DATE                  DEFAULT NULL,
  `is_active`        TINYINT(1)   NOT NULL DEFAULT 1,
  `coupon_role`      ENUM('public','private') NOT NULL DEFAULT 'public',
  `specific_user_id` INT UNSIGNED          DEFAULT NULL,
  `condition_type`   ENUM('none','min_spent','new_member') NOT NULL DEFAULT 'none',
  `condition_value`  INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mã mẫu
INSERT IGNORE INTO `coupons` (`code`, `discount_type`, `discount_value`, `min_order`, `max_uses`, `expires_at`) VALUES
('MOCTRA10', 'percent', 10,    200000, 100, DATE_ADD(CURDATE(), INTERVAL 30 DAY)),
('GIAM50K',  'fixed',   50000, 350000, 50,  DATE_ADD(CURDATE(), INTERVAL 14 DAY)),
('VIPONLY',  'percent', 20,    800000, 0,   NULL);

-- ------------------------------------------------------------
-- 5. orders  (bao gồm coupon_id, discount_amount, is_gifted)
-- ------------------------------------------------------------
CREATE TABLE `orders` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_code`      VARCHAR(20)           DEFAULT NULL,
  `user_id`         INT UNSIGNED NOT NULL,
  `full_name`       VARCHAR(100) NOT NULL,
  `phone`           VARCHAR(20)  NOT NULL,
  `address`         TEXT         NOT NULL,
  `note`            TEXT,
  `payment_method`  ENUM('cod','momo','bank') NOT NULL DEFAULT 'cod',
  `status`          ENUM('pending','processing','shipping','delivered','reviewed','cancelled') NOT NULL DEFAULT 'pending',
  `total`           INT UNSIGNED NOT NULL DEFAULT 0,
  `coupon_id`       INT UNSIGNED          DEFAULT NULL,
  `discount_amount` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_gifted`       TINYINT(1)   NOT NULL DEFAULT 0,
  `paid_at`         DATETIME              DEFAULT NULL
                    COMMENT 'Thời điểm thanh toán xác nhận qua Pay2S webhook',
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user`    (`user_id`),
  KEY `idx_status`  (`status`),
  KEY `idx_created` (`created_at`),
  KEY `idx_coupon`  (`coupon_id`),
  UNIQUE KEY `uq_order_code` (`order_code`),
  CONSTRAINT `fk_order_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 6. order_items
-- ------------------------------------------------------------
CREATE TABLE `order_items` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id`     INT UNSIGNED NOT NULL,
  `product_id`   INT UNSIGNED NOT NULL,
  `product_name` VARCHAR(255) NOT NULL,
  `price`        INT UNSIGNED NOT NULL DEFAULT 0,
  `qty`          INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_order`   (`order_id`),
  KEY `idx_product` (`product_id`),
  CONSTRAINT `fk_item_order`   FOREIGN KEY (`order_id`)   REFERENCES `orders`   (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_item_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 7. contacts
-- ------------------------------------------------------------
CREATE TABLE `contacts` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(100) NOT NULL,
  `email`       VARCHAR(150)          DEFAULT '',
  `phone`       VARCHAR(20)           DEFAULT '',
  `subject`     VARCHAR(200)          DEFAULT 'Liên hệ chung',
  `message`     TEXT         NOT NULL,
  `admin_reply` TEXT                  DEFAULT NULL,
  `replied_at`  DATETIME              DEFAULT NULL,
  `status`      ENUM('new','read','replied') NOT NULL DEFAULT 'new',
  `admin_note`  TEXT,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 8. wishlist
-- ------------------------------------------------------------
CREATE TABLE `wishlist` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_product` (`user_id`, `product_id`),
  KEY `idx_user`    (`user_id`),
  KEY `idx_product` (`product_id`),
  CONSTRAINT `fk_wish_user`    FOREIGN KEY (`user_id`)    REFERENCES `users`    (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wish_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 9. product_reviews
-- ------------------------------------------------------------
CREATE TABLE `product_reviews` (
  `id`          INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  `product_id`  INT UNSIGNED     NOT NULL,
  `user_id`     INT UNSIGNED     NOT NULL,
  `rating`      TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `comment`     TEXT,
  `admin_reply` TEXT                      DEFAULT NULL,
  `replied_at`  DATETIME                  DEFAULT NULL,
  `created_at`  TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_product` (`user_id`, `product_id`),
  KEY `idx_product` (`product_id`),
  KEY `idx_user`    (`user_id`),
  CONSTRAINT `fk_rev_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rev_user`    FOREIGN KEY (`user_id`)    REFERENCES `users`    (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 10. notifications  (từ migrate_voucher_system.sql)
-- ------------------------------------------------------------
CREATE TABLE `notifications` (
  `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `user_id`      INT UNSIGNED  NOT NULL,
  `type`         ENUM('review_reply','contact_reply','voucher_gifted','payment_confirmed') NOT NULL,
  `reference_id` INT UNSIGNED  NOT NULL DEFAULT 0,
  `message`      VARCHAR(1000) NOT NULL DEFAULT '',
  `is_read`      TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_read` (`user_id`, `is_read`),
  KEY `idx_created`   (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 11. inventory_history
-- ------------------------------------------------------------
CREATE TABLE `inventory_history` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id`    INT UNSIGNED NOT NULL,
  `admin_id`      INT UNSIGNED          DEFAULT NULL,
  `change_amount` INT          NOT NULL DEFAULT 0,
  `old_stock`     INT          NOT NULL DEFAULT 0,
  `new_stock`     INT          NOT NULL DEFAULT 0,
  `note`          VARCHAR(255) NOT NULL DEFAULT '',
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_product` (`product_id`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 12. products — Dữ liệu mẫu 44 sản phẩm (ảnh đã map sẵn)
-- ------------------------------------------------------------
INSERT INTO `products`
  (`name`, `category_id`, `price`, `cost_price`, `price_old`, `origin`, `weight`, `type`,
   `is_featured`, `is_new`, `stock`, `image`, `description`)
VALUES
-- TRÀ XANH (category_id = 1)
('Trà Xanh Thái Nguyên Thượng Hạng', 1, 250000, 120000, NULL, 'Thái Nguyên, Việt Nam', '200g', 'la', 1, 0, 50, 'tra-xanh-thai-nguyen-thuong-hang.jpg', 'Vị chát dịu, hậu ngọt sâu, mang hương cốm non đặc trưng của trà Tân Cương.'),
('Trà Shan Tuyết Cổ Thụ Hà Giang', 1, 350000, 150000, NULL, 'Hà Giang, Việt Nam', '100g', 'la', 1, 0, 30, 'tra-shan-tuyet-co-thu-ha-giang.jpeg', 'Hái từ cây cổ thụ, búp trà phủ lông tơ trắng, nước vàng sánh, hương thơm mộc mạc.'),
('Trà Xanh Ướp Hoa Lài', 1, 160000, 80000, 200000, 'Lâm Đồng, Việt Nam', '250g', 'la', 0, 0, 40, 'tra-xanh-uop-hoa-lai.jpg', 'Trà xanh xao kỹ ướp cùng hoa lài tươi tự nhiên, mang lại cảm giác thanh mát, thư giãn.'),
('Trà Sen Tây Hồ Bách Diệp', 1, 800000, 300000, NULL, 'Hà Nội, Việt Nam', '100g', 'la', 1, 0, 15, 'tra-sen-tay-ho-bach-diep.jpg', 'Dòng trà xa xỉ ướp từ hoa sen Bách Diệp Hồ Tây, hương thơm tinh khiết, đậm đà vị truyền thống.'),
('Trà Xanh Bancha', 1, 220000, 100000, 260000, 'Shizuoka, Nhật Bản', '200g', 'la', 0, 0, 35, 'tra-xanh-bancha.jpg', 'Lá trà già thu hoạch muộn, lượng caffeine thấp, rất lành tính và phù hợp uống vào buổi tối.'),
('Trà Long Tỉnh Hàng Châu', 1, 550000, 250000, NULL, 'Hàng Châu, Trung Quốc', '100g', 'la', 0, 0, 20, 'tra-long-tinh-hang-chau.jpg', 'Búp trà dẹt phẳng, màu xanh mướt, pha ra nước trong, vị thanh ngọt và thoảng hương hạt dẻ.'),
('Trà Xanh Lộc Phát Pha Chế', 1, 180000, 90000, 220000, 'Bảo Lộc, Việt Nam', '500g', 'la', 0, 0, 60, 'tra-xanh-loc-phat-pha-che.jpg', 'Trà xanh chuyên dụng cho pha chế trà chanh, trà đá tại các quán nước, giữ vị tốt khi thêm đá.'),
('Bột Matcha Uji Ceremonial', 1, 450000, 220000, NULL, 'Kyoto, Nhật Bản', '100g', 'bot', 1, 0, 25, 'bot-matcha-uji-ceremonial.jpg', 'Dùng trong Trà Đạo, bột siêu mịn màu xanh ngọc bích, vị đắng dịu, Umami cực kỳ rõ nét.'),
('Bột Matcha Vụ Xuân Shizuoka', 1, 380000, 180000, NULL, 'Shizuoka, Nhật Bản', '100g', 'bot', 0, 0, 30, 'bot-matcha-vu-xuan-shizuoka.jpg', 'Thu hoạch từ búp lá non vụ xuân, vị thanh mát, hoàn hảo để pha chế Matcha Latte.'),
('Bột Houjicha (Trà Xanh Rang)', 1, 400000, 190000, NULL, 'Nhật Bản', '100g', 'bot', 0, 1, 20, 'bot-ujimatcha.jpg', 'Trà xanh trải qua quá trình rang, bột màu nâu caramel, hương khói thơm bùi, ít caffeine.'),
-- TRÀ OOLONG (category_id = 2)
('Trà Ô Long Tứ Quý', 2, 320000, 150000, NULL, 'Lâm Đồng, Việt Nam', '250g', 'la', 1, 0, 35, 'tra-o-long-tu-quy.jpg', 'Mang hương hoa mộc lan nhẹ nhàng, vị thanh tao, nước vàng xanh óng ánh đẹp mắt.'),
('Trà Thiết Quan Âm Phúc Kiến', 2, 400000, 180000, NULL, 'Phúc Kiến, Trung Quốc', '100g', 'la', 1, 0, 25, 'tra-thiet-quan-am-phuc-kien.jpg', 'Viên trà cuộn tròn chặt chẽ, khi pha nở bung, hương thơm lan tỏa mạnh, pha được rất nhiều nước.'),
('Trà Ô Long Sữa', 2, 350000, 160000, NULL, 'Nam Đầu, Đài Loan', '200g', 'la', 0, 0, 30, 'tra-o-long-sua.jpg', 'Dòng Ô long đặc biệt có mùi thơm béo ngậy của sữa tươi tự nhiên cùng vị ngọt ngào lưu luyến.'),
('Trà Ô Long Nhân Sâm', 2, 450000, 200000, NULL, 'Nam Đầu, Đài Loan', '150g', 'la', 0, 0, 20, 'tra-o-long-nhan-sam.jpg', 'Trà được phủ lớp bột nhân sâm mịn, uống vào ngọt giọng, bồi bổ khí huyết cực tốt.'),
('Trà Ô Long Mộc Châu Cao Cấp', 2, 300000, 140000, 360000, 'Sơn La, Việt Nam', '250g', 'la', 0, 0, 40, 'tra-o-long-moc-chau.jpg', 'Trồng ở cao nguyên mù sương, chất trà dày dặn, chát nhẹ ban đầu và ngọt hậu kéo dài.'),
('Trà Ô Long Đen (Đại Hồng Bào)', 2, 800000, 350000, NULL, 'Vũ Di Sơn, Trung Quốc', '100g', 'la', 1, 0, 10, 'tra-o-long-den.jpg', 'Nước trà màu hổ phách đậm, mang hương khói than củi nhẹ và vị khoáng chất đặc trưng của vách đá.'),
('Trà Ô Long Thúy Ngọc', 2, 280000, 130000, NULL, 'Bảo Lộc, Việt Nam', '250g', 'la', 0, 0, 35, 'tra-o-long-thuy-ngoc.png', 'Hương hoa ngọc lan dịu dàng, dễ uống, vô cùng thích hợp cho phái nữ thưởng thức mỗi ngày.'),
-- TRÀ ĐEN (category_id = 3)
('Trà Đen Assam Đậm Vị', 3, 230000, 110000, NULL, 'Đài Loan', '200g', 'la', 1, 0, 45, 'tra-den-assam.jpg', 'Vị đậm đà nồng nàn, màu nước đỏ tươi, là lựa chọn hoàn hảo để pha trà sữa truyền thống.'),
('Trà Bá Tước (Earl Grey)', 3, 260000, 120000, NULL, 'Anh Quốc', '150g', 'la', 0, 0, 40, 'tra-ba-tuoc.jpg', 'Trà đen ướp tinh dầu cam Bergamot, mang hương vị hoàng gia sang trọng và quyến rũ.'),
('Trà Đen Ceylon', 3, 280000, 130000, NULL, 'Sri Lanka', '250g', 'la', 0, 0, 35, 'tra-den-ceylon.png', 'Chát thanh tao, hậu ngọt êm, nước trà có màu sắc rực rỡ và hương thơm thoang thoảng.'),
('Trà English Breakfast', 3, 300000, 140000, NULL, 'Anh Quốc', '200g', 'la', 0, 0, 30, 'tra-english-breakfast.jpg', 'Hỗn hợp trà đen mạnh mẽ, giúp tỉnh táo tinh thần, rất tuyệt vời khi thưởng thức cùng bữa sáng.'),
('Trà Đen Chuyên Pha Trà Sữa', 3, 160000, 80000, 190000, 'Lâm Đồng, Việt Nam', '500g', 'la', 0, 0, 55, 'tra-den-chuyen-pha-tra-sua.jpg', 'Lá trà đen xao kỹ, cốt trà đậm đặc không bị lấn át bởi vị béo của bột sữa.'),
('Hồng Trà Cổ Thụ Suối Giàng', 3, 350000, 160000, NULL, 'Yên Bái, Việt Nam', '100g', 'la', 1, 0, 25, 'hong-tra-co-thu-suoi-giang.jpg', 'Lên men từ lá trà Shan Tuyết cổ thụ, vị ngọt như mật ong rừng, hoàn toàn không có vị chát.'),
('Trà Đen Nguyên Lá Khô', 3, 150000, 70000, NULL, 'Phú Thọ, Việt Nam', '250g', 'la', 0, 0, 50, 'tra-den-nguyen-la-kho.jpg', 'Sản xuất theo phương pháp truyền thống, giữ nguyên vóc dáng lá trà, thích hợp uống hàng ngày.'),
-- TRÀ THẢO MỘC (category_id = 4)
('Trà Hoa Cúc Vàng Sấy Lạnh', 4, 180000, 80000, NULL, 'Hưng Yên, Việt Nam', '100g', 'la', 0, 0, 40, 'tra-hoa-cuc-vang-say-lanh.jpg', 'Hoa cúc nguyên bông sấy lạnh giữ màu, giúp an thần, sáng mắt, giải nhiệt cơ thể hiệu quả.'),
('Trà Nụ Hoa Hồng Đà Lạt', 4, 200000, 90000, NULL, 'Lâm Đồng, Việt Nam', '100g', 'la', 0, 0, 35, 'tra-nu-hoa-hong-da-lat.jpg', 'Nụ hồng hàm tiếu sấy khô, chứa nhiều vitamin C giúp dưỡng nhan và làm mờ thâm sạm.'),
('Trà Đậu Biếc Khô', 4, 140000, 60000, NULL, 'Đồng Tháp, Việt Nam', '100g', 'la', 0, 0, 45, 'tra-hoa-dau-biec.jpg', 'Tạo màu xanh dương/tím tự nhiên cực đẹp cho đồ uống, giàu chất chống oxy hóa.'),
('Trà Hoa Nhài Tự Nhiên', 4, 170000, 75000, NULL, 'Hà Nội, Việt Nam', '100g', 'la', 0, 0, 40, 'tra-hoa-nhai-tu-nhien.png', 'Hương hoa nhài nồng nàn quyến rũ, giúp xua tan mệt mỏi, giảm stress và thanh lọc cơ thể.'),
('Trà Quế Hoa (Hoa Mộc)', 4, 280000, 120000, NULL, 'Hà Giang, Việt Nam', '50g', 'la', 0, 0, 20, 'tra-hoa-moc.jpg', 'Những nụ hoa nhỏ li ti nhưng mang hương thơm ngọt ngào tựa như trái dứa và quả mơ chín.'),
('Trà Hoa Oải Hương (Lavender)', 4, 350000, 150000, NULL, 'Provence, Pháp', '50g', 'la', 0, 1, 25, 'tra-hoa-lavender.jpg', 'Hương thơm thư giãn cực mạnh, là thần dược hỗ trợ một giấc ngủ sâu và ngon giấc.'),
('Trà Nụ Tam Thất Bao Tử', 4, 550000, 250000, NULL, 'Lào Cai, Việt Nam', '100g', 'la', 0, 1, 15, 'tra-nu-tam-that-bao-tu.jpg', 'Vị đắng nhẹ lúc đầu nhưng hậu ngọt sâu, đặc trị chứng mất ngủ kinh niên và cao huyết áp.'),
('Trà Gừng Mật Ong Hòa Tan', 4, 95000, 45000, 120000, 'Việt Nam', 'Hộp 20 gói', 'tui_loc', 0, 0, 60, 'tra-gung-mat-ong-hoa-tan.png', 'Dạng gói tiện lợi, giúp làm ấm bụng tức thì, giải cảm và chống buồn nôn hiệu quả.'),
('Trà Táo Đỏ Kỷ Tử Dưỡng Nhan', 4, 180000, 85000, NULL, 'Tân Cương, Trung Quốc', '250g', 'la', 0, 0, 40, 'tra-tao-do-ky-tu.jpg', 'Sự kết hợp hoàn hảo giúp bổ máu, lưu thông khí huyết, vị ngọt thanh tự nhiên rất dễ uống.'),
('Set Trà Thảo Mộc 7 Vị', 4, 220000, 90000, NULL, 'Việt Nam', '10 gói/hộp', 'tui_loc', 0, 0, 30, 'tra-thao-moc-7-vi.jpg', 'Đóng gói sẵn từng set nhỏ gồm táo đỏ, kỷ tử, long nhãn, hoa cúc... bồi bổ sức khỏe toàn diện.'),
('Trà Gừng Khô Cắt Lát', 4, 130000, 60000, 160000, 'Đắk Lắk, Việt Nam', '200g', 'la', 0, 0, 50, 'tra-gung-kho-cat-lat.jpg', 'Hương vị nồng ấm, cay nhẹ, rất tốt cho hệ tiêu hóa và tăng cường hệ miễn dịch mùa lạnh.'),
('Trà Atiso Túi Lọc', 4, 150000, 70000, NULL, 'Đà Lạt, Việt Nam', 'Hộp 100 túi', 'tui_loc', 0, 0, 40, 'tra-atiso- tui-loc.jpg', 'Dạng túi lọc tiện dụng, giúp mát gan, thanh nhiệt, giải độc cơ thể do bia rượu.'),
('Trà Cam Quế Mật Ong Khô', 4, 240000, 110000, NULL, 'Việt Nam', '15 gói/hộp', 'tui_loc', 0, 0, 35, 'tra-cam-que-mat-ong.jpg', 'Vị chua ngọt của cam vàng hòa quyện hương quế nồng ấm, thích hợp uống vào buổi sáng.'),
('Trà Khổ Qua Rừng Sấy Khô', 4, 160000, 75000, NULL, 'Tây Ninh, Việt Nam', '150g', 'la', 0, 0, 40, 'tra-kho-qua-rung-say-kho.jpg', 'Khổ qua thái mỏng sấy giòn, vị đắng đặc trưng, hỗ trợ hạ đường huyết và giảm mỡ máu.'),
('Trà Đào Túi Lọc Mộc Trà', 4, 65000, 35000, 85000, 'Phú Thọ, Việt Nam', 'Hộp 25 túi', 'tui_loc', 0, 1, 80, 'tra-dao-tui-loc-moc-tra.jpg', 'Từng túi lọc gọn nhẹ mang hương đào tươi mát, chỉ cần 3 phút có ngay ly trà đào thơm lừng.'),
('Trà Đào Mật Ong Hàn Quốc', 4, 280000, 130000, NULL, 'Hàn Quốc', 'Hũ 1kg', 'la', 0, 1, 30, 'tra-dao-mat-ong-han-quoc.jpg', 'Dạng mứt sệt có xác đào giòn sần sật, pha cùng nước lạnh và đá viên để giải khát mùa hè.'),
('Set Trà Đào Cam Sả Tiện Lợi', 4, 220000, 100000, NULL, 'Việt Nam', '10 set/hộp', 'tui_loc', 0, 1, 40, 'set-tra-dao-cam-sa-tien-loi.jpg', 'Đóng sẵn tỷ lệ chuẩn trà đào, cam sấy và sả khô, dễ dàng pha chế tại nhà chuẩn vị ngoài quán.'),
-- HỘP QUÀ (category_id = 5)
('Hộp Quà Trà Ô Long Tứ Linh', 5, 890000, 450000, NULL, 'Lâm Đồng, Việt Nam', 'Hộp 400g', 'hop_qua', 1, 0, 15, 'hop-qua-tra-o-long-tu-linh.jpg', 'Gồm 4 hộp Ô long cao cấp nhỏ gọn, đóng trong hộp gỗ khắc laser sang trọng biếu đối tác.'),
('Set Quà Trà Chiều Anh Quốc', 5, 1200000, 550000, NULL, 'Nhập khẩu Anh', 'Hộp 300g', 'hop_qua', 1, 0, 10, 'set-qua-tra-chieu-anh-quoc.jpeg', 'Gồm Earl Grey, English Breakfast kèm một bộ tách trà sứ hoàng gia tinh tế.'),
('Set Quà Biếu Tết Thượng Hạng', 5, 850000, 400000, NULL, 'Thái Nguyên, Việt Nam', 'Hộp 500g', 'hop_qua', 1, 0, 12, 'set-tra-biet-tet-thuong-hang.jpg', 'Thiết kế hộp giấy đỏ ép kim cao cấp, bên trong là dòng trà Nõn Tôm đậm đà hương vị truyền thống.');
