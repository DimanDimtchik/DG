# Rezeptur-Erweiterung — Mini-ID-Plan (tokenarm, geldsparend, Qwen-tauglich)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.
> Sichtbarer Name in Menü und Seite: **Rezeptur**. Die neue Fläche heißt **Standorte**.
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md) · Guard `php bin/ui-form-spacing-selftest.php`.
> Hilfe: Taste **Hilfe** an jedem neuen Feld. Einträge unter `locales/{sprache}/help/`.
> Fremdsoftware: [`AGENTS.md`](../AGENTS.md) §5. Nur legal, kostenlos, ohne Anmeldung, ohne API oder Cloud-Key. Bibliothek nur lokal unter `assets/js/vendor/`, kein CDN.
> Qwen-tauglich: dieser Text reicht. Kein früherer Chat. Dateipfade und Abnahme stehen an der Mini-ID.
> Diese Datei ist der ganze Plan. Stamm, Zuordnung, Lager-Lesen, 2D und 3D stehen hier. Kein zweiter Plan.

Stand: **2026-12-24** — **RX0** dieser Plan. Als Nächstes **RX1**, erst nach Freigabe. Letzte Migration auf diesem `dev`-Stand: `200_order_job_acceptance_proof.sql`.

Geprüft am Stand `origin/dev` (`e580d699`). Die genannten Ist-Stellen stimmen.

Git: kurzer Branch von `dev`. Pull Request gegen `dev`. Dev liest `/var/www/dg-crm/dev/`.

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Eine ID** | Ein Chat baut oder prüft nur die Mini-ID aus dem Prompt. |
| **Ganzen Plan lesen** | Fachziel, Ist, Regeln, Entscheidungen, Speichermodell, eigene ID. Andere IDs nicht bauen. |
| **Nur genannte Dateien** | Öffnen und ändern nur **Lesen** und **Ändern** der eigenen Mini-ID. Der Selftest darf lesen, was er prüft. |
| **Benannter Selftest** | Jede Code-ID nennt `php bin/rezeptur-rx<n>-selftest.php`. UI zusätzlich den Guard. |
| **Kein Vorgriff** | Keine Tabelle, Taste oder Maske einer anderen Mini-ID. |
| **Keine Subagenten** | Die Session arbeitet allein. |
| **Kurze Sätze** | Ein Satz, eine Aussage. Kein Plan-Code in der Oberfläche. |
| **Browser am Blockende** | Dazwischen Selftest und HTTP. Browser auf Dev erst nach RX40, durch den Menschen. |

Token: 🟢 Docs · 🟡 Service/UI · 🔴 Schema, Rechte, Speichern

**Ohne Vorwissen:** Mini-ID und Klassenname nicht in Menü, Seite oder Hilfe zeigen. Endnutzer sieht **Rezeptur** und **Standorte**.

---

## Fachziel

Eine berechtigte Person öffnet die Rezeptur und geht auf **Standorte**. Sie legt Grundstücke an. Ein Grundstück trägt Flächen und Gebäude. Ein Gebäude trägt Etagen. Eine Etage trägt Räume. Ein Raum kann ein Büro, ein Abstellraum, eine Heizung, eine Halle oder eine andere Art sein. Ein Raum ohne Arbeitsplatz bleibt erlaubt.

Der Arbeitsplatz ist ein eigener Satz. Er kann eine oder mehrere Personen aufnehmen: Mitarbeiter, Subunternehmer, freie Mitarbeiter. Jede Person an der Arbeit ist eine Arbeitsstelle. Die Arbeitsstelle hat einen Platz oder kommt ohne Platz aus, etwa im Außendienst. Inventar hängt an Arbeitsplatz, Arbeitsstelle, Raum, Gebäudeteil oder Fahrzeug. Tapete, Boden, Lampen und Steckdosen gehören zum Raum.

Eine Linie läuft vollautomatisch oder wird von einer oder mehreren Arbeitsstellen bedient. Die vorhandene Maschine bleibt der Kostensatz und hängt am Arbeitsplatz.

Das Lager bleibt in den Einstellungen. Die Rezeptur liest Ort, Halle, Regal und Platz und legt daraus eine Lagersicht als Entwurf an. Vor **Aktiv** müssen Maße und Lage vollständig sein. Bestand und Bewegung bleiben im Lager.

Unfertige Sätze haben den Status **Entwurf**. Vollständige Sätze haben den Status **Aktiv**. Die Übersicht zeigt Grundstücke, darunter jedes Gebäude, darunter Etage, Raum und Arbeitsplatz, jeweils als Akkordeon.

Jedes Objekt erscheint am Ende als 2D-Zeichnung oder als 3D-Objekt. Die Daten des gewählten Objekts stehen neben oder unter der Zeichnung.

Verbrauch wird erfasst und angezeigt. Diese Serie bucht keinen Bestand, keine AfA und keinen Beleg.

---

## Ist (Anker — nicht neu bauen)

| Stelle | Stand auf `dev` | Nutzen |
|--------|-----------------|--------|
| **Rezeptur** | [`views/modules/rezeptur.php`](../views/modules/rezeptur.php). Recht und Flag in [`src/Menu/MenuRegistry.php`](../src/Menu/MenuRegistry.php) `canAccess` für `rezeptur`. | Standorte hängen an demselben Recht. |
| **Rezept** | [`src/Recipe/RecipeRepository.php`](../src/Recipe/RecipeRepository.php), Tabellen `dg_recipes`, `dg_recipe_bom`, `dg_recipe_routing`. | Bleibt. Standorte ersetzen die Kalkulation nicht. |
| **Maschine** | [`src/Recipe/WorkCenterRepository.php`](../src/Recipe/WorkCenterRepository.php), `dg_work_centers`: Name, Preis, Stunden, kW, Fläche, Personal. Kein Ort. | RX22 hängt die Maschine an den Arbeitsplatz. Kostensatz bleibt. |
| **Linie** | [`src/Recipe/ProductionLineStore.php`](../src/Recipe/ProductionLineStore.php), `dg_production_lines`, Stationen, optional `recipe_id`. | RX21 setzt Betrieb automatisch oder bedient. Linie bleibt. |
| **Lagerstruktur** | Einstellungen, Tab `lager-struktur`, [`views/settings/tab-lager-struktur.php`](../views/settings/tab-lager-struktur.php), [`src/Inventory/StockStructureRepository.php`](../src/Inventory/StockStructureRepository.php). Ort, Halle, Regal, Platz. | Pflege bleibt dort. RX25 liest. |
| **Lagerbestand** | [`views/modules/lager.php`](../views/modules/lager.php), [`src/Inventory/StockPlaceService.php`](../src/Inventory/StockPlaceService.php). | RX29 liest Belegung. Keine Buchung. |
| **Team-Inventar** | `dg_team_assets`, [`src/Hr/TeamAssetLocationService.php`](../src/Hr/TeamAssetLocationService.php), [`src/Hr/TeamRepository.php`](../src/Hr/TeamRepository.php). Fahrzeug, Gerät, Fundort. | RX23 ordnet zu. Fundort bleibt. |
| **Kontakt** | [`src/Contact/ContactRepository.php`](../src/Contact/ContactRepository.php). Rolle Mitarbeiter vorhanden. | RX19 und RX20 hängen die Person an. |
| **Akkordeon** | `.dg-form-accordion` in [`assets/css/dg.css`](../assets/css/dg.css). | RX14 nutzt diese Klasse. |
| **Texte** | [`locales/de/warehouse.json`](../locales/de/warehouse.json), [`locales/en/warehouse.json`](../locales/en/warehouse.json), [`src/Inventory/WarehouseUiText.php`](../src/Inventory/WarehouseUiText.php). | Neue Wörter dort. |
| **Hilfe** | [`views/partials/help-field.php`](../views/partials/help-field.php), [`src/Help/HelpCatalog.php`](../src/Help/HelpCatalog.php). | Jedes neue Feld in derselben ID. |
| **Laden** | [`src/autoload.php`](../src/autoload.php). | Neue Klasse nur in der ID, die sie anlegt. |
| **Seite** | [`index.php`](../index.php). | Neue Route `rezeptur-standorte`. |

---

## Regeln

1. Nur die eine Mini-ID aus dem Prompt ausführen.
2. Den ganzen Plan lesen. Andere IDs nicht bauen.
3. Gleicher Code für alle Instanzen. Kein Kundenname und keine Person aus einer Kundenakte in `src/`, `views/` oder sichtbaren Texten.
4. Lagerpflege bleibt in den Einstellungen. Die Rezeptur liest und ergänzt Maße und Lage der Lagersicht.
5. Verschieben in der Zeichnung ändert keinen Bestand, keine AfA und keinen Beleg.
6. Speichern der Lage in ganzen Millimetern. Drehung in ganzen Grad, 0 bis 359.
7. Status **Entwurf** oder **Aktiv**. Aktiv nur, wenn die Pflichtangaben der Art vollständig sind.
8. Schalter der Rezeptur aus: die neuen Sätze bleiben, die Seite zeigt sie nicht.
9. UI: Katalog. Akkordeon `.dg-form-accordion`. Submit in `.dg-form-actions`. Guard grün.
10. Reihenfolge RX0 bis RX40. Agent: Commit und PR gegen `dev`, nicht mergen. Migration nur in der ID, die sie nennt. Nummer = nächste freie auf `dev` zum Bauzeitpunkt.
11. Neue Klasse in `src/autoload.php`, und nur in der ID, die die Klasse anlegt.
12. Hilfe-Eintrag und Taste **Hilfe** gehören zu jedem neuen Feld derselben ID.
13. Keine Subagenten. Nur die Dateien der Mini-ID.
14. Start nur, wenn die vorige Mini-ID `[x]` ist. RX1 startet nach RX0.
15. Konva zeichnet 2D. Three.js zeichnet 3D. Beide lesen dieselben Stammsätze.
16. CSRF-Feld `_csrf`. Schreiben ohne gültiges CSRF wird abgelehnt.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | **Ort im Menü:** Taste **Standorte** auf der Rezeptur. Seite `/app?page=rezeptur-standorte`. Kein eigener Menüpunkt. |
| E2 | **Recht:** dasselbe wie Rezeptur. Flag `features.rezeptur`. Katalogrecht und Bearbeiten. Kundenkonto sieht die Seite nicht. |
| E3 | **Ebenen:** Grundstück, Fläche, Gebäude, Etage, Raum, Arbeitsplatz, Arbeitsstelle. |
| E4 | **Fläche:** Grundstücksfläche um das Gebäude. Art fest: Wald, Strand, Parkplatz, Rasen, Rast, Sonstiges. Eigene Art erlaubt. |
| E5 | **Raum:** liegt auf einer Etage. Arten fest: Büro, Abstellraum, Heizung, Halle, Lagerraum, Verkauf, Wohnen, Sonstiges. Raum ohne Arbeitsplatz erlaubt. |
| E6 | **Halle:** Raum der Art Halle. Nutzung Produktion. Dieselbe Halle darf zusätzlich Lager sein. |
| E7 | **Arbeitsplatz:** eigener Satz an einem Raum. Mehrere Personen erlaubt. |
| E8 | **Arbeitsstelle:** eine Person an der Arbeit. Kontakt Pflicht, sobald die Stelle aktiv wird. Rolle: Mitarbeiter, Subunternehmer, freier Mitarbeiter. Platz optional. Ohne Platz ist Außendienst. |
| E9 | **Maschine:** `dg_work_centers` bleibt. Zuordnung zum Arbeitsplatz. Stundensatz bleibt an der Maschine. |
| E10 | **Linie:** `dg_production_lines` bleibt. Betrieb `automatisch` oder `bedient`. Bedient braucht mindestens eine Arbeitsstelle. |
| E11 | **Inventar:** zuordnen an Arbeitsplatz, Arbeitsstelle, Raum, Gebäudeteil oder Fahrzeug. Quelle Team-Inventar oder Bezeichnung. Keine Lagerbuchung. |
| E12 | **Raumbestandteil:** Tapete, Boden, Lampe, Steckdose, Sonstiges. Gehört zum Raum. Kein Inventarstück. |
| E13 | **Verbrauch:** Menge, Einheit, Bezeichnung, Datum, Notiz am Raum, Arbeitsplatz, Arbeitsstelle oder an der Linie. Nur Anzeige. |
| E14 | **Lager:** Einstellungen bleiben die Pflege. Rezeptur liest und legt die Lagersicht als Entwurf an. Aktiv nach vollständigen Maßen und Lage. |
| E15 | **Arten:** fester Katalog. Die Instanz legt eigene Arten an. |
| E16 | **Anlegen:** zuerst die Art wählen, dann den Satz. Neuer Satz startet als Entwurf. |
| E17 | **Übersicht:** Akkordeon Grundstück, darin Gebäude, darin Etage, darin Raum, darin Arbeitsplatz. |
| E18 | **Zeichnung:** 2D und 3D in dieser Serie. Daten neben oder unter der Zeichnung. |
| E19 | **2D:** Konva.js, MIT, `assets/js/vendor/konva.min.js` plus Lizenztext. Kein CDN. |
| E20 | **3D:** Three.js, MIT, `assets/js/vendor/three.module.js` plus Lizenztext. Kein CDN. |
| E21 | **Maß:** ganze Millimeter. Anzeige darf cm oder m sein. |
| E22 | **Keine Buchung:** kein Bestand, keine AfA, kein Beleg, kein Überschreiben von `space_m2`. |

### Status

| ID | Status | Token | Selftest |
|----|--------|-------|----------|
| RX0 | [x] 2026-12-24 Plan | 🟢 | — |
| RX1 | [ ] Zugang Standorte | 🟡 | `php bin/rezeptur-rx1-selftest.php` |
| RX2 | [ ] Schema Grundstück bis Raum | 🔴 | `php bin/rezeptur-rx2-selftest.php` |
| RX3 | [ ] Schema Arbeit, Inventar, Lager-Sicht, Lage | 🔴 | `php bin/rezeptur-rx3-selftest.php` |
| RX4 | [ ] Artenkatalog | 🟡 | `php bin/rezeptur-rx4-selftest.php` |
| RX5 | [ ] Grundstück anlegen | 🟡 | `php bin/rezeptur-rx5-selftest.php` |
| RX6 | [ ] Fläche anlegen | 🟡 | `php bin/rezeptur-rx6-selftest.php` |
| RX7 | [ ] Gebäude anlegen | 🟡 | `php bin/rezeptur-rx7-selftest.php` |
| RX8 | [ ] Etage anlegen | 🟡 | `php bin/rezeptur-rx8-selftest.php` |
| RX9 | [ ] Raum anlegen | 🟡 | `php bin/rezeptur-rx9-selftest.php` |
| RX10 | [ ] Halle und Nutzung | 🟡 | `php bin/rezeptur-rx10-selftest.php` |
| RX11 | [ ] Status Entwurf und Aktiv | 🟡 | `php bin/rezeptur-rx11-selftest.php` |
| RX12 | [ ] Eigene Art anlegen | 🟡 | `php bin/rezeptur-rx12-selftest.php` |
| RX13 | [ ] Speichern mit CSRF | 🔴 | `php bin/rezeptur-rx13-selftest.php` |
| RX14 | [ ] Akkordeon | 🟡 | `php bin/rezeptur-rx14-selftest.php` |
| RX15 | [ ] Arbeitsplatz anlegen | 🟡 | `php bin/rezeptur-rx15-selftest.php` |
| RX16 | [ ] Arbeitsstelle mit Platz | 🟡 | `php bin/rezeptur-rx16-selftest.php` |
| RX17 | [ ] Arbeitsstelle ohne Platz | 🟡 | `php bin/rezeptur-rx17-selftest.php` |
| RX18 | [ ] Mehrere Personen am Arbeitsplatz | 🟡 | `php bin/rezeptur-rx18-selftest.php` |
| RX19 | [ ] Rolle der Person | 🟡 | `php bin/rezeptur-rx19-selftest.php` |
| RX20 | [ ] Kontakt lesen | 🟡 | `php bin/rezeptur-rx20-selftest.php` |
| RX21 | [ ] Linie automatisch oder bedient | 🟡 | `php bin/rezeptur-rx21-selftest.php` |
| RX22 | [ ] Maschine am Arbeitsplatz | 🟡 | `php bin/rezeptur-rx22-selftest.php` |
| RX23 | [ ] Inventar zuordnen | 🟡 | `php bin/rezeptur-rx23-selftest.php` |
| RX24 | [ ] Raumbestandteil | 🟡 | `php bin/rezeptur-rx24-selftest.php` |
| RX25 | [ ] Lager lesen und Entwurf | 🟡 | `php bin/rezeptur-rx25-selftest.php` |
| RX26 | [ ] Lagermaße vervollständigen | 🟡 | `php bin/rezeptur-rx26-selftest.php` |
| RX27 | [ ] Lagersicht aktiv | 🟡 | `php bin/rezeptur-rx27-selftest.php` |
| RX28 | [ ] Regal und Platz lesen | 🟡 | `php bin/rezeptur-rx28-selftest.php` |
| RX29 | [ ] Bestand lesen | 🟡 | `php bin/rezeptur-rx29-selftest.php` |
| RX30 | [ ] Verbrauch erfassen | 🟡 | `php bin/rezeptur-rx30-selftest.php` |
| RX31 | [ ] 2D-Fläche | 🟡 | `php bin/rezeptur-rx31-selftest.php` |
| RX32 | [ ] 2D-Objekte | 🟡 | `php bin/rezeptur-rx32-selftest.php` |
| RX33 | [ ] Daten neben der Zeichnung | 🟡 | `php bin/rezeptur-rx33-selftest.php` |
| RX34 | [ ] Lage speichern | 🔴 | `php bin/rezeptur-rx34-selftest.php` |
| RX35 | [ ] 3D-Szene | 🟡 | `php bin/rezeptur-rx35-selftest.php` |
| RX36 | [ ] 3D-Objekte | 🟡 | `php bin/rezeptur-rx36-selftest.php` |
| RX37 | [ ] 2D und 3D derselbe Satz | 🟡 | `php bin/rezeptur-rx37-selftest.php` |
| RX38 | [ ] Zeichnung Entwurf und Aktiv | 🟡 | `php bin/rezeptur-rx38-selftest.php` |
| RX39 | [ ] Hilfe aller neuen Felder | 🟡 | `php bin/rezeptur-rx39-selftest.php` |
| RX40 | [ ] Closeout | 🟢 | `php bin/rezeptur-rx40-selftest.php` |

### Wellen

| Welle | IDs | Inhalt |
|-------|-----|--------|
| 1 Zugang | RX1 | Taste und leere Seite |
| 2 Schema | RX2–RX4 | Tabellen und Arten |
| 3 Stamm | RX5–RX14 | Anlegen, Status, Akkordeon |
| 4 Arbeit | RX15–RX22 | Arbeitsplatz, Stelle, Linie, Maschine |
| 5 Inventar und Lager | RX23–RX30 | Zuordnung, Bestandteil, Lager lesen, Verbrauch |
| 6 Zeichnung | RX31–RX38 | 2D, Daten, Lage, 3D |
| 7 Abschluss | RX39–RX40 | Hilfe und Closeout |

---

## Prompt-Aufbau

1. `git fetch`. Stand `dev`.
2. Diesen ganzen Plan lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`.
3. Nur die genannte Mini-ID bauen.
4. Nur die Dateien unter **Lesen** und **Ändern** öffnen.
5. Keine Subagenten.
6. Genannter Selftest. Bei UI zusätzlich `php bin/ui-form-spacing-selftest.php`.
7. Statushaken `[x]` und Datum.
8. Commit, Push, Pull Request gegen `dev`. Nicht mergen.

```text
Rezeptur RX1 laut docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md. Nur diese Mini-ID. Nur die genannten Dateien. Keine Subagenten.
```

---

## Speichermodell

Namen sind Vorgabe. Kein Backfill. Lager-Stamm bleibt in den vorhandenen Tabellen.

**RX2** `database/migrations/<n>_recipe_sites.sql`

`dg_recipe_sites`: `id`, `name`, `code`, `address`, `status` (`draft`, `active`), `notes`, `created_at`, `updated_at`

`dg_recipe_site_areas`: `id`, `site_id`, `kind`, `name`, `status`, `notes`

`dg_recipe_buildings`: `id`, `site_id`, `name`, `status`, `notes`

`dg_recipe_floors`: `id`, `building_id`, `name`, `level_no`, `status`

`dg_recipe_rooms`: `id`, `floor_id`, `building_id`, `kind`, `usage_extra`, `name`, `status`, `notes`

`dg_recipe_kinds`: `id`, `family` (`area`, `room`), `code`, `label`, `is_system`

**RX3** `database/migrations/<n>_recipe_site_work.sql`

`dg_recipe_workplaces`: `id`, `room_id`, `name`, `status`, `notes`

`dg_recipe_work_posts`: `id`, `workplace_id` NULL, `contact_id` NULL, `role_kind` (`employee`, `subcontractor`, `freelance`), `place_mode` (`placed`, `field`), `status`, `notes`

`dg_recipe_workplace_machines`: `workplace_id`, `work_center_id`

`dg_recipe_line_ops`: `line_id`, `room_id`, `mode` (`auto`, `manned`)

`dg_recipe_line_posts`: `line_id`, `work_post_id`

`dg_recipe_inventory_links`: `id`, `target_kind`, `target_id`, `team_asset_id` NULL, `label`

`dg_recipe_room_parts`: `id`, `room_id`, `part_kind` (`wall`, `floor`, `lamp`, `socket`, `other`), `description`

`dg_recipe_consumption`: `id`, `target_kind`, `target_id`, `label`, `qty`, `unit`, `used_on`, `note`

`dg_recipe_stock_views`: `id`, `source_kind` (`location`, `hall`, `shelf`, `place`), `source_id`, `status`, `width_mm`, `depth_mm`, `height_mm`

`dg_recipe_layouts`: `id`, `object_kind`, `object_id`, `x_mm`, `y_mm`, `z_mm`, `width_mm`, `depth_mm`, `height_mm`, `rotation_deg`

`status` ist `draft` oder `active`. Sichtbar: **Entwurf**, **Aktiv**.

Pflicht für Aktiv:

| Art | Pflicht |
|-----|---------|
| Grundstück | Name |
| Fläche | Name, Art, Grundstück |
| Gebäude | Name, Grundstück |
| Etage | Name, Gebäude |
| Raum | Name, Art, Etage |
| Arbeitsplatz | Name, Raum |
| Arbeitsstelle | Person, Rolle. Platz nur bei `placed`. |
| Lagersicht | Quelle, Breite, Tiefe, Höhe |
| Linie in der Halle | Halle, Betrieb. Bedient zusätzlich mindestens eine Arbeitsstelle. |

---

## Mini-IDs

Jede Mini-ID nennt Start, Lesen, Ändern, Tun, Nicht, Abnahme, Selftest. UI-IDs prüfen zusätzlich den Guard. Jedes neue Feld legt Hilfe Deutsch und Englisch an und setzt die Taste **Hilfe**.

### RX0 — Plan

- Start: dieser Auftrag.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `docs/TODOS.md`, `docs/REZEPTUR-MODUL.md`, `AGENTS.md`.
- Ändern: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `docs/TODOS.md` nur der Backlog-Verweis, `docs/REZEPTUR-MODUL.md` nur der Verweis.
- Tun: Ist festhalten. Plan schreiben. Backlog nennen. Cutover bleibt vorn.
- Nicht: kein Code. Keine Migration. Kein Merge.
- Abnahme: Plan liegt vor. Jede Mini-ID nennt Dateipfade.
- Selftest: keiner.
- Erledigt mit diesem Plan.

### RX1 — Zugang

- Start: RX0 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `src/Menu/MenuRegistry.php`, `index.php`, `views/modules/rezeptur.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `src/Inventory/WarehouseUiText.php`.
- Ändern: `src/Menu/MenuRegistry.php`, `index.php` nur Route `rezeptur-standorte`, `views/modules/rezeptur.php`, `views/modules/rezeptur-standorte.php` neu, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `bin/rezeptur-rx1-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Taste **Standorte** auf der Rezeptur. Leere Seite. Gleiches Recht wie Rezeptur. Ohne Recht zurück nach `/app`. Guard.
- Nicht: kein Schema. Kein Formular zum Speichern. Kein neuer Menüpunkt.
- Abnahme: Taste sichtbar mit Recht. Seite öffnet. Ohne Recht kein Zugang. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx1-selftest.php`

### RX2 — Schema Grundstück bis Raum

- Start: RX1 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `database/migrations/200_order_job_acceptance_proof.sql`.
- Ändern: `database/migrations/<n>_recipe_sites.sql` neu, `bin/rezeptur-rx2-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status und Nummer.
- Tun: Tabellen aus Speichermodell RX2. Fremdschlüssel Grundstück, Gebäude, Etage. `status` Standard `draft`. Systemarten Wald, Strand, Parkplatz, Rasen, Rast, Sonstiges, Büro, Abstellraum, Heizung, Halle, Lagerraum, Verkauf, Wohnen, Sonstiges.
- Nicht: keine Seite. Keine Änderung an `dg_stock_locations`, `dg_work_centers`, `dg_production_lines`.
- Abnahme: Tabellen und Systemarten da. Stamm-Tabellen unverändert. Selftest grün.
- Selftest: `php bin/rezeptur-rx2-selftest.php`

### RX3 — Schema Arbeit und Sicht

- Start: RX2 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `database/migrations/<n>_recipe_sites.sql`, `database/migrations/085_work_centers.sql`, `database/migrations/159_production_lines.sql`, `database/migrations/108_hr_teams.sql`, `database/migrations/067_stock_structure.sql`.
- Ändern: `database/migrations/<n>_recipe_site_work.sql` neu, `bin/rezeptur-rx3-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status und Nummer.
- Tun: Tabellen aus Speichermodell RX3. `workplace_id` an der Arbeitsstelle darf leer sein. Lager-Sicht zeigt auf die vorhandene Lager-Kennung, ohne die Lagertabelle zu ändern.
- Nicht: keine Seite. Kein Schreiben in Lager, Maschine oder Linie.
- Abnahme: Tabellen da. Selftest grün.
- Selftest: `php bin/rezeptur-rx3-selftest.php`

### RX4 — Artenkatalog

- Start: RX3 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/autoload.php`, `database/migrations/<n>_recipe_sites.sql`.
- Ändern: `src/Recipe/SiteKindRepository.php` neu, `src/autoload.php`, `bin/rezeptur-rx4-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Systemarten lesen. Liste nach Familie `area` und `room`.
- Nicht: keine eigene Art anlegen. Das ist RX12. Keine Maske.
- Abnahme: Katalog liefert die festen Arten. Selftest grün.
- Selftest: `php bin/rezeptur-rx4-selftest.php`

### RX5 — Grundstück

- Start: RX4 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/autoload.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteRepository.php` neu, `src/autoload.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-standort-name.json` neu, `locales/en/help/rezeptur-standort-name.json` neu, `locales/de/help/rezeptur-standort-code.json` neu, `locales/en/help/rezeptur-standort-code.json` neu, `locales/de/help/rezeptur-standort-address.json` neu, `locales/en/help/rezeptur-standort-address.json` neu, `bin/rezeptur-rx5-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Grundstück anlegen und listen. Name Pflicht. Status Entwurf. Hilfe. Guard.
- Nicht: kein Gebäude. Kein Aktiv.
- Abnahme: Grundstück speichern und wieder sehen. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx5-selftest.php`

### RX6 — Fläche

- Start: RX5 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteRepository.php`, `src/Recipe/SiteKindRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-flaeche-name.json` neu, `locales/en/help/rezeptur-flaeche-name.json` neu, `locales/de/help/rezeptur-flaeche-art.json` neu, `locales/en/help/rezeptur-flaeche-art.json` neu, `bin/rezeptur-rx6-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Fläche am Grundstück. Art aus dem Katalog. Mehrere Flächen je Grundstück. Hilfe. Guard.
- Nicht: keine eigene Art. Kein Gebäude.
- Abnahme: Zwei Flächen an einem Grundstück. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx6-selftest.php`

### RX7 — Gebäude

- Start: RX6 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-gebaeude-name.json` neu, `locales/en/help/rezeptur-gebaeude-name.json` neu, `bin/rezeptur-rx7-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Gebäude am Grundstück. Mehrere Gebäude. Beim Anlegen entsteht die Etage Erdgeschoss als Entwurf. Hilfe. Guard.
- Nicht: keine weitere Etage. Das ist RX8.
- Abnahme: Zwei Gebäude, jedes mit Erdgeschoss. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx7-selftest.php`

### RX8 — Etage

- Start: RX7 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-etage-name.json` neu, `locales/en/help/rezeptur-etage-name.json` neu, `locales/de/help/rezeptur-etage-nummer.json` neu, `locales/en/help/rezeptur-etage-nummer.json` neu, `bin/rezeptur-rx8-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Weitere Etage am Gebäude. Name und Nummer. Hilfe. Guard.
- Nicht: kein Raum.
- Abnahme: Zweite Etage speichern. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx8-selftest.php`

### RX9 — Raum

- Start: RX8 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteRepository.php`, `src/Recipe/SiteKindRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-raum-name.json` neu, `locales/en/help/rezeptur-raum-name.json` neu, `locales/de/help/rezeptur-raum-art.json` neu, `locales/en/help/rezeptur-raum-art.json` neu, `bin/rezeptur-rx9-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Raum auf der Etage. Art Büro, Abstellraum, Heizung, Lagerraum, Verkauf, Wohnen, Sonstiges. Raum ohne Arbeitsplatz speichern. Hilfe. Guard.
- Nicht: Halle ist RX10. Kein Arbeitsplatz.
- Abnahme: Abstellraum ohne Arbeitsplatz bleibt gespeichert. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx9-selftest.php`

### RX10 — Halle

- Start: RX9 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-halle-lager.json` neu, `locales/en/help/rezeptur-halle-lager.json` neu, `bin/rezeptur-rx10-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Raum der Art Halle. Nutzung Produktion. Haken **auch Lager**. Ein Gebäude darf Lager, Produktion und Verkauf zugleich tragen. Hilfe. Guard.
- Nicht: keine Lagerbuchung. Keine Linie.
- Abnahme: Halle mit Haken Lager speichern. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx10-selftest.php`

### RX11 — Entwurf und Aktiv

- Start: RX10 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `bin/rezeptur-rx11-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Status sichtbar. Aktiv nur bei vollständigen Pflichtangaben aus dem Speichermodell. Unvollständig bleibt Entwurf. Zurück auf Entwurf erlaubt.
- Nicht: Lagersicht ist RX27. Kein Löschen.
- Abnahme: Unvollständiger Satz wird nicht aktiv. Vollständiger Satz wird aktiv. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx11-selftest.php`

### RX12 — Eigene Art

- Start: RX11 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteKindRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteKindRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-eigene-art.json` neu, `locales/en/help/rezeptur-eigene-art.json` neu, `bin/rezeptur-rx12-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Eigene Art für Fläche oder Raum anlegen. Danach beim Anlegen wählbar. Systemart bleibt. Hilfe. Guard.
- Nicht: Systemart nicht löschen.
- Abnahme: Eigene Raumart anlegen und einem Raum geben. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx12-selftest.php`

### RX13 — CSRF

- Start: RX12 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Csrf.php`, `index.php`, `views/modules/rezeptur-standorte.php`, `src/Recipe/SiteRepository.php`.
- Ändern: `index.php` nur die POST-Zweige von `rezeptur-standorte`, `views/modules/rezeptur-standorte.php`, `bin/rezeptur-rx13-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Jedes Speichern prüft `_csrf`. Fehlt oder falsch: kein Schreiben.
- Nicht: keine neue Maske.
- Abnahme: POST ohne CSRF ändert nichts. Selftest grün.
- Selftest: `php bin/rezeptur-rx13-selftest.php`

### RX14 — Akkordeon

- Start: RX13 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `views/modules/rezeptur-standorte.php`, `assets/css/dg.css`, `src/Recipe/SiteRepository.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `views/modules/rezeptur-standorte.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `bin/rezeptur-rx14-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Akkordeon Grundstück. Darin Flächen und jedes Gebäude. Im Gebäude jede Etage. In der Etage jeder Raum. Status Entwurf oder Aktiv sichtbar. Klasse `.dg-form-accordion`. Guard.
- Nicht: kein Arbeitsplatz in der Liste. Das ist RX15.
- Abnahme: Zwei Grundstücke, im zweiten zwei Gebäude, getrennt aufklappbar. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx14-selftest.php`

### RX15 — Arbeitsplatz

- Start: RX14 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/autoload.php`, `src/Recipe/SiteRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteWorkRepository.php` neu, `src/autoload.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-arbeitsplatz-name.json` neu, `locales/en/help/rezeptur-arbeitsplatz-name.json` neu, `bin/rezeptur-rx15-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Arbeitsplatz am Raum. Mehrere Plätze je Raum. Raum ohne Platz bleibt erlaubt. Im Akkordeon unter dem Raum. Hilfe. Guard.
- Nicht: keine Person. Keine Maschine.
- Abnahme: Büro mit zwei Arbeitsplätzen. Abstellraum ohne Platz. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx15-selftest.php`

### RX16 — Arbeitsstelle mit Platz

- Start: RX15 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteWorkRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteWorkRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-arbeitsstelle-name.json` neu, `locales/en/help/rezeptur-arbeitsstelle-name.json` neu, `bin/rezeptur-rx16-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Arbeitsstelle an einem Arbeitsplatz. `place_mode` = `placed`. Name der Stelle. Hilfe. Guard.
- Nicht: kein Außendienst. Das ist RX17. Kontaktwahl ist RX20.
- Abnahme: Stelle am Platz speichern. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx16-selftest.php`

### RX17 — Arbeitsstelle ohne Platz

- Start: RX16 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteWorkRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteWorkRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-aussendienst.json` neu, `locales/en/help/rezeptur-aussendienst.json` neu, `bin/rezeptur-rx17-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Arbeitsstelle ohne Arbeitsplatz. `place_mode` = `field`. Sichtbar als **Außendienst**. Hilfe. Guard.
- Nicht: keinen Raum erzwingen.
- Abnahme: Stelle ohne Platz speichern und wieder sehen. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx17-selftest.php`

### RX18 — Mehrere Personen

- Start: RX17 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteWorkRepository.php`, `views/modules/rezeptur-standorte.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteWorkRepository.php`, `views/modules/rezeptur-standorte.php`, `bin/rezeptur-rx18-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Ein Arbeitsplatz nimmt mehrere Arbeitsstellen auf. Liste unter dem Platz.
- Nicht: keine neue Rolle. Das ist RX19.
- Abnahme: Zwei Stellen an einem Platz. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx18-selftest.php`

### RX19 — Rolle

- Start: RX18 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteWorkRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteWorkRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-stelle-rolle.json` neu, `locales/en/help/rezeptur-stelle-rolle.json` neu, `bin/rezeptur-rx19-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Rolle Mitarbeiter, Subunternehmer, freier Mitarbeiter. Hilfe. Guard.
- Nicht: keine Personalakte.
- Abnahme: Drei Rollen speicherbar. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx19-selftest.php`

### RX20 — Kontakt

- Start: RX19 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteWorkRepository.php`, `src/Contact/ContactRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteWorkRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-stelle-person.json` neu, `locales/en/help/rezeptur-stelle-person.json` neu, `bin/rezeptur-rx20-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Person aus den Kontakten wählen. Name lesen. Aktiv nur mit Person. Kontaktzeile bleibt unverändert. Hilfe. Guard.
- Nicht: keinen Kontakt anlegen. Keine Lohnabrechnung.
- Abnahme: Stelle mit Kontakt. `dg_contacts` unverändert. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx20-selftest.php`

### RX21 — Linie

- Start: RX20 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteWorkRepository.php`, `src/Recipe/ProductionLineStore.php`, `src/Recipe/SiteRepository.php`, `views/modules/rezeptur-standorte.php`, `views/modules/rezeptur-fliesslinien.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteWorkRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-linie-betrieb.json` neu, `locales/en/help/rezeptur-linie-betrieb.json` neu, `bin/rezeptur-rx21-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Vorhandene Linie lesen. Betrieb automatisch oder bedient. Bedient: eine oder mehrere Arbeitsstellen. Linie einer Halle zuordnen, `room_id` an `dg_recipe_line_ops`. Stationen bleiben. Hilfe. Guard.
- Nicht: keine neue Linie anlegen. Kein MES. `dg_production_lines` nur lesen, außer die Zuordnung liegt in `dg_recipe_line_ops` und `dg_recipe_line_posts`.
- Abnahme: Automatische Linie ohne Stelle. Bediente Linie mit zwei Stellen. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx21-selftest.php`

### RX22 — Maschine

- Start: RX21 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteWorkRepository.php`, `src/Recipe/WorkCenterRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteWorkRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-platz-maschine.json` neu, `locales/en/help/rezeptur-platz-maschine.json` neu, `bin/rezeptur-rx22-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Vorhandene Maschine dem Arbeitsplatz zuordnen. Name, kW und Fläche nur lesen. Hilfe. Guard.
- Nicht: `dg_work_centers` nicht ändern. Keinen Stundensatz neu rechnen.
- Abnahme: Zuordnung hält. Maschinensatz unverändert. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx22-selftest.php`

### RX23 — Inventar

- Start: RX22 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteWorkRepository.php`, `src/Hr/TeamRepository.php`, `src/Hr/TeamAssetLocationService.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteWorkRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-inventar.json` neu, `locales/en/help/rezeptur-inventar.json` neu, `bin/rezeptur-rx23-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Inventar zuordnen an Arbeitsplatz, Arbeitsstelle, Raum, Gebäudeteil oder Fahrzeug. Team-Inventar wählen oder Bezeichnung. Fundort des Team-Inventars bleibt. Hilfe. Guard.
- Nicht: kein Bestand buchen. Fundort in `dg_team_assets` nicht überschreiben.
- Abnahme: Drucker am Arbeitsplatz. Bezeichnung am Fahrzeug. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx23-selftest.php`

### RX24 — Raumbestandteil

- Start: RX23 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-raumteil-art.json` neu, `locales/en/help/rezeptur-raumteil-art.json` neu, `locales/de/help/rezeptur-raumteil-text.json` neu, `locales/en/help/rezeptur-raumteil-text.json` neu, `bin/rezeptur-rx24-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Am Raum Tapete, Boden, Lampe, Steckdose oder Sonstiges mit Beschreibung. Mehrere Lampen und Steckdosen. Hilfe. Guard.
- Nicht: Raumbestandteil nicht als Inventar führen.
- Abnahme: Büro mit Tapete, Boden, zwei Lampen, einer Steckdose. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx24-selftest.php`

### RX25 — Lager lesen

- Start: RX24 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/autoload.php`, `src/Inventory/StockStructureRepository.php`, `src/Recipe/SiteRepository.php`, `views/modules/rezeptur-standorte.php`, `views/settings/tab-lager-struktur.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteStockViewRepository.php` neu, `src/autoload.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `bin/rezeptur-rx25-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Ort und Halle aus den Einstellungen lesen. Für jeden gelesenen Satz eine Lagersicht als Entwurf anlegen, falls sie fehlt. Name und Code nur lesen. Taste zur Lagerstruktur.
- Nicht: Lagerstruktur in den Einstellungen nicht ändern. Kein Aktiv.
- Abnahme: Vorhandener Ort erscheint als Entwurf. Einstellungszeile unverändert. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx25-selftest.php`

### RX26 — Lagermaße

- Start: RX25 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteStockViewRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteStockViewRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-lager-breite.json` neu, `locales/en/help/rezeptur-lager-breite.json` neu, `locales/de/help/rezeptur-lager-tiefe.json` neu, `locales/en/help/rezeptur-lager-tiefe.json` neu, `locales/de/help/rezeptur-lager-hoehe.json` neu, `locales/en/help/rezeptur-lager-hoehe.json` neu, `bin/rezeptur-rx26-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Breite, Tiefe, Höhe in ganzen Millimetern an der Lagersicht. Fehlendes Maß hält den Entwurf. Hilfe. Guard.
- Nicht: Maße nicht in die Lagereinstellung schreiben.
- Abnahme: Entwurf mit drei Maßen speichern. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx26-selftest.php`

### RX27 — Lagersicht aktiv

- Start: RX26 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteStockViewRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteStockViewRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `bin/rezeptur-rx27-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Lagersicht aktiv nur mit Quelle und drei Maßen. Sonst bleibt Entwurf.
- Nicht: Lagerbestand nicht ändern.
- Abnahme: Ohne Höhe kein Aktiv. Mit drei Maßen Aktiv. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx27-selftest.php`

### RX28 — Regal und Platz

- Start: RX27 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteStockViewRepository.php`, `src/Inventory/StockStructureRepository.php`, `views/modules/rezeptur-standorte.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteStockViewRepository.php`, `views/modules/rezeptur-standorte.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `bin/rezeptur-rx28-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Unter der Halle Regal und Platz lesen. Entwurf je gelesenem Satz, falls Maße fehlen. Code anzeigen.
- Nicht: Regal und Platz in den Einstellungen nicht anlegen.
- Abnahme: Vorhandenes Regal und vorhandener Platz sichtbar. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx28-selftest.php`

### RX29 — Bestand lesen

- Start: RX28 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteStockViewRepository.php`, `src/Inventory/StockPlaceService.php`, `views/modules/rezeptur-standorte.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `views/modules/rezeptur-standorte.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `bin/rezeptur-rx29-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Belegung des Platzes lesen und anzeigen. Menge und Artikel.
- Nicht: keine Einlagerung. Keine Inventur. `dg_stock_place_occupancy` bleibt.
- Abnahme: Belegung sichtbar. Menge unverändert. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx29-selftest.php`

### RX30 — Verbrauch

- Start: RX29 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteWorkRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteWorkRepository.php`, `views/modules/rezeptur-standorte.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `locales/de/help/rezeptur-verbrauch-menge.json` neu, `locales/en/help/rezeptur-verbrauch-menge.json` neu, `locales/de/help/rezeptur-verbrauch-einheit.json` neu, `locales/en/help/rezeptur-verbrauch-einheit.json` neu, `bin/rezeptur-rx30-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Verbrauch erfassen an Raum, Arbeitsplatz, Arbeitsstelle oder Linie. Bezeichnung, Menge, Einheit, Datum, Notiz. Liste am Ziel. Hilfe. Guard.
- Nicht: keine Lagerbewegung. Keine Buchung.
- Abnahme: Verbrauch speichern und wieder sehen. Bestand unverändert. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx30-selftest.php`

### RX31 — 2D-Fläche

- Start: RX30 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `views/modules/rezeptur-standorte.php`, `views/layout/app.php`, `index.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `AGENTS.md`.
- Ändern: `views/modules/rezeptur-standorte.php`, `views/layout/app.php` nur Skript der Standorte, `assets/js/rezeptur-standorte-2d.js` neu, `assets/js/vendor/konva.min.js` neu, `assets/js/vendor/konva.LICENSE.txt` neu, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `bin/rezeptur-rx31-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: 2D-Fläche. Konva lokal. Lizenztext daneben. Kein CDN. Leeres Blatt. Guard.
- Nicht: noch keine Objekte. Kein npm.
- Abnahme: Fläche sichtbar. Lizenzdatei liegt. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx31-selftest.php`

### RX32 — 2D-Objekte

- Start: RX31 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteRepository.php`, `src/Recipe/SiteWorkRepository.php`, `src/Recipe/SiteStockViewRepository.php`, `views/modules/rezeptur-standorte.php`, `assets/js/rezeptur-standorte-2d.js`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `views/modules/rezeptur-standorte.php`, `assets/js/rezeptur-standorte-2d.js`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `bin/rezeptur-rx32-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Grundstück, Fläche, Gebäude, Raum, Arbeitsplatz und aktive Lagersicht als 2D-Objekt. Entwurf sichtbar anders als Aktiv. Guard.
- Nicht: Lage noch nicht speichern. Das ist RX34.
- Abnahme: Zwei Räume erscheinen. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx32-selftest.php`

### RX33 — Daten neben der Zeichnung

- Start: RX32 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `views/modules/rezeptur-standorte.php`, `assets/js/rezeptur-standorte-2d.js`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `views/modules/rezeptur-standorte.php`, `assets/js/rezeptur-standorte-2d.js`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `bin/rezeptur-rx33-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Gewähltes Objekt zeigt seine Daten neben oder unter der Zeichnung. Name, Art, Status, Zuordnung. Guard.
- Nicht: keine neue Stamm-Maske.
- Abnahme: Wahl eines Raums zeigt Name und Status. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx33-selftest.php`

### RX34 — Lage speichern

- Start: RX33 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/autoload.php`, `src/Recipe/SiteRepository.php`, `views/modules/rezeptur-standorte.php`, `assets/js/rezeptur-standorte-2d.js`, `index.php`, `src/Csrf.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Recipe/SiteLayoutRepository.php` neu, `src/autoload.php`, `views/modules/rezeptur-standorte.php`, `assets/js/rezeptur-standorte-2d.js`, `index.php`, `bin/rezeptur-rx34-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Lage, Maß und Drehung in ganzen Millimetern und ganzen Grad speichern. Neu laden zeigt dieselbe Lage. CSRF. Verschieben bucht nichts.
- Nicht: Stamm-Name nicht über die Zeichnung ändern.
- Abnahme: Verschieben, speichern, neu laden, gleiche Millimeter. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx34-selftest.php`

### RX35 — 3D-Szene

- Start: RX34 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `views/modules/rezeptur-standorte.php`, `views/layout/app.php`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `AGENTS.md`.
- Ändern: `views/modules/rezeptur-standorte.php`, `views/layout/app.php` nur 3D-Skript der Standorte, `assets/js/rezeptur-standorte-3d.js` neu, `assets/js/vendor/three.module.js` neu, `assets/js/vendor/three.LICENSE.txt` neu, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `bin/rezeptur-rx35-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: 3D-Szene. Three.js lokal. Kamera und Licht. Wechsel 2D und 3D. Kein CDN. Guard.
- Nicht: noch keine Stamm-Objekte in 3D.
- Abnahme: Szene öffnet. Lizenzdatei liegt. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx35-selftest.php`

### RX36 — 3D-Objekte

- Start: RX35 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteLayoutRepository.php`, `src/Recipe/SiteRepository.php`, `views/modules/rezeptur-standorte.php`, `assets/js/rezeptur-standorte-3d.js`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `views/modules/rezeptur-standorte.php`, `assets/js/rezeptur-standorte-3d.js`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `bin/rezeptur-rx36-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Dieselben Sätze als 3D-Körper mit gespeicherter Lage und Höhe. Daten weiter neben oder unter der Ansicht. Guard.
- Nicht: keine zweite Lage.
- Abnahme: Raum in 3D an der gespeicherten Stelle. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx36-selftest.php`

### RX37 — Gleicher Satz

- Start: RX36 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `src/Recipe/SiteLayoutRepository.php`, `assets/js/rezeptur-standorte-2d.js`, `assets/js/rezeptur-standorte-3d.js`, `views/modules/rezeptur-standorte.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `assets/js/rezeptur-standorte-2d.js`, `assets/js/rezeptur-standorte-3d.js`, `views/modules/rezeptur-standorte.php`, `bin/rezeptur-rx37-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: 2D und 3D lesen dieselbe Kennung und dieselbe Lage. Wahl in einer Ansicht zeigt dieselben Daten.
- Nicht: keine getrennte Kopie des Stamms.
- Abnahme: Kennung in beiden Ansichten gleich. Lage gleich. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx37-selftest.php`

### RX38 — Zeichnung und Status

- Start: RX37 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `views/modules/rezeptur-standorte.php`, `assets/js/rezeptur-standorte-2d.js`, `assets/js/rezeptur-standorte-3d.js`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `views/modules/rezeptur-standorte.php`, `assets/js/rezeptur-standorte-2d.js`, `assets/js/rezeptur-standorte-3d.js`, `locales/de/warehouse.json`, `locales/en/warehouse.json`, `bin/rezeptur-rx38-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Entwurf und Aktiv in 2D und 3D unterscheidbar. Lagersicht ohne Maße bleibt Entwurf und wird nicht als fertiger Körper gezeichnet. Hinweis die Maße fehlen.
- Nicht: fehlende Maße nicht erfinden.
- Abnahme: Entwurf anders dargestellt. Lagersicht ohne Höhe ohne fertigen Körper. Selftest grün. Guard grün.
- Selftest: `php bin/rezeptur-rx38-selftest.php`

### RX39 — Hilfe

- Start: RX38 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `views/modules/rezeptur-standorte.php`, `views/partials/help-field.php`, `src/Help/HelpCatalog.php`, `locales/de/help/`, `locales/en/help/`.
- Ändern: fehlende `locales/de/help/rezeptur-*.json` und `locales/en/help/rezeptur-*.json`, `views/modules/rezeptur-standorte.php` nur fehlende Hilfe-Tasten, `bin/rezeptur-rx39-selftest.php` neu, `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status.
- Tun: Jedes Feld dieser Serie hat Hilfe Deutsch und Englisch und die Taste **Hilfe**. Fehlende Einträge nachziehen.
- Nicht: kein neues Fachfeld.
- Abnahme: Selftest findet zu jedem Standorte-Feld beide Hilfedateien. Guard grün.
- Selftest: `php bin/rezeptur-rx39-selftest.php`

### RX40 — Closeout

- Start: RX39 `[x]`.
- Lesen: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md`, `docs/TODOS.md`, `bin/rezeptur-rx1-selftest.php` bis `bin/rezeptur-rx39-selftest.php`.
- Ändern: `docs/REZEPTUR-ERWEITERUNG-REST-PLAN.md` nur Status, `docs/TODOS.md` nur den Stand dieser Serie, `bin/rezeptur-rx40-selftest.php` neu.
- Tun: Selftests RX1 bis RX39 erneut. Smoke-Liste für den Menschen. Haken RX0 bis RX40.
- Nicht: kein neues Fach-PHP. Kein Hochladen ohne Auftrag. Kein Browser durch den Agenten.
- Abnahme: RX0–RX39 `[x]`. Selftests grün. Smoke-Liste steht.
- Selftest: `php bin/rezeptur-rx40-selftest.php`

---

## Closeout

RX0 bis RX40 sind die ganze Erweiterung. Sie endet, wenn Standorte, Arbeit, Lager-Lesen, Verbrauch, 2D, 3D und Hilfe stehen.

Die Kalkulation der Rezeptur, die Maschinenmaske, die Fließlinien-Seite und die Lager-Einstellungen bleiben. Diese Serie liest sie und ordnet zu.

---

## Smoke Mensch (nach RX40, Dev)

1. Rezeptur öffnen. Taste **Standorte** ist da.
2. Ohne Rezeptur-Recht bleibt die Seite zu.
3. Zwei Grundstücke anlegen. Jedes Grundstück klappt eigen auf.
4. Ein Grundstück mit Fläche Parkplatz und zwei Gebäuden.
5. Gebäude mit Etage, Büro und Abstellraum. Abstellraum ohne Arbeitsplatz.
6. Halle anlegen, Haken auch Lager.
7. Unvollständiger Satz bleibt Entwurf. Vollständiger Satz wird Aktiv.
8. Eigene Raumart anlegen und verwenden.
9. Arbeitsplatz mit zwei Personen, eine davon Subunternehmer.
10. Arbeitsstelle Außendienst ohne Platz.
11. Linie automatisch. Zweite Linie bedient mit zwei Stellen.
12. Maschine am Arbeitsplatz. Stundensatz unverändert.
13. Inventar am Platz und am Fahrzeug.
14. Büro mit Tapete, Boden, Lampe, Steckdose.
15. Lager aus den Einstellungen erscheint als Entwurf. Ohne Höhe kein Aktiv.
16. Regal, Platz und Bestand nur gelesen.
17. Verbrauch erfasst. Lagerbestand unverändert.
18. Speichern ohne CSRF schreibt nicht.
19. 2D zeigt die Objekte. Wahl zeigt die Daten daneben oder darunter.
20. Lage speichern, neu laden, gleiche Stelle.
21. 3D zeigt denselben Satz an derselben Lage.
22. Hilfe am neuen Feld öffnet den Eintrag.

---

## Definition of Done je Mini-ID

- Umsetzung liegt in den genannten Dateien.
- Abnahme erfüllt.
- Selftest gelaufen und grün.
- Guard grün, wenn UI sich ändert.
- Hilfe der neuen Felder liegt.
- Bestehende Rezeptur, Lager und Kontakte laufen weiter.
- Kein Platzhalter als fertig.
- Statushaken und Datum.
- Ein Commit oder klarer PR zu dieser Mini-ID.
