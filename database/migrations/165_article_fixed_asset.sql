-- AP6: Anlagevermögen-Rolle am Artikelstamm + AfA-Hook-Felder (keine Buchung)
-- track_stock und is_fixed_asset sind unabhängig kombinierbar (Lager vs. Anlage).
SET NAMES utf8mb4;

ALTER TABLE dg_calendar_articles
    ADD COLUMN is_fixed_asset TINYINT(1) NOT NULL DEFAULT 0 AFTER stock_place_mode,
    ADD COLUMN fixed_asset_afa_preset VARCHAR(64) NOT NULL DEFAULT '' AFTER is_fixed_asset,
    ADD COLUMN fixed_asset_useful_life_years SMALLINT UNSIGNED NULL AFTER fixed_asset_afa_preset;

CREATE INDEX idx_calendar_articles_fixed_asset
    ON dg_calendar_articles (is_fixed_asset, catalog_kind);
