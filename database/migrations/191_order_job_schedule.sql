-- Zeitplan GT2: Beginn am Bearbeitungskopf, Schritte und Abhängigkeiten.
-- Kein Backfill. Leerer Beginn bleibt leer. Keine Seite, kein Balken.
-- Abhängigkeit nur im selben Vorgang. Kreis und Datumslogik folgen in späteren Mini-IDs.
SET NAMES utf8mb4;

ALTER TABLE dg_order_jobs
    ADD COLUMN IF NOT EXISTS start_date DATE NULL DEFAULT NULL AFTER due_date;

ALTER TABLE dg_order_jobs
    ADD INDEX IF NOT EXISTS idx_order_jobs_start (start_date);

CREATE TABLE IF NOT EXISTS dg_order_job_steps (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id INT UNSIGNED NOT NULL,
    title VARCHAR(191) NOT NULL DEFAULT '',
    start_date DATE NULL,
    end_date DATE NULL,
    sort_order INT NOT NULL DEFAULT 0,
    done_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_order_job_steps_id_job (id, job_id),
    KEY idx_order_job_steps_job (job_id, sort_order),
    CONSTRAINT chk_order_job_steps_dates CHECK (
        start_date IS NULL OR end_date IS NULL OR end_date >= start_date
    ),
    CONSTRAINT fk_order_job_steps_job
        FOREIGN KEY (job_id) REFERENCES dg_order_jobs (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_steps_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kante Ende vor Anfang. Beide Schritte gehören zu job_id. Selbstbezug ist verboten.
-- Löschen eines Schritts bleibt gesperrt, solange eine Kante darauf zeigt.
CREATE TABLE IF NOT EXISTS dg_order_job_step_links (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id INT UNSIGNED NOT NULL,
    predecessor_step_id INT UNSIGNED NOT NULL,
    successor_step_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_order_job_step_links_pair (predecessor_step_id, successor_step_id),
    KEY idx_order_job_step_links_job (job_id),
    KEY idx_order_job_step_links_successor (successor_step_id),
    CONSTRAINT chk_order_job_step_links_distinct CHECK (predecessor_step_id <> successor_step_id),
    CONSTRAINT fk_order_job_step_links_job
        FOREIGN KEY (job_id) REFERENCES dg_order_jobs (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_step_links_predecessor
        FOREIGN KEY (predecessor_step_id, job_id) REFERENCES dg_order_job_steps (id, job_id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_step_links_successor
        FOREIGN KEY (successor_step_id, job_id) REFERENCES dg_order_job_steps (id, job_id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_step_links_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
