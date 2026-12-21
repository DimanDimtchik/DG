-- Auftragsbearbeitung AB17: benannte Meilensteine am Bearbeitungskopf.
-- Leistungsstand neben Abschlag und Schlussrechnung. Kein Beleg, keine Buchung.
-- Kein Backfill. Die Zeile bleibt. Erreicht setzt Zeitpunkt und Person.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS dg_order_job_milestones (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id INT UNSIGNED NOT NULL,
    label VARCHAR(120) NOT NULL,
    is_reached TINYINT(1) NOT NULL DEFAULT 0,
    reached_at DATETIME NULL,
    reached_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_order_job_milestones_job (job_id, id),
    CONSTRAINT chk_order_job_milestones_reached CHECK (is_reached IN (0, 1)),
    CONSTRAINT fk_order_job_milestones_job
        FOREIGN KEY (job_id) REFERENCES dg_order_jobs (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_milestones_reached_by
        FOREIGN KEY (reached_by) REFERENCES dg_users (id) ON DELETE SET NULL,
    CONSTRAINT fk_order_job_milestones_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
