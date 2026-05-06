-- ============================================================
-- Migration v5 : Ajout client_count + valuation sur competitors
-- Base : BigDataTycoon  |  MariaDB 10.5
--
-- À exécuter UNIQUEMENT si migration_v4 a déjà été appliquée
-- sans ces colonnes. Si vous partez du schema.sql complet
-- ou du migration_v4 ci-dessus, ce fichier est inutile.
-- ============================================================
USE BigDataTycoon;

ALTER TABLE `competitors`
  ADD COLUMN IF NOT EXISTS `client_count` int(11)       DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `valuation`    decimal(15,2) DEFAULT 0.00;

-- Initialiser les valeurs existantes selon le niveau
UPDATE `competitors` SET
  `client_count` = CASE `level`
    WHEN 'WEAK'   THEN 4
    WHEN 'NORMAL' THEN 9
    WHEN 'STRONG' THEN 16
    WHEN 'GENIUS' THEN 28
    ELSE 5
  END,
  `valuation` = CASE `level`
    WHEN 'WEAK'   THEN  80000
    WHEN 'NORMAL' THEN 210000
    WHEN 'STRONG' THEN 520000
    WHEN 'GENIUS' THEN 950000
    ELSE 150000
  END
WHERE `client_count` = 0;
