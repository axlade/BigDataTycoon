-- ============================================================
-- Migration v4 : Système de concurrents IA
-- Base : BigDataTycoon  |  MariaDB 10.5
--
-- À exécuter UNIQUEMENT si schema.sql a déjà été appliqué
-- (tables games, rooms, servers, etc. existent déjà)
-- mais que les tables concurrents n'existent pas encore.
-- ============================================================

-- ── Concurrents IA ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `competitors` (
  `id`               int(11)       NOT NULL AUTO_INCREMENT,
  `game_id`          int(11)       NOT NULL,
  `name`             varchar(100)  NOT NULL,
  `level`            enum('WEAK','NORMAL','STRONG','GENIUS') DEFAULT 'NORMAL',
  `power`            float         DEFAULT 50.0,
  `money`            decimal(15,2) DEFAULT 50000.00,
  `reputation`       float         DEFAULT 50.0,
  `technology_level` int(11)       DEFAULT 0,
  `last_attack_day`  int(11)       DEFAULT 0,
  `attack_cooldown`  int(11)       DEFAULT 3,
  `status`           enum('active','defeated','ally') DEFAULT 'active',
  `created_day`      int(11)       DEFAULT 1,
  `client_count`     int(11)       DEFAULT 0,
  `valuation`        decimal(15,2) DEFAULT 0.00,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`game_id`) REFERENCES `games` (`id`) ON DELETE CASCADE,
  INDEX `idx_game` (`game_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── Attaques des concurrents ──────────────────────────────────
CREATE TABLE IF NOT EXISTS `competitor_attacks` (
  `id`               int(11)       NOT NULL AUTO_INCREMENT,
  `game_id`          int(11)       NOT NULL,
  `competitor_id`    int(11)       NOT NULL,
  `attack_type`      enum('HACK','STEAL_CONTRACT','INNOVATION','SABOTAGE','REPUTATION_SMEAR') NOT NULL,
  `target_id`        int(11)       DEFAULT NULL,
  `impact`           varchar(100)  DEFAULT NULL,
  `cost_to_player`   decimal(15,2) DEFAULT 0,
  `reputation_delta` float         DEFAULT 0.0,
  `status`           enum('pending','active','defended','failed') DEFAULT 'pending',
  `day_triggered`    int(11)       NOT NULL,
  `day_resolved`     int(11)       DEFAULT NULL,
  `defense_choice`   varchar(50)   DEFAULT NULL,
  `mini_game_score`  int(11)       DEFAULT NULL,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`game_id`)       REFERENCES `games`       (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`competitor_id`) REFERENCES `competitors` (`id`) ON DELETE CASCADE,
  INDEX `idx_game`       (`game_id`),
  INDEX `idx_competitor` (`competitor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── Innovations des concurrents ───────────────────────────────
CREATE TABLE IF NOT EXISTS `competitor_innovations` (
  `id`                    int(11)      NOT NULL AUTO_INCREMENT,
  `game_id`               int(11)      NOT NULL,
  `competitor_id`         int(11)      NOT NULL,
  `innovation_name`       varchar(100) NOT NULL,
  `effect`                varchar(200) DEFAULT NULL,
  `day_created`           int(11)      NOT NULL,
  `player_reputation_hit` float        DEFAULT -5.0,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`game_id`)       REFERENCES `games`       (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`competitor_id`) REFERENCES `competitors` (`id`) ON DELETE CASCADE,
  INDEX `idx_game` (`game_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── Colonnes de défense sur games ────────────────────────────
ALTER TABLE `games`
  ADD COLUMN IF NOT EXISTS `hack_defense_level` int(11) DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `security_incidents` int(11) DEFAULT 0;
