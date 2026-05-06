-- migration_v8.sql — Gestion du temps en BDD côté match (versus)
USE bdt2;

-- current_day : watermark partagé des ticks traités pour les deux joueurs
-- pending_events1/2 : events en attente de livraison par joueur
ALTER TABLE versus_matches
  ADD COLUMN current_day     INT  NOT NULL DEFAULT 1    AFTER started_at,
  ADD COLUMN pending_events1 TEXT          DEFAULT NULL  AFTER current_day,
  ADD COLUMN pending_events2 TEXT          DEFAULT NULL  AFTER pending_events1;

