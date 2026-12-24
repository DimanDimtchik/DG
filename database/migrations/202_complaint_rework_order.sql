-- HP8: Kostenlose Nachbesserung aus der Reklamation.
-- Eigener Auftrag am selben Kunden, Bezug auf den Ursprungsauftrag, Betrag 0.
-- Die Reklamation bleibt die Beschwerdeakte. Keine zweite Kundenrechnung.
-- Kein Backfill. Keine Buchung.
SET NAMES utf8mb4;

ALTER TABLE dg_complaints
    ADD COLUMN IF NOT EXISTS rework_job_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER source_voucher_id,
    ADD COLUMN IF NOT EXISTS rework_voucher_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER rework_job_id,
    ADD COLUMN IF NOT EXISTS origin_job_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER rework_voucher_id;

ALTER TABLE dg_order_jobs
    ADD COLUMN IF NOT EXISTS complaint_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER contact_id,
    ADD COLUMN IF NOT EXISTS origin_job_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER complaint_id;
