-- ============================================================
--  Migration v2 — Système de recherche progressif
-- ============================================================
USE bdt2;

-- File d'attente de recherche (une recherche active à la fois)
CREATE TABLE IF NOT EXISTS research_queue (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  game_id     INT UNSIGNED NOT NULL,
  tech_id     VARCHAR(20)  NOT NULL,
  rp_invested DECIMAL(10,3) DEFAULT 0,
  started_day INT UNSIGNED  DEFAULT 1,
  UNIQUE KEY uq_game (game_id),
  FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE
) ENGINE=InnoDB;
