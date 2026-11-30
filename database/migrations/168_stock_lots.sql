-- AP9a: Chargen / Serien / MHD — Schema
-- Bestand bleibt GoBD-führend über dg_stock_movements (+ lot_id).
-- Pflicht-Logik und UI folgen in AP9b–AP9g.
SET NAMES utf8mb4;

ALTER TABLE dg_calendar_articles
    ADD COLUMN track_lot TINYINT(1) NOT NULL DEFAULT 0 AFTER variant_label,
    ADD COLUMN track_serial TINYINT(1) NOT NULL DEFAULT 0 AFTER track_lot,
    ADD COLUMN track_expiry TINYINT(1) NOT NULL DEFAULT 0 AFTER track_serial;

CREATE TABLE IF NOT EXISTS dg_stock_lots (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    article_id INT UNSIGNED NOT NULL,
    lot_kind ENUM('batch', 'serial') NOT NULL DEFAULT 'batch',
    lot_code VARCHAR(64) NOT NULL,
    expiry_date DATE NULL DEFAULT NULL,
    note VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dg_stock_lots_article_kind_code (article_id, lot_kind, lot_code),
    KEY idx_dg_stock_lots_article (article_id, expiry_date, id),
    KEY idx_dg_stock_lots_expiry (expiry_date),
    CONSTRAINT fk_dg_stock_lots_article FOREIGN KEY (article_id) REFERENCES dg_calendar_articles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE dg_stock_movements
    ADD COLUMN lot_id INT UNSIGNED NULL DEFAULT NULL AFTER package_id,
    ADD KEY idx_stock_mov_lot (lot_id);

ALTER TABLE dg_voucher_items
    ADD COLUMN lot_id INT UNSIGNED NULL DEFAULT NULL AFTER article_id,
    ADD KEY idx_voucher_item_lot (lot_id);
