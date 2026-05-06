-- migration_v7.sql — Mode Versus (v7b: sans HP, avec started_at pour sync)
USE bdt2;

-- 1. Colonne versus_match_id sur games
ALTER TABLE games ADD COLUMN versus_match_id INT DEFAULT NULL;

-- 2. Table principale (schéma sans hp1/hp2, avec started_at)
CREATE TABLE IF NOT EXISTS versus_matches (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  player1_id  INT NOT NULL,
  player2_id  INT DEFAULT NULL,
  game1_id    INT DEFAULT NULL,
  game2_id    INT DEFAULT NULL,
  status      ENUM('waiting','active','finished') NOT NULL DEFAULT 'waiting',
  winner_id   INT DEFAULT NULL,
  score1      FLOAT DEFAULT 0,
  score2      FLOAT DEFAULT 0,
  started_at  TIMESTAMP NULL DEFAULT NULL,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  finished_at TIMESTAMP NULL DEFAULT NULL
);

-- 3. Table des malus
CREATE TABLE IF NOT EXISTS versus_malus (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  match_id       INT NOT NULL,
  sender_game_id INT NOT NULL,
  target_game_id INT NOT NULL,
  type           VARCHAR(50) NOT NULL,
  applied        TINYINT(1) NOT NULL DEFAULT 0,
  created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 4. Nettoyage pour installations existantes avec hp1/hp2 (ignoré si absent)
ALTER TABLE versus_matches DROP COLUMN hp1;
ALTER TABLE versus_matches DROP COLUMN hp2;

-- 5. Ajout started_at pour installations existantes (ignoré si déjà présent)
ALTER TABLE versus_matches ADD COLUMN started_at TIMESTAMP NULL DEFAULT NULL AFTER score2;
