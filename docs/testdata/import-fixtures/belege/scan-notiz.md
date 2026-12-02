# BI4a Fixture — Scan-Notiz (kein Bild)

> Kein Scan-PNG in Git. Diese Notiz beschreibt **Erwartung** für einen typischen Handy-/Flachbettscans (OCR via Tesseract im Browser, `buchhaltung-import.mjs`). Härten = **BI4b**, Browser-Check = **BI4c**.

## Szenario

Eingangsbeleg als **Foto/Scan** einer Papierrechnung, leichte Schräglage, OCR-Rauschen (z. B. `Rechnunqsnummer`, `Gesarnt`, `l9%` statt `19%`). Alle Daten erfunden.

## Roh-OCR (Beispiel, bewusst verrauscht)

```
Derno Handwerk GmbH
Werkstattgasse 4
97082 Wuerzburg

Rechnunqsnummer RH-4409
Datum 22.O5.2O26

Kunde: Demo Empfaenger UG

Arbeitszeit 3 Std a 55,OO
Materialpauschale 2O,OO

Netto 185,OO
MwSt l9% 35,15
Gesarnt 22O,15 EUR

USt-ID DE556677889
IBAN DE44500105175407324931
```

## Erwartung nach Analyse / Härte (Soll-Felder)

| Feld | Soll | Hinweis |
|------|------|---------|
| Lieferant / Aussteller | `Demo Handwerk GmbH` | erste Firmenzeile; OCR `Derno` → manuell korrigieren oder BI4b-Toleranz |
| Rechnungsnummer | `RH-4409` | Label trotz OCR-Tippfehler finden |
| Belegdatum | `2026-05-22` | `22.05.2026` aus OCR-Datum |
| Netto | `185.00` | |
| MwSt-Betrag | `35.15` | |
| Brutto / Gesamt | `220.15` | Keyword „Gesamt“ trotz `Gesarnt` |
| Steuersatz % | `19` | `l9%` → 19 |
| USt-IdNr. | `DE556677889` | |
| IBAN | `DE44500105175407324931` | |
| Kontakt | nur Vorschlag, **kein** Auto-Anlegen | BI5 |

## Abnahme (für BI4c)

1. Entwurf mit Scan-Anhang öffnen → Client-OCR starten.
2. Vorschläge sichtbar; Übernahme **nur** nach Bestätigung.
3. Keine Buchung, kein Status „gesendet“.
4. Abweichungen (z. B. `Derno`) in `IMPORT-BELEGE-TODO.md` notieren — Fixture selbst bleibt unverändert.
