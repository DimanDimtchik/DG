# Datenimport — Formate & Quellsysteme

## Prinzip für Kunden ohne technisches Vorwissen

1. **Datei hochladen, fertig** — kein „erst in CSV umwandeln“
2. **Quellsystem wählen** — kurze Anleitung, wo man im alten Programm auf Export klickt
3. **Spalten automatisch erkennen** — inkl. programmspezifischer Aliasse (DATEV, ShiftBase, …)
4. **Was nicht geht** — ehrlich sagen und Alternative anbieten (Support-Import)

## Unterstützte Dateiformate (Installation)

| Datentyp | Excel (.xlsx) | CSV | XML | JSON | PDF |
|----------|---------------|-----|-----|------|-----|
| Kontakte | ✓ | ✓ | ✓ | ✓ | — |
| Mitarbeiter | ✓ | ✓ | ✓ | ✓ | — |
| Termine | ✓ | ✓ | ✓ | ✓ | — |
| Artikel/Leistungen | ✓ | ✓ | ✓ | ✓ | ✓ (Tabellen) |
| Belege | — | — | ✓ (E-Rechnung) | — | ✓ (Scan/PDF → Entwurf) |

Alte Excel-Dateien (.xls): Hinweis im Assistenten, einmal als .xlsx speichern.

## Belege im laufenden CRM — welcher Weg wann

Drei getrennte Wege; nicht vermischen. Alle erzeugen höchstens **Entwürfe** bzw. manuelle Buchungsübernahme — kein Auto-Buchen.

| Weg | Eingabe | Ergebnis | Wann nutzen | Plan |
|-----|---------|----------|-------------|------|
| **Datei-Upload** (Scan/PDF/XML) | PDF, Bild, ZIP, E-Rechnung-XML | Leere/angereicherte Beleg-**Entwürfe** + Anhang; OCR/Vorschläge beim Öffnen | Papier-Scans, einzelne PDFs, XML-Rechnungen | [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md) **BI2–BI7** |
| **Tabellen-Massenimport** | CSV / Excel (Lexoffice/sevDesk-Stil, offene Posten) | **Staging** → Prüflisten (Lücken, Nummern, Kontakt, Skips) → erst dann Entwürfe | Massenliste aus Tabellenexport; gleiche Prüflogik wie Kontakt-Import | [`BELEG-MASSENIMPORT-REST-PLAN.md`](BELEG-MASSENIMPORT-REST-PLAN.md) **BM\*** |
| **DATEV EXTF** | Buchungsstapel | Preview → **manuelle** Buchungsübernahme (kein Beleg-Massen-Entwurf) | Steuerberater-Export / Journalstapel | [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md) **BI9** |

**Parser vs. UX:** Alias-/OPOS-Parser aus **BI8** (`VoucherOposCsvParser`) bleibt und wird von **BM\*** wiederverwendet. Die frühere Direkt-Commit-/Preview-UX von BI8 wird durch Staging+Prüflisten (**BM\***) abgelöst — kein zweites paralleles Tabellen-Panel dauerhaft.

Skizze/Auftrag: [`BUCHHALTUNG-BELEG-IMPORT-PLAN.md`](BUCHHALTUNG-BELEG-IMPORT-PLAN.md).

## Quellsystem-Presets (`InstallImportSourcePresets`)

- Excel / LibreOffice
- Outlook, Google Kontakte
- DATEV, Lexware, sevDesk/Lexoffice
- ShiftBase
- Anderes / unsicher

Presets erweitern die Spalten-Erkennung (z. B. Outlook `Given Name` → Vorname).

## Bewusst nicht im Installationsassistenten

| Quelle | Warum | Alternative |
|--------|-------|-------------|
| Direkte Datenbank-Verbindung | Zu fehleranfällig, Sicherheit, Kunde versteht es nicht | Datei-Export oder Support |
| DATEV EXTF Buchungsstapel | Eigenes Format, Buchhaltungslogik; GoBD-Risiko bei stillem Journal-Import | Eigener CRM-Weg **BI9** — [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md); nicht Assistent, nicht BM* |
| Lexoffice/sevDesk-Struktur-CSV (Belege) | Prüflisten/Staging gehören ins laufende CRM, nicht in die Installation | Tabellen-Massenimport **BM\*** — [`BELEG-MASSENIMPORT-REST-PLAN.md`](BELEG-MASSENIMPORT-REST-PLAN.md) |
| ShiftBase API | OAuth, laufende Sync-Jobs | Export-Datei jetzt, API später |
| Lexware proprietäre DB | Kein Zugang beim Kunden | Excel-Export aus Lexware |

## Install-Interview / Migration (Lex · Sage · Buhl · GEX)

Tokenarm: [`INSTALL-IMPORT-MIGRATION-REST-PLAN.md`](INSTALL-IMPORT-MIGRATION-REST-PLAN.md) (**IM0–IM12**).

| Phase | Soll |
|-------|------|
| **Installation** | Interview: Quellsystem + Dateien (Kontakte, Artikel, Belege/OPOS, Mitarbeiter, Termine, Bank, **Website**) → alles **Staging/Vorschlag** |
| **Nach Login** | Freigabe: **Speichern** / **Übernehmen** (einzeln oder Massen); Rest mit Vorschlägen offen |
| **Belege** | Daten aus Altsystem behalten; **kein** Auto-Buchen in DG |
| **Hosting** | GEX Shared Core = Soll (vorbereitete DB, SMTP neutral); All-Inkl-KAS = Legacy |
| **Website** | Import noch **nicht** umgesetzt — Spec/Code ab IM8–IM10 |

Fach-Checkliste Lexoffice: [`LEXOFFICE-DG-MIGRATION.md`](LEXOFFICE-DG-MIGRATION.md).

## Roadmap

1. **Jetzt:** Datei-Upload + Presets + Auto-Spalten (Installation)
2. **Welle 1 erledigt:** Belege Datei→Entwurf im CRM, Review, OCR/E-Rechnung-Vorschläge, Kontakt-Match → [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md) (**BI2–BI7**/BI10)
3. **BI8 Parser ✅:** Lexoffice/sevDesk-CSV nur **offene** Posten — Parser/Fixture/Smoke; **UX = BM\*** (Staging+Prüflisten; altes Direkt-Commit-Panel abgelöst)
4. **BI9 ✅:** DATEV EXTF Buchungsstapel (eigener Weg); nicht im Install-Assistenten, nicht BM*
5. **BM\* Tabellen-Massenimport:** Staging/Prüflisten/Persist/Attention/Fixtures/Anhänge **BM0–BM14 ✅** → [`BELEG-MASSENIMPORT-REST-PLAN.md`](BELEG-MASSENIMPORT-REST-PLAN.md) · Offline-Suite grün · Dev-Smoke Mensch Checkliste im Plan
6. **Install-Migration IM\*:** GEX-Interview · Staging-Freigabe · Sage/Buhl · OPOS im Install · Website-Import → [`INSTALL-IMPORT-MIGRATION-REST-PLAN.md`](INSTALL-IMPORT-MIGRATION-REST-PLAN.md)
7. **Später:** API-Anbindungen (ShiftBase, sevDesk), optional „Wir importieren für Sie“ im Support
