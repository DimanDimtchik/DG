-- Auftragsbearbeitung AB2: Bearbeitungskopf und unveränderliche Ereignisse.
-- Kein Backfill. Keine UI. Spätere Bausteine (Stunden, Material, Snapshot) folgen in eigenen Migrationen.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS dg_order_jobs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    root_voucher_id INT UNSIGNED NOT NULL,
    contact_id INT UNSIGNED NULL,
    fulfillment_status VARCHAR(24) NOT NULL DEFAULT 'new',
    owner_user_id INT UNSIGNED NULL,
    due_date DATE NULL,
    title VARCHAR(255) NOT NULL DEFAULT '',
    closed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_order_jobs_root_voucher (root_voucher_id),
    KEY idx_order_jobs_status (fulfillment_status),
    KEY idx_order_jobs_contact (contact_id),
    KEY idx_order_jobs_owner (owner_user_id),
    KEY idx_order_jobs_due (due_date),
    CONSTRAINT fk_order_jobs_root_voucher
        FOREIGN KEY (root_voucher_id) REFERENCES dg_vouchers (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_jobs_contact
        FOREIGN KEY (contact_id) REFERENCES dg_contacts (id) ON DELETE SET NULL,
    CONSTRAINT fk_order_jobs_owner
        FOREIGN KEY (owner_user_id) REFERENCES dg_users (id) ON DELETE SET NULL,
    CONSTRAINT fk_order_jobs_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Standwechsel, Zuweisung, Frist, Bezeichnung, Notiz. Später auch schedule und step.
-- Kein updated_at: die Historie bleibt unveränderlich. Kein DELETE aus der UI.
CREATE TABLE IF NOT EXISTS dg_order_job_events (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id INT UNSIGNED NOT NULL,
    kind VARCHAR(24) NOT NULL,
    from_value VARCHAR(500) NOT NULL DEFAULT '',
    to_value VARCHAR(500) NOT NULL DEFAULT '',
    note VARCHAR(1000) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_order_job_events_job (job_id, created_at),
    KEY idx_order_job_events_kind (kind),
    CONSTRAINT fk_order_job_events_job
        FOREIGN KEY (job_id) REFERENCES dg_order_jobs (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_events_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
