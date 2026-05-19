-- ============================================================
--  Migration: Thêm cột Giá vốn (cost_price) cho sản phẩm
--  Chạy 1 lần trong phpMyAdmin → teashop → SQL
-- ============================================================

USE `teashop`;

ALTER TABLE `products`
  ADD COLUMN IF NOT EXISTS `cost_price` INT UNSIGNED NOT NULL DEFAULT 0
  COMMENT 'Giá vốn nhập hàng (VND) — dùng để tính lợi nhuận'
  AFTER `price`;
