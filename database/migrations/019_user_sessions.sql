-- =============================================================
-- TrueCount - Single Session Per Account
-- Migration: 019
-- Description: Tabel user_sessions untuk melacak sesi aktif per user.
--              UNIQUE KEY pada user_id memastikan hanya 1 sesi aktif
--              per akun (login pertama yang berlaku).
-- =============================================================

USE `truecount_db`;

-- Buat tabel user_sessions jika belum ada
CREATE TABLE IF NOT EXISTS `user_sessions` (
  `id`         CHAR(36)        NOT NULL COMMENT 'UUID v4, menjadi klaim `sid` di JWT',
  `user_id`    INT UNSIGNED    NOT NULL COMMENT 'FK ke users.id',
  `created_at` DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME        NOT NULL COMMENT 'Selaras dengan JWT exp',
  `ip_address` VARCHAR(45)     DEFAULT NULL,
  `user_agent` VARCHAR(255)    DEFAULT NULL,
  `revoked_at` DATETIME        DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_sessions_user_id` (`user_id`),
  CONSTRAINT `fk_user_sessions_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Index untuk query lookup sid (sudah ada PK id)
-- Index untuk cleanup sesi kedaluwarsa
CREATE INDEX `idx_user_sessions_expires_at` ON `user_sessions` (`expires_at`);