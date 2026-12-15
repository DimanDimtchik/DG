# Belege-Import — Stand

> **Datei→Entwurf (Welle 1):** [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md) — **BI0–BI7/BI10 ✅** · Gates **BI8a–e ✅** (Parser) · **BI9a–e ✅** (EXTF).  
> **Tabellen-CSV/Excel (Soll-UX):** Staging → Prüflisten → Entwürfe = **BM\*** → [`BELEG-MASSENIMPORT-REST-PLAN.md`](BELEG-MASSENIMPORT-REST-PLAN.md) (**BM0–BM14 ✅**; Dev-Smoke Mensch offen).  
> Abgrenzung der Wege: [`IMPORT-FORMATE.md`](IMPORT-FORMATE.md).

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
9. **BI3b:** Aktionen Geprüft / Ausblenden / Wieder anzeigen (Migration 170, ohne Buchung) + Filter `import_review`
10. **BI3c:** Dev-Smoke `ganz-om.de` 2026-12-02 — Lücken → Ausfüllen verschwindet; Geprüft/Ausblenden (`bin/voucher-import-review-bi3c-smoke.php`, IDs 57–59)
11. **BI4a:** Fixtures `docs/testdata/import-fixtures/belege/` (XRechnung-XML, Text-PDF-Beschreibung, Scan-Notiz + Soll-Felder); Härte = BI4b
12. **BI4b:** Vorschlags-Härte Rechnungsnr./Datum/Netto/MwSt/Brutto/Steuersatz in `receipt-parse-core.mjs` + `buchhaltung-import.mjs`; Selftest `bin/voucher-import-suggest-bi4b-selftest.mjs`
13. **BI4c:** Fixture-Abnahme 2026-12-02 — siehe Abschnitt unten; Runner `node bin/voucher-import-suggest-bi4c-selftest.mjs`
14. **BI5b:** Kontakt-Match-Vorschlag API/UI (`VoucherContactMatchService`, `contact_match`) — kein Auto-Create
15. **BI5c:** Dev-Smoke Kontakt-Match ohne Auto-Create (`bin/voucher-contact-match-bi5c-smoke.php`)
16. **BI6b:** Konto-/Steuer-Hinweis nur bei eindeutigem Vorschlag (`VoucherAccountTaxSuggestService`, API `account_tax_suggest`)
17. **BI7a:** Install-Importer nutzt `VoucherDraftImportService` (`SOURCE_INSTALL`); Pending-Key unverändert
18. **BI7b:** Hinweistexte Install + Belege auf „Importierte Entwürfe prüfen“ angeglichen
19. **BI10a–c:** Selftests/Guard grün · Dev-Smoke E2E Upload→Review→XML→Kontakt→Entwurf (`bin/voucher-import-bi10b-smoke.php`, Entwurf **56**) · Doc-Haken

OCR bleibt **clientseitig** (`assets/js/buchhaltung-import.mjs` / Tesseract) — beim Öffnen eines Entwurfs kann die angehängte Datei ausgewertet und das Formular **nach Bestätigung** vervollständigt werden. Keine Auto-Buchung.

## BI4c — Fixture-Check (2026-12-02)

**Methode:** Node-Selftest gegen `docs/testdata/import-fixtures/belege/` (kein Server-OCR, kein Live-Browser).  
**Befehl:** `node bin/voucher-import-suggest-bi4c-selftest.mjs` → ruft BI4b-Runner auf.  
**Ergebnis:** **PASS**

| Fixture | Quelle | Rechnungsnr. | Datum | Netto | MwSt | Brutto | Satz % | USt-Id |
|---------|--------|--------------|-------|-------|------|--------|--------|--------|
| `xrechnung-demo.xml` | `parseEInvoiceXml` + Enrich | RE-2026-1001 | 2026-03-15 | 100.00 | 19.00 | 119.00 | 19 | DE998877665 |
| `text-pdf-beschreibung.txt` | Textlayer-Pfad | TR-77821 | 2026-04-08 | 90.00 | 17.10 | 107.10 | 19 | DE112233445 |
| `scan-notiz.md` (OCR-Rohblock) | OCR-Pfad | RH-4409 | 2026-05-22 | 185.00 | 35.15 | 220.15 | 19 | DE556677889 |

**Hinweise:** Lieferant-OCR `Derno`→`Demo` bewusst nicht auto-korrigiert (manuell). UI-Übernahme der Vorschläge bleibt Bestätigung (`Übernehmen`) — nicht Teil dieses Selftests.


## Status in Settings

`install_voucher_import_pending`: `status` = `processing` | `done` | `partial`, plus `voucher_ids`, `processed`, `file_count`.  
CRM-Import: eigener Pending-Key `crm_voucher_import_pending` (nicht mit Install vermischen).

## Wege & Gates

| Thema | Stand |
|-------|--------|
| Datei-Upload Scan/PDF/XML | **BI2–BI7 / BI10 ✅** — Entwürfe + Review; kein Auto-Buchen |
| Struktur-CSV Lexoffice/sevDesk | **BI8 = Parser/Aliasse ✅** (`VoucherOposCsvParser` + Enrichment/`VoucherOposCsvImportService` + Fixtures/Smoke). **UX = BM\*** (Staging+Prüflisten) — kein paralleles Direkt-Commit-Panel |
| Tabellen-Massenimport CSV/xlsx | **BM0–BM14 ✅** — [`BELEG-MASSENIMPORT-REST-PLAN.md`](BELEG-MASSENIMPORT-REST-PLAN.md); Offline-Suite grün; Dev-Smoke Mensch Checkliste im Plan |
| DATEV EXTF Buchungsstapel | **BI9a–e ✅** — Spec/Parser/Preview/Übernahme/Fixture+Smoke (`datev_extf` → Manuelle Buchungen; nicht Install-Assistent, nicht BM*) |

## Referenzen

- `src/Install/InstallVoucherImporter.php` — Install-Batch über Kern (**BI7a**); Pending `install_voucher_import_pending`
- `src/Accounting/VoucherRepository.php` (`createDraft`)
- `src/Accounting/VoucherFileStorage.php` (`attachFromPath`)
- `src/Accounting/VoucherDraftImportService.php` — gemeinsamer Kern (**BI2b**): Datei → Entwurf + Anhang; CRM-Staging/ZIP
- `src/Accounting/VoucherImportReviewService.php` — Review-Query + Lücken (**BI3a**) + geprüft/ausblenden (**BI3b**)
- `src/Accounting/VoucherContactMatchService.php` — Kontakt-Match (**BI5b**)
- `src/Accounting/VoucherAccountTaxSuggestService.php` — Konto-/Steuer-Hinweis (**BI6b**)
- `views/partials/belege-import-review.php` — Review-Liste UI + Aktionen
- `database/migrations/170_voucher_import_review.sql` — Review-Spalten
- `bin/voucher-draft-import-bi2b-selftest.php`
- `bin/voucher-install-import-bi7a-selftest.php`
- `bin/voucher-import-hints-bi7b-selftest.php`
- `bin/voucher-import-review-bi3a-selftest.php`
- `bin/voucher-import-review-bi3b-selftest.php`
- `bin/voucher-import-review-bi3c-smoke.php`
- `bin/voucher-import-suggest-bi4b-selftest.mjs` / `bin/voucher-import-suggest-bi4c-selftest.mjs`
- `bin/voucher-contact-match-bi5b-selftest.php`
- `bin/voucher-account-tax-suggest-bi6b-selftest.php`
- `bin/voucher-import-bi10b-smoke.php`
- `src/Accounting/VoucherOposCsvParser.php` — OPOS-CSV Parser (**BI8b**, wiederverwendet von BM*)
- `src/Accounting/VoucherOposCsvImportService.php` — Parser-Enrichment (**BI8**); UI-Direkt-Commit abgelöst durch BM*
- `views/partials/belege-opos-csv-import.php` — Alias → `belege-table-import` (E12)
- `src/Accounting/VoucherTableImportStagingStore.php` — Staging JSON (**BM2**)
- `src/Accounting/VoucherTableImportService.php` — CSV/xlsx → Staging → Prüflisten → `tryPersistIfReady` (**BM3–BM12**)
- `views/partials/belege-table-import.php` (+ gaps/conflicts/contacts/skipped) — Tabellen-UX (**BM4–BM8**)
- `bin/beleg-massenimport-bm*-selftest.php` — Offline-Selftests BM2–BM12
- `bin/voucher-opos-csv-bi8b-selftest.php` … `bi8e-smoke.php` — Parser/Enrichment-Nachweis (**BI8**)
- `docs/testdata/import-fixtures/belege/opos-*.csv` — OPOS-Fixtures (**BI8d**)
- `docs/testdata/import-fixtures/belege/massenimport-mix.csv` — BM*-Mix (**BM11**)
- `src/Accounting/DatevExtfBookingParser.php` — EXTF Buchungsstapel Parser (**BI9b**, kein Write)
- `src/Accounting/DatevExtfBookingImportService.php` — Preview (**BI9c**) + Commit in manuelle Stapel (**BI9d**)
- `views/partials/datev-extf-booking-import.php` — EXTF-Upload/Vorschau/Übernahme UI (**BI9c/d**)
- `bin/datev-extf-booking-bi9b-selftest.php`
- `bin/datev-extf-booking-bi9c-selftest.php`
- `bin/datev-extf-booking-bi9d-selftest.php`
- `bin/datev-extf-booking-bi9e-selftest.php`
- `bin/datev-extf-booking-bi9e-smoke.php`
- `docs/testdata/import-fixtures/belege/datev-extf-buchungsstapel-*.csv` — EXTF-Fixtures (**BI9e**)
- `assets/js/buchhaltung-import.mjs`
- Pläne: [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md) · [`BELEG-MASSENIMPORT-REST-PLAN.md`](BELEG-MASSENIMPORT-REST-PLAN.md) · Skizze [`BUCHHALTUNG-BELEG-IMPORT-PLAN.md`](BUCHHALTUNG-BELEG-IMPORT-PLAN.md)
