-- AP14a: optionale Kennung am Artikelstamm (Klassifikation, Zoll, Ursprung, Herstellernummer).
-- Kein Backfill. Leer bleibt leer. Keine Maske. Keine Bestandsbuchung.
SET NAMES utf8mb4;

ALTER TABLE dg_calendar_articles
    ADD COLUMN class_system VARCHAR(16) NOT NULL DEFAULT '' AFTER track_expiry,
    ADD COLUMN class_code VARCHAR(64) NOT NULL DEFAULT '' AFTER class_system,
    ADD COLUMN class_label VARCHAR(191) NOT NULL DEFAULT '' AFTER class_code,
    ADD COLUMN hs_code VARCHAR(16) NOT NULL DEFAULT '' AFTER class_label,
    ADD COLUMN origin_country CHAR(2) NOT NULL DEFAULT '' AFTER hs_code,
    ADD COLUMN manufacturer_sku VARCHAR(64) NOT NULL DEFAULT '' AFTER origin_country;
