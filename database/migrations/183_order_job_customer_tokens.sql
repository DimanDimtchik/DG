-- Auftragsbearbeitung AB19a: Token für den Kundenstand.
-- Gespeichert wird nur der Hash. Klartext erscheint einmal und steht nicht in der Tabelle.
-- Ablauf und Widerruf beenden den Zugang. Kein Backfill. Keine öffentliche Seite.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS dg_order_job_customer_tokens (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    revoked_at DATETIME NULL,
    revoked_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_order_job_customer_token_hash (token_hash),
    KEY idx_order_job_customer_tokens_job (job_id, id),
    CONSTRAINT chk_order_job_customer_tokens_hash CHECK (CHAR_LENGTH(token_hash) = 64),
    CONSTRAINT fk_order_job_customer_tokens_job
        FOREIGN KEY (job_id) REFERENCES dg_order_jobs (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_customer_tokens_revoked_by
        FOREIGN KEY (revoked_by) REFERENCES dg_users (id) ON DELETE SET NULL,
    CONSTRAINT fk_order_job_customer_tokens_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
