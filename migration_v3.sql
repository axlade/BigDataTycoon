-- ============================================================
-- Migration v3 : Systeme de clients par abonnement + reputation
-- A executer une seule fois sur la base existante
-- ============================================================

-- Ajout de la colonne reputation dans la table games
ALTER TABLE games ADD COLUMN IF NOT EXISTS reputation FLOAT NOT NULL DEFAULT 50.0;

-- Table des clients actifs (abonnements en cours)
CREATE TABLE IF NOT EXISTS clients (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    game_id       INT NOT NULL,
    name          VARCHAR(100) NOT NULL,
    tier          ENUM('SMALL','MEDIUM','LARGE','HYPERSCALE') NOT NULL,
    required_cap  INT NOT NULL,
    monthly_rev   FLOAT NOT NULL,
    satisfaction  FLOAT NOT NULL DEFAULT 80.0,
    joined_day    INT NOT NULL DEFAULT 1,
    status        ENUM('active','at_risk','churned') NOT NULL DEFAULT 'active',
    FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE,
    INDEX idx_game_status (game_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Table des offres de clients disponibles a signer
CREATE TABLE IF NOT EXISTS client_offers (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    game_id       INT NOT NULL,
    name          VARCHAR(100) NOT NULL,
    tier          ENUM('SMALL','MEDIUM','LARGE','HYPERSCALE') NOT NULL,
    required_cap  INT NOT NULL,
    monthly_rev   FLOAT NOT NULL,
    min_rep       INT NOT NULL DEFAULT 0,
    FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
