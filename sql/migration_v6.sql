-- migration_v6.sql — Formes de salles libres
USE bdt2;

ALTER TABLE rooms ADD COLUMN cells TEXT NULL AFTER h;
ALTER TABLE rooms ADD COLUMN cell_count INT NOT NULL DEFAULT 1 AFTER cells;

-- Remettre à jour cell_count pour les salles existantes (rectangles)
UPDATE rooms SET cell_count = w * h WHERE cells IS NULL;
