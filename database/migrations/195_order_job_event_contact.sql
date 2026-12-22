-- Mitarbeiter-App MAA3a: Person einer Bemerkung ist der Mitarbeiter-Kontakt.
-- created_by bleibt der CRM-Benutzer. Der Kontakt steht in created_by_contact_id.
-- Kein updated_at. Kein Backfill. Kein Löschen.
SET NAMES utf8mb4;

ALTER TABLE dg_order_job_events
    ADD COLUMN IF NOT EXISTS created_by_contact_id INT UNSIGNED NULL AFTER created_by;
