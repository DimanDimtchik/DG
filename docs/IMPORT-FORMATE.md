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
- Sage (50 / Office Line / 100), Buhl (WISO MeinBüro / Unternehmer)
- ShiftBase
- Anderes / unsicher

Presets erweitern die Spalten-Erkennung (z. B. Outlook `Given Name` → Vorname).  
Demo-Fixtures (je 1 Zeile): `docs/testdata/import-fixtures/kontakte/kontakte-sage.csv`, `kontakte-buhl.csv`.  
Selftest: `php bin/install-im5-source-presets-selftest.php`.

## Bewusst nicht im Installationsassistenten

| Quelle | Warum | Alternative |
|--------|-------|-------------|
| Direkte Datenbank-Verbindung | Zu fehleranfällig, Sicherheit, Kunde versteht es nicht | Datei-Export oder Support |
| DATEV EXTF Buchungsstapel | Eigenes Format, Buchhaltungslogik; GoBD-Risiko bei stillem Journal-Import | Eigener CRM-Weg **BI9** — [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md); nicht Assistent, nicht BM* |
| Lexoffice/sevDesk-Struktur-CSV (Belege) | Im Install nur **Staging** (gleiche Prüflogik wie BM*, seit IM6); Freigabe erst nach Login — nie stilles Buchen; PDF/XML parallel als Entwürfe | Install-Interview + Tabellen-Massenimport **BM\*** — [`BELEG-MASSENIMPORT-REST-PLAN.md`](BELEG-MASSENIMPORT-REST-PLAN.md) · [`INSTALL-IMPORT-MIGRATION-REST-PLAN.md`](INSTALL-IMPORT-MIGRATION-REST-PLAN.md) |
| ShiftBase API | OAuth, laufende Sync-Jobs | Export-Datei jetzt, API später |
| Lexware proprietäre DB | Kein Zugang beim Kunden | Excel-Export aus Lexware |

## Install-Interview vs. Freigabe nach Login

Tokenarm: [`INSTALL-IMPORT-MIGRATION-REST-PLAN.md`](INSTALL-IMPORT-MIGRATION-REST-PLAN.md) (**IM0–IM12 ✅**).  
Fach-Checkliste Lexoffice/Wechsler: [`LEXOFFICE-DG-MIGRATION.md`](LEXOFFICE-DG-MIGRATION.md).

### Abgrenzung

| Ort | Was passiert | Was **nicht** passiert |
|-----|--------------|------------------------|
| **`/install.php` (Interview)** | Quellsystem wählen, Dateien hochladen, Module anhaken → Daten landen als **Vorschlag / Staging** | Kein stilles Speichern in Stammdaten, kein Journal, kein Live-Publish der Website |
| **Laufendes CRM (nach Login)** | Admin prüft Listen → **Speichern** (Stammdaten) bzw. **Übernehmen** (Belege/OPOS/Website-Seiten), einzeln oder Massen | Rest bleibt sichtbar mit Vorschlägen; nichts „verschwindet“ ohne Aktion |

**Freigabe-Hub (nach Login):** Dashboard-Hinweis + Menüpunkt „Import-Freigabe“ und gelbes Attention-Quadrat, solange Staging offen ist — Links zu Kontakten / Belegen / Website-Import-Freigabe (`/app?page=website-import-freigabe`).

**Endnutzer-Klartext (Soll):**  
„Wir übernehmen Ihre Dateien als Vorschläge. Gespeichert oder übernommen wird erst, wenn Sie auf Speichern bzw. Übernehmen klicken.“

### Module (Interview-Reihenfolge)

| Prio | Modul | Im Install | Freigabe im CRM |
|------|-------|------------|-----------------|
| 1 | Kontakte | Upload + Preset | **Speichern** (Staging-Listen) |
| 2 | Artikel & Leistungen | Upload | **Speichern** |
| 3 | Belege / OPOS (Tabelle; optional PDF parallel) | Staging (gleiche Prüflogik wie BM*) | **Übernehmen** → höchstens Entwürfe |
| 4 | Mitarbeiter | Upload | **Speichern** |
| 5 | Bank (Stammdaten / später CAMT) | optional | Bankabgleich |
| 6 | Termine / Stunden | optional | **Speichern** |
| 7 | Website | ZIP und/oder Start-URL → Staging (IM9 ✅) · Freigabe-UI (IM10 ✅) | **Übernehmen** → Entwurfsseiten (`draft`); Wartung bleibt an |
| — | DATEV-Journal (EXTF) | **nicht** im Assistenten | eigener CRM-Weg BI9, manuell |

### GoBD — Belege aus dem Altsystem

Importierte Belege behalten die **Quelldaten** (Nummer, Beträge, Status-Hinweis „aus Altsystem“), auch wenn sie im Altsystem schon festgeschrieben waren. In DG werden sie **nicht** still gebucht: höchstens Staging → Entwurf/Vorschlag; Wirksamkeit erst nach bewusstem **Übernehmen**. DATEV-Volljournal bleibt außerhalb des Installers (BI9).

### Hosting & Website (Kurz)

| Thema | Soll |
|-------|------|
| **Hosting** | GEX Shared Core = Soll (vorbereitete DB, SMTP hosting-neutral); All-Inkl-KAS = Legacy |
| **Website** | Staging ✅ (ZIP/URL → Instanz-`storage/`, Selftest `bin/install-im9-website-import-staging-selftest.php`) · Freigabe-UI ✅ (`/app?page=website-import-freigabe`, Selftest `bin/install-im10-website-import-freigabe-selftest.php`); kein stilles Publish, Wartung bleibt an — Details [`INSTALL-IMPORT-MIGRATION-REST-PLAN.md`](INSTALL-IMPORT-MIGRATION-REST-PLAN.md) § Website-Import |

## Roadmap

1. **Jetzt:** Datei-Upload + Presets + Auto-Spalten (Installation)
2. **Welle 1 erledigt:** Belege Datei→Entwurf im CRM, Review, OCR/E-Rechnung-Vorschläge, Kontakt-Match → [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md) (**BI2–BI7**/BI10)
3. **BI8 Parser ✅:** Lexoffice/sevDesk-CSV nur **offene** Posten — Parser/Fixture/Smoke; **UX = BM\*** (Staging+Prüflisten; altes Direkt-Commit-Panel abgelöst)
4. **BI9 ✅:** DATEV EXTF Buchungsstapel (eigener Weg); nicht im Install-Assistenten, nicht BM*
5. **BM\* Tabellen-Massenimport:** Staging/Prüflisten/Persist/Attention/Fixtures/Anhänge **BM0–BM14 ✅** → [`BELEG-MASSENIMPORT-REST-PLAN.md`](BELEG-MASSENIMPORT-REST-PLAN.md) · Offline-Suite grün · Dev-Smoke Mensch Checkliste im Plan
6. **Install-Migration IM\* ✅** 2026-12-17: GEX-Interview · Staging-Freigabe · Sage/Buhl · OPOS im Install · Website-Import (Staging+Freigabe) → [`INSTALL-IMPORT-MIGRATION-REST-PLAN.md`](INSTALL-IMPORT-MIGRATION-REST-PLAN.md) (**IM0–IM12**). Optionaler Testträger: IQ Frisch-Install auf GEX (Cutover = eigener Auftrag / C3).
7. **Später:** API-Anbindungen (ShiftBase, sevDesk), optional „Wir importieren für Sie“ im Support
