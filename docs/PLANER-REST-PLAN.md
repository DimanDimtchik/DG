# Planer — vollständiger Mini-ID-Plan (tokenarm, geldsparend, Qwen-tauglich)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.
> Sichtbarer Name in Menü, Seite und Hilfe: **Planer**.
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md) · Guard `php bin/ui-form-spacing-selftest.php`.
> Hilfe: [`HILFE-REST-PLAN.md`](HILFE-REST-PLAN.md) · Feldhilfe [`VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md`](VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md).
> Fremdsoftware: [`AGENTS.md`](../AGENTS.md) §5. Nur legal, kostenlos, ohne Anmeldung, ohne API oder Cloud-Key. Bibliothek nur lokal unter `assets/js/vendor/`, kein CDN.
> Qwen-tauglich: dieser Text reicht. Kein früherer Chat. Dateipfade und Abnahme stehen an der Mini-ID.

Stand: **2026-12-24** — **VP0** dieser vollständige Plan. Jede Mini-ID VP0–VP63 nennt unter Lesen und Ändern jede Datei mit Pfad. Ersetzt den unvollständigen Plan VP0–VP9. `docs/TODOS.md` nennt den Planer im Backlog. Cutover bleibt vorn. Als Nächstes **VP1**, erst nach Freigabe. Letzte Migration auf diesem `dev`-Stand: `197_user_notice_acks.sql`.

Geprüft am Stand `origin/dev` (`fe135cd2`). Die genannten Ist-Stellen stimmen.

Git: kurzer Branch von `dev`. Pull Request gegen `dev`. Dev liest `/var/www/dg-crm/dev/`.

Diese Datei ist die komplette Planer-Software im CRM: Zugang, Daten, 2D, Werkzeuge, Objektmodell, Geometrie, Bibliothek, Gebäude, Maschinen, Lager, Photovoltaik, Produkt mit Explosion, Büro, 3D, 2D/3D-Gleichstand, Stammdaten-Verknüpfung, JSON, SVG, PNG, PDF, DXF, glTF, OBJ, STEP, IFC, Hilfe, Tests, Lizenz, Closeout.

Rohstruktur: *DG Visual Planner — Technische Architektur und detaillierter Cursor-Implementierungsplan*, Version 1.0, 24.12.2026. Jeder Hauptabschnitt steht unten als baubarer Schritt. Nichts davon liegt in einem zweiten Plan.

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Eine ID** | Ein Chat baut oder prüft nur die Mini-ID aus dem Prompt. |
| **Ganzen Plan lesen** | Fachziel, Ist, Regeln, Entscheidungen, Widersprüche, Speichermodell, eigene ID. Andere IDs nicht bauen. |
| **Nur genannte Dateien** | Öffnen und ändern nur **Lesen** und **Ändern** der eigenen Mini-ID. Der Selftest darf lesen, was er prüft. |
| **Benannter Selftest** | Jede Code-ID nennt `php bin/planer-vp<n>-selftest.php`. UI zusätzlich den Guard. |
| **Kein Vorgriff** | Keine Tabelle, Taste oder Maske einer anderen Mini-ID. |
| **Keine Subagenten** | Die Session arbeitet allein. Kein Extra-Agent, kein Browser-Agent, keine Suche über das ganze Repo. |
| **Kurze Sätze** | Ein Satz, eine Aussage. Keine neue Abkürzung in der Oberfläche. |
| **Browser am Blockende** | Dazwischen Selftest und HTTP. Browser auf Dev erst nach VP63, durch den Menschen. |
| **Geld** | Konva und Three.js nur lokal, MIT. web-ifc nur lokal, MPL-2.0, unverändert. Kein Cloud-Dienst. Kein Upload der Serie durch den Agenten. |

Token: 🟢 Docs · 🟡 Service/UI · 🔴 Schema, Rechte, Speichern, Dateien

**Ohne Vorwissen:** Mini-ID, Plan-Code und Klassenname nicht in Menü, Seite oder Hilfe zeigen. Endnutzer sieht **Planer**. Eine schwächere Session führt die Mini-ID nur mit diesem Plan und den genannten Dateien aus.

---

## Fachziel

Eine berechtigte Person öffnet den Planer. Sie legt einen Plan an. Sie zeichnet. Sie speichert ganze Millimeter. Sie lädt neu. Der Plan liegt wieder da.

Das grafische Objekt bleibt getrennt vom Stammsatz. Ein Rechteck darf auf Lagerplatz, Arbeitsplatz, Anlage, Artikel, Kontakt, Auftrag oder Konto zeigen. Verschieben auf dem Plan bucht keinen Bestand. Es ändert keine AfA und keinen Beleg.

Dieselbe Software läuft in jeder CRM-Instanz. Eine Instanz bleibt eine Domain mit eigener MariaDB. Es gibt keinen zweiten Mandanten-Workspace im Kern.

Erster sichtbarer Meilenstein nach VP16: Plan anlegen, Rechteck zeichnen, wählen, verschieben, drehen, Maß ändern, speichern, neu laden, wieder öffnen. Die Serie endet erst nach VP63.

---

## Ist (Anker — nicht neu bauen)

Anker bleiben. Der Planer baut sie nicht um. Stamm-Tabellen ändert die Serie nicht. Lage liegt im Plan.

| Stelle | Stand auf `dev` | Nutzen für den Planer |
|--------|-----------------|------------------------|
| **Auth** | Session in [`src/App.php`](../src/App.php). Anmeldung in [`src/Auth/AuthService.php`](../src/Auth/AuthService.php). CSRF in [`src/Csrf.php`](../src/Csrf.php). | Seite nur nach Login. Schreiben prüft CSRF. |
| **Rechte** | [`src/Department/DepartmentAccess.php`](../src/Department/DepartmentAccess.php). Menü [`src/Menu/MenuRegistry.php`](../src/Menu/MenuRegistry.php). `warenwirtschaftSection` blendet die Sektion heute ohne Katalogrecht aus. Kundenkonto: `RoleResolver::isCustomer`. | Eigenes Recht und eigener Schalter. Planer hängt nicht am Katalogrecht. Kundenkonto sieht den Planer nicht. |
| **Rechte-Maske** | [`views/settings/tab-departments.php`](../views/settings/tab-departments.php) liest `DepartmentAccess::MODULE_LABELS`. Hilfe: `locales/de/help/einstellungen-abteilungen-departments-modules.json`. | VP1 trägt `planer` in `MODULE_LABELS` ein. |
| **Einstellungen** | Tabs in [`src/Settings/SettingsRegistry.php`](../src/Settings/SettingsRegistry.php). Gruppe `lager` hat Tabs Lagerstruktur und Einheiten. Muster Schalter: [`src/Settings/DateDisplaySettings.php`](../src/Settings/DateDisplaySettings.php). | VP1 legt Tab `planer` in der Gruppe Lager an. |
| **Seite** | Route in [`index.php`](../index.php). Skripte: [`views/layout/app.php`](../views/layout/app.php). | `/app?page=planer`. Ohne Schalter oder ohne Recht: zurück nach `/app`. |
| **Texte** | Menü in `locales/de/frame.json` und `locales/en/frame.json`. Einstellungen in den Settings-Dateien. | VP1 legt `locales/de/planner.json` und `locales/en/planner.json` an. |
| **Lager** | Ort, Halle, Regal, Platz in [`database/migrations/067_stock_structure.sql`](../database/migrations/067_stock_structure.sql). Belegung in `dg_stock_place_occupancy`. Keine Lage auf einer Fläche. | VP36 zeichnet. VP46 verknüpft. Bestand bleibt in der Lagerwirtschaft. |
| **Arbeitsplatz** | [`database/migrations/085_work_centers.sql`](../database/migrations/085_work_centers.sql): `dg_work_centers` mit `space_m2` und `kw`. Keine Länge, keine Breite. | VP34 setzt Maschinenmaße am Planobjekt. VP45 vergleicht mit `space_m2`, überschreibt es nicht. |
| **Fließlinie** | [`database/migrations/159_production_lines.sql`](../database/migrations/159_production_lines.sql): Linie und Stationen, ohne Grundriss. | VP35 zeichnet die Linie. VP49 liest die Stationen. |
| **Anlagenbuch** | [`database/migrations/175_fixed_assets.sql`](../database/migrations/175_fixed_assets.sql): Karte ohne Standortkoordinate. | VP45 verknüpft. AfA bleibt im Anlagenbuch. |
| **Team-Inventar** | [`database/migrations/108_hr_teams.sql`](../database/migrations/108_hr_teams.sql), Ort in `196_team_asset_location.sql`. | VP45 darf optional auf `dg_team_assets` zeigen. Fundort bleibt. |
| **Artikel** | Tabelle `dg_calendar_articles`. Maße `laenge_mm`, `breite_mm`, `hoehe_mm` in [`database/migrations/163_article_property_base_seeds.sql`](../database/migrations/163_article_property_base_seeds.sql). Varianten in `167_article_variants_units.sql`. | VP37 prüft Maße am Plan. VP44 verknüpft und liest Artikelmaße. Artikelstamm bleibt. |
| **Kontakt / Auftrag / Konto / Beleg** | `dg_contacts`, `dg_order_jobs`, `dg_chart_accounts`, `dg_vouchers`. | VP47 und VP48 verknüpfen nur lesend. Kein Beleg, keine Buchung. |
| **Canvas / SVG** | Unterschrift, Website-Baukasten, Rezeptur-Ablauf. Kein Planer. | Bleiben. Planer bekommt eigene Dateien. |
| **UI** | Katalog plus `assets/css/dg.css`. Kein `package.json`, kein TypeScript-Build. Vendor: `assets/js/vendor/`. Konva und Three.js fehlen. | Rahmen aus Katalog. Feature-Klasse nur für die Zeichenfläche. |
| **PDF** | Dompdf über `composer.json`. Muster [`src/Accounting/VoucherDocumentPdfService.php`](../src/Accounting/VoucherDocumentPdfService.php). | VP51 nutzt Dompdf. Keine neue PDF-Bibliothek. |
| **Dateien** | Muster [`src/Accounting/VoucherFileStorage.php`](../src/Accounting/VoucherFileStorage.php), [`src/Media/MediaStorage.php`](../src/Media/MediaStorage.php). Ablage unter `storage/`. | VP5 legt `storage/planner/` an. Große Dateien nicht in MariaDB. |
| **Protokoll** | `dg_audit_log` in [`database/migrations/042_security_log.sql`](../database/migrations/042_security_log.sql). | VP59 schreibt Planer-Aktionen dorthin. |
| **Hilfe** | `locales/{sprache}/help/`. Kennung: [`src/Help/HelpCatalog.php`](../src/Help/HelpCatalog.php) `fieldId`. Taste: [`views/partials/help-field.php`](../views/partials/help-field.php). | Jedes neue Feld hat Hilfe, bevor der Branch nach `dev` geht. |
| **Laden** | Neue Klasse in [`src/autoload.php`](../src/autoload.php). | Nur in der Mini-ID, die die Klasse anlegt. |
| **Hochladen** | Dev-Code `/var/www/dg-crm/dev/`. Live-Code `/var/www/dg-crm/shared/`. | Die Serie lädt nicht selbst hoch. |
| **PHP** | `composer.json`: PHP `>=8.5`, Paket `dompdf/dompdf`. | Bleibt. Kein npm. |

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt ausführen.
2. Den **ganzen** Plan lesen. Andere IDs nicht bauen.
3. Gleicher Code für alle Instanzen. Kein Kundenname und keine Person aus einer Kundenakte in `src/`, `views/` oder sichtbaren Texten.
4. Grafisches Objekt und Stammsatz bleiben getrennt. Verschieben bucht nicht.
5. Speichern in ganzen Millimetern. Anzeige darf cm oder m sein. Gerundete Anzeigewerte werden nicht gespeichert. Drehung in ganzen Grad, 0 bis 359.
6. Schalter aus: Daten bleiben, die Oberfläche zeigt sie nicht. Kein stilles Löschen.
7. Kein Plan-Code in der Endnutzer-UI. Texte kurz und deutsch, englisch in `locales/en/`. Sichtbarer Name: **Planer**.
8. UI: Katalog für Seite, Panel, Form, Tabelle, Button. Die Zeichenfläche darf Feature-Klassen `.dg-planer` nutzen. Guard grün.
9. Fremdsoftware nur legal, kostenlos, ohne Anmeldung und ohne API oder Cloud-Key. Bibliothek nur lokal unter `assets/js/vendor/`, kein CDN.
10. Reihenfolge **VP0 → VP1 → … → VP63**. Agent: Commit + PR gegen `dev`, **nicht** mergen. Migration nur in der Mini-ID, die sie nennt. Nummer = nächste freie auf `dev` zum Bauzeitpunkt.
11. Neue Klasse in `src/autoload.php` eintragen, und nur in der Mini-ID, die die Klasse anlegt.
12. Hilfe-Eintrag und Taste **Hilfe** gehören zu jedem neuen oder geänderten Feld derselben Mini-ID.
13. Keine Subagenten. Nur die Dateien der Mini-ID.
14. Start nur, wenn die vorige Mini-ID `[x]` ist. Ausnahme: VP1 startet nach VP0.
15. Konva zeichnet 2D. Three.js zeichnet 3D. Beide lesen dasselbe Objektmodell. Sie rufen einander nicht auf.
16. Geometrie und Fachrechnung liegen in PHP und in eigenem JS. Sie hängen nicht an Konva und nicht an Three.js.
17. Löschen eines Plans nur nach Prüfung. Stammsatz bleibt. Verknüpfung fällt mit dem Objekt, der Stamm nicht.
18. Jedes Speichern, Wiederherstellen und jeder Konflikt ist im Selftest der Mini-ID.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | **Name:** Menü, Seite und Hilfe sagen **Planer**. |
| E2 | **Schalter:** SettingsStore-Schlüssel `planer`. Klasse `PlannerSettings` in `src/Settings/PlannerSettings.php`. Feld `enabled`, Standard `false`. Tab `planer`, Label **Planer**, Gruppe Lager. Speichern nur Admin. POST `planer_save`. CSRF `_csrf`. |
| E3 | **Recht:** Modul `planer` in `MODULE_LABELS` und `defaultModules()`, Standard `none`. `partial` liest. `full` schreibt. Administrator hat `full`. Katalogrecht allein öffnet den Planer nicht. |
| E4 | **Menü:** `/app?page=planer`, View `views/modules/planer.php`. Eintrag **Planer** unter **Warenwirtschaft**, wenn Schalter an und Recht da. `warenwirtschaftSection` darf den Eintrag nicht am Katalogrecht festmachen. Ohne Schalter oder ohne Recht: zurück nach `/app`. |
| E5 | **Trennung:** Grafik trägt Lage, Maß, Drehung, Form. Optional `dg_planner_connector_refs` zeigt auf einen Stamm. Der Stamm bekommt keine Planlage. |
| E6 | **Keine Buchung:** Planer schreibt keinen Bestand, keine AfA, keinen Beleg, kein `space_m2`. |
| E7 | **Maß:** ganze Millimeter, ganze Zahl. Blatt, Lage, Breite, Tiefe, Höhe. |
| E8 | **2D:** Konva.js, MIT, Datei `assets/js/vendor/konva.min.js` plus Lizenztext daneben. Kein CDN. Eigener Geometriekern bleibt die Quelle. |
| E9 | **3D:** Three.js, MIT, Dateien `assets/js/vendor/three.module.js` und die benötigten Loader derselben Ausgabe unter `assets/js/vendor/three/`. Kein CDN. |
| E10 | **SVG:** Export und einfache Vorschau. Die Editorfläche ist Konva. |
| E11 | **Oberfläche:** PHP-View plus JavaScript. Kein TypeScript-Build. Kein `package.json`. |
| E12 | **IFC:** `web-ifc`, Lizenz MPL-2.0, lokal unter `assets/js/vendor/web-ifc/`, unverändert, mit Lizenztext. Keine Cloud. Änderungen an MPL-Dateien sind verboten. |
| E13 | **DXF, OBJ, STEP, JSON:** eigener Leser und Schreiber in PHP. DXF bildet echte Elemente LINE, CIRCLE, ARC, LWPOLYLINE, TEXT. Kein Bild als DXF. |
| E14 | **PDF:** vorhandenes Dompdf. |
| E15 | **CAD-Kern:** OpenCascade.js wird nicht eingebunden. Grund: WASM-Paket, kein npm im CRM, Lizenz der Abhängigkeiten unklar für diesen Bau. Dieselbe Leistung für diese Software: eigener Kern für die zehn Berechnungen, Polygon-Schnitt, Abstand, Kollision, einfache Vereinigung von Rechtecken. Boolesche Körperoperationen an Netzen: Schnitt der Hüllkörper und Meldung. |
| E16 | **Prüfung:** PHP-Selftests. Kein Vitest. Kein Playwright im Repo. Browser am Blockende durch den Menschen. |
| E17 | **Workspace:** Die Instanz ist der Arbeitsbereich. Keine Tabelle Workspace. |
| E18 | **Standalone:** dieselbe Software, eigene Instanz, eigene DB, CRM-Login, Schalter Planer an. Kein zweites Produkt, kein Abo-Dienst, kein Stripe. |
| E19 | **API:** Session-JSON unter `/app?page=planer&planner_api=1`. Kein Cloud-Schlüssel. |
| E20 | **Webhook:** optionale URL der Instanz in den Planer-Einstellungen. Ausgang nur HTTPS der Instanz. Kein fremder Webhook-Dienst. |
| E21 | **Erweiterung:** Manifest `storage/planner/plugins/<kennung>/manifest.json` plus erlaubte JS-Datei derselben Instanz. Kein fremder PHP-Code. Kein Marktplatz. |
| E22 | **Undo:** Sitzung im Browser. Versionen auf dem Server ab VP6. |
| E23 | **Speicherklasse:** `src/Planner/PlannerStore.php` ab VP4. Geometrie `src/Planner/PlannerGeometry.php` ab VP19. Connector `src/Planner/PlannerConnector.php` ab VP43. |
| E24 | **Texte:** `PlannerUiText` in `src/Planner/PlannerUiText.php`. Katalog `locales/de/planner.json` und `locales/en/planner.json`. |
| E25 | **Hilfe:** Kennung `HelpCatalog::fieldId`. Dateien Deutsch und Englisch in derselben Mini-ID wie das Feld. |
| E26 | **Schnitt:** Eine Session, eine Mini-ID. Agent merged nicht. |

### Status

| ID | Status | Token | Selftest |
|----|--------|-------|----------|
| VP0 | [x] 2026-12-24 vollständiger Plan und Backlog-Verweis | 🟢 | — |
| VP1 | [ ] Schalter, Menü, Recht, leere Seite | 🔴 | `php bin/planer-vp1-selftest.php` |
| VP2 | [ ] Schema Plan, Blatt, Ebene, Objekt, Geometrie, Eigenschaft, Relation | 🔴 | `php bin/planer-vp2-selftest.php` |
| VP3 | [ ] Schema Vorlage, Asset, Version, Revision, Verknüpfung, Ansicht | 🔴 | `php bin/planer-vp3-selftest.php` |
| VP4 | [ ] Speichern, Laden, CSRF, Recht | 🔴 | `php bin/planer-vp4-selftest.php` |
| VP5 | [ ] Asset-Upload und Dateispeicher | 🔴 | `php bin/planer-vp5-selftest.php` |
| VP6 | [ ] Version speichern, wiederherstellen, vergleichen | 🔴 | `php bin/planer-vp6-selftest.php` |
| VP7 | [ ] Konflikt beim Speichern | 🔴 | `php bin/planer-vp7-selftest.php` |
| VP8 | [ ] Editor-Rahmen | 🟡 | `php bin/planer-vp8-selftest.php` |
| VP9 | [ ] 2D-Fläche, Zoom, Pan, Raster, Einheiten | 🟡 | `php bin/planer-vp9-selftest.php` |
| VP10 | [ ] Auswahl, Ebenen, Sperre | 🟡 | `php bin/planer-vp10-selftest.php` |
| VP11 | [ ] Formen zeichnen | 🟡 | `php bin/planer-vp11-selftest.php` |
| VP12 | [ ] Verschieben, Drehen, Skalieren | 🟡 | `php bin/planer-vp12-selftest.php` |
| VP13 | [ ] Kopieren, Gruppe, Löschen | 🟡 | `php bin/planer-vp13-selftest.php` |
| VP14 | [ ] Rückgängig und Wiederholen | 🟡 | `php bin/planer-vp14-selftest.php` |
| VP15 | [ ] Fang, Hilfslinie, Maß, Ausrichten | 🟡 | `php bin/planer-vp15-selftest.php` |
| VP16 | [ ] Blattmaß, Ansicht, erster Speicherweg | 🟡 | `php bin/planer-vp16-selftest.php` |
| VP17 | [ ] Objektvertrag und Typen | 🟡 | `php bin/planer-vp17-selftest.php` |
| VP18 | [ ] Prüfung, Zustand, Schema-Version | 🟡 | `php bin/planer-vp18-selftest.php` |
| VP19 | [ ] Geometriekern und Einheiten | 🟡 | `php bin/planer-vp19-selftest.php` |
| VP20 | [ ] Fläche, Volumen, Abstand, Hülle, Schnitt, Kollision | 🟡 | `php bin/planer-vp20-selftest.php` |
| VP21 | [ ] Verbindung, Pfad, Fluss, Platz | 🟡 | `php bin/planer-vp21-selftest.php` |
| VP22 | [ ] Einfache Flächenvereinigung und Hüllschnitt | 🟡 | `php bin/planer-vp22-selftest.php` |
| VP23 | [ ] Objektbibliothek | 🟡 | `php bin/planer-vp23-selftest.php` |
| VP24 | [ ] 3D-Szene, Kamera, Licht | 🟡 | `php bin/planer-vp24-selftest.php` |
| VP25 | [ ] 3D-Grundkörper | 🟡 | `php bin/planer-vp25-selftest.php` |
| VP26 | [ ] 3D-Auswahl und Lage | 🟡 | `php bin/planer-vp26-selftest.php` |
| VP27 | [ ] Material und Textur | 🟡 | `php bin/planer-vp27-selftest.php` |
| VP28 | [ ] glTF und GLB | 🟡 | `php bin/planer-vp28-selftest.php` |
| VP29 | [ ] OBJ | 🟡 | `php bin/planer-vp29-selftest.php` |
| VP30 | [ ] 2D und 3D dieselbe Kennung | 🟡 | `php bin/planer-vp30-selftest.php` |
| VP31 | [ ] 3D speichern und Last | 🟡 | `php bin/planer-vp31-selftest.php` |
| VP32 | [ ] Gebäude, Etage, Raum, Wand | 🟡 | `php bin/planer-vp32-selftest.php` |
| VP33 | [ ] Tür, Fenster, Fläche, Grundstück | 🟡 | `php bin/planer-vp33-selftest.php` |
| VP34 | [ ] Maschine | 🟡 | `php bin/planer-vp34-selftest.php` |
| VP35 | [ ] Linie, Band, Fluss, Schutzbereich | 🟡 | `php bin/planer-vp35-selftest.php` |
| VP36 | [ ] Lager zeichnen | 🟡 | `php bin/planer-vp36-selftest.php` |
| VP37 | [ ] Lagerkapazität und Platzlesen | 🟡 | `php bin/planer-vp37-selftest.php` |
| VP38 | [ ] Photovoltaik | 🟡 | `php bin/planer-vp38-selftest.php` |
| VP39 | [ ] Produkt und Baugruppe | 🟡 | `php bin/planer-vp39-selftest.php` |
| VP40 | [ ] Explosion und Produktansicht | 🟡 | `php bin/planer-vp40-selftest.php` |
| VP41 | [ ] Büro | 🟡 | `php bin/planer-vp41-selftest.php` |
| VP42 | [ ] Fahrzeug, Schiff, Infrastruktur, Kabel, Rohr | 🟡 | `php bin/planer-vp42-selftest.php` |
| VP43 | [ ] Connector-Kern | 🔴 | `php bin/planer-vp43-selftest.php` |
| VP44 | [ ] Artikel verknüpfen | 🟡 | `php bin/planer-vp44-selftest.php` |
| VP45 | [ ] Anlage, Arbeitsplatz, Inventar | 🟡 | `php bin/planer-vp45-selftest.php` |
| VP46 | [ ] Lagerplatz verknüpfen | 🟡 | `php bin/planer-vp46-selftest.php` |
| VP47 | [ ] Konto und Beleg lesen | 🟡 | `php bin/planer-vp47-selftest.php` |
| VP48 | [ ] Kontakt und Auftrag | 🟡 | `php bin/planer-vp48-selftest.php` |
| VP49 | [ ] Einkauf, Verkauf, Produktion lesen | 🟡 | `php bin/planer-vp49-selftest.php` |
| VP50 | [ ] JSON | 🟡 | `php bin/planer-vp50-selftest.php` |
| VP51 | [ ] SVG, PNG, PDF | 🟡 | `php bin/planer-vp51-selftest.php` |
| VP52 | [ ] DXF | 🟡 | `php bin/planer-vp52-selftest.php` |
| VP53 | [ ] IFC | 🟡 | `php bin/planer-vp53-selftest.php` |
| VP54 | [ ] STEP | 🟡 | `php bin/planer-vp54-selftest.php` |
| VP55 | [ ] Importfehler | 🟡 | `php bin/planer-vp55-selftest.php` |
| VP56 | [ ] Instanzgrenze und Standalone-Form | 🔴 | `php bin/planer-vp56-selftest.php` |
| VP57 | [ ] Interne API und Takt | 🔴 | `php bin/planer-vp57-selftest.php` |
| VP58 | [ ] Webhook der Instanz | 🟡 | `php bin/planer-vp58-selftest.php` |
| VP59 | [ ] Erweiterungs-Manifest und Audit | 🔴 | `php bin/planer-vp59-selftest.php` |
| VP60 | [ ] Sicherheit Upload, Kennung, Text | 🔴 | `php bin/planer-vp60-selftest.php` |
| VP61 | [ ] Lizenzinventar | 🟢 | `php bin/planer-vp61-selftest.php` |
| VP62 | [ ] Hilfe aller Planer-Felder | 🟡 | `php bin/planer-vp62-selftest.php` |
| VP63 | [ ] Closeout | 🟢 | `php bin/planer-vp63-selftest.php` |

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

## Abbildung Rohstruktur → Mini-ID

| Hauptabschnitt | Mini-ID |
|----------------|---------|
| 1 Produktziel | VP0, VP16, VP43 |
| 2 Architekturentscheidungen | VP0, VP8, VP9, VP24 |
| 2.1 Architekturübersicht | VP4, VP5, VP43 |
| 3 Architekturprinzipien | VP18, VP19, VP30, VP56, VP60 |
| 4 Editor und Bedienkonzept | VP8–VP16 |
| 4.1 Oberfläche | VP8 |
| 4.2 Grundfunktionen | VP10–VP16 |
| 4.3 2D/3D-Gleichstand | VP30 |
| 5 Datenmodell | VP2, VP3, VP17 |
| 5.1 Entitäten | VP2, VP3 |
| 5.2 Objektbeispiel | VP17 |
| 5.3 Objektarten | VP17, VP32–VP42 |
| 5.4 Datenbank | VP2, VP3, VP5 |
| 6 Fachmodule und Erweiterung | VP17, VP32–VP42, VP59 |
| 6.1 Core | VP1–VP16, VP50, VP51 |
| 6.2 Fachmodule | VP32–VP41 |
| 6.3 Plugin | VP59 |
| 7 Geometrie | VP19–VP22 |
| 7.1 Grundtypen | VP11, VP19, VP25 |
| 7.2 Einheiten | VP9, VP19 |
| 7.3 Berechnungen | VP20–VP22 |
| 8 Import und Export | VP50–VP55 |
| 9 Integration und Vermarktung | VP43–VP49, VP56 |
| 9.1 Integriert | VP43–VP49 |
| 9.2 Standalone | VP56 |
| 9.3 Business Connector | VP43–VP49 |
| 9.4 Abo-Modell | VP56, Abschnitt Widersprüche |
| 10 Sicherheit und Last | VP7, VP31, VP57, VP60 |
| 11 Lizenz | VP9, VP24, VP53, VP61 |
| 12 Blöcke A–R | siehe nächste Tabelle |
| 13 Definition of Done | Regeln, jede Mini-ID |
| 14 Zielstruktur | Abschnitt Dateibaum |
| 15 Arbeitsweise und Status | Prompt-Aufbau, Statustabelle |
| 16 Release-Stufen | Reihenfolge VP1–VP63 in diesem Plan |
| 17 Erster Demonstrator | VP16 |
| 18 Startreihenfolge | VP0 dann VP1 |

| Rohblock | Mini-ID |
|----------|---------|
| A Bestandsanalyse | VP0 Ist |
| B Grundlagen | VP1, VP8, VP9, VP24 |
| C Datenmodell | VP2–VP7 |
| D 2D-Grundsystem | VP8–VP10 |
| E Werkzeuge | VP11–VP16 |
| F Objektmodell | VP17, VP18 |
| G Bibliothek | VP23 |
| H Geometrie | VP19–VP22 |
| I Gebäude | VP32, VP33 |
| J Maschinen | VP34, VP35 |
| K Lager | VP36, VP37 |
| L Photovoltaik | VP38 |
| M Produkt | VP39, VP40 |
| N 3D | VP24–VP29, VP31 |
| O Gleichstand | VP30 |
| P Austausch | VP50–VP55 |
| Q Integration | VP43–VP49, VP56–VP59 |
| R Qualität | VP60–VP63 |

Pflichtflächen dieses Auftrags: 2D VP8–VP16 · 3D VP24–VP31 · Gebäude VP32–VP33 · Lager VP36–VP37 · Maschinen VP34–VP35 · PV VP38 · Produkt/Explosion VP39–VP40 · Büro VP41 · Stammdaten VP43–VP49 · DXF VP52 · glTF VP28 · IFC VP53 · Tests jede Code-ID und VP63 · Hilfe jedes Feld und VP62.

---

## Widersprüche zur Rohstruktur

Diese Punkte der Rohstruktur werden nicht still gestrichen. Die CRM-Form steht hier.

| Rohstruktur | CRM-Form | Grund |
|-------------|----------|--------|
| TypeScript, `package.json`, eigener Frontend-Baum | PHP-View plus JavaScript im bestehenden Baum | Das CRM hat keinen TypeScript-Build. |
| Vitest und Playwright | PHP-Selftest je Mini-ID. Browser am Blockende durch den Menschen. | Kein JS-Testrunner im CRM. Tokenarm. |
| Workspace / SaaS-Mandant | Eine Instanz, eine Datenbank | Kein zweiter Mandant im Kern. |
| Eigenes Login im Standalone | CRM-Login derselben Software | Ein Code, eine Anmeldung. |
| Abo-Tarife Free bis Enterprise, Subscription-Service | Kein Abo-Dienst. Nutzung folgt dem Schalter und dem Abteilungsrecht der Instanz. Verkauf einer Instanz bleibt der bestehende Installationsweg des CRM, ohne Stripe live. | Cloud-Abo und Stripe sind für diese Software ausgeschlossen. |
| Plugin-Markt mit fremdem Backend-Code | Manifest und erlaubtes JS der Instanz. Kein Upload von PHP. | Sicherheit. |
| OpenCascade.js | Eigener Kern nach E15 | Kein npm, Lizenz der Abhängigkeiten, gleiche Rechenleistung für Fläche und Hülle. |
| IFC als ferne Stufe | VP53 baut IFC in dieser Serie | Der Auftrag verbietet Auslagerung. |
| Getrenntes Repo `dg-visual-planner/` | Dateien im CRM-Baum, Abschnitt Dateibaum | Gleicher Code, Shared Core. |
| `docs/current-status.md` | Statustabelle in dieser Datei | Ein Plan, ein Stand. |
| Kosten aus Fibu in der Grafik-Engine | Connector liest Konto und Beleg. Die Fläche kennt keine Kontenlogik. Planer bucht nicht. | Trennung Grafik und Stamm. Nachvollziehbar: keine stille Buchung. |

Standalone ohne Cloud-Abo geht: eigene Instanz, eigene DB, Planer-Schalter an, CRM-Benutzer. Das ist der Verkaufs- und Eigenbetriebsweg dieser Serie.

---

## Dateibaum im CRM

Kein zweites Repo. Neue Dateien nur, wenn eine Mini-ID sie nennt.

```text
src/Settings/PlannerSettings.php
src/Planner/PlannerUiText.php
src/Planner/PlannerStore.php
src/Planner/PlannerGeometry.php
src/Planner/PlannerAssetStorage.php
src/Planner/PlannerConnector.php
src/Planner/PlannerExport.php
src/Planner/PlannerImport.php
src/Planner/PlannerApi.php
src/Planner/PlannerObjectRegistry.php
src/Planner/PlannerValidate.php
src/Planner/PlannerPlugin.php
views/modules/planer.php
views/settings/tab-planer.php
assets/js/planer-editor.js
assets/js/planer-2d.js
assets/js/planer-3d.js
assets/js/planer-geometry.js
assets/js/planer-objects.js
assets/js/planer-geometry-worker.js
assets/js/vendor/konva.min.js
assets/js/vendor/konva.LICENSE.txt
assets/js/vendor/three.module.js
assets/js/vendor/three.LICENSE.txt
assets/js/vendor/three/GLTFLoader.js
assets/js/vendor/web-ifc/web-ifc-api.js
assets/js/vendor/web-ifc/web-ifc.wasm
assets/js/vendor/web-ifc/LICENSE.md
assets/css/dg.css
locales/de/planner.json
locales/en/planner.json
locales/de/help/
locales/en/help/
database/migrations/<n>_planner_*.sql
storage/planner/
bin/planer-vp<n>-selftest.php
docs/PLANER-LIZENZEN.md
docs/PLANER-HANDBUCH.md
```

PHP-Klassen unter `src/Planner/` außer Settings. Migration Nummer zum Bauzeitpunkt.

---

## Speichermodell

Namen sind Vorgabe. Kein Backfill. Keine Lage in Stamm-Tabellen.

**VP2 `database/migrations/<n>_planner_core.sql`**

`dg_planner_plans`: `id`, `name`, `schema_version`, `lock_version`, `created_at`, `updated_at`, `created_by`

`dg_planner_sheets`: `id`, `plan_id` FK CASCADE, `name`, `width_mm`, `height_mm`, `sort_order`

`dg_planner_layers`: `id`, `sheet_id` FK CASCADE, `name`, `visible`, `locked`, `sort_order`

`dg_planner_objects`: `id`, `sheet_id` FK CASCADE, `layer_id` FK, `kind`, `name`, `schema_version`, `x_mm`, `y_mm`, `z_mm`, `width_mm`, `depth_mm`, `height_mm`, `rotation_x_deg`, `rotation_y_deg`, `rotation_z_deg`, `locked`, `visible`, `label`, `sort_order`, `created_at`, `updated_at`

`dg_planner_geometries`: `object_id` PK FK CASCADE, `geom_type`, `payload_json`

`dg_planner_object_properties`: `id`, `object_id` FK CASCADE, `prop_key`, `prop_value`

`dg_planner_object_relations`: `id`, `plan_id` FK CASCADE, `from_object_id`, `to_object_id`, `rel_type`

**VP3 `database/migrations/<n>_planner_assets.sql`**

`dg_planner_templates`: `id`, `kind`, `name`, `category`, `payload_json`, `is_system`, `created_by`

`dg_planner_assets`: `id`, `plan_id` NULL, `kind`, `orig_name`, `mime`, `byte_size`, `sha256`, `rel_path`, `created_by`, `created_at`

`dg_planner_template_assets`: `template_id`, `asset_id`, `role` (`preview2d`, `model3d`)

`dg_planner_versions`: `id`, `plan_id` FK CASCADE, `label`, `payload_json`, `created_by`, `created_at`

`dg_planner_revisions`: `id`, `plan_id` FK CASCADE, `user_id`, `action`, `detail_json`, `created_at`

`dg_planner_connector_refs`: `id`, `object_id` FK CASCADE, `module`, `entity`, `record_id`

`dg_planner_views`: `id`, `plan_id` FK CASCADE, `name`, `payload_json`

`payload_json` hält flexible Geometrie. Relationale Spalten halten Lage und Kennung. Keine Base64-3D-Datei in MariaDB.

**Dateiablage:** `storage/planner/{assetId}/` über `PlannerAssetStorage`. Höchstgröße 50 MiB. Erlaubt: `png`, `jpg`, `jpeg`, `webp`, `svg`, `glb`, `gltf`, `obj`, `dxf`, `ifc`, `stp`, `step`, `json`.

Schalter aus blendet die Seite. Tabellen bleiben.

Ein Plan darf mehrere Blätter haben. Ein Blatt hat Ebenen. Start nach VP4: ein Blatt 1000 × 1000 mm, eine Ebene.

Die Roh-Entität Workspace ist die Instanz. Project ist `dg_planner_plans`. Plan und Scene sind `dg_planner_sheets`. Layer, Object, Geometry, ObjectProperty, ObjectRelation, ObjectTemplate, Asset, Version, Revision, ConnectorReference und Permission sind die Tabellen oben plus Abteilungsrecht.

---

## Achsen und Einheiten

Ursprung links unten auf dem Blatt. X nach rechts. Y nach oben. Z nach oben in 3D. Drehung gegen den Uhrzeigersinn, Blick auf die jeweilige Achse. Interne Einheit Millimeter. Anzeige mm, cm oder m. Import rechnet in Millimeter. Export schreibt die Zieleinheit dazu.

---

## POST und Laden

CSRF-Feld `_csrf`. Prüfung `Csrf::verify`. Fehlt oder falsch: kein Schreiben. GET braucht kein CSRF.

| Schritt | Art | Felder | Wer |
|---------|-----|--------|-----|
| Liste | GET | `/app?page=planer` | `partial` oder `full` |
| Öffnen | GET | `plan_id` | wie Liste |
| Anlegen | POST | `planer_create`, `name` | `full` |
| Speichern | POST | `planer_plan_save`, `plan_id`, `lock_version`, Nutzdaten | `full` |
| Löschen | POST | `planer_delete`, `plan_id` | `full` |
| Schalter | POST | Tab `planer`, `planer_save`, `enabled` | Admin |
| Datei | POST | `planer_asset_upload` | `full` |
| Version | POST | `planer_version_save` / `planer_version_restore` | `full` |
| Export | GET | `planer_export`, Format | `partial` oder `full` |
| API | POST/GET | `planner_api=1` | wie Seite |

`name` Pflicht, Trim, höchstens 120 Zeichen.

`lock_version` steigt bei jedem Speichern. Abweichung: Ablehnung, Hinweis neu laden. Kein stilles Überschreiben.

Objektfelder: `objects[<i>][id]`, `kind`, Lage, Maß, Drehung, `layer_id`, `label`, `sort_order`, `locked`, `visible`. Unbekannte Objekt-`id`: Ablehnung. Fehlende bisherige `id`: Objekt fällt vom Blatt. Verknüpfung fällt mit. Stamm bleibt.

---

## Mini-IDs

Jede Mini-ID nennt Start, Lesen, Ändern, Tun, Nicht, Abnahme, Selftest. Fehlt ein Pfad, wird er nicht geöffnet. Lesen und Ändern nennen jede Datei einzeln mit Pfad. UI-IDs prüfen zusätzlich `php bin/ui-form-spacing-selftest.php`. Jedes neue Feld legt in derselben Mini-ID die Hilfe-Dateien unter `locales/de/help/` und `locales/en/help/` an und setzt die Taste **Hilfe** über `views/partials/help-field.php`.

### VP0 — Plan

- Start: dieser Auftrag.
- Lesen: `docs/PLANER-REST-PLAN.md`, `docs/TODOS.md`, `AGENTS.md`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `src/App.php`, `src/Auth/AuthService.php`, `src/Csrf.php`, `src/Department/DepartmentAccess.php`, `src/Menu/MenuRegistry.php`, `src/User/RoleResolver.php`, `src/Settings/SettingsRegistry.php`, `src/Settings/SettingsStore.php`, `src/Settings/DateDisplaySettings.php`, `src/Help/HelpCatalog.php`, `src/autoload.php`, `src/Database/Database.php`, `src/Accounting/VoucherDocumentPdfService.php`, `src/Accounting/VoucherFileStorage.php`, `src/Media/MediaStorage.php`, `index.php`, `views/layout/app.php`, `views/modules/einstellungen.php`, `views/settings/tab-departments.php`, `views/settings/tab-date-display.php`, `views/partials/help-field.php`, `locales/de/frame.json`, `locales/en/frame.json`, `locales/de/settings.json`, `locales/en/settings.json`, `locales/de/help/einstellungen-abteilungen-departments-modules.json`, `locales/en/help/einstellungen-abteilungen-departments-modules.json`, `database/migrations/042_security_log.sql`, `database/migrations/067_stock_structure.sql`, `database/migrations/085_work_centers.sql`, `database/migrations/108_hr_teams.sql`, `database/migrations/159_production_lines.sql`, `database/migrations/163_article_property_base_seeds.sql`, `database/migrations/167_article_variants_units.sql`, `database/migrations/175_fixed_assets.sql`, `database/migrations/196_team_asset_location.sql`, `database/migrations/197_user_notice_acks.sql`, `composer.json`, `assets/css/dg.css`.
- Ändern: `docs/PLANER-REST-PLAN.md`, `docs/TODOS.md` nur der Backlog-Verweis.
- Tun: Block A1-01 Repository lesen. A1-02 PHP und Backend im Ist festhalten. A1-03 MariaDB-Tabellen im Ist festhalten. A1-04 Login und Session im Ist festhalten. A1-05 Rechte im Ist festhalten. A1-06 PHP-Oberfläche und JavaScript im Ist festhalten. A1-07 vorhandene Routen im Ist festhalten. A1-08 Git-Stand `dev` festhalten. A1-09 Integrationsbericht in diesem Plan. Vollständigen Plan schreiben. Planer im Backlog nennen. Cutover bleibt vorn.
- Nicht: kein Code. Keine Migration. Kein Merge.
- Abnahme: Schritte A1-01, A1-02, A1-03, A1-04, A1-05, A1-06, A1-07, A1-08, A1-09 erfüllt. Plan liegt vor. Jeder Hauptabschnitt der Rohstruktur hat eine Mini-ID. Lesen und Ändern jeder Mini-ID nennen Dateipfade. `docs/TODOS.md` zeigt **Nächste Session** weiter **C3 / IC8–IC11**.
- Selftest: keiner.
- Erledigt mit diesem Plan.

### VP1 — Zugang

- Start: VP0 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `src/Settings/DateDisplaySettings.php`, `src/Settings/SettingsRegistry.php`, `src/Settings/SettingsStore.php`, `src/Settings/SettingsUiText.php`, `src/Department/DepartmentAccess.php`, `src/Menu/MenuRegistry.php`, `src/Csrf.php`, `src/autoload.php`, `src/User/RoleResolver.php`, `index.php`, `views/modules/einstellungen.php`, `views/settings/tab-date-display.php`, `views/settings/tab-departments.php`, `views/partials/help-field.php`, `locales/de/frame.json`, `locales/en/frame.json`, `locales/de/settings.json`, `locales/en/settings.json`, `locales/de/help/einstellungen-abteilungen-departments-modules.json`, `locales/en/help/einstellungen-abteilungen-departments-modules.json`
- Ändern: `src/Settings/PlannerSettings.php` neu, `src/Planner/PlannerUiText.php` neu, `src/Settings/SettingsRegistry.php`, `src/Department/DepartmentAccess.php`, `src/Menu/MenuRegistry.php`, `src/autoload.php`, `index.php` nur Einstellungs-POST, Planer-Einstellung und Route `planer`, `views/modules/einstellungen.php`, `views/settings/tab-planer.php` neu, `views/modules/planer.php` neu, `locales/de/planner.json` neu, `locales/en/planner.json` neu, `locales/de/frame.json`, `locales/en/frame.json`, `locales/de/settings.json`, `locales/en/settings.json`, `locales/de/help/einstellungen-planer-enabled.json` neu, `locales/en/help/einstellungen-planer-enabled.json` neu, `bin/planer-vp1-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: B1-01 Modulgrenze unter `src/Planner/` und `views/modules/planer.php`. B1-02 Oberfläche bleibt PHP in `views/modules/planer.php`. JavaScript kommt ab VP8 als `assets/js/planer-editor.js`. Kein TypeScript. B1-03 kein `package.json` und kein JS-Build; Start bleibt PHP. B1-07 Fehlerseite ohne Schalter oder Recht leitet nach `/app`. B1-09 Start steht in `docs/PLANER-REST-PLAN.md`. Q1-07 Abteilungsrecht `planer`. Q1-11 Modulrecht `none`/`partial`/`full`. Schalter in `src/Settings/PlannerSettings.php` Standard aus. Menü nur bei Schalter und Recht. Leere Seite `views/modules/planer.php`. `src/Menu/MenuRegistry.php` zeigt **Planer** auch ohne Katalogrecht. Kundenkonto sieht nichts. Hilfe am Schalter. Guard `php bin/ui-form-spacing-selftest.php`.
- Nicht: keine Migration. Keine Zeichenfläche. Katalogrecht öffnet nicht. Kein TypeScript. Kein `package.json`.
- Abnahme: Schritte B1-01, B1-02, B1-03, B1-07, B1-09, Q1-07, Q1-11 erfüllt. Selftest grün. Guard grün. Standard aus. Ohne Schalter oder Recht kein Zugang. CSRF `_csrf`. Kein TypeScript. Kein `package.json`. Hilfe `locales/de/help/einstellungen-planer-enabled.json` und `locales/en/help/einstellungen-planer-enabled.json` da.
- Selftest: `php bin/planer-vp1-selftest.php`

### VP2 — Schema Kern

- Start: VP1 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `database/migrations/001_initial.sql`, `database/migrations/002_contacts.sql`, `database/migrations/003_bookings.sql`, `database/migrations/004_merge_kunde_lieferant.sql`, `database/migrations/005_contact_roles_crm.sql`, `database/migrations/006_bank_social.sql`, `database/migrations/007_employee_data.sql`, `database/migrations/008_mail_log.sql`, `database/migrations/009_settings.sql`, `database/migrations/010_calendar_staff.sql`, `database/migrations/011_media.sql`, `database/migrations/012_department_access.sql`, `database/migrations/013_number_range_history.sql`, `database/migrations/014_calendar_working_hours.sql`, `database/migrations/015_calendar_articles.sql`, `database/migrations/016_calendar_links_and_article_catalog.sql`, `database/migrations/017_catalog_kind_and_department_catalog.sql`, `database/migrations/018_merge_purchasing_into_catalog.sql`, `database/migrations/019_contact_company_links.sql`, `database/migrations/020_mailboxes.sql`, `database/migrations/021_mailbox_smtp.sql`, `database/migrations/022_password_reset.sql`, `database/migrations/023_mail_imap_folders.sql`, `database/migrations/024_chart_of_accounts.sql`, `database/migrations/025_chart_account_name_index.sql`, `database/migrations/026_vouchers.sql`, `database/migrations/027_voucher_lines_and_types.sql`, `database/migrations/028_voucher_reverse_charge.sql`, `database/migrations/029_voucher_payment_status.sql`, `database/migrations/030_voucher_items.sql`, `database/migrations/031_voucher_delivery_date.sql`, `database/migrations/032_voucher_arap.sql`, `database/migrations/033_bank_transfers.sql`, `database/migrations/034_ledger.sql`, `database/migrations/035_voucher_files.sql`, `database/migrations/036_contact_register_fields.sql`, `database/migrations/037_voucher_drafts.sql`, `database/migrations/038_supplier_customer_number.sql`, `database/migrations/039_website_pages.sql`, `database/migrations/040_kdv_customers.sql`, `database/migrations/041_login_attempts.sql`, `database/migrations/042_security_log.sql`, `database/migrations/043_website_forms.sql`, `database/migrations/044_website_pageviews.sql`, `database/migrations/045_booking_code.sql`, `database/migrations/046_contact_email_existence.sql`, `database/migrations/047_kdv_license_shop_account.sql`, `database/migrations/048_kdv_shop_password_reset.sql`, `database/migrations/049_kdv_mailbox_credentials.sql`, `database/migrations/050_support_access.sql`, `database/migrations/051_ledger_datev.sql`, `database/migrations/052_banking_manual.sql`, `database/migrations/053_elster_submissions.sql`, `database/migrations/054_cash_day_closing.sql`, `database/migrations/055_voucher_document_chain.sql`, `database/migrations/056_voucher_document_status.sql`, `database/migrations/057_voucher_document_texts.sql`, `database/migrations/058_voucher_document_legal_clauses.sql`, `database/migrations/059_voucher_payment_terms_dunning.sql`, `database/migrations/060_voucher_payments.sql`, `database/migrations/061_time_clock.sql`, `database/migrations/062_time_overtime.sql`, `database/migrations/063_arbzg_reminders.sql`, `database/migrations/064_bank_tx_fingerprint.sql`, `database/migrations/065_stock_management.sql`, `database/migrations/066_stock_position.sql`, `database/migrations/067_stock_structure.sql`, `database/migrations/068_stock_shelf_slot_kinds.sql`, `database/migrations/069_stock_barcodes_receipt_issue.sql`, `database/migrations/070_academy.sql`, `database/migrations/071_academy_departments.sql`, `database/migrations/072_academy_module_departments.sql`, `database/migrations/073_website_terminkalender_booking.sql`, `database/migrations/074_website_online_booking_editor.sql`, `database/migrations/075_website_terminkalender_kunde_video.sql`, `database/migrations/076_website_legal_variants.sql`, `database/migrations/077_kichel_protocol.sql`, `database/migrations/078_user_auth_source.sql`, `database/migrations/079_stock_reservations.sql`, `database/migrations/080_article_purchase_sources.sql`, `database/migrations/081_purchase_list_items.sql`, `database/migrations/082_kdv_orgs_multi_firma.sql`, `database/migrations/083_offer_mail_acceptance.sql`, `database/migrations/084_recipes.sql`, `database/migrations/085_work_centers.sql`, `database/migrations/086_recipe_routing_snapshots.sql`, `database/migrations/087_recipe_run_actuals.sql`, `database/migrations/088_multi_firma_gewinnermittlung.sql`, `database/migrations/089_multi_firma_history_shared.sql`, `database/migrations/090_time_corrections.sql`, `database/migrations/091_time_shift_templates.sql`, `database/migrations/092_time_shift_assignments.sql`, `database/migrations/093_time_absences.sql`, `database/migrations/094_time_payroll_exports.sql`, `database/migrations/095_calendar_employee_contact_required.sql`, `database/migrations/096_time_kiosk_pin.sql`, `database/migrations/097_time_kiosk_website_page.sql`, `database/migrations/098_time_payroll_ot_payouts.sql`, `database/migrations/099_time_correction_attachments.sql`, `database/migrations/100_time_absence_types.sql`, `database/migrations/101_time_absence_attachments.sql`, `database/migrations/102_mobile_app_auth.sql`, `database/migrations/103_mobile_app_download_page.sql`, `database/migrations/104_staff_access_invites.sql`, `database/migrations/105_time_vacation_planning_reminders.sql`, `database/migrations/106_academy_module_target_page.sql`, `database/migrations/107_time_absence_adjustments.sql`, `database/migrations/108_hr_teams.sql`, `database/migrations/109_department_members_contact.sql`, `database/migrations/110_price_list_website_page.sql`, `database/migrations/111_article_price_list_online.sql`, `database/migrations/112_writer_documents.sql`, `database/migrations/113_call_log.sql`, `database/migrations/114_gift_vouchers.sql`, `database/migrations/117_article_warranty.sql`, `database/migrations/118_gift_voucher_extend.sql`, `database/migrations/119_complaints.sql`, `database/migrations/120_complaint_attachments.sql`, `database/migrations/121_flyer_templates.sql`, `database/migrations/122_gift_voucher_catalog_article.sql`, `database/migrations/123_machine_capacity_maintenance.sql`, `database/migrations/124_machine_booking_windows.sql`, `database/migrations/125_payroll_wage_types.sql`, `database/migrations/126_payroll_employee_wage_assignments.sql`, `database/migrations/127_payroll_rate_tables.sql`, `database/migrations/128_payroll_runs.sql`, `database/migrations/129_payroll_documents.sql`, `database/migrations/130_payroll_fibu_batches.sql`, `database/migrations/131_payroll_sepa_exports.sql`, `database/migrations/132_payroll_sv_exports.sql`, `database/migrations/133_elster_submissions_payroll.sql`, `database/migrations/134_gobd_void_vat_taxation.sql`, `database/migrations/135_company_proofs.sql`, `database/migrations/136_recruiting.sql`, `database/migrations/137_recruiting_publish_channels.sql`, `database/migrations/138_video_publish.sql`, `database/migrations/139_hr_personnel_events.sql`, `database/migrations/140_contract_templates.sql`, `database/migrations/141_calendar_employee_day_windows.sql`, `database/migrations/142_purchase_list_amazon.sql`, `database/migrations/143_machine_knowledge_links.sql`, `database/migrations/144_user_signatures.sql`, `database/migrations/145_tse_transactions.sql`, `database/migrations/146_cash_locations.sql`, `database/migrations/147_cash_registers.sql`, `database/migrations/148_cash_tse_assignments.sql`, `database/migrations/149_cash_sessions.sql`, `database/migrations/150_cash_receipts.sql`, `database/migrations/151_cash_payments.sql`, `database/migrations/152_cash_register_day_closings.sql`, `database/migrations/153_cash_audit_exports.sql`, `database/migrations/154_voucher_payment_cash_register.sql`, `database/migrations/155_cash_tse_outage.sql`, `database/migrations/156_cash_journal_receipt.sql`, `database/migrations/157_cash_ers_melde.sql`, `database/migrations/158_cash_tse_deferred.sql`, `database/migrations/159_production_lines.sql`, `database/migrations/160_production_line_buffers.sql`, `database/migrations/161_kichel_quality.sql`, `database/migrations/162_article_properties.sql`, `database/migrations/163_article_property_base_seeds.sql`, `database/migrations/164_article_property_industry_seeds.sql`, `database/migrations/165_article_fixed_asset.sql`, `database/migrations/166_article_property_history.sql`, `database/migrations/167_article_variants_units.sql`, `database/migrations/168_stock_lots.sql`, `database/migrations/169_stock_inventory_lots.sql`, `database/migrations/170_voucher_import_review.sql`, `database/migrations/171_mobile_push_devices.sql`, `database/migrations/172_mobile_app_download_slug.sql`, `database/migrations/173_units.sql`, `database/migrations/174_kdv_customers_contact_id.sql`, `database/migrations/175_fixed_assets.sql`, `database/migrations/176_order_jobs.sql`, `database/migrations/177_order_job_time.sql`, `database/migrations/178_order_job_material.sql`, `database/migrations/179_order_job_equipment.sql`, `database/migrations/180_order_job_snapshots.sql`, `database/migrations/181_order_job_acceptance.sql`, `database/migrations/182_order_job_milestones.sql`, `database/migrations/183_order_job_customer_tokens.sql`, `database/migrations/184_article_classification.sql`, `database/migrations/185_article_pack_chain.sql`, `database/migrations/186_article_purchase_order_fields.sql`, `database/migrations/187_article_property_logistics_seed.sql`, `database/migrations/188_article_property_quality_seed.sql`, `database/migrations/189_article_property_sustainability_seed.sql`, `database/migrations/190_article_standard_import.sql`, `database/migrations/191_order_job_schedule.sql`, `database/migrations/192_user_ui_locale.sql`, `database/migrations/193_document_locale.sql`, `database/migrations/194_order_job_assignees.sql`, `database/migrations/195_order_job_event_contact.sql`, `database/migrations/196_team_asset_location.sql`, `database/migrations/197_user_notice_acks.sql`.
- Ändern: `database/migrations/<n>_planner_core.sql` neu, `bin/planer-vp2-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status und vergebene Nummer.
- Tun: C1-01 Workspace ist die Instanz, keine Tabelle Workspace. C1-02 Tabelle `dg_planner_plans`. C1-03 Tabelle `dg_planner_sheets`. C1-04 Tabelle `dg_planner_layers`. C1-05 Tabelle `dg_planner_objects`. C1-06 Tabelle `dg_planner_geometries`. C1-07 Tabelle `dg_planner_object_properties`. C1-08 Tabelle `dg_planner_object_relations`. C1-11 Migration anlegen. Spalten laut Speichermodell VP2.
- Nicht: keine Seite die speichert. Keine Änderung an `dg_stock_locations`, `dg_stock_halls`, `dg_stock_shelves`, `dg_stock_places`, `dg_work_centers`, `dg_fixed_assets`, `dg_calendar_articles`. Keine Asset-Tabelle.
- Abnahme: Schritte C1-01, C1-02, C1-03, C1-04, C1-05, C1-06, C1-07, C1-08, C1-11 erfüllt. Selftest grün. Die sieben Kerntabellen und Spalten da. Stamm-Tabellen unverändert. Nummer in `docs/PLANER-REST-PLAN.md`.
- Selftest: `php bin/planer-vp2-selftest.php`

### VP3 — Schema Datei und Stand

- Start: VP2 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `database/migrations/<n>_planner_core.sql`, `database/migrations/001_initial.sql`, `database/migrations/002_contacts.sql`, `database/migrations/003_bookings.sql`, `database/migrations/004_merge_kunde_lieferant.sql`, `database/migrations/005_contact_roles_crm.sql`, `database/migrations/006_bank_social.sql`, `database/migrations/007_employee_data.sql`, `database/migrations/008_mail_log.sql`, `database/migrations/009_settings.sql`, `database/migrations/010_calendar_staff.sql`, `database/migrations/011_media.sql`, `database/migrations/012_department_access.sql`, `database/migrations/013_number_range_history.sql`, `database/migrations/014_calendar_working_hours.sql`, `database/migrations/015_calendar_articles.sql`, `database/migrations/016_calendar_links_and_article_catalog.sql`, `database/migrations/017_catalog_kind_and_department_catalog.sql`, `database/migrations/018_merge_purchasing_into_catalog.sql`, `database/migrations/019_contact_company_links.sql`, `database/migrations/020_mailboxes.sql`, `database/migrations/021_mailbox_smtp.sql`, `database/migrations/022_password_reset.sql`, `database/migrations/023_mail_imap_folders.sql`, `database/migrations/024_chart_of_accounts.sql`, `database/migrations/025_chart_account_name_index.sql`, `database/migrations/026_vouchers.sql`, `database/migrations/027_voucher_lines_and_types.sql`, `database/migrations/028_voucher_reverse_charge.sql`, `database/migrations/029_voucher_payment_status.sql`, `database/migrations/030_voucher_items.sql`, `database/migrations/031_voucher_delivery_date.sql`, `database/migrations/032_voucher_arap.sql`, `database/migrations/033_bank_transfers.sql`, `database/migrations/034_ledger.sql`, `database/migrations/035_voucher_files.sql`, `database/migrations/036_contact_register_fields.sql`, `database/migrations/037_voucher_drafts.sql`, `database/migrations/038_supplier_customer_number.sql`, `database/migrations/039_website_pages.sql`, `database/migrations/040_kdv_customers.sql`, `database/migrations/041_login_attempts.sql`, `database/migrations/042_security_log.sql`, `database/migrations/043_website_forms.sql`, `database/migrations/044_website_pageviews.sql`, `database/migrations/045_booking_code.sql`, `database/migrations/046_contact_email_existence.sql`, `database/migrations/047_kdv_license_shop_account.sql`, `database/migrations/048_kdv_shop_password_reset.sql`, `database/migrations/049_kdv_mailbox_credentials.sql`, `database/migrations/050_support_access.sql`, `database/migrations/051_ledger_datev.sql`, `database/migrations/052_banking_manual.sql`, `database/migrations/053_elster_submissions.sql`, `database/migrations/054_cash_day_closing.sql`, `database/migrations/055_voucher_document_chain.sql`, `database/migrations/056_voucher_document_status.sql`, `database/migrations/057_voucher_document_texts.sql`, `database/migrations/058_voucher_document_legal_clauses.sql`, `database/migrations/059_voucher_payment_terms_dunning.sql`, `database/migrations/060_voucher_payments.sql`, `database/migrations/061_time_clock.sql`, `database/migrations/062_time_overtime.sql`, `database/migrations/063_arbzg_reminders.sql`, `database/migrations/064_bank_tx_fingerprint.sql`, `database/migrations/065_stock_management.sql`, `database/migrations/066_stock_position.sql`, `database/migrations/067_stock_structure.sql`, `database/migrations/068_stock_shelf_slot_kinds.sql`, `database/migrations/069_stock_barcodes_receipt_issue.sql`, `database/migrations/070_academy.sql`, `database/migrations/071_academy_departments.sql`, `database/migrations/072_academy_module_departments.sql`, `database/migrations/073_website_terminkalender_booking.sql`, `database/migrations/074_website_online_booking_editor.sql`, `database/migrations/075_website_terminkalender_kunde_video.sql`, `database/migrations/076_website_legal_variants.sql`, `database/migrations/077_kichel_protocol.sql`, `database/migrations/078_user_auth_source.sql`, `database/migrations/079_stock_reservations.sql`, `database/migrations/080_article_purchase_sources.sql`, `database/migrations/081_purchase_list_items.sql`, `database/migrations/082_kdv_orgs_multi_firma.sql`, `database/migrations/083_offer_mail_acceptance.sql`, `database/migrations/084_recipes.sql`, `database/migrations/085_work_centers.sql`, `database/migrations/086_recipe_routing_snapshots.sql`, `database/migrations/087_recipe_run_actuals.sql`, `database/migrations/088_multi_firma_gewinnermittlung.sql`, `database/migrations/089_multi_firma_history_shared.sql`, `database/migrations/090_time_corrections.sql`, `database/migrations/091_time_shift_templates.sql`, `database/migrations/092_time_shift_assignments.sql`, `database/migrations/093_time_absences.sql`, `database/migrations/094_time_payroll_exports.sql`, `database/migrations/095_calendar_employee_contact_required.sql`, `database/migrations/096_time_kiosk_pin.sql`, `database/migrations/097_time_kiosk_website_page.sql`, `database/migrations/098_time_payroll_ot_payouts.sql`, `database/migrations/099_time_correction_attachments.sql`, `database/migrations/100_time_absence_types.sql`, `database/migrations/101_time_absence_attachments.sql`, `database/migrations/102_mobile_app_auth.sql`, `database/migrations/103_mobile_app_download_page.sql`, `database/migrations/104_staff_access_invites.sql`, `database/migrations/105_time_vacation_planning_reminders.sql`, `database/migrations/106_academy_module_target_page.sql`, `database/migrations/107_time_absence_adjustments.sql`, `database/migrations/108_hr_teams.sql`, `database/migrations/109_department_members_contact.sql`, `database/migrations/110_price_list_website_page.sql`, `database/migrations/111_article_price_list_online.sql`, `database/migrations/112_writer_documents.sql`, `database/migrations/113_call_log.sql`, `database/migrations/114_gift_vouchers.sql`, `database/migrations/117_article_warranty.sql`, `database/migrations/118_gift_voucher_extend.sql`, `database/migrations/119_complaints.sql`, `database/migrations/120_complaint_attachments.sql`, `database/migrations/121_flyer_templates.sql`, `database/migrations/122_gift_voucher_catalog_article.sql`, `database/migrations/123_machine_capacity_maintenance.sql`, `database/migrations/124_machine_booking_windows.sql`, `database/migrations/125_payroll_wage_types.sql`, `database/migrations/126_payroll_employee_wage_assignments.sql`, `database/migrations/127_payroll_rate_tables.sql`, `database/migrations/128_payroll_runs.sql`, `database/migrations/129_payroll_documents.sql`, `database/migrations/130_payroll_fibu_batches.sql`, `database/migrations/131_payroll_sepa_exports.sql`, `database/migrations/132_payroll_sv_exports.sql`, `database/migrations/133_elster_submissions_payroll.sql`, `database/migrations/134_gobd_void_vat_taxation.sql`, `database/migrations/135_company_proofs.sql`, `database/migrations/136_recruiting.sql`, `database/migrations/137_recruiting_publish_channels.sql`, `database/migrations/138_video_publish.sql`, `database/migrations/139_hr_personnel_events.sql`, `database/migrations/140_contract_templates.sql`, `database/migrations/141_calendar_employee_day_windows.sql`, `database/migrations/142_purchase_list_amazon.sql`, `database/migrations/143_machine_knowledge_links.sql`, `database/migrations/144_user_signatures.sql`, `database/migrations/145_tse_transactions.sql`, `database/migrations/146_cash_locations.sql`, `database/migrations/147_cash_registers.sql`, `database/migrations/148_cash_tse_assignments.sql`, `database/migrations/149_cash_sessions.sql`, `database/migrations/150_cash_receipts.sql`, `database/migrations/151_cash_payments.sql`, `database/migrations/152_cash_register_day_closings.sql`, `database/migrations/153_cash_audit_exports.sql`, `database/migrations/154_voucher_payment_cash_register.sql`, `database/migrations/155_cash_tse_outage.sql`, `database/migrations/156_cash_journal_receipt.sql`, `database/migrations/157_cash_ers_melde.sql`, `database/migrations/158_cash_tse_deferred.sql`, `database/migrations/159_production_lines.sql`, `database/migrations/160_production_line_buffers.sql`, `database/migrations/161_kichel_quality.sql`, `database/migrations/162_article_properties.sql`, `database/migrations/163_article_property_base_seeds.sql`, `database/migrations/164_article_property_industry_seeds.sql`, `database/migrations/165_article_fixed_asset.sql`, `database/migrations/166_article_property_history.sql`, `database/migrations/167_article_variants_units.sql`, `database/migrations/168_stock_lots.sql`, `database/migrations/169_stock_inventory_lots.sql`, `database/migrations/170_voucher_import_review.sql`, `database/migrations/171_mobile_push_devices.sql`, `database/migrations/172_mobile_app_download_slug.sql`, `database/migrations/173_units.sql`, `database/migrations/174_kdv_customers_contact_id.sql`, `database/migrations/175_fixed_assets.sql`, `database/migrations/176_order_jobs.sql`, `database/migrations/177_order_job_time.sql`, `database/migrations/178_order_job_material.sql`, `database/migrations/179_order_job_equipment.sql`, `database/migrations/180_order_job_snapshots.sql`, `database/migrations/181_order_job_acceptance.sql`, `database/migrations/182_order_job_milestones.sql`, `database/migrations/183_order_job_customer_tokens.sql`, `database/migrations/184_article_classification.sql`, `database/migrations/185_article_pack_chain.sql`, `database/migrations/186_article_purchase_order_fields.sql`, `database/migrations/187_article_property_logistics_seed.sql`, `database/migrations/188_article_property_quality_seed.sql`, `database/migrations/189_article_property_sustainability_seed.sql`, `database/migrations/190_article_standard_import.sql`, `database/migrations/191_order_job_schedule.sql`, `database/migrations/192_user_ui_locale.sql`, `database/migrations/193_document_locale.sql`, `database/migrations/194_order_job_assignees.sql`, `database/migrations/195_order_job_event_contact.sql`, `database/migrations/196_team_asset_location.sql`, `database/migrations/197_user_notice_acks.sql`.
- Ändern: `database/migrations/<n>_planner_assets.sql` neu, `bin/planer-vp3-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status und vergebene Nummer.
- Tun: C1-09 Tabelle `dg_planner_assets` und `dg_planner_template_assets`. C1-10 Tabellen `dg_planner_versions` und `dg_planner_revisions`. Dazu `dg_planner_templates`, `dg_planner_connector_refs`, `dg_planner_views`. C1-11 zweite Migration. C1-12 noch ohne Laufzeitprüfung, nur Fremdschlüssel innerhalb der Instanz-DB.
- Nicht: kein Upload. Kein Export. Keine Stamm-Tabelle ändern.
- Abnahme: Schritte C1-09, C1-10, C1-11, C1-12 erfüllt. Selftest grün. Die Tabellen da. Fremdschlüssel auf Plan und Objekt.
- Selftest: `php bin/planer-vp3-selftest.php`

### VP4 — Speichern und Laden

- Start: VP3 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Csrf.php`, `src/Settings/PlannerSettings.php`, `src/Planner/PlannerUiText.php`, `src/Department/DepartmentAccess.php`, `src/autoload.php`, `index.php`, `views/modules/planer.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`
- Ändern: `src/Planner/PlannerStore.php` neu, `src/autoload.php`, `index.php` POST und Laden `planer`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-name.json` neu, `locales/en/help/planer-name.json` neu, `bin/planer-vp4-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: C1-02 Projekt anlegen, lesen, umbenennen, löschen in `src/Planner/PlannerStore.php`. C1-03 Blatt 1000 × 1000 mm anlegen. C1-04 eine Ebene anlegen. Speichern und Laden. `lock_version` 1. `partial` schreibt nicht. CSRF `_csrf`. Hilfe am Feld Name. Guard.
- Nicht: keine Zeichenfläche. Kein Stammsatz-Feld. Kein Zoom.
- Abnahme: Schritte C1-02, C1-03, C1-04 erfüllt. Selftest grün. Guard grün. Anlegen, Liste, Öffnen, Speichern, Umbenennen, Löschen rund. CSRF fehlt = kein Schreiben. Ungültige `plan_id` = Liste. Löschen entfernt Planinhalt. `dg_stock_places` und `dg_fixed_assets` unverändert.
- Selftest: `php bin/planer-vp4-selftest.php`

### VP5 — Dateien

- Start: VP4 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Accounting/VoucherFileStorage.php`, `src/Media/MediaStorage.php`, `src/Planner/PlannerStore.php`, `index.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `src/Planner/PlannerAssetStorage.php` neu, `src/autoload.php`, `.gitignore` nur wenn `storage/planner/` sonst eingecheckt würde, `index.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-asset-file.json` neu, `locales/en/help/planer-asset-file.json` neu, `bin/planer-vp5-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: C1-09 Datei hochladen, Metadaten in `dg_planner_assets`, Ablage `storage/planner/{assetId}/`. Typ und Größe prüfen. Download nur mit Recht. Keine Base64 in MariaDB. Hilfe am Dateifeld. Guard.
- Nicht: kein DXF-Inhalt lesen. Das ist VP52. Keine IFC-Lesung.
- Abnahme: Schritte C1-09 erfüllt. Selftest grün. Erlaubte Datei liegt unter `storage/planner/`. Falscher Typ abgelehnt. Ohne Recht kein Download.
- Selftest: `php bin/planer-vp5-selftest.php`

### VP6 — Version

- Start: VP5 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `index.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `src/Planner/PlannerStore.php`, `index.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-version-label.json` neu, `locales/en/help/planer-version-label.json` neu, `bin/planer-vp6-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: C1-10 Stand in `dg_planner_versions` speichern. Liste der Stände. Wiederherstellen. Zwei Stände vergleichen und geänderte Kennungen nennen. Revision in `dg_planner_revisions`. Hilfe am Feld Bezeichnung. Guard.
- Nicht: kein Rückgängig im Browser. Das ist VP14.
- Abnahme: Schritte C1-10 erfüllt. Selftest grün. Wiederherstellen bringt denselben Millimeterstand. Vergleich nennt Unterschiede.
- Selftest: `php bin/planer-vp6-selftest.php`

### VP7 — Konflikt

- Start: VP6 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `index.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `src/Planner/PlannerStore.php`, `index.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp7-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: O1-09 gleichzeitiges Speichern erkennen. Speichern mit alter `lock_version` ablehnen. Hinweis neu laden. Daten bleiben. Kein stilles Überschreiben. Guard.
- Nicht: kein stilles Zusammenführen zweier Stände.
- Abnahme: Schritte O1-09 erfüllt. Selftest grün. Zweiter Schreiber ohne neue `lock_version` schreibt nicht. Erster Stand bleibt lesbar.
- Selftest: `php bin/planer-vp7-selftest.php`

### VP8 — Editor-Rahmen

- Start: VP7 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `views/modules/planer.php`, `views/layout/app.php`, `assets/css/dg.css`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`
- Ändern: `views/modules/planer.php`, `assets/js/planer-editor.js` neu, `views/layout/app.php` nur Einbindung, `assets/css/dg.css` nur `.dg-planer`, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp8-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: D1-01 Editor-Grundlayout: Menüleiste Datei Bearbeiten Ansicht Einfügen Planung Export als Katalog-Buttons. Links Struktur. Mitte Fläche-Platzhalter. Rechts Eigenschaften. Unten Status Koordinate, Maßstab, Raster, Einheit. Guard.
- Nicht: noch kein Konva. Noch kein Zeichenwerkzeug.
- Abnahme: Schritte D1-01 erfüllt. Selftest grün. Guard grün. Fünf Bereiche da. `assets/js/planer-editor.js` nur wenn `$contentTemplate` `modules/planer` ist.
- Selftest: `php bin/planer-vp8-selftest.php`

### VP9 — 2D-Fläche

- Start: VP8 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `assets/js/planer-editor.js`, `views/modules/planer.php`, `assets/css/dg.css`, `locales/de/planner.json`, `locales/en/planner.json`, `views/layout/app.php`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `assets/js/vendor/JsBarcode.all.min.js`, `assets/js/vendor/dg-einvoice-xml.mjs`, `assets/js/vendor/dg-voucher-ocr-apply.mjs`, `assets/js/vendor/html5-qrcode.min.js`, `assets/js/vendor/qr-code-styling.js`, `assets/js/vendor/qrcode.js`, `assets/js/vendor/receipt-parse-core.mjs`, `assets/js/vendor/tiptap-writer.mjs`.
- Ändern: `assets/js/vendor/konva.min.js` neu, `assets/js/vendor/konva.LICENSE.txt` neu, `assets/js/planer-2d.js` neu, `assets/js/planer-editor.js`, `views/layout/app.php`, `views/modules/planer.php`, `assets/css/dg.css`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-grid-mm.json` neu, `locales/en/help/planer-grid-mm.json` neu, `locales/de/help/planer-unit.json` neu, `locales/en/help/planer-unit.json` neu, `bin/planer-vp9-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: B1-04 Konva.js lokal laden. D1-02 Konva Stage. D1-03 Koordinatensystem Ursprung links unten, X rechts, Y oben. D1-04 Zoom. D1-05 Pan. D1-06 Hintergrundraster. D1-07 Rastermaß. D1-08 Anzeige mm, cm, m. D1-12 Fläche für Desktop und schmale Breite. Hilfe an Raster und Einheit. Guard.
- Nicht: kein CDN. Die Dateien `assets/js/vendor/JsBarcode.all.min.js`, `assets/js/vendor/dg-einvoice-xml.mjs`, `assets/js/vendor/dg-voucher-ocr-apply.mjs`, `assets/js/vendor/html5-qrcode.min.js`, `assets/js/vendor/qr-code-styling.js`, `assets/js/vendor/qrcode.js`, `assets/js/vendor/receipt-parse-core.mjs`, `assets/js/vendor/tiptap-writer.mjs` nicht ändern. Raster ändert keinen gespeicherten Millimeter.
- Abnahme: Schritte B1-04, D1-02, D1-03, D1-04, D1-05, D1-06, D1-07, D1-08, D1-12 erfüllt. Selftest grün. Zoom und Pan. Umrechnung mm, cm, m. `assets/js/vendor/konva.LICENSE.txt` enthält MIT. Selftest findet kein `http` in der Einbindung.
- Selftest: `php bin/planer-vp9-selftest.php`

### VP10 — Auswahl und Ebene

- Start: VP9 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `assets/js/planer-2d.js`, `assets/js/planer-editor.js`, `views/modules/planer.php`, `src/Planner/PlannerStore.php`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `assets/js/planer-2d.js`, `assets/js/planer-editor.js`, `views/modules/planer.php`, `src/Planner/PlannerStore.php`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-layer-name.json` neu, `locales/en/help/planer-layer-name.json` neu, `locales/de/help/planer-layer-visible.json` neu, `locales/en/help/planer-layer-visible.json` neu, `locales/de/help/planer-layer-locked.json` neu, `locales/en/help/planer-layer-locked.json` neu, `locales/de/help/planer-object-locked.json` neu, `locales/en/help/planer-object-locked.json` neu, `bin/planer-vp10-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: D1-09 Ebenen getrennt zeichnen. D1-10 Auswahlwerkzeug. D1-11 Editor-Zustand. E1-08 Mehrfachauswahl. Ebene anlegen, einblenden, sperren. Objekt sperren. Gespeichertes Objekt erscheint. Hilfe an den neuen Feldern. Guard.
- Nicht: noch kein neues Zeichenwerkzeug.
- Abnahme: Schritte D1-09, D1-10, D1-11, E1-08 erfüllt. Selftest grün. Auswahl und Mehrfachauswahl. Gesperrte Ebene nicht änderbar. Sichtbarkeit speichern und laden.
- Selftest: `php bin/planer-vp10-selftest.php`

### VP11 — Formen

- Start: VP10 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `assets/js/planer-2d.js`, `assets/js/planer-editor.js`, `views/modules/planer.php`, `src/Planner/PlannerStore.php`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `assets/js/planer-2d.js`, `assets/js/planer-editor.js`, `views/modules/planer.php`, `src/Planner/PlannerStore.php`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-kind.json` neu, `locales/en/help/planer-kind.json` neu, `bin/planer-vp11-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: E1-01 Rechteck zeichnen. E1-02 Linie zeichnen. E1-03 Kreis zeichnen. E1-04 Polygon zeichnen. Dazu Punkt, Polylinie und Bogen aus Abschnitt 7.1. `kind` und `geom_type` speichern. Hilfe am Feld Art. Guard.
- Nicht: kein Stammsatz. Keine zweite Datenhaltung.
- Abnahme: Schritte E1-01, E1-02, E1-03, E1-04, Abschnitt 7.1 erfüllt. Selftest grün. Jede Form speichern und laden. Maße ganze Millimeter.
- Selftest: `php bin/planer-vp11-selftest.php`

### VP12 — Lage ändern

- Start: VP11 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `assets/js/planer-2d.js`, `assets/js/planer-editor.js`, `views/modules/planer.php`, `src/Planner/PlannerStore.php`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `assets/js/planer-2d.js`, `assets/js/planer-editor.js`, `views/modules/planer.php`, `src/Planner/PlannerStore.php`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-x-mm.json` neu, `locales/en/help/planer-x-mm.json` neu, `locales/de/help/planer-y-mm.json` neu, `locales/en/help/planer-y-mm.json` neu, `locales/de/help/planer-width-mm.json` neu, `locales/en/help/planer-width-mm.json` neu, `locales/de/help/planer-depth-mm.json` neu, `locales/en/help/planer-depth-mm.json` neu, `locales/de/help/planer-height-mm.json` neu, `locales/en/help/planer-height-mm.json` neu, `locales/de/help/planer-rotation-z-deg.json` neu, `locales/en/help/planer-rotation-z-deg.json` neu, `bin/planer-vp12-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: E1-05 Objekt verschieben. E1-06 Objekt drehen. E1-07 Objekt skalieren. Eigenschaften zeigen Lage, Maß, Drehung. Hilfe an den Feldern. Guard.
- Nicht: kein Bestand. Keine AfA. Kein Beleg.
- Abnahme: Schritte E1-05, E1-06, E1-07 erfüllt. Selftest grün. Werte nach Laden gleich. `dg_calendar_articles`, `dg_stock_places`, `dg_fixed_assets` unverändert.
- Selftest: `php bin/planer-vp12-selftest.php`

### VP13 — Kopieren Gruppe Löschen

- Start: VP12 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `assets/js/planer-2d.js`, `assets/js/planer-editor.js`, `views/modules/planer.php`, `src/Planner/PlannerStore.php`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `assets/js/planer-2d.js`, `assets/js/planer-editor.js`, `views/modules/planer.php`, `src/Planner/PlannerStore.php`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp13-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: E1-09 Gruppierung und Gruppe aufheben. E1-10 Kopieren, Ausschneiden, Einfügen mit neuer Kennung. E1-15 Objekt löschen und wiederherstellen, keine verwaiste Relation. Gruppe gemeinsam bewegen. Stamm bleibt. Guard.
- Nicht: kein Löschen eines Stammsatzes.
- Abnahme: Schritte E1-09, E1-10, E1-15 erfüllt. Selftest grün. Kopie hat neue `id`. Gruppe bewegt sich gemeinsam. Löschen hinterlässt keine verwaiste Relation.
- Selftest: `php bin/planer-vp13-selftest.php`

### VP14 — Rückgängig

- Start: VP13 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `assets/js/planer-2d.js`, `assets/js/planer-editor.js`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `assets/js/planer-2d.js`, `assets/js/planer-editor.js`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp14-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: E1-11 Rückgängig und Wiederholen in der offenen Sitzung. Sichtbar **Rückgängig** und **Wiederholen**. Guard.
- Nicht: kein Rückgängig über Speichern hinweg. Serverstand bleibt VP6.
- Abnahme: Schritte E1-11 erfüllt. Selftest grün. Rückgängig stellt den Sitzungsstand her. Nach Speichern und Laden ist die Liste leer.
- Selftest: `php bin/planer-vp14-selftest.php`

### VP15 — Fang und Maß

- Start: VP14 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `assets/js/planer-2d.js`, `assets/js/planer-editor.js`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `assets/js/planer-2d.js`, `assets/js/planer-editor.js`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-snap.json` neu, `locales/en/help/planer-snap.json` neu, `bin/planer-vp15-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: E1-12 Rasterfang und Objektfang. E1-13 Hilfslinien. E1-14 Bemaßung aus gespeicherten Millimetern. Ausrichten. Abstände verteilen. Hilfe am Fang. Guard.
- Nicht: Bemaßung speichert keine gerundete Anzeige.
- Abnahme: Schritte E1-12, E1-13, E1-14 erfüllt. Selftest grün. Fang setzt ganze Millimeter. Angezeigtes Maß gleich Abstand.
- Selftest: `php bin/planer-vp15-selftest.php`

### VP16 — Blatt und erster Weg

- Start: VP15 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `assets/js/planer-2d.js`, `assets/js/planer-editor.js`, `views/modules/planer.php`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `src/Planner/PlannerStore.php`, `index.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `assets/js/planer-2d.js`, `assets/js/planer-editor.js`, `locales/de/help/planer-sheet-width-mm.json` neu, `locales/en/help/planer-sheet-width-mm.json` neu, `locales/de/help/planer-sheet-height-mm.json` neu, `locales/en/help/planer-sheet-height-mm.json` neu, `locales/de/help/planer-view-name.json` neu, `locales/en/help/planer-view-name.json` neu, `bin/planer-vp16-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Abschnitt 17 Demonstrator: 1 Projekt anlegen. 2 Zeichenfläche öffnen. 3 Rechteck zeichnen. 4 Objekt wählen. 5 Objekt verschieben. 6 Objekt drehen. 7 Maße ändern. 8 Objekt speichern. 9 neu laden. 10 Projekt öffnen. 11 Daten wiederherstellen. Dazu Blattmaß ändern größer als 0. Mehrere Blätter. Ansicht in `dg_planner_views` speichern. Hilfe. Guard.
- Nicht: noch kein Fachmodul Gebäude, Lager, Maschine, PV, Produkt, Büro.
- Abnahme: Schritte Abschnitt 17 erfüllt. Selftest grün. Demonstratorweg 1 bis 11. Ansicht wieder da. Blattmaß gespeichert.
- Selftest: `php bin/planer-vp16-selftest.php`

### VP17 — Objektvertrag

- Start: VP16 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `src/autoload.php`, `views/modules/planer.php`
- Ändern: `src/Planner/PlannerObjectRegistry.php` neu, `assets/js/planer-objects.js` neu, `src/autoload.php`, `src/Planner/PlannerStore.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `bin/planer-vp17-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: B1-06 gemeinsame Typnamen in PHP und JS. F1-01 Objektvertrag. F1-02 eindeutige Kennung. F1-03 Geometrie getrennt vom Stammsatz. F1-04 Lage und Drehung. F1-05 dynamische Eigenschaften. F1-06 Beziehungen. F1-09 Registrierung neuer Typen. Typen mindestens `building`, `floor`, `room`, `wall`, `door`, `window`, `site`, `machine`, `production_line`, `conveyor`, `solar_panel`, `inverter`, `rack`, `storage_location`, `product`, `assembly`, `office_furniture`, `vehicle`, `ship`, `infra`, `cable`, `pipe` plus Formen aus VP11.
- Nicht: keine Fachmaske der Module. Die kommt ab VP32.
- Abnahme: Schritte B1-06, F1-01, F1-02, F1-03, F1-04, F1-05, F1-06, F1-09 erfüllt. Selftest grün. Unbekannter Typ abgelehnt. Registrierter Typ speicherbar. Kennung eindeutig. Neuer Typ ohne Umbau von `assets/js/planer-editor.js`.
- Selftest: `php bin/planer-vp17-selftest.php`

### VP18 — Prüfung und Versionsschema

- Start: VP17 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerObjectRegistry.php`, `src/Planner/PlannerStore.php`, `src/autoload.php`
- Ändern: `src/Planner/PlannerObjectRegistry.php`, `src/Planner/PlannerStore.php`, `src/Planner/PlannerValidate.php` neu, `src/autoload.php`, `bin/planer-vp18-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: F1-07 Zustände gesperrt, sichtbar, aktiv. F1-08 ungültiges Objekt ablehnen. F1-10 `schema_version` am Plan und Objekt. Alte Version lesbar machen oder klar ablehnen. Revision schreiben. Nie still verlieren.
- Nicht: kein stilles Umschreiben alter Daten ohne `dg_planner_revisions`.
- Abnahme: Schritte F1-07, F1-08, F1-10 erfüllt. Selftest grün. Ungültiges Objekt = Fehler. Schemawechsel schreibt Revision.
- Selftest: `php bin/planer-vp18-selftest.php`

### VP19 — Geometriekern

- Start: VP18 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/autoload.php`
- Ändern: `src/Planner/PlannerGeometry.php` neu, `assets/js/planer-geometry.js` neu, `src/autoload.php`, `bin/planer-vp19-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: H1-01 Einheiten mm, cm, m. H1-02 Punkt und Linie. H1-11 Toleranz 1 mm für Fang, 0 für Speichern. Achsen laut Abschnitt Achsen und Einheiten. Kern ohne Konva und ohne Three.js.
- Nicht: keine Zeichenfläche umbauen.
- Abnahme: Schritte H1-01, H1-02, H1-11 erfüllt. Selftest grün. Umrechnung hin und zurück ganzzahlig in mm. `src/Planner/PlannerGeometry.php` läuft ohne Browserbibliothek.
- Selftest: `php bin/planer-vp19-selftest.php`

### VP20 — Rechnung Fläche bis Kollision

- Start: VP19 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerGeometry.php`, `assets/js/planer-geometry.js`
- Ändern: `src/Planner/PlannerGeometry.php`, `assets/js/planer-geometry.js`, `bin/planer-vp20-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: H1-03 Rechteck und Polygonfläche. H1-04 Hüllrechteck und Hüllquader. H1-05 Abstand. H1-06 Schnittpunkt. H1-07 2D-Überlappung. H1-08 3D-Hülle. H1-09 Fläche und Volumen. H1-10 Aufruf ohne Darstellung.
- Nicht: keine Darstellung als einzige Quelle der Zahl.
- Abnahme: Schritte H1-03, H1-04, H1-05, H1-06, H1-07, H1-08, H1-09, H1-10 erfüllt. Selftest grün. Feste Beispielzahlen. PHP und JS gleiche Werte.
- Selftest: `php bin/planer-vp20-selftest.php`

### VP21 — Weg und Platz

- Start: VP20 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerGeometry.php`, `assets/js/planer-geometry.js`, `src/Planner/PlannerStore.php`
- Ändern: `src/Planner/PlannerGeometry.php`, `assets/js/planer-geometry.js`, `src/Planner/PlannerStore.php`, `bin/planer-vp21-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Abschnitt 7.3 Punkt 7 Verbindung über Relation `connect`. Punkt 8 Pfad als Punktfolge. Punkt 9 Materialfluss als Relation `flow`. Punkt 10 Platzvorschlag: freie Fläche, die das Maß fasst.
- Nicht: keine Lagerbuchung. Kein Schreiben in `dg_stock_places`.
- Abnahme: Schritte Abschnitt 7.3 erfüllt. Selftest grün. Verbindung, Pfadlänge, Flussrichtung, ein passender Platz.
- Selftest: `php bin/planer-vp21-selftest.php`

### VP22 — Einfache Vereinigung

- Start: VP21 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerGeometry.php`, `assets/js/planer-geometry.js`
- Ändern: `src/Planner/PlannerGeometry.php`, `assets/js/planer-geometry.js`, `bin/planer-vp22-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Zwei Rechtecke vereinigen, schneiden, Hüllabstand. Netz-Hüllen schneiden: ja oder nein und Überdeckungsmaß. Entscheidung E15: kein OpenCascade.js.
- Nicht: kein CAD-Kernel. Kein stilles Verschmelzen von Netzen.
- Abnahme: Schritte E15 und die Rechteckfälle aus Tun erfüllt. Selftest grün. Zwei Rechtecke vereinigen, schneiden, Hüllabstand. Netz-Hüllen liefern ja oder nein und Überdeckungsmaß. E15 bleibt gültig: kein OpenCascade.js.
- Selftest: `php bin/planer-vp22-selftest.php`

### VP23 — Bibliothek

- Start: VP22 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `src/Planner/PlannerAssetStorage.php`, `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `src/Planner/PlannerStore.php`, `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-template-name.json` neu, `locales/en/help/planer-template-name.json` neu, `locales/de/help/planer-template-category.json` neu, `locales/en/help/planer-template-category.json` neu, `locales/de/help/planer-template-search.json` neu, `locales/en/help/planer-template-search.json` neu, `bin/planer-vp23-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: G1-01 Vorlagen verwalten. G1-02 Kategorie. G1-03 Suche. G1-04 Vorschau. G1-05 einfügen mit neuer Objektkennung. G1-06 eigene Vorlage speichern. G1-07 Systemvorlage nur Admin. G1-08 2D- und 3D-Asset an der Vorlage. G1-09 Vorlagen JSON importieren und exportieren. Hilfe. Guard.
- Nicht: kein CDN-Katalog.
- Abnahme: Schritte G1-01, G1-02, G1-03, G1-04, G1-05, G1-06, G1-07, G1-08, G1-09 erfüllt. Selftest grün. Eigene Vorlage wieder einfügen. Neue Objektkennung. `partial` legt keine Systemvorlage an.
- Selftest: `php bin/planer-vp23-selftest.php`

### VP24 — 3D-Szene

- Start: VP23 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `views/modules/planer.php`, `views/layout/app.php`, `locales/de/planner.json`, `locales/en/planner.json`, `assets/js/planer-editor.js`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `assets/js/vendor/konva.min.js`, `assets/js/vendor/konva.LICENSE.txt`, `assets/js/vendor/JsBarcode.all.min.js`, `assets/js/vendor/dg-einvoice-xml.mjs`, `assets/js/vendor/dg-voucher-ocr-apply.mjs`, `assets/js/vendor/html5-qrcode.min.js`, `assets/js/vendor/qr-code-styling.js`, `assets/js/vendor/qrcode.js`, `assets/js/vendor/receipt-parse-core.mjs`, `assets/js/vendor/tiptap-writer.mjs`.
- Ändern: `assets/js/vendor/three.module.js` neu, `assets/js/vendor/three.LICENSE.txt` neu, `assets/js/planer-3d.js` neu, `views/modules/planer.php`, `views/layout/app.php`, `assets/js/planer-editor.js`, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp24-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: B1-05 Three.js lokal laden. N1-01 Scene. N1-02 Kamera und Perspektive. N1-03 Licht. Umschalten 2D und 3D. Konva und Three.js rufen einander nicht auf. Guard.
- Nicht: kein CDN. Die Dateien `assets/js/vendor/JsBarcode.all.min.js`, `assets/js/vendor/dg-einvoice-xml.mjs`, `assets/js/vendor/dg-voucher-ocr-apply.mjs`, `assets/js/vendor/html5-qrcode.min.js`, `assets/js/vendor/qr-code-styling.js`, `assets/js/vendor/qrcode.js`, `assets/js/vendor/receipt-parse-core.mjs`, `assets/js/vendor/tiptap-writer.mjs` nicht ändern. Noch kein Modellimport.
- Abnahme: Schritte B1-05, N1-01, N1-02, N1-03 erfüllt. Selftest grün. `assets/js/vendor/three.module.js` lokal. `assets/js/vendor/three.LICENSE.txt` enthält MIT. `assets/js/planer-3d.js` nur auf der Planer-Seite.
- Selftest: `php bin/planer-vp24-selftest.php`

### VP25 — 3D-Körper

- Start: VP24 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `assets/js/planer-3d.js`, `src/Planner/PlannerStore.php`, `src/Planner/PlannerGeometry.php`, `assets/js/planer-geometry.js`, `src/Planner/PlannerObjectRegistry.php`
- Ändern: `assets/js/planer-3d.js`, `src/Planner/PlannerStore.php`, `src/Planner/PlannerGeometry.php`, `assets/js/planer-geometry.js`, `bin/planer-vp25-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: N1-04 3D-Objekt aus dem gemeinsamen Modell. N1-05 Quader, Kugel, Zylinder. Dazu Netz und Extrusion aus 2D-Umriss. H1-08 3D-Grundgeometrie. Maße aus dem Objekt.
- Nicht: keine zweite Objektkennung. Keine zweite Lage-Tabelle.
- Abnahme: Schritte N1-04, N1-05, H1-08 erfüllt. Selftest grün. Körpermaß gleich gespeichertes Millimetermaß.
- Selftest: `php bin/planer-vp25-selftest.php`

### VP26 — 3D ändern

- Start: VP25 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `assets/js/planer-3d.js`, `src/Planner/PlannerStore.php`, `views/modules/planer.php`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `assets/js/planer-3d.js`, `src/Planner/PlannerStore.php`, `views/modules/planer.php`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-z-mm.json` neu, `locales/en/help/planer-z-mm.json` neu, `locales/de/help/planer-rotation-x-deg.json` neu, `locales/en/help/planer-rotation-x-deg.json` neu, `locales/de/help/planer-rotation-y-deg.json` neu, `locales/en/help/planer-rotation-y-deg.json` neu, `bin/planer-vp26-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: N1-07 Objekt in 3D wählen. N1-08 in 3D verschieben und drehen. Werte in dieselben Felder `x_mm`, `y_mm`, `z_mm`, `rotation_x_deg`, `rotation_y_deg`, `rotation_z_deg`. Hilfe. Guard.
- Nicht: keine zweite Lage.
- Abnahme: Schritte N1-07, N1-08 erfüllt. Selftest grün. Änderung in 3D nach Laden in denselben Feldern.
- Selftest: `php bin/planer-vp26-selftest.php`

### VP27 — Material

- Start: VP26 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `assets/js/planer-3d.js`, `src/Planner/PlannerStore.php`, `src/Planner/PlannerAssetStorage.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `assets/js/planer-3d.js`, `src/Planner/PlannerStore.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-material.json` neu, `locales/en/help/planer-material.json` neu, `locales/de/help/planer-texture-asset.json` neu, `locales/en/help/planer-texture-asset.json` neu, `bin/planer-vp27-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: N1-09 Materialfarbe und Textur. Textur nur aus `dg_planner_assets` dieser Instanz. Hilfe. Guard.
- Nicht: keine fremde Bild-URL. Kein CDN.
- Abnahme: Schritte N1-09 erfüllt. Selftest grün. Material speichern und laden. Fremde Asset-`id` abgelehnt.
- Selftest: `php bin/planer-vp27-selftest.php`

### VP28 — glTF

- Start: VP27 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `assets/js/vendor/three.module.js`, `assets/js/vendor/three.LICENSE.txt`, `assets/js/planer-3d.js`, `src/Planner/PlannerAssetStorage.php`, `src/Planner/PlannerStore.php`, `src/autoload.php`, `index.php`, `views/modules/planer.php`
- Ändern: `assets/js/vendor/three/GLTFLoader.js` neu, `assets/js/planer-3d.js`, `src/Planner/PlannerExport.php` neu, `src/Planner/PlannerImport.php` neu, `src/autoload.php`, `index.php`, `views/modules/planer.php`, `bin/planer-vp28-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: N1-06 GLB und glTF laden. N1-11 Modell als Asset wiederverwenden. P1-09 GLB und glTF exportieren. Maß bleibt Millimeter im Planobjekt.
- Nicht: kein CDN-Loader.
- Abnahme: Schritte N1-06, N1-11, P1-09 erfüllt. Selftest grün. Beispieldatei laden. Export erneut laden. Objektkennung bleibt in `dg_planner_objects`.
- Selftest: `php bin/planer-vp28-selftest.php`

### VP29 — OBJ

- Start: VP28 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerImport.php`, `src/Planner/PlannerExport.php`, `assets/js/planer-3d.js`, `src/Planner/PlannerAssetStorage.php`, `index.php`
- Ändern: `src/Planner/PlannerImport.php`, `src/Planner/PlannerExport.php`, `assets/js/planer-3d.js`, `index.php`, `docs/testdata/planer/sample.obj` neu, `bin/planer-vp29-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Abschnitt 8 Format OBJ lesen und schreiben. Eigenes PHP. Dreiecksnetz als Asset. Planobjekt bleibt.
- Nicht: kein fremder Parser mit Cloud.
- Abnahme: Schritte Abschnitt 8 erfüllt. Selftest grün. Kleines OBJ rund über `docs/testdata/planer/sample.obj`.
- Selftest: `php bin/planer-vp29-selftest.php`

### VP30 — Gleichstand 2D und 3D

- Start: VP29 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `assets/js/planer-2d.js`, `assets/js/planer-3d.js`, `assets/js/planer-editor.js`, `src/Planner/PlannerStore.php`, `views/modules/planer.php`
- Ändern: `assets/js/planer-2d.js`, `assets/js/planer-3d.js`, `assets/js/planer-editor.js`, `src/Planner/PlannerStore.php`, `bin/planer-vp30-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: O1-01 gleiche Objektkennung. O1-02 Lage gleich. O1-03 Maß gleich. O1-04 2D-Objekt in 3D. O1-05 3D nach 2D projizieren. O1-06 Änderung in 2D nach 3D. O1-07 Änderung in 3D in den gemeinsamen Stand. O1-08 Ansicht speichern. O1-09 Konflikt wie VP7.
- Nicht: keine zweite Tabelle für 3D-Lage.
- Abnahme: Schritte O1-01, O1-02, O1-03, O1-04, O1-05, O1-06, O1-07, O1-08, O1-09 erfüllt. Selftest grün. Nach Wechsel der Ansicht dieselben Felder. Kein zweiter Datensatz.
- Selftest: `php bin/planer-vp30-selftest.php`

### VP31 — 3D speichern und Last

- Start: VP30 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `assets/js/planer-3d.js`, `src/Planner/PlannerAssetStorage.php`, `src/Planner/PlannerGeometry.php`, `assets/js/planer-geometry.js`
- Ändern: `src/Planner/PlannerStore.php`, `assets/js/planer-3d.js`, `assets/js/planer-geometry-worker.js` neu nur wenn der Selftest die Zahl sonst nicht hält, `bin/planer-vp31-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: N1-10 3D-Stand speichern und laden. N1-11 Asset wiederverwenden. N1-12 Modell erst laden wenn sichtbar, Textur bei Bedarf, Hülle zwischenspeichern. R1-07 kleines Projekt öffnen unter 2 Sekunden, speichern unter 1 Sekunde, sonst Messwert dokumentieren. R1-08 500 Objekte ohne Abbruch.
- Nicht: kein Worker-Zwang wenn der Selftest ohne Worker die Zahl hält.
- Abnahme: Schritte N1-10, N1-11, N1-12, R1-07, R1-08 erfüllt. Selftest grün. Speichern und Laden. 500 Objekte ohne Abbruch. Messwert im Selftest-Log.
- Selftest: `php bin/planer-vp31-selftest.php`

### VP32 — Gebäude roh

- Start: VP31 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerObjectRegistry.php`, `src/Planner/PlannerStore.php`, `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `assets/js/planer-3d.js`, `assets/js/planer-objects.js`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `assets/js/planer-3d.js`, `assets/js/planer-objects.js`, `src/Planner/PlannerStore.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-building-name.json` neu, `locales/en/help/planer-building-name.json` neu, `locales/de/help/planer-floor-name.json` neu, `locales/en/help/planer-floor-name.json` neu, `locales/de/help/planer-wall-thickness-mm.json` neu, `locales/en/help/planer-wall-thickness-mm.json` neu, `locales/de/help/planer-room-name.json` neu, `locales/en/help/planer-room-name.json` neu, `bin/planer-vp32-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: I1-01 Gebäudeobjekt. I1-02 mehrere Etagen. I1-03 Wand mit Stärke und Länge. I1-04 Raum. I1-09 Hierarchie über Relation `contains`. Hilfe. Guard.
- Nicht: keine AfA. Kein Grundstückskauf.
- Abnahme: Schritte I1-01, I1-02, I1-03, I1-04, I1-09 erfüllt. Selftest grün. Zwei Etagen, Raum, Wand speichern und laden.
- Selftest: `php bin/planer-vp32-selftest.php`

### VP33 — Öffnung und Grundstück

- Start: VP32 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `src/Planner/PlannerGeometry.php`, `assets/js/planer-geometry.js`, `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `src/Planner/PlannerStore.php`, `src/Planner/PlannerGeometry.php`, `assets/js/planer-geometry.js`, `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-door-width-mm.json` neu, `locales/en/help/planer-door-width-mm.json` neu, `locales/de/help/planer-window-width-mm.json` neu, `locales/en/help/planer-window-width-mm.json` neu, `locales/de/help/planer-site-name.json` neu, `locales/en/help/planer-site-name.json` neu, `bin/planer-vp33-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: I1-05 Tür setzen. I1-06 Fenster setzen. I1-07 Raumfläche rechnen. I1-08 Raumverbindung über Tür. I1-10 Gebäudeplan als SVG-Druckansicht. Grundstück als Fläche. PDF des Gebäudeplans ist VP51. Hilfe. Guard.
- Nicht: keine Wohnflächenverordnung als Rechtsgutachten. Die Zahl ist die Planfläche.
- Abnahme: Schritte I1-05, I1-06, I1-07, I1-08, I1-10 erfüllt. Selftest grün. Tür verbindet zwei Räume. Fläche stimmt. Grundstück speicherbar. SVG der Fläche.
- Selftest: `php bin/planer-vp33-selftest.php`

### VP34 — Maschine

- Start: VP33 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerObjectRegistry.php`, `src/Planner/PlannerStore.php`, `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `assets/js/planer-3d.js`, `assets/js/planer-objects.js`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `assets/js/planer-3d.js`, `assets/js/planer-objects.js`, `src/Planner/PlannerStore.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-machine-name.json` neu, `locales/en/help/planer-machine-name.json` neu, `locales/de/help/planer-port-name.json` neu, `locales/en/help/planer-port-name.json` neu, `bin/planer-vp34-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: J1-01 Maschinenobjekt. J1-02 Länge, Breite, Höhe. J1-03 Anschluss als Punkt. J1-04 Maschinenvorlage in der Bibliothek. Hilfe. Guard.
- Nicht: `dg_work_centers` nicht ändern. Verknüpfung ist VP45.
- Abnahme: Schritte J1-01, J1-02, J1-03, J1-04 erfüllt. Selftest grün. Maschine mit Anschluss speichern. Bibliothek fügt sie ein.
- Selftest: `php bin/planer-vp34-selftest.php`

### VP35 — Linie und Fluss

- Start: VP34 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `src/Planner/PlannerGeometry.php`, `assets/js/planer-geometry.js`, `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `src/Planner/PlannerStore.php`, `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-line-name.json` neu, `locales/en/help/planer-line-name.json` neu, `locales/de/help/planer-safety-mm.json` neu, `locales/en/help/planer-safety-mm.json` neu, `bin/planer-vp35-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: J1-05 Förderband. J1-06 Produktionslinie verbindet Maschinen. J1-07 Materialfluss Richtung. J1-08 Schutzbereich. J1-09 Abstand. J1-12 Layout speichern und laden. Hilfe. Guard.
- Nicht: kein MES. `dg_production_lines` bleibt.
- Abnahme: Schritte J1-05, J1-06, J1-07, J1-08, J1-09, J1-12 erfüllt. Selftest grün. Zwei Maschinen, Band, Fluss, Schutz, Abstand. Layout nach Laden gleich.
- Selftest: `php bin/planer-vp35-selftest.php`

### VP36 — Lager zeichnen

- Start: VP35 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `src/Planner/PlannerStore.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-zone-name.json` neu, `locales/en/help/planer-zone-name.json` neu, `locales/de/help/planer-rack-name.json` neu, `locales/en/help/planer-rack-name.json` neu, `locales/de/help/planer-place-code.json` neu, `locales/en/help/planer-place-code.json` neu, `locales/de/help/planer-path-name.json` neu, `locales/en/help/planer-path-name.json` neu, `bin/planer-vp36-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: K1-01 Lagerzone. K1-02 Regalgeometrie. K1-03 Regalebene. K1-04 Lagerplatz mit Code. K1-05 Verkehrsweg. Hilfe. Guard.
- Nicht: `dg_stock_locations`, `dg_stock_halls`, `dg_stock_shelves`, `dg_stock_places` nicht ändern. Verknüpfung VP46.
- Abnahme: Schritte K1-01, K1-02, K1-03, K1-04, K1-05 erfüllt. Selftest grün. Zone, Regal, zwei Ebenen, Platz, Weg speichern.
- Selftest: `php bin/planer-vp36-selftest.php`

### VP37 — Lagerzahl

- Start: VP36 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `src/Planner/PlannerGeometry.php`, `assets/js/planer-geometry.js`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `src/Planner/PlannerGeometry.php`, `assets/js/planer-geometry.js`, `src/Planner/PlannerStore.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-place-capacity.json` neu, `locales/en/help/planer-place-capacity.json` neu, `bin/planer-vp37-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: K1-06 Kapazität aus Platzmaß. K1-08 Planmaß gegen Platzmaß. K1-09 Platzvorschlag. Stammlesen der Artikelmaße ist VP44. Hilfe. Guard.
- Nicht: kein Bestand buchen. Kein Überschreiben von Artikelmaßen.
- Abnahme: Schritte K1-06, K1-08, K1-09 erfüllt. Selftest grün. Kapazität. Passt oder passt nicht. Vorschlag liefert einen Platz.
- Selftest: `php bin/planer-vp37-selftest.php`

### VP38 — Photovoltaik

- Start: VP37 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `src/Planner/PlannerGeometry.php`, `assets/js/planer-geometry.js`, `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `src/Planner/PlannerStore.php`, `src/Planner/PlannerGeometry.php`, `assets/js/planer-geometry.js`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-roof-name.json` neu, `locales/en/help/planer-roof-name.json` neu, `locales/de/help/planer-module-wp.json` neu, `locales/en/help/planer-module-wp.json` neu, `locales/de/help/planer-inverter-name.json` neu, `locales/en/help/planer-inverter-name.json` neu, `bin/planer-vp38-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: L1-01 Dachfläche. L1-02 Modulvorlage. L1-03 Module setzen. L1-04 Belegung zählen. L1-05 Abstand zu Hindernis. L1-06 Wechselrichter. L1-07 Leitung als `cable`. L1-08 Summe Watt. L1-10 Übersicht der Teile. L1-09 Verknüpfung folgt in VP43 bis VP45. Hilfe. Guard.
- Nicht: keine Ertragsprognose. Keine elektrische Auslegung. Keine Netzbetreiber-Meldung.
- Abnahme: Schritte L1-01, L1-02, L1-03, L1-04, L1-05, L1-06, L1-07, L1-08, L1-10, L1-09 erfüllt. Selftest grün. Anzahl Module. Summe Watt. Abstand verletzt: sichtbare Warnung. Speichern mit Warnung erlaubt.
- Selftest: `php bin/planer-vp38-selftest.php`

### VP39 — Produkt

- Start: VP38 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerObjectRegistry.php`, `src/Planner/PlannerStore.php`, `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `assets/js/planer-3d.js`, `assets/js/planer-objects.js`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `assets/js/planer-3d.js`, `assets/js/planer-objects.js`, `src/Planner/PlannerStore.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-product-name.json` neu, `locales/en/help/planer-product-name.json` neu, `locales/de/help/planer-variant-name.json` neu, `locales/en/help/planer-variant-name.json` neu, `bin/planer-vp39-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: M1-01 Produktobjekt. M1-02 Komponente. M1-03 Baugruppe über Relation `contains`. M1-05 Produktmaß. M1-07 Variante als Eigenschaft. M1-06 Artikel folgt in VP44. Hilfe. Guard.
- Nicht: Artikelstamm nicht schreiben.
- Abnahme: Schritte M1-01, M1-02, M1-03, M1-05, M1-07, M1-06 erfüllt. Selftest grün. Baugruppe mit zwei Teilen. Variante unterscheidbar.
- Selftest: `php bin/planer-vp39-selftest.php`

### VP40 — Explosion

- Start: VP39 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `assets/js/planer-3d.js`, `src/Planner/PlannerStore.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `index.php`
- Ändern: `assets/js/planer-3d.js`, `src/Planner/PlannerStore.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `index.php`, `locales/de/help/planer-explode.json` neu, `locales/en/help/planer-explode.json` neu, `bin/planer-vp40-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: M1-04 Explosion nur in der Ansicht. Gespeicherte Lage bleibt. M1-08 Produktansicht in `dg_planner_views`. M1-09 Stückliste als CSV der Planobjekte. Hilfe. Guard.
- Nicht: Explosion ändert keine Stückliste in `dg_calendar_articles`.
- Abnahme: Schritte M1-04, M1-08, M1-09 erfüllt. Selftest grün. Explosion sichtbar. Nach Ausschalten alte Lage. Ansicht wieder da. CSV enthält die Planobjekte.
- Selftest: `php bin/planer-vp40-selftest.php`

### VP41 — Büro

- Start: VP40 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `assets/js/planer-3d.js`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `assets/js/planer-3d.js`, `src/Planner/PlannerStore.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-desk-name.json` neu, `locales/en/help/planer-desk-name.json` neu, `bin/planer-vp41-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Abschnitt 6.2 Modul Büro: Bürofläche, Arbeitsplatz, Möbel, Ausstattung als `office_furniture`. Bibliothek. Hilfe. Guard.
- Nicht: keine Personalakte auf dem Plan.
- Abnahme: Schritte Abschnitt 6.2 erfüllt. Selftest grün. Tisch und Stuhl speichern, aus der Bibliothek einfügen, laden.
- Selftest: `php bin/planer-vp41-selftest.php`

### VP42 — Weitere Typen

- Start: VP41 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerObjectRegistry.php`, `src/Planner/PlannerStore.php`, `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `assets/js/planer-3d.js`, `assets/js/planer-objects.js`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `views/modules/planer.php`, `assets/js/planer-editor.js`, `assets/js/planer-2d.js`, `assets/js/planer-3d.js`, `assets/js/planer-objects.js`, `src/Planner/PlannerStore.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-vehicle-name.json` neu, `locales/en/help/planer-vehicle-name.json` neu, `locales/de/help/planer-cable-name.json` neu, `locales/en/help/planer-cable-name.json` neu, `bin/planer-vp42-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Abschnitt 5.3 und Abschnitt 1: Fahrzeug, Schiff, Infrastruktur, Kabel, Rohr zeichnen und speichern. Maße. Bibliothek. Hilfe. Guard.
- Nicht: keine Fuhrpark-Buchung. Keine Leitungsberechnung über den Plan hinaus.
- Abnahme: Schritte Abschnitt 5.3, Abschnitt 1 erfüllt. Selftest grün. Je Typ ein Objekt speichern und laden.
- Selftest: `php bin/planer-vp42-selftest.php`

### VP43 — Connector-Kern

- Start: VP42 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `src/Department/DepartmentAccess.php`, `src/autoload.php`, `views/modules/planer.php`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `src/Database/Database.php`
- Ändern: `src/Planner/PlannerConnector.php` neu, `src/autoload.php`, `src/Planner/PlannerStore.php`, `views/modules/planer.php`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/help/planer-connector-ref.json` neu, `locales/en/help/planer-connector-ref.json` neu, `bin/planer-vp43-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Q1-01 einheitliche Schnittstelle `module`, `entity`, `record_id`. Verknüpfung setzen und lösen. Datensatz muss in dieser Instanz-DB existieren. Grafik kennt kein Konto. F1-03 bleibt: Geometrie unabhängig. Hilfe. Guard.
- Nicht: kein Schreiben in Stamm-Tabellen.
- Abnahme: Schritte Q1-01, F1-03 erfüllt. Selftest grün. Gültige Kennung hält. Ungültige fällt. Stammzeile unverändert.
- Selftest: `php bin/planer-vp43-selftest.php`

### VP44 — Artikel

- Start: VP43 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerConnector.php`, `src/Calendar/CalendarArticleRepository.php`, `src/Catalog/ArticlePropertyRepository.php`, `src/Catalog/ArticleVariantHooks.php`, `src/Inventory/StockArticlePropertyHints.php`, `database/migrations/163_article_property_base_seeds.sql`, `database/migrations/167_article_variants_units.sql`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`.
- Ändern: `src/Planner/PlannerConnector.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp44-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Q1-02 Artikel referenzieren. M1-06 Artikelstamm verbinden. K1-08 Artikelmaß `laenge_mm`, `breite_mm`, `hoehe_mm` lesen und mit Planmaß vergleichen. Abweichung anzeigen. Variante lesen. Guard.
- Nicht: Artikelmaß nicht überschreiben.
- Abnahme: Schritte Q1-02, M1-06, K1-08 erfüllt. Selftest grün. Verknüpfung. Vergleich. Zeile in `dg_calendar_articles` unverändert.
- Selftest: `php bin/planer-vp44-selftest.php`

### VP45 — Anlage und Arbeitsplatz

- Start: VP44 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerConnector.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `src/Accounting/Acquisition/FixedAssetRepository.php`, `src/Recipe/WorkCenterRepository.php`, `src/Hr/TeamAssetLocationService.php`, `src/Hr/TeamRepository.php`, `database/migrations/175_fixed_assets.sql`, `database/migrations/085_work_centers.sql`, `database/migrations/108_hr_teams.sql`, `database/migrations/196_team_asset_location.sql`.
- Ändern: `src/Planner/PlannerConnector.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp45-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Q1-03 Anlage verknüpfen. J1-10 Maschine mit `dg_fixed_assets` oder `dg_work_centers` oder `dg_team_assets`. J1-11 Kosten nur lesen aus Anlagen- oder Arbeitsplatzfeldern. `space_m2` und Planfläche vergleichen. `kw` lesen. L1-09 PV-Objekt darf denselben Weg nutzen. Guard.
- Nicht: keine AfA. `space_m2` bleibt.
- Abnahme: Schritte Q1-03, J1-10, J1-11, L1-09 erfüllt. Selftest grün. Verknüpfung. Vergleich. `dg_fixed_assets` und `dg_work_centers` unverändert.
- Selftest: `php bin/planer-vp45-selftest.php`

### VP46 — Lagerplatz

- Start: VP45 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerConnector.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `src/Inventory/StockStructureRepository.php`, `src/Inventory/StockPlaceService.php`, `database/migrations/067_stock_structure.sql`.
- Ändern: `src/Planner/PlannerConnector.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp46-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Q1-04 Lagerplatz verbinden. K1-07 Planplatz auf `dg_stock_places`. Belegung aus `dg_stock_place_occupancy` nur lesen. Artikelmaß gegen Platzmaß. Guard.
- Nicht: keine Einlagerung. Keine Inventur. Kein Schreiben in `dg_stock_place_occupancy`.
- Abnahme: Schritte Q1-04, K1-07 erfüllt. Selftest grün. Verknüpfung. Belegung gelesen. Bestand unverändert.
- Selftest: `php bin/planer-vp46-selftest.php`

### VP47 — Buchhaltung lesen

- Start: VP46 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerConnector.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `src/Department/DepartmentAccess.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `src/Accounting/ChartAccountRepository.php`, `src/Accounting/VoucherRepository.php`.
- Ändern: `src/Planner/PlannerConnector.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp47-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Q1-05 Konto `dg_chart_accounts` oder Beleg `dg_vouchers` nur als Referenz. Nummer und Name anzeigen. Kosten der Anlage nur lesen. Ohne Buchhaltungsrecht keine Beträge. Guard.
- Nicht: keine Buchung. Kein Belegstatus. Keine Umsatzsteuer-Rechnung.
- Abnahme: Schritte Q1-05 erfüllt. Selftest grün. Referenz. `dg_chart_accounts` und `dg_vouchers` unverändert.
- Selftest: `php bin/planer-vp47-selftest.php`

### VP48 — Kontakt und Auftrag

- Start: VP47 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerConnector.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `src/Contact/ContactRepository.php`, `src/Order/OrderJobRepository.php`.
- Ändern: `src/Planner/PlannerConnector.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp48-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Q1-06 Kontakt `dg_contacts` oder Auftrag `dg_order_jobs` zuordnen. Name lesen. Guard.
- Nicht: kein Kundenlogin. Keine öffentliche Planseite.
- Abnahme: Schritte Q1-06 erfüllt. Selftest grün. Verknüpfung. `dg_contacts` und `dg_order_jobs` unverändert.
- Selftest: `php bin/planer-vp48-selftest.php`

### VP49 — Einkauf Verkauf Produktion

- Start: VP48 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerConnector.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `src/Inventory/ArticlePurchaseSourceRepository.php`, `src/Recipe/ProductionLineStore.php`, `src/Accounting/VoucherRepository.php`, `database/migrations/159_production_lines.sql`.
- Ändern: `src/Planner/PlannerConnector.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp49-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Abschnitt 9.3: `dg_article_purchase_sources` lesen. Verkaufsbeleg nur Nummer. `dg_production_lines` und `dg_production_line_stations` lesen. Anzeige am verknüpften Objekt. Layout bleibt im Plan. Guard.
- Nicht: keine Bestellung. Kein Produktionsauftrag. Kein MES.
- Abnahme: Schritte Abschnitt 9.3 erfüllt. Selftest grün. Lesen gelingt. Stamm unverändert.
- Selftest: `php bin/planer-vp49-selftest.php`

### VP50 — JSON

- Start: VP49 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `src/Planner/PlannerImport.php`, `src/Planner/PlannerExport.php`, `index.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `src/Planner/PlannerImport.php`, `src/Planner/PlannerExport.php`, `index.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp50-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: P1-01 natives JSON mit `schema_version`. P1-02 JSON-Import legt neuen Plan an. P1-03 JSON-Export gibt denselben Stand. Guard.
- Nicht: kein Überschreiben eines fremden Plans ohne Recht `full`.
- Abnahme: Schritte P1-01, P1-02, P1-03 erfüllt. Selftest grün. Rundweg. Ungültiges Schema abgelehnt.
- Selftest: `php bin/planer-vp50-selftest.php`

### VP51 — SVG PNG PDF

- Start: VP50 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerExport.php`, `src/Accounting/VoucherDocumentPdfService.php`, `composer.json`, `views/modules/planer.php`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `src/Planner/PlannerExport.php`, `index.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `bin/planer-vp51-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: P1-04 SVG. P1-05 PNG. P1-06 PDF über Dompdf. I1-10 Gebäudeplan als PDF. K1-10 Lagerlayout als PDF. Nur mit Planer-Recht. Guard.
- Nicht: keine neue PDF-Bibliothek.
- Abnahme: Schritte P1-04, P1-05, P1-06, I1-10, K1-10 erfüllt. Selftest grün. Drei Dateien. Ohne Recht kein Export.
- Selftest: `php bin/planer-vp51-selftest.php`

### VP52 — DXF

- Start: VP51 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerImport.php`, `src/Planner/PlannerExport.php`, `src/Planner/PlannerStore.php`, `index.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `src/Planner/PlannerImport.php`, `src/Planner/PlannerExport.php`, `index.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `docs/testdata/planer/sample.dxf` neu, `bin/planer-vp52-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: P1-07 DXF-Import LINE, CIRCLE, ARC, LWPOLYLINE, TEXT. P1-08 DXF-Export derselben Elemente. Echte CAD-Elemente, kein Bild. Unbekanntes Element: Meldung, Rest laden. Guard.
- Nicht: kein vollständiges CAD aller DXF-Typen.
- Abnahme: Schritte P1-07, P1-08 erfüllt. Selftest grün. Rundweg der genannten Elemente. Kaputte Datei abgelehnt.
- Selftest: `php bin/planer-vp52-selftest.php`

### VP53 — IFC

- Start: VP52 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerImport.php`, `src/Planner/PlannerExport.php`, `assets/js/planer-3d.js`, `index.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `assets/js/vendor/web-ifc/web-ifc-api.js` neu unverändert, `assets/js/vendor/web-ifc/web-ifc.wasm` neu unverändert, `assets/js/vendor/web-ifc/LICENSE.md` neu, `src/Planner/PlannerImport.php`, `src/Planner/PlannerExport.php`, `index.php`, `views/modules/planer.php`, `assets/js/planer-3d.js`, `locales/de/planner.json`, `locales/en/planner.json`, `docs/testdata/planer/sample.ifc` neu, `bin/planer-vp53-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: P1-10 IFC-Import Wand, Tür, Fenster, Raum soweit die Datei sie trägt. P1-11 IFC-Export derselben Typen. Unterstützte Typen in `views/modules/planer.php` nennen. Guard.
- Nicht: MPL-Dateien nicht ändern. Kein Cloud-BIM.
- Abnahme: Schritte P1-10, P1-11 erfüllt. Selftest grün. `docs/testdata/planer/sample.ifc` lädt. Export beginnt mit `ISO-10303-21`. `assets/js/vendor/web-ifc/LICENSE.md` liegt.
- Selftest: `php bin/planer-vp53-selftest.php`

### VP54 — STEP

- Start: VP53 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerImport.php`, `src/Planner/PlannerExport.php`, `index.php`, `views/modules/planer.php`
- Ändern: `src/Planner/PlannerImport.php`, `src/Planner/PlannerExport.php`, `docs/testdata/planer/sample.stp` neu, `bin/planer-vp54-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Abschnitt 8 Format STEP: Kopf lesen, einfache Fläche oder Netz soweit die eigene Lesung reicht. STEP mit Planquadern schreiben. Unlesbarer Teil: Meldung.
- Nicht: kein OpenCascade. Kein stilles Weglassen ohne Meldung.
- Abnahme: Schritte Abschnitt 8 erfüllt. Selftest grün. Quader-Rundweg. Unlesbare Datei mit Meldung. Planinhalt bleibt.
- Selftest: `php bin/planer-vp54-selftest.php`

### VP55 — Import hart

- Start: VP54 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerImport.php`, `src/Planner/PlannerAssetStorage.php`
- Ändern: `src/Planner/PlannerImport.php`, `src/Planner/PlannerAssetStorage.php`, `bin/planer-vp55-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: P1-12 Importfehler: Typ, Größe, Inhalt prüfen. Pfad ohne `..`. Abbruch ohne Teilplan. R1-06 Upload-Sicherheit im Selftest.
- Nicht: kein Ausführen von Inhalt.
- Abnahme: Schritte P1-12, R1-06 erfüllt. Selftest grün. Falscher Typ, zu groß, kaputt: kein Schreiben.
- Selftest: `php bin/planer-vp55-selftest.php`

### VP56 — Instanz und Standalone

- Start: VP55 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `src/Database/Database.php`, `src/Auth/AuthService.php`, `src/Settings/PlannerSettings.php`, `src/Department/DepartmentAccess.php`
- Ändern: `src/Planner/PlannerStore.php`, `bin/planer-vp56-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: C1-12 kein Zugriff auf fremde Instanz-DB. Q1-08 Standalone nutzt CRM-Login `src/Auth/AuthService.php`. Q1-09 Workspace ist die Instanz, keine zweite Mandantentabelle. Q1-10 kein Subscription-Service; der Widerspruch bleibt im Plan. Q1-11 Freigabe über Schalter und Abteilungsrecht, nicht über Tarif.
- Nicht: kein Abo. Kein Stripe. Keine zweite Benutzerverwaltung.
- Abnahme: Schritte C1-12, Q1-08, Q1-09, Q1-10, Q1-11 erfüllt. Selftest grün. SQL ohne fremden DB-Namen. Keine Tabelle Workspace. Login bleibt CRM.
- Selftest: `php bin/planer-vp56-selftest.php`

### VP57 — API und Takt

- Start: VP56 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `index.php`, `src/Csrf.php`, `src/App.php`, `src/autoload.php`, `src/Department/DepartmentAccess.php`
- Ändern: `src/Planner/PlannerApi.php` neu, `src/autoload.php`, `index.php`, `bin/planer-vp57-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Q1-12 JSON laden und speichern mit Session unter `/app?page=planer&planner_api=1`. CSRF bei POST. Ohne Recht Antwort 403. Takt höchstens 60 Schreibaufrufe je Benutzer und Minute. R1-02 API im Selftest.
- Nicht: kein öffentlicher Schlüssel. Kein CORS für fremde Herkunft.
- Abnahme: Schritte Q1-12, R1-02 erfüllt. Selftest grün. Ohne Session kein JSON. Takt greift.
- Selftest: `php bin/planer-vp57-selftest.php`

### VP58 — Webhook

- Start: VP57 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Settings/PlannerSettings.php`, `views/settings/tab-planer.php`, `index.php`, `locales/de/planner.json`, `locales/en/planner.json`, `locales/de/settings.json`, `locales/en/settings.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`
- Ändern: `src/Settings/PlannerSettings.php`, `views/settings/tab-planer.php`, `index.php`, `locales/de/settings.json`, `locales/en/settings.json`, `locales/de/help/einstellungen-planer-webhook-url.json` neu, `locales/en/help/einstellungen-planer-webhook-url.json` neu, `bin/planer-vp58-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Q1-13 optionale HTTPS-URL der Instanz. Ereignis Speichern sendet Plan-`id` und Zeit. Leere URL: kein Versand. Fehler der Gegenstelle ändert den Plan nicht. Hilfe am Feld. Guard.
- Nicht: kein fremder Webhook-Anbieter. Kein HTTP ohne TLS außer `127.0.0.1` im Selftest.
- Abnahme: Schritte Q1-13 erfüllt. Selftest grün. URL speichern. Versand nur bei gesetzter URL.
- Selftest: `php bin/planer-vp58-selftest.php`

### VP59 — Erweiterung und Audit

- Start: VP58 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `views/settings/tab-planer.php`, `src/autoload.php`, `database/migrations/042_security_log.sql`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `views/partials/help-field.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `index.php`, `src/Security/AuditLog.php`.
- Ändern: `src/Planner/PlannerPlugin.php` neu, `src/autoload.php`, `src/Planner/PlannerStore.php`, `views/settings/tab-planer.php`, `views/modules/planer.php`, `locales/de/planner.json`, `locales/en/planner.json`, `index.php`, `locales/de/help/einstellungen-planer-plugin.json` neu, `locales/en/help/einstellungen-planer-plugin.json` neu, `bin/planer-vp59-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Abschnitt 6.3 Manifest: Kennung, Version, Typen, Werkzeuge, Eigenschaften, Lizenz. JS nur aus `storage/planner/plugins/<kennung>/`. PHP im Ordner wird nicht ausgeführt. Q1-14 Speichern, Löschen, Export, Verknüpfen schreibt `dg_audit_log`. B1-08 Fehler und Aktion nachvollziehbar. Hilfe. Guard.
- Nicht: kein Marktplatz. Kein `eval`.
- Abnahme: Schritte Abschnitt 6.3, Q1-14, B1-08 erfüllt. Selftest grün. Gültiges Manifest lädt einen Typ. PHP-Datei wird ignoriert. Zeile in `dg_audit_log` da.
- Selftest: `php bin/planer-vp59-selftest.php`

### VP60 — Sicherheit

- Start: VP59 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Planner/PlannerStore.php`, `src/Planner/PlannerAssetStorage.php`, `src/Planner/PlannerConnector.php`, `index.php`, `views/modules/planer.php`, `src/Department/DepartmentAccess.php`
- Ändern: `src/Planner/PlannerStore.php`, `src/Planner/PlannerAssetStorage.php`, `src/Planner/PlannerConnector.php`, `index.php`, `views/modules/planer.php`, `bin/planer-vp60-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: Q1-15 Export und Asset nur mit Recht. R1-05 fremde `plan_id` ohne Recht bleibt zu. Objekt-`id` eines anderen Plans ablehnen. Text in `views/modules/planer.php` escapen. R1-06 Upload ohne ausführbare Endung. Verknüpfung nur existierender Satz dieser DB.
- Nicht: keine fremde Instanz-DB.
- Abnahme: Schritte Q1-15, R1-05, R1-06 erfüllt. Selftest grün. Die genannten Fälle.
- Selftest: `php bin/planer-vp60-selftest.php`

### VP61 — Lizenzinventar

- Start: VP60 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `assets/js/vendor/konva.min.js`, `assets/js/vendor/konva.LICENSE.txt`, `assets/js/vendor/three.module.js`, `assets/js/vendor/three.LICENSE.txt`, `assets/js/vendor/three/GLTFLoader.js`, `assets/js/vendor/web-ifc/web-ifc-api.js`, `assets/js/vendor/web-ifc/web-ifc.wasm`, `assets/js/vendor/web-ifc/LICENSE.md`, `composer.json`, `composer.lock`
- Ändern: `docs/PLANER-LIZENZEN.md` neu, `bin/planer-vp61-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: R1-10 Lizenzinventar: Konva MIT, Three.js MIT, web-ifc MPL-2.0, Dompdf laut Composer, eigener Kern. Version, Quelle, unverändert oder geändert. Hinweis: keine Rechtsberatung.
- Nicht: keine neue Bibliothek.
- Abnahme: Schritte R1-10 erfüllt. Selftest grün. `docs/PLANER-LIZENZEN.md` nennt jede Vendor-Datei des Planers. Lizenztexte liegen neben den Dateien.
- Selftest: `php bin/planer-vp61-selftest.php`

### VP62 — Hilfe vollständig

- Start: VP61 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `src/Help/HelpCatalog.php`, `views/partials/help-field.php`, `views/modules/planer.php`, `views/settings/tab-planer.php`, `docs/UI-KLASSENKATALOG.md`, `docs/UI-FORM-REGELN.md`, `locales/de/help/einstellungen-planer-enabled.json`, `locales/en/help/einstellungen-planer-enabled.json`, `locales/de/help/planer-name.json`, `locales/en/help/planer-name.json`, `locales/de/help/planer-asset-file.json`, `locales/en/help/planer-asset-file.json`, `locales/de/help/planer-version-label.json`, `locales/en/help/planer-version-label.json`, `locales/de/help/planer-grid-mm.json`, `locales/en/help/planer-grid-mm.json`, `locales/de/help/planer-unit.json`, `locales/en/help/planer-unit.json`, `locales/de/help/planer-layer-name.json`, `locales/en/help/planer-layer-name.json`, `locales/de/help/planer-layer-visible.json`, `locales/en/help/planer-layer-visible.json`, `locales/de/help/planer-layer-locked.json`, `locales/en/help/planer-layer-locked.json`, `locales/de/help/planer-object-locked.json`, `locales/en/help/planer-object-locked.json`, `locales/de/help/planer-kind.json`, `locales/en/help/planer-kind.json`, `locales/de/help/planer-x-mm.json`, `locales/en/help/planer-x-mm.json`, `locales/de/help/planer-y-mm.json`, `locales/en/help/planer-y-mm.json`, `locales/de/help/planer-width-mm.json`, `locales/en/help/planer-width-mm.json`, `locales/de/help/planer-depth-mm.json`, `locales/en/help/planer-depth-mm.json`, `locales/de/help/planer-height-mm.json`, `locales/en/help/planer-height-mm.json`, `locales/de/help/planer-rotation-z-deg.json`, `locales/en/help/planer-rotation-z-deg.json`, `locales/de/help/planer-snap.json`, `locales/en/help/planer-snap.json`, `locales/de/help/planer-sheet-width-mm.json`, `locales/en/help/planer-sheet-width-mm.json`, `locales/de/help/planer-sheet-height-mm.json`, `locales/en/help/planer-sheet-height-mm.json`, `locales/de/help/planer-view-name.json`, `locales/en/help/planer-view-name.json`, `locales/de/help/planer-template-name.json`, `locales/en/help/planer-template-name.json`, `locales/de/help/planer-template-category.json`, `locales/en/help/planer-template-category.json`, `locales/de/help/planer-template-search.json`, `locales/en/help/planer-template-search.json`, `locales/de/help/planer-z-mm.json`, `locales/en/help/planer-z-mm.json`, `locales/de/help/planer-rotation-x-deg.json`, `locales/en/help/planer-rotation-x-deg.json`, `locales/de/help/planer-rotation-y-deg.json`, `locales/en/help/planer-rotation-y-deg.json`, `locales/de/help/planer-material.json`, `locales/en/help/planer-material.json`, `locales/de/help/planer-texture-asset.json`, `locales/en/help/planer-texture-asset.json`, `locales/de/help/planer-building-name.json`, `locales/en/help/planer-building-name.json`, `locales/de/help/planer-floor-name.json`, `locales/en/help/planer-floor-name.json`, `locales/de/help/planer-wall-thickness-mm.json`, `locales/en/help/planer-wall-thickness-mm.json`, `locales/de/help/planer-room-name.json`, `locales/en/help/planer-room-name.json`, `locales/de/help/planer-door-width-mm.json`, `locales/en/help/planer-door-width-mm.json`, `locales/de/help/planer-window-width-mm.json`, `locales/en/help/planer-window-width-mm.json`, `locales/de/help/planer-site-name.json`, `locales/en/help/planer-site-name.json`, `locales/de/help/planer-machine-name.json`, `locales/en/help/planer-machine-name.json`, `locales/de/help/planer-port-name.json`, `locales/en/help/planer-port-name.json`, `locales/de/help/planer-line-name.json`, `locales/en/help/planer-line-name.json`, `locales/de/help/planer-safety-mm.json`, `locales/en/help/planer-safety-mm.json`, `locales/de/help/planer-zone-name.json`, `locales/en/help/planer-zone-name.json`, `locales/de/help/planer-rack-name.json`, `locales/en/help/planer-rack-name.json`, `locales/de/help/planer-place-code.json`, `locales/en/help/planer-place-code.json`, `locales/de/help/planer-path-name.json`, `locales/en/help/planer-path-name.json`, `locales/de/help/planer-place-capacity.json`, `locales/en/help/planer-place-capacity.json`, `locales/de/help/planer-roof-name.json`, `locales/en/help/planer-roof-name.json`, `locales/de/help/planer-module-wp.json`, `locales/en/help/planer-module-wp.json`, `locales/de/help/planer-inverter-name.json`, `locales/en/help/planer-inverter-name.json`, `locales/de/help/planer-product-name.json`, `locales/en/help/planer-product-name.json`, `locales/de/help/planer-variant-name.json`, `locales/en/help/planer-variant-name.json`, `locales/de/help/planer-explode.json`, `locales/en/help/planer-explode.json`, `locales/de/help/planer-desk-name.json`, `locales/en/help/planer-desk-name.json`, `locales/de/help/planer-vehicle-name.json`, `locales/en/help/planer-vehicle-name.json`, `locales/de/help/planer-cable-name.json`, `locales/en/help/planer-cable-name.json`, `locales/de/help/planer-connector-ref.json`, `locales/en/help/planer-connector-ref.json`, `locales/de/help/einstellungen-planer-webhook-url.json`, `locales/en/help/einstellungen-planer-webhook-url.json`, `locales/de/help/einstellungen-planer-plugin.json`, `locales/en/help/einstellungen-planer-plugin.json`
- Ändern: `views/modules/planer.php` nur Hilfe-Tasten, `views/settings/tab-planer.php` nur Hilfe-Tasten, `locales/de/help/einstellungen-planer-enabled.json` nur wenn die Datei fehlt, `locales/en/help/einstellungen-planer-enabled.json` nur wenn die Datei fehlt, `locales/de/help/planer-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-asset-file.json` nur wenn die Datei fehlt, `locales/en/help/planer-asset-file.json` nur wenn die Datei fehlt, `locales/de/help/planer-version-label.json` nur wenn die Datei fehlt, `locales/en/help/planer-version-label.json` nur wenn die Datei fehlt, `locales/de/help/planer-grid-mm.json` nur wenn die Datei fehlt, `locales/en/help/planer-grid-mm.json` nur wenn die Datei fehlt, `locales/de/help/planer-unit.json` nur wenn die Datei fehlt, `locales/en/help/planer-unit.json` nur wenn die Datei fehlt, `locales/de/help/planer-layer-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-layer-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-layer-visible.json` nur wenn die Datei fehlt, `locales/en/help/planer-layer-visible.json` nur wenn die Datei fehlt, `locales/de/help/planer-layer-locked.json` nur wenn die Datei fehlt, `locales/en/help/planer-layer-locked.json` nur wenn die Datei fehlt, `locales/de/help/planer-object-locked.json` nur wenn die Datei fehlt, `locales/en/help/planer-object-locked.json` nur wenn die Datei fehlt, `locales/de/help/planer-kind.json` nur wenn die Datei fehlt, `locales/en/help/planer-kind.json` nur wenn die Datei fehlt, `locales/de/help/planer-x-mm.json` nur wenn die Datei fehlt, `locales/en/help/planer-x-mm.json` nur wenn die Datei fehlt, `locales/de/help/planer-y-mm.json` nur wenn die Datei fehlt, `locales/en/help/planer-y-mm.json` nur wenn die Datei fehlt, `locales/de/help/planer-width-mm.json` nur wenn die Datei fehlt, `locales/en/help/planer-width-mm.json` nur wenn die Datei fehlt, `locales/de/help/planer-depth-mm.json` nur wenn die Datei fehlt, `locales/en/help/planer-depth-mm.json` nur wenn die Datei fehlt, `locales/de/help/planer-height-mm.json` nur wenn die Datei fehlt, `locales/en/help/planer-height-mm.json` nur wenn die Datei fehlt, `locales/de/help/planer-rotation-z-deg.json` nur wenn die Datei fehlt, `locales/en/help/planer-rotation-z-deg.json` nur wenn die Datei fehlt, `locales/de/help/planer-snap.json` nur wenn die Datei fehlt, `locales/en/help/planer-snap.json` nur wenn die Datei fehlt, `locales/de/help/planer-sheet-width-mm.json` nur wenn die Datei fehlt, `locales/en/help/planer-sheet-width-mm.json` nur wenn die Datei fehlt, `locales/de/help/planer-sheet-height-mm.json` nur wenn die Datei fehlt, `locales/en/help/planer-sheet-height-mm.json` nur wenn die Datei fehlt, `locales/de/help/planer-view-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-view-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-template-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-template-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-template-category.json` nur wenn die Datei fehlt, `locales/en/help/planer-template-category.json` nur wenn die Datei fehlt, `locales/de/help/planer-template-search.json` nur wenn die Datei fehlt, `locales/en/help/planer-template-search.json` nur wenn die Datei fehlt, `locales/de/help/planer-z-mm.json` nur wenn die Datei fehlt, `locales/en/help/planer-z-mm.json` nur wenn die Datei fehlt, `locales/de/help/planer-rotation-x-deg.json` nur wenn die Datei fehlt, `locales/en/help/planer-rotation-x-deg.json` nur wenn die Datei fehlt, `locales/de/help/planer-rotation-y-deg.json` nur wenn die Datei fehlt, `locales/en/help/planer-rotation-y-deg.json` nur wenn die Datei fehlt, `locales/de/help/planer-material.json` nur wenn die Datei fehlt, `locales/en/help/planer-material.json` nur wenn die Datei fehlt, `locales/de/help/planer-texture-asset.json` nur wenn die Datei fehlt, `locales/en/help/planer-texture-asset.json` nur wenn die Datei fehlt, `locales/de/help/planer-building-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-building-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-floor-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-floor-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-wall-thickness-mm.json` nur wenn die Datei fehlt, `locales/en/help/planer-wall-thickness-mm.json` nur wenn die Datei fehlt, `locales/de/help/planer-room-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-room-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-door-width-mm.json` nur wenn die Datei fehlt, `locales/en/help/planer-door-width-mm.json` nur wenn die Datei fehlt, `locales/de/help/planer-window-width-mm.json` nur wenn die Datei fehlt, `locales/en/help/planer-window-width-mm.json` nur wenn die Datei fehlt, `locales/de/help/planer-site-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-site-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-machine-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-machine-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-port-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-port-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-line-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-line-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-safety-mm.json` nur wenn die Datei fehlt, `locales/en/help/planer-safety-mm.json` nur wenn die Datei fehlt, `locales/de/help/planer-zone-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-zone-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-rack-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-rack-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-place-code.json` nur wenn die Datei fehlt, `locales/en/help/planer-place-code.json` nur wenn die Datei fehlt, `locales/de/help/planer-path-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-path-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-place-capacity.json` nur wenn die Datei fehlt, `locales/en/help/planer-place-capacity.json` nur wenn die Datei fehlt, `locales/de/help/planer-roof-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-roof-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-module-wp.json` nur wenn die Datei fehlt, `locales/en/help/planer-module-wp.json` nur wenn die Datei fehlt, `locales/de/help/planer-inverter-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-inverter-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-product-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-product-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-variant-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-variant-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-explode.json` nur wenn die Datei fehlt, `locales/en/help/planer-explode.json` nur wenn die Datei fehlt, `locales/de/help/planer-desk-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-desk-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-vehicle-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-vehicle-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-cable-name.json` nur wenn die Datei fehlt, `locales/en/help/planer-cable-name.json` nur wenn die Datei fehlt, `locales/de/help/planer-connector-ref.json` nur wenn die Datei fehlt, `locales/en/help/planer-connector-ref.json` nur wenn die Datei fehlt, `locales/de/help/einstellungen-planer-webhook-url.json` nur wenn die Datei fehlt, `locales/en/help/einstellungen-planer-webhook-url.json` nur wenn die Datei fehlt, `locales/de/help/einstellungen-planer-plugin.json` nur wenn die Datei fehlt, `locales/en/help/einstellungen-planer-plugin.json` nur wenn die Datei fehlt, `bin/planer-vp62-selftest.php` neu, `docs/PLANER-REST-PLAN.md` nur Status.
- Tun: R1-11 Hilfe ist Teil des Handbuchwegs. Jedes sichtbare Planer-Feld hat Eintrag und Taste **Hilfe**. Kennung gleich `HelpCatalog::fieldId`. Guard.
- Nicht: kein zweiter Hilfe-Weg. Keine Hilfe für reine Tasten ohne Feld.
- Abnahme: Schritte R1-11 erfüllt. Selftest grün. Guard grün. Jede Kennung der Leseliste liegt auf Deutsch und Englisch.
- Selftest: `php bin/planer-vp62-selftest.php`

### VP63 — Closeout

- Start: VP62 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `docs/TODOS.md`, `docs/PLANER-LIZENZEN.md`, `bin/planer-vp1-selftest.php`, `bin/planer-vp2-selftest.php`, `bin/planer-vp3-selftest.php`, `bin/planer-vp4-selftest.php`, `bin/planer-vp5-selftest.php`, `bin/planer-vp6-selftest.php`, `bin/planer-vp7-selftest.php`, `bin/planer-vp8-selftest.php`, `bin/planer-vp9-selftest.php`, `bin/planer-vp10-selftest.php`, `bin/planer-vp11-selftest.php`, `bin/planer-vp12-selftest.php`, `bin/planer-vp13-selftest.php`, `bin/planer-vp14-selftest.php`, `bin/planer-vp15-selftest.php`, `bin/planer-vp16-selftest.php`, `bin/planer-vp17-selftest.php`, `bin/planer-vp18-selftest.php`, `bin/planer-vp19-selftest.php`, `bin/planer-vp20-selftest.php`, `bin/planer-vp21-selftest.php`, `bin/planer-vp22-selftest.php`, `bin/planer-vp23-selftest.php`, `bin/planer-vp24-selftest.php`, `bin/planer-vp25-selftest.php`, `bin/planer-vp26-selftest.php`, `bin/planer-vp27-selftest.php`, `bin/planer-vp28-selftest.php`, `bin/planer-vp29-selftest.php`, `bin/planer-vp30-selftest.php`, `bin/planer-vp31-selftest.php`, `bin/planer-vp32-selftest.php`, `bin/planer-vp33-selftest.php`, `bin/planer-vp34-selftest.php`, `bin/planer-vp35-selftest.php`, `bin/planer-vp36-selftest.php`, `bin/planer-vp37-selftest.php`, `bin/planer-vp38-selftest.php`, `bin/planer-vp39-selftest.php`, `bin/planer-vp40-selftest.php`, `bin/planer-vp41-selftest.php`, `bin/planer-vp42-selftest.php`, `bin/planer-vp43-selftest.php`, `bin/planer-vp44-selftest.php`, `bin/planer-vp45-selftest.php`, `bin/planer-vp46-selftest.php`, `bin/planer-vp47-selftest.php`, `bin/planer-vp48-selftest.php`, `bin/planer-vp49-selftest.php`, `bin/planer-vp50-selftest.php`, `bin/planer-vp51-selftest.php`, `bin/planer-vp52-selftest.php`, `bin/planer-vp53-selftest.php`, `bin/planer-vp54-selftest.php`, `bin/planer-vp55-selftest.php`, `bin/planer-vp56-selftest.php`, `bin/planer-vp57-selftest.php`, `bin/planer-vp58-selftest.php`, `bin/planer-vp59-selftest.php`, `bin/planer-vp60-selftest.php`, `bin/planer-vp61-selftest.php`, `bin/planer-vp62-selftest.php`
- Ändern: `docs/PLANER-HANDBUCH.md` neu, `docs/PLANER-REST-PLAN.md` nur Status, `docs/TODOS.md` nur wenn ein eigener Auftrag den Backlog nachzieht, `bin/planer-vp63-selftest.php` neu.
- Tun: R1-01 Selftests VP1 bis VP62 erneut laufen lassen. R1-02 API-Selftest VP57. R1-03 Hauptabläufe stehen in der Smoke-Liste für den Menschen, kein Playwright im Repo. R1-04 schmale Breite aus VP9 in der Smoke-Liste. R1-05 und R1-06 aus VP60. R1-07 und R1-08 aus VP31. R1-09 Wiederherstellen aus VP6. R1-10 Lizenz aus VP61. R1-11 Handbuch schreiben. R1-12 reproduzierbar über Git und vorhandene PHP-Selftests, kein npm. R1-13 Installation bleibt der CRM-Weg, Agent lädt nicht hoch. R1-14 Haken und Smoke-Liste. Handbuch nennt die Kernwege.
- Nicht: kein neues Fach-PHP. Kein Ausrollen ohne Auftrag. Kein Browser durch den Agenten.
- Abnahme: Schritte R1-01, R1-02, R1-03, R1-04, R1-05, R1-06, R1-07, R1-08, R1-09, R1-10, R1-11, R1-12, R1-13, R1-14 erfüllt. VP0–VP62 `[x]`. `docs/PLANER-HANDBUCH.md` da. Smoke-Liste vollständig. Selftests VP1–VP62 grün.
- Selftest: `php bin/planer-vp63-selftest.php`

---

## Closeout

VP0–VP63 sind die ganze Planer-Software dieser Serie. Sie endet, wenn 2D, 3D, Fachflächen, Stammdaten-Verknüpfung, Austausch, Hilfe, Lizenz und Handbuch stehen.

---

## Smoke Mensch (nach VP63, Dev)

Die Abnahme macht der Mensch nach dem Hochladen auf Dev. Offline-Selftests ersetzen diese Stichprobe nicht.

1. Schalter aus: Menü Planer fehlt.
2. Schalter an, ohne Recht: Seite bleibt zu.
3. Plan anlegen, Rechteck, speichern, neu laden.
4. Verschieben, drehen, Maß, erneut öffnen: dieselben Millimeter.
5. Rückgängig in der Sitzung. Nach Laden ohne Speichern ist der Schritt weg.
6. Version speichern, ändern, wiederherstellen.
7. Zwei Fenster: zweites Speichern mit altem Stand wird abgelehnt.
8. Katalogrecht ohne Planer-Recht sieht den Planer nicht.
9. Speichern ohne CSRF schreibt nicht.
10. Lagerbestand, Anlagenkarte, Beleg unverändert nach Verschieben.
11. Schalter aus und an: Pläne wieder da.
12. Hilfe an neuen Feldern öffnet den Eintrag.
13. 3D zeigt dasselbe Objekt. Lage gleich.
14. Lagerplatz, Maschine, Artikel verknüpfen. Stamm unverändert.
15. DXF, glTF, IFC, JSON Export und Import einer kleinen Datei.
16. PDF und SVG eines Gebäudeblatts.
17. Explosion ändert die gespeicherte Lage nicht.
18. Kundenkonto sieht den Planer nicht.

---

## Definition of Done je Mini-ID

- Implementierung liegt in den genannten Dateien.
- Abnahme erfüllt.
- Selftest gelaufen und grün.
- Guard grün, wenn UI sich ändert.
- Hilfe der neuen Felder liegt.
- Bestehendes CRM läuft weiter.
- Kein Platzhalter als fertig.
- Statushaken und Datum.
- Ein Commit oder klarer PR zu dieser Mini-ID.
