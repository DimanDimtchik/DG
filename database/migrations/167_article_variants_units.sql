-- AP8: Artikel-Varianten (SKU-Eltern) + Verpackungs-/Verkaufseinheiten mit Umrechnung
-- Bestand bleibt immer in der Lagereinheit (dg_calendar_articles.unit / stock_qty).
-- Umrechnung und Varianten erzeugen keine Bestandsbuchung.
SET NAMES utf8mb4;

ALTER TABLE dg_calendar_articles
    ADD COLUMN variant_parent_id INT UNSIGNED NULL DEFAULT NULL AFTER fixed_asset_useful_life_years,
    ADD COLUMN variant_label VARCHAR(80) NOT NULL DEFAULT '' AFTER variant_parent_id;

CREATE INDEX idx_calendar_articles_variant_parent
    ON dg_calendar_articles (variant_parent_id, catalog_kind);

CREATE TABLE IF NOT EXISTS dg_article_pack_units (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    article_id INT UNSIGNED NOT NULL,
    code VARCHAR(32) NOT NULL,
    label VARCHAR(64) NOT NULL,
    factor_to_stock DECIMAL(18, 6) NOT NULL,
    barcode VARCHAR(32) NOT NULL DEFAULT '',
    is_sales_default TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dg_apu_article_code (article_id, code),
    KEY idx_dg_apu_article (article_id, sort_order, id),
    KEY idx_dg_apu_sales (article_id, is_sales_default)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
