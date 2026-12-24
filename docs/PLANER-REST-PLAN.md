# Planer — Mini-ID-Plan (tokenarm, geldsparend, Qwen-tauglich)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.
> Ziel: im CRM Flächen zeichnen, speichern und wieder öffnen. Sichtbarer Name in Menü und Seite: **Planer**.
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md) · Guard `php bin/ui-form-spacing-selftest.php`.
> Hilfe: [`HILFE-REST-PLAN.md`](HILFE-REST-PLAN.md) · Feldhilfe [`VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md`](VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md).
> Fremdsoftware: [`AGENTS.md`](../AGENTS.md) §5. Nur legal, kostenlos, ohne Anmeldung und ohne API oder Cloud-Key von deren Seiten. Bibliothek nur lokal unter `assets/js/vendor/`, kein CDN. Gilt für den Konva-Fallback.
> Qwen-tauglich: dieser Text reicht. Kein früherer Chat. Dateipfade und Abnahme stehen an der Mini-ID.

Stand: **2026-12-24** — **VP0** dieser Plan. `docs/TODOS.md` nennt den Planer im Backlog. Cutover bleibt vorn. Als Nächstes **VP1**, erst nach Freigabe. Letzte Migration auf diesem `dev`-Stand: `197_user_notice_acks.sql`.

Geprüft am Stand `origin/dev` (`13eca095`). Die genannten Ist-Stellen stimmen.

Git: kurzer Branch von `dev`. Pull Request gegen `dev`. Dev `ganz-om.de` liest `/var/www/dg-crm/dev/`.

Diese Datei beschreibt die komplette erste Planer-Software: Schalter, Recht, Menü, Seite, Schema, Speichern, Laden, Editor, Rechteck, Undo, Hilfe, Closeout.

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Eine ID** | Ein Chat baut oder prüft nur die Mini-ID aus dem Prompt. |
| **Ganzen Plan lesen** | Fachziel, Ist, Regeln, Entscheidungen, Grenzen, eigene ID. Andere IDs nicht bauen. |
| **Nur genannte Dateien** | Öffnen und ändern nur **Lesen** und **Ändern** der eigenen Mini-ID. Der Selftest darf lesen, was er prüft. |
| **Benannter Selftest** | Jede Code-ID nennt `php bin/planer-vp<n>-selftest.php`. UI zusätzlich den Guard. |
| **Kein Vorgriff** | Keine Tabelle, Taste oder Maske einer anderen Mini-ID. |
| **Keine Subagenten** | Die Session arbeitet allein. Kein Extra-Agent, kein Browser-Agent, keine Suche über das ganze Repo. |
| **Kurze Sätze** | Ein Satz, eine Aussage. Keine neue Abkürzung. |
| **Browser am Blockende** | Dazwischen Selftest und HTTP. Browser auf Dev erst nach VP9, durch den Menschen. |
| **Geld** | Keine neue Bibliothek, außer dem Konva-Fallback nach E9. Kein Cloud-Dienst. Kein Upload in VP0–VP9. |

Token: 🟢 Docs · 🟡 Service/UI · 🔴 Schema, Rechte, Speichern

**Ohne Vorwissen:** Mini-ID, Plan-Code und Klassenname nicht in Menü, Seite oder Hilfe zeigen. Endnutzer sieht **Planer**. Eine schwächere Session führt die Mini-ID nur mit diesem Plan und den genannten Dateien aus.

---

## Fachziel (eine Story)

Eine berechtigte Person legt einen Plan an. Sie zeichnet ein Rechteck. Sie wählt es. Sie verschiebt es. Sie dreht es. Sie ändert das Maß. Sie speichert. Sie lädt neu. Sie öffnet den Plan wieder. Sie darf den Plan umbenennen und löschen.

Das Rechteck ist ein grafisches Objekt. Es zeigt auf keinen Stammsatz. Verschieben auf dem Plan bucht keinen Bestand. Es ändert keine AfA und keinen Beleg.

Diese Software endet beim kleinen Editor. Ein Plan hat genau ein Blatt. Die einzige Form ist das Rechteck.

---

## Ist (Anker — nicht neu bauen)

Anker bleiben. Der Planer baut sie nicht um. Diese Software liest und schreibt die Stamm-Tabellen nicht.

| Stelle | Stand auf `dev` | Nutzen für den Planer |
|--------|-----------------|------------------------|
| **Auth** | Session in [`src/App.php`](../src/App.php). Anmeldung in [`src/Auth/AuthService.php`](../src/Auth/AuthService.php). CSRF in [`src/Csrf.php`](../src/Csrf.php). | Seite nur nach Login. Speichern prüft CSRF. |
| **Rechte** | [`src/Department/DepartmentAccess.php`](../src/Department/DepartmentAccess.php). Menü [`src/Menu/MenuRegistry.php`](../src/Menu/MenuRegistry.php). Katalog und Lager brauchen `userCanManageArticleCatalog` und `canEdit`. Zeitplan: Baustein `gantt` in `order_fulfillment.modules`, Standard aus. `warenwirtschaftSection` blendet die Sektion heute ohne Katalogrecht aus. | Eigenes Recht und eigener Schalter. Menü und Seite nur bei Schalter und Recht. Planer hängt nicht am Katalogrecht. |
| **Rechte-Maske** | Abteilungen: [`views/settings/tab-departments.php`](../views/settings/tab-departments.php) liest `DepartmentAccess::MODULE_LABELS`. Hilfe der Modulrechte: `locales/de/help/einstellungen-abteilungen-departments-modules.json` und die englische Datei. | VP1 trägt `planer` in `MODULE_LABELS` ein. Die vorhandene Hilfe bleibt. |
| **Einstellungen** | Tabs in [`src/Settings/SettingsRegistry.php`](../src/Settings/SettingsRegistry.php). Rahmen [`views/modules/einstellungen.php`](../views/modules/einstellungen.php). POST in [`index.php`](../index.php). Muster Schalter: [`src/Settings/DateDisplaySettings.php`](../src/Settings/DateDisplaySettings.php), [`views/settings/tab-date-display.php`](../views/settings/tab-date-display.php). Textklasse [`src/Settings/SettingsUiText.php`](../src/Settings/SettingsUiText.php). | VP1 legt Tab `planer` in der Gruppe Lager an. |
| **Seite** | Route in [`index.php`](../index.php). Lager ohne Recht: `/app?page=lager` leitet nach `/app`. Skripte der Seite: [`views/layout/app.php`](../views/layout/app.php). | VP1 legt `/app?page=planer` an. Ohne Schalter oder ohne Recht: zurück nach `/app`. |
| **Texte** | Menütexte in `locales/de/frame.json` und `locales/en/frame.json`. Einstellungstexte in `locales/de/settings.json` und `locales/en/settings.json`. Seitentexte eines Moduls liegen in einer eigenen Datei, Muster `locales/de/orders.json`. | VP1 legt `locales/de/planner.json` und `locales/en/planner.json` an. |
| **Lager** | Ort, Halle, Regal, Platz in [`database/migrations/067_stock_structure.sql`](../database/migrations/067_stock_structure.sql). Keine Lage auf einer Fläche. | Diese Software liest und setzt keine Lagerplätze. |
| **Arbeitsplatz** | [`database/migrations/085_work_centers.sql`](../database/migrations/085_work_centers.sql): `dg_work_centers` mit `space_m2` und `kw`. Keine Länge, keine Breite, kein Grundriss. | Diese Software ändert `dg_work_centers` nicht. |
| **Fließlinie** | [`database/migrations/159_production_lines.sql`](../database/migrations/159_production_lines.sql): Linie und Stationen, ohne Grundriss. | Diese Software zeigt keine Fließlinie. |
| **Anlagenbuch** | [`database/migrations/175_fixed_assets.sql`](../database/migrations/175_fixed_assets.sql): Karte ohne Standortkoordinate. Team-Inventar hat Fundort, keine Planlage. | Diese Software ändert keine Anlage und keine AfA. |
| **Artikelmaße** | Eigenschaften `laenge_mm`, `breite_mm`, `hoehe_mm` in [`database/migrations/163_article_property_base_seeds.sql`](../database/migrations/163_article_property_base_seeds.sql), Gruppe `masse_gewicht`. | Diese Software speichert Planmaße selbst. Sie liest keine Artikelmaße. |
| **Canvas / SVG** | Unterschrift: HTML-Canvas in `views/partials/contact-signature-history.php` und `assets/js/contact-signature-canvas.js`. Website-Baukasten: `views/modules/website-seite-form.php`, `assets/js/website-builder.js`. Rezeptur-Ablauf: SVG in `assets/js/recipe-flow.js`, nur Anzeige. Kein Planer. | Zeichenkern: eigenes Vanilla-JS plus SVG. Die vorhandenen Flächen bleiben. |
| **UI** | Katalog plus eine Datei `assets/css/dg.css`. Kein `package.json`, kein TypeScript-Build. Fremdbibliotheken lokal unter `assets/js/vendor/`. Konva fehlt. | Editor-Rahmen aus Katalog-Klassen. Feature-Klasse nur für die Zeichenfläche. |
| **Hilfe** | Einträge unter `locales/{sprache}/help/`. Kennung bildet [`src/Help/HelpCatalog.php`](../src/Help/HelpCatalog.php) `fieldId`. Taste: [`views/partials/help-field.php`](../views/partials/help-field.php). Jedes neue oder geänderte Feld hat seinen Hilfe-Eintrag, bevor der Stand nach `dev` geht. | VP1 für den Schalter. VP8 für die Felder der Planseite. |
| **Laden** | Neue Klasse in [`src/autoload.php`](../src/autoload.php). | Nur in der Mini-ID, die die Klasse anlegt. |
| **Hochladen** | Dev liest `/var/www/dg-crm/dev/`. Live-Code liegt in `/var/www/dg-crm/shared/`. Upload: `master` mit `bin/*-shared-core.sh` nach `shared/`, `dev` mit `--dev` nach `dev/`. | VP0–VP9 laden den Code nicht selbst hoch. |

Es gibt keinen zweiten Mandanten-Workspace im Kern. Eine Instanz bleibt eine Domain mit eigener Datenbank.

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt ausführen.
2. Den **ganzen** Plan lesen. Andere IDs nicht bauen.
3. Gleicher Code für alle Instanzen. Kein Kundenname und keine Person aus einer Kundenakte in `src/`, `views/` oder sichtbaren Texten.
4. Das Rechteck bleibt ein grafisches Objekt. Es zeigt auf keinen Stammsatz. Verschieben bucht nicht.
5. Speichern in ganzen Millimetern. Anzeige darf Meter sein. Gerundete Anzeigewerte werden nicht gespeichert.
6. Schalter aus: Daten bleiben, die Oberfläche zeigt sie nicht. Kein stilles Löschen.
7. Kein Plan-Code in der Endnutzer-UI. Texte kurz und deutsch, englisch in `locales/en/`. Sichtbarer Name: **Planer**.
8. UI: Katalog für Seite, Panel, Form, Tabelle, Button. Die Zeichenfläche darf eine Feature-Klasse nutzen. Guard grün.
9. Fremdsoftware nur legal, kostenlos, ohne Anmeldung und ohne API oder Cloud-Key von deren Seiten. Bibliothek nur lokal unter `assets/js/vendor/`, kein CDN. Gilt für den Konva-Fallback. Stile in `assets/css/dg.css`.
10. Reihenfolge **VP0 → VP1 → … → VP9**. Agent: Commit + PR gegen `dev`, **nicht** mergen. Migration erst in VP2. Nummer = nächste freie auf `dev` zum Bauzeitpunkt.
11. Neue Klasse in `src/autoload.php` eintragen, und nur in der Mini-ID, die die Klasse anlegt.
12. Hilfe-Eintrag und Taste **Hilfe** gehören zu jedem neuen oder geänderten Feld, bevor der Branch nach `dev` geht.
13. Keine Subagenten. Nur die Dateien der Mini-ID.
14. Start nur, wenn die vorige Mini-ID `[x]` ist. Ausnahme: VP1 startet nach VP0.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | **Name:** Menü, Seite und Hilfe sagen **Planer**. Kein Plan-Code in der Oberfläche. |
| E2 | **Schalter:** SettingsStore-Schlüssel `planer`. Klasse `PlannerSettings` in `src/Settings/PlannerSettings.php`. Feld `enabled`, Standard `false`. Tab `planer`, Label **Planer**, Gruppe Lager in `SettingsRegistry`. Speichern nur Admin. POST-Feld `planer_save`. CSRF-Feld `_csrf`. `SettingsRegistry` mappt `planer_save` auf Tab `planer`. |
| E3 | **Recht:** Modul `planer` in `DepartmentAccess::MODULE_LABELS` und `defaultModules()`, Standard `none`. Stufen `none` / `partial` / `full`. Administrator hat `full`. `partial` liest Liste und Plan. `full` legt an, speichert, benennt um und löscht. Katalogrecht allein öffnet den Planer nicht. |
| E4 | **Menü:** Seite `planer`, Adresse `/app?page=planer`, View `views/modules/planer.php`. Bei Schalter an und Recht unter **Warenwirtschaft** der Eintrag **Planer**. `warenwirtschaftSection` darf den Eintrag nicht am Katalogrecht festmachen. Konto mit Schalter und Planer-Recht sieht den Eintrag auch ohne Katalogrecht. Seite ohne Schalter oder ohne Recht: zurück nach `/app`, keine Teilmaske. Kundenkonto sieht den Planer nicht. |
| E5 | **Objekt:** Das Rechteck ist nur Grafik. Es trägt keine Kennung auf Lagerplatz, Arbeitsplatz, Anlage oder Artikel. |
| E6 | **Keine Buchung:** Verschieben, Drehen und Maßändern schreiben nur den Plan. Bestand, Belegung, AfA, Beleg und `space_m2` bleiben. |
| E7 | **Maß:** Lage, Breite, Höhe und Blattmaß als ganze Millimeter, ganze Zahl. Drehung als ganze Grad, 0 bis 359. Anzeige darf Meter mit Nachkommastellen zeigen. Gespeichert wird der Millimeterwert. |
| E8 | **Umfang:** Plan anlegen, umbenennen, löschen, Rechteck zeichnen, wählen, verschieben, drehen, Maß ändern, speichern, neu laden, wieder öffnen. Ein Blatt je Plan. Blattmaß beim Anlegen: `width_mm` 1000, `height_mm` 1000. Nur die Form `rect`. |
| E9 | **Zeichenkern:** eigenes Vanilla-JS plus SVG, ohne neue Bibliothek. Datei ab VP4: `assets/js/planer-editor.js`. Einbindung in `views/layout/app.php`, wenn `$contentTemplate` `modules/planer` ist. Konva nur, wenn der Editor ohne sie die Abnahme nicht schafft; dann lokal unter `assets/js/vendor/`, Lizenz MIT, mit Lizenzzeile. Kein CDN. Konva folgt Regel 9. |
| E10 | **Undo:** VP7 hält Rückgängig nur in der offenen Sitzung. Nach Speichern und neuem Laden beginnt die Sitzung leer. |
| E11 | **Prüfung:** benannte PHP-Selftests. Browser auf Dev erst am Blockende, Liste unten. |
| E12 | **Schnitt:** Eine Chat-Session baut eine Mini-ID. Der Agent merged nicht. |
| E13 | **Speicherklasse:** ab VP3 `src/Planner/PlannerStore.php`. VP2 legt nur die Migration an. |
| E14 | **Texte:** Klasse `PlannerUiText` in `src/Planner/PlannerUiText.php`. Katalog `locales/de/planner.json` und `locales/en/planner.json`. Menü in den Frame-Dateien. Tab in den Settings-Dateien. |

### Status

| ID | Status | Token | Selftest |
|----|--------|-------|----------|
| VP0 | [x] 2026-12-24 Plan und Verweis in `TODOS.md`. | 🟢 | — |
| VP1 | [ ] Schalter, Menü, Recht, leere Seite, noch ohne Zeichenfläche | 🔴 | `php bin/planer-vp1-selftest.php` |
| VP2 | [ ] Schema Plan, Blatt, Rechteck | 🔴 | `php bin/planer-vp2-selftest.php` |
| VP3 | [ ] Speichern und Laden, serverseitige Prüfung, CSRF, Recht | 🔴 | `php bin/planer-vp3-selftest.php` |
| VP4 | [ ] Editor-Rahmen im CRM-Katalog: Liste, Fläche, Eigenschaften | 🟡 | `php bin/planer-vp4-selftest.php` |
| VP5 | [ ] Zoom, Verschieben der Ansicht, Raster, Millimeter | 🟡 | `php bin/planer-vp5-selftest.php` |
| VP6 | [ ] Rechteck anlegen, wählen, verschieben, drehen, Maß ändern | 🟡 | `php bin/planer-vp6-selftest.php` |
| VP7 | [ ] Rückgängig in der offenen Sitzung | 🟡 | `php bin/planer-vp7-selftest.php` |
| VP8 | [ ] Hilfe-Einträge der neuen Felder | 🟡 | `php bin/planer-vp8-selftest.php` |
| VP9 | [ ] Closeout und Smoke-Liste für den Menschen auf Dev | 🟢 | — |

---

## Prompt-Aufbau (verbindlich)

1. Git aktualisieren. `git fetch`. Stand `dev`.
2. Diesen ganzen Plan lesen: `docs/PLANER-REST-PLAN.md`.
3. Nur die genannte Mini-ID bauen.
4. Nur die Dateien unter **Lesen** und **Ändern** dieser Mini-ID öffnen.
5. Keine Subagenten.
6. Testen: genannter Selftest. Bei UI zusätzlich `php bin/ui-form-spacing-selftest.php`.
7. Plan-Statushaken `[x]` setzen. Datum dazu.
8. Commit, Push, Pull-Request gegen `dev`. **Nicht mergen.**

Chat-Vorlage:

```text
Planer VP1 laut docs/PLANER-REST-PLAN.md. Nur diese Mini-ID. Nur die genannten Dateien. Keine Subagenten.
```

---

## Speichermodell (VP2)

Namen sind Vorgabe. Die Migration setzt die Vorgaben dieses Abschnitts um. Nummer = nächste freie auf `dev` zum Bauzeitpunkt. Bei VP0 war `197` die letzte. Dateiname: `database/migrations/<n>_planner.sql`. Kein Backfill. Keine Lage in bestehenden Stamm-Tabellen.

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
| `plan_id` | Plan, FK, `ON DELETE CASCADE`. Genau ein Blatt je Plan |
| `width_mm` / `height_mm` | Blattmaß, ganze Millimeter, größer als 0 |

**`dg_planner_objects`**

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `sheet_id` | Blatt, FK, `ON DELETE CASCADE` |
| `kind` | nur `rect` |
| `x_mm` / `y_mm` | Lage der linken oberen Ecke vor der Drehung, ganze Millimeter |
| `width_mm` / `height_mm` | Maß, ganze Millimeter, größer als 0 |
| `rotation_deg` | ganze Grad, 0 bis 359 |
| `label` | kurze Beschriftung, darf leer sein |
| `sort_order` | Reihenfolge |
| `created_at` / `updated_at` | Anlage |

Löschen eines Plans entfernt Blatt und Objekte. Stammsätze bleiben unberührt, weil diese Software sie nicht verknüpft.

Schalter aus blendet die Seite. Die Tabellen bleiben.

---

## POST, Laden, Umbenennen, Löschen

CSRF-Feldname im ganzen CRM: `_csrf`. Prüfung: `Csrf::verify($_POST['_csrf'] ?? null)`. Fehlt oder falsch: kein Schreiben.

Liste laden und Plan öffnen sind GET. Sie brauchen kein CSRF.

| Schritt | Art | Adresse und Felder | Wer |
|---------|-----|--------------------|-----|
| Liste laden | GET | `/app?page=planer` | Schalter an, Recht `partial` oder `full` |
| Plan öffnen | GET | `/app?page=planer&plan_id=<id>` | wie Liste. Unbekannte oder ungültige `plan_id`: zurück zur Liste, kein Plan |
| Plan anlegen | POST | `/app?page=planer`. `_csrf`. `planer_create` = `1`. `name` | `full` |
| Plan speichern | POST | `/app?page=planer`. `_csrf`. `planer_plan_save` = `1`. `plan_id`. `name`. Ab VP6 zusätzlich die Objektfelder | `full` |
| Plan umbenennen | POST | derselbe Weg wie Speichern. Feld `name`. Blatt und Rechtecke bleiben | `full` |
| Plan löschen | POST | `/app?page=planer`. `_csrf`. `planer_delete` = `1`. `plan_id` | `full` |
| Schalter speichern | POST | Einstellungen, Tab `planer`. `_csrf`. `planer_save` = `1`. `enabled` = `1` wenn an | nur Admin |

`name` ist Pflicht, nach Trim nicht leer, höchstens 120 Zeichen. Sonst Ablehnung.

Umbenennen: ja. Speichern schreibt `name` neu. `partial` darf nicht umbenennen.

Löschen: ja. Der Plan verschwindet. Das eine Blatt und alle Rechtecke dieses Plans verschwinden mit. Andere Pläne bleiben. Stammsätze bleiben. `partial` darf nicht löschen.

Objektfelder ab VP6, je Rechteck Index `<i>` ab 0:

- `objects[<i>][id]` — leer bei neuem Rechteck, sonst die gespeicherte Objekt-`id` dieses Blatts
- `objects[<i>][kind]` — nur `rect`
- `objects[<i>][x_mm]`
- `objects[<i>][y_mm]`
- `objects[<i>][width_mm]`
- `objects[<i>][height_mm]`
- `objects[<i>][rotation_deg]`
- `objects[<i>][label]`
- `objects[<i>][sort_order]`

Eine Objekt-`id`, die nicht zu diesem Blatt gehört: Ablehnung. Eine fehlende bisherige Objekt-`id` in der Speichern-Liste: dieses Rechteck wird vom Blatt entfernt.

Blattmaß bleibt 1000 × 1000 mm. Speichern ändert `width_mm` und `height_mm` des Blatts nicht.

---

## Hilfe-Kennungen

Kennung bildet `HelpCatalog::fieldId`. Datei: `locales/de/help/<kennung>.json` und `locales/en/help/<kennung>.json`.

**VP1 legt an**

| Maske | `helpFieldPage` | `helpFieldTab` | `helpFieldName` | Kennung |
|-------|-----------------|----------------|-----------------|---------|
| Einstellungen, Tab Planer, Schalter | `einstellungen` | `planer` | `enabled` | `einstellungen-planer-enabled` |

Die Abteilungsseite zeigt eine neue Zeile **Planer**. Feldname `departments[<i>][modules][planer]`. Die Hilfe bleibt die vorhandene gemeinsame Taste. VP1 legt dafür keine neue Kennung an. Vorhandene Kennung: `einstellungen-abteilungen-departments-modules` aus `helpFieldName` `departments[][modules][]`. VP1 ändert diese Hilfedatei nicht.

Die leere Planer-Seite in VP1 hat kein Eingabefeld. VP1 legt dort keine Hilfe-Kennung an.

**VP8 legt an**

| Feld | `helpFieldPage` | `helpFieldName` | Kennung |
|------|-----------------|-----------------|---------|
| Planbezeichnung | `planer` | `name` | `planer-name` |
| Lage X | `planer` | `x_mm` | `planer-x-mm` |
| Lage Y | `planer` | `y_mm` | `planer-y-mm` |
| Breite Rechteck | `planer` | `width_mm` | `planer-width-mm` |
| Höhe Rechteck | `planer` | `height_mm` | `planer-height-mm` |
| Drehung | `planer` | `rotation_deg` | `planer-rotation-deg` |
| Beschriftung | `planer` | `label` | `planer-label` |

`helpFieldTab` auf der Planer-Seite bleibt leer. Der Schalter aus VP1 bleibt. Tasten ohne eigenes Feld, etwa Löschen und Rückgängig, bekommen keine Feldhilfe.

---

## Mini-IDs

Jede Mini-ID nennt Start, Lesen, Ändern, Tun, Nicht und Abnahme. Fehlt ein Pfad, wird er nicht geöffnet.

### VP0 — Plan

- Start: dieser Auftrag.
- Lesen: dieser Text. `docs/TODOS.md`.
- Ändern: `docs/PLANER-REST-PLAN.md`. `docs/TODOS.md` nur der Backlog-Verweis.
- Tun: Plan schreiben. Planer im Backlog nennen. Cutover bleibt vorn.
- Nicht: kein Code. Keine Migration.
- Abnahme: Plan liegt vor. `docs/TODOS.md` zeigt **Nächste Session** weiter **C3 / IC8–IC11**. Der Backlog-Verweis nennt VP0–VP9.
- Erledigt mit diesem Plan.

### VP1 — Schalter und Zugang

- Start: VP0 ist `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `docs/UI-KLASSENKATALOG.md`, `src/Settings/DateDisplaySettings.php`, `src/Settings/SettingsRegistry.php`, `src/Settings/SettingsUiText.php`, `src/Department/DepartmentAccess.php`, `src/Menu/MenuRegistry.php`, `src/Csrf.php`, `src/autoload.php`, `index.php`, `views/modules/einstellungen.php`, `views/settings/tab-date-display.php`, `views/settings/tab-order-fulfillment.php`, `views/settings/tab-departments.php`, `views/partials/help-field.php`, `locales/de/frame.json`, `locales/en/frame.json`, `locales/de/settings.json`, `locales/en/settings.json`, `locales/de/help/einstellungen-abteilungen-departments-modules.json`.
- Ändern: `src/Settings/PlannerSettings.php` neu, `src/Planner/PlannerUiText.php` neu, `src/Settings/SettingsRegistry.php`, `src/Department/DepartmentAccess.php`, `src/Menu/MenuRegistry.php`, `src/autoload.php`, `index.php` nur Einstellungs-POST, Laden der Planer-Einstellung und Route `planer`, `views/modules/einstellungen.php`, `views/settings/tab-planer.php` neu, `views/modules/planer.php` neu, `locales/de/planner.json` neu, `locales/en/planner.json` neu, `locales/de/frame.json`, `locales/en/frame.json`, `locales/de/settings.json`, `locales/en/settings.json`, `locales/de/help/einstellungen-planer-enabled.json` neu, `locales/en/help/einstellungen-planer-enabled.json` neu, `bin/planer-vp1-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Schalter Standard aus. Sichtbarer Text **Planer**. Modul `planer` Standard `none`. Menü nur bei Schalter und Recht. Leere Seite: Überschrift, Hinweis dass die Fläche noch leer ist, Liste leer, kein Speichern. Schalter speichern: POST, `_csrf`, `planer_save`, `enabled`. Nur Admin. `SettingsRegistry` mappt `planer_save` auf Tab `planer`. Hilfe am Schalter wie im Abschnitt Hilfe-Kennungen. Abteilungsseite zeigt die Zeile **Planer** aus `MODULE_LABELS`.
- Nicht: keine Migration. Keine Tabelle. Keine Zeichenfläche. Kein Speichern eines Plans. Katalogrecht öffnet den Planer nicht. `views/settings/tab-departments.php` bleibt, weil sie `MODULE_LABELS` liest. Keine neue Hilfe-Kennung für die Abteilungsseite.
- Abnahme: Selftest grün. Guard grün. Standard aus. Menü fehlt ohne Schalter. Menü fehlt ohne Recht. Seite ohne beides leitet nach `/app`. Katalogrecht allein reicht nicht. Planer-Recht ohne Katalogrecht zeigt den Eintrag, wenn der Schalter an ist. CSRF-Feld `_csrf`. Hilfe-Kennung `einstellungen-planer-enabled` da. Abteilungszeile **Planer** sichtbar.

### VP2 — Schema

- Start: VP1 ist `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `database/migrations/197_user_notice_acks.sql` nur als Muster für Dateikopf, Liste `database/migrations/`.
- Ändern: eine neue Datei `database/migrations/<n>_planner.sql` mit nächster freier Nummer, `bin/planer-vp2-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status und die vergebene Nummer.
- Tun: Tabellen `dg_planner_plans`, `dg_planner_sheets`, `dg_planner_objects` nach dem Speichermodell.
- Nicht: keine Seite, die speichert. Kein Editor. Keine Spalte für Stammsatz-Bezug. Keine Änderung an `dg_stock_locations`, `dg_stock_halls`, `dg_stock_shelves`, `dg_stock_places`, `dg_work_centers`, `dg_fixed_assets`, `dg_calendar_articles`.
- Abnahme: Selftest grün. Tabellen und Spalten da. Die genannten Stamm-Tabellen unverändert. Nummer im Plan dokumentiert.

### VP3 — Speichern und Laden

- Start: VP2 ist `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Csrf.php`, `src/Settings/PlannerSettings.php`, `src/Planner/PlannerUiText.php`, `src/Department/DepartmentAccess.php`, `src/Menu/MenuRegistry.php`, `src/autoload.php`, `index.php`, `views/modules/planer.php`, `docs/UI-KLASSENKATALOG.md`, `locales/de/planner.json`, `locales/en/planner.json`.
- Ändern: `src/Planner/PlannerStore.php` neu, `src/autoload.php`, `index.php` nur POST und Laden von `planer`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp3-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Liste laden per GET `/app?page=planer`. Plan öffnen per GET `/app?page=planer&plan_id=<id>`. Plan anlegen per POST `planer_create` mit `_csrf` und `name`. Leeres Blatt mit Maß 1000 × 1000 mm. Speichern per POST `planer_plan_save` mit `_csrf`, `plan_id` und `name`. Umbenennen ist dieses Speichern von `name`. Löschen per POST `planer_delete` mit `_csrf` und `plan_id`. Schreiben nur mit Schalter, Recht `full` und gültigem `_csrf`. `partial` darf Liste und Plan laden, nicht anlegen, speichern, umbenennen oder löschen. Schlichte Liste und Formular. Katalog-Klassen. Submit in `.dg-form-actions`. Feldnamen wie im Abschnitt POST, Laden, Umbenennen, Löschen.
- Nicht: keine Zeichenfläche. Kein Zoom. Kein Rechteck-Werkzeug. Kein Stammsatz-Feld. Keine Objektfelder. Blattmaß bleibt 1000 × 1000 mm.
- Abnahme: Selftest grün. Guard grün. Anlegen, Liste, Öffnen, Speichern, Umbenennen und Löschen rund. CSRF fehlt = kein Schreiben. `partial` speichert nicht, benennt nicht um, löscht nicht. Schalter aus = kein Zugang. Leerer `name` = Ablehnung. Unbekannte oder ungültige `plan_id` = Ablehnung. Löschen entfernt Plan, Blatt und Rechtecke dieses Plans. Lagerbestand und Anlagenkarte unverändert.

### VP4 — Editor-Rahmen

- Start: VP3 ist `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `docs/UI-KLASSENKATALOG.md`, `views/modules/planer.php`, `views/layout/app.php`, `assets/css/dg.css`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`.
- Ändern: `views/modules/planer.php`, `assets/js/planer-editor.js` neu, `views/layout/app.php` nur Einbindung von `planer-editor.js`, `assets/css/dg.css` nur Feature-Klasse der Fläche, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp4-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: eine Planseite mit Liste der Objekte, SVG-Fläche, Eigenschaften. Katalog: `.dg-wrap`, `.dg-page-header`, `.dg-panel`, `.dg-form`, `.dg-table`, `.dg-button`. Submit in `.dg-form-actions`. Objekte aus VP3 dürfen als Rechteck erscheinen.
- Nicht: kein Zoom. Kein Raster. Kein Anlegen, Verschieben, Drehen, Maßändern. Das baut VP5 und VP6.
- Abnahme: Selftest grün. Guard grün. Drei Bereiche da. Katalog-Klassen da. Ohne Recht keine Seite. Skript nur auf der Planer-Seite.

### VP5 — Ansicht

- Start: VP4 ist `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `assets/js/planer-editor.js`, `views/modules/planer.php`, `assets/css/dg.css`, `locales/de/planner.json`, `locales/en/planner.json`.
- Ändern: `assets/js/planer-editor.js`, `views/modules/planer.php` nur Ansichtssteuerung, `assets/css/dg.css` nur falls die Fläche das braucht, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp5-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Zoom, Verschieben der Ansicht, Raster, Anzeige in Millimeter oder Meter.
- Nicht: Raster und Zoom ändern den gespeicherten Millimeterwert nicht. Noch kein neues Rechteck-Werkzeug.
- Abnahme: Selftest grün. Umrechnung Meter und Millimeter. Speichern hält ganze Millimeter. Gerundete Anzeige wird nicht zurückgeschrieben.

### VP6 — Rechteck

- Start: VP5 ist `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `assets/js/planer-editor.js`, `views/modules/planer.php`, `src/Planner/PlannerStore.php`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`.
- Ändern: `assets/js/planer-editor.js`, `views/modules/planer.php`, `src/Planner/PlannerStore.php`, `index.php` nur Speichern der Objekte, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp6-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status. Konva nur nach E9, dann zusätzlich die Datei unter `assets/js/vendor/` und die Lizenzzeile in derselben Vendor-Datei oder einer daneben liegenden Lizenzdatei.
- Tun: Rechteck anlegen, wählen, verschieben, drehen, Maß ändern. Eigenschaften zeigen Lage, Maß und Drehung. Speichern bleibt POST `planer_plan_save` mit `_csrf` und `plan_id`. Dazu die Objektfelder `objects[<i>][id]`, `objects[<i>][kind]`, `objects[<i>][x_mm]`, `objects[<i>][y_mm]`, `objects[<i>][width_mm]`, `objects[<i>][height_mm]`, `objects[<i>][rotation_deg]`, `objects[<i>][label]`, `objects[<i>][sort_order]`.
- Nicht: Konva bleibt ungenutzt, solange SVG die Abnahme trägt. Kein Stammsatz setzen. Kein Lagerabgang, keine AfA, kein Beleg. Keine zweite Form.
- Abnahme: Selftest grün. Anlegen, Verschieben, Drehen, Maß. Werte ganze Millimeter und ganze Grad. Objekt-`id` eines anderen Blatts = Ablehnung. Stammsatz unverändert. Kein Lagerabgang, keine AfA, kein Beleg.

### VP7 — Rückgängig

- Start: VP6 ist `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `assets/js/planer-editor.js`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`.
- Ändern: `assets/js/planer-editor.js`, `views/modules/planer.php` nur Undo-Taste, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp7-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Rückgängig in der offenen Sitzung für Anlegen, Verschieben, Drehen, Maß. Sichtbarer Text **Rückgängig**.
- Nicht: kein Undo über Speichern hinweg. Keine Server-Historie.
- Abnahme: Selftest grün. Undo stellt den vorigen Stand der Sitzung her. Nach Speichern und neuem Laden ist die Undo-Liste leer. Neu laden ohne Speichern verwirft ungespeicherte Schritte.

### VP8 — Hilfe

- Start: VP7 ist `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Help/HelpCatalog.php`, `views/partials/help-field.php`, `views/modules/planer.php`, `views/settings/tab-planer.php`, `locales/de/help/einstellungen-lager-struktur-name.json` und `locales/en/help/einstellungen-lager-struktur-name.json` nur als Muster, `locales/de/help/einstellungen-planer-enabled.json`.
- Ändern: `views/modules/planer.php` nur Hilfe-Tasten, `bin/planer-vp8-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status, und diese Hilfe-Dateien neu in `locales/de/help/` und `locales/en/help/`:
  - `planer-name.json`
  - `planer-width-mm.json`
  - `planer-height-mm.json`
  - `planer-x-mm.json`
  - `planer-y-mm.json`
  - `planer-rotation-deg.json`
  - `planer-label.json`
- Tun: jedes neue Feld der Planseite hat einen Eintrag. Taste **Hilfe** öffnet den vorhandenen Eintrag. Kennungen wie im Abschnitt Hilfe-Kennungen, Tabelle VP8. `helpFieldPage` `planer`. `helpFieldTab` leer. `helpFieldName`: `name`, `x_mm`, `y_mm`, `width_mm`, `height_mm`, `rotation_deg`, `label`. Endnutzertext ohne Plan-Code. Der Schalter aus VP1 bleibt.
- Nicht: kein zweiter Hilfe-Weg. Keine neue Hilfeseite. Keine Hilfe für ein Stammsatz-Feld. Keine neue Kennung für die Abteilungsseite. Keine Feldhilfe an Löschen oder Rückgängig.
- Abnahme: Selftest grün. Guard grün. Die sieben Einträge da, Deutsch und Englisch. Taste an den Feldern. Kennung gleich `HelpCatalog::fieldId`. `einstellungen-planer-enabled` bleibt.

### VP9 — Closeout

- Start: VP8 ist `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `docs/TODOS.md`.
- Ändern: `docs/PLANER-REST-PLAN.md`. `docs/TODOS.md` nur, wenn ein eigener Auftrag den Backlog-Stand nachzieht.
- Tun: Plan-Haken. Smoke-Liste unten bleibt die Abnahme für den Menschen.
- Nicht: kein Feature-PHP. Kein Ausrollen, außer der Mensch verlangt es gesondert. Kein Browser durch den Agenten.
- Abnahme: VP0–VP8 stehen auf `[x]`. Smoke-Liste ist vollständig. Diese Software endet hier.

---

## Closeout

VP0–VP9 sind die ganze erste Planer-Software. Sie endet, wenn der kleine Editor speichert, lädt und die Hilfe steht.

---

## Smoke Mensch (nach VP9, Dev)

Die Abnahme macht der Mensch nach dem Hochladen auf Dev. Offline-Selftests ersetzen diese Stichprobe nicht.

1. Schalter aus: Menü Planer fehlt, übriges CRM wie zuvor.
2. Schalter an, ohne Recht: Menü fehlt, Seite bleibt zu.
3. Schalter an und Recht: Plan anlegen, Rechteck zeichnen, speichern, neu laden, Rechteck liegt wieder da. Plan umbenennen, speichern, neuer Name bleibt. Plan löschen: Plan, Blatt und Rechteck sind weg.
4. Verschieben, drehen, Maß ändern, speichern, erneut öffnen: dieselben Millimeter.
5. Rückgängig in der offenen Sitzung nimmt den letzten Schritt zurück. Nach neuem Laden ohne Speichern ist der ungespeicherte Schritt weg.
6. Nutzer mit Katalogrecht und ohne Planer-Recht sieht den Planer nicht.
7. Speichern ohne gültiges CSRF schreibt nicht.
8. Lagerbestand, Anlagenkarte und Beleg bleiben unverändert.
9. Schalter aus und wieder an: gespeicherte Pläne sind wieder da.
10. Hilfe an den neuen Feldern öffnet den Eintrag.

---

## Grenzen dieser Software

| Thema | Grenze |
|-------|--------|
| Eigenes CAD-Produkt, Workspace, SaaS-Abo | Diese Software ist ein CRM-Modul. |
| TypeScript, `package.json` | Oberfläche bleibt PHP-View plus Vanilla-JS. |
| Konva als Start | Start ist SVG. Konva nur Fallback nach E9, lokal, Regel 9. |
| Three.js, DXF, IFC, PV, Verkauf | Gehört nicht in diese Software. |
| Lagerhalle, Regal, Platz auf dem Plan | Gehört nicht in diese Software. Lager bleibt in `dg_stock_*`. |
| Arbeitsplatz mit Länge und Breite | Gehört nicht in diese Software. `dg_work_centers` bleibt. |
| Anlagenstandort auf dem Plan | Gehört nicht in diese Software. |
| Fließlinie auf dem Plan | Gehört nicht in diese Software. |
| Zweites Login, zweites Rechtssystem | Session, CSRF und Abteilungsrecht bleiben. |
| Lage in Stamm-Tabellen | Der Plan hält die Lage. Der Stamm bleibt. |
| Bestand buchen, AfA rechnen, Beleg schreiben | Der Planer tut das nicht. |
| `space_m2` überschreiben | Der Planer schreibt `space_m2` nicht. |
| Kundenlogin, öffentliche Planseite | Bleibt intern. |
| Blattmaß ändern | Blatt bleibt 1000 × 1000 mm. |
| Andere Form als Rechteck | Diese Software kennt nur `rect`. |
| Browser in jeder Mini-ID | Selftest dazwischen. Browser am Blockende. |
| Subagenten in einer Mini-ID | Die Session arbeitet allein. |
