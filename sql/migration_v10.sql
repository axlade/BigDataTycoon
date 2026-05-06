-- ============================================================
--  Migration v10 — Conformité RGPD
--  Ajout de la preuve de consentement lors de l'inscription
-- ============================================================
USE BigDataTycoon;

ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `gdpr_consent_at` TIMESTAMP   NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `gdpr_consent_ip` VARCHAR(45) NULL DEFAULT NULL;
