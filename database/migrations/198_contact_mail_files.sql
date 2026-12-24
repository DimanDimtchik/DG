-- HP3: Kopie eines Mail-Anhangs am Kunden.
-- Das Original bleibt an der Mail. Dieselbe Mail und derselbe Anhang
-- legen keine zweite Kopie an. Kein Backfill. Keine neue Taste.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS dg_contact_mail_files (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    contact_id INT UNSIGNED NOT NULL,
    mail_log_id INT UNSIGNED NOT NULL,
    part_index INT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_name VARCHAR(80) NOT NULL,
    mime VARCHAR(120) NOT NULL DEFAULT '',
    size_bytes INT UNSIGNED NOT NULL DEFAULT 0,
    sha256 CHAR(64) NOT NULL DEFAULT '',
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_contact_mail_files_part (contact_id, mail_log_id, part_index),
    KEY idx_contact_mail_files_contact (contact_id, created_at),
    KEY idx_contact_mail_files_mail (mail_log_id),
    CONSTRAINT fk_contact_mail_files_contact
        FOREIGN KEY (contact_id) REFERENCES dg_contacts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
