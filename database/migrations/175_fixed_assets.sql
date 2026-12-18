-- Anlagenbuch Welle 1: Anlagenkarte + AfA-/Abgangs-Ereignisse (ohne Ledger-Buchung)
-- Ledger-source depreciation / asset_disposal folgt in AF7/AF8; manual_batch_id = Posting-Ref.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS dg_fixed_assets (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    asset_number VARCHAR(32) NOT NULL,
    name VARCHAR(255) NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'active',
    acquisition_date DATE NOT NULL,
    acquisition_cost_net DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    useful_life_years SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    afa_method VARCHAR(24) NOT NULL DEFAULT 'linear',
    afa_preset VARCHAR(64) NOT NULL DEFAULT '',
    asset_account VARCHAR(16) NOT NULL DEFAULT '',
    expense_account VARCHAR(16) NOT NULL DEFAULT '',
    article_id INT UNSIGNED NULL,
    source_voucher_id INT UNSIGNED NULL,
    -- Denormalisierter Cache; maßgeblich sind Events + Ledger-Postings (AF7/AF8).
    accumulated_depreciation DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    disposed_at DATE NULL,
    disposal_note VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_fixed_assets_number (asset_number),
    KEY idx_fixed_assets_status (status),
    KEY idx_fixed_assets_acquisition (acquisition_date),
    KEY idx_fixed_assets_article (article_id),
    KEY idx_fixed_assets_voucher (source_voucher_id),
    KEY idx_fixed_assets_method (afa_method),
    CONSTRAINT fk_fixed_assets_article
        FOREIGN KEY (article_id) REFERENCES dg_calendar_articles (id) ON DELETE SET NULL,
    CONSTRAINT fk_fixed_assets_voucher
        FOREIGN KEY (source_voucher_id) REFERENCES dg_vouchers (id) ON DELETE SET NULL,
    CONSTRAINT fk_fixed_assets_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Freigegebene AfA-/Abgangs-Ereignisse (Idempotenz + Link zum Journal-Batch).
-- kind: depreciation | disposal · höchstens ein Event je Anlage+kind+Geschäftsjahr.
CREATE TABLE IF NOT EXISTS dg_fixed_asset_events (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    asset_id INT UNSIGNED NOT NULL,
    kind VARCHAR(24) NOT NULL,
    fiscal_year SMALLINT UNSIGNED NOT NULL,
    event_date DATE NOT NULL,
    amount DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    -- Posting-Ref auf dg_manual_journal_batches.id (kein FK: GoBD-Zeilen bleiben bei Batch-Löschversuchen).
    manual_batch_id INT UNSIGNED NULL,
    note VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_fixed_asset_event_year (asset_id, kind, fiscal_year),
    KEY idx_fixed_asset_events_year (fiscal_year, kind),
    KEY idx_fixed_asset_events_batch (manual_batch_id),
    CONSTRAINT fk_fixed_asset_events_asset
        FOREIGN KEY (asset_id) REFERENCES dg_fixed_assets (id) ON DELETE CASCADE,
    CONSTRAINT fk_fixed_asset_events_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
