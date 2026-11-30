-- AP7: GoBD-Protokoll für Merkmal- und Rollenänderungen am Artikelstamm (append-only)
-- Merkmale = dg_article_property_values; Rollen = track_stock / is_fixed_asset / AfA-Hooks.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS dg_article_property_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    article_id INT UNSIGNED NOT NULL,
    change_kind VARCHAR(32) NOT NULL,
    field_key VARCHAR(64) NOT NULL,
    property_id INT UNSIGNED NULL,
    old_value TEXT NULL,
    new_value TEXT NULL,
    changed_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_article_prop_hist_article (article_id, created_at),
    KEY idx_article_prop_hist_kind (change_kind, created_at),
    KEY idx_article_prop_hist_property (property_id),
    CONSTRAINT fk_article_prop_hist_article
        FOREIGN KEY (article_id) REFERENCES dg_calendar_articles (id) ON DELETE CASCADE,
    CONSTRAINT fk_article_prop_hist_property
        FOREIGN KEY (property_id) REFERENCES dg_article_properties (id) ON DELETE SET NULL,
    CONSTRAINT fk_article_prop_hist_user
        FOREIGN KEY (changed_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
