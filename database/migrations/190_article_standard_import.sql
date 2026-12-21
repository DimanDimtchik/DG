-- AP10b: Schema Importlauf und Prüfliste für Klassifikation und Merkmale.
-- Noch kein Leser, noch keine Maske. Kein Artikel wird geändert. Kein Backfill.
-- Verwerfen nur bei preview. Ein übernommener Lauf wird nicht gelöscht.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS dg_article_standard_imports (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    source_system VARCHAR(16) NOT NULL DEFAULT '',
    file_name VARCHAR(191) NOT NULL DEFAULT '',
    status VARCHAR(16) NOT NULL DEFAULT 'preview',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_article_standard_imports_status (status, id),
    CONSTRAINT chk_article_standard_imports_source CHECK (source_system IN ('', 'gpc', 'unspsc', 'etim', 'eclass', 'schema', 'eigen')),
    CONSTRAINT chk_article_standard_imports_status CHECK (status IN ('preview', 'applied', 'discarded')),
    CONSTRAINT fk_article_standard_imports_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dg_article_standard_import_rows (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    import_id INT UNSIGNED NOT NULL,
    article_id INT UNSIGNED NULL,
    match_key VARCHAR(64) NOT NULL DEFAULT '',
    field_key VARCHAR(64) NOT NULL DEFAULT '',
    group_code VARCHAR(64) NOT NULL DEFAULT '',
    old_value TEXT NULL,
    new_value TEXT NULL,
    row_status VARCHAR(16) NOT NULL,
    reject_reason VARCHAR(191) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    KEY idx_article_standard_import_rows_import (import_id, id),
    KEY idx_article_standard_import_rows_article (article_id),
    CONSTRAINT chk_article_standard_import_rows_status CHECK (row_status IN ('new', 'same', 'conflict', 'unmatched', 'rejected', 'applied', 'kept')),
    CONSTRAINT fk_article_standard_import_rows_import
        FOREIGN KEY (import_id) REFERENCES dg_article_standard_imports (id) ON DELETE RESTRICT,
    CONSTRAINT fk_article_standard_import_rows_article
        FOREIGN KEY (article_id) REFERENCES dg_calendar_articles (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
