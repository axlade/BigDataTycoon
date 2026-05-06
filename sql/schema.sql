-- ============================================================
--  DataCenter Manager — Schema v1.0
--  Base : BigDataTycoon  |  MariaDB 10.5
-- ============================================================
USE BigDataTycoon;

-- ── UTILISATEURS ──────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `users` (
  `id`            int(11)      NOT NULL AUTO_INCREMENT,
  `username`      varchar(50)  NOT NULL,
  `email`         varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `created_at`    timestamp    NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_username` (`username`),
  UNIQUE KEY `uq_email`    (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── PARTIES ───────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `games` (
  `id`          int(11)        NOT NULL AUTO_INCREMENT,
  `user_id`     int(11)        NOT NULL,
  `money`       decimal(15,2)  DEFAULT 100000.00,
  `day`         smallint(5)    DEFAULT 1,
  `time_of_day` decimal(6,3)   DEFAULT 0.000,
  `rp`          decimal(10,3)  DEFAULT 0.000,
  `total_rev`   decimal(15,2)  DEFAULT 0.00,
  `total_exp`   decimal(15,2)  DEFAULT 100000.00,
  `cam_x`       smallint(6)    DEFAULT 0,
  `cam_y`       smallint(6)    DEFAULT 0,
  `reputation`  float          NOT NULL DEFAULT 50,
  `created_at`  timestamp      NOT NULL DEFAULT current_timestamp(),
  `updated_at`  timestamp      NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  INDEX `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── SALLES ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `rooms` (
  `id`      int(11)    NOT NULL AUTO_INCREMENT,
  `game_id` int(11)    NOT NULL,
  `type`    varchar(20) NOT NULL,
  `x`       tinyint(3) NOT NULL,
  `y`       tinyint(3) NOT NULL,
  `w`       tinyint(3) NOT NULL,
  `h`       tinyint(3) NOT NULL,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`game_id`) REFERENCES `games` (`id`) ON DELETE CASCADE,
  INDEX `idx_game` (`game_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── SERVEURS ──────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `servers` (
  `id`      int(11)       NOT NULL AUTO_INCREMENT,
  `game_id` int(11)       NOT NULL,
  `room_id` int(11)       NOT NULL,
  `type`    varchar(20)   NOT NULL,
  `health`  decimal(5,2)  DEFAULT 100.00,
  `active`  tinyint(1)    DEFAULT 1,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`game_id`) REFERENCES `games` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE CASCADE,
  INDEX `idx_game` (`game_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── EMPLOYÉS ──────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `employees` (
  `id`        int(11)      NOT NULL AUTO_INCREMENT,
  `game_id`   int(11)      NOT NULL,
  `type`      varchar(20)  NOT NULL,
  `name`      varchar(100) NOT NULL,
  `salary`    decimal(8,2) NOT NULL,
  `happiness` decimal(5,2) DEFAULT 100.00,
  `pos_x`     decimal(8,4) DEFAULT 2.0,
  `pos_y`     decimal(8,4) DEFAULT 2.0,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`game_id`) REFERENCES `games` (`id`) ON DELETE CASCADE,
  INDEX `idx_game` (`game_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── CONTRATS ──────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `contracts` (
  `id`           int(11)       NOT NULL AUTO_INCREMENT,
  `game_id`      int(11)       NOT NULL,
  `name`         varchar(100)  NOT NULL,
  `cap`          int(11)       NOT NULL,
  `pay`          decimal(10,2) NOT NULL,
  `dur`          smallint(5)   NOT NULL,
  `days_left`    smallint(5)   NOT NULL,
  `tier`         tinyint(3)    NOT NULL,
  `penalty`      decimal(12,2) NOT NULL,
  `is_available` tinyint(1)    DEFAULT 0,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`game_id`) REFERENCES `games` (`id`) ON DELETE CASCADE,
  INDEX `idx_game` (`game_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── PRÊTS ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `loans` (
  `id`             int(11)       NOT NULL AUTO_INCREMENT,
  `game_id`        int(11)       NOT NULL,
  `amount`         decimal(12,2) NOT NULL,
  `remaining`      decimal(12,2) NOT NULL,
  `daily_interest` decimal(10,4) NOT NULL,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`game_id`) REFERENCES `games` (`id`) ON DELETE CASCADE,
  INDEX `idx_game` (`game_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── RECHERCHES ────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `researched_techs` (
  `id`            int(11)     NOT NULL AUTO_INCREMENT,
  `game_id`       int(11)     NOT NULL,
  `tech_id`       varchar(20) NOT NULL,
  `researched_at` timestamp   NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tech` (`game_id`, `tech_id`),
  FOREIGN KEY (`game_id`) REFERENCES `games` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── FILE DE RECHERCHE ACTIVE ──────────────────────────────────
CREATE TABLE IF NOT EXISTS `research_queue` (
  `id`          int(11)       NOT NULL AUTO_INCREMENT,
  `game_id`     int(11)       NOT NULL,
  `tech_id`     varchar(20)   NOT NULL,
  `rp_invested` decimal(10,3) DEFAULT 0,
  `started_day` int(11)       DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_game` (`game_id`),
  FOREIGN KEY (`game_id`) REFERENCES `games` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── CLIENTS ABONNÉS ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `clients` (
  `id`           int(11)       NOT NULL AUTO_INCREMENT,
  `game_id`      int(11)       NOT NULL,
  `name`         varchar(100)  NOT NULL,
  `tier`         varchar(20)   NOT NULL DEFAULT 'SMALL',
  `required_cap` int(11)       NOT NULL DEFAULT 0,
  `monthly_rev`  decimal(12,2) NOT NULL DEFAULT 0,
  `satisfaction` decimal(5,2)  NOT NULL DEFAULT 80.00,
  `joined_day`   int(11)       NOT NULL DEFAULT 1,
  `status`       enum('active','at_risk','churned') NOT NULL DEFAULT 'active',
  PRIMARY KEY (`id`),
  FOREIGN KEY (`game_id`) REFERENCES `games` (`id`) ON DELETE CASCADE,
  INDEX `idx_game` (`game_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── OFFRES CLIENTS DISPONIBLES ────────────────────────────────
CREATE TABLE IF NOT EXISTS `client_offers` (
  `id`           int(11)       NOT NULL AUTO_INCREMENT,
  `game_id`      int(11)       NOT NULL,
  `name`         varchar(100)  NOT NULL,
  `tier`         varchar(20)   NOT NULL DEFAULT 'SMALL',
  `required_cap` int(11)       NOT NULL DEFAULT 0,
  `monthly_rev`  decimal(12,2) NOT NULL DEFAULT 0,
  `min_rep`      int(11)       NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`game_id`) REFERENCES `games` (`id`) ON DELETE CASCADE,
  INDEX `idx_game` (`game_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ── CONCURRENTS IA ────────────────────────────────────────────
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

-- ── ATTAQUES DES CONCURRENTS ──────────────────────────────────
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

-- ── INNOVATIONS DES CONCURRENTS ───────────────────────────────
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

-- ── COLONNES ADDITIONNELLES SUR GAMES ─────────────────────────
ALTER TABLE `games`
  ADD COLUMN IF NOT EXISTS `hack_defense_level` int(11) DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `security_incidents` int(11) DEFAULT 0;
