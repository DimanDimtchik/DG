-- HP6: Foto und Datei an der Abnahme getrennt einstellbar.
-- Freies Foto hängt am Auftrag, nicht am Kriterium.
-- Bestehende Kriterien ohne neue Schalter bleiben mit ihren Fotos lesbar.
-- Die bisherige Fotopflicht an jedem Kriterium entfällt. Kein Backfill. Keine Unterschrift. Keine Buchung.
SET NAMES utf8mb4;

ALTER TABLE dg_order_job_acceptance_items
    ADD COLUMN IF NOT EXISTS proof_kind VARCHAR(16) NOT NULL DEFAULT 'confirm' AFTER origin,
    ADD COLUMN IF NOT EXISTS requires_photo TINYINT(1) NOT NULL DEFAULT 0 AFTER proof_kind,
    ADD COLUMN IF NOT EXISTS requires_file TINYINT(1) NOT NULL DEFAULT 0 AFTER requires_photo;

-- Freies Foto am Auftrag. Nur anhängen. Kein DELETE aus der UI.
CREATE TABLE IF NOT EXISTS dg_order_job_photos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id INT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_path VARCHAR(500) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_order_job_photos_job (job_id, id),
    CONSTRAINT fk_order_job_photos_job
        FOREIGN KEY (job_id) REFERENCES dg_order_jobs (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_photos_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Datei am Kriterium, auch PDF. Nur wenn das Kriterium die Datei verlangt.
CREATE TABLE IF NOT EXISTS dg_order_job_acceptance_files (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id INT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_path VARCHAR(500) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_order_job_acceptance_files_item (item_id, id),
    CONSTRAINT fk_order_job_acceptance_files_item
        FOREIGN KEY (item_id) REFERENCES dg_order_job_acceptance_items (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_acceptance_files_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
