-- AP16a: optionale Einkaufsfelder an der Einkaufsquelle (Mindestmenge, Lieferzeit, Bestelleinheit).
-- Leer bleibt leer. Kein Backfill. Keine Maske. Einkaufsliste unverändert. Keine Bestandsbuchung.
SET NAMES utf8mb4;

ALTER TABLE dg_article_purchase_sources
    ADD COLUMN min_order_qty DECIMAL(18,6) NULL DEFAULT NULL AFTER note,
    ADD COLUMN lead_time_days INT NULL DEFAULT NULL AFTER min_order_qty,
    ADD COLUMN order_unit_code VARCHAR(32) NOT NULL DEFAULT '' AFTER lead_time_days;
