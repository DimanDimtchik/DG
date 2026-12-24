# Hausmeister-Probe — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.
> Ziel: den Betriebsablauf eines Hausmeisterservice auf Dev durchspielen, von der Kundenmail bis zum Abschluss. Was der Ablauf heute nicht trägt, wird vorher als kleiner Produktbaustein gebaut. Kein Branchen-Sondercode.
> Auftrag: [`AUFTRAGSBEARBEITUNG-REST-PLAN.md`](AUFTRAGSBEARBEITUNG-REST-PLAN.md) · Reklamation bleibt das bestehende Modul · Mail: [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md).
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md) · Guard `php bin/ui-form-spacing-selftest.php`.
> **Nicht** diese Serie: neues Auftragsprodukt · stilles Buchen · Kundenlogin · Tenant-Name im Kern · DATEV/ELSTER · Dezember-Menge vor den drei Probefällen.

Stand: **2026-12-24** — **HP0–HP14 ✅** Closeout. Serie **HP0–HP14 ✅**. Smoke Mensch auf Dev, Liste in diesem Plan. Kein Ausrollen in HP14. Letzte Migration auf diesem Stand: `202_complaint_rework_order.sql`. Probe nur auf Dev. Erfundene Stammdaten sind dort erlaubt und werden danach mitgeteilt.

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

Jeder Auftrag hat Kriterien passend zur Arbeit. Ein Foto kann frei am Auftrag liegen. Ein Kriterium kann selbst „Foto hochladen“ heißen. Ein Kriterium kann zusätzlich ein Foto als Nachweis verlangen. Die Kundenunterschrift in elektronischer Form kann am Ende des Auftrags verlangt werden und zusätzlich an einem bestimmten Kriterium.

---

## Ist, bevor gebaut wird

| Stelle | Heute |
|--------|--------|
| Formularmail | Text und Dateinamen. Die Dateien selbst hängen nicht an der Mail. Hinweis auf Formulare → Eingänge. |
| Mail lesen | Taste **Kontakt anlegen und verknüpfen**. Übernommen werden Name und E-Mail. Telefon, Anschrift, Nachricht und Anhänge fehlen. |
| Formular-Eingang | Felder und Dateien sichtbar. Keine Taste zum Anlegen des Kunden. |
| Annahme | Antwort auf die Angebotsmail kann die Auftragsbestätigung erzeugen. Der Bearbeitungskopf entsteht erst beim Öffnen der Auftragsliste, Stand Neu. Planung setzt niemand automatisch. |
| Abnahme | Erfüllung verlangt heute an jedem Kriterium ein Foto. Das Foto hängt am Kriterium. Ein freies Foto am Auftrag gibt es nicht. Die Vorlage kennt Bezeichnung, Stand und Reihenfolge. Foto als eigenes Kriterium, Foto als Zusatznachweis, Unterschrift am Auftragsende und Unterschrift an einem Kriterium sind nicht getrennt einstellbar. |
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
| E7 | **Foto.** Drei Fälle, getrennt einstellbar. Am Auftrag kann ein Foto hochgeladen werden, ohne an einem Kriterium zu hängen. Ein Kriterium kann selbst „Foto hochladen“ sein und ist erfüllt, wenn das Foto da ist. Ein anderes Kriterium kann zusätzlich ein Foto als Nachweis verlangen. Ohne diese Einstellung verlangt das Kriterium kein Foto. Eine Datei, etwa die Entsorgungsrechnung, bleibt ein eigener Nachweis am Kriterium. |
| E8 | **Unterschrift.** Die Kundenunterschrift kann am Ende des Auftrags verlangt werden. In der Probe ist das auf jedem Auftrag an. Zusätzlich kann ein bestimmtes Kriterium eine Unterschrift verlangen. Fehlt die verlangte Unterschrift, sperrt der Wechsel, außer zum Abbruch. |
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
| HP1 | [x] 2026-12-23 Formularmail trägt die Anhänge | 🔴 | `bin/hausmeister-probe-hp1-selftest.php` |
| HP2 | [x] 2026-12-24 Taste Kunde anlegen, Daten aus der Mail | 🔴 | `bin/hausmeister-probe-hp2-selftest.php` |
| HP3 | [x] 2026-12-24 Anhänge an den Kunden | 🔴 | `bin/hausmeister-probe-hp3-selftest.php` |
| HP4 | [x] 2026-12-24 Dieselbe Übernahme am Formular-Eingang | 🟡 | `bin/hausmeister-probe-hp4-selftest.php` |
| HP5 | [x] 2026-12-24 Annahme setzt den Auftrag auf Planung | 🔴 | `bin/hausmeister-probe-hp5-selftest.php` |
| HP6 | [x] 2026-12-24 Foto am Auftrag und am Kriterium | 🔴 | `bin/hausmeister-probe-hp6-selftest.php` |
| HP7 | [x] 2026-12-24 Unterschrift am Auftrag und am Kriterium | 🔴 | `bin/hausmeister-probe-hp7-selftest.php` |
| HP8 | [x] 2026-12-24 Reklamation mit kostenloser Nachbesserung | 🔴 | `bin/hausmeister-probe-hp8-selftest.php` |
| HP9 | [x] 2026-12-24 Stamm auf Dev | 🟡 | HTTP Dev |
| HP10 | [x] 2026-12-24 Probefall mit Bildanhang | 🔴 | HTTP Dev · `bin/hausmeister-probe-hp10-selftest.php` |
| HP11 | [x] 2026-12-24 Probefall andere Arbeit | 🔴 | HTTP Dev |
| HP12 | [x] 2026-12-24 Reklamationsfall | 🔴 | HTTP Dev |
| HP13 | [x] 2026-12-24 Dezember-Menge | 🔴 | HTTP Dev |
| HP14 | [x] 2026-12-24 Closeout | 🟢 | — |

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

### HP6 — Foto

- Ändern: Auftragsakte, Vorlage in den Einstellungen, Durchgang, Erfüllung, Sperre, Selftest, Guard.
- Freies Foto am Auftrag hochladen, ohne Kriterium.
- Kriterium „Foto hochladen“ ist erfüllt, wenn das Foto am Kriterium hängt.
- Anderes Kriterium kann zusätzlich „Foto als Nachweis“ verlangen. Ohne diesen Schalter erfüllt die Bestätigung ohne Foto.
- Datei am Kriterium, auch PDF, nur wenn das Kriterium die Datei verlangt.
- Die heutige Fotopflicht an jedem Kriterium entfällt. Bestehende Kriterien ohne neue Schalter bleiben mit Foto lesbar.
- Noch keine Unterschrift. Die kommt in HP7.
- Selftest: freies Auftragsfoto hängt am Auftrag; Kriterium Foto hochladen ohne Foto bleibt offen; Kriterium mit Foto-Nachweis ohne Foto bleibt offen; Bestätigung ohne Foto erfüllt; PDF erfüllt das Dateikriterium.

### HP7 — Unterschrift

- Ändern: Auftrag, Kriterium, Sperre, Selftest, Guard.
- Am Auftrag einstellbar: Kundenunterschrift am Ende verlangen. In der Probe auf jedem Auftrag an.
- Am Kriterium zusätzlich einstellbar: Unterschrift verlangen.
- Die Unterschrift wird als Bild gespeichert, mit Person soweit bekannt und Zeitpunkt. Auftragsunterschrift und Kriteriumsunterschrift bleiben getrennt lesbar.
- Selftest: ohne Auftragsunterschrift kein Abschlusswechsel; Kriterium mit Unterschriftspflicht ohne Unterschrift bleibt offen; Kriterium ohne diesen Schalter braucht keine eigene Unterschrift.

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
- Freies Foto am Auftrag. Ein Kriterium Bestätigung ohne Foto. Ein Kriterium Foto hochladen. Ein Kriterium mit Foto als Nachweis. Kundenunterschrift am Auftragsende. Ein Kriterium zusätzlich mit Unterschrift.
- HTTP 2026-12-24 auf Dev: Formular mit `baum-hp10.jpg`, Auftrag bis Abschluss, Rechnung RE 17 bezahlt. Die gelesene Mail zeigt Text und Anhangnamen. Der Anhang-Download antwortet mit 404, weil die Nachricht kein Archiv hat. Telefon, Anschrift, Text und Bild kamen über den Formular-Eingang an den Kunden.
- Nachzug: `MailInboundArchive` holt die IMAP-Rohmail und legt sie ab. Download, Kundenanlage und Anhangskopie lesen danach diesen Stand. Selftest `php bin/hausmeister-probe-hp10-selftest.php`.
- HTTP 2026-12-24 auf Dev nach dem Hochladen: neue Formularmail ohne vorheriges Archiv. Anhang-Download liefert dasselbe Bild. **Kunde anlegen** an der Mail übernimmt Telefon, Anschrift, Nachricht und Bild. Browsergang am Blockende.

### HP11 — Probefall andere Arbeit

- Zweiter Auftrag, andere Kriterien, etwa Kleinreparatur.
- Derselbe Weg wie HP10, ohne den Stamm neu anzulegen.
- HTTP 2026-12-24 auf Dev: Formular mit `tuer-hp11.jpg`, Kleinreparatur Tür einstellen, Auftrag bis Abschluss, Rechnung RE 18 über 75,00 € bezahlt. Die Kriterien sind andere als bei HP10. Stamm und der erste Probefall bleiben. Die Formularmail kam zuerst mit dem Firmenkontakt verknüpft an, weil der Absender das Firmenpostfach ist. Nach dem Lösen übernimmt **Kunde anlegen** Telefon, Anschrift, Nachricht und Bild. Der Mitarbeiter der Kleinreparatur hatte keine Arbeitszeiten; Montag bis Donnerstag 09:00–17:00 sind nachgetragen. Die Leistung steht nicht in der Termin-Auswahl, weil sie nicht auf der Online-Preisliste liegt. Der Termin am Dienstag wurde mit dieser Leistung gespeichert. Die Abnahmevorlagen stehen danach wieder auf dem vorherigen Stand.

### HP12 — Reklamationsfall

- Kunde sendet die Beschwerde mit der alten Rechnung als Anhang.
- Kunde ist schon da: Mail verknüpfen, Anhang an den Kunden.
- Reklamation anlegen, Nachbesserung kostenlos, eigener Termin, Abnahme mit Unterschrift, Abschluss ohne neue Kundenrechnung.
- HTTP 2026-12-24 auf Dev: Formular mit `rechnung-18-hp12.pdf` zur Rechnung 18. Die Mail kam zuerst mit dem Firmenkontakt verknüpft an, weil der Absender das Firmenpostfach ist. Nach dem Lösen verknüpft **Kunde anlegen** denselben Kunden und legt die Rechnung an der Akte ab. Reklamation RK-2026-0001, kostenlose Nachbesserung mit Betrag 0, eigener Termin am Mittwoch 30.12.2026 10:00, Team Süd, Fahrzeug und Gerät. Ohne Kundenunterschrift am Auftrag bleibt der Abschluss gesperrt. Nach der Unterschrift sind Nachbesserung und Reklamation abgeschlossen. Der Kunde behält die eine Rechnung 18 über 75,00 €. Die Folgerechnung zur Nachbesserung wird abgelehnt. Die Abnahmevorlagen stehen danach wieder auf dem vorherigen Stand. Browsergang am Blockende.

### HP13 — Dezember-Menge

- Erst nach HP12.
- 17 Planungstage, ein bis zwei Aufträge je Team und Tag, drei bis vier Aufträge je Kunde.
- Freitag nur interne Kalendereinträge.
- Generator darf die vorhandenen Dienste nutzen. Stichprobe bleibt HTTP und ein Browsergang am Blockende.
- HTTP 2026-12-24 auf Dev: 17 Planungstage, Team Nord und Team Süd mit je einem oder zwei Aufträgen. Zusammen 51 Kundenaufträge, davon die drei Probefälle. 13 Kunden mit drei oder vier Aufträgen. 48 neue Aufträge stehen auf Planung, mit Termin, Team, Fahrzeug und Gerät. Keine neue Kundenrechnung. Freitag 04., 11., 18. und 25.12.2026 nur interne Einträge. 24. und 31. ohne Kundeneinsatz. Vergangene Dezembertage nimmt der Kalenderdienst wegen der Uhrzeit nicht mehr an; diese Termine sind nach denselben Arbeitszeiten und Belegungen geschrieben. Arbeitszeiten Montag bis Donnerstag für die zweiten Teammitglieder, Freitagvormittag für die internen Einträge. Probe-Benutzer `hausmeister-hp13-admin`. Browsergang am Blockende.

### HP14 — Closeout

- Status im Plan, Smoke-Liste, Verweis in `TODOS.md`.
- Kein Ausrollen in dieser ID.
- Erledigt. Alle Statuszeilen `[x]`. Links und genannte Selftests sowie Migrationen `198` bis `202` liegen im Baum. Smoke Mensch bleibt die Liste unten; Abnahme auf Dev `ganz-om.de`. Kein Ausrollen.

---

## Smoke Mensch auf Dev

Dev ist `ganz-om.de`. Die Abnahme macht der Mensch. Offline-Selftests ersetzen diese Stichprobe nicht. Kein Ausrollen in HP14.

1. Formular mit Bild senden. Mail enthält das Bild.
2. Mail lesen, **Kunde anlegen**. Name, E-Mail, Telefon, Anschrift, Text und Bild sind am Kunden.
3. Angebot annehmen. Auftrag steht auf Planung, ohne zweiten Klick.
4. Planung setzt Termin, Team, Fahrzeug und Gerät.
5. Freies Foto hängt am Auftrag. Bestätigung ohne Foto lässt sich erfüllen. Kriterium Foto hochladen und Kriterium mit Foto-Nachweis sperren ohne Foto.
6. Ohne Kundenunterschrift am Auftragsende geht der Auftrag nicht weiter. Ein Kriterium mit zusätzlicher Unterschrift bleibt ohne diese Unterschrift offen.
7. Rechnung, Zahlung, Abschluss.
8. Reklamation mit alter Rechnung. Nachbesserung ohne neue Kundenrechnung.
9. Dezember: 17 Planungstage, je Team ein oder zwei Aufträge, drei bis vier Aufträge je Kunde. Freitag nur interne Kalendereinträge. 24. und 31. ohne Kundeneinsatz.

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
3. Nur HP6: freies Foto am Auftrag, Kriterium Foto hochladen, Foto als Nachweis am Kriterium. Noch keine Unterschrift.
4. Test: php bin/hausmeister-probe-hp6-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: HP6 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### HP7

```text
Nur Mini-ID HP7 laut docs/HAUSMEISTER-PROBE-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur HP7.
3. Nur HP7: Kundenunterschrift am Auftragsende und zusätzlich am einzelnen Kriterium.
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
