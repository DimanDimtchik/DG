# Belege-Import — Stand

> **Weiter (tokenarm):** [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md) — Mini-IDs **BI0–BI10** (Welle 1: CRM-Upload, Review, Vorschläge, Kontakt-Match; DATEV/EXTF = Gate BI9).

## Implementiert

Beim Installationsimport (Schritt „Datenimport“) werden Belegdateien (PDF, JPG, PNG, …) als **Beleg-Entwürfe** angelegt:

1. `VoucherRepository::createDraft()` — ohne Kontakt/Betrag/Konto
2. `VoucherFileStorage::attachFromPath()` — Datei am Entwurf
3. Fortschritt über `InstallImportRunner` / `install-import.js`
4. Hinweis + Filter „Nur Entwürfe“ unter **Buchhaltung → Belege**
5. API `POST /api/voucher?action=file_upload` für Sofort-Upload im Belegformular
6. **BI2c:** CRM-Massenupload unter Buchhaltung → Belege (`beleg_files[]`, optional ZIP) → Entwürfe; API `POST /api/voucher?action=crm_draft_import`
7. **BI2d:** Dev-Smoke `ganz-om.de` 2026-12-02 — 2 PDF + 1 PNG → Entwürfe **47/48/49** mit Anhang `crm_import` (`bin/voucher-draft-import-bi2d-smoke.php`)
8. **BI3a:** Review-Liste „Importierte Entwürfe prüfen“ unter Buchhaltung → Belege — Lücken Kontakt/Betrag/Datum/Datei + Filter `import_gap`
9. **BI4a:** Fixtures `docs/testdata/import-fixtures/belege/` (XRechnung-XML, Text-PDF-Beschreibung, Scan-Notiz + Soll-Felder); Härte = BI4b
10. **BI7a:** Install-Importer nutzt `VoucherDraftImportService` (`SOURCE_INSTALL`); Pending-Key unverändert
11. **BI7b:** Hinweistexte Install + Belege auf „Importierte Entwürfe prüfen“ angeglichen

OCR bleibt **clientseitig** (`assets/js/buchhaltung-import.mjs` / Tesseract) — beim Öffnen eines Entwurfs kann die angehängte Datei ausgewertet und das Formular vervollständigt werden.

## Status in Settings

`install_voucher_import_pending`: `status` = `processing` | `done` | `partial`, plus `voucher_ids`, `processed`, `file_count`.

## Referenzen

- `src/Install/InstallVoucherImporter.php`
- `src/Accounting/VoucherRepository.php` (`createDraft`)
- `src/Accounting/VoucherFileStorage.php` (`attachFromPath`)
- `src/Accounting/VoucherDraftImportService.php` — gemeinsamer Kern (**BI2b**): Datei → Entwurf + Anhang; CRM-Staging/ZIP
- `src/Install/InstallVoucherImporter.php` — Install-Batch über Kern (**BI7a**); Pending `install_voucher_import_pending`
- `src/Accounting/VoucherImportReviewService.php` — Review-Query + Lücken (**BI3a**)
- `views/partials/belege-import-review.php` — Review-Liste UI
- `bin/voucher-draft-import-bi2b-selftest.php`
- `bin/voucher-install-import-bi7a-selftest.php`
- `bin/voucher-import-hints-bi7b-selftest.php`
- `bin/voucher-import-review-bi3a-selftest.php`
- `assets/js/buchhaltung-import.mjs`
- Plan: [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md)
