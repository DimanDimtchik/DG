-- Auftragsbearbeitung AB16b: Durchgang, Abnahmekriterium und Foto.
-- Ein neuer Eintritt in denselben Stand ist ein neuer Durchgang. Der alte Durchgang bleibt.
-- Pflichtzeilen sind die Abschrift der Vorlage zum Eintritt. Fotos nur anhängen.
-- Kein Backfill. Keine UI. Kein Upload. Keine Buchung.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS dg_order_job_passages (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id INT UNSIGNED NOT NULL,
    fulfillment_status VARCHAR(40) NOT NULL,
    started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ended_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_order_job_passages_job (job_id, started_at),
    KEY idx_order_job_passages_open (job_id, ended_at),
    CONSTRAINT fk_order_job_passages_job
        FOREIGN KEY (job_id) REFERENCES dg_order_jobs (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_passages_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Abschrift der Pflichtvorlage oder Zusatz am Durchgang.
-- Person und Zeitpunkt der Erfüllung bleiben leer, solange das Kriterium offen ist.
CREATE TABLE IF NOT EXISTS dg_order_job_acceptance_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    passage_id INT UNSIGNED NOT NULL,
    label VARCHAR(120) NOT NULL,
    is_required TINYINT(1) NOT NULL DEFAULT 0,
    origin VARCHAR(16) NOT NULL,
    is_fulfilled TINYINT(1) NOT NULL DEFAULT 0,
    fulfilled_by INT UNSIGNED NULL,
    fulfilled_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_order_job_acceptance_items_passage (passage_id, id),
    CONSTRAINT chk_order_job_acceptance_items_origin CHECK (origin IN ('template', 'manual')),
    CONSTRAINT chk_order_job_acceptance_items_required CHECK (is_required IN (0, 1)),
    CONSTRAINT chk_order_job_acceptance_items_fulfilled CHECK (is_fulfilled IN (0, 1)),
    CONSTRAINT fk_order_job_acceptance_items_passage
        FOREIGN KEY (passage_id) REFERENCES dg_order_job_passages (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_acceptance_items_fulfilled_by
        FOREIGN KEY (fulfilled_by) REFERENCES dg_users (id) ON DELETE SET NULL,
    CONSTRAINT fk_order_job_acceptance_items_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fotonachweis am Kriterium. Nur anhängen. Kein DELETE aus der UI.
-- Ablage am Kopf, nicht in dg_voucher_files.
CREATE TABLE IF NOT EXISTS dg_order_job_acceptance_photos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id INT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_path VARCHAR(500) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_order_job_acceptance_photos_item (item_id, id),
    CONSTRAINT fk_order_job_acceptance_photos_item
        FOREIGN KEY (item_id) REFERENCES dg_order_job_acceptance_items (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_acceptance_photos_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
