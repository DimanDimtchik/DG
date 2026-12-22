-- ML7: Dokumentsprache an Kontakt und Beleg.
-- Leer am Kontakt = Instanzstandard. Beleg speichert die gewählte Sprache.
-- Nach der Ausgabe bleibt die Sprache gesperrt.
SET NAMES utf8mb4;

ALTER TABLE dg_contacts
    ADD COLUMN IF NOT EXISTS document_locale VARCHAR(8) NULL DEFAULT NULL AFTER contact_note;

ALTER TABLE dg_vouchers
    ADD COLUMN IF NOT EXISTS document_locale VARCHAR(8) NOT NULL DEFAULT 'de' AFTER document_status,
    ADD COLUMN IF NOT EXISTS document_locale_locked TINYINT(1) NOT NULL DEFAULT 0 AFTER document_locale;

UPDATE dg_vouchers
SET document_locale = 'de'
WHERE document_locale IS NULL OR document_locale = '';

UPDATE dg_vouchers
SET document_locale_locked = 1
WHERE document_locale_locked = 0
  AND (
    voided_at IS NOT NULL
    OR document_status IN ('sent', 'billed', 'accepted', 'cancelled', 'expired')
  );
