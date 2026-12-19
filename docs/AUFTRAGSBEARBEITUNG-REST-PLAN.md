# Auftragsbearbeitung — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Ziel: operative Bearbeitung **auf der bestehenden Belegkette**, schaltbare Bausteine, am Ende **Auftragsergebnis**.  
> Belegkette: [`BUCHHALTUNG-BELEGKETTE.md`](BUCHHALTUNG-BELEGKETTE.md) · Lager: [`LAGER-EINKAUF-RESERVIERUNG-PLAN.md`](LAGER-EINKAUF-RESERVIERUNG-PLAN.md) · Rezeptur: [`REZEPTUR-MODUL.md`](REZEPTUR-MODUL.md) · Fließlinie: [`FLIESSLINIE-REST-PLAN.md`](FLIESSLINIE-REST-PLAN.md).  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md) · Guard `php bin/ui-form-spacing-selftest.php`.  
> **Nicht** diese Serie: neues zweites Auftragsprodukt · stilles Buchen · MES/SPS · Scrum · Gantt (eigener Plan [`GANTT-REST-PLAN.md`](GANTT-REST-PLAN.md)) · Kundenlogin · Branchen-Sondercode · DATEV/ELSTER ändern.

Stand: **2026-12-19** — **AB0 ✅** (Plan). Nächste ID: **AB1**. Umsetzung erst nach eigenem Auftrag; aktueller Produktvorrang bleibt Cutover.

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
2. Den **ganzen** Plan lesen. Andere IDs nicht bauen.
3. Anker bleibt `dg_vouchers` und die Kette über `parent_voucher_id`. Kein paralleles Auftragsprodukt.
4. `document_status` und Bearbeitungsstand sind **zwei** Felder. Ein Kartenwechsel ändert keinen Belegstatus und keine Buchung.
5. Angebot, Auftragsbestätigung und Lieferschein buchen weiter nicht. Rechnung, Abschlag, Schlussrechnung und Gutschrift buchen wie heute.
6. Nachkalkulation ist **informationspflichtig**. Kein Journal, kein Lagerabgang allein aus der Statistik.
7. Fehlende Kosten heißen „nicht erfasst“. Sie zählen nicht als 0 und erzeugen kein scheinbares Ergebnis.
8. Beim Abschluss wird ein **Snapshot** der Ergebniszahlen gespeichert. Spätere Preis- oder Satzänderungen schreiben ihn nicht um.
9. Kalkulationssatz Personal ist ein **Instanzsatz** in den Einstellungen. Einzelgehälter aus der Lohnabrechnung erscheinen nicht in der Auftragsmaske.
10. Kein Tenant-Hardcode, keine Secrets, keine Plan-Codes in der Endnutzer-UI. Texte kurz und deutsch.
11. UI nur Katalog-Klassen. Schalter und neue Seiten: Guard grün.
12. Reihenfolge **AB0 → AB1 → …** innerhalb der begonnenen Welle. Eine spätere Welle startet erst, wenn die Kernwelle steht.
13. Agent: Commit + PR, **nicht** mergen. Migration erst in der Mini-ID, die sie nennt. Nummer = nächste freie auf `master` (bei AB0 war `175` die letzte).

### Entscheidungen

| # | Fest |
|---|------|
| E1 | **Vorgang:** Bearbeitungskopf hängt an der Kette. Bevorzugt der Beleg `work_order`. Fehlt er, hängt der Kopf an der `order_confirmation`. Ein Angebot allein wird erst zum Bearbeitungsvorgang, wenn daraus Auftrag oder Auftragsbestätigung entsteht. Die Vertriebssicht darf Angebote vorher zeigen. |
| E2 | **Ein Kopf je Kette.** Folgebelege derselben Kette teilen denselben Kopf. Kein zweiter Kopf an Abschlag oder Rechnung. |
| E3 | **Schalter:** `SettingsStore`-Schlüssel `order_fulfillment`. Hauptswitch Standard **aus**. Bestehende Instanzen sehen nach dem Update keine neue Pflichtmaske. |
| E4 | **Kern** geht mit dem Hauptswitch an: Kopf, Liste, Akte, Bearbeitungsstand, Frist, Historie, Ergebnis-Grundlage. Weitere Bausteine einzeln dazu. |
| E5 | **Board** ist eine Sicht, kein zweiter Datenbestand. Spalten = Bearbeitungsstand. Sichtbare Spalten wählt die Instanz. |
| E6 | **Rechte:** neues Abteilungsmodul `auftragsbearbeitung` (none / partial / full). Ergebnis und Export nur mit vollem Recht oder Buchhaltung/Admin. Partial sieht Stand, eigene Zuweisung, Stunden; keine Marge. |
| E7 | **Menü:** bei eingeschaltetem Kern unter **Dienstleistungen** der Eintrag **Aufträge** auf die Bearbeitungsliste. Der bestehende Einstieg **Auftrag/Angebot** auf die Belegliste bleibt. |
| E8 | **Umsatz** im Ergebnis = Netto der **gebuchten** Verkaufsbelege der Kette (Abschlag, Rechnung, Schlussrechnung) minus gebuchte Kundengutschriften. Entwürfe, Angebote, Auftragsbestätigungen und Lieferscheine zählen nicht als Umsatz. |
| E9 | **Material Ist** = bewerteter Verbrauch, der dem Kopf zugeordnet ist (Lagerbewegung oder erfasste Menge × Preferred-EK zum Erfassungszeitpunkt). **Material Soll** = Positionen des Auftrags oder der Auftragsbestätigung × Preferred-EK, nur als Vergleich. Fehlt ein EK, zählt die Zeile als nicht erfasst. |
| E10 | **Mannstunden** = Summe der dem Kopf zugeordneten Zeiten. Bewertung = Stunden × Instanz-Kalkulationssatz. Satz 0 oder leer → Personalkosten „nicht erfasst“. |
| E11 | **Maschinenkosten** nur bei Baustein Fertigung und vorhandenem Satz aus dem Maschinenstamm. Sonst Position ausblenden, nicht mit 0 füllen. |
| E12 | **Auftragsergebnis** = Umsatz netto − Material Ist − Personalkosten − Maschinenkosten, und nur wenn jede einbezogene Kostenart erfasst ist. Anzeige-Name in der UI: **Auftragsergebnis**. Unterzeile: Nachkalkulation, keine Buchung. |
| E13 | **Kleinunternehmer / 0 % USt:** Netto wie auf dem Beleg. Die Statistik rechnet nicht selbst eine Steuer heraus. |
| E14 | **Soll- und Ist-Versteuerung** ändern die Auftragsstatistik nicht. Maßgeblich ist der gebuchte Belegnettobetrag. Hinweis in der Auswertung: betriebswirtschaftlich, nicht UStVA. |
| E15 | **Abschluss:** Bearbeitungsstand `abgeschlossen` schreibt den Snapshot. Korrektur danach nur mit neuem Stand und neuem Snapshot-Ereignis; der alte Snapshot bleibt lesbar. |
| E16 | **Baustein aus:** vorhandene Daten bleiben in der Datenbank, die Oberfläche zeigt sie nicht. Wiedereinschalten zeigt den alten Stand. Kein stilles Löschen. |
| E17 | **Kundenstand** ist ein später Baustein: Link mit Token, nur freigegebener Stand und Termin. Keine internen Notizen, keine Kosten, kein Login. |
| E18 | **Nicht in dieser Serie:** Scrum-Sprints, Gantt (eigener Plan [`GANTT-REST-PLAN.md`](GANTT-REST-PLAN.md)), MES/SPS, automatische Disposition, Gehalt je Mitarbeiter in der Maske, stilles Buchen, eigener Shop-Auftrag. |

### Status

| ID | Status |
|----|--------|
| AB0 | [x] 2026-12-19 Plan + Verweis `TODOS.md` |
| AB1 | [ ] Schalter, Bausteine, Rechte, Menü — noch ohne neue Bearbeitungsmaske |
| AB2 | [ ] Schema Kopf + Ereignisse |
| AB3 | [ ] Kopf aus Kette anlegen und lesen |
| AB4 | [ ] Liste |
| AB5 | [ ] Akte |
| AB6 | [ ] Standwechsel + Historie |
| AB7 | [ ] Board |
| AB8 | [ ] Fristen im Handlungsbedarf |
| AB9 | [ ] Ergebnis je Vorgang (zuerst Umsatz; Kosten „nicht erfasst“) |
| AB10 | [ ] Übersicht Auswertung + CSV |
| AB11 | [ ] Kalkulationssatz + Stunden |
| AB12 | [ ] Material zuordnen |
| AB13 | [ ] Ergebnis mit Kosten + Snapshot bei Abschluss |
| AB14 | [ ] Pipeline Angebote |
| AB15 | [ ] Einsatz am Terminkalender |
| AB16 | [ ] Checkliste |
| AB17 | [ ] Meilensteine, nur Anzeige zur Belegkette |
| AB18 | [ ] Fertigung lesen (Maschine, Rezeptur, Linie) |
| AB19 | [ ] Kundenstand per Token |
| AB20 | [ ] Closeout Docs + Smoke-Checkliste Mensch |

Token: 🟢 Docs · 🟡 Service/UI · 🔴 Rechte, Snapshot, Export

---

## Prompt-Aufbau (verbindlich)

1. Git aktualisieren (`git fetch` / `git pull` auf `master`).
2. **Ganzen** Plan `docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md` lesen. Danach **nur** die genannte Mini-ID.
3. Nur diese Mini-ID implementieren.
4. Testen: genannter Selftest und, bei UI, Guard `php bin/ui-form-spacing-selftest.php`.
5. Plan-Statushaken `[x]` setzen.
6. Commit, Push, Pull-Request. **Nicht mergen.**

Chat-Vorlage:

```text
Auftragsbearbeitung AB1 laut docs/AUFTRAGSBEARBEITUNG-REST-PLAN.md. Nur diese Mini-ID.
```

---

## Bausteine (Einstellungen)

Hauptswitch aus: kein Menü, keine neue Seite, Belegkette unverändert.

| Baustein | Schlüssel | Standard wenn Kern an | Inhalt |
|----------|-----------|------------------------|--------|
| Kern | `core` | an, mit dem Hauptswitch | Liste, Akte, Stand, Frist, Historie |
| Board | `board` | aus | Spalten, Karte, sichtbare Spalten |
| Auswertung | `stats` | an | Ergebnis am Vorgang, Übersicht, CSV |
| Vertrieb | `pipeline` | aus | Angebote vor dem Auftrag: offen, nachfassen, angenommen, abgelaufen |
| Einsatz | `dispatch` | aus | Termin, Person, Bezug zum Kopf; Kalender bleibt Quelle der Termine |
| Zeit und Material | `time_material` | aus | Stunden und Verbrauch am Kopf |
| Checkliste | `checklist` | aus | Schritte, Haken, optional Foto |
| Meilensteine | `milestones` | aus | Leistungsstand neben Abschlag und Schlussrechnung, ohne neue Belegart |
| Fertigung | `production` | aus | Lesen von Arbeitsplatz, Rezeptur-Snapshot, Linienstatus; kein MES |
| Kundenstand | `customer_status` | aus | Token-Link, nur freigegebene Felder |

Hinweistexte in den Einstellungen beschreiben den Nutzen, nicht eine Branche. Beispiel: „Board, wenn mehrere Aufträge parallel laufen.“

Abhängigkeit: Zeit und Material, Checkliste, Einsatz, Fertigung, Meilensteine und Kundenstand brauchen den Kern. Auswertung braucht den Kern. Volle Kostenzeilen brauchen Zeit und Material; ohne diesen Baustein zeigt die Auswertung Umsatz und „Kosten nicht erfasst“.

---

## Methoden — was gebaut wird

| Methode | Baustein | Stufe |
|---------|----------|-------|
| Liste und Filter | Kern | AB4 |
| Auftragstasche | Kern | AB5 |
| Fristen und Überfälligkeit | Kern | AB8 |
| Kanban / Board | Board | AB7 |
| Pipeline | Vertrieb | AB14 |
| Dispositionskalender | Einsatz | AB15 |
| Zeit und Material | Zeit und Material | AB11–AB12 |
| Checkliste und Abnahme | Checkliste | AB16 |
| Meilensteine | Meilensteine | AB17 |
| Kapazität, Maschine, Linie | Fertigung | AB18, nur lesen und verknüpfen |
| Kundenstand | Kundenstand | AB19 |
| Statistik und Auftragsergebnis | Auswertung | AB9–AB10, mit Kosten AB13 |
| Gantt | Zeitplan | eigener Plan [`GANTT-REST-PLAN.md`](GANTT-REST-PLAN.md), Serie GT* |
| Scrum | — | nicht vorgesehen |
| Pull über die ganze Fabrik | — | bleibt die bestehende Fließlinie; AB18 zeigt nur den Bezug |

---

## Bearbeitungsstand

Getrennt von `document_status`.

| Schlüssel | Sichtbar |
|-----------|----------|
| `new` | Neu |
| `planned` | Geplant |
| `ready` | Bereit |
| `in_progress` | In Arbeit |
| `waiting` | Wartet |
| `done` | Fertig |
| `accepted` | Abgenommen |
| `closed` | Abgeschlossen |
| `cancelled` | Abgebrochen |

Wechsel schreibt ein Ereignis: wer, wann, von, nach. Kein Löschen der Historie. `closed` nur aus `done` oder `accepted`. `cancelled` beendet die Bearbeitung; der Belegstatus bleibt Sache der Belegkette.

Die Instanz darf Spalten für das Board ausblenden. Ausgeblendet heißt nicht gelöscht. Ein Vorgang in einer ausgeblendeten Spalte bleibt in der Liste sichtbar.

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
| Zeiterfassung | ✅ Stempel, kein Auftragsbezug | AB11 ordnet Stunden dem Kopf zu, Stempel-Log bleibt |
| Terminkalender, Arbeitsplan, Abwesenheiten | ✅ | AB15 verknüpft, baut keinen zweiten Kalender |
| Rezeptur, Maschinen, Snapshots | ✅ | AB18 liest |
| Fließlinie | ✅ | AB18 zeigt Bezug, ändert keine Linienregeln |
| Reklamation mit Belegbezug | ✅ | Akte verlinkt, baut die Reklamation nicht neu |
| Kontakt-Akte | ✅ | Vorgang verlinkt Kontakt, Mails, Belege |
| Einstellungen, `SettingsStore`, `SettingsRegistry` | ✅ | Schalter |
| Abteilungsrechte `DepartmentAccess` | ✅ | neues Modulrecht in AB1 |

---

## Speichermodell (für AB2, noch keine Migration)

Namen sind Vorgabe für die Migration. Spalten dürfen in AB2 nur enger werden, wenn der Plan das in AB2 nachzieht.

**`dg_order_jobs`**

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `root_voucher_id` | Kopf der Kette, unique |
| `contact_id` | Kunde, aus dem Beleg |
| `fulfillment_status` | Bearbeitungsstand |
| `owner_user_id` | verantwortlich, optional |
| `due_date` | Frist, optional; leer = `delivery_date` des Kopfbelegs |
| `title` | kurze Bezeichnung, leer = Belegbeschreibung |
| `closed_at` | Abschlusszeitpunkt |
| `created_at` / `updated_at` / `created_by` | Anlage |

**`dg_order_job_events`**

Standwechsel, Zuweisung, Frist, Notiz. Unveränderlich. Kein DELETE aus der UI.

**`dg_order_job_time`** (erst AB11)

Kopf, Person (`contact_id` der Zeiterfassung), Datum, Minuten, Notiz, optional Bezug auf Stempelereignis. Bewertung nicht in dieser Zeile speichern; der Snapshot hält den Satz.

**`dg_order_job_material`** (erst AB12)

Kopf, Artikel, Menge, EK zum Zeitpunkt, Quelle (`stock` oder `manual`), optional Lagerbewegung. Kein zweiter Bestand.

**`dg_order_job_snapshots`** (erst AB13)

Kopf, Zeitpunkt, Umsatz netto, Material, Stunden, Personalkosten, Maschinenkosten, Ergebnis, Satz, JSON der Zeilen. Nur anhängen.

Checkliste, Meilenstein, Kunden-Token: eigene kleine Tabellen in der jeweiligen Mini-ID.

Einstellungen `order_fulfillment`:

```text
enabled, modules{board, stats, pipeline, dispatch, time_material, checklist, milestones, production, customer_status},
labor_rate, board_columns[]
```

`labor_rate` erst ab AB11 in der Maske. Vorher darf der Schlüssel fehlen.

---

## Ergebnis — Rechenweg

1. Kette vom Kopf über `parent_voucher_id` und Kinder sammeln.
2. Umsatz: gebuchte Belege der Arten Abschlag, Rechnung, Schlussrechnung, netto, minus gebuchte Kundengutschrift derselben Kette.
3. Material Ist: Summe `dg_order_job_material`. Ohne Baustein oder ohne Zeilen: nicht erfasst.
4. Stunden: Summe Minuten / 60. Personalkosten: Stunden × Satz, Satz aus Einstellung zum Zeitpunkt der Auswertung; im Snapshot der damals gültige Satz.
5. Maschine: nur Fertigung, Summe zugeordneter Stunden × vorhandener Maschinensatz. Keine Zuordnung: Position fehlt, Ergebnis trotzdem möglich, wenn Material und Personal erfasst sind. Sobald eine Maschinenzuordnung ohne Satz existiert: Maschinenkosten nicht erfasst.
6. Ergebnis nur bilden, wenn Umsatz bestimmbar ist **und** jede angezeigte Kostenart erfasst ist. Sonst Umsatz zeigen und Ergebnis „nicht vollständig“.
7. Übersicht: Zeitraum nach Abschluss- oder Belegdatum (AB10 legt das eine Datum fest und schreibt es in den Selftest), Kunde, Verantwortlicher. Dieselben Regeln wie die Einzelkarte.
8. CSV: eine Zeile je Vorgang, dieselben Spalten, ISO-Datum in der Datei. Sichtbare Liste folgt der späteren Datumsanzeige, sobald die gilt; bis dahin bestehendes CRM-Format.

Prüfpfad: von der Ergebniszeile zu Belegnummer, Materialzeile und Stundenzeile. Keine Zahl ohne Herkunft.

---

## Mini-IDs

### AB0 — Plan

Dieser Text. Kein Code.

### AB1 — Schalter und Zugang

- `SettingsStore` `order_fulfillment`, Tab Organisation → Auftragsbearbeitung.
- Hauptswitch Standard aus. Baustein-Haken. Kern folgt dem Hauptswitch.
- `DepartmentAccess`: Modul `auftragsbearbeitung`, Standard `none` außer Admin.
- Menü nur bei Switch + Recht. Seitenaufruf ohne Switch: zurück, keine Teilmaske.
- Noch keine Tabelle, keine Liste der Vorgänge.
- Selftest: Switch aus = Menü fehlt; Switch an ohne Recht = kein Zugriff.

### AB2 — Schema

- Migration Kopf + Ereignisse.
- Unique auf `root_voucher_id`.
- Kein Backfill aller Altbelege. Köpfe entstehen in AB3 bei Öffnen oder bewusster Anlage.

### AB3 — Kopf aus der Kette

- Service: Kette finden, Kopf anlegen oder lesen.
- Nur `work_order` oder `order_confirmation` als Wurzel.
- Beleg ohne diese Art: kein Kopf.
- Selftest mit zwei Ketten, ohne UI-Pflicht.

### AB4 — Liste

- Seite Aufträge: Nummer, Kunde, Stand, Frist, verantwortlich.
- Filter Stand, überfällig, eigene.
- UI-Katalog, Guard.

### AB5 — Akte

- Ein Vorgang: Kopf, Kette, Kontakt, Frist, verantwortlich.
- Links auf bestehende Belege. Kein zweites Belegformular.

### AB6 — Stand und Historie

- Erlaubte Wechsel, Ereigniszeile, Anzeige der Historie.
- `document_status` unverändert. Selftest: Standwechsel bucht nicht und ändert den Belegstatus nicht.

### AB7 — Board

- Nur wenn Baustein Board an.
- Spalten aus Einstellungen. Wechsel per Aktion an der Karte (Button), Ziehen darf ergänzen, ist aber nicht der einzige Weg.
- Gleicher Service wie AB6.

### AB8 — Fristen

- Überfällig in der Liste und als Hinweis im bestehenden Handlungsbedarf, nur bei Kern an.
- Keine automatische Mahnung, keine Mail in dieser ID.

### AB9 — Ergebnis Umsatz

- Karte am Vorgang, nur Baustein Auswertung und volles Recht.
- Umsatz nach E8. Kostenzeilen „nicht erfasst“.
- Selftest: Entwurf zählt nicht; Gutschrift mindert; Lieferschein zählt nicht.

### AB10 — Übersicht und CSV

- Zeitraum, Summen, CSV.
- Nur volles Recht.
- Selftest: Summe der Zeilen = Übersicht.

### AB11 — Satz und Stunden

- Einstellungsfeld Kalkulationssatz.
- Stunden am Vorgang, Baustein Zeit und Material.
- Satz leer: Stunden sichtbar, Personalkosten nicht erfasst.
- Stempeluhr bleibt unverändert; Zuordnung ist eine eigene Zeile.

### AB12 — Material

- Zeile am Vorgang, EK wird beim Speichern festgehalten.
- Preferred-EK fehlt: speichern erlaubt, Bewertung nicht erfasst.
- Kein Lagerabgang aus dieser Maske. Lieferschein bleibt der Abgang.

### AB13 — Ergebnis mit Kosten und Snapshot

- Ergebnis nach E12.
- `closed` schreibt Snapshot.
- Selftest: fehlende Kosten → kein Ergebnisbetrag; nach Abschluss Satz ändern → Snapshot gleich.

### AB14 — Pipeline

- Baustein Vertrieb. Angebote nach Belegstatus: Entwurf, versendet, angenommen, abgelaufen.
- Nachfassen = Filter „versendet, noch nicht angenommen“.
- Kein neuer Angebotsstatus.

### AB15 — Einsatz

- Baustein Einsatz. Am Vorgang Termin und Person, Anzeige im bestehenden Kalender.
- Abwesenheit derselben Person am Tag: Hinweis, kein stilles Überschreiben.
- Kein zweiter Kalender.

### AB16 — Checkliste

- Vorlage in den Einstellungen, Punkte am Vorgang.
- Abhaken mit Person und Zeit.
- Foto optional über bestehenden Dateiweg, nur wenn der Weg ohne neues Speichersystem geht; sonst Foto in einer Folge-ID nachziehen und hier nur Haken.

### AB17 — Meilensteine

- Benannte Stände am Vorgang, Anzeige ob Abschlag oder Schlussrechnung in der Kette existiert.
- Erzeugt keinen Beleg und keine Buchung. Knopf „Beleg öffnen“ führt in die bestehende Kette.

### AB18 — Fertigung lesen

- Nur wenn Rezeptur bzw. Maschinen in der Instanz nutzbar sind.
- Am Vorgang: Arbeitsplatz, geplante Belegung lesen, Snapshot-Bezug, Linienstatus lesen.
- Keine neue Kapazitätsrechnung, kein SPS, keine Änderung an Fließlinien-Regeln.

### AB19 — Kundenstand

- Token, Ablaufdatum, Widerruf.
- Öffentliche Seite: Stand, Termin, Bezeichnung. Keine Beträge, keine Namen von Mitarbeitenden, keine internen Notizen.
- Wartungsmodus der Website: Seite bleibt zu, bis die Instanz den Kundenstand ausdrücklich freigibt. Standard: Baustein aus.

### AB20 — Closeout

- Plan-Haken, `TODOS.md`, kurze Smoke-Liste für den Menschen auf Dev.
- Kein Ausrollen in dieser ID, außer der Mensch das Ausrollen gesondert verlangt.

---

## Smoke Mensch (nach AB20, Dev)

1. Schalter aus: Menü Aufträge fehlt, Belege wie bisher.
2. Schalter an, nur Kern: Liste und Akte, Board fehlt.
3. Board an: Stand wechseln, Belegstatus bleibt.
4. Rechnung buchen: Umsatz erscheint; Lieferschein allein nicht.
5. Ohne Stundensatz: Ergebnis „nicht vollständig“.
6. Mit Stunden, Material und Satz: Ergebnis nachvollziehbar, Snapshot nach Abschluss unverändert.
7. Nutzer ohne Ergebnisrecht sieht keine Marge und keinen CSV-Knopf.
8. Baustein aus und wieder an: alter Stand ist wieder da.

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
