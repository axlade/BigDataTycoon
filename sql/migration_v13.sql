-- ============================================================
--  Migration v13 — Invitations Versus entre amis
-- ============================================================
USE BigDataTycoon;

CREATE TABLE IF NOT EXISTS `versus_invites` (
  `id`           INT(11)      NOT NULL AUTO_INCREMENT,
  `from_user_id` INT(11)      NOT NULL,
  `to_user_id`   INT(11)      NOT NULL,
  `match_id`     INT(11)      NOT NULL,
  `status`       ENUM('pending','accepted','declined','expired') NOT NULL DEFAULT 'pending',
  `created_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_to_user` (`to_user_id`, `status`),
  KEY `idx_from_user` (`from_user_id`),
  KEY `idx_match` (`match_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
