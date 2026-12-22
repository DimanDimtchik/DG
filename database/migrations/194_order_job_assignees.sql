-- Mitarbeiter-App MAA1a: Zuweisung eines Mitarbeiter-Kontakts am Bearbeitungskopf.
-- owner_user_id bleibt der Verantwortliche im Büro. Mehrere Kontakte je Kopf sind erlaubt.
-- Eine offene Zuweisung je Kopf und Kontakt. Erneutes Zuweisen nach dem Lösen ist eine neue Zeile.
-- Die alte Zeile bleibt. Löschen des Kopfes ist gesperrt, solange eine Zuweisung existiert.
-- Kein Backfill. Keine UI. Keine API.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS dg_order_job_assignees (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id INT UNSIGNED NOT NULL,
    contact_id INT UNSIGNED NOT NULL,
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    released_at DATETIME NULL,
    created_by INT UNSIGNED NULL,
    open_assignment TINYINT UNSIGNED
        GENERATED ALWAYS AS (CASE WHEN released_at IS NULL THEN 1 ELSE NULL END) STORED,
    PRIMARY KEY (id),
    UNIQUE KEY uq_order_job_assignees_open (job_id, contact_id, open_assignment),
    KEY idx_order_job_assignees_job (job_id, released_at),
    KEY idx_order_job_assignees_contact (contact_id, released_at),
    CONSTRAINT fk_order_job_assignees_job
        FOREIGN KEY (job_id) REFERENCES dg_order_jobs (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_assignees_contact
        FOREIGN KEY (contact_id) REFERENCES dg_contacts (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_assignees_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
