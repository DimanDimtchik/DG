# Planer — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.
> Ziel: im CRM Flächen zeichnen, speichern und wieder öffnen. Sichtbarer Name in Menü und Seite: **Planer**.
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md) · Guard `php bin/ui-form-spacing-selftest.php`.
> Hilfe: [`HILFE-REST-PLAN.md`](HILFE-REST-PLAN.md) · Feldhilfe [`VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md`](VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md).
> Fremdsoftware: [`AGENTS.md`](../AGENTS.md) §5. Nur legal, kostenlos, ohne Anmeldung und ohne API oder Cloud-Key von deren Seiten. Bibliothek nur lokal unter `assets/js/vendor/`, kein CDN. Gilt für den Konva-Fallback und jede spätere Bibliothek, auch Three.js.
> **Nicht** diese Serie: eigenes CAD-Produkt · SaaS-Abo · TypeScript-Build · Konva als Startwahl · Three.js · DXF · IFC · PV · Produkt-Explosion · Offline-Sync · Plugin-Markt · stilles Buchen · AfA aus dem Plan · Beleg aus dem Plan.

Stand: **2026-12-24** — **VP0** dieser Plan. `TODOS.md` nennt den Planer im Backlog, ohne den Cutover zu verdrängen. Als Nächstes **VP1**, erst nach Freigabe. Letzte Migration auf diesem `dev`-Stand: `197_user_notice_acks.sql`. Produktvorrang bleibt Cutover; der Planer gehört in den Backlog.

Geprüft am Stand `origin/dev` (`13eca095`). Die genannten Ist-Stellen stimmen.

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Eine ID** | Ein Chat baut oder prüft nur die Mini-ID aus dem Prompt. |
| **Ganzen Plan lesen** | Fachziel, Ist, Regeln, Entscheidungen, eigene ID. Andere IDs nicht bauen. |
| **Nur genannte Dateien** | Öffnen und ändern nur die Dateien der Mini-ID. |
| **Benannter Selftest** | Jede Code-ID nennt `php bin/planer-vp<n>-selftest.php`. UI zusätzlich den Guard. |
| **Kein Vorgriff** | Keine Tabelle, Taste oder Maske einer späteren ID. Welle 2 und Welle 3 bleiben Grenze. |
| **Browser am Blockende** | Dazwischen Selftest und HTTP. Browser auf Dev erst nach VP9, durch den Menschen. |

Token: 🟢 Docs · 🟡 Service/UI · 🔴 Schema, Rechte, Speichern

---

## Fachziel (eine Story)

Eine berechtigte Person legt einen Plan an, zeichnet ein Rechteck, wählt es, verschiebt es, dreht es, ändert das Maß, speichert, lädt neu und öffnet den Plan wieder.

Das Rechteck ist ein grafisches Objekt. Lagerplatz, Arbeitsplatz, Anlage und Artikel bleiben eigene Stammsätze. Ein Rechteck darf später auf so einen Satz zeigen. Verschieben auf dem Plan bucht keinen Bestand, ändert keine AfA und keinen Beleg.

Welle 1 endet beim kleinen Editor. Die fachliche Anbindung folgt erst in späteren Wellen.

---

## Ist (Anker — nicht neu bauen)

Kurzer Ist-Abschnitt. Anker bleiben, der Planer baut sie nicht um.

| Stelle | Stand auf `dev` | Nutzen für den Planer |
|--------|-----------------|------------------------|
| **Auth** | Session in [`src/App.php`](../src/App.php), Anmeldung in [`src/Auth/AuthService.php`](../src/Auth/AuthService.php), CSRF in [`src/Csrf.php`](../src/Csrf.php) | Seite nur nach Login. Speichern prüft CSRF. |
| **Rechte** | [`src/Department/DepartmentAccess.php`](../src/Department/DepartmentAccess.php), Menü [`src/Menu/MenuRegistry.php`](../src/Menu/MenuRegistry.php). Katalog und Lager brauchen `userCanManageArticleCatalog` und `canEdit`. Zeitplan: Baustein `gantt` in `order_fulfillment.modules`, Standard aus. | Eigenes Recht und eigener Schalter. Muster wie Zeitplan: Menü und Seite nur bei Schalter und Recht. |
| **Lager** | Ort, Halle, Regal, Platz in [`database/migrations/067_stock_structure.sql`](../database/migrations/067_stock_structure.sql). Keine Lage auf einer Fläche. | Welle 2 setzt vorhandene Sätze auf den Plan. Welle 1 liest sie nicht. |
| **Arbeitsplatz** | [`database/migrations/085_work_centers.sql`](../database/migrations/085_work_centers.sql): `dg_work_centers` mit `space_m2` und `kw`. Keine Länge, keine Breite, kein Grundriss. | Welle 3. `space_m2` ist Fläche, kein Rechteckmaß. |
| **Fließlinie** | [`database/migrations/159_production_lines.sql`](../database/migrations/159_production_lines.sql): Linie und Stationen, ohne Grundriss. | Bleibt in Welle 1 unsichtbar. |
| **Anlagenbuch** | [`database/migrations/175_fixed_assets.sql`](../database/migrations/175_fixed_assets.sql): Karte ohne Standortkoordinate. Team-Inventar hat Fundort, keine Planlage. | Welle 1 ändert keine Anlage und keine AfA. |
| **Artikelmaße** | Eigenschaften `laenge_mm`, `breite_mm`, `hoehe_mm` in [`database/migrations/163_article_property_base_seeds.sql`](../database/migrations/163_article_property_base_seeds.sql), Gruppe `masse_gewicht`. | Später Maßvorschlag. Welle 1 speichert Planmaße selbst. |
| **Canvas / SVG** | Unterschrift: HTML-Canvas in `views/partials/contact-signature-history.php` und `assets/js/contact-signature-canvas.js`. Website-Baukasten: `views/modules/website-seite-form.php`, `assets/js/website-builder.js`. Rezeptur-Ablauf: SVG in `assets/js/recipe-flow.js`, nur Anzeige. Kein Planer. | Zeichenkern Welle 1: eigenes Vanilla-JS plus SVG. Die vorhandenen Flächen bleiben. |
| **UI** | Katalog plus eine Datei `assets/css/dg.css`. Kein `package.json`, kein TypeScript-Build. Fremdbibliotheken lokal unter `assets/js/vendor/`. Konva und Three.js fehlen. | Editor-Rahmen aus Katalog-Klassen. Feature-Klasse nur für die Zeichenfläche. |
| **Hilfe** | Einträge unter `locales/{sprache}/help/`. Feldhilfe öffnet den vorhandenen Eintrag. Regel: jedes neue oder geänderte Feld hat seinen Hilfe-Eintrag, bevor der Stand nach `dev` geht. | VP8 vor dem Gang nach `dev`. |
| **Hochladen** | Dev liest `/var/www/dg-crm/dev/`. Live-Code liegt in `/var/www/dg-crm/shared/`. Upload: `master` mit `bin/*-shared-core.sh` nach `shared/`, `dev` mit `--dev` nach `dev/`. | Diese Serie lädt den Code nicht selbst hoch. |

Es gibt keinen zweiten Mandanten-Workspace im Kern. Eine Instanz bleibt eine Domain mit eigener Datenbank.

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt ausführen.
2. Den **ganzen** Plan lesen. Andere IDs nicht bauen.
3. Gleicher Code für alle Instanzen. Kein Kundenname und keine Person aus einer Kundenakte in `src/`, `views/` oder sichtbaren Texten.
4. Grafisches Objekt und Stammdatensatz bleiben getrennt. Verschieben bucht nicht.
5. Speichern in ganzen Millimetern. Anzeige darf Meter sein. Gerundete Anzeigewerte werden nicht gespeichert.
6. Schalter aus: Daten bleiben, die Oberfläche zeigt sie nicht. Kein stilles Löschen.
7. Kein Plan-Code in der Endnutzer-UI. Texte kurz und deutsch. Sichtbarer Name: **Planer**.
8. UI: Katalog für Seite, Panel, Form, Tabelle, Button. Die Zeichenfläche darf eine Feature-Klasse nutzen. Guard grün.
9. Fremdsoftware nur legal, kostenlos, ohne Anmeldung und ohne API oder Cloud-Key von deren Seiten. Bibliothek nur lokal unter `assets/js/vendor/`, kein CDN. Gilt für den Konva-Fallback und jede spätere Bibliothek, auch Three.js. Stile in `assets/css/dg.css`.
10. Reihenfolge **VP0 → VP1 → … → VP9**. Agent: Commit + PR, **nicht** mergen. Migration erst in der Mini-ID, die sie nennt. Nummer = nächste freie auf `dev` zum Bauzeitpunkt.
11. Neue Klasse in `src/autoload.php` eintragen, und nur in der Mini-ID, die die Klasse anlegt.
12. Hilfe-Eintrag und Taste **Hilfe** gehören zu jedem neuen oder geänderten Feld, bevor der Branch nach `dev` geht.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | **Name:** Menü, Seite und Hilfe sagen **Planer**. Kein Plan-Code in der Oberfläche. |
| E2 | **Schalter:** eigener Schalter, Standard **aus**, wie beim Zeitplan. Ablage in den Einstellungen der Instanz. |
| E3 | **Recht:** eigenes Modul `planer` in den Abteilungsrechten, Stufen `none` / `partial` / `full`. Standard `none`. Administrator hat `full`. `partial` liest. `full` legt an und speichert. Katalogrecht allein öffnet den Planer nicht. |
| E4 | **Menü:** bei Schalter an und Recht unter **Warenwirtschaft** der Eintrag **Planer**. Seite ohne Schalter oder ohne Recht: zurück, keine Teilmaske. Kundenkonto sieht den Planer nicht. |
| E5 | **Trennung:** Rechteck und Stammsatz bleiben zwei Dinge. Optionale Referenz: Art plus Kennung auf Lagerplatz, Arbeitsplatz, Anlage oder Artikel. Welle 1 speichert die Referenz leer. Die Maske zum Setzen kommt mit der jeweiligen späteren Welle. |
| E6 | **Keine Buchung:** Verschieben, Drehen und Maßändern schreiben nur den Plan. Bestand, Belegung, AfA, Beleg und `space_m2` bleiben. |
| E7 | **Maß:** Lage, Breite, Höhe und Blattmaß als ganze Millimeter, ganze Zahl. Drehung als ganze Grad, 0 bis 359. Anzeige darf Meter mit Nachkommastellen zeigen. Gespeichert wird der Millimeterwert. |
| E8 | **Welle 1:** Plan anlegen, Rechteck zeichnen, wählen, verschieben, drehen, Maß ändern, speichern, neu laden, wieder öffnen. Ein Blatt je Plan. Weitere Formen später. |
| E9 | **Zeichenkern:** eigenes Vanilla-JS plus SVG, ohne neue Bibliothek. Konva nur, wenn der Editor ohne sie die Abnahme nicht schafft; dann lokal unter `assets/js/vendor/`, Lizenz MIT, mit Lizenzzeile. Kein CDN. Konva und jede spätere Bibliothek folgen Regel 9: legal, kostenlos, ohne Anmeldung, ohne API oder Cloud-Key von deren Seiten. |
| E10 | **Undo:** VP7 hält Rückgängig nur in der offenen Sitzung. Nach Speichern und neuem Laden beginnt die Sitzung leer. |
| E11 | **Prüfung:** benannte PHP-Selftests. Browser auf Dev erst am Blockende, Liste unten. |
| E12 | **Schnitt:** Eine Chat-Session baut eine Mini-ID. Der Agent merged nicht. |

### Status

| ID | Status |
|----|--------|
| VP0 | [x] 2026-12-24 Plan und Verweis in `TODOS.md`. |
| VP1 | [ ] Schalter, Menü, Recht, leere Seite, noch ohne Zeichenfläche |
| VP2 | [ ] Schema Plan, Blatt, Objekt, optionale Stammdaten-Referenz |
| VP3 | [ ] Speichern und Laden, serverseitige Prüfung, CSRF, Recht |
| VP4 | [ ] Editor-Rahmen im CRM-Katalog: Liste, Fläche, Eigenschaften |
| VP5 | [ ] Zoom, Verschieben der Ansicht, Raster, Millimeter |
| VP6 | [ ] Rechteck anlegen, wählen, verschieben, drehen, Maß ändern |
| VP7 | [ ] Rückgängig in der offenen Sitzung |
| VP8 | [ ] Hilfe-Einträge der neuen Felder |
| VP9 | [ ] Closeout und Smoke-Liste für den Menschen auf Dev |

---

## Prompt-Aufbau (verbindlich)

1. Git aktualisieren (`git fetch` / Stand `dev`).
2. **Ganzen** Plan `docs/PLANER-REST-PLAN.md` lesen. Danach **nur** die genannte Mini-ID.
3. Nur diese Mini-ID implementieren.
4. Testen: genannter Selftest und, bei UI, Guard `php bin/ui-form-spacing-selftest.php`.
5. Plan-Statushaken `[x]` setzen.
6. Commit, Push, Pull-Request gegen `dev`. **Nicht mergen.**

Chat-Vorlage:

```text
Planer VP1 laut docs/PLANER-REST-PLAN.md. Nur diese Mini-ID.
```

---

## Speichermodell (VP2)

Namen sind Vorgabe. Die Migration setzt die Vorgaben dieses Abschnitts um. Nummer = nächste freie auf `dev` zum Bauzeitpunkt. Bei VP0 war `197` die letzte. Kein Backfill. Keine Lage in den bestehenden Stamm-Tabellen.

**`dg_planner_plans`**

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `name` | kurze Bezeichnung |
| `created_at` / `updated_at` / `created_by` | Anlage |

**`dg_planner_sheets`**

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `plan_id` | Plan, FK. Welle 1: genau ein Blatt je Plan |
| `width_mm` / `height_mm` | Blattmaß, ganze Millimeter, größer als 0 |

**`dg_planner_objects`**

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `sheet_id` | Blatt, FK |
| `kind` | Welle 1 nur `rect` |
| `x_mm` / `y_mm` | Lage der linken oberen Ecke vor der Drehung, ganze Millimeter |
| `width_mm` / `height_mm` | Maß, ganze Millimeter, größer als 0 |
| `rotation_deg` | ganze Grad, 0 bis 359 |
| `label` | kurze Beschriftung, darf leer sein |
| `ref_kind` / `ref_id` | optional. Art `stock_place`, `work_center`, `fixed_asset` oder `article`. Leer = ohne Stammsatz |
| `sort_order` | Reihenfolge |
| `created_at` / `updated_at` | Anlage |

Löschen eines Plans entfernt Blatt und Objekte. Stammsätze bleiben. Fehlt der Stammsatz später, bleibt das Rechteck und die Referenz wird leer.

Schalter aus blendet die Seite. Die Tabellen bleiben.

---

## Mini-IDs

### VP0 — Plan

Dieser Text. Kein Code. Keine Migration. `TODOS.md` nennt den Planer im Backlog. Cutover bleibt vorn.

### VP1 — Schalter und Zugang

- Schalter in den Einstellungen, Standard aus. Sichtbarer Text **Planer**.
- Modul `planer` in den Abteilungsrechten, Standard `none`.
- Menüeintrag **Planer** unter Warenwirtschaft nur bei Schalter und Recht.
- Leere Seite im Katalog-Rahmen: Überschrift, Hinweis dass die Zeichenfläche folgt, Liste noch leer oder Platzhalter ohne Speichern.
- Ohne Schalter oder ohne Recht: zurück.
- Hilfe für den Schalter und das neue Recht, soweit die Maske Felder zeigt.
- Selftest: `php bin/planer-vp1-selftest.php`. Standard aus. Menü fehlt ohne Schalter. Menü fehlt ohne Recht. Seite ohne beides unerreichbar. Katalogrecht allein reicht nicht.

### VP2 — Schema

- Migration mit Plan, Blatt, Objekt und optionaler Referenz nach dem Speichermodell.
- Noch keine Seite, die speichert. Noch kein Editor.
- Selftest: `php bin/planer-vp2-selftest.php`. Tabellen und Spalten da. Stamm-Tabellen unverändert. Nummernkreis der Migration dokumentiert.

### VP3 — Speichern und Laden

- Plan anlegen, leeres Blatt mit Maß, Plan laden.
- Speichern nur mit CSRF, Schalter, Recht `full` und gültigen Millimetern.
- `partial` darf laden, nicht speichern.
- Ungültiges Maß, fehlendes CSRF, fremde Kennung: Ablehnung, Bestand unverändert.
- Noch keine Zeichenfläche. Eine schlichte Liste und ein Formular reichen.
- Selftest: `php bin/planer-vp3-selftest.php`. Speichern und Laden rund. CSRF fehlt = kein Schreiben. `partial` speichert nicht. Schalter aus = kein Zugang. Lagerbestand und Anlagenkarte unverändert.

### VP4 — Editor-Rahmen

- Eine Planseite: Liste der Objekte, Fläche, Eigenschaften.
- Katalog: `.dg-wrap`, `.dg-page-header`, `.dg-panel`, `.dg-form`, `.dg-table`, `.dg-button`. Submit in `.dg-form-actions`.
- Fläche als SVG-Rahmen, noch ohne die Werkzeuge aus VP5 und VP6. Objekte aus VP3 dürfen als Rechteck erscheinen, wenn schon welche da sind.
- Guard grün.
- Selftest: `php bin/planer-vp4-selftest.php`. Drei Bereiche da. Katalog-Klassen da. Ohne Recht keine Seite.

### VP5 — Ansicht

- Zoom, Verschieben der Ansicht, Raster, Anzeige in Millimeter oder Meter.
- Raster und Zoom ändern den gespeicherten Millimeterwert nicht.
- Selftest: `php bin/planer-vp5-selftest.php`. Umrechnung Meter und Millimeter. Speichern hält ganze Millimeter. Gerundete Anzeige wird nicht zurückgeschrieben.

### VP6 — Rechteck

- Rechteck anlegen, wählen, verschieben, drehen, Maß ändern.
- Eigenschaften zeigen Lage, Maß und Drehung. Speichern über VP3.
- Konva bleibt ungenutzt, solange SVG die Abnahme trägt. Wird Konva nötig, gilt Regel 9: lokal unter `assets/js/vendor/`, kein CDN, ohne API oder Cloud-Key.
- Selftest: `php bin/planer-vp6-selftest.php`. Anlegen, Verschieben, Drehen, Maß. Werte ganze Millimeter und ganze Grad. Stammsatz unverändert. Kein Lagerabgang, keine AfA, kein Beleg.

### VP7 — Rückgängig

- Rückgängig in der offenen Sitzung für Anlegen, Verschieben, Drehen, Maß.
- Nach Speichern und neuem Laden ist die Undo-Liste leer.
- Selftest: `php bin/planer-vp7-selftest.php`. Undo stellt den vorigen Stand der Sitzung her. Neu laden ohne Speichern verwirft ungespeicherte Schritte.

### VP8 — Hilfe

- Jedes neue oder geänderte Feld hat einen Eintrag unter `locales/de/help/` und `locales/en/help/`.
- Taste **Hilfe** an der Maske öffnet den vorhandenen Eintrag.
- Endnutzertext ohne Plan-Code.
- Selftest: `php bin/planer-vp8-selftest.php`. Einträge da. Taste an den Feldern. Kein zweiter Hilfe-Weg.

### VP9 — Closeout

- Plan-Haken. Kurze Smoke-Liste für den Menschen auf Dev.
- Kein Ausrollen in dieser ID, außer der Mensch das Ausrollen gesondert verlangt.
- Kein Feature-PHP.
- `TODOS.md` nur, wenn ein eigener Auftrag den Backlog-Stand nachzieht.

---

## Closeout der ersten Serie

Die erste Serie ist Welle 1: **VP0–VP9**. Sie endet, wenn der kleine Editor speichert, lädt und die Hilfe steht.

Welle 2 und Welle 3 gehören nicht zu diesem Closeout. three.js, DXF, IFC und die übrigen Nicht-Ziele auch nicht.

---

## Smoke Mensch (nach VP9, Dev)

Die Abnahme macht der Mensch nach dem Hochladen auf Dev. Offline-Selftests ersetzen diese Stichprobe nicht.

1. Schalter aus: Menü Planer fehlt, übriges CRM wie zuvor.
2. Schalter an, ohne Recht: Menü fehlt, Seite bleibt zu.
3. Schalter an und Recht: Plan anlegen, Rechteck zeichnen, speichern, neu laden, Rechteck liegt wieder da.
4. Verschieben, drehen, Maß ändern, speichern, erneut öffnen: dieselben Millimeter.
5. Rückgängig in der offenen Sitzung nimmt den letzten Schritt zurück. Nach neuem Laden ohne Speichern ist der ungespeicherte Schritt weg.
6. Nutzer mit Katalogrecht und ohne Planer-Recht sieht den Planer nicht.
7. Speichern ohne gültiges CSRF schreibt nicht.
8. Lagerbestand, Anlagenkarte und Beleg bleiben unverändert.
9. Schalter aus und wieder an: gespeicherte Pläne sind wieder da.
10. Hilfe an den neuen Feldern öffnet den Eintrag.

---

## Nicht-Ziele

| Thema | Grenze |
|-------|--------|
| Eigenes CAD-Produkt, Workspace, SaaS-Abo | Spätere eigene Entscheidung. Zuerst CRM-Modul. |
| TypeScript-Monorepo, `package.json` | Oberfläche bleibt PHP-View plus Vanilla-JS. |
| Konva als Start | Nur Fallback nach E9. Dann Regel 9: lokal unter `assets/js/vendor/`, kein CDN. |
| Three.js, DXF, IFC, PV, Produkt-Explosion, Offline-Sync, Plugin-Markt | Spätere Wellen, nicht Welle 1. Eine spätere Bibliothek, auch Three.js, folgt Regel 9. |
| Zweites Login, zweites Rechtssystem | Session, CSRF und Abteilungsrecht bleiben. |
| Lage in `dg_stock_*`, `dg_work_centers`, `dg_fixed_assets` | Der Plan hält die Lage. Der Stamm bleibt. |
| Bestand buchen, AfA rechnen, Beleg schreiben | Der Planer tut das nicht. |
| `space_m2` still überschreiben | Welle 3 vergleicht nur. |
| Kundenlogin, öffentliche Planseite | Bleibt intern. |
| Browser in jeder Mini-ID | Selftest dazwischen. Browser am Blockende. |

---

## Welle 2 — Grenze Lager

Eigener Plan nach VP9. Noch kein Bau in dieser Serie.

- Lagerhalle auf dem Plan zeichnen.
- Vorhandene Regale und Plätze setzen. Die Stammsätze in `dg_stock_shelves` und `dg_stock_places` bleiben die Quelle.
- Belegung nur lesen. Setzen auf dem Plan ändert `dg_stock_place_occupancy` nicht.
- Artikelmaße `laenge_mm` / `breite_mm` dürfen einen Vorschlag liefern. Der Mensch bestätigt.

---

## Welle 3 — Grenze Arbeitsplatz

Eigener Plan nach Welle 2. Noch kein Bau in dieser Serie.

- Arbeitsplatz mit Länge und Breite auf dem Plan.
- Bezug zu `dg_work_centers`.
- Gezeichnete Fläche mit `space_m2` vergleichen. Abweichung anzeigen. Den Stammsatz nicht still überschreiben.
- Fließlinie darf die Lage der Station lesen. Die Kette selbst bleibt in den Linienstammdaten.

---

## Später, nicht diese Serie

Ein Folgeauftrag darf Three.js, DXF, IFC, PV, Produkt-Explosion, Offline-Sync oder einen eigenen Verkauf aufnehmen. Er beginnt mit einem eigenen Plan. Jede spätere Bibliothek, auch Three.js, folgt Regel 9: legal, kostenlos, ohne Anmeldung, ohne API oder Cloud-Key von deren Seiten, nur lokal unter `assets/js/vendor/`, kein CDN. Anlagenstandort auf dem Plan ist ebenfalls ein eigener Auftrag. Diese Serie endet mit VP9.
