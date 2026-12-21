# Auftragsbearbeitung — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Ziel: operative Bearbeitung **auf der bestehenden Belegkette**, schaltbare Bausteine, am Ende **Auftragsergebnis**.  
> Belegkette: [`BUCHHALTUNG-BELEGKETTE.md`](BUCHHALTUNG-BELEGKETTE.md) · Lager: [`LAGER-EINKAUF-RESERVIERUNG-PLAN.md`](LAGER-EINKAUF-RESERVIERUNG-PLAN.md) · Rezeptur: [`REZEPTUR-MODUL.md`](REZEPTUR-MODUL.md) · Fließlinie: [`FLIESSLINIE-REST-PLAN.md`](FLIESSLINIE-REST-PLAN.md).  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md) · Guard `php bin/ui-form-spacing-selftest.php`.  
> **Nicht** diese Serie: neues zweites Auftragsprodukt · stilles Buchen · MES/SPS · Scrum · Gantt (eigener Plan [`GANTT-REST-PLAN.md`](GANTT-REST-PLAN.md)) · Kundenlogin · Branchen-Sondercode · DATEV/ELSTER ändern.

Stand: **2026-12-21** — **AB0 ✅** Plan. **AB0b ✅** Plan tokenarm nachgezogen. **AB0c ✅** Katalog der Bearbeitungsstände geplant. **AB0d ✅** Abnahmekriterien je Durchgang geplant. **AB1a ✅** Schalter und Bausteine. **AB1b ✅** Recht `auftragsbearbeitung`. **AB1c ✅** Menü und Zugang. **AB2 ✅** Schema `176_order_jobs.sql`. **AB3 ✅** Kopf aus der Kette. **AB4 ✅** Liste. **AB5 ✅** Akte. **AB6 ✅** Stand und Historie. **AB7a ✅** Board-Seite und Spalten. **AB7b ✅** Standwechsel an der Karte. **AB7c ✅** Katalog der Stände in den Einstellungen. **AB7d ✅** Liste, Akte und Board lesen den Katalog. **AB7e ✅** Wechsel und Abschluss über die Rolle. **AB8a ✅** Überfällig in der Liste. **AB8b ✅** Hinweis im Handlungsbedarf. **AB9 ✅** Umsatz am Vorgang. **AB10a ✅** Übersicht der Auswertung. **AB10b ✅** CSV der Auswertung. **AB10 ✅**. **AB11a ✅** Kalkulationssatz. **AB11b ✅** Stunden am Vorgang, Migration `177_order_job_time.sql`. **AB11 ✅**. **AB0e ✅** Einsatzmittel aus dem Team-Inventar geplant. **AB12 ✅** Material am Vorgang, Migration `178_order_job_material.sql`. **AB12b ✅** Einsatzmittel am Vorgang, Migration `179_order_job_equipment.sql`. **AB13a ✅** Ergebnis mit Kosten. **AB13b ✅** Snapshot bei Abschluss, Migration `180_order_job_snapshots.sql`. **AB13 ✅**. **AB14 ✅** Pipeline der Angebote. **AB15a ✅** Einsatz am Terminkalender. **AB15b ✅** Abwesenheitshinweis. **AB16a ✅** Pflichtkriterien je Stand in den Einstellungen. **AB16b ✅** Schema `181_order_job_acceptance.sql`. **AB16c ✅** Kriterien am Durchgang. **AB16d ✅** Fotonachweis und Erfüllung. **AB16e ✅** Wechsel gesperrt bei offener Pflicht. **AB17 ✅** Meilensteine, Migration `182_order_job_milestones.sql`. **AB18a ✅** Arbeitsplatz und Belegung lesen. **AB18b ✅** Rezeptur-Snapshot lesen. **AB18c ✅** Linienstatus lesen. **AB18 ✅**. **AB19a ✅** Token, Migration `183_order_job_customer_tokens.sql`. **AB19b ✅** öffentliche Seite Kundenstand. **AB19 ✅**. **AB20 ✅** Closeout. Serie **AB0–AB20 ✅**. Smoke Mensch auf Dev nach dem Hochladen, Liste in diesem Plan. Kein Ausrollen in AB20. Aktueller Produktvorrang bleibt Cutover.

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Eine ID** | Ein Chat baut nur die Mini-ID aus dem Prompt. |
| **Ganzen Plan lesen** | Fachziel, Regeln, Entscheidungen, Welle, eigene ID. Andere Prompts nicht ausführen. |
| **Nur genannte Dateien** | Öffnen und ändern nur die Dateien der Mini-ID. Kein Durchsuchen aller Views. |
| **Benannter Selftest** | Jede Code-ID nennt `php bin/auftragsbearbeitung-<id>-selftest.php`. UI zusätzlich den Guard. |
| **Kein Vorgriff** | Keine Tabelle, Seite oder Baustein einer späteren ID. |
| **Eltern-ID** | `AB1`, `AB7`, `AB8`, `AB10`, `AB11`, `AB13`, `AB15`, `AB16`, `AB18`, `AB19` sind fertig, wenn alle Teil-IDs `[x]` sind. Zu `AB7` gehören `AB7a` bis `AB7e`. Zu `AB16` gehören `AB16a` bis `AB16e`. Der Chat führt die Teil-ID aus. |

Token: 🟢 Docs · 🟡 Service/UI · 🔴 Rechte, Snapshot, Export, öffentliche Seite

---

## Fachziel (eine Story)

Die Belegkette bleibt der kaufmännische und steuerliche Vorgang: Angebot, Auftrag, Auftragsbestätigung, Lieferschein, Abschlag, Rechnung, Schlussrechnung, Gutschrift. `document_status` bleibt Entwurf, Versendet, Angenommen, Abgerechnet, Storniert, Abgelaufen.

Daneben entsteht die **Bearbeitung**: wer den Vorgang führt, bis wann, in welchem Arbeitsschritt, mit welchen Stunden, welchem Material und welchem Ergebnis.

Drei Sichten auf **denselben** Vorgang:

| Sicht | Für wen |
|-------|---------|
| Liste | Büro, Filter, Export |
| Board | täglicher Stand im Team |
| Kalender | Einsatz und Termin, nur wenn der Baustein an ist |

Am Schluss sieht die berechtigte Person Umsatz, Material, Mannstunden, Kosten und **Auftragsergebnis**. Die Zahlen sind Nachkalkulation. Sie buchen nicht still und ersetzen weder EÜR noch UStVA.

Instanzen schalten Bausteine unter **Einstellungen → Organisation → Auftragsbearbeitung**. Ausgeschaltete Bausteine erscheinen weder im Menü noch in Masken. Ein kleiner Dienstleister und ein Betrieb mit Lager oder Fertigung nutzen denselben Kern.

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt ausführen.
2. Den **ganzen** Plan lesen. Andere IDs nicht bauen. Nur die Dateien der eigenen Mini-ID öffnen.
3. Anker bleibt `dg_vouchers` und die Kette über `parent_voucher_id`. Kein paralleles Auftragsprodukt.
4. `document_status` und Bearbeitungsstand sind **zwei** Felder. Ein Kartenwechsel ändert keinen Belegstatus und keine Buchung.
5. Angebot, Auftragsbestätigung und Lieferschein buchen weiter nicht. Rechnung, Abschlag, Schlussrechnung und Gutschrift buchen wie heute.
6. Nachkalkulation ist **informationspflichtig**. Kein Journal, kein Lagerabgang allein aus der Statistik.
7. Fehlende Kosten heißen „nicht erfasst“. Sie zählen nicht als 0 und erzeugen kein scheinbares Ergebnis.
8. Beim Abschluss wird ein **Snapshot** der Ergebniszahlen gespeichert. Spätere Preis- oder Satzänderungen schreiben ihn nicht um.
9. Kalkulationssatz Personal ist ein **Instanzsatz** in den Einstellungen. Einzelgehälter aus der Lohnabrechnung erscheinen nicht in der Auftragsmaske.
10. Kein Tenant-Hardcode, keine Secrets, keine Plan-Codes in der Endnutzer-UI. Texte kurz und deutsch.
11. UI nur Katalog-Klassen. Schalter und neue Seiten: Guard grün.
12. Reihenfolge innerhalb der Welle. Die nächste Welle startet erst, wenn die genannte Vorgänger-Welle steht.
13. Agent: Commit + PR, **nicht** mergen. Migration erst in der Mini-ID, die sie nennt. Nummer = nächste freie auf `master` (bei AB0b war `175` die letzte).
14. Neue Klasse in `src/autoload.php` eintragen, und nur in der Mini-ID, die die Klasse anlegt.
15. Seiten-Slug der Bearbeitung: `auftraege` Liste, `auftrag` Akte. Bestehender Einstieg `dienstleistungen-auftraege` bleibt die Belegliste.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | **Vorgang:** Bearbeitungskopf hängt an der Kette. Bevorzugt der Beleg `work_order`. Fehlt er, hängt der Kopf an der `order_confirmation`. Ein Angebot allein wird erst zum Bearbeitungsvorgang, wenn daraus Auftrag oder Auftragsbestätigung entsteht. Die Vertriebssicht darf Angebote vorher zeigen. |
| E2 | **Ein Kopf je Kette.** Folgebelege derselben Kette teilen denselben Kopf. Kein zweiter Kopf an Abschlag oder Rechnung. |
| E3 | **Schalter:** `SettingsStore`-Schlüssel `order_fulfillment`. Hauptswitch Standard **aus**. Bestehende Instanzen sehen nach dem Update keine neue Pflichtmaske. |
| E4 | **Kern** geht mit dem Hauptswitch an: Kopf, Liste, Akte, Bearbeitungsstand, Frist, Historie, Ergebnis-Grundlage. Weitere Bausteine einzeln dazu. |
| E5 | **Board** ist eine Sicht, kein zweiter Datenbestand. Spalten = Bearbeitungsstand. Die Instanz pflegt den Katalog der Stände unter Einstellungen → Organisation → Auftragsbearbeitung: Bezeichnung, Reihenfolge, sichtbar auf dem Board, eigener Stand dazu. Der Schlüssel bleibt nach dem Anlegen fest, damit Historie und Kopf denselben Stand behalten. |
| E6 | **Rechte:** neues Abteilungsmodul `auftragsbearbeitung` (none / partial / full). Ergebnis und Export nur mit vollem Recht oder Buchhaltung/Admin. Partial sieht Stand, eigene Zuweisung, Stunden; keine Marge. |
| E7 | **Menü:** bei eingeschaltetem Kern unter **Dienstleistungen** der Eintrag **Aufträge** auf die Bearbeitungsliste. Der bestehende Einstieg **Auftrag/Angebot** auf die Belegliste bleibt. |
| E8 | **Umsatz** im Ergebnis = Netto der **gebuchten** Verkaufsbelege der Kette (Abschlag, Rechnung, Schlussrechnung) minus gebuchte Kundengutschriften. Entwürfe, Angebote, Auftragsbestätigungen und Lieferscheine zählen nicht als Umsatz. |
| E9 | **Material Ist** = bewerteter Verbrauch, der dem Kopf zugeordnet ist (Lagerbewegung oder erfasste Menge × Preferred-EK zum Erfassungszeitpunkt). **Material Soll** = Positionen des Auftrags oder der Auftragsbestätigung × Preferred-EK, nur als Vergleich. Fehlt ein EK, zählt die Zeile als nicht erfasst. |
| E10 | **Mannstunden** = Summe der dem Kopf zugeordneten Zeiten. Bewertung = Stunden × Instanz-Kalkulationssatz. Satz 0 oder leer → Personalkosten „nicht erfasst“. |
| E11 | **Maschinenkosten** nur bei Baustein Fertigung und vorhandenem Satz aus dem Maschinenstamm. Sonst Position ausblenden, nicht mit 0 füllen. |
| E12 | **Auftragsergebnis** = Umsatz netto − Material Ist − Personalkosten − Maschinenkosten, und nur wenn jede einbezogene Kostenart erfasst ist. Anzeige-Name in der UI: **Auftragsergebnis**. Unterzeile: Nachkalkulation, keine Buchung. |
| E13 | **Kleinunternehmer / 0 % USt:** Netto wie auf dem Beleg. Die Statistik rechnet nicht selbst eine Steuer heraus. |
| E14 | **Soll- und Ist-Versteuerung** ändern die Auftragsstatistik nicht. Maßgeblich ist der gebuchte Belegnettobetrag. Hinweis in der Auswertung: betriebswirtschaftlich, nicht UStVA. |
| E15 | **Abschluss:** Bearbeitungsstand mit der Rolle Abschluss schreibt den Snapshot. Im Startkatalog ist das `closed`, und nur aus `done` oder `accepted`. Korrektur danach nur mit neuem Stand und neuem Snapshot-Ereignis; der alte Snapshot bleibt lesbar. |
| E16 | **Baustein aus:** vorhandene Daten bleiben in der Datenbank, die Oberfläche zeigt sie nicht. Wiedereinschalten zeigt den alten Stand. Kein stilles Löschen. |
| E17 | **Kundenstand** ist ein später Baustein: Link mit Token, nur freigegebener Stand und Termin. Keine internen Notizen, keine Kosten, kein Login. |
| E18 | **Nicht in dieser Serie:** Scrum-Sprints, Gantt (eigener Plan [`GANTT-REST-PLAN.md`](GANTT-REST-PLAN.md)), MES/SPS, automatische Disposition, Gehalt je Mitarbeiter in der Maske, stilles Buchen, eigener Shop-Auftrag. |
| E19 | **Zeitraum der Übersicht:** abgeschlossene Vorgänge nach `closed_at`. Offene Vorgänge zählen nicht in der Zeitraumsumme. Das Belegdatum bleibt die Buchhaltung. CSV folgt derselben Regel. Datum in der Datei ISO. |
| E20 | **Abnahme je Durchgang.** Ein Durchgang beginnt, wenn der Kopf in einen Bearbeitungsstand eintritt. Jeder Durchgang darf eigene Abnahmekriterien haben. Die Kriterien hängen am Bearbeitungskopf und am Durchgang, nicht an `document_status` und nicht als neue Belegart. |
| E21 | **Eigene Stände** sind Bearbeitung, kein Belegstatus und keine Buchung. Eine Bezeichnung wie Abrechnung, Reklamation oder Versandweg setzt weder `document_status` noch eine Rechnung, eine Reklamationsakte oder einen Lieferschein. Das bestehende Reklamationsmodul bleibt der Ort der Reklamation. |
| E22 | **Pflicht und Zusatz.** Unter Einstellungen → Organisation → Auftragsbearbeitung kann die Instanz je Bearbeitungsstand Pflichtkriterien hinterlegen, so viele wie nötig. Beim Eintritt in den Stand übernimmt der Durchgang diese Pflichtkriterien als Abschrift. Am Vorgang dürfen weitere Kriterien ergänzt werden, so viele wie nötig. Eine spätere Änderung der Vorlage schreibt einen schon begonnenen Durchgang nicht um. Fehlt eine Vorlage, startet der Durchgang ohne Pflichtkriterium. |
| E23 | **Fotonachweis.** Jedes Abnahmekriterium, Pflicht oder Zusatz, gilt erst als erfüllt, wenn mindestens ein Foto daran hängt. Person und Zeitpunkt stehen am Kriterium. Ein erfülltes Kriterium ohne Foto wird abgelehnt. Fotos liegen am Kopf, nicht in `VoucherFileStorage`. Erlaubt sind JPEG, PNG und WebP. Kein stilles Löschen. Eine Korrektur hängt ein weiteres Foto an; das alte bleibt lesbar. |
| E24 | **Wechsel und Pflicht.** Solange ein Pflichtkriterium des aktuellen Durchgangs offen ist oder ohne Foto bleibt, ist der Wechsel in einen anderen Stand gesperrt, außer zum Abbruch. Ein offenes Zusatzkriterium sperrt den Wechsel nicht. Board und Akte nutzen dieselbe Sperre. Der Wechsel ändert weiter keinen Belegstatus und bucht nicht. |
| E25 | **Sichtbarkeit.** Abnahmekriterien und Fotos sind intern. Der Kundenstand zeigt sie nicht. Baustein aus: gespeicherte Kriterien und Fotos bleiben, die Oberfläche zeigt sie nicht. |
| E26 | **Einsatzmittel.** Am Vorgang stehen die Mittel, die der Auftrag braucht und die danach wieder frei werden. Quelle ist das Team-Inventar `dg_team_assets`: Fahrzeug, Gerät, Sonstiges. Auch Werkzeug ohne Anlagenkarte gehört dazu. Das Anlagenbuch bleibt die Buchhaltung und ist nicht die Quelle. Kein zweiter Bestand. Verbrauch bleibt Material (E9). Die Zuordnung bucht nicht, ändert keinen Bestand und keine AfA. Überschneidung desselben Inventareintrags zeigt einen Hinweis und überschreibt die andere Zuordnung nicht. |

### Wellen

| Welle | IDs | Startet nach |
|-------|-----|----------------|
| 0 Plan | AB0, AB0b, AB0c, AB0d, AB0e | — |
| 1 Zugang | AB1a, AB1b, AB1c, AB2, AB3 | AB0b |
| 2 Kernsicht | AB4, AB5, AB6, AB8a, AB8b | Welle 1 |
| 3 Board | AB7a, AB7b, AB7c, AB7d, AB7e | AB6 |
| 4 Auswertung | AB9, AB10a, AB10b | AB5 |
| 5 Kosten | AB11a, AB11b, AB12, AB12b, AB13a, AB13b | AB9 |
| 6 Bausteine | AB14, AB15a, AB15b, AB16a, AB16b, AB16c, AB16d, AB16e, AB17, AB18a, AB18b, AB18c, AB19a, AB19b | Welle 2 |
| 7 Closeout | AB20 | AB19b |

Die Bausteine der Welle 6 sind untereinander unabhängig, soweit unten nichts anderes steht. AB15b braucht AB15a. AB19b braucht AB19a. AB18a–c brauchen den Baustein Fertigung, nicht einander. AB16a braucht den Standkatalog aus AB7c. AB16b braucht AB16a. AB16c braucht AB16b. AB16d braucht AB16c. AB16e braucht AB16d.

### Status

| ID | Status | Token | Selftest |
|----|--------|-------|----------|
| AB0 | [x] 2026-12-19 Plan + Verweis `TODOS.md` | 🟢 | — |
| AB0b | [x] 2026-12-19 Dateigrenze, Prompt, Selftest, Teil-IDs | 🟢 | — |
| AB0c | [x] 2026-12-20 Katalog der Bearbeitungsstände geplant | 🟢 | — |
| AB0d | [x] 2026-12-20 Abnahmekriterien je Durchgang geplant | 🟢 | — |
| AB0e | [x] 2026-12-20 Einsatzmittel am Vorgang geplant | 🟢 | — |
| AB1a | [x] 2026-12-19 Schalter und Bausteine | 🟡 | `bin/auftragsbearbeitung-ab1a-selftest.php` |
| AB1b | [x] 2026-12-20 Recht `auftragsbearbeitung` | 🔴 | `bin/auftragsbearbeitung-ab1b-selftest.php` |
| AB1c | [x] 2026-12-20 Menü und Zugang | 🟡 | `bin/auftragsbearbeitung-ab1c-selftest.php` |
| AB2 | [x] 2026-12-20 Schema Kopf + Ereignisse, Migration `176_order_jobs.sql` | 🟡 | `bin/auftragsbearbeitung-ab2-selftest.php` |
| AB3 | [x] 2026-12-20 Kopf aus Kette anlegen und lesen | 🟡 | `bin/auftragsbearbeitung-ab3-selftest.php` |
| AB4 | [x] 2026-12-20 Liste | 🟡 | `bin/auftragsbearbeitung-ab4-selftest.php` |
| AB5 | [x] 2026-12-20 Akte | 🟡 | `bin/auftragsbearbeitung-ab5-selftest.php` |
| AB6 | [x] 2026-12-20 Standwechsel + Historie | 🟡 | `bin/auftragsbearbeitung-ab6-selftest.php` |
| AB7a | [x] 2026-12-20 Board-Seite und Spalten | 🟡 | `bin/auftragsbearbeitung-ab7a-selftest.php` |
| AB7b | [x] 2026-12-20 Standwechsel an der Karte | 🟡 | `bin/auftragsbearbeitung-ab7b-selftest.php` |
| AB7c | [x] 2026-12-20 Katalog der Stände in den Einstellungen | 🟡 | `bin/auftragsbearbeitung-ab7c-selftest.php` |
| AB7d | [x] 2026-12-20 Liste, Akte und Board lesen den Katalog | 🟡 | `bin/auftragsbearbeitung-ab7d-selftest.php` |
| AB7e | [x] 2026-12-20 Wechsel und Abschluss über die Rolle des Standes | 🟡 | `bin/auftragsbearbeitung-ab7e-selftest.php` |
| AB8a | [x] 2026-12-20 Überfällig in der Liste | 🟡 | `bin/auftragsbearbeitung-ab8a-selftest.php` |
| AB8b | [x] 2026-12-20 Hinweis im Handlungsbedarf | 🟡 | `bin/auftragsbearbeitung-ab8b-selftest.php` |
| AB9 | [x] 2026-12-20 Ergebnis je Vorgang, zuerst Umsatz | 🟡 | `bin/auftragsbearbeitung-ab9-selftest.php` |
| AB10a | [x] 2026-12-20 Übersicht Auswertung | 🟡 | `bin/auftragsbearbeitung-ab10a-selftest.php` |
| AB10b | [x] 2026-12-20 CSV | 🔴 | `bin/auftragsbearbeitung-ab10b-selftest.php` |
| AB11a | [x] 2026-12-20 Kalkulationssatz | 🟡 | `bin/auftragsbearbeitung-ab11a-selftest.php` |
| AB11b | [x] 2026-12-20 Stunden am Vorgang, Migration `177_order_job_time.sql` | 🟡 | `bin/auftragsbearbeitung-ab11b-selftest.php` |
| AB12 | [x] 2026-12-20 Material am Vorgang, Migration `178_order_job_material.sql` | 🟡 | `bin/auftragsbearbeitung-ab12-selftest.php` |
| AB12b | [x] 2026-12-20 Einsatzmittel am Vorgang, Migration `179_order_job_equipment.sql` | 🟡 | `bin/auftragsbearbeitung-ab12b-selftest.php` |
| AB13a | [x] 2026-12-20 Ergebnis mit Kosten | 🟡 | `bin/auftragsbearbeitung-ab13a-selftest.php` |
| AB13b | [x] 2026-12-20 Snapshot bei Abschluss, Migration `180_order_job_snapshots.sql` | 🔴 | `bin/auftragsbearbeitung-ab13b-selftest.php` |
| AB14 | [x] 2026-12-20 Pipeline Angebote | 🟡 | `bin/auftragsbearbeitung-ab14-selftest.php` |
| AB15a | [x] 2026-12-20 Einsatz am Terminkalender | 🟡 | `bin/auftragsbearbeitung-ab15a-selftest.php` |
| AB15b | [x] 2026-12-20 Abwesenheitshinweis | 🟡 | `bin/auftragsbearbeitung-ab15b-selftest.php` |
| AB16a | [x] 2026-12-20 Pflichtkriterien je Stand in den Einstellungen | 🟡 | `bin/auftragsbearbeitung-ab16a-selftest.php` |
| AB16b | [x] 2026-12-20 Schema Durchgang, Kriterium, Foto, Migration `181_order_job_acceptance.sql` | 🟡 | `bin/auftragsbearbeitung-ab16b-selftest.php` |
| AB16c | [x] 2026-12-20 Kriterien am Durchgang, Pflicht und Zusatz | 🟡 | `bin/auftragsbearbeitung-ab16c-selftest.php` |
| AB16d | [x] 2026-12-21 Fotonachweis und Erfüllung | 🔴 | `bin/auftragsbearbeitung-ab16d-selftest.php` |
| AB16e | [x] 2026-12-21 Wechsel gesperrt bei offener Pflicht | 🟡 | `bin/auftragsbearbeitung-ab16e-selftest.php` |
| AB17 | [x] 2026-12-21 Meilensteine, nur Anzeige, Migration `182_order_job_milestones.sql` | 🟡 | `bin/auftragsbearbeitung-ab17-selftest.php` |
| AB18a | [x] 2026-12-21 Arbeitsplatz und Belegung lesen | 🟡 | `bin/auftragsbearbeitung-ab18a-selftest.php` |
| AB18b | [x] 2026-12-21 Rezeptur-Snapshot lesen | 🟡 | `bin/auftragsbearbeitung-ab18b-selftest.php` |
| AB18c | [x] 2026-12-21 Linienstatus lesen | 🟡 | `bin/auftragsbearbeitung-ab18c-selftest.php` |
| AB19a | [x] 2026-12-21 Token anlegen, Ablauf, Widerruf, Migration `183_order_job_customer_tokens.sql` | 🔴 | `bin/auftragsbearbeitung-ab19a-selftest.php` |
| AB19b | [x] 2026-12-21 Öffentliche Seite Kundenstand | 🔴 | `bin/auftragsbearbeitung-ab19b-selftest.php` |
| AB20 | [x] 2026-12-21 Closeout Docs + Smoke-Checkliste Mensch | 🟢 | — |

Serie geschlossen. Smoke Mensch auf Dev nach dem Hochladen, Liste unten.

---

## Prompt-Aufbau (verbindlich)

1. Git aktualisieren (`git fetch` / `git pull` auf `master`).
2. Plan `docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md` lesen: Fachziel, Regeln, Entscheidungen, eigene Welle, eigene Mini-ID. Danach **nur** diese Mini-ID.
3. Nur die Dateien dieser Mini-ID ändern.
4. Testen: genannter Selftest und, bei UI, Guard `php bin/ui-form-spacing-selftest.php`.
5. Plan-Statushaken `[x]` setzen. Eltern-ID in `TODOS.md` nur nachziehen, wenn alle Teil-IDs fertig sind.
6. Commit, Push, Pull-Request. **Nicht mergen.**

Chat-Vorlage:

```text
Auftragsbearbeitung AB1a laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md. Nur diese Mini-ID.
```

---

## Bausteine (Einstellungen)

Hauptswitch aus: kein Menü, keine neue Seite, Belegkette unverändert.

| Baustein | Schlüssel | Standard wenn Kern an | Inhalt |
|----------|-----------|------------------------|--------|
| Kern | `core` | an, mit dem Hauptswitch | Liste, Akte, Stand, Frist, Historie |
| Board | `board` | aus | Spalten aus dem Standkatalog, Karte, sichtbare Spalten |
| Auswertung | `stats` | an | Ergebnis am Vorgang, Übersicht, CSV |
| Vertrieb | `pipeline` | aus | Angebote vor dem Auftrag: offen, nachfassen, angenommen, abgelaufen |
| Einsatz | `dispatch` | aus | Termin, Person, Bezug zum Kopf; Kalender bleibt Quelle der Termine |
| Zeit und Material | `time_material` | aus | Stunden und Verbrauch am Kopf |
| Einsatzmittel | `equipment` | aus | Fahrzeug, Gerät und Sonstiges aus dem Team-Inventar am Kopf |
| Checkliste | `checklist` | aus | Abnahmekriterien je Durchgang, Pflicht aus den Einstellungen, Zusatz am Vorgang, Fotonachweis |
| Meilensteine | `milestones` | aus | Leistungsstand neben Abschlag und Schlussrechnung, ohne neue Belegart |
| Fertigung | `production` | aus | Lesen von Arbeitsplatz, Rezeptur-Snapshot, Linienstatus; kein MES |
| Kundenstand | `customer_status` | aus | Token-Link, nur freigegebene Felder |

Hinweistexte in den Einstellungen beschreiben den Nutzen, nicht eine Branche. Beispiel: „Board, wenn mehrere Aufträge parallel laufen.“

Abhängigkeit: Zeit und Material, Einsatzmittel, Checkliste, Einsatz, Fertigung, Meilensteine und Kundenstand brauchen den Kern. Auswertung braucht den Kern. Volle Kostenzeilen brauchen Zeit und Material; ohne diesen Baustein zeigt die Auswertung Umsatz und „Kosten nicht erfasst“. Einsatzmittel sind keine Kostenzeile.

---

## Methoden — was gebaut wird

| Methode | Baustein | Stufe |
|---------|----------|-------|
| Liste und Filter | Kern | AB4 |
| Auftragstasche | Kern | AB5 |
| Fristen und Überfälligkeit | Kern | AB8a, AB8b |
| Kanban / Board | Board | AB7a, AB7b, AB7c, AB7d, AB7e |
| Pipeline | Vertrieb | AB14 |
| Dispositionskalender | Einsatz | AB15a, AB15b |
| Zeit und Material | Zeit und Material | AB11a, AB11b, AB12 |
| Einsatzmittel | Einsatzmittel | AB12b |
| Checkliste und Abnahme | Checkliste | AB16a, AB16b, AB16c, AB16d, AB16e |
| Meilensteine | Meilensteine | AB17 |
| Kapazität, Maschine, Linie | Fertigung | AB18a, AB18b, AB18c, nur lesen und verknüpfen |
| Kundenstand | Kundenstand | AB19a, AB19b |
| Statistik und Auftragsergebnis | Auswertung | AB9, AB10a, AB10b, mit Kosten AB13a, AB13b |
| Gantt | Zeitplan | eigener Plan [`GANTT-REST-PLAN.md`](GANTT-REST-PLAN.md), Serie GT* |
| Scrum | — | nicht vorgesehen |
| Pull über die ganze Fabrik | — | bleibt die bestehende Fließlinie; AB18c zeigt nur den Bezug |

---

## Bearbeitungsstand

Getrennt von `document_status`. Der Startkatalog ist die Vorgabe, bis die Instanz ihn pflegt:

| Schlüssel | Sichtbar | Rolle |
|-----------|----------|-------|
| `new` | Neu | Start |
| `planned` | Geplant | Offen |
| `ready` | Bereit | Offen |
| `in_progress` | In Arbeit | Offen |
| `waiting` | Wartet | Offen |
| `done` | Fertig | Abschlussfähig |
| `accepted` | Abgenommen | Abschlussfähig |
| `closed` | Abgeschlossen | Abschluss |
| `cancelled` | Abgebrochen | Abbruch |

Wechsel schreibt ein Ereignis: wer, wann, von, nach. Kein Löschen der Historie. Abschluss nur aus einem abschlussfähigen Stand. Im Startkatalog heißt das `closed` nur aus `done` oder `accepted`. Abbruch beendet die Bearbeitung; der Belegstatus bleibt Sache der Belegkette.

Die Instanz pflegt den Katalog unter **Einstellungen → Organisation → Auftragsbearbeitung**. Pflege heißt: Bezeichnung ändern, Reihenfolge ändern, auf dem Board ein- oder ausblenden, eigenen Stand anlegen. Beispiele für eigene Stände sind Abrechnung, Reklamation oder Versandweg. Sie sind keine Vorgabe und kein Branchenkatalog.

Regeln des Katalogs:

- Genau ein Start, ein Abschluss und ein Abbruch. Diese drei Schlüssel bleiben. Ihre Bezeichnung darf sich ändern.
- Ein eigener Stand bekommt einen Schlüssel aus der Bezeichnung. Nach dem Speichern bleibt der Schlüssel.
- Ein Stand, der an einem Kopf oder in der Historie vorkommt, wird ausgeblendet und nicht gelöscht. Der Schlüssel wird nicht neu vergeben.
- Ausgeblendet heißt nicht gelöscht. Ein Vorgang in einer ausgeblendeten Spalte bleibt in der Liste sichtbar.
- Die neun Startstände behalten die Wechsel aus AB6. Ein eigener offener Stand ist von jedem nicht beendeten Stand erreichbar und darf zu jedem nicht beendeten Stand und zum Abbruch. Zum Abschluss darf er nur, wenn er abschlussfähig ist.
- Speicherung des Katalogs im bestehenden Schlüssel `order_fulfillment`. Keine neue Tabelle. `board_columns` aus AB7a bleibt die Sichtbarkeit, bis AB7c den Katalog schreibt.

---

## Abnahmekriterien

Baustein Checkliste. Sichtbarer Name in der Oberfläche: **Abnahme**. Kein Plan-Code.

Ein **Schritt** ist der Bearbeitungsstand. Ein **Durchgang** ist der Eintritt des Kopfes in diesen Stand. Derselbe Stand kann später erneut ein Durchgang werden. Der frühere Durchgang bleibt lesbar.

| Quelle | Wo | Wirkung |
|--------|----|---------|
| Pflichtkriterium | Einstellungen, je Stand, beliebig viele | Beim Eintritt Abschrift am Durchgang. Muss mit Foto erfüllt sein, bevor der Stand verlassen wird. Abbruch bleibt möglich. |
| Zusatzkriterium | am Vorgang, beliebig viele | Optional. Einmal angelegt, gilt dieselbe Fotopflicht. Offen gelassen sperrt den Wechsel nicht. |

Regeln:

- Ein Kriterium hat eine kurze Bezeichnung. Die Instanz formuliert sie selbst. Kein Branchenkatalog und kein festes Pflichtset im Kern.
- Ohne Pflichtvorlage und ohne Zusatz startet der Durchgang leer. Dann verlangt dieser Durchgang kein Foto.
- Sobald ein Kriterium existiert, ist der Fotonachweis Pflicht (E23).
- Pflichtkriterien eines Durchgangs lassen sich am Vorgang nicht entfernen. Zusatzkriterien dürfen ergänzt werden, solange der Durchgang der aktuelle ist.
- Rückkehr in denselben Stand beginnt einen neuen Durchgang mit der dann gültigen Pflichtvorlage.
- Fotos: JPEG, PNG, WebP, höchstens 25 MB je Datei. Ablage der Instanz unter dem Kopf, getrennt von Belegoriginalen.
- Partial mit Zuweisung darf Kriterien des eigenen Vorgangs erfüllen und Fotos anhängen. Ohne Recht kein Zugriff. Ergebnisrecht ist dafür nicht nötig.
- Die Abnahme bucht nicht, ändert `document_status` nicht und ersetzt weder Lieferschein noch Abnahmeprotokoll der Belegkette.

---

## Ist (Anker — nicht neu bauen)

| Baustein | Stand | Nutzen |
|----------|--------|--------|
| Belegkette, `document_kind`, `parent_voucher_id` | ✅ `055` | Vorgang und Folgebelege |
| `document_status` | ✅ `056` / `VoucherDocumentStatus` | kaufmännischer Stand |
| Belegliste, Handlungsbedarf, Fokus Dienstleistungen | ✅ `VoucherBelegeBoard` | Büro-Einstieg bleibt |
| Interner Auftrag `work_order` | ✅ | bevorzugter Kopf der Bearbeitung |
| Netto, Brutto, Steuer am Beleg | ✅ `dg_vouchers` | Umsatzquelle |
| Liefer- oder Leistungsdatum `delivery_date` | ✅ | Frist, solange kein eigenes Fälligkeitsdatum gesetzt ist |
| Preferred-EK | ✅ `DepositMaterialCostService` / Einkaufsquellen | Materialbewertung |
| Lager, Reservierung, Lieferschein | ✅ | Bestand lesen; Abgang bleibt am Lieferschein |
| Team-Inventar | ✅ `dg_team_assets` | AB12b ordnet vorhandene Einträge dem Kopf zu. Anlagenbuch bleibt die Buchhaltung |
| Zeiterfassung | ✅ Stempel, kein Auftragsbezug | AB11b ordnet Stunden dem Kopf zu, Stempel-Log bleibt |
| Terminkalender, Arbeitsplan, Abwesenheiten | ✅ `BookingRepository` | AB15a verknüpft, baut keinen zweiten Kalender |
| Rezeptur, Maschinen, Snapshots | ✅ `MachinePlanningRepository`, `RecipeSnapshotRepository` | AB18a und AB18b lesen |
| Fließlinie | ✅ `ProductionLineStatusService` | AB18c zeigt Bezug, ändert keine Linienregeln |
| Reklamation mit Belegbezug | ✅ | Akte verlinkt, baut die Reklamation nicht neu |
| Kontakt-Akte | ✅ | Vorgang verlinkt Kontakt, Mails, Belege |
| Einstellungen, `SettingsStore`, `SettingsRegistry` | ✅ | Schalter |
| Abteilungsrechte `DepartmentAccess` | ✅ | neues Modulrecht in AB1b |
| Letzte Migration auf `master` bei AB0b | ✅ `175_fixed_assets.sql` | nächste Nummer in der bauenden ID prüfen |

---

## Speichermodell (AB2 — Migration `176_order_jobs.sql`)

Namen sind Vorgabe. Spalten der späteren Tabellen dürfen in der bauenden Mini-ID nur enger werden, wenn der Plan das dort nachzieht.

**`dg_order_jobs`** — AB2, Migration `176_order_jobs.sql`

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `root_voucher_id` | Kopf der Kette, unique. Löschen des Belegs ist gesperrt, solange der Kopf existiert |
| `contact_id` | Kunde, aus dem Beleg, optional |
| `fulfillment_status` | Bearbeitungsstand, Start `new` |
| `owner_user_id` | verantwortlich, optional |
| `due_date` | Frist, optional; leer = `delivery_date` des Kopfbelegs |
| `title` | kurze Bezeichnung, leer = Belegbeschreibung |
| `closed_at` | Abschlusszeitpunkt |
| `created_at` / `updated_at` / `created_by` | Anlage |

**`dg_order_job_events`** — AB2, dieselbe Migration

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `job_id` | Kopf. Löschen des Kopfes ist gesperrt, solange eine Ereigniszeile existiert |
| `kind` | `status`, `assignment`, `due_date`, `title`, `note`. Später `schedule` und `step` |
| `from_value` / `to_value` | vorher und nachher, leer erlaubt |
| `note` | freier Text, leer erlaubt |
| `created_at` / `created_by` | wer und wann |

Unveränderlich: kein `updated_at`. Kein DELETE aus der UI. Kein Backfill.

**`dg_order_job_time`** — AB11b, Migration `177_order_job_time.sql`

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `job_id` | Kopf. Löschen des Kopfes ist gesperrt, solange eine Stundenzeile existiert |
| `contact_id` | Person der Zeiterfassung |
| `work_date` | Datum der Zuordnung |
| `minutes` | Minuten, ganze Zahl |
| `note` | freier Text, leer erlaubt |
| `time_clock_event_id` | optionaler Bezug auf ein Stempelereignis. Der Stempel selbst bleibt unverändert |
| `created_at` / `created_by` | wer und wann |

Bewertung nicht in dieser Zeile speichern; der Snapshot hält den Satz. Kein Backfill.

**`dg_order_job_material`** — AB12, Migration `178_order_job_material.sql`

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `job_id` | Kopf. Löschen des Kopfes ist gesperrt, solange eine Materialzeile existiert |
| `article_id` | Artikel |
| `quantity` | Menge |
| `unit_cost` | Preferred-EK zum Speichern. Leer, wenn kein EK da ist |
| `source` | `stock` oder `manual` |
| `stock_movement_id` | optionaler Bezug auf eine vorhandene Lagerbewegung. Die Bewegung selbst bleibt unverändert |
| `created_at` / `created_by` | wer und wann |

Kein zweiter Bestand. Kein Backfill. Kein Lagerabgang aus der Maske.

**`dg_order_job_equipment`** — AB12b, Migration `179_order_job_equipment.sql`

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `job_id` | Kopf. Löschen des Kopfes ist gesperrt, solange eine Einsatzmittelzeile existiert |
| `team_asset_id` | Eintrag im Team-Inventar. Die Inventarnummer bleibt, solange eine Auftragszeile darauf zeigt |
| `start_date` | Beginn |
| `end_date` | Ende. Leer, solange zugeordnet. Freigeben setzt das Ende |
| `note` | freier Text, leer erlaubt |
| `created_at` / `created_by` | wer und wann |

Kein zweiter Bestand. Keine Bewertung in der Zeile. Kein Backfill.

**`dg_order_job_snapshots`** — AB13b, Migration `180_order_job_snapshots.sql`

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `job_id` | Kopf. Löschen des Kopfes ist gesperrt, solange ein Snapshot existiert |
| `revenue_net` | Umsatz netto zum Abschluss |
| `material_amount` | Material. Leer, wenn nicht erfasst |
| `hours` | Stunden |
| `labor_amount` | Personalkosten. Leer, wenn nicht erfasst |
| `machine_amount` | Maschinenkosten. Leer, wenn die Position fehlt oder nicht erfasst ist |
| `result_amount` | Auftragsergebnis. Leer, wenn nicht vollständig |
| `labor_rate` | Kalkulationssatz zum Abschluss. Leer, wenn keiner galt |
| `lines_json` | JSON der Beleg-, Material-, Stunden- und Maschinzeilen |
| `created_at` / `created_by` | Zeitpunkt und Person |

Nur anhängen. Kein `updated_at`. Kein Backfill. Fehlende Kosten bleiben leer und zählen nicht als 0.

**`dg_order_job_passages`** — AB16b, Migration `181_order_job_acceptance.sql`

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `job_id` | Kopf. Löschen des Kopfes ist gesperrt, solange ein Durchgang existiert |
| `fulfillment_status` | Bearbeitungsstand des Eintritts |
| `started_at` | Beginn |
| `ended_at` | Ende. Leer, solange der Durchgang aktuell ist |
| `created_at` / `created_by` | wer und wann |

Ein neuer Eintritt in denselben Stand ist ein neuer Durchgang. Der alte Durchgang bleibt. Kein Backfill.

**`dg_order_job_acceptance_items`** — AB16b, dieselbe Migration

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `passage_id` | Durchgang. Löschen des Durchgangs ist gesperrt, solange ein Kriterium existiert |
| `label` | Bezeichnung, Abschrift oder Zusatz |
| `is_required` | Pflicht ja/nein |
| `origin` | `template` oder `manual` |
| `is_fulfilled` | erfüllt ja/nein |
| `fulfilled_by` / `fulfilled_at` | Person und Zeitpunkt. Leer, solange offen |
| `created_at` / `created_by` | wer und wann |

Pflichtzeilen sind die Abschrift der Vorlage zum Eintritt. Kein Backfill.

**`dg_order_job_acceptance_photos`** — AB16b, dieselbe Migration

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `item_id` | Kriterium. Löschen des Kriteriums ist gesperrt, solange ein Foto existiert |
| `original_name` | Dateiname |
| `stored_path` | gespeicherter Pfad am Kopf, nicht in der Belegablage |
| `created_at` / `created_by` | Person und Zeitpunkt |

Nur anhängen. Kein `updated_at`. Kein DELETE aus der UI. Kein Backfill.

**`dg_order_job_milestones`** — AB17, Migration `182_order_job_milestones.sql`

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `job_id` | Kopf. Löschen des Kopfes ist gesperrt, solange ein Meilenstein existiert |
| `label` | Bezeichnung |
| `is_reached` | erreicht ja/nein |
| `reached_at` / `reached_by` | Zeitpunkt und Person. Leer, solange offen |
| `created_at` / `created_by` | wer und wann |

Kein Beleg. Kein Backfill. Der erste Zeitpunkt bleibt.

**`dg_order_job_customer_tokens`** — AB19a

Kopf, Token-Hash, Ablauf, widerrufen. Klartext-Token nur einmal anzeigen, nicht in Logs.

Einstellungen `order_fulfillment`:

```text
enabled, modules{board, stats, pipeline, dispatch, time_material, equipment, checklist, milestones, production, customer_status},
labor_rate, board_columns[], status_catalog[], acceptance_templates[]
```

`labor_rate` erst ab AB11a in der Maske. `board_columns` erst ab AB7a. `status_catalog` erst ab AB7c. `acceptance_templates` erst ab AB16a. `equipment` erst ab AB12b. Vorher darf der Schlüssel fehlen.

Ein Eintrag in `acceptance_templates`: Schlüssel des Bearbeitungsstands, Bezeichnung des Kriteriums, Reihenfolge. Jeder Eintrag ist Pflicht für diesen Stand. Zusatzkriterien stehen nicht in den Einstellungen.

Ein Eintrag in `status_catalog`: Schlüssel, Bezeichnung, Reihenfolge, Rolle, auf dem Board sichtbar, ausgeblendet. Fehlt der Katalog, gilt der Startkatalog. Eine vorhandene Wahl `board_columns` wird beim ersten Lesen des Katalogs zur Sichtbarkeit.

---

## Ergebnis — Rechenweg

1. Kette vom Kopf über `parent_voucher_id` und Kinder sammeln.
2. Umsatz: gebuchte Belege der Arten Abschlag, Rechnung, Schlussrechnung, netto, minus gebuchte Kundengutschrift derselben Kette. Die Gutschrift hängt über `parent_voucher_id` am Verkaufsbeleg. Speichern lässt diesen Bezug stehen.
3. Material Ist: Summe `dg_order_job_material`. Ohne Baustein oder ohne Zeilen: nicht erfasst.
4. Stunden: Summe Minuten / 60. Personalkosten: Stunden × Satz, Satz aus Einstellung zum Zeitpunkt der Auswertung; im Snapshot der damals gültige Satz.
5. Maschine: nur Fertigung, Summe zugeordneter Stunden × vorhandener Maschinensatz. Keine Zuordnung: Position fehlt, Ergebnis trotzdem möglich, wenn Material und Personal erfasst sind. Sobald eine Maschinenzuordnung ohne Satz existiert: Maschinenkosten nicht erfasst.
6. Ergebnis nur bilden, wenn Umsatz bestimmbar ist **und** jede angezeigte Kostenart erfasst ist. Sonst Umsatz zeigen und Ergebnis „nicht vollständig“.
7. Übersicht: Zeitraum nach `closed_at` (E19), Kunde, Verantwortlicher. Dieselben Regeln wie die Einzelkarte.
8. CSV: eine Zeile je Vorgang, dieselben Spalten, ISO-Datum in der Datei. Sichtbare Liste folgt der späteren Datumsanzeige, sobald die gilt; bis dahin bestehendes CRM-Format.

Prüfpfad: von der Ergebniszeile zu Belegnummer, Materialzeile und Stundenzeile. Keine Zahl ohne Herkunft.

---

## Mini-IDs

Jede Code-ID legt ihren Selftest an. Der Selftest läuft ohne fremde Instanz-DB: Schema im Test oder reine Regelprüfung. UI-IDs prüfen zusätzlich Katalog-Klassen in der eigenen View.

### AB0 — Plan

Dieser Text. Kein Code. Erledigt.

### AB0b — Plan tokenarm

Dateigrenze, Prompt, Selftest und Teil-IDs. Kein Feature-PHP. Erledigt mit diesem Nachzug.

### AB0c — Plan Standkatalog

Bearbeitungsstände sind in den Einstellungen pflegbar. Mini-IDs AB7c, AB7d, AB7e. Kein Feature-PHP. Erledigt mit diesem Nachzug.

### AB0d — Plan Abnahme

Abnahmekriterien je Durchgang, Pflichtvorlage in den Einstellungen, Zusatz am Vorgang, Fotonachweis. Mini-IDs AB16a bis AB16e. Kein Feature-PHP. Erledigt mit diesem Nachzug.

### AB0e — Plan Einsatzmittel

Am Vorgang die benötigten Mittel aus dem Team-Inventar: Fahrzeug, Gerät, Sonstiges. Anlagenbuch bleibt die Buchhaltung. Mini-ID AB12b. Kein Feature-PHP. Erledigt mit diesem Nachzug.

### AB1a — Schalter und Bausteine

- Neu: `src/Settings/OrderFulfillmentSettings.php`, `views/settings/tab-order-fulfillment.php`, Selftest.
- Ändern: `src/Settings/SettingsRegistry.php`, `src/autoload.php`, `views/modules/einstellungen.php`, `index.php` nur POST `order_fulfillment_save` und Formulardaten.
- Tab Organisation → Auftragsbearbeitung. Hauptswitch Standard aus. Baustein-Haken. Kern folgt dem Hauptswitch.
- Noch kein Recht, kein Menü, keine Tabelle, keine Liste.
- Selftest: fehlender Schlüssel = aus; Speichern hält Bausteine; `labor_rate` fehlt.

### AB1b — Recht

- Ändern: `src/Department/DepartmentAccess.php` (`MODULE_LABELS`, `defaultModules`).
- `views/settings/tab-departments.php` liest `MODULE_LABELS` und braucht keine eigene Maske.
- Modul `auftragsbearbeitung`, Standard `none`. Admin bleibt `full` über `moduleLevel`.
- Noch kein Menü.
- Selftest: Standard `none`; unbekannter Schlüssel bleibt `none`; Admin `full`.

### AB1c — Menü und Zugang

- Ändern: `src/Menu/MenuRegistry.php` (`dienstleistungenSection`, `canAccess`, Kurztext), `index.php` Routing, `views/layout/app.php` nur wenn der aktive Menüpunkt es braucht.
- Neu: `views/modules/auftraege.php` als Zugangseite ohne Vorgangsliste. Satz: die Liste folgt.
- Menü **Aufträge** nur bei Switch und Recht. Ohne Switch oder ohne Recht: zurück, keine Teilmaske.
- Slug `dienstleistungen-auftraege` bleibt Auftrag/Angebot.
- Selftest: Switch aus = Menü fehlt; Switch an ohne Recht = kein Zugriff; Beleg-Einstieg unverändert.

### AB2 — Schema

- Neu: Migration `176_order_jobs.sql` für `dg_order_jobs` und `dg_order_job_events`, Selftest.
- Ändern: `src/Database/MigrationRunner.php` Heuristik und bekannte Migration.
- Unique auf `root_voucher_id`. Kein Backfill. Keine UI. Erledigt.

### AB3 — Kopf aus der Kette

- Neu: `src/Order/OrderJobRepository.php`, `src/Order/OrderJobService.php`, Selftest.
- Ändern: `src/autoload.php`.
- Kette finden, Kopf anlegen oder lesen. Wurzel nur `work_order` oder `order_confirmation`.
- Selftest mit zwei Ketten. Keine UI.

### AB4 — Liste

- Ändern: `views/modules/auftraege.php`, `index.php` nur Listendaten, `src/Order/OrderJobService.php` Liste.
- Spalten: Nummer, Kunde, Stand, Frist, verantwortlich. Filter Stand, eigene.
- Überfällig-Filter erst AB8a.
- UI-Katalog, Guard, Selftest. Erledigt.

### AB5 — Akte

- Neu: `views/modules/auftrag.php`, Selftest.
- Ändern: `index.php` Routing `auftrag`, `MenuRegistry::canAccess` für `auftrag`, Liste verlinkt die Akte.
- Kopf, Kette, Kontakt, Frist, verantwortlich. Links auf bestehende Belege. Kein zweites Belegformular.

### AB6 — Stand und Historie

- Ändern: `src/Order/OrderJobService.php`, `views/modules/auftrag.php`.
- Erlaubte Wechsel, Ereigniszeile, Anzeige der Historie.
- Selftest: Standwechsel bucht nicht und ändert `document_status` nicht. `closed` nur aus `done` oder `accepted`.
- Erledigt.

### AB7a — Board-Seite

- Neu: `views/modules/auftraege-board.php`, Selftest.
- Ändern: Menü oder Listenlink nur bei Baustein Board, `index.php`, Einstellungen `board_columns` im bestehenden Tab aus AB1a.
- Spalten aus Einstellungen. Noch kein Standwechsel.
- Die Schlüssel bleiben der Startkatalog. Pflege eigener Stände erst AB7c.

### AB7b — Karte verschieben

- Ändern: Board-View, `OrderJobService` derselbe Wechsel wie AB6.
- Wechsel per Button. Ziehen darf ergänzen, ist aber nicht der einzige Weg.
- Selftest: Kartenwechsel schreibt dasselbe Ereignis wie AB6 und lässt den Belegstatus.
- Noch der Startkatalog. Eigene Stände erst AB7c bis AB7e.
- Erledigt.

### AB7c — Katalog in den Einstellungen

- Ändern: `OrderFulfillmentSettings`, `views/settings/tab-order-fulfillment.php`, Selftest.
- Abschnitt Bearbeitungsstände: Bezeichnung, Reihenfolge, Board sichtbar, eigenen Stand anlegen, unbenutzten eigenen Stand entfernen, benutzten Stand nur ausblenden.
- Start, Abschluss und Abbruch bleiben. Schlüssel nach dem Anlegen fest.
- Fehlt `status_catalog`, Startkatalog. Vorhandenes `board_columns` wird zur Sichtbarkeit.
- Liste, Akte und Board lesen den Katalog erst ab AB7d. Noch kein neuer Wechsel.
- Erledigt.

### AB7d — Oberflächen lesen den Katalog

- Ändern: `OrderJobService` für die Bezeichnung, `views/modules/auftraege.php`, `views/modules/auftrag.php`, `views/modules/auftraege-board.php`.
- Liste, Filter, Akte, Historie und Board zeigen die Bezeichnung aus dem Katalog.
- Ausgeblendeter Stand bleibt in der Liste und in der Historie lesbar. Auf dem Board fehlt seine Spalte.
- Unbekannter gespeicherter Schlüssel bleibt sichtbar als unbekannter Stand. Kein stilles Umschreiben.
- Wechselregeln der eigenen Stände erst AB7e. AB7d zeigt den Stand. AB7e erlaubt den Wechsel.
- Erledigt.

### AB7e — Wechsel nach Rolle

- Ändern: `OrderJobService` Wechselregeln, Akte und Board nutzen denselben Wechsel wie AB6.
- Startkatalog behält die Wechsel aus AB6. Eigener Stand nach den Katalogregeln.
- Abschluss nur aus abschlussfähig. Abschluss setzt weiter `closed_at`. Snapshot bleibt AB13b.
- Überfällig, falls AB8a schon steht: offen ist jeder Stand, der weder abschlussfähig noch Abschluss noch Abbruch ist. Steht AB8a noch aus, schreibt AB8a dieselbe Regel.
- Selftest: eigener Stand wechselt und lässt `document_status`. Abschluss aus einem nicht abschlussfähigen Stand wird abgelehnt. Bezeichnung Abrechnung bucht nicht.
- Erledigt.

### AB8a — Überfällig in der Liste

- Ändern: `OrderJobService` Fristregel, `views/modules/auftraege.php`.
- Wirksame Frist = `due_date`, sonst `delivery_date` des Kopfbelegs.
- Überfällig: Frist vor heute und Stand weder abschlussfähig noch Abschluss noch Abbruch. Im Startkatalog sind das `done`, `accepted`, `closed` und `cancelled`. Steht der Katalog aus AB7c noch nicht, gelten diese vier Schlüssel.
- Selftest mit festem Heute. Keine Mail.
- Erledigt.

### AB8b — Handlungsbedarf

- Ändern: `src/Accounting/VoucherBelegeBoard.php`, `views/modules/buchhaltung-belege.php` nur den Hinweis.
- Hinweis nur bei Kern an. Keine automatische Mahnung.
- Selftest: Kern aus = kein neuer Hinweis.

### AB9 — Ergebnis Umsatz

- Neu: `src/Order/OrderJobResultService.php`, Selftest.
- Ändern: `src/autoload.php`, `views/modules/auftrag.php`.
- Karte nur Baustein Auswertung und volles Recht oder Buchhaltung/Admin.
- Umsatz nach E8. Kostenzeilen „nicht erfasst“.
- Selftest: Entwurf zählt nicht; Gutschrift mindert; Lieferschein zählt nicht.
- Erledigt.

### AB10a — Übersicht

- Neu: `views/modules/auftraege-auswertung.php`, Selftest.
- Ändern: Menü oder Link, `index.php`, `OrderJobResultService` Zeitraum nach E19.
- Nur volles Recht. Noch kein CSV.
- Selftest: offener Vorgang fehlt in der Summe; Summe der Zeilen = Übersicht.
- Erledigt.

### AB10b — CSV

- Ändern: Auswertungsseite, `index.php` Download, Selftest.
- Eine Zeile je Vorgang, ISO-Datum, dieselben Spalten wie die Übersicht.
- Nur volles Recht. Partial sieht keinen CSV-Knopf.

### AB11a — Kalkulationssatz

- Ändern: `OrderFulfillmentSettings`, Tab Auftragsbearbeitung, Selftest.
- Feld Kalkulationssatz. Leer erlaubt.
- Noch keine Stundenzeile.
- Erledigt.

### AB11b — Stunden

- Neu: Migration `177_order_job_time.sql` für `dg_order_job_time`, `OrderJobTimeService`, Selftest.
- Ändern: `MigrationRunner`, `src/autoload.php`, `index.php` Speichern, `views/modules/auftrag.php`.
- Baustein Zeit und Material. Satz leer: Stunden sichtbar, Personalkosten nicht erfasst.
- Stempeluhr bleibt unverändert. Zuordnung ist eine eigene Zeile.
- Erledigt.

### AB12 — Material

- Neu: Migration `178_order_job_material.sql` für `dg_order_job_material`, `OrderJobMaterialService`, Selftest.
- Ändern: `MigrationRunner`, `src/autoload.php`, `index.php` Speichern, Akte, Preferred-EK über `DepositMaterialCostService`.
- EK wird beim Speichern festgehalten. Fehlt der EK: speichern erlaubt, Bewertung nicht erfasst.
- Kein Lagerabgang aus dieser Maske.
- Erledigt.

### AB12b — Einsatzmittel

- Neu: Migration `179_order_job_equipment.sql` für `dg_order_job_equipment`, `OrderJobEquipmentService`, Selftest.
- Ändern: `MigrationRunner`, `src/autoload.php`, Baustein `equipment` in den Einstellungen, Akte, `index.php` nur Speichern und Freigeben, `TeamRepository` hält die Inventarnummer.
- Quelle: Team-Inventar `dg_team_assets`, Arten Fahrzeug, Gerät, Sonstiges. Auswahl zeigt Team, Art, Name und Inventarnummer. Auch Werkzeug ohne Anlagenkarte. Anlagenbuch und Artikel bleiben unverändert. Kein neuer Stamm.
- Speichern eines Teams vergibt die Nummer eines Inventareintrags nicht neu, solange eine Auftragszeile darauf zeigt.
- Am Vorgang: Mittel, Beginn, optional Ende, Notiz. Freigeben setzt das Ende. Die Zeile bleibt lesbar. Das Mittel bleibt am Team.
- Derselbe Inventareintrag an einem zweiten offenen Vorgang mit überschneidendem Zeitraum: Hinweis. Die andere Zuordnung bleibt.
- Kein Lagerabgang, keine AfA, keine Buchung, keine Kostenzeile im Auftragsergebnis.
- Baustein aus: gespeicherte Zeilen bleiben, die Maske fehlt.
- Erledigt.

### AB13a — Ergebnis mit Kosten

- Ändern: `OrderJobResultService`, Akte, Selftest.
- Ergebnis nach E12. Maschinenkosten nur nach E11, sonst Position ausblenden.
- Selftest: fehlende Kosten → kein Ergebnisbetrag.
- Erledigt.

### AB13b — Snapshot

- Neu: Migration `180_order_job_snapshots.sql` für `dg_order_job_snapshots`, Selftest.
- Ändern: `MigrationRunner`, Abschluss in `OrderJobService`.
- `closed` schreibt Snapshot. Korrektur: neuer Stand, neues Snapshot-Ereignis, alter Snapshot bleibt.
- Selftest: nach Abschluss Satz ändern → Snapshot gleich.
- Erledigt.

### AB14 — Pipeline

- Neu: `views/modules/auftraege-pipeline.php`, Selftest.
- Ändern: Menü nur bei Baustein Vertrieb, `index.php`.
- Angebote nach Belegstatus: Entwurf, versendet, angenommen, abgelaufen.
- Nachfassen = Filter „versendet, noch nicht angenommen“. Kein neuer Angebotsstatus. Kein Bearbeitungskopf für ein bloßes Angebot.
- Erledigt.

### AB15a — Einsatz

- Ändern: Akte, `BookingRepository` nur lesen oder bestehenden Terminbezug, `index.php` falls der Kalender den Bezug zeigt.
- Baustein Einsatz. Am Vorgang Termin und Person. Kalender bleibt Quelle.
- Kein zweiter Kalender. Noch kein Abwesenheitshinweis.
- Erledigt.

### AB15b — Abwesenheit

- Ändern: dieselbe Einsatzanzeige, bestehende Abwesenheitsquelle, Selftest.
- Abwesenheit derselben Person am Tag: Hinweis, kein stilles Überschreiben.
- Erledigt.

### AB16a — Pflichtkriterien in den Einstellungen

- Ändern: `src/Settings/OrderFulfillmentSettings.php`, `views/settings/tab-order-fulfillment.php`, Hinweis des Bausteins Checkliste, Selftest.
- Abschnitt Abnahme: je Bearbeitungsstand Pflichtkriterien anlegen, umbenennen, sortieren, entfernen. Beliebig viele. Leere Liste erlaubt.
- Speichern in `acceptance_templates` im Schlüssel `order_fulfillment`. Keine Tabelle, keine Akte, kein Foto.
- Unbekannter Stand wird nicht gespeichert. Ausgeblendeter Stand behält seine Vorlage.
- Selftest: fehlender Schlüssel = keine Vorlage; Speichern hält Stand und Bezeichnung; fremder Stand fällt weg.
- Erledigt.

### AB16b — Schema

- Neu: Migration für `dg_order_job_passages`, `dg_order_job_acceptance_items`, `dg_order_job_acceptance_photos`, Selftest.
- Ändern: `src/Database/MigrationRunner.php`.
- Nummer = nächste freie auf `master`. Kein Backfill. Keine UI. Kein Upload.
- Erledigt. Migration `181_order_job_acceptance.sql`.

### AB16c — Kriterien am Durchgang

- Neu: `src/Order/OrderJobAcceptanceService.php`, Selftest.
- Ändern: `src/autoload.php`, `src/Order/OrderJobService.php` nur den Eintritt in den Stand, `views/modules/auftrag.php`, `index.php` nur POST zum Ergänzen eines Zusatzkriteriums.
- Beim Anlegen des Kopfes und bei jedem Standwechsel beginnt ein Durchgang. Pflichtvorlage des Zielstands wird abgeschrieben. Fehlt am bestehenden Kopf noch ein Durchgang, beginnt er beim ersten Öffnen der Abnahme für den aktuellen Stand.
- Akte zeigt die Kriterien des aktuellen Durchgangs und die früheren Durchgänge nur lesend.
- Zusatzkriterium mit Bezeichnung ergänzen, solange der Durchgang aktuell ist. Pflichtkriterium am Vorgang nicht löschen.
- Noch kein Foto, noch keine Erfüllung, noch keine Wechselsperre.
- Baustein Checkliste aus: keine Abnahmemaske.
- Erledigt.

### AB16d — Fotonachweis

- Neu: `src/Order/OrderJobAcceptancePhotoStorage.php`, Selftest.
- Ändern: `src/autoload.php`, `src/Order/OrderJobAcceptanceService.php`, `views/modules/auftrag.php`, `index.php` Upload und Anzeige.
- Foto nur JPEG, PNG oder WebP, höchstens 25 MB. Ablage am Kopf, nicht über `VoucherFileStorage`.
- Kriterium erfüllen nur mit mindestens einem Foto. Person und Zeitpunkt speichern.
- Weiteres Foto anhängen erlaubt. Kein Löschen aus der Oberfläche.
- Download nur mit Recht `auftragsbearbeitung` und Zugriff auf den Vorgang.
- Noch keine Wechselsperre.
- Selftest: Erfüllung ohne Foto wird abgelehnt; fremder Dateityp wird abgelehnt; zweites Foto löscht das erste nicht.
- Erledigt.

### AB16e — Sperre beim Wechsel

- Ändern: `src/Order/OrderJobService.php`, `views/modules/auftrag.php`, `views/modules/auftraege-board.php`, Selftest.
- Wechsel aus dem aktuellen Stand ist gesperrt, solange ein Pflichtkriterium dieses Durchgangs unerfüllt ist oder kein Foto hat.
- Abbruch bleibt erlaubt. Offenes Zusatzkriterium sperrt nicht.
- Akte und Board nutzen denselben Wechsel. `document_status` bleibt.
- Selftest: offene Pflicht sperrt `done` und `accepted`; erfüllte Pflicht mit Foto lässt den Wechsel; Abbruch geht trotz offener Pflicht; Board umgeht die Sperre nicht.
- Erledigt.

### AB17 — Meilensteine

- Neu: Migration `182_order_job_milestones.sql` für `dg_order_job_milestones`, `OrderJobMilestoneService`, Selftest.
- Ändern: `MigrationRunner`, `src/autoload.php`, Akte, `index.php` Speichern und Erreichen.
- Benannte Stände. Anzeige, ob Abschlag oder Schlussrechnung in der Kette existiert. Eine gewöhnliche Rechnung gilt nicht als Schlussrechnung.
- Erzeugt keinen Beleg und keine Buchung. Knopf „Beleg öffnen“ führt in die bestehende Kette.
- Baustein aus: gespeicherte Zeilen bleiben, die Maske fehlt.
- Erledigt.

### AB18a — Arbeitsplatz lesen

- Ändern: Akte, `MachinePlanningRepository` nur lesen, Selftest.
- Neu: `OrderJobProductionService`. Ändern: `src/autoload.php`.
- Nur wenn Baustein Fertigung an und Maschinen in der Instanz nutzbar sind.
- Arbeitsplatz und Belegung über Artikel der Kette, Materialzeile, Stückliste, Arbeitsplan und Kapazitätsprofil. Die Maschinenplanung bleibt die Quelle.
- Keine neue Kapazitätsrechnung. Kein neues Belegungsfenster.
- Erledigt.

### AB18b — Rezeptur-Snapshot lesen

- Ändern: Akte, `OrderJobProductionService`, `RecipeSnapshotRepository` nur lesen, Selftest.
- Nur wenn Baustein Fertigung an und die Rezeptur in der Instanz lesbar ist.
- Zeigt den vorhandenen Snapshot der Rezepte zu den Artikeln der Kette und der Materialzeile. Rezept, Art und Zeitpunkt. Die Rezeptur bleibt die Quelle.
- Schreibt keinen Snapshot und rechnet die Kalkulation nicht neu.
- Erledigt.

### AB18c — Linie lesen

- Ändern: Akte, `OrderJobProductionService`, `ProductionLineStatusService` nur lesen, Selftest.
- Nur wenn Baustein Fertigung an und die Fließlinie in der Instanz lesbar ist.
- Zeigt den vorhandenen Linienstatus der Linien zu den Rezepten und Arbeitsplätzen der Artikel der Kette und der Materialzeile. Die Fließlinie bleibt die Quelle.
- Keine Änderung an Fließlinien-Regeln, kein SPS, kein Schreiben von Linie, Station oder Puffer.
- Erledigt.

### AB19a — Token

- Neu: Migration `dg_order_job_customer_tokens`, Selftest.
- Ändern: `MigrationRunner`, Akte nur für volles Recht.
- Token, Ablaufdatum, Widerruf. Hash speichern. Baustein Kundenstand.
- Erledigt. Migration `183_order_job_customer_tokens.sql`. Klartext nur einmal. Die öffentliche Seite ist AB19b.

### AB19b — Öffentliche Seite

- Neu: öffentliche View `views/public/kundenstand.php`, `OrderJobCustomerStatusService`, Selftest.
- Ändern: öffentliches Routing `/kundenstand` in `index.php`, Wartungsmodus: Seite bleibt zu, bis die Instanz freigibt. Akte zeigt den Link nur zusammen mit dem einmaligen Schlüssel.
- Sichtbar: Bezeichnung, Stand, Termin. Kalenderzeit nur mit Baustein Einsatz und ohne Namen. Keine Beträge, keine Namen von Mitarbeitenden, keine internen Notizen, keine Abnahme, kein Login.
- Standard: Baustein aus. Ungültiger, abgelaufener oder widerrufener Schlüssel öffnet nichts.
- Erledigt.

### AB20 — Closeout

- Plan-Haken, `TODOS.md`, kurze Smoke-Liste bleibt in diesem Plan.
- Kein Ausrollen in dieser ID, außer der Mensch das Ausrollen gesondert verlangt.
- Kein Feature-PHP.
- Erledigt. Alle Statuszeilen `[x]`. Links und genannte Selftests sowie Migrationen `176` bis `183` liegen im Baum. Smoke Mensch bleibt die Liste unten; Abnahme nach dem Hochladen auf Dev `ganz-om.de`.

---

## Prompts (nummeriert — 1:1 kopieren)

### AB1a

```text
Nur Mini-ID AB1a laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB1a.
3. Nur AB1a: OrderFulfillmentSettings, Tab Organisation → Auftragsbearbeitung, Hauptswitch Standard aus, Baustein-Haken. Dateien laut AB1a. Kein Recht, kein Menü, keine Tabelle.
4. Test: php bin/auftragsbearbeitung-ab1a-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB1a [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB1b

```text
Nur Mini-ID AB1b laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB1b.
3. Nur AB1b: DepartmentAccess Modul auftragsbearbeitung, Standard none. Kein Menü.
4. Test: php bin/auftragsbearbeitung-ab1b-selftest.php.
5. Dokumentation: AB1b [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB1c

```text
Nur Mini-ID AB1c laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB1c.
3. Nur AB1c: Menü Aufträge, Zugangseite ohne Liste, Zugriff nur bei Switch und Recht. Beleg-Einstieg Auftrag/Angebot bleibt.
4. Test: php bin/auftragsbearbeitung-ab1c-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB1c [x]. Wenn AB1a–AB1c fertig: TODOS Eltern-ID AB1.
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB2

```text
Nur Mini-ID AB2 laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB2.
3. Nur AB2: nächste freie Migration dg_order_jobs und dg_order_job_events, MigrationRunner. Kein Backfill, keine UI.
4. Test: php bin/auftragsbearbeitung-ab2-selftest.php.
5. Dokumentation: AB2 [x], Migrationsname im Plan.
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB3

```text
Nur Mini-ID AB3 laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB3.
3. Nur AB3: OrderJobRepository und OrderJobService, Kopf anlegen oder lesen. Wurzel nur work_order oder order_confirmation. Keine UI.
4. Test: php bin/auftragsbearbeitung-ab3-selftest.php.
5. Dokumentation: AB3 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB4

```text
Nur Mini-ID AB4 laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB4.
3. Nur AB4: Liste auf views/modules/auftraege.php, Filter Stand und eigene. Kein Überfällig-Filter.
4. Test: php bin/auftragsbearbeitung-ab4-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB4 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB5

```text
Nur Mini-ID AB5 laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB5.
3. Nur AB5: Akte views/modules/auftrag.php, Links auf bestehende Belege. Kein Standwechsel.
4. Test: php bin/auftragsbearbeitung-ab5-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB5 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB6

```text
Nur Mini-ID AB6 laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB6.
3. Nur AB6: erlaubte Standwechsel, Ereignis, Historie an der Akte. document_status unverändert.
4. Test: php bin/auftragsbearbeitung-ab6-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB6 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB7a

```text
Nur Mini-ID AB7a laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB7a.
3. Nur AB7a: Board-Seite und board_columns. Nur bei Baustein Board. Noch kein Standwechsel.
4. Test: php bin/auftragsbearbeitung-ab7a-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB7a [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB7b

```text
Nur Mini-ID AB7b laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB7b.
3. Nur AB7b: Standwechsel an der Karte per Button, derselbe Service wie AB6.
4. Test: php bin/auftragsbearbeitung-ab7b-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB7b [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB7c

```text
Nur Mini-ID AB7c laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB7c.
3. Nur AB7c: Katalog der Bearbeitungsstände in den Einstellungen. Bezeichnung, Reihenfolge, sichtbar, eigener Stand. Liste, Akte und Board noch nicht umstellen.
4. Test: php bin/auftragsbearbeitung-ab7c-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB7c [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB7d

```text
Nur Mini-ID AB7d laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB7d.
3. Nur AB7d: Liste, Akte, Historie und Board lesen den Katalog. Noch keine neuen Wechselregeln.
4. Test: php bin/auftragsbearbeitung-ab7d-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB7d [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB7e

```text
Nur Mini-ID AB7e laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB7e.
3. Nur AB7e: Wechsel und Abschluss nach der Rolle des Standes. Startkatalog behält die Wechsel aus AB6. document_status unverändert.
4. Test: php bin/auftragsbearbeitung-ab7e-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB7e [x]. Wenn AB7a bis AB7e fertig: TODOS Eltern-ID AB7.
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB8a

```text
Nur Mini-ID AB8a laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB8a.
3. Nur AB8a: Überfällig in der Auftragsliste. Wirksame Frist laut Plan. Keine Mail.
4. Test: php bin/auftragsbearbeitung-ab8a-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB8a [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB8b

```text
Nur Mini-ID AB8b laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB8b.
3. Nur AB8b: Hinweis im bestehenden Handlungsbedarf, nur bei Kern an.
4. Test: php bin/auftragsbearbeitung-ab8b-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB8b [x]. Wenn AB8a und AB8b fertig: TODOS Eltern-ID AB8.
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB9

```text
Nur Mini-ID AB9 laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB9.
3. Nur AB9: OrderJobResultService, Umsatzkarte am Vorgang, Kosten nicht erfasst.
4. Test: php bin/auftragsbearbeitung-ab9-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB9 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB10a

```text
Nur Mini-ID AB10a laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB10a.
3. Nur AB10a: Übersicht, Zeitraum nach closed_at laut E19. Kein CSV.
4. Test: php bin/auftragsbearbeitung-ab10a-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB10a [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB10b

```text
Nur Mini-ID AB10b laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB10b.
3. Nur AB10b: CSV derselben Übersicht, ISO-Datum, nur volles Recht.
4. Test: php bin/auftragsbearbeitung-ab10b-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB10b [x]. Wenn AB10a und AB10b fertig: TODOS Eltern-ID AB10.
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB11a

```text
Nur Mini-ID AB11a laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB11a.
3. Nur AB11a: Kalkulationssatz im Tab Auftragsbearbeitung. Keine Stundenzeile.
4. Test: php bin/auftragsbearbeitung-ab11a-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB11a [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB11b

```text
Nur Mini-ID AB11b laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB11b.
3. Nur AB11b: Migration dg_order_job_time, Stunden am Vorgang. Stempeluhr unverändert.
4. Test: php bin/auftragsbearbeitung-ab11b-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB11b [x], Migrationsname im Plan. Wenn AB11a und AB11b fertig: TODOS Eltern-ID AB11.
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB12

```text
Nur Mini-ID AB12 laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB12.
3. Nur AB12: Migration dg_order_job_material, Zeile am Vorgang, EK beim Speichern. Kein Lagerabgang.
4. Test: php bin/auftragsbearbeitung-ab12-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB12 [x], Migrationsname im Plan.
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB12b

```text
Nur Mini-ID AB12b laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB12b.
3. Nur AB12b: Migration dg_order_job_equipment, Einsatzmittel am Vorgang aus dem Team-Inventar. Kein Lagerabgang, keine AfA, keine Kostenzeile.
4. Test: php bin/auftragsbearbeitung-ab12b-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB12b [x], Migrationsname im Plan.
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB13a

```text
Nur Mini-ID AB13a laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB13a.
3. Nur AB13a: Ergebnis mit Kosten nach E12. Noch kein Snapshot.
4. Test: php bin/auftragsbearbeitung-ab13a-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB13a [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB13b

```text
Nur Mini-ID AB13b laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB13b.
3. Nur AB13b: Migration dg_order_job_snapshots, closed schreibt Snapshot.
4. Test: php bin/auftragsbearbeitung-ab13b-selftest.php.
5. Dokumentation: AB13b [x], Migrationsname im Plan. Wenn AB13a und AB13b fertig: TODOS Eltern-ID AB13.
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB14

```text
Nur Mini-ID AB14 laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB14.
3. Nur AB14: Pipeline der Angebote nach bestehendem Belegstatus. Kein Bearbeitungskopf für ein bloßes Angebot.
4. Test: php bin/auftragsbearbeitung-ab14-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB14 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB15a

```text
Nur Mini-ID AB15a laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB15a.
3. Nur AB15a: Termin und Person am Vorgang, Kalender bleibt Quelle. Kein Abwesenheitshinweis.
4. Test: php bin/auftragsbearbeitung-ab15a-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB15a [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB15b

```text
Nur Mini-ID AB15b laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB15b.
3. Nur AB15b: Abwesenheitshinweis am Einsatztag. Kein stilles Überschreiben.
4. Test: php bin/auftragsbearbeitung-ab15b-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB15b [x]. Wenn AB15a und AB15b fertig: TODOS Eltern-ID AB15.
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB16a

```text
Nur Mini-ID AB16a laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB16a.
3. Nur AB16a: Pflichtkriterien je Bearbeitungsstand in den Einstellungen. Keine Tabelle, keine Akte, kein Foto.
4. Test: php bin/auftragsbearbeitung-ab16a-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB16a [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB16b

```text
Nur Mini-ID AB16b laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB16b.
3. Nur AB16b: nächste freie Migration für Durchgang, Abnahmekriterium und Foto. MigrationRunner. Kein Backfill, keine UI.
4. Test: php bin/auftragsbearbeitung-ab16b-selftest.php.
5. Dokumentation: AB16b [x], Migrationsname im Plan.
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB16c

```text
Nur Mini-ID AB16c laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB16c.
3. Nur AB16c: Durchgang beim Standwechsel, Pflichtkriterien abschreiben, Zusatzkriterium am Vorgang. Noch kein Foto, noch keine Sperre.
4. Test: php bin/auftragsbearbeitung-ab16c-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB16c [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB16d

```text
Nur Mini-ID AB16d laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB16d.
3. Nur AB16d: Fotonachweis am Kriterium. Erfüllen nur mit Foto. Kein Löschen. Noch keine Wechselsperre.
4. Test: php bin/auftragsbearbeitung-ab16d-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB16d [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB16e

```text
Nur Mini-ID AB16e laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB16e.
3. Nur AB16e: Standwechsel in Akte und Board sperren, solange ein Pflichtkriterium ohne Erfüllung oder ohne Foto ist. Abbruch bleibt erlaubt. document_status unverändert.
4. Test: php bin/auftragsbearbeitung-ab16e-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB16e [x]. Wenn AB16a bis AB16e fertig: TODOS Eltern-ID AB16.
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB17

```text
Nur Mini-ID AB17 laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB17.
3. Nur AB17: Meilensteine am Vorgang, Anzeige ob Abschlag oder Schlussrechnung existiert. Kein neuer Beleg.
4. Test: php bin/auftragsbearbeitung-ab17-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB17 [x], Migrationsname im Plan.
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB18a

```text
Nur Mini-ID AB18a laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB18a.
3. Nur AB18a: Arbeitsplatz und Belegung am Vorgang lesen. Keine Kapazitätsrechnung.
4. Test: php bin/auftragsbearbeitung-ab18a-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB18a [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB18b

```text
Nur Mini-ID AB18b laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB18b.
3. Nur AB18b: vorhandenen Rezeptur-Snapshot am Vorgang lesen. Kein neuer Snapshot.
4. Test: php bin/auftragsbearbeitung-ab18b-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB18b [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB18c

```text
Nur Mini-ID AB18c laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB18c.
3. Nur AB18c: Linienstatus am Vorgang lesen. Keine Änderung der Fließlinien-Regeln.
4. Test: php bin/auftragsbearbeitung-ab18c-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB18c [x]. Wenn AB18a–AB18c fertig: TODOS Eltern-ID AB18.
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB19a

```text
Nur Mini-ID AB19a laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB19a.
3. Nur AB19a: Token anlegen, Ablauf, Widerruf, Hash speichern. Noch keine öffentliche Seite.
4. Test: php bin/auftragsbearbeitung-ab19a-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB19a [x], Migrationsname im Plan.
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB19b

```text
Nur Mini-ID AB19b laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB19b.
3. Nur AB19b: öffentliche Seite Kundenstand. Nur freigegebene Felder. Wartungsmodus hält die Seite zu, bis die Instanz freigibt.
4. Test: php bin/auftragsbearbeitung-ab19b-selftest.php und php bin/ui-form-spacing-selftest.php.
5. Dokumentation: AB19b [x]. Wenn AB19a und AB19b fertig: TODOS Eltern-ID AB19.
6. Commit, Push, Pull-Request. Nicht mergen.
```

### AB20

```text
Nur Mini-ID AB20 laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen. Danach nur AB20.
3. Nur AB20: Statushaken, TODOS.md, Smoke-Liste bleibt im Plan. Kein Feature-PHP, kein Ausrollen.
4. Test: Links und Haken stimmen.
5. Dokumentation: AB20 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
```

---

## Smoke Mensch (nach AB20, Dev)

Dev ist `ganz-om.de`. Die Abnahme macht der Mensch nach dem Hochladen. Offline-Selftests ersetzen diese Stichprobe nicht.

1. Schalter aus: Menü Aufträge fehlt, Belege wie bisher.
2. Schalter an, nur Kern: Liste und Akte, Board fehlt.
3. Board an: Stand wechseln, Belegstatus bleibt.
4. Eigenen Stand anlegen, Bezeichnung ändern, Spalte ausblenden: Liste zeigt den Vorgang weiter, Board blendet die Spalte aus, Belegstatus bleibt.
5. Rechnung buchen: Umsatz erscheint; Lieferschein allein nicht.
6. Ohne Stundensatz: Ergebnis „nicht vollständig“.
7. Mit Stunden, Material und Satz: Ergebnis nachvollziehbar, Snapshot nach Abschluss unverändert.
7a. Einsatzmittel an: Eintrag aus dem Team-Inventar dem Auftrag zuordnen, auch Werkzeug ohne Anlagenkarte. Derselbe Eintrag am zweiten Vorgang zeigt den Hinweis. Freigeben lässt die Zeile lesbar. Bestand und AfA bleiben.
8. Nutzer ohne Ergebnisrecht sieht keine Marge und keinen CSV-Knopf.
9. Baustein aus und wieder an: alter Stand ist wieder da.
10. Checkliste an, Stand ohne Vorlage: Durchgang ohne Kriterium, Wechsel möglich.
11. Pflichtkriterium in den Einstellungen: neuer Durchgang zeigt es. Ohne Foto kein Erfüllen. Ohne Erfüllung kein Wechsel außer Abbruch.
12. Zusatzkriterium am Vorgang ergänzen. Vorlage danach ändern: der begonnene Durchgang bleibt.
13. Die Board-Karte umgeht die offene Pflicht nicht. Der Kundenstand zeigt weder Kriterium noch Foto.
14. Vertrieb an: offenes Angebot steht in der Pipeline. Der Bearbeitungsvorgang entsteht erst mit Auftrag oder Auftragsbestätigung.
15. Einsatz an: der Termin am Vorgang erscheint im Kalender. Eine Abwesenheit der zugewiesenen Person zeigt den Hinweis. Der Kalender bleibt die Quelle.
16. Meilensteine an: die Akte zeigt, ob Abschlag oder Schlussrechnung in der Kette liegt. Es entsteht kein neuer Beleg.
17. Fertigung an: Arbeitsplatz, Rezeptur-Snapshot und Linienstatus sind nur lesbar. Keine neue Kapazitätsrechnung, kein Schreiben an die Linie.
18. Kundenstand: den Link legt nur volles Recht an. Die öffentliche Seite zeigt Bezeichnung, Stand und Termin. Keine Beträge, keine Namen von Mitarbeitenden, keine Abnahme. Der Wartungsmodus hält die Seite zu, bis die Instanz den Kundenstand freigibt. Widerruf oder Ablauf öffnet nichts.

---

## Abgrenzung Steuer und Prüfung

| Frage | Antwort in diesem Plan |
|-------|-------------------------|
| Ändert die Bearbeitung die Buchführung? | Nein. Buchung bleibt am gebuchten Beleg. |
| Ist Auftragsergebnis der steuerliche Gewinn? | Nein. Nachkalkulation. EÜR, Bilanz und UStVA bleiben die Buchhaltung. |
| Darf ein Prüfer die Zahl erklären? | Ja, über Beleg, Materialzeile, Stundenzeile, Satz, Snapshot. |
| Was bei fehlendem EK? | Nicht erfasst, kein stiller Nullwert. |
| Was bei § 19 UStG? | Belegnetto übernehmen. |
| Lohndaten? | Nur Instanz-Kalkulationssatz, nicht die Abrechnung der Person. |
| Welches Datum filtert die Übersicht? | `closed_at` der abgeschlossenen Vorgänge. |
| Darf die Instanz eigene Bearbeitungsstände führen? | Ja, im Katalog der Einstellungen. Das bleibt Bearbeitung. Abrechnung, Reklamation oder Versandweg buchen nicht und ersetzen weder Rechnung noch Reklamationsakte noch Lieferschein. |
| Ist die Abnahme ein Beleg? | Nein. Kriterien und Fotos hängen am Bearbeitungsdurchgang. Buchung und `document_status` bleiben die Belegkette. |
| Wann gilt ein Kriterium als erfüllt? | Mit Person, Zeitpunkt und mindestens einem Foto. Ohne Foto bleibt es offen. |
| Ist ein Einsatzmittel Material? | Nein. Einträge aus dem Team-Inventar werden zugeordnet und wieder frei. Auch Werkzeug ohne Anlagenkarte. Verbrauch bleibt die Materialzeile. Die Zuordnung bucht nicht und ändert weder Bestand noch AfA. |
| Was sperrt den Standwechsel? | Ein offenes Pflichtkriterium des aktuellen Durchgangs. Zusatzkriterien und der Abbruch sperren nicht. |
