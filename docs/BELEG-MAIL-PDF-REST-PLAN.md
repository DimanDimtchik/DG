# Beleg-Mail, PDF und Buchungsmail — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Ziel: Rechnungsmail, Lieferschein-PDF und Terminmail auf Dev so, dass Logo, Positionen, Zahlung und Kalenderdatei beim Empfänger ankommen.  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md). Keine Plan-Codes in Endnutzer-Texten.

Stand: **2026-12-23** — **RM0 ✅** Plan · **RM1 ✅** Logo · **RM2 ✅** Tabelle · **RM3 ✅** PDF · **RM4 ✅** Bank/GiroCode · **RM5 ✅** Termindatei · **RM6 ✅** Dev-Versand. Serie RM0–RM6 abgeschlossen. Befund aus den Dev-Mails vom 21.12.2026 (Rechnung 12, Lieferschein 2, Terminbestätigung, Neue Buchung).

---

## Befund (kurz)

| Mangel | Ursache |
|--------|---------|
| Logo im Belegblock fehlt, Alternativtext sichtbar | Beleg nutzt relative Adresse `/app/media?…`. Mailkopf nutzt die absolute Adresse und kommt an. Logo auf Dev ist gesetzt. |
| Positionen in der Mail in einer Zeile | Belegmail schickt die Drucktabelle ohne Inline-Stile. Gmail verwirft die Spalten. Die Buchungsmail bleibt lesbar, weil ihre Tabelle Inline-Stile hat. |
| Bank und GiroCode fehlen | Auf Dev war am 22.12.2026 keine IBAN in den Firmendaten gespeichert. Ohne IBAN blendet der Beleg den Zahlungsblock aus. GiroCode am Kundenbeleg gibt es noch nicht. `EpcQrCode` und `QrCodeSvg` gibt es für Überweisungen. |
| Buchungsmail ohne Termindatei | Bestätigung, Absage und interne Buchungsmail hängen keine `.ics` an. |
| PDF beschädigt | Dompdf lädt das Logo nicht, schneidet die rechte Spalte und die Beträge ab, erzeugt Leerseiten. Rechnung und Lieferschein gleich. Archiv liegt unter der Dev-Instanz, Download durch den Nutzer ist nicht nötig. |

---

## Regeln

1. Nur die **eine** Mini-ID aus dem Prompt ausführen.
2. Reihenfolge **RM1 → RM2 → …**. Nicht springen.
3. Selftest in derselben ID. Browser erst in **RM6** auf Dev.
4. Auf Dev dürfen fehlende Testdaten erfunden oder eingetragen werden. Danach Bescheid sagen. Keine echten Kundendaten erfinden und nichts auf Live-Instanzen schreiben.
5. Kein Tenant-Hardcode. Firmendaten nur aus der Instanz.
6. Agent: Commit + PR, **nicht** mergen.

**Chat-Prompt:** `Nur Mini-ID RM6 laut docs/BELEG-MAIL-PDF-REST-PLAN.md. Keine anderen Dateien außer den genannten. Am Ende Selftest nennen.`

---

## Mini-IDs

Status: `[ ]` offen · `[~]` angefangen · `[x]` erledigt

| ID | Aufgabe | Status |
|----|---------|--------|
| RM0 | Plan und Befund festhalten | [x] |
| RM1 | Beleglogo in Mail und PDF | [x] |
| RM2 | Positionen und Summen in der Belegmail als Tabelle | [x] |
| RM3 | PDF für Dompdf: Logo, Spalten, Beträge, ohne Leerseiten | [x] |
| RM4 | Zahlungsblock und GiroCode auf der Rechnung | [x] |
| RM5 | `.ics` an Terminbestätigung, Absage und interne Buchungsmail | [x] |
| RM6 | Selftests und erneuter Versand auf Dev | [x] |

### RM1 — Logo

- Mail: absolute Bildadresse oder eingebettetes Bild, gleicher Weg wie der Mailkopf.
- PDF: lokale Datei für Dompdf, kein Login-Link und kein Remote-Laden.
- Ohne Instanzlogo nur der Firmenname, kein sichtbarer Alternativtext.
- Fertig, wenn Mail und PDF das gesetzte Logo zeigen.
- Selftest: `php bin/beleg-mail-pdf-rm1-selftest.php`

### RM2 — Positionstabelle in der Mail

- Bezeichnung, Menge, Einzelpreis, USt und Brutto in Spalten, Inline-Stile wie die Buchungsmail.
- Summenzeilen mit Betrag.
- Gilt für Rechnung und Lieferschein.
- Fertig, wenn die Mail die Spalten behält.
- Selftest: `php bin/beleg-mail-pdf-rm2-selftest.php`

### RM3 — PDF

- Kein Bildschirm-A4, keine Faltmarken, keine Leerseiten.
- Logo eingebettet. Rechte Firmenspalte, Spalte Brutto und Summenbeträge vollständig.
- Fertig, wenn Rechnung und Lieferschein als vollständige PDFs entstehen. Kurze Belege bleiben eine Seite. Viele Positionen dürfen mehrere Seiten füllen, ohne leere Folgeseite.
- Jede PDF-Seite trägt Belegnummer, Datum, Lieferdatum falls gesetzt und Seite x von y. Folgeseiten tragen den Übertrag der Positionsbeträge, damit ein ausgedrucktes Blatt allein zuordenbar bleibt.
- Selftest: `php bin/beleg-mail-pdf-rm3-selftest.php`

### RM4 — Bank und GiroCode

- Nur bei buchbarer Rechnung und gültiger IBAN aus den Firmendaten.
- Sichtbar: Kontoinhaber, IBAN, Bank falls gesetzt, BIC falls gesetzt, Betrag, Verwendungszweck Rechnungsnummer.
- GiroCode mit vorhandenem `EpcQrCode` und `QrCodeSvg`, scannbar in Mail, Druck und PDF.
- Ohne IBAN kein leerer Zahlungsblock und kein QR.
- Vor dem Dev-Versand muss eine Giro-IBAN unter Einstellungen → Firma gespeichert sein. Fehlt sie, auf Dev eine Test-IBAN eintragen und Bescheid sagen.
- Fertig, wenn die Rechnungsmail Bankdaten und QR zeigt, sobald die IBAN gespeichert ist.
- Selftest: `php bin/beleg-mail-pdf-rm4-selftest.php`

### RM5 — Termindatei

- `.ics` an Terminbestätigung, Absage und interne Buchungsmail.
- Inhalt: Datum, Uhrzeit, Titel, Ort falls vorhanden, bei Absage Status abgesagt.
- Fertig, wenn die Mail eine Termindatei enthält, die den Termin öffnet.
- Selftest: `php bin/beleg-mail-pdf-rm5-selftest.php`

### RM6 — Abnahme auf Dev

Nach dem Hochladen erneut senden: Rechnung, Lieferschein, Buchung.

1. Rechnungsmail: Logo, Positionstabelle, und bei gespeicherter IBAN Bank plus QR.
2. PDF-Anhang: Logo, alle Spalten, alle Beträge, ohne Leerseiten. Viele Positionen dürfen mehrere Seiten füllen.
3. Buchungsmail: `.ics` öffnet den Termin.
4. Ohne IBAN: Rechnung ohne Zahlungsblock und ohne QR.

Selftests der Serie RM1–RM5 müssen grün sein. Die Browser-Abnahme macht der Mensch oder der Agent erst in diesem Schritt.
Selftest: `php bin/beleg-mail-pdf-rm6-selftest.php`

**RM6 Dev 2026-12-23:** Shared Core hochgeladen. Auf der Dev-Instanz fehlte die IBAN; Testgiro `DE89 3704 0044 0532 0130 00`, Kontoinhaber aus dem Firmennamen, Bank Commerzbank, BIC `COBADEFFXXX` eingetragen. Erneut gesendet: Rechnung 12 ohne IBAN und mit IBAN, Lieferschein 2, Terminbestätigung und interne Buchungsmail, dazu eine Testbuchung mit Bestätigung und Absage. GiroCode in Mail und PDF scanbar. Kurze Rechnung mit Zahlungsblock blieb nach dem PDF-Satz eine Seite.
