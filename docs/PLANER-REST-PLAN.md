# Planer — vollständiger Mini-ID-Plan (tokenarm, geldsparend, Qwen-tauglich)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.
> Sichtbarer Name in Menü, Seite und Hilfe: **Planer**.
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md) · Guard `php bin/ui-form-spacing-selftest.php`.
> Hilfe: [`HILFE-REST-PLAN.md`](HILFE-REST-PLAN.md) · Feldhilfe [`VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md`](VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md).
> Fremdsoftware: [`AGENTS.md`](../AGENTS.md) §5. Nur legal, kostenlos, ohne Anmeldung, ohne API oder Cloud-Key. Bibliothek nur lokal unter `assets/js/vendor/`, kein CDN.
> Qwen-tauglich: dieser Text reicht. Kein früherer Chat. Dateipfade und Abnahme stehen an der Mini-ID.

Stand: **2026-12-24** — **VP0** dieser vollständige Plan. Ersetzt den unvollständigen Plan VP0–VP9. `docs/TODOS.md` nennt den Planer im Backlog. Cutover bleibt vorn. Als Nächstes **VP1**, erst nach Freigabe. Letzte Migration auf diesem `dev`-Stand: `197_user_notice_acks.sql`.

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
assets/js/vendor/konva.min.js
assets/js/vendor/three.module.js
assets/js/vendor/three/
assets/js/vendor/web-ifc/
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

Jede Mini-ID nennt Start, Lesen, Ändern, Tun, Nicht, Abnahme, Selftest. Fehlt ein Pfad, wird er nicht geöffnet. UI-IDs prüfen zusätzlich den Guard. Jedes neue Feld legt in derselben Mini-ID `locales/de/help/<kennung>.json` und `locales/en/help/<kennung>.json` an und setzt die Taste **Hilfe**. Dateipfade stehen unter Lesen und Ändern.

### VP0 — Plan

- Start: dieser Auftrag.
- Lesen: dieser Text. `docs/TODOS.md`.
- Ändern: `docs/PLANER-REST-PLAN.md`. `docs/TODOS.md` nur Backlog-Verweis.
- Tun: vollständigen Plan schreiben. Planer im Backlog nennen. Cutover bleibt vorn.
- Nicht: kein Code. Keine Migration.
- Abnahme: Plan liegt vor. Jeder Hauptabschnitt der Rohstruktur hat eine Mini-ID. `docs/TODOS.md` zeigt **Nächste Session** weiter **C3 / IC8–IC11**.
- Selftest: keiner.
- Erledigt mit diesem Plan.

### VP1 — Zugang

- Start: VP0 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `docs/UI-KLASSENKATALOG.md`, `src/Settings/DateDisplaySettings.php`, `src/Settings/SettingsRegistry.php`, `src/Settings/SettingsUiText.php`, `src/Department/DepartmentAccess.php`, `src/Menu/MenuRegistry.php`, `src/Csrf.php`, `src/autoload.php`, `src/User/RoleResolver.php`, `index.php`, `views/modules/einstellungen.php`, `views/settings/tab-date-display.php`, `views/settings/tab-departments.php`, `views/partials/help-field.php`, `locales/de/frame.json`, `locales/en/frame.json`, `locales/de/settings.json`, `locales/en/settings.json`, `locales/de/help/einstellungen-abteilungen-departments-modules.json`.
- Ändern: `src/Settings/PlannerSettings.php` neu, `src/Planner/PlannerUiText.php` neu, `src/Settings/SettingsRegistry.php`, `src/Department/DepartmentAccess.php`, `src/Menu/MenuRegistry.php`, `src/autoload.php`, `index.php` nur Einstellungs-POST, Planer-Einstellung, Route `planer`, `views/modules/einstellungen.php`, `views/settings/tab-planer.php` neu, `views/modules/planer.php` neu, `locales/de/planner.json` neu, `locales/en/planner.json` neu, Frame- und Settings-Dateien, Hilfe `einstellungen-planer-enabled` de/en, `bin/planer-vp1-selftest.php` neu, Planstatus.
- Tun: Schalter Standard aus. Modul `planer` Standard `none`. Menü nur bei Schalter und Recht. Leere Seite. `warenwirtschaftSection` zeigt Planer auch ohne Katalogrecht. Kundenkonto sieht nichts. Hilfe am Schalter.
- Nicht: keine Migration. Keine Zeichenfläche. Katalogrecht öffnet nicht.
- Abnahme: Selftest grün. Guard grün. Standard aus. Ohne Schalter oder Recht kein Zugang. CSRF `_csrf`. Hilfe da.
- Selftest: `php bin/planer-vp1-selftest.php`

### VP2 — Schema Kern

- Start: VP1 `[x]`.
- Lesen: `docs/PLANER-REST-PLAN.md`, `database/migrations/197_user_notice_acks.sql` nur Kopf, Liste `database/migrations/`.
- Ändern: `database/migrations/<n>_planner_core.sql`, `bin/planer-vp2-selftest.php`, Planstatus und Nummer.
- Tun: Tabellen aus Speichermodell VP2.
- Nicht: keine Seite die speichert. Keine Stamm-Tabelle ändern. Keine Asset-Tabelle.
- Abnahme: Tabellen und Spalten da. Stamm unverändert.
- Selftest: `php bin/planer-vp2-selftest.php`

### VP3 — Schema Datei und Stand

- Start: VP2 `[x]`.
- Lesen: Plan, Migration VP2, Liste `database/migrations/`.
- Ändern: `database/migrations/<n>_planner_assets.sql`, `bin/planer-vp3-selftest.php`, Planstatus und Nummer.
- Tun: Tabellen aus Speichermodell VP3.
- Nicht: kein Upload. Kein Export.
- Abnahme: Tabellen da. Fremdschlüssel auf Plan und Objekt.
- Selftest: `php bin/planer-vp3-selftest.php`

### VP4 — Speichern und Laden

- Start: VP3 `[x]`.
- Lesen: Plan, `src/Csrf.php`, `src/Settings/PlannerSettings.php`, `src/Planner/PlannerUiText.php`, `src/Department/DepartmentAccess.php`, `src/autoload.php`, `index.php`, `views/modules/planer.php`, Katalog, `locales/de/planner.json`, `locales/en/planner.json`.
- Ändern: `src/Planner/PlannerStore.php` neu, `src/autoload.php`, `index.php` POST/Laden, `views/modules/planer.php`, Locale, Hilfe `planer-name`, `bin/planer-vp4-selftest.php`, Planstatus.
- Tun: Liste, Öffnen, Anlegen, Speichern, Umbenennen, Löschen. Ein Blatt 1000 × 1000, eine Ebene. `lock_version` 1. `partial` schreibt nicht.
- Nicht: keine Zeichenfläche. Kein Stammsatz-Feld.
- Abnahme: Rundweg. CSRF fehlt = kein Schreiben. Ungültige `plan_id` = Liste. Löschen entfernt Planinhalt. Lager und Anlage unverändert.
- Selftest: `php bin/planer-vp4-selftest.php`

### VP5 — Dateien

- Start: VP4 `[x]`.
- Lesen: Plan, `src/Accounting/VoucherFileStorage.php`, `src/Media/MediaStorage.php`, `src/Planner/PlannerStore.php`, `index.php`, `views/modules/planer.php`, Locale.
- Ändern: `src/Planner/PlannerAssetStorage.php` neu, `src/autoload.php`, `.gitignore` nur falls `storage/planner` es braucht, `index.php`, View, Locale, Hilfe `planer-asset-file`, `bin/planer-vp5-selftest.php`, Planstatus.
- Tun: Upload nach `storage/planner/`. Metadaten in `dg_planner_assets`. Typ und Größe prüfen. Download nur mit Recht.
- Nicht: keine Base64 in MariaDB. Kein DXF-Inhalt lesen. Das ist VP52.
- Abnahme: erlaubte Datei liegt. Falscher Typ abgelehnt. Ohne Recht kein Download.
- Selftest: `php bin/planer-vp5-selftest.php`

### VP6 — Version

- Start: VP5 `[x]`.
- Lesen: Plan, `PlannerStore.php`, View, Locale.
- Ändern: `PlannerStore.php`, `index.php`, View, Locale, Hilfe `planer-version-label`, `bin/planer-vp6-selftest.php`, Planstatus.
- Tun: Stand speichern. Liste. Wiederherstellen. Zwei Stände vergleichen: geänderte Kennungen nennen.
- Nicht: kein Undo im Browser. Das ist VP14.
- Abnahme: Wiederherstellen bringt denselben Millimeterstand. Vergleich nennt Unterschiede.
- Selftest: `php bin/planer-vp6-selftest.php`

### VP7 — Konflikt

- Start: VP6 `[x]`.
- Lesen: Plan, `PlannerStore.php`, `index.php`, View, Locale.
- Ändern: dieselben Laufdateien, `bin/planer-vp7-selftest.php`, Planstatus.
- Tun: Speichern mit alter `lock_version` ablehnen. Nutzer sieht den Hinweis. Daten bleiben.
- Nicht: kein stilles Zusammenführen.
- Abnahme: zweiter Schreiber ohne neue Version schreibt nicht. Erster Stand bleibt lesbar.
- Selftest: `php bin/planer-vp7-selftest.php`

### VP8 — Editor-Rahmen

- Start: VP7 `[x]`.
- Lesen: Plan, Katalog, `views/modules/planer.php`, `views/layout/app.php`, `assets/css/dg.css`, `index.php`, Locale.
- Ändern: View, `assets/js/planer-editor.js` neu, `views/layout/app.php` nur Planer-Skript, `dg.css` nur `.dg-planer`, Locale, `bin/planer-vp8-selftest.php`, Planstatus.
- Tun: Menüleiste Datei Bearbeiten Ansicht Einfügen Planung Export als Katalog-Buttons. Links Struktur und Bibliothek-Platzhalter. Mitte Fläche-Platzhalter. Rechts Eigenschaften. Unten Status: Koordinate, Maßstab, Raster, Einheit. Katalog-Klassen.
- Nicht: noch kein Konva. Noch kein Werkzeug.
- Abnahme: fünf Bereiche da. Skript nur auf der Planer-Seite.
- Selftest: `php bin/planer-vp8-selftest.php`

### VP9 — 2D-Fläche

- Start: VP8 `[x]`.
- Lesen: Plan, `assets/js/planer-editor.js`, View, `dg.css`, Locale, `assets/js/vendor/`.
- Ändern: `assets/js/vendor/konva.min.js` neu, `assets/js/vendor/konva.LICENSE.txt` neu, `assets/js/planer-2d.js` neu, `planer-editor.js`, `views/layout/app.php`, View, `dg.css`, Locale, Hilfen `planer-grid-mm`, `planer-unit`, `bin/planer-vp9-selftest.php`, Planstatus.
- Tun: Konva lokal einbinden. Fläche. Zoom. Pan. Raster. Rastermaß. Anzeige mm, cm, m. Statusleiste füllen. Fläche responsiv für Desktop und schmale Breite.
- Nicht: kein CDN. Raster ändert keinen gespeicherten Millimeter.
- Abnahme: Zoom und Pan. Umrechnung. Lizenztext MIT liegt. Selftest prüft lokale Datei, kein `http`.
- Selftest: `php bin/planer-vp9-selftest.php`

### VP10 — Auswahl und Ebene

- Start: VP9 `[x]`.
- Lesen: Plan, `planer-2d.js`, `planer-editor.js`, View, `PlannerStore.php`, Locale.
- Ändern: diese Dateien, `index.php` Speichern, Hilfen `planer-layer-name`, `planer-layer-visible`, `planer-layer-locked`, `planer-object-locked`, `bin/planer-vp10-selftest.php`, Planstatus.
- Tun: Objekt wählen. Mehrfachauswahl. Ebene anlegen, einblenden, sperren. Objekt sperren. Gespeichertes Objekt erscheint.
- Nicht: noch kein neues Zeichenwerkzeug.
- Abnahme: Auswahl. Gesperrte Ebene nicht änderbar. Sichtbarkeit speichern.
- Selftest: `php bin/planer-vp10-selftest.php`

### VP11 — Formen

- Start: VP10 `[x]`.
- Lesen: Plan, 2D-Skripte, View, Store, Locale.
- Ändern: Skripte, View, Store, `index.php`, Locale, Hilfen `planer-kind`, `bin/planer-vp11-selftest.php`, Planstatus.
- Tun: Punkt, Linie, Polylinie, Rechteck, Kreis, Polygon, Bogen anlegen. `kind` und `geom_type` speichern.
- Nicht: kein Stammsatz. Keine zweite Datenhaltung.
- Abnahme: jede Form speichern und laden. Maße ganze Millimeter.
- Selftest: `php bin/planer-vp11-selftest.php`

### VP12 — Lage ändern

- Start: VP11 `[x]`.
- Lesen: Plan, Skripte, View, Store, Locale.
- Ändern: Skripte, View, Store, `index.php`, Locale, Hilfen `planer-x-mm`, `planer-y-mm`, `planer-width-mm`, `planer-depth-mm`, `planer-height-mm`, `planer-rotation-z-deg`, `bin/planer-vp12-selftest.php`, Planstatus.
- Tun: verschieben, drehen, skalieren. Eigenschaften zeigen Lage, Maß, Drehung.
- Nicht: kein Bestand, keine AfA, kein Beleg.
- Abnahme: Werte nach Laden gleich. Stamm unverändert.
- Selftest: `php bin/planer-vp12-selftest.php`

### VP13 — Kopieren Gruppe Löschen

- Start: VP12 `[x]`.
- Lesen: Plan, Skripte, View, Store, Locale.
- Ändern: Skripte, View, Store, `index.php`, Locale, `bin/planer-vp13-selftest.php`, Planstatus.
- Tun: kopieren, ausschneiden, einfügen mit neuer Kennung. Gruppieren über Relation `group`. Gruppe gemeinsam bewegen. Löschen. Verwaiste Relation fällt. Stamm bleibt.
- Nicht: kein Löschen eines Stammsatzes.
- Abnahme: Kopie neue `id`. Gruppe. Löschen ohne verwaiste Relation.
- Selftest: `php bin/planer-vp13-selftest.php`

### VP14 — Rückgängig

- Start: VP13 `[x]`.
- Lesen: Plan, Skripte, View, Locale.
- Ändern: Skripte, View, Locale, `bin/planer-vp14-selftest.php`, Planstatus.
- Tun: Rückgängig und Wiederholen in der offenen Sitzung. Sichtbar **Rückgängig** und **Wiederholen**.
- Nicht: kein Undo über Speichern hinweg. Serverstand ist VP6.
- Abnahme: Undo stellt den Sitzungsstand her. Nach Speichern und Laden ist die Liste leer.
- Selftest: `php bin/planer-vp14-selftest.php`

### VP15 — Fang und Maß

- Start: VP14 `[x]`.
- Lesen: Plan, Skripte, View, Locale.
- Ändern: Skripte, View, Locale, Hilfen `planer-snap`, `bin/planer-vp15-selftest.php`, Planstatus.
- Tun: Rasterfang. Objektfang. Hilfslinie. Bemaßung aus gespeicherten Millimetern. Ausrichten. Abstände verteilen.
- Nicht: Bemaßung speichert keine gerundete Anzeige.
- Abnahme: Fang setzt ganze Millimeter. Maß gleich Abstand.
- Selftest: `php bin/planer-vp15-selftest.php`

### VP16 — Blatt und erster Weg

- Start: VP15 `[x]`.
- Lesen: Plan, Store, Skripte, View, Locale.
- Ändern: Store, `index.php`, View, Locale, Skripte, Hilfen `planer-sheet-width-mm`, `planer-sheet-height-mm`, `planer-view-name`, `bin/planer-vp16-selftest.php`, Planstatus.
- Tun: Blattmaß ändern, größer als 0. Mehrere Blätter. Ansicht speichern. Der Demonstratorweg: Plan, Rechteck, wählen, verschieben, drehen, Maß, speichern, laden.
- Nicht: noch kein Fachmodul.
- Abnahme: Demonstratorweg im Selftest. Ansicht wieder da. Blattmaß gespeichert.
- Selftest: `php bin/planer-vp16-selftest.php`

### VP17 — Objektvertrag

- Start: VP16 `[x]`.
- Lesen: Plan, `PlannerStore.php`, `planer-editor.js`, `src/autoload.php`.
- Ändern: `src/Planner/PlannerObjectRegistry.php` neu, `assets/js/planer-objects.js` neu, autoload, Store, Skript, `bin/planer-vp17-selftest.php`, Planstatus.
- Tun: Vertrag: Kennung, Typ, Geometrie, Lage, Eigenschaften, Zustand. Typen mindestens `building`, `floor`, `room`, `wall`, `door`, `window`, `site`, `machine`, `production_line`, `conveyor`, `solar_panel`, `inverter`, `rack`, `storage_location`, `product`, `assembly`, `office_furniture`, `vehicle`, `ship`, `infra`, `cable`, `pipe`, plus die Formen aus VP11. Neuer Typ nur über die Registry.
- Nicht: Fachmaske der Module. Die kommt ab VP32.
- Abnahme: unbekannter Typ abgelehnt. Registrierter Typ speicherbar. Kennung eindeutig.
- Selftest: `php bin/planer-vp17-selftest.php`

### VP18 — Prüfung und Versionsschema

- Start: VP17 `[x]`.
- Lesen: Plan, Registry, Store.
- Ändern: Registry, Store, `src/Planner/PlannerValidate.php` neu, autoload, `bin/planer-vp18-selftest.php`, Planstatus.
- Tun: ungültiges Objekt ablehnen. `visible` und `locked`. `schema_version` am Plan und Objekt. Alte Version lesbar machen oder klar ablehnen, nie still verlieren.
- Nicht: kein stilles Umschreiben alter Dateien ohne Revision.
- Abnahme: ungültig = Fehler. Revision bei Schemawechsel.
- Selftest: `php bin/planer-vp18-selftest.php`

### VP19 — Geometriekern

- Start: VP18 `[x]`.
- Lesen: Plan.
- Ändern: `src/Planner/PlannerGeometry.php` neu, `assets/js/planer-geometry.js` neu, autoload, `bin/planer-vp19-selftest.php`, Planstatus.
- Tun: Punkt, Linie, Abstand, mm-cm-m, Achsen nach dem Abschnitt Einheiten. Toleranz 1 mm für Fang, 0 für Speichern. Kern ohne Konva und ohne Three.js.
- Nicht: keine Zeichenfläche umbauen.
- Abnahme: Umrechnung hin und zurück ganzzahlig in mm. Kern läuft ohne Browserbibliothek.
- Selftest: `php bin/planer-vp19-selftest.php`

### VP20 — Rechnung Fläche bis Kollision

- Start: VP19 `[x]`.
- Lesen: Plan, `PlannerGeometry.php`, `planer-geometry.js`.
- Ändern: dieselben, `bin/planer-vp20-selftest.php`, Planstatus.
- Tun: Fläche, Volumen, Abstand, Hüllrechteck, Hüllquader, Schnittpunkt, 2D-Überlappung, 3D-Hüllkollision.
- Nicht: keine Darstellung als einzige Quelle der Zahl.
- Abnahme: feste Beispielzahlen im Selftest. PHP und JS gleiche Werte.
- Selftest: `php bin/planer-vp20-selftest.php`

### VP21 — Weg und Platz

- Start: VP20 `[x]`.
- Lesen: Plan, Geometrie, Store.
- Ändern: Geometrie, Store, `bin/planer-vp21-selftest.php`, Planstatus.
- Tun: Verbindung erkennen über Relation `connect`. Pfad als Folge von Punkten. Materialfluss als gerichtete Relation `flow`. Platzvorschlag: freie Fläche auf dem Blatt, die das Maß fasst.
- Nicht: keine Lagerbuchung.
- Abnahme: Selftest findet Verbindung, Pfadlänge, Flussrichtung, einen passenden Platz.
- Selftest: `php bin/planer-vp21-selftest.php`

### VP22 — Einfache Vereinigung

- Start: VP21 `[x]`.
- Lesen: Plan, Geometrie.
- Ändern: Geometrie, `bin/planer-vp22-selftest.php`, Planstatus.
- Tun: zwei Rechtecke vereinigen, schneiden, Abstand der Hüllen. Netz-Hüllen schneiden: ja oder nein und Überdeckungsmaß. Kein OpenCascade.
- Nicht: kein CAD-Kernel. Kein stilles Verschmelzen von Netzen.
- Abnahme: Rechteckfälle im Selftest. Abweichung E15 bleibt gültig.
- Selftest: `php bin/planer-vp22-selftest.php`

### VP23 — Bibliothek

- Start: VP22 `[x]`.
- Lesen: Plan, Store, View, Locale, `PlannerAssetStorage.php`.
- Ändern: Store, View, Skripte, `index.php`, Locale, Hilfen `planer-template-name`, `planer-template-category`, `planer-template-search`, `bin/planer-vp23-selftest.php`, Planstatus.
- Tun: Vorlage speichern, Kategorie, Suche, Vorschau, einfügen mit neuer Objektkennung. Systemvorlage nur Admin. Import und Export der Vorlagen als JSON. 2D- und 3D-Asset an der Vorlage.
- Nicht: kein CDN-Katalog.
- Abnahme: eigene Vorlage wieder einfügen. Neue Objektkennung. `partial` legt keine Systemvorlage an.
- Selftest: `php bin/planer-vp23-selftest.php`

### VP24 — 3D-Szene

- Start: VP23 `[x]`.
- Lesen: Plan, View, `app.php`, Locale, `assets/js/vendor/`.
- Ändern: `assets/js/vendor/three.module.js` neu, Lizenztext, `assets/js/planer-3d.js` neu, View, `app.php`, Locale, `bin/planer-vp24-selftest.php`, Planstatus.
- Tun: Three.js lokal. Szene. Kamera. Licht. Umschalten 2D und 3D. Konva und Three.js rufen einander nicht auf.
- Nicht: kein CDN. Noch kein Modellimport.
- Abnahme: lokale Datei. Lizenz MIT. Szene-Skript nur auf der Planer-Seite.
- Selftest: `php bin/planer-vp24-selftest.php`

### VP25 — 3D-Körper

- Start: VP24 `[x]`.
- Lesen: Plan, `planer-3d.js`, Store, Geometrie.
- Ändern: `planer-3d.js`, Store, Geometrie, `bin/planer-vp25-selftest.php`, Planstatus.
- Tun: Quader, Zylinder, Kugel, Netz, Extrusion aus 2D-Umriss. Maße aus dem Objekt.
- Nicht: keine zweite Objektkennung.
- Abnahme: Körpermaß gleich gespeichertes Millimetermaß.
- Selftest: `php bin/planer-vp25-selftest.php`

### VP26 — 3D ändern

- Start: VP25 `[x]`.
- Lesen: Plan, `planer-3d.js`, Store, View, Locale.
- Ändern: Skript, Store, View, `index.php`, Locale, Hilfen `planer-z-mm`, `planer-rotation-x-deg`, `planer-rotation-y-deg`, `bin/planer-vp26-selftest.php`, Planstatus.
- Tun: in 3D wählen, verschieben, drehen. Werte ins gemeinsame Objekt.
- Nicht: keine zweite Lage.
- Abnahme: Änderung in 3D nach Laden in denselben Feldern.
- Selftest: `php bin/planer-vp26-selftest.php`

### VP27 — Material

- Start: VP26 `[x]`.
- Lesen: Plan, `planer-3d.js`, Store, View, Locale, Asset-Storage.
- Ändern: Skript, Store, View, Locale, Hilfen `planer-material`, `planer-texture-asset`, `bin/planer-vp27-selftest.php`, Planstatus.
- Tun: Farbe und Textur-Asset am Objekt. Textur nur aus Instanz-Asset.
- Nicht: keine fremde Bild-URL.
- Abnahme: Material speichern und laden. Fremde Asset-`id` abgelehnt.
- Selftest: `php bin/planer-vp27-selftest.php`

### VP28 — glTF

- Start: VP27 `[x]`.
- Lesen: Plan, Three-Vendor, `planer-3d.js`, Asset-Storage.
- Ändern: Loader unter `assets/js/vendor/three/`, `planer-3d.js`, `src/Planner/PlannerExport.php` neu, `src/Planner/PlannerImport.php` neu, autoload, `index.php`, `bin/planer-vp28-selftest.php`, Planstatus.
- Tun: GLB und glTF laden und als Asset halten. Szene als GLB ausgeben. Maß bleibt Millimeter im Planobjekt.
- Nicht: kein CDN-Loader.
- Abnahme: Beispieldatei laden. Export erneut laden. Objektkennung bleibt im Plan.
- Selftest: `php bin/planer-vp28-selftest.php`

### VP29 — OBJ

- Start: VP28 `[x]`.
- Lesen: Plan, Import, Export, `planer-3d.js`.
- Ändern: Import, Export, `planer-3d.js`, `index.php`, `bin/planer-vp29-selftest.php`, Planstatus.
- Tun: OBJ lesen und schreiben. Eigenes PHP. Dreiecksnetz als Asset, Planobjekt bleibt.
- Nicht: kein fremder Parser mit Cloud.
- Abnahme: kleines OBJ rund.
- Selftest: `php bin/planer-vp29-selftest.php`

### VP30 — Gleichstand 2D und 3D

- Start: VP29 `[x]`.
- Lesen: Plan, `planer-2d.js`, `planer-3d.js`, `planer-editor.js`, Store.
- Ändern: die drei Skripte, Store, `bin/planer-vp30-selftest.php`, Planstatus.
- Tun: eine Kennung. Lage und Maß in beiden Ansichten. 2D zeigt Grundriss. 3D zeigt Körper. Änderung links ändert rechts. Projektion 3D nach 2D. Konflikt wie VP7.
- Nicht: keine zweite Tabelle für 3D-Lage.
- Abnahme: Selftest gleiche Felder nach Wechsel der Ansicht.
- Selftest: `php bin/planer-vp30-selftest.php`

### VP31 — 3D speichern und Last

- Start: VP30 `[x]`.
- Lesen: Plan, Store, `planer-3d.js`, Asset-Storage.
- Ändern: Store, `planer-3d.js`, `bin/planer-vp31-selftest.php`, Planstatus.
- Tun: 3D-Stand speichern. Modell erst laden wenn sichtbar. Textur bei Bedarf. Einfaches Zwischenspeichern der Hülle. Messung: kleines Projekt öffnen unter 2 Sekunden auf dem Selftest-Rechner, speichern unter 1 Sekunde, oder die gemessene Zahl dokumentieren wenn die Maschine langsamer ist. Ziel bleibt. Kein Absturz bei 500 Objekten im Selftest.
- Nicht: kein Worker-Zwang, wenn der Selftest ohne Worker die Zahl hält. Worker erlaubt in `assets/js/planer-geometry-worker.js`, gleiche Rechnung.
- Abnahme: Speichern und Laden. 500 Objekte ohne Abbruch. Messwert im Selftest-Log.
- Selftest: `php bin/planer-vp31-selftest.php`

### VP32 — Gebäude roh

- Start: VP31 `[x]`.
- Lesen: Plan, Registry, Store, View, Skripte, Locale.
- Ändern: View, Skripte, Store, Locale, Hilfen `planer-building-name`, `planer-floor-name`, `planer-wall-thickness-mm`, `planer-room-name`, `bin/planer-vp32-selftest.php`, Planstatus.
- Tun: Gebäude, Etage, Raum, Wand. Wandstärke. Hierarchie über Relation `contains`.
- Nicht: keine AfA. Kein Grundstückskauf.
- Abnahme: zwei Etagen, Raum, Wand speichern und laden.
- Selftest: `php bin/planer-vp32-selftest.php`

### VP33 — Öffnung und Grundstück

- Start: VP32 `[x]`.
- Lesen: Plan, Store, Geometrie, View, Skripte, Locale.
- Ändern: Store, Geometrie, View, Skripte, Locale, `index.php`, Hilfen `planer-door-width-mm`, `planer-window-width-mm`, `planer-site-name`, `bin/planer-vp33-selftest.php`, Planstatus.
- Tun: Tür und Fenster in der Wand. Raumfläche. Verbindung über Tür. Grundstück als Fläche. Gebäudeplan als SVG-Druckansicht. PDF folgt in VP51.
- Nicht: keine Wohnflächenverordnung als Rechtsgutachten. Die Zahl ist die Planfläche.
- Abnahme: Tür verbindet zwei Räume. Fläche stimmt. Grundstück speicherbar. SVG der Fläche.
- Selftest: `php bin/planer-vp33-selftest.php`

### VP34 — Maschine

- Start: VP33 `[x]`.
- Lesen: Plan, Registry, Store, View, Skripte, Locale.
- Ändern: View, Skripte, Store, Locale, Hilfen `planer-machine-name`, `planer-port-name`, `bin/planer-vp34-selftest.php`, Planstatus.
- Tun: Maschinenobjekt mit Länge, Breite, Höhe. Anschluss als Punkt am Objekt. Vorlage in der Bibliothek.
- Nicht: `dg_work_centers` nicht ändern. Verknüpfung ist VP45.
- Abnahme: Maschine mit Anschluss speichern. Bibliothek fügt sie ein.
- Selftest: `php bin/planer-vp34-selftest.php`

### VP35 — Linie und Fluss

- Start: VP34 `[x]`.
- Lesen: Plan, Store, Geometrie, View, Skripte, Locale.
- Ändern: Store, View, Skripte, Locale, Hilfen `planer-line-name`, `planer-safety-mm`, `bin/planer-vp35-selftest.php`, Planstatus.
- Tun: Förderband. Produktionslinie verbindet Maschinen. Flussrichtung sichtbar. Schutzbereich. Abstand zwischen Maschinen.
- Nicht: kein MES. Fließlinien-Stamm bleibt.
- Abnahme: zwei Maschinen, Band, Fluss, Schutz, Abstand im Selftest.
- Selftest: `php bin/planer-vp35-selftest.php`

### VP36 — Lager zeichnen

- Start: VP35 `[x]`.
- Lesen: Plan, Store, View, Skripte, Locale.
- Ändern: View, Skripte, Store, Locale, Hilfen `planer-zone-name`, `planer-rack-name`, `planer-place-code`, `planer-path-name`, `bin/planer-vp36-selftest.php`, Planstatus.
- Tun: Lagerzone, Regal, Regalebene, Lagerplatz mit Code, Verkehrsweg.
- Nicht: `dg_stock_*` nicht ändern. Verknüpfung VP46.
- Abnahme: Zone, Regal, zwei Ebenen, Platz, Weg speichern.
- Selftest: `php bin/planer-vp36-selftest.php`

### VP37 — Lagerzahl

- Start: VP36 `[x]`.
- Lesen: Plan, Store, Geometrie, View, Locale.
- Ändern: Geometrie, Store, View, Locale, Hilfe `planer-place-capacity`, `bin/planer-vp37-selftest.php`, Planstatus.
- Tun: Kapazität aus Platzmaß. Platzvorschlag aus VP21 für ein Maß. Artikelmaß am Planobjekt prüfen, ob es in den Platz passt. Stammlesen der Artikelmaße ist VP44.
- Nicht: kein Bestand buchen. Kein stilles Überschreiben von Artikelmaßen.
- Abnahme: Kapazität. Passt oder passt nicht. Vorschlag liefert einen Platz.
- Selftest: `php bin/planer-vp37-selftest.php`

### VP38 — Photovoltaik

- Start: VP37 `[x]`.
- Lesen: Plan, Store, Geometrie, View, Skripte, Locale.
- Ändern: View, Skripte, Store, Geometrie, Locale, Hilfen `planer-roof-name`, `planer-module-wp`, `planer-inverter-name`, `bin/planer-vp38-selftest.php`, Planstatus.
- Tun: Dachfläche. Modulvorlage. Module setzen. Belegung zählen. Abstand zu Hindernis. Wechselrichter. Leitung als `cable`. Summe der Modul-Watt. Übersicht der Teile.
- Nicht: keine Ertragsprognose. Keine elektrische Auslegung. Keine Netzbetreiber-Meldung.
- Abnahme: Anzahl Module. Summe Watt. Abstand verletzt: sichtbare Warnung. Speichern mit Warnung erlaubt. Warnung bleibt sichtbar.
- Selftest: `php bin/planer-vp38-selftest.php`

### VP39 — Produkt

- Start: VP38 `[x]`.
- Lesen: Plan, Registry, Store, View, Skripte, Locale.
- Ändern: View, Skripte, Store, Locale, Hilfen `planer-product-name`, `planer-variant-name`, `bin/planer-vp39-selftest.php`, Planstatus.
- Tun: Produkt, Komponente, Baugruppe über Relation `contains`. Maß. Variante als Eigenschaft.
- Nicht: Artikelstamm nicht schreiben. Verknüpfung VP44.
- Abnahme: Baugruppe mit zwei Teilen. Variante unterscheidbar.
- Selftest: `php bin/planer-vp39-selftest.php`

### VP40 — Explosion

- Start: VP39 `[x]`.
- Lesen: Plan, `planer-3d.js`, Store, View, Locale.
- Ändern: `planer-3d.js`, Store, View, Locale, Hilfe `planer-explode`, `bin/planer-vp40-selftest.php`, Planstatus.
- Tun: Komponenten auseinanderziehen nur in der Ansicht. Gespeicherte Lage bleibt. Produktansicht speichern über `dg_planner_views`. Export der Stückliste als CSV der Planobjekte.
- Nicht: Explosion ändert keine Stückliste im Artikelstamm.
- Abnahme: Explosion sichtbar. Nach Ausschalten alte Lage. Ansicht wieder da.
- Selftest: `php bin/planer-vp40-selftest.php`

### VP41 — Büro

- Start: VP40 `[x]`.
- Lesen: Plan, Store, View, Skripte, Locale.
- Ändern: View, Skripte, Store, Locale, Hilfe `planer-desk-name`, `bin/planer-vp41-selftest.php`, Planstatus.
- Tun: Bürofläche, Arbeitsplatz, Möbel, Ausstattung als `office_furniture`.
- Nicht: keine Personalakte auf dem Plan.
- Abnahme: Tisch und Stuhl speichern, Bibliothek, laden.
- Selftest: `php bin/planer-vp41-selftest.php`

### VP42 — Weitere Typen

- Start: VP41 `[x]`.
- Lesen: Plan, Registry, Store, View, Skripte, Locale.
- Ändern: View, Skripte, Store, Locale, Hilfen `planer-vehicle-name`, `planer-cable-name`, `bin/planer-vp42-selftest.php`, Planstatus.
- Tun: Fahrzeug, Schiff, Infrastruktur, Kabel, Rohr zeichnen und speichern. Maße. Bibliothek.
- Nicht: keine Fuhrpark-Buchung. Keine Leitungsberechnung über den Plan hinaus.
- Abnahme: je Typ ein Objekt speichern und laden.
- Selftest: `php bin/planer-vp42-selftest.php`

### VP43 — Connector-Kern

- Start: VP42 `[x]`.
- Lesen: Plan, Store, `src/Department/DepartmentAccess.php`, autoload.
- Ändern: `src/Planner/PlannerConnector.php` neu, autoload, Store, View, `index.php`, Locale, Hilfe `planer-connector-ref`, `bin/planer-vp43-selftest.php`, Planstatus.
- Tun: Verknüpfung setzen und lösen. Fläche kennt nur `module`, `entity`, `record_id`. Prüfung: Datensatz existiert in **dieser** Instanz-DB. Unbekannt = Ablehnung. Grafik kennt kein Konto.
- Nicht: kein Schreiben in Stamm-Tabellen.
- Abnahme: gültige Kennung hält. Ungültige fällt. Stammzeile unverändert.
- Selftest: `php bin/planer-vp43-selftest.php`

### VP44 — Artikel

- Start: VP43 `[x]`.
- Lesen: Plan, `src/Planner/PlannerConnector.php`, `views/modules/planer.php`, Locale. Connector liest `dg_calendar_articles` und die Maß-Eigenschaften.
- Ändern: Connector, View, Locale, `bin/planer-vp44-selftest.php`, Planstatus.
- Tun: Objekt auf Artikel zeigen. Maße `laenge_mm` `breite_mm` `hoehe_mm` nur lesen und mit Planmaß vergleichen. Abweichung anzeigen. Variante lesen.
- Nicht: Artikelmaß nicht überschreiben.
- Abnahme: Verknüpfung. Vergleich. Artikelzeile unverändert.
- Selftest: `php bin/planer-vp44-selftest.php`

### VP45 — Anlage und Arbeitsplatz

- Start: VP44 `[x]`.
- Lesen: Plan, Connector, View, Locale.
- Ändern: Connector, View, Locale, `bin/planer-vp45-selftest.php`, Planstatus.
- Tun: Maschine auf `dg_fixed_assets` oder `dg_work_centers` oder `dg_team_assets`. `space_m2` und Planfläche vergleichen. `kw` und Wartungsfelder nur lesen.
- Nicht: keine AfA. `space_m2` bleibt.
- Abnahme: Verknüpfung. Vergleich. Anlage unverändert.
- Selftest: `php bin/planer-vp45-selftest.php`

### VP46 — Lagerplatz

- Start: VP45 `[x]`.
- Lesen: Plan, Connector, View, Locale.
- Ändern: Connector, View, Locale, `bin/planer-vp46-selftest.php`, Planstatus.
- Tun: Planplatz auf `dg_stock_places`. Belegung nur lesen. Artikelmaß gegen Platzmaß.
- Nicht: keine Einlagerung. Keine Inventur.
- Abnahme: Verknüpfung. Belegung gelesen. Bestand unverändert.
- Selftest: `php bin/planer-vp46-selftest.php`

### VP47 — Buchhaltung lesen

- Start: VP46 `[x]`.
- Lesen: Plan, Connector, View, Locale.
- Ändern: Connector, View, Locale, `bin/planer-vp47-selftest.php`, Planstatus.
- Tun: optionale Referenz auf `dg_chart_accounts` oder `dg_vouchers`. Anzeige Nummer und Name. Kosten der Anlage nur lesen.
- Nicht: keine Buchung. Kein Belegstatus. Keine Umsatzsteuer-Rechnung.
- Abnahme: Referenz. Konto und Beleg unverändert. Ohne Buchhaltungsrecht keine Beträge, nur Hinweis kein Recht.
- Selftest: `php bin/planer-vp47-selftest.php`

### VP48 — Kontakt und Auftrag

- Start: VP47 `[x]`.
- Lesen: Plan, Connector, View, Locale.
- Ändern: Connector, View, Locale, `bin/planer-vp48-selftest.php`, Planstatus.
- Tun: Plan oder Objekt auf `dg_contacts` oder `dg_order_jobs`. Name lesen.
- Nicht: kein Kundenlogin. Keine öffentliche Planseite.
- Abnahme: Verknüpfung. Kontakt und Auftrag unverändert.
- Selftest: `php bin/planer-vp48-selftest.php`

### VP49 — Einkauf Verkauf Produktion

- Start: VP48 `[x]`.
- Lesen: Plan, Connector, View, Locale.
- Ändern: Connector, View, Locale, `bin/planer-vp49-selftest.php`, Planstatus.
- Tun: lesen `dg_article_purchase_sources`, Beleg mit Verkaufsbezug nur Nummer, `dg_production_lines` und Stationen. Anzeige am verknüpften Objekt. Layout speichern bleibt Plan.
- Nicht: keine Bestellung. Kein Produktionsauftrag. Kein MES.
- Abnahme: Lesen. Stamm unverändert.
- Selftest: `php bin/planer-vp49-selftest.php`

### VP50 — JSON

- Start: VP49 `[x]`.
- Lesen: Plan, Store, Import, Export, `index.php`.
- Ändern: Import, Export, `index.php`, View, Locale, `bin/planer-vp50-selftest.php`, Planstatus.
- Tun: natives JSON mit `schema_version`. Import legt neuen Plan an. Export gibt denselben Stand.
- Nicht: kein Überschreiben eines fremden Plans ohne `full`.
- Abnahme: Rundweg. Ungültiges Schema abgelehnt.
- Selftest: `php bin/planer-vp50-selftest.php`

### VP51 — SVG PNG PDF

- Start: VP50 `[x]`.
- Lesen: Plan, Export, `src/Accounting/VoucherDocumentPdfService.php` nur als Dompdf-Muster, View, Locale.
- Ändern: Export, `index.php`, View, Locale, `bin/planer-vp51-selftest.php`, Planstatus.
- Tun: SVG der 2D-Fläche. PNG. PDF über Dompdf. Nur mit Planer-Recht. Gebäudeplan aus VP33 als PDF.
- Nicht: keine neue PDF-Bibliothek.
- Abnahme: drei Dateien. Ohne Recht kein Export.
- Selftest: `php bin/planer-vp51-selftest.php`

### VP52 — DXF

- Start: VP51 `[x]`.
- Lesen: Plan, Import, Export, Store.
- Ändern: Import, Export, `index.php`, View, Locale, `docs/testdata/planer/sample.dxf` neu, `bin/planer-vp52-selftest.php`, Planstatus.
- Tun: DXF lesen und schreiben für LINE, CIRCLE, ARC, LWPOLYLINE, TEXT. Echte Elemente. Kein Bild.
- Nicht: kein vollständiges CAD aller DXF-Typen. Unbekanntes Element: Meldung, Rest laden.
- Abnahme: Rundweg der genannten Elemente. Kaputte Datei abgelehnt.
- Selftest: `php bin/planer-vp52-selftest.php`

### VP53 — IFC

- Start: VP52 `[x]`.
- Lesen: Plan, Import, Export, `planer-3d.js`, Vendor.
- Ändern: `assets/js/vendor/web-ifc/` unverändert plus Lizenz, Import, Export, `index.php`, Testdatei `docs/testdata/planer/sample.ifc`, `bin/planer-vp53-selftest.php`, Planstatus.
- Tun: IFC lesen: Wand, Tür, Fenster, Raum soweit die Datei sie trägt. IFC schreiben derselben Typen. Unterstützte Typen in der Oberfläche nennen.
- Nicht: MPL-Dateien nicht ändern. Kein Cloud-BIM.
- Abnahme: Testdatei lädt. Export ist IFC-Text mit Kopf `ISO-10303-21`. Lizenztext liegt.
- Selftest: `php bin/planer-vp53-selftest.php`

### VP54 — STEP

- Start: VP53 `[x]`.
- Lesen: Plan, Import, Export.
- Ändern: Import, Export, Testdatei `docs/testdata/planer/sample.stp`, `bin/planer-vp54-selftest.php`, Planstatus.
- Tun: STEP lesen: Kopf und einfache Flächen oder Netz, soweit die eigene Lesung reicht. Schreiben eines STEP mit den Planquadern. Unlesbarer Teil: Meldung.
- Nicht: kein OpenCascade. Kein stilles Weglassen ohne Meldung.
- Abnahme: Quader-Rundweg. Unlesbare Datei mit Meldung, kein Planinhalt zerstört.
- Selftest: `php bin/planer-vp54-selftest.php`

### VP55 — Import hart

- Start: VP54 `[x]`.
- Lesen: Plan, Import, Asset-Storage.
- Ändern: Import, Asset-Storage, `bin/planer-vp55-selftest.php`, Planstatus.
- Tun: Typ, Größe, Inhalt prüfen. Pfad ohne `..`. Abbruch ohne Teilplan.
- Nicht: kein Ausführen von Inhalt.
- Abnahme: falscher Typ, zu groß, kaputt: kein Schreiben.
- Selftest: `php bin/planer-vp55-selftest.php`

### VP56 — Instanz und Standalone

- Start: VP55 `[x]`.
- Lesen: Plan, `src/Planner/PlannerStore.php`.
- Ändern: Store, `bin/planer-vp56-selftest.php`, Planstatus.
- Tun: jede Abfrage nur über die DB dieser Instanz. Keine Workspace-Tabelle. Selftest zeigt: Planer braucht keinen zweiten Login. Standalone ist dieselbe Instanz mit Schalter an.
- Nicht: kein Abo. Kein Stripe. Keine zweite Benutzerverwaltung.
- Abnahme: SQL ohne fremden DB-Namen. Widerspruch Abo bleibt im Planabschnitt.
- Selftest: `php bin/planer-vp56-selftest.php`

### VP57 — API und Takt

- Start: VP56 `[x]`.
- Lesen: Plan, Store, `index.php`, `src/Csrf.php`, `src/App.php`.
- Ändern: `src/Planner/PlannerApi.php` neu, autoload, `index.php`, `bin/planer-vp57-selftest.php`, Planstatus.
- Tun: JSON laden und speichern mit Session. CSRF bei POST. Ohne Recht Antwort 403. Takt: höchstens 60 Schreibaufrufe je Benutzer und Minute, danach Ablehnung.
- Nicht: kein öffentlicher Schlüssel. Kein CORS für fremde Herkunft.
- Abnahme: ohne Session kein JSON. Takt greift.
- Selftest: `php bin/planer-vp57-selftest.php`

### VP58 — Webhook

- Start: VP57 `[x]`.
- Lesen: Plan, `PlannerSettings.php`, View Tab, Locale.
- Ändern: Settings, Tab, `index.php`, Locale, Hilfe `einstellungen-planer-webhook-url`, `bin/planer-vp58-selftest.php`, Planstatus.
- Tun: optionale HTTPS-URL der Instanz. Ereignis Speichern sendet Plan-`id` und Zeit. Leere URL: kein Versand. Fehler der Gegenstelle ändert den Plan nicht.
- Nicht: kein fremder Webhook-Anbieter. Kein HTTP ohne TLS außer `127.0.0.1` im Selftest.
- Abnahme: URL speichern. Selftest ohne Netz oder mit lokalem Empfänger.
- Selftest: `php bin/planer-vp58-selftest.php`

### VP59 — Erweiterung und Audit

- Start: VP58 `[x]`.
- Lesen: Plan, Store, Tab, `database/migrations/042_security_log.sql`.
- Ändern: `src/Planner/PlannerPlugin.php` neu, autoload, Store, Tab, Locale, Hilfe `einstellungen-planer-plugin`, `bin/planer-vp59-selftest.php`, Planstatus.
- Tun: Manifest lesen: Kennung, Version, Typen, Werkzeuge, Eigenschaften, Lizenz. JS nur aus dem Manifest-Ordner. PHP im Ordner wird nicht ausgeführt. Jedes Speichern, Löschen, Export, Verknüpfen schreibt `dg_audit_log`.
- Nicht: kein Marktplatz. Kein `eval`.
- Abnahme: gültiges Manifest lädt einen Typ. PHP-Datei wird ignoriert. Audit-Zeile da.
- Selftest: `php bin/planer-vp59-selftest.php`

### VP60 — Sicherheit

- Start: VP59 `[x]`.
- Lesen: Plan, Store, Asset-Storage, Connector, `index.php`.
- Ändern: Store, Asset-Storage, Connector, `index.php`, `bin/planer-vp60-selftest.php`, Planstatus.
- Tun: fremde `plan_id` dieser Instanz ohne Recht: zu. Objekt-`id` eines anderen Plans: Ablehnung. Text escaped in der View. Upload ohne ausführbare Endung. Export nur mit Recht. Verknüpfung nur existierender Satz dieser DB.
- Nicht: keine fremde Instanz-DB.
- Abnahme: die Fälle im Selftest.
- Selftest: `php bin/planer-vp60-selftest.php`

### VP61 — Lizenzinventar

- Start: VP60 `[x]`.
- Lesen: Plan, `assets/js/vendor/`, `composer.json`, `composer.lock`.
- Ändern: `docs/PLANER-LIZENZEN.md` neu, `bin/planer-vp61-selftest.php`, Planstatus.
- Tun: Konva MIT, Three.js MIT, web-ifc MPL-2.0, Dompdf laut Composer, eigener Kern. Version, Quelle, unverändert oder geändert. Hinweis: keine Rechtsberatung.
- Nicht: keine neue Bibliothek.
- Abnahme: Datei nennt jede Vendor-Datei des Planers. Selftest prüft Lizenztexte neben den Dateien.
- Selftest: `php bin/planer-vp61-selftest.php`

### VP62 — Hilfe vollständig

- Start: VP61 `[x]`.
- Lesen: Plan, `src/Help/HelpCatalog.php`, `views/modules/planer.php`, `views/settings/tab-planer.php`, vorhandene Planer-Hilfen.
- Ändern: fehlende Hilfe-Dateien, View nur Tasten, `bin/planer-vp62-selftest.php`, Planstatus.
- Tun: jedes sichtbare Planer-Feld hat Eintrag und Taste. Liste der Kennungen im Selftest gegen die View.
- Nicht: kein zweiter Hilfe-Weg. Keine Hilfe für reine Tasten ohne Feld.
- Abnahme: Selftest findet jede Kennung de und en. Guard grün.
- Selftest: `php bin/planer-vp62-selftest.php`

### VP63 — Closeout

- Start: VP62 `[x]`.
- Lesen: Plan, `docs/TODOS.md`.
- Ändern: `docs/PLANER-HANDBUCH.md` neu, Planstatus, `docs/TODOS.md` nur wenn ein eigener Auftrag den Backlog nachzieht, `bin/planer-vp63-selftest.php` neu.
- Tun: Handbuch in kurzen Sätzen. Smoke-Liste bleibt die Abnahme für den Menschen. Haken. Selftest prüft, dass VP0–VP62 `[x]` sind und das Handbuch die Kernwege nennt.
- Nicht: kein neues Fach-PHP. Kein Ausrollen ohne Auftrag. Kein Browser durch den Agenten.
- Abnahme: VP0–VP62 `[x]`. Handbuch da. Smoke-Liste vollständig.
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
