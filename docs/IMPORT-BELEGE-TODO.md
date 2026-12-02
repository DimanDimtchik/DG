# Belege-Import — Stand

> **Plan (tokenarm):** [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md) — Mini-IDs **BI0–BI10** (**BI10a–c ✅** 2026-12-02). Welle-1-Rest: **BI7** (Install→Kern). Gates CSV/EXTF = **BI8/BI9** (nur nach Auftrag).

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
10. **BI6b:** Konto-/Steuer-Hinweis nur bei eindeutigem Vorschlag (`VoucherAccountTaxSuggestService`, API `account_tax_suggest`)
11. **BI10a–c:** Selftests/Guard grün · Dev-Smoke E2E Upload→Review→XML→Kontakt→Entwurf (`bin/voucher-import-bi10b-smoke.php`, Entwurf **56**) · Doc-Haken

OCR bleibt **clientseitig** (`assets/js/buchhaltung-import.mjs` / Tesseract) — beim Öffnen eines Entwurfs kann die angehängte Datei ausgewertet und das Formular **nach Bestätigung** vervollständigt werden. Keine Auto-Buchung.

## Status in Settings

`install_voucher_import_pending`: `status` = `processing` | `done` | `partial`, plus `voucher_ids`, `processed`, `file_count`.  
CRM-Import: eigener Pending-Key `crm_voucher_import_pending` (nicht mit Install vermischen).

## Offen / Gates

| Thema | ID |
|-------|-----|
| Install-Importer auf gemeinsamen Kern | **BI7** |
| Struktur-CSV Lexoffice/sevDesk | **BI8** (Gate) |
| DATEV EXTF Buchungsstapel | **BI9** (Gate) |

## Referenzen

- `src/Install/InstallVoucherImporter.php`
- `src/Accounting/VoucherRepository.php` (`createDraft`)
- `src/Accounting/VoucherFileStorage.php` (`attachFromPath`)
- `src/Accounting/VoucherDraftImportService.php` — gemeinsamer Kern (**BI2b**): Datei → Entwurf + Anhang; CRM-Staging/ZIP; Install-Anbindung = BI7a
- `src/Accounting/VoucherImportReviewService.php` — Review-Query + Lücken (**BI3a**)
- `src/Accounting/VoucherAccountTaxSuggestService.php` — Konto-/Steuer-Hinweis (**BI6b**)
- `views/partials/belege-import-review.php` — Review-Liste UI
- `bin/voucher-draft-import-bi2b-selftest.php`
- `bin/voucher-import-review-bi3a-selftest.php`
- `bin/voucher-account-tax-suggest-bi6b-selftest.php`
- `bin/voucher-import-bi10b-smoke.php`
- `assets/js/buchhaltung-import.mjs`
- Plan: [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md)
