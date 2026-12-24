-- HP4: Einsendung merkt den angelegten Kunden.
-- Dateien der Einsendung werden als Kopie an den Kunden gelegt.
-- Das Original bleibt an der Einsendung. Dieselbe Einsendung legt keine zweite Kopie an.
-- Kein Backfill. Die Mail-Kopie bleibt über mail_log_id getrennt.
SET NAMES utf8mb4;

ALTER TABLE dg_website_form_submissions
    ADD COLUMN IF NOT EXISTS contact_id INT UNSIGNED NULL DEFAULT NULL AFTER form_id,
    ADD INDEX IF NOT EXISTS idx_form_sub_contact (contact_id);

ALTER TABLE dg_contact_mail_files
    ADD COLUMN IF NOT EXISTS submission_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER mail_log_id;

ALTER TABLE dg_contact_mail_files
    DROP INDEX IF EXISTS uq_contact_mail_files_part;

ALTER TABLE dg_contact_mail_files
    ADD UNIQUE INDEX IF NOT EXISTS uq_contact_mail_files_part (contact_id, mail_log_id, submission_id, part_index),
    ADD INDEX IF NOT EXISTS idx_contact_mail_files_submission (submission_id);
