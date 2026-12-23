# Hausmeister-Probe — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.
> Ziel: den Betriebsablauf eines Hausmeisterservice auf Dev durchspielen, von der Kundenmail bis zum Abschluss. Was der Ablauf heute nicht trägt, wird vorher als kleiner Produktbaustein gebaut. Kein Branchen-Sondercode.
> Auftrag: [`AUFTRAGSBEARBEITUNG-REST-PLAN.md`](AUFTRAGSBEARBEITUNG-REST-PLAN.md) · Reklamation bleibt das bestehende Modul · Mail: [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md).
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md) · Guard `php bin/ui-form-spacing-selftest.php`.
> **Nicht** diese Serie: neues Auftragsprodukt · stilles Buchen · Kundenlogin · Tenant-Name im Kern · DATEV/ELSTER · Dezember-Menge vor den drei Probefällen.

Stand: **2026-12-23** — **HP0 ✅** Plan. Als Nächstes **HP1**. Letzte Migration auf diesem Stand: `196_team_asset_location.sql`. Probe nur auf Dev. Erfundene Stammdaten sind dort erlaubt und werden danach mitgeteilt.

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Eine ID** | Ein Chat baut oder prüft nur die Mini-ID aus dem Prompt. |
| **Ganzen Plan lesen** | Fachziel, Regeln, Entscheidungen, Welle, eigene ID. Andere Prompts nicht ausführen. |
| **Nur genannte Dateien** | Öffnen und ändern nur die Dateien der Mini-ID. |
| **Benannter Selftest** | Jede Code-ID nennt `php bin/hausmeister-probe-<id>-selftest.php`. UI zusätzlich den Guard. |
| **Kein Vorgriff** | Keine Tabelle, Taste oder Maske einer späteren ID. |
| **Probe nach dem Bau** | HP9 bis HP13 starten erst, wenn HP1 bis HP8 stehen. |

Token: 🟢 Docs · 🟡 Service/UI · 🔴 Mail, Datei, Standwechsel, Probe auf Dev

---

## Fachziel (eine Story)

Der Kunde schreibt über das Kontaktformular. Die Nachricht kommt mit Text und Dateien im Postfach an. Sachbearbeitung liest die Mail und legt mit **Kunde anlegen** den Kunden an. Name, E-Mail, Telefon, Anschrift, Nachricht und Anhänge gehen mit. Betriebsleitung legt Abnahmekriterien fest und schreibt das Angebot. Der Kunde nimmt an. Das CRM setzt den Auftrag auf Planung. Planung legt einen Termin von Montag bis Donnerstag fest und weist Team, Fahrzeug und Geräte zu. Das Team führt die Arbeit aus. Qualität prüft. Buchhaltung rechnet ab. Nach der Zahlung wird der Auftrag geschlossen.

Ein Reklamationsfall gehört dazu: alte Rechnung als Anhang, Nachbesserung kostenlos, keine zweite Kundenrechnung.

Jeder Auftrag hat Kriterien passend zur Arbeit. Ein Foto verlangt nur das Kriterium, an dem Foto eingestellt ist. Die Kundenunterschrift in elektronischer Form ist auf jedem Auftrag Pflicht.

---

## Ist, bevor gebaut wird

| Stelle | Heute |
|--------|--------|
| Formularmail | Text und Dateinamen. Die Dateien selbst hängen nicht an der Mail. Hinweis auf Formulare → Eingänge. |
| Mail lesen | Taste **Kontakt anlegen und verknüpfen**. Übernommen werden Name und E-Mail. Telefon, Anschrift, Nachricht und Anhänge fehlen. |
| Formular-Eingang | Felder und Dateien sichtbar. Keine Taste zum Anlegen des Kunden. |
| Annahme | Antwort auf die Angebotsmail kann die Auftragsbestätigung erzeugen. Der Bearbeitungskopf entsteht erst beim Öffnen der Auftragsliste, Stand Neu. Planung setzt niemand automatisch. |
| Abnahme | Erfüllung verlangt heute an jedem Kriterium ein Foto. Die Vorlage kennt Bezeichnung, Stand und Reihenfolge. Checkbox, Unterschrift und Datei sind keine eigenen Nachweisarten. |
| Reklamation | Eigene Akte, Belegbezug, Dateien. Kein kostenloser Nachbesserungsauftrag. |

---

## Regeln (kurz)

1. Nur die eine Mini-ID aus dem Prompt ausführen.
2. Den ganzen Plan lesen. Andere IDs nicht bauen. Nur die Dateien der eigenen Mini-ID öffnen.
3. Gleicher Code für alle Instanzen. Testdaten nur in der Dev-Datenbank, nicht in `src/` oder `views/`.
4. Kein stilles Buchen. Angebot, Annahme und Standwechsel bleiben ohne Journal.
5. Originalmail und Originalanhang bleiben. Die Übernahme legt eine Kopie am Kunden ab.
6. Dieselbe E-Mail legt keinen zweiten Kunden an. Vorhandener Kunde wird verknüpft. Leere Felder dürfen ergänzt werden. Gefüllte Felder bleiben.
7. UI nur Katalog-Klassen. Neue Taste in `.dg-form-actions` oder `.dg-btn-row`. Endnutzertext ohne Plan-Code.
8. Agent: Commit + PR, nicht mergen. Migration erst in der Mini-ID, die sie nennt. Nummer = nächste freie auf `master`.
9. Neue Klasse in `src/autoload.php` eintragen, und nur in der Mini-ID, die die Klasse anlegt.
10. Browser auf Dev erst am Ende eines Probeblocks. Dazwischen Selftest und HTTP.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | **Eingang.** Der Kunde sendet das Kontaktformular mit Dateifeld. Die Benachrichtigung geht an das Firmenpostfach und trägt die hochgeladenen Dateien als echte Anhänge. Sachbearbeitung liest diese Mail. |
| E2 | **Kunde anlegen.** An der gelesenen Mail steht die Taste **Kunde anlegen**. Ein Klick übernimmt Name, E-Mail, Telefon, Anschrift und den Nachrichtentext. Fehlt ein Feld in der Mail, bleibt es leer. Die Mail wird mit dem Kunden verknüpft. |
| E3 | **Anhänge.** Jeder Anhang der Mail wird an den Kunden kopiert: Bild vom Baum, Bild der Rasenfläche, alte Rechnung im Reklamationsfall, PDF. Erlaubt sind dieselben Typen, die die Mail schon annimmt, dazu PDF. Die Kopie ist in der Kontakt-Akte sichtbar. |
| E4 | **Formular-Eingang.** Dieselbe Taste und dieselbe Übernahme gelten am Formular-Eingang, falls die Mail ausbleibt. Dateien kommen dann aus der Einsendung. |
| E5 | **Planung automatisch.** Nimmt der Kunde das Angebot an, per Mail-Antwort oder im CRM, legt das CRM die Auftragsbestätigung an falls sie fehlt, den Bearbeitungskopf falls er fehlt, und setzt den Stand von Neu auf den Stand mit der Bezeichnung der Planung. Im Startkatalog ist das `planned`. Die Historie schreibt den automatischen Wechsel. Ein schon weitergelaufener Auftrag wird nicht zurückgesetzt. Keine Buchung. |
| E6 | **Abteilungen der Probe.** Sachbearbeitung, Betriebsleitung, Planung, Handwerker, Qualität, Buchhaltung. Vier Handwerker in zwei Teams. Rechte folgen den vorhandenen Modulen. |
| E7 | **Kriterium und Nachweis.** Jedes Kriterium hat eine Nachweisart: Bestätigung, Foto, Unterschrift, Datei. Foto, Unterschrift oder Datei sind nur nötig, wenn diese Art am Kriterium steht. Bestätigung ist eine Checkbox ohne Foto. |
| E8 | **Kundenunterschrift.** Auf jedem Auftrag ist ein Pflichtkriterium Kundenunterschrift mit Nachweisart Unterschrift. Ohne diese Unterschrift sperrt der Wechsel weiter, außer zum Abbruch. |
| E9 | **Planungstage.** Kundentermine nur Montag bis Donnerstag. Freitag bleibt für Überstundenabbau und interne Arbeit. |
| E10 | **Reklamation.** Die Reklamationsakte bleibt der Ort der Beschwerde. Daraus entsteht ein Nachbesserungsauftrag am selben Kunden, Betrag 0, eigene Planung, Ausführung und Abnahme. Keine zweite Kundenrechnung. Kosten der Nachbesserung bleiben am Nachbesserungsauftrag sichtbar. |
| E11 | **Probe vor Menge.** Zuerst ein Auftrag mit Bildanhang, ein Auftrag mit anderer Arbeit, ein Reklamationsfall. Die Dezember-Menge kommt danach. |
| E12 | **Dezember.** 17 Planungstage ohne 24. und 31. Ein bis zwei Aufträge je Team und Tag. Drei bis vier Aufträge je Kunde. Freitag ohne Kundeneinsatz. |

---

## Wellen

| Welle | IDs | Startet nach |
|-------|-----|----------------|
| 0 Plan | HP0 | — |
| 1 Eingang | HP1, HP2, HP3, HP4 | HP0 |
| 2 Ablauf | HP5, HP6, HP7, HP8 | HP4 |
| 3 Stamm | HP9 | HP8 |
| 4 Probefälle | HP10, HP11, HP12 | HP9 |
| 5 Menge | HP13 | HP12 |
| 6 Closeout | HP14 | HP13 |

HP2 braucht HP1, damit die Mail die Dateien trägt. HP3 braucht HP2. HP4 braucht HP2 und HP3. HP7 braucht HP6. HP8 braucht HP5. HP10 braucht HP9. HP11 braucht HP10. HP12 braucht HP11. HP13 braucht HP12.

### Status

| ID | Status | Token | Selftest |
|----|--------|-------|----------|
| HP0 | [x] 2026-12-23 Plan + Verweis `TODOS.md` | 🟢 | — |
| HP1 | [ ] Formularmail trägt die Anhänge | 🔴 | `bin/hausmeister-probe-hp1-selftest.php` |
| HP2 | [ ] Taste Kunde anlegen, Daten aus der Mail | 🔴 | `bin/hausmeister-probe-hp2-selftest.php` |
| HP3 | [ ] Anhänge an den Kunden | 🔴 | `bin/hausmeister-probe-hp3-selftest.php` |
| HP4 | [ ] Dieselbe Übernahme am Formular-Eingang | 🟡 | `bin/hausmeister-probe-hp4-selftest.php` |
| HP5 | [ ] Annahme setzt den Auftrag auf Planung | 🔴 | `bin/hausmeister-probe-hp5-selftest.php` |
| HP6 | [ ] Nachweisart je Kriterium | 🔴 | `bin/hausmeister-probe-hp6-selftest.php` |
| HP7 | [ ] Kundenunterschrift als Pflicht | 🔴 | `bin/hausmeister-probe-hp7-selftest.php` |
| HP8 | [ ] Reklamation mit kostenloser Nachbesserung | 🔴 | `bin/hausmeister-probe-hp8-selftest.php` |
| HP9 | [ ] Stamm auf Dev | 🟡 | HTTP Dev |
| HP10 | [ ] Probefall mit Bildanhang | 🔴 | HTTP Dev |
| HP11 | [ ] Probefall andere Arbeit | 🔴 | HTTP Dev |
| HP12 | [ ] Reklamationsfall | 🔴 | HTTP Dev |
| HP13 | [ ] Dezember-Menge | 🔴 | HTTP Dev |
| HP14 | [ ] Closeout | 🟢 | — |

---

## Mini-IDs

### HP0 — Plan

- Plan-Datei und Verweis in `TODOS.md`.
- Kein Feature-PHP. Keine Testdaten.
- Erledigt mit diesem Plan.

### HP1 — Formularmail mit Anhängen

- Ändern: `src/Website/WebsiteFormSubmitHandler.php` nur der Mailversand, Selftest.
- Die Benachrichtigung enthält Textfelder und die hochgeladenen Dateien als Anhänge.
- Ohne Datei bleibt die Mail wie bisher.
- Selftest: Mail mit einer Datei hat den Anhang; Mail ohne Datei hat keinen; Dateiname allein gilt nicht als Anhang.

### HP2 — Kunde anlegen

- Ändern: `views/modules/post.php`, `src/Mail/PostMailLinkService.php`, `index.php` nur dieser POST, Selftest, Guard.
- Sichtbare Taste **Kunde anlegen** an der gelesenen Mail, solange kein Kunde verknüpft ist.
- Ein Klick übernimmt Name, E-Mail, Telefon, Anschrift und Nachricht. Die bisherigen Felder Name und E-Mail bleiben als Vorschau änderbar, der Klick braucht kein zweites Formular.
- Bekannte E-Mail verknüpft den vorhandenen Kunden.
- Noch keine Anhänge. Die kommen in HP3.
- Selftest: neue Mail legt den Kunden mit Telefon und Anschrift an; zweite Mail derselben Adresse legt keinen zweiten Kunden an; ohne Recht keine Anlage.

### HP3 — Anhänge an den Kunden

- Neu: Ablage der Kundenkopie, Migration mit nächster freier Nummer, Selftest.
- Ändern: Übernahme aus HP2, Kontakt-Akte liest die Kopie, Download nur mit Kontaktrecht.
- Bild, PDF und die übrigen Mail-Anhänge werden kopiert. Die Mail behält das Original.
- Selftest: Anhang liegt am Kunden; zweiter Klick verdoppelt die Datei nicht; fremder Kontakt sieht die Datei nicht.

### HP4 — Formular-Eingang

- Ändern: `views/modules/website-formular-inbox.php`, derselbe Dienst wie HP2 und HP3, Selftest, Guard.
- Taste **Kunde anlegen** an der Einsendung. Felder und Dateien der Einsendung gehen mit.
- Schon verknüpfte Einsendung zeigt den Kunden.
- Selftest: Einsendung mit Datei legt Kunden und Kopie an.

### HP5 — Annahme setzt Planung

- Ändern: Annahme per Mail und Annahme im CRM, `OrderJobService` nur Kopf und Stand, Selftest.
- Nach der Annahme: Auftragsbestätigung falls fehlend, Kopf falls fehlend, Stand Neu nach Planung.
- Historie nennt den automatischen Wechsel.
- Auftrag schon in Arbeit bleibt stehen.
- Selftest: Annahme setzt `planned`; zweite Annahme legt keinen zweiten Kopf an; Stand In Arbeit bleibt; `document_status` der Rechnung bleibt unberührt.

### HP6 — Nachweisart

- Ändern: Vorlage in den Einstellungen, Durchgang, Erfüllung, Sperre, Selftest, Guard.
- Arten: Bestätigung, Foto, Unterschrift, Datei.
- Bestätigung erfüllt ohne Foto. Foto verlangt ein Bild. Unterschrift verlangt die elektronische Unterschrift. Datei verlangt den Upload, auch PDF.
- Die heutige Fotopflicht an jedem Kriterium entfällt. Bestehende Kriterien ohne Art gelten als Foto, damit alte Durchgänge lesbar bleiben.
- Selftest: Checkbox ohne Foto erfüllt; Fotokriterium ohne Foto bleibt offen; PDF erfüllt das Dateikriterium; Wechsel bleibt gesperrt, solange die Pflicht offen ist.

### HP7 — Kundenunterschrift

- Ändern: Pflichtvorlage, Erfüllung der Unterschrift, Selftest.
- Jeder Auftrag erhält das Pflichtkriterium Kundenunterschrift, Nachweisart Unterschrift.
- Die Unterschrift wird als Bild am Kriterium gespeichert, mit Person soweit bekannt und Zeitpunkt.
- Selftest: ohne Unterschrift kein Wechsel zur Qualität-Freigabe; mit Unterschrift ist der Wechsel frei, wenn die übrigen Pflichten erfüllt sind.

### HP8 — Kostenlose Nachbesserung

- Ändern: Reklamationsakte, ein Nachbesserungsauftrag, Selftest, Guard.
- Aus der Reklamation entsteht ein Auftrag am selben Kunden, Bezug auf den Ursprungsauftrag, Betrag 0.
- Der Nachbesserungsauftrag läuft über Planung, Team, Qualität und Abschluss.
- Keine zweite Kundenrechnung. Die Reklamation bleibt die Beschwerdeakte.
- Selftest: Nachbesserung hat Betrag 0 und denselben Kunden; es entsteht keine neue Kundenrechnung; Ursprungsauftrag bleibt lesbar.

### HP9 — Stamm auf Dev

- Nur Dev. Abteilungen, Mitarbeiter, zwei Teams, Fahrzeuge, Geräte, Leistungskatalog Garten und Kleinreparatur, Abnahmevorlagen, Stand Planung.
- Kontaktformular mit Dateifeld, Versand an das Firmenpostfach.
- Erfundene Namen. Danach mitteilen, was angelegt wurde.
- Noch kein Kundenauftrag.

### HP10 — Probefall mit Bild

- Kunde sendet das Formular mit Bild vom Baum oder von der Rasenfläche.
- Mail lesen, Kunde anlegen, Daten und Bild prüfen.
- Angebot mit Kriterien, Annahme, automatischer Stand Planung.
- Termin Montag bis Donnerstag, Team, Fahrzeug, Gerät.
- Ausführung, Qualität, Rechnung, Zahlung, Abschluss.
- Ein Kriterium Bestätigung ohne Foto, ein Kriterium mit Foto, Kundenunterschrift.

### HP11 — Probefall andere Arbeit

- Zweiter Auftrag, andere Kriterien, etwa Kleinreparatur.
- Derselbe Weg wie HP10, ohne den Stamm neu anzulegen.

### HP12 — Reklamationsfall

- Kunde sendet die Beschwerde mit der alten Rechnung als Anhang.
- Kunde ist schon da: Mail verknüpfen, Anhang an den Kunden.
- Reklamation anlegen, Nachbesserung kostenlos, eigener Termin, Abnahme mit Unterschrift, Abschluss ohne neue Kundenrechnung.

### HP13 — Dezember-Menge

- Erst nach HP12.
- 17 Planungstage, ein bis zwei Aufträge je Team und Tag, drei bis vier Aufträge je Kunde.
- Freitag nur interne Kalendereinträge.
- Generator darf die vorhandenen Dienste nutzen. Stichprobe bleibt HTTP und ein Browsergang am Blockende.

### HP14 — Closeout

- Status im Plan, Smoke-Liste, Verweis in `TODOS.md`.
- Kein Ausrollen in dieser ID.

---

## Smoke Mensch auf Dev

Nach dem Hochladen, am Blockende:

1. Formular mit Bild senden. Mail enthält das Bild.
2. Mail lesen, **Kunde anlegen**. Name, E-Mail, Telefon, Anschrift, Text und Bild sind am Kunden.
3. Angebot annehmen. Auftrag steht auf Planung, ohne zweiten Klick.
4. Planung setzt Termin, Team, Fahrzeug und Gerät.
5. Checkbox ohne Foto lässt sich erfüllen. Fotokriterium ohne Foto sperrt.
6. Ohne Kundenunterschrift geht der Auftrag nicht weiter.
7. Rechnung, Zahlung, Abschluss.
8. Reklamation mit alter Rechnung. Nachbesserung ohne neue Kundenrechnung.

---

## Prompts

### HP1

```text
Nur Mini-ID HP1 laut docs/HAUSMEISTER-PROBE-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur HP1.
3. Nur HP1: Formularmail trägt die hochgeladenen Dateien als Anhänge.
4. Test: php bin/hausmeister-probe-hp1-selftest.php.
5. Dokumentation: HP1 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### HP2

```text
Nur Mini-ID HP2 laut docs/HAUSMEISTER-PROBE-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur HP2.
3. Nur HP2: Taste Kunde anlegen an der gelesenen Mail. Name, E-Mail, Telefon, Anschrift, Nachricht. Noch keine Anhänge.
4. Test: php bin/hausmeister-probe-hp2-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: HP2 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### HP3

```text
Nur Mini-ID HP3 laut docs/HAUSMEISTER-PROBE-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur HP3.
3. Nur HP3: Anhänge der Mail als Kopie an den Kunden. Original bleibt an der Mail.
4. Test: php bin/hausmeister-probe-hp3-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: HP3 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### HP4

```text
Nur Mini-ID HP4 laut docs/HAUSMEISTER-PROBE-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur HP4.
3. Nur HP4: dieselbe Taste und Übernahme am Formular-Eingang.
4. Test: php bin/hausmeister-probe-hp4-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: HP4 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### HP5

```text
Nur Mini-ID HP5 laut docs/HAUSMEISTER-PROBE-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur HP5.
3. Nur HP5: Annahme setzt den Auftrag automatisch auf Planung. Keine Buchung.
4. Test: php bin/hausmeister-probe-hp5-selftest.php.
5. Dokumentation: HP5 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### HP6

```text
Nur Mini-ID HP6 laut docs/HAUSMEISTER-PROBE-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur HP6.
3. Nur HP6: Nachweisart je Kriterium. Foto nur wenn eingestellt.
4. Test: php bin/hausmeister-probe-hp6-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: HP6 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### HP7

```text
Nur Mini-ID HP7 laut docs/HAUSMEISTER-PROBE-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur HP7.
3. Nur HP7: Kundenunterschrift als Pflichtkriterium mit Nachweisart Unterschrift.
4. Test: php bin/hausmeister-probe-hp7-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: HP7 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### HP8

```text
Nur Mini-ID HP8 laut docs/HAUSMEISTER-PROBE-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur HP8.
3. Nur HP8: aus der Reklamation ein kostenloser Nachbesserungsauftrag. Keine zweite Kundenrechnung.
4. Test: php bin/hausmeister-probe-hp8-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: HP8 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### HP9

```text
Nur Mini-ID HP9 laut docs/HAUSMEISTER-PROBE-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur HP9.
3. Nur HP9: Stamm auf Dev. Abteilungen, Mitarbeiter, Teams, Geräte, Formular mit Dateifeld. Kein Kundenauftrag.
4. Test: HTTP auf Dev. Anlegen mitteilen.
5. Dokumentation: HP9 [x].
6. Commit nur falls Docs. Nicht mergen.
```

### HP10

```text
Nur Mini-ID HP10 laut docs/HAUSMEISTER-PROBE-REST-PLAN.md.
1. Plan lesen. Danach nur HP10.
2. Nur HP10: ein Probefall mit Bildanhang, vom Formular bis zum Abschluss.
3. Test: HTTP auf Dev. Browser am Blockende.
4. Dokumentation: HP10 [x].
```

### HP11

```text
Nur Mini-ID HP11 laut docs/HAUSMEISTER-PROBE-REST-PLAN.md.
1. Plan lesen. Danach nur HP11.
2. Nur HP11: zweiter Probefall mit anderer Arbeit und anderen Kriterien.
3. Test: HTTP auf Dev.
4. Dokumentation: HP11 [x].
```

### HP12

```text
Nur Mini-ID HP12 laut docs/HAUSMEISTER-PROBE-REST-PLAN.md.
1. Plan lesen. Danach nur HP12.
2. Nur HP12: Reklamation mit alter Rechnung, kostenlose Nachbesserung, keine neue Kundenrechnung.
3. Test: HTTP auf Dev. Browser am Blockende.
4. Dokumentation: HP12 [x].
```

### HP13

```text
Nur Mini-ID HP13 laut docs/HAUSMEISTER-PROBE-REST-PLAN.md.
1. Plan lesen. Danach nur HP13.
2. Nur HP13: Dezember-Menge nach E12. Erst wenn HP12 steht.
3. Test: HTTP auf Dev. Browser am Blockende.
4. Dokumentation: HP13 [x].
```

### HP14

```text
Nur Mini-ID HP14 laut docs/HAUSMEISTER-PROBE-REST-PLAN.md.
1. Plan lesen. Danach nur HP14.
2. Nur HP14: Closeout, Smoke-Liste, TODOS. Kein Ausrollen.
3. Dokumentation: HP14 [x].
4. Commit, Push, Pull-Request. Nicht mergen.
```
