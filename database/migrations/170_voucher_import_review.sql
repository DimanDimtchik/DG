-- BI3b: Import-Review-Status (geprüft / ausgeblendet) — ohne Buchung
SET NAMES utf8mb4;

ALTER TABLE dg_vouchers
    ADD COLUMN import_reviewed_at DATETIME NULL DEFAULT NULL,
    ADD COLUMN import_reviewed_by INT UNSIGNED NULL DEFAULT NULL,
    ADD COLUMN import_hidden_at DATETIME NULL DEFAULT NULL,
    ADD COLUMN import_hidden_by INT UNSIGNED NULL DEFAULT NULL,
    ADD KEY idx_vouchers_import_review (is_draft, import_reviewed_at, import_hidden_at);
