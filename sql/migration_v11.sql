-- ============================================================
--  Migration v11 — Double authentification TOTP
-- ============================================================
USE BigDataTycoon;

ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `totp_secret`  VARCHAR(32) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `totp_enabled` TINYINT(1)  NOT NULL DEFAULT 0;
