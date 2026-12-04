# Buchhaltung — Beleg-Import im laufenden CRM (später)

> **Status:** nur notiert · **nicht jetzt umsetzen**  
> Stand: **2026-12-02**

---

## Auftrag (Nutzer)

Unter **Buchhaltung** einen **Beleg-Import** anbieten (CSV/Excel o. Ä. + ggf. Dateianhänge), mit **derselben Prüflogik** wie beim Kontakt-Import — angepasst auf Belege (Staging, Konflikt-/Format-Listen, kein stilles Überschreiben; GoBD/Prüfbarkeit).

Zusätzlich: **gelbes Quadrat im Menü** als sichtbarer Marker (geplante/noch unfertige Funktion), analog bekannter UI-Hinweis-Sprache.

---

## Ausgangslage

| Bereich | Stand |
|---------|--------|
| Install-Belegimport (Dateien → Entwürfe) | vorhanden — [`IMPORT-BELEGE-TODO.md`](IMPORT-BELEGE-TODO.md) |
| Kontakt-Import Staging/Reviews | [`KONTAKT-IMPORT-SONSTIGES-PLAN.md`](KONTAKT-IMPORT-SONSTIGES-PLAN.md) · [`KONTAKT-IMPORT-VALIDIERUNG-PLAN.md`](KONTAKT-IMPORT-VALIDIERUNG-PLAN.md) |
| CRM-UI Beleg-Massenimport mit Validierung | **fehlt** (dieser Plan) |

---

## Fachziel (Skizze — bei Start ausarbeiten)

| Thema | Richtung |
|-------|----------|
| **Ort** | Buchhaltung → Belege (oder eigener Unterpunkt „Import“) |
| **Menü** | Eintrag mit **gelbem Quadrat** (WIP/geplant), bis Feature freigegeben |
| **Logik** | Staging + Review wie Kontakt-Import: Nummern/Belegnr.-Konflikte, Dubletten, Pflichtfelder, Partner-Zuordnung — **angepasst** an Belegfelder (kein 1:1 Copy-Paste) |
| **GoBD** | Kein stilles Überschreiben gebuchter Belege; Entwürfe vs. gebucht klar trennen; Nachvollziehbarkeit |
| **Install** | Bestehenden Datei→Entwurf-Pfad nicht zerstören |

---

## Nicht jetzt

- Keine Mini-IDs / kein Code in dieser Notiz  
- Kein Menü-Marker ohne Feature-Start (nur dokumentiert)  
- OCR/Amazon/DATEV-Stapel nur falls später explizit beauftragt  

---

## Verweise

- [`IMPORT-BELEGE-TODO.md`](IMPORT-BELEGE-TODO.md) — Install-Stand  
- [`IMPORT-FORMATE.md`](IMPORT-FORMATE.md) — Formate (u. a. DATEV Phase 2)  
- [`KONTAKT-IMPORT-VALIDIERUNG-PLAN.md`](KONTAKT-IMPORT-VALIDIERUNG-PLAN.md) — Vorbild Staging/Persist  
- `src/Install/InstallVoucherImporter.php` · `VoucherRepository` · Belege-UI  
