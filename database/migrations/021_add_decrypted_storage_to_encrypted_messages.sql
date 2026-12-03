-- =============================================================
-- TrueCount - Decrypted Text Message Storage Tracking
-- Migration: 021
-- Description: Menambahkan kolom pelacakan folder hasil dekripsi
--              pesan teks pada tabel `encrypted_messages` agar ID
--              pesan yang terdata tetap tersinkron antara penyimpanan
--              file lokal/Docker dan database (lokal maupun cloud).
-- =============================================================

-- Catatan kompatibilitas Cloud DB / Docker / Lokal:
-- Tidak memakai statement USE agar aman untuk nama database
-- cloud apa pun (database aktif dipilih oleh koneksi/migrate.php).

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'encrypted_messages'
       AND COLUMN_NAME = 'decrypted_storage_dir') = 0,
    'ALTER TABLE `encrypted_messages` ADD COLUMN `decrypted_storage_dir` VARCHAR(64) NULL DEFAULT NULL AFTER `crypto_version`',
    'DO 0'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'encrypted_messages'
       AND COLUMN_NAME = 'decrypted_file_name') = 0,
    'ALTER TABLE `encrypted_messages` ADD COLUMN `decrypted_file_name` VARCHAR(255) NULL DEFAULT NULL AFTER `decrypted_storage_dir`',
    'DO 0'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'encrypted_messages'
       AND COLUMN_NAME = 'decrypted_hash') = 0,
    'ALTER TABLE `encrypted_messages` ADD COLUMN `decrypted_hash` VARCHAR(128) NULL DEFAULT NULL AFTER `decrypted_file_name`',
    'DO 0'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'encrypted_messages'
       AND COLUMN_NAME = 'last_decrypted_at') = 0,
    'ALTER TABLE `encrypted_messages` ADD COLUMN `last_decrypted_at` DATETIME NULL DEFAULT NULL AFTER `decrypted_hash`',
    'DO 0'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'encrypted_messages'
       AND COLUMN_NAME = 'decrypt_count') = 0,
    'ALTER TABLE `encrypted_messages` ADD COLUMN `decrypt_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `last_decrypted_at`',
    'DO 0'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
