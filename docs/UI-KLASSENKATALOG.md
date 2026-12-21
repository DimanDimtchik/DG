# CRM UI — Klassenkatalog (verbindlich)

> Stand: **2026-10-30** · Quelle: **`assets/css/dg.css`** (eine Datei, Design System)  
> Verankert: [`AGENTS.md`](../AGENTS.md) §7 · `.cursor/rules/00-dg-regeln.mdc` · Guard `bin/ui-form-spacing-selftest.php`  
> Form-Detail (historisch): [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md) → zeigt hierher  

**Ziel:** Ein Katalog für **alle** wiederkehrenden UI-Bausteine (nicht nur `<form>`).  
Cloud-/Lokal-Agenten erfinden **keine** parallelen Klassen pro Seite.

---

## 0. Architektur (kurz)

| Schicht | Was | Beispiel |
|---------|-----|----------|
| Tokens | `:root` Variablen | `--dg-space-*`, `--dg-primary`, `--dg-control-h` |
| Kern-Primitives | überall gleich | `.dg-button`, `.dg-table`, `.dg-panel`, `.dg-form` |
| Layout-Shell | App-Rahmen | `.dg-sidebar`, `.dg-adminbar`, `.dg-wrap` |
| Feature-Zusätze | nur echte Sonder-UI | `.dg-lager…`, `.dg-akademie…` — **kein** Ersatz für Kern-Buttons/Tabellen |

Es gibt **keine** tausend CSS-Dateien pro Seite. Es gibt **eine** Quelle `dg.css` mit ~880 `.dg-*`-Klassen; neu schreiben nur, was der Katalog nicht abdeckt — und dann den Katalog nachziehen.

**Auslieferung (ohne Split):** `bin/minify-dg-css.sh` erzeugt `assets/css/dg.app.min.css`.  
`Asset::crmStylesheetUrl()` liefert die Min-Datei, wenn sie aktuell ist.  
`assets/css/dg.min.css` = **nur** Offline-Stub (nicht die App). Debug: `DG_CSS_SOURCE=1`.

---

## 1. Tokens (nie hardcoden)

| Token | Bedeutung |
|-------|-----------|
| `--dg-space-1` … `--dg-space-5` | 4 / 8 / 12 / 16 / 24 px |
| `--dg-control-h` / `--dg-control-h-sm` | 40px / 32px Kontrollhöhe |
| `--dg-primary` (+ hover, focus-ring) | Marken-/Aktionsfarbe (Theme) |
| `--dg-border`, `--dg-surface`, `--dg-text*` | Flächen/Text |
| `--dg-radius-sm`, `--dg-font`, `--dg-transition` | Form/Typo |

### Utilities statt Inline-Spacing

| Statt Inline … | Klasse |
|----------------|--------|
| `margin-top: 0.5rem` / `8px` | `.dg-mt-2` |
| `margin-top: 0.75rem` / `12px` | `.dg-mt-3` |
| `margin-top: 1rem` / `16px` | `.dg-mt-4` |
| `margin-top: 1.5rem` / `24px` | `.dg-mt-5` |
| analog unten | `.dg-mb-2` … `.dg-mb-5` |
| mehrere Blöcke untereinander | `.dg-stack` (+ `--tight` / `--loose`) |
| Gap in Flex/Grid | `.dg-gap-*` (wo im CSS vorhanden) |

**Nicht:** `style="margin…"`, `style="padding…"`, `style="display:flex;gap…"` für Standard-Form-/Panel-Abstände.  
**Nicht in diesem Katalog erzwingen:** `views/print/*` und E-Mail-HTML — eigenes Layout; Scan-Fails dort nur mit ausdrücklicher Mini-ID anfassen (siehe [`UI-CSS-REST-PLAN.md`](UI-CSS-REST-PLAN.md)).

---

## 2. Seite / Layout

| Element | Klasse | Pflicht |
|---------|--------|---------|
| Seitenrahmen | `.dg-wrap` | ja (Modul-Inhalt) |
| Titelzeile | `.dg-page-header` (+ `--toolbar`) | ja bei Modulköpfen |
| H1 | `.dg-page-title` | ja |
| Lead-Text | `.dg-lead` | empfohlen |
| Toolbar rechts | `.dg-toolbar` / `.dg-page-header__actions` | bei Aktionen im Header |
| Unterüberschrift | `.dg-subsection-title` | in Panels |
| Zurück-Nav | `.dg-back-nav` + `.dg-button--back` | Listen←Detail |

**Nicht:** eigene `h1 { … }` oder Seiten-Wrapper-Klassen statt `.dg-wrap`.

---

## 3. Flächen

| Element | Klasse | Wann |
|---------|--------|------|
| Karte / Block | `.dg-panel` | Standard-Inhalt |
| Varianten | `--compact` `--muted` `--nested` `--notice` `--danger` `--wide` | nur bei Bedarf |
| Panel-Toolbar | `.dg-panel__toolbar` | Aktionen im Panel-Kopf |
| Grid-Kacheln | `.dg-grid` | Dashboard-ähnliche Raster |
| Karte (selten) | `.dg-card` | nur wo Panel nicht passt |

---

## 4. Typografie / Hinweise

| Element | Klasse |
|---------|--------|
| Gedämpfter Text | `.dg-muted` |
| Flash / Alert | `.dg-flash` + `--success` `--error` `--warning` `--info` |
| Badge / Status | `.dg-badge` + `--ok` `--pending` `--error` `--muted` `--accent` |
| Definitionsliste | `.dg-dl` / `--compact` |
| Feldhinweis | `.dg-field-hint` (+ `--warn` `--error`) |
| Aufzählung | `.dg-list` |

---

## 5. Links (`<a>`) — Entscheidungsbaum

| Absicht | Markup | Nicht |
|---------|--------|-------|
| **Aktion** (Bearbeiten, Öffnen, Speichern-Optik, Toolbar) | `<a class="dg-button …">` bzw. `--small` / `--primary` / `--ghost` | nackter Textlink neben Buttons |
| **Tabellen-Aktion** | `.dg-button.dg-button--small` in `.dg-table__actions` → `.dg-table__actions-group` | nacktes `<a>Bearbeiten</a>` |
| **Sidebar-Nav** | `.dg-sidebar__link` (Layout, nicht Inhalt) | `.dg-button` in der Sidebar |
| **Fließtext-Link** (Doku, externe URL im Absatz) | normales `<a href>` im Content | als Button stylen |
| **Button der wie Link aussieht** (selten, z. B. Inline-Aktion ohne Navigation) | `button.dg-linklike` / `.dg-link-button` | neue „link-button“-Klasse erfinden |

**Regel:** Steht die Aktion in einer Aktionszeile oder Tabellenzelle neben anderen Controls → **immer** `.dg-button*`, nie nackter Link.

---

## 6. Buttons (`button` / aktives `a`)

| Variante | Klasse | Rolle |
|----------|--------|-------|
| Standard / sekundär | `.dg-button` | Abbrechen, neutrale Aktion |
| Hauptaktion | `.dg-button--primary` | Speichern, Anlegen, Import |
| Kompakt | `.dg-button--small` | Tabellen, dichte Toolbars |
| Ghost | `.dg-button--ghost` | sehr zurückhaltend |
| Gefahr | `.dg-button--danger` | Löschen / destruktiv |
| Warnung | `.dg-button--warning` | riskant, nicht destruktiv |
| Zurück | `.dg-button--back` | Navigation zurück |
| Volle Breite | `.dg-button--block` | seltene Vollbreiten-CTA |

**Algorithmus:** Erster `type="submit"` in `.dg-form-actions` / `.dg-btn-row` / `.dg-field--actions` ohne Variante erhält Primary-Look automatisch.

**Verboten:** neue Button-Klassen, Inline-Farben, serverseitig „einmalig“ gestylte Buttons.

---

## 7. Formulare

| Baustein | Klasse |
|----------|--------|
| Form | `.dg-form` |
| Feldgrid | `.dg-form-grid` (+ `--compact`) |
| Feld | `label.dg-field` (+ `--wide` `--checkbox` `--actions`) |
| Checkbox-Zeile | `.dg-checkbox` / `.dg-field--checkbox` |
| Abschnitte | `.dg-form-section` (flex-Spalte + `gap` — auch für Checkbox-Stapel in fieldset) |
| Nur-Anzeige | `.dg-readonly` (Snapshot/Firmendaten in Formularen — kein zweites Input) |
| **Aktionszeile** | `.dg-form-actions` (+ `--split`) — **Pflicht** vor Submit |
| Inline-Filter | `.dg-btn-row` |
| Einzeilige Aktion in Toolbar/Zelle | `.dg-inline-form` (statt `style="display:inline"`) |
| Input schmal / mittel | `.dg-input--narrow` · `.dg-input--sm` · `.dg-input--mid` |
| Nur-GET-Filter neben Feld | `.dg-btn-row` / Stack, nicht nackter Button unter Textarea |

Abstand: Tokens / `.dg-stack` / Utilities `.dg-mt-*` `.dg-mb-*` — **kein** Ad-hoc `style="margin…"`.  
CSS-Fallback für nackte Buttons nach Grid/Feld existiert — ersetzt **nicht** `.dg-form-actions`.  
Offener Rest (tokenarm): [`UI-CSS-REST-PLAN.md`](UI-CSS-REST-PLAN.md).

---

## 8. Tabellen

| Baustein | Klasse |
|----------|--------|
| Wrapper | `.dg-table-wrap` |
| Tabelle | `.dg-table` (+ `--compact`) |
| Sortier-Link in `th` | `.dg-table__sort` (+ `.is-active`; `aria-sort` am `th`) |
| Aktionszelle | `.dg-table__actions` |
| Aktionsgruppe | `.dg-table__actions-group` |
| Leer / Zahl / Summe | `.dg-table__empty` / `__num` / `__total` |

**Verboten in Tabellen:** Mehrfeld-`<form>` / File-Upload in Zellen (führt zu verschmolzenen Buttons). Status/Download in der Zeile; Upload als eigenes `.dg-form` unter der Tabelle. Panels: `.dg-stack`.

`th`/`td.dg-table__num` ist global rechtsbündig (`tabular-nums`, einzeilig). Jede `.dg-table` steht in `.dg-table-wrap`. Druckansichten behalten ihr eigenes `num`.

Alle Zellen-Aktionen = Small-Buttons in `__actions-group`. Kein Mix Link+Button in derselben `td`.

PHP-Helfer: `TableSort` (GET `sort`/`dir`, Whitelist, Natural-Compare) · `CrmDataTable` (Header + Zellen + Actions).

---

## 8b. App-Screen / Abschnitte (Listen-Shell)

Einheitliche `/app?page=*`-Listen wie WordPress-Beiträge: Beschreibung in PHP, Renderer setzt Katalog-Klassen.

| PHP | Aufgabe |
|-----|---------|
| `CrmAppScreen` | Seite: Titel, Lead, Toolbar, Abschnitte |
| `CrmAppSection` | Abschnitt: id, Titel, Count, open, Body (callable/Partial) |
| `CrmAppPageLayout` | Rendert `.dg-wrap` / `.dg-page-header` / Abschnitte |
| `CrmPageRegistry` | optionale Metadaten/Screen-Factory (Routing bleibt in `index.php`) |

| CSS-Abschnitt | Klasse |
|---------------|--------|
| Collapsible-Block | `.dg-collapsible-form` + `__summary` + `__body` |
| Summary-Titel | `.dg-subsection-title` auf dem `<summary>` |

**Akkordeon-Regel:** ab **2** erweiterbaren Abschnitten jedes in `.dg-collapsible-form`; bei genau **1** Abschnitt kein Akkordeon (nur Inhalt + ggf. Sortierung). Master-Formulare (Kontakt bearbeiten) nutzen weiter `.dg-form-accordion` — nicht die Listen-Shell.

Guard: `php bin/ui-app-screen-selftest.php`.

---

## 9. Navigation / Tabs

| Baustein | Klasse |
|----------|--------|
| Sidebar | `.dg-sidebar` + `__section` `__heading` `__toggle` `__chevron` `__list` `__link` `__icon` (Bereiche als Akkordeon: `__section--collapsible` / `.is-open`); Hinweis ohne Zähler: `__attention` (gelbes Quadrat) |
| Passwort-Feld | `.dg-password-field` + `__toggle` `__icon` (Anzeigen/Verbergen via `data-password-toggle`; `password-reveal.js` setzt das Auge an CRM-Passwortfeldern, PIN-Felder ausgenommen) |
| Admin-Leiste | `.dg-adminbar` (+ BEM-Kinder) |
| Unter-Tabs | `.dg-subtabs` / `__link` / `__group` |
| Pagination | `.dg-pagination` |

---

## 10. Feature-Klassen (erlaubt, aber begrenzt)

Erlaubt für **modulspezifische** Layouts (Kalender-Raster, Lager-Scan, Akademie-Karte, …), wenn:

1. Kern-Primitive (`button`/`table`/`form`/`panel`) **weiterhin** genutzt werden  
2. keine zweite Button-/Tabellen-Optik entsteht  
3. der Name `dg-<modul>-…` klar featurebezogen ist  

**Nicht erlaubt:** `.dg-lohn-button-special`, seitenlokales `<style>`, parallele `.btn`/`.button`-Systeme.

| Modul | Feature-Prefix | Beispiel |
|-------|----------------|----------|
| Registerkasse Bon | `.dg-cash-bon` | Sticky-Summen / Spalten ausblenden auf schmalen Screens (K10c) |
| Zeitplan | `.dg-gantt` | Zeitachse mit Balken und Marken. Filter und Tabelle bleiben Katalog-Primitive |

---

## 11. Checkliste vor Merge (jede UI-Änderung)

- [ ] Seite nutzt `.dg-wrap` / `.dg-page-title` / `.dg-panel` wo üblich  
- [ ] Aktionen = `.dg-button*` (Tabelle: `--small` + `__actions-group`)  
- [ ] Form-Submit in `.dg-form-actions`  
- [ ] Keine neuen globalen Button-/Link-Klassen  
- [ ] `php bin/ui-form-spacing-selftest.php` grün  

---

## 12. Guard / Allowlist

- Lohn-Views: **null** nackte Aktionslinks; Filterzeilen = `.dg-form.dg-btn-row` (kein Inline `display:flex`)  
- CRM-weit: **null** nackte Aktionslinks (`Bearbeiten`/`Anzeigen`/…); Allowlist in `bin/ui-form-spacing-selftest.php` aktuell **leer**  
- Link+Button-Mix in derselben `td`: **verboten**  
- Nackter Submit direkt nach Textarea: **verboten** (immer `.dg-form-actions`)  
- **Endnutzer-Sprache:** keine Plan-Codes in Views (`L7`, `L10`, `Gate G1`, `Stufe A/C`, `M1a` …) und keine Setting-Keys als Label (`payroll_fibu_live — …`). Keys bleiben nur in `name=`/Code.  
- Report-Scan: `php bin/ui-crm-scan.php` (zusätzliche Hinweiskategorien, z. B. Checkbox-Markup)  
- Katalog-Datei und Kernklassen in `dg.css` müssen existieren (Selftest)  
- **Print / E-Mail:** `views/print/*` und Mail-Templates sind **keine** Pflicht-Ziele für Spacing-/Checkbox-Wellen; Guard/Scan dort nur bei benannter Mini-ID (U0c).
