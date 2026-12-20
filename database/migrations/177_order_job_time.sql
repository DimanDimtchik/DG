-- Auftragsbearbeitung AB11b: Stunden am Bearbeitungskopf.
-- Eigene Zeile. Kein Bezug schreibt die Stempeluhr um. Keine Bewertung in der Zeile.
-- Kein Backfill.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS dg_order_job_time (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id INT UNSIGNED NOT NULL,
    contact_id INT UNSIGNED NOT NULL,
    work_date DATE NOT NULL,
    minutes INT UNSIGNED NOT NULL,
    note VARCHAR(500) NOT NULL DEFAULT '',
    time_clock_event_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_order_job_time_job (job_id, work_date),
    KEY idx_order_job_time_contact (contact_id),
    KEY idx_order_job_time_clock (time_clock_event_id),
    CONSTRAINT fk_order_job_time_job
        FOREIGN KEY (job_id) REFERENCES dg_order_jobs (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_time_contact
        FOREIGN KEY (contact_id) REFERENCES dg_contacts (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_time_clock
        FOREIGN KEY (time_clock_event_id) REFERENCES dg_time_clock_events (id) ON DELETE SET NULL,
    CONSTRAINT fk_order_job_time_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
