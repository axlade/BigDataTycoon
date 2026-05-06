-- ============================================================
--  Migration v12 — Système d'amis
-- ============================================================
USE BigDataTycoon;

-- Statut en ligne (mis à jour à chaque appel API)
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `last_activity` TIMESTAMP NULL DEFAULT NULL;

-- Table des relations d'amitié (sans FK inline pour éviter l'erreur 150)
CREATE TABLE IF NOT EXISTS `friendships` (
  `id`           INT(11)      NOT NULL AUTO_INCREMENT,
  `requester_id` INT(11)      NOT NULL,
  `addressee_id` INT(11)      NOT NULL,
  `status`       ENUM('pending','accepted') NOT NULL DEFAULT 'pending',
  `created_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE  KEY `uq_pair` (`requester_id`, `addressee_id`),
  KEY `idx_addressee` (`addressee_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Ajout des clés étrangères séparément
ALTER TABLE `friendships`
  ADD CONSTRAINT `fk_fs_requester` FOREIGN KEY (`requester_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_fs_addressee` FOREIGN KEY (`addressee_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
