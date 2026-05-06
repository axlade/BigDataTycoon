-- ============================================================
--  Migration v9 — Nouvelles fonctionnalités multijoueur
--  - max_days : durée de partie choisie
--  - last_seen1/2 : détection de déconnexion
--  - versus_malus : blocked + defense_expires_at + defense_token (mini-jeu)
-- ============================================================
USE BigDataTycoon;

ALTER TABLE `versus_matches`
  ADD COLUMN IF NOT EXISTS `max_days`    SMALLINT    NOT NULL DEFAULT 250,
  ADD COLUMN IF NOT EXISTS `last_seen1`  TIMESTAMP   NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `last_seen2`  TIMESTAMP   NULL DEFAULT NULL;

ALTER TABLE `versus_malus`
  ADD COLUMN IF NOT EXISTS `blocked`             TINYINT(1)   NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `defense_expires_at`  TIMESTAMP    NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `defense_token`       VARCHAR(64)  NULL DEFAULT NULL;
