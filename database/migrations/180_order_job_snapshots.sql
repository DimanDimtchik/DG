-- Auftragsbearbeitung AB13b: Snapshot der Ergebniszahlen beim Abschluss.
-- Nur anhängen. Spätere Satz- oder Preisänderungen schreiben die Zeile nicht um.
-- Kein Backfill. Keine Buchung.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS dg_order_job_snapshots (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id INT UNSIGNED NOT NULL,
    revenue_net DECIMAL(12, 2) NOT NULL,
    material_amount DECIMAL(12, 2) NULL,
    hours DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    labor_amount DECIMAL(12, 2) NULL,
    machine_amount DECIMAL(12, 2) NULL,
    result_amount DECIMAL(12, 2) NULL,
    labor_rate DECIMAL(12, 4) NULL,
    lines_json LONGTEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_order_job_snapshots_job (job_id, id),
    CONSTRAINT fk_order_job_snapshots_job
        FOREIGN KEY (job_id) REFERENCES dg_order_jobs (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_snapshots_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
