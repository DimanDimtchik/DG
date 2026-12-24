-- HP7: Kundenunterschrift am Auftrag und am Kriterium getrennt einstellbar.
-- Die Unterschrift liegt als Bild, mit Person soweit bekannt und Zeitpunkt.
-- Auftragsunterschrift und Kriteriumsunterschrift bleiben getrennt lesbar.
-- Fehlt die verlangte Unterschrift, sperrt der Wechsel, außer zum Abbruch.
-- Kein Backfill. Keine Buchung.
SET NAMES utf8mb4;

ALTER TABLE dg_order_jobs
    ADD COLUMN IF NOT EXISTS requires_customer_signature TINYINT(1) NOT NULL DEFAULT 0 AFTER fulfillment_status;

ALTER TABLE dg_order_job_acceptance_items
    ADD COLUMN IF NOT EXISTS requires_signature TINYINT(1) NOT NULL DEFAULT 0 AFTER requires_file;

-- item_id leer: Unterschrift am Auftrag. item_id gesetzt: Unterschrift am Kriterium.
-- Nur anhängen. Kein DELETE aus der UI.
CREATE TABLE IF NOT EXISTS dg_order_job_signatures (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id INT UNSIGNED NOT NULL,
    item_id INT UNSIGNED NULL,
    signer_name VARCHAR(120) NOT NULL DEFAULT '',
    original_name VARCHAR(255) NOT NULL,
    stored_path VARCHAR(500) NOT NULL,
    signed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_order_job_signatures_job (job_id, item_id, id),
    KEY idx_order_job_signatures_item (item_id, id),
    CONSTRAINT fk_order_job_signatures_job
        FOREIGN KEY (job_id) REFERENCES dg_order_jobs (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_signatures_item
        FOREIGN KEY (item_id) REFERENCES dg_order_job_acceptance_items (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_signatures_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
