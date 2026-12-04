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
| Belege | — | — | — | — | ✓ (Staging, Verarbeitung TODO) |

Alte Excel-Dateien (.xls): Hinweis im Assistenten, einmal als .xlsx speichern.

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
| DATEV EXTF Buchungsstapel | Eigenes Format, Buchhaltungslogik; GoBD-Risiko bei stillem Journal-Import | Gate **BI9** — Spec [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md) § BI9a; eigener Buchungs-Pfad, nicht Assistent |
| ShiftBase API | OAuth, laufende Sync-Jobs | Export-Datei jetzt, API später |
| Lexware proprietäre DB | Kein Zugang beim Kunden | Excel-Export aus Lexware |

## Roadmap

1. **Jetzt:** Datei-Upload + Presets + Auto-Spalten
2. **Welle 1 erledigt:** Belege-Import CRM-Upload, Review, OCR/E-Rechnung-Vorschläge, Kontakt-Match → [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md) (BI0–BI7/BI10)
3. **Gate BI8:** strukturierter Lexoffice/sevDesk-CSV nur **offene** Posten — Spec→Smoke **BI8a–e ✅** (`voucher-opos-csv-bi8e-smoke.php`)
4. **Gate BI9:** DATEV EXTF Buchungsstapel — Spec **BI9a ✅** · Parser **BI9b ✅**; UI/Write = BI9c+ nach Auftrag; nicht im Install-Assistenten
5. **Später:** API-Anbindungen (ShiftBase, sevDesk), optional „Wir importieren für Sie“ im Support
