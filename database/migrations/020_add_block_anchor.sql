-- =============================================================
-- TrueCount - Anchor NEAR pada blocks
-- Migration: 020
-- Description: Kolom status anchor on-chain untuk block sealed.
--              Anchor TIDAK disimpan di kolom `data` karena `data`
--              masuk perhitungan current_hash — mengubahnya akan
--              merusak verifikasi hash-chain. Kolom baru berada di
--              luar payload yang di-hash sehingga verifikasi lokal
--              tidak terpengaruh.
--
--              anchor_status: none | pending | anchored | failed
-- =============================================================

ALTER TABLE `blocks`
    ADD COLUMN `anchor_status`     VARCHAR(16)  NOT NULL DEFAULT 'none',
    ADD COLUMN `tx_hash`           VARCHAR(128) NULL,
    ADD COLUMN `near_account`      VARCHAR(64)  NULL,
    ADD COLUMN `near_network`      VARCHAR(16)  NULL,
    ADD COLUMN `anchor_error`      VARCHAR(255) NULL,
    ADD COLUMN `anchor_updated_at` DATETIME     NULL;
