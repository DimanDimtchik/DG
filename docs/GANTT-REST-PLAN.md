# Gantt / Zeitplan — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Ziel: Balken über die Zeit für Auftragsvorgänge, Schritte und Abhängigkeiten. Eine Übersicht mehrerer Vorgänge.  
> Parent: [`AUFTRAGSBEARBEITUNG-REST-PLAN.md`](AUFTRAGSBEARBEITUNG-REST-PLAN.md) · Belegkette: [`BUCHHALTUNG-BELEGKETTE.md`](BUCHHALTUNG-BELEGKETTE.md).  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md) · Guard `php bin/ui-form-spacing-selftest.php`.  
> **Nicht** diese Serie: zweites Auftragsprodukt · Scrum · MES/SPS · automatische Disposition · Ressourcenausgleich · kritischer Pfad · Basisplan · Druck/PDF · Kunden-Zeitplan · Abhängigkeit über zwei Aufträge · stilles Buchen · DATEV/ELSTER ändern.

Stand: **2026-12-21** — **GT0–GT9 ✅** Closeout. Serie **GT0–GT9 ✅**. Smoke Mensch auf Dev nach dem Hochladen, Liste in diesem Plan. Produktvorrang bleibt Cutover. Die Serie AB baut den Gantt nicht.

---

## Fachziel (eine Story)

Die Auftragsbearbeitung führt den Vorgang: Stand, Frist, Meilenstein, Einsatz. Der **Zeitplan** zeigt dieselben Vorgänge als Balken auf einer Zeitachse.

| Sicht | Inhalt |
|-------|--------|
| Übersicht | mehrere Vorgänge, je ein Balken von Beginn bis Frist |
| Ein Vorgang | Schritte als Balken, Meilenstein und Einsatz als Marke |

Ein Schritt beginnt erst nach dem Ende seines Vorgängers. Fehlt der Beginn, steht am Fristtag eine Marke und der Hinweis **Beginn nicht gesetzt**.

Der Zeitplan bucht nicht, ändert keinen Belegstatus und schreibt weder Lieferdatum noch Rechnungsdatum um. Sichtbarer Name in Menü und Seite: **Zeitplan**.

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt ausführen.
2. Den **ganzen** Plan lesen. Andere IDs nicht bauen. Den AB-Plan nur lesen, soweit das Gate und die gelesenen Felder es verlangen.
3. Anker bleibt der Bearbeitungskopf `dg_order_jobs`. Kein eigener Projektstamm, kein zweiter Kalender.
4. `document_status`, Buchung, Lagerabgang und Belegdatum bleiben Sache der Belegkette.
5. Speichern intern ISO, Kalendertag. Die Zeitzone verschiebt einen reinen Plantag nicht.
6. Baustein aus: Daten bleiben, die Oberfläche zeigt sie nicht. Kein stilles Löschen.
7. Kein Tenant-Hardcode, keine Secrets, keine Plan-Codes in der Endnutzer-UI. Texte kurz und deutsch.
8. UI: Katalog für Seite, Panel, Form, Tabelle, Button. Die Zeitachse darf die Feature-Klasse `.dg-gantt` nutzen. Guard grün.
9. Keine Diagramm-Bibliothek von einem CDN und kein Cloud-Dienst. Balken entstehen im CRM, Stile in `assets/css/dg.css`.
10. Reihenfolge **GT0 → GT1 → …**. Agent: Commit + PR, **nicht** mergen. Migration erst in der Mini-ID, die sie nennt. Nummer = nächste freie auf `master` (bei GT0 war `175` die letzte).

### Entscheidungen

| # | Fest |
|---|------|
| E1 | **Schalter:** Baustein `gantt` in `order_fulfillment.modules`. Standard **aus**. Er braucht den Hauptswitch und den Kern. |
| E2 | **Recht:** dasselbe Modul `auftragsbearbeitung`. Partial sieht den Zeitplan nur für Vorgänge mit eigener Verantwortung (`owner_user_id`). Full sieht alle. Keine Marge, kein Ergebnis, kein CSV aus dieser Sicht. |
| E3 | **Menü:** bei Baustein an und Recht unter **Dienstleistungen** der Eintrag **Zeitplan**. Seite ohne Baustein oder ohne Recht: zurück, keine Teilmaske. |
| E4 | **Vorgangsbalken:** `start_date` bis wirksame Frist. Wirksame Frist = `due_date`, sonst `delivery_date` des Kopfbelegs, wie in der Auftragsbearbeitung. |
| E5 | **Beginn leer:** kein erfundener Start. Marke auf der Frist, Text „Beginn nicht gesetzt“. Fehlt auch die Frist: Zeile ohne Balken, Text „ohne Termin“. |
| E6 | **Schritte** gehören dem Zeitplan, Tabelle `dg_order_job_steps`. Die Checkliste bleibt eine eigene Hakenliste und wird in dieser Welle nicht zum Balken. |
| E7 | **Abhängigkeit** nur **Ende vor Anfang**, nur zwischen Schritten **desselben** Vorgangs, Abstand 0 Tage. Der Nachfolger beginnt am Folgetag nach dem Ende des Vorgängers oder später. Kreis wird abgelehnt. |
| E8 | **Meilenstein** erscheint als Marke, nur wenn Baustein Meilensteine an ist und AB17 die Stände liefert. Sonst fehlt die Marke. |
| E9 | **Einsatz** erscheint als Marke am Kalendertag von `dg_bookings.slot_datetime`, nur wenn Baustein Einsatz an ist und AB15a den Bezug zum Kopf liefert. Der Kalender bleibt die Quelle. Kein zweiter Terminbestand. |
| E10 | **Verschieben** eines Vorgangsbalkens ändert nur `start_date` und `due_date` am Kopf, nach sichtbarer Bestätigung. Schrittbalken ändern nur den Schritt. Beides schreibt ein Kopf-Ereignis. `delivery_date` bleibt. |
| E11 | **Achse:** Tag oder Woche. Standard ist der laufende Monat. Keine Stundenachse; die Uhrzeit bleibt im Kalender. |
| E12 | **Überfällig:** Frist vor heute und Bearbeitungsstand weder `done`, `accepted`, `closed` noch `cancelled`. Kennzeichnung am Balken, keine Mail. |
| E13 | Jede Übersicht hat dieselben Zeilen zusätzlich als Tabelle: Bezeichnung, Beginn, Frist, Stand. Der Balken ist nicht der einzige Weg. |
| E14 | Höchstens **200** Vorgänge in einer Ansicht. Darüber Filter verlangen und die Zahl nennen. Nichts still abschneiden. |
| E15 | Maschinenfenster `dg_machine_booking_windows` und die Fließlinie bleiben in dieser Welle unsichtbar. AB18 liest sie am Vorgang. |

### Status

| ID | Status |
|----|--------|
| GT0 | [x] 2026-12-19 Plan + Verweis `TODOS.md` und AB-Plan |
| GT1 | [x] 2026-12-21 Schalter, Menü, Recht — noch ohne Diagramm |
| GT2 | [x] 2026-12-21 Schema Beginn, Schritte, Abhängigkeiten, Migration `191_order_job_schedule.sql` |
| GT3 | [x] 2026-12-21 Balken lesen und Vorgangsbalken setzen |
| GT4 | [x] 2026-12-21 Übersicht mehrerer Vorgänge |
| GT5 | [x] 2026-12-21 Schritte am Vorgang pflegen und als Balken zeigen |
| GT6 | [x] 2026-12-21 Abhängigkeit Ende vor Anfang, Kreis ablehnen |
| GT7 | [x] 2026-12-21 Meilenstein- und Einsatzmarken, nur lesen |
| GT8 | [x] 2026-12-21 Balken verschieben mit Bestätigung und Ereignis |
| GT9 | [x] 2026-12-21 Closeout Docs + Smoke-Checkliste Mensch |

Token: 🟢 Docs · 🟡 Service/UI · 🔴 Schema, Rechte, Datumsänderung

---

## Prompt-Aufbau (verbindlich)

1. Git aktualisieren (`git fetch` / `git pull` auf `master`).
2. **Ganzen** Plan `docs/GANTT-REST-PLAN.md` lesen. Danach **nur** die genannte Mini-ID.
3. Gate prüfen. Fehlt eine genannte AB-ID auf `master`, diese GT-ID nicht bauen und den fehlenden Stand melden.
4. Nur diese Mini-ID implementieren.
5. Testen: genannter Selftest und, bei UI, Guard `php bin/ui-form-spacing-selftest.php`.
6. Plan-Statushaken `[x]` setzen.
7. Commit, Push, Pull-Request. **Nicht mergen.**

Chat-Vorlage:

```text
Zeitplan GT1 laut docs/GANTT-REST-PLAN.md. Nur diese Mini-ID.
```

---

## Gate zur Auftragsbearbeitung

Bei GT0 ist von AB nur der Plan da. Der Zeitplan setzt auf gebautem Bestand auf.

| GT-ID | Darf starten, wenn auf `master` |
|-------|----------------------------------|
| GT1 | AB1a–AB1c — Schalter, Recht, Tab Auftragsbearbeitung |
| GT2 | AB2 — Kopf und Ereignisse |
| GT3 | AB3 — Kopf anlegen und lesen |
| GT4 | AB4 und AB8a — Liste und Fristregel |
| GT5 | GT2 und GT3 |
| GT6 | GT5 |
| GT7 | GT4. Marken nur, soweit AB17 bzw. AB15a schon Daten liefern |
| GT8 | AB6 und GT4. Schritt verschieben erst nach GT5 |
| GT9 | GT1–GT8 |

Fehlt AB15a oder AB17, hakt GT7 trotzdem ab und vermerkt, welche Marke noch fehlt. GT7 baut AB15a und AB17 nicht nach.

---

## Ist (Anker — nicht neu bauen)

| Baustein | Stand bei GT0 | Nutzen für den Zeitplan |
|----------|----------------|-------------------------|
| Belegkette, `work_order`, `order_confirmation` | ✅ | kaufmännischer Vorgang bleibt |
| `delivery_date` am Beleg | ✅ | Frist, solange der Kopf keine eigene hat |
| Bearbeitungskopf, `due_date`, Stand | Plan AB2, noch kein Code | Zeile und Vorgangsbalken |
| Meilenstein am Vorgang | Plan AB17 | Marke in GT7 |
| Terminkalender `dg_bookings.slot_datetime` | ✅ | Einsatzmarke, sobald AB15a verknüpft |
| Abwesenheit, Arbeitszeit | ✅ | GT8 darf einen Hinweis zeigen, nichts überschreiben |
| Maschinenfenster | ✅ | diese Welle nicht zeichnen |
| Fließlinie | ✅ | unverändert |
| Gantt, Schritt mit Datum, Abhängigkeit | fehlt | diese Serie |

---

## Speichermodell (GT2 — Migration `191_order_job_schedule.sql`)

Namen sind Vorgabe. Die Migration setzt die Vorgaben dieses Abschnitts um. Leerer Beginn bleibt leer. Kein Backfill.

**`dg_order_jobs`** — nur ergänzen, Kopf bleibt der aus AB2:

| Feld | Zweck |
|------|--------|
| `start_date` | `DATE` NULL. Leer = Beginn nicht gesetzt |

**`dg_order_job_steps`**

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `job_id` | Kopf, FK |
| `title` | kurze Bezeichnung |
| `start_date` / `end_date` | `DATE` NULL. Ende vor Beginn ablehnen |
| `sort_order` | Reihenfolge in der Liste |
| `done_at` | gesetzt = Schritt fertig, sonst offen |
| `created_at` / `updated_at` / `created_by` | Anlage |

Kein Löschen aus der Übersicht. Entfernen nur in der Schrittliste, und nur wenn keine Abhängigkeit mehr darauf zeigt. Sonst zuerst die Kante lösen.

**`dg_order_job_step_links`**

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `job_id` | gleicher Kopf für beide Schritte |
| `predecessor_step_id` | muss vorher enden |
| `successor_step_id` | darf erst danach beginnen |
| `created_at` / `created_by` | Anlage |

Unique auf das Paar. Selbstbezug verboten. Beide Schritte müssen zu `job_id` gehören.

Kopf-Ereignis aus AB2 nimmt die Arten `schedule` und `step` auf, sobald GT3 bzw. GT5 schreibt. Die Historie bleibt unveränderlich.

Einstellungen: Schlüssel `gantt` in `modules`, Standard aus. Kein eigener Hauptswitch.

---

## Anzeige

1. Zeitraum und Maßstab Tag oder Woche wählen.
2. Übersicht: ein Vorgang je Zeile, Balken oder Marke nach E4 und E5, Stand als Text.
3. Filter: Stand, verantwortlich, überfällig, Zeitraum. Ohne Filter die 200er-Grenze aus E14.
4. Klick auf die Zeile öffnet den einen Vorgang: Schritte, Abhängigkeiten, Marken.
5. Überfälliger Balken ist gekennzeichnet. Farbe allein reicht nicht; der Text „überfällig“ steht dabei.
6. Sichtbares Datum folgt der Datumsanzeige, sobald DF2 gilt. Bis dahin das bestehende CRM-Format. Gespeichert bleibt ISO.
7. Schmale Breite: die Tabelle bleibt lesbar, die Achse darf seitlich scrollen.

---

## Mini-IDs

### GT0 — Plan

Dieser Text. Kein Code.

### GT1 — Schalter und Zugang

- Baustein `gantt` im bestehenden Tab Auftragsbearbeitung. Standard aus.
- Menü **Zeitplan** nur bei Hauptswitch, Baustein und Recht.
- Noch keine neue Tabelle, noch kein Balken.
- Selftest: `php bin/zeitplan-gt1-selftest.php`. Baustein aus = Menü fehlt; an ohne Recht = kein Zugriff.
- Erledigt. Noch keine Übersicht.

### GT2 — Schema

- Migration `191_order_job_schedule.sql`: `start_date` am Kopf, Schritte, Abhängigkeiten.
- Kein Backfill. Leerer Beginn bleibt leer.
- Noch keine Seite.
- Selftest: `php bin/zeitplan-gt2-selftest.php`.
- Erledigt. Noch keine Übersicht.

### GT3 — Balken lesen und setzen

- Service: wirksame Frist, Beginn, Balken oder Marke, Hinweistexte aus E5.
- Am Vorgang Beginn und eigene Frist setzen. Ereignis `schedule`.
- `delivery_date` und `document_status` unverändert.
- Selftest: `php bin/zeitplan-gt3-selftest.php`. Leerer Beginn erfindet kein Datum; eigene Frist schlägt `delivery_date`.
- Übersicht mit mehreren Vorgängen folgt in GT4.

### GT4 — Übersicht

- Seite Zeitplan: Tabelle und Balken, Filter, Grenze 200.
- Partial nur eigene Verantwortung, full alle Vorgänge (E2).
- UI-Katalog, `.dg-gantt`, Guard.
- Selftest: `php bin/zeitplan-gt4-selftest.php`. Tabelle und Balken, Filter, Grenze 200, Partial nur eigene Verantwortung.
- Erledigt. Schritte folgen in GT5.

### GT5 — Schritte

- Schritte anlegen, Datum setzen, fertig und wieder öffnen.
- Balken am einzelnen Vorgang.
- Ende vor Beginn ablehnen.
- Selftest: `php bin/zeitplan-gt5-selftest.php`. Ohne Diagrammpflicht.
- Erledigt. Noch keine Abhängigkeit.

### GT6 — Abhängigkeit

- Kante Ende vor Anfang im selben Vorgang.
- Kreis, fremder Vorgang und Selbstbezug ablehnen.
- Kante nur, wenn beide Schritte Beginn und Ende haben. Sonst ablehnen und den fehlenden Schritt nennen.
- Nachfolger mit Beginn am oder vor dem Ende des Vorgängers: Speichern der Kante ablehnen und beide Daten nennen. Kein stilles Verschieben.
- Selftest: `php bin/zeitplan-gt6-selftest.php`. Kreis A→B→A wird abgelehnt.
- Erledigt. Marken folgen in GT7.

### GT7 — Marken

- Meilenstein und Einsatz nur lesen, Regeln E8 und E9.
- Klick führt zum bestehenden Meilenstein bzw. zum Kalendertermin.
- Kein Termin neu anlegen aus dem Zeitplan.
- Selftest: `php bin/zeitplan-gt7-selftest.php`. Baustein aus blendet die Marke. Ein offener Meilenstein erfindet keinen Tag; der Tag kommt vom Erreichen. Einsatz liegt auf dem Kalendertag des bestehenden Termins.
- Erledigt. AB15a und AB17 liefern die Daten. Verschieben folgt in GT8.

### GT8 — Verschieben

- Vorgangsbalken und Schrittbalken verschieben, erst nach Bestätigung der neuen Tage. War nur eine Marke ohne Beginn gesetzt, setzt die Bestätigung Beginn und Frist.
- Dieselben Prüfungen wie GT3 und GT6. Eine Kante, die danach brechen würde, lehnt das Verschieben ab.
- Hinweis, wenn die verantwortliche Person am neuen Tag abwesend ist. Speichern bleibt erlaubt.
- Selftest: `php bin/zeitplan-gt8-selftest.php`. Verschieben ändert weder `document_status` noch `delivery_date` und bucht nicht. Ohne Bestätigung bleiben die Tage. Eine Marke ohne Beginn setzt Beginn und Frist. Eine brechende Kante wird abgelehnt. Abwesenheit ist ein Hinweis.
- Erledigt.

### GT9 — Closeout

- Plan-Haken, `TODOS.md`, kurze Smoke-Liste für den Menschen auf Dev.
- Kein Ausrollen in dieser ID, außer der Mensch das Ausrollen gesondert verlangt.
- Kein Feature-PHP.
- Erledigt. Alle Statuszeilen `[x]`. Migration `191` und die Selftests GT1–GT8 liegen im Baum. Smoke Mensch bleibt die Liste unten; Abnahme nach dem Hochladen auf Dev `ganz-om.de`.

---

## Smoke Mensch (nach GT9, Dev)

Dev ist `ganz-om.de`. Die Abnahme macht der Mensch nach dem Hochladen. Offline-Selftests ersetzen diese Stichprobe nicht.

1. Baustein aus: Menü Zeitplan fehlt, Aufträge wie zuvor.
2. Baustein an: Übersicht zeigt Vorgänge. Ohne Beginn steht die Marke und der Hinweis.
3. Schritt mit Ende vor Beginn wird abgelehnt.
4. Kreis aus zwei Abhängigkeiten wird abgelehnt.
5. Balken verschieben und bestätigen: Frist am Kopf neu, Lieferdatum am Beleg gleich, Belegstatus gleich.
6. Nutzer ohne Recht auf Auftragsbearbeitung sieht den Zeitplan nicht.
7. Baustein aus und wieder an: Schritte und Kanten sind wieder da.
8. Meilenstein oder Einsatz erscheint nur, wenn der jeweilige Baustein an ist.

---

## Abgrenzung

| Frage | Antwort in diesem Plan |
|-------|-------------------------|
| Ändert der Zeitplan die Buchführung? | Nein. |
| Ist die Balkenfrist das Leistungsdatum der Rechnung? | Nein. Sie plant die Bearbeitung. Das Belegdatum bleibt am Beleg. |
| Verschiebt eine Abhängigkeit spätere Schritte von selbst? | Nein. Die Kante wird abgelehnt, bis die Daten passen. |
| Plant der Zeitplan Personen oder Maschinen automatisch? | Nein. Abwesenheit ist ein Hinweis. |
| Sieht der Kunde den Zeitplan? | Nein. Kundenstand bleibt AB19, ohne Balken. |
| Was bleibt für einen späteren Auftrag? | Abhängigkeit zwischen Aufträgen, weitere Kantenarten, Abstand in Tagen, kritisches Pfadbild, Basisplan, Druck, Stundenachse, Maschinenzeile. |

---

## Später, nicht diese Welle

Ein Folgeauftrag darf die Punkte aus der letzten Zeile aufnehmen. Er beginnt mit einem eigenen Plan. Diese Serie endet mit GT9.
