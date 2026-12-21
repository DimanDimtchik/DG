-- AP15a: optionale übergeordnete Pack-Einheit für die Verpackungskette.
-- Leer = hängt direkt an der Lagereinheit. Bestehende Pack-Zeilen bleiben ohne Eltern.
-- Kein Backfill. Keine Maske. Keine Bestandsbuchung.
SET NAMES utf8mb4;

ALTER TABLE dg_article_pack_units
    ADD COLUMN parent_pack_unit_id INT UNSIGNED NULL DEFAULT NULL AFTER sort_order;
