-- Auftragsbearbeitung AB12b: Einsatzmittel am Bearbeitungskopf.
-- Quelle ist das Team-Inventar. Kein zweiter Bestand. Keine Bewertung.
-- Kein Lagerabgang, keine AfA, keine Buchung. Kein Backfill.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS dg_order_job_equipment (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id INT UNSIGNED NOT NULL,
    team_asset_id INT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NULL,
    note VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_order_job_equipment_job (job_id, start_date),
    KEY idx_order_job_equipment_asset (team_asset_id, start_date),
    CONSTRAINT fk_order_job_equipment_job
        FOREIGN KEY (job_id) REFERENCES dg_order_jobs (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_equipment_asset
        FOREIGN KEY (team_asset_id) REFERENCES dg_team_assets (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_equipment_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
