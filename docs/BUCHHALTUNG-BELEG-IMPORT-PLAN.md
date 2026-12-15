# Buchhaltung — Beleg-Import im laufenden CRM (Skizze)

> **Umsetzung:** Mini-ID-Serie **BM\*** → [`BELEG-MASSENIMPORT-REST-PLAN.md`](BELEG-MASSENIMPORT-REST-PLAN.md)  
> Stand Skizze: **2026-12-15** (Auftrag behalten; Details nur noch im Rest-Plan · **BM0–BM12 ✅**, Docs **BM13**, Closeout **BM14**)

---

## Auftrag (Nutzer)

Unter **Buchhaltung** einen **Beleg-Import** anbieten (CSV/Excel o. Ä. + ggf. Dateianhänge), mit **derselben Prüflogik** wie beim Kontakt-Import — angepasst auf Belege (Staging, Konflikt-/Format-Listen, kein stilles Überschreiben; GoBD/Prüfbarkeit).

Zusätzlich: **gelbes Quadrat im Menü** als sichtbarer Marker (geplante/noch unfertige bzw. offene Staging-Prüfung), analog Kontakt-Import.

---

## Ausgangslage

| Bereich | Stand |
|---------|--------|
| Install-/CRM Datei→Entwurf (PDF/Scan) | Welle 1 **BI2–BI7** — [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md) |
| OPOS-Parser Lexoffice/sevDesk | **BI8** = Parser/Aliasse bleibt; **UX = BM\*** (Staging+Prüflisten; altes Direkt-Commit abgelöst) |
| DATEV EXTF | **BI9** — eigener Weg, nicht BM* |
| Kontakt-Import Staging/Reviews | [`KONTAKT-IMPORT-SONSTIGES-PLAN.md`](KONTAKT-IMPORT-SONSTIGES-PLAN.md) · [`KONTAKT-IMPORT-VALIDIERUNG-PLAN.md`](KONTAKT-IMPORT-VALIDIERUNG-PLAN.md) |
| CRM-UI Tabellen-Import mit Staging wie Kontakte | **BM\*** — [`BELEG-MASSENIMPORT-REST-PLAN.md`](BELEG-MASSENIMPORT-REST-PLAN.md) (**BM0–BM12 ✅**) |

---

## Fachziel (Kurz — verbindlich im Rest-Plan)

| Thema | Richtung |
|-------|----------|
| **Ort** | Buchhaltung → Belege · Panel Tabellen-Import |
| **Menü** | Gelbes Quadrat solange Staging/Prüflisten offen |
| **Logik** | Staging → Lücken / Nummernkonflikt / Kontakt / Skips → erst dann Entwürfe |
| **GoBD** | Nur Entwürfe; kein Auto-Buchen; kein stilles Überschreiben |
| **Parser** | `VoucherOposCsvParser` wiederverwenden |

---

## Verweise

- Umsetzung: [`BELEG-MASSENIMPORT-REST-PLAN.md`](BELEG-MASSENIMPORT-REST-PLAN.md)
- Datei-Upload Welle 1: [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md)
- Formate: [`IMPORT-FORMATE.md`](IMPORT-FORMATE.md)
