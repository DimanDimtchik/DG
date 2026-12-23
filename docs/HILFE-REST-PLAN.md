# Hilfe — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.
> Ziel: Im Menü neben Einstellungen steht **Hilfe**. Die Hauptseite hat ein Suchfeld und die Liste aller Einträge. Die Detailansicht zeigt die Einzelheiten eines Feldes.
> Daneben steht in diesem Plan der Git-Umbau: Hauptstrang `master`, Ast `dev`, kurzer Branch von `dev`, Live-Code und Dev-Code getrennt.
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md) · Guard `php bin/ui-form-spacing-selftest.php`.
> Videos bleiben die Akademie-Clips nach [`akademie/VIDEO-REGELN.md`](akademie/VIDEO-REGELN.md).
> **Nicht** diese Serie: Vorankündigung nach dem Login · phpDocumentor · neue Suche mit eigenem Dienst · ComfyUI · Hilfe für Kundenkonten.

Stand: **2026-12-23** — **KH0 ✅** Plan · **KH1 ✅** Menü · **KH2 ✅** Katalog, Liste, Suche · **KH3 ✅** Detailansicht · **KH4 ✅** alle Felder der CRM-Masken · **KH5 ✅** Akademie-Links · **KH6 ✅** Browser auf Dev · **KG1 ✅** Regeln · **KG2 ✅** Branch `dev` · **KG3 ✅** Upload getrennt · **KG4 ✅** Dev-Instanz liest den Dev-Baum · **KG5 ✅** Closeout. Der Git-Umbau ist erledigt. Letzte Migration auf diesem Stand: `196_team_asset_location.sql`. Die Hilfe-Seiten brauchen keine Migration.

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Eine ID** | Ein Chat baut nur die Mini-ID aus dem Prompt. |
| **Ganzen Plan lesen** | Ziel, Regeln, Entscheidungen, eigene ID. Andere IDs nicht bauen. |
| **Nur genannte Dateien** | Öffnen und ändern nur die Dateien der Mini-ID. |
| **Benannter Selftest** | Jede Hilfe-Code-ID nennt `php bin/hilfe-<id>-selftest.php`. UI zusätzlich den Guard. Git-IDs nennen die Prüfung in der Tabelle. |
| **Kein Vorgriff** | Keine Seite, kein Feld und kein Video einer späteren ID. |
| **Katalog als Datei** | Einträge liegen unter `locales/{sprache}/help/`. Keine Tabelle, kein Suchserver. |
| **Vorhandene Videos** | Die Detailansicht verlinkt Akademie-Module. Kein zweiter Player. |

Token: 🟢 Docs · 🟡 Seite, Katalog, Suche · 🔴 Browser auf Dev

Geld: keine neue Bibliothek, kein Cloud-Dienst, kein Extra-Upload außer dem späteren Shared-Core nach Freigabe.

---

## Fachziel

Ein angemeldeter CRM-Benutzer öffnet **Hilfe** im Abschnitt System, direkt bei **Einstellungen**. Die Hauptseite zeigt ein Suchfeld und alle Einträge. Die Suche filtert Label, Zweck und Bereich. Ein Treffer öffnet die Detailansicht.

Die Detailansicht zeigt:

| Angabe | Inhalt |
|--------|--------|
| Label | Wortlaut in der Maske |
| Feld | zum Beispiel Eingabe oder Auswahl |
| Typ | zum Beispiel Text |
| Muster | das Muster, oder der Satz dass keines geprüft wird |
| Validierung | die Prüfung, die das Programm wirklich ausführt |
| Zweck | klar, für Anwender ohne Fachkenntnis |
| Abhängigkeiten | Stellen im CRM, die den Wert benutzen |
| Pflegeort | Link zur Maske, auf der der Wert gespeichert wird |
| Videos | Akademie-Clips, die das Feld zeigen |

Fehlt eine Prüfung im Code, steht das so in der Doku. Die Doku erfindet keine Regel.

---

## Ist, bevor gebaut wird

| Stelle | Heute |
|--------|--------|
| Menü System | Nur **Einstellungen**, und nur wenn der Benutzer Einstellungen öffnen darf. |
| Hilfe | Keine Seite, kein Katalog. |
| Akademie | Kurse und Feldvideos, unter anderem die Kontaktfelder. |
| Umsatzsteueridentifikationsnummer | Nur ein Beispiel für ein Feld. Kontaktmaske: Textfeld `vat_id`. Firma: eigener Wert in den Einstellungen. Die Hilfe gilt für jedes Feld der CRM-Masken. |
| Letzte Anmeldung | Für diese Serie ohne Belang. |
| Git | Nur Branch `master`. Feature-Branch geht per Pull Request nach `master`. |
| Code auf dem Server | Ein Baum `/var/www/dg-crm/shared/`. Alle Instanzen, auch Dev `ganz-om.de`, lesen denselben Stand. |

`docs/` wird beim Shared-Core-Upload nicht mitkopiert. `locales/` schon. Der Katalog gehört deshalb nach `locales/`.

---

## Regeln

1. Nur die eine Mini-ID aus dem Prompt ausführen.
2. Reihenfolge **KH1 → KH2 → … → KH6**, danach **KG1 → KG2 → … → KG5**. Nicht springen.
3. Gleicher Produktcode für alle Instanzen. Nach dem Git-Umbau unterscheidet sich nur der freigegebene Stand. Kein Firmenname und kein Personenname im Katalog.
4. Sichtbare Texte über `UiLocale`, Deutsch und Englisch. Kein Plan-Code in der Oberfläche.
5. UI nur Katalog-Klassen. Suchfeld in `.dg-form` und `.dg-field`. Liste als `.dg-table`. Aktion als `.dg-button`.
6. **Hilfe** sehen alle CRM-Benutzer, auch wenn sie Einstellungen nicht öffnen dürfen. Kundenkonten sehen die Seite nicht.
7. Agent: Commit + PR, nicht mergen. Bis **KG4** geht der PR nach `master`. Danach geht der kurze Branch per PR nach `dev`.
8. Neue Klasse in `src/autoload.php` eintragen, und nur in der Mini-ID, die die Klasse anlegt.
9. Browser auf Dev erst in **KH6**. Dazwischen Selftest.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | Menüpunkt **Hilfe** im Abschnitt System, direkt vor **Einstellungen**. |
| E2 | Adresse der Liste: `/app?page=hilfe`. Detail: `/app?page=hilfe&eintrag=<id>`. |
| E3 | Ein Eintrag ist eine JSON-Datei. Deutsch unter `locales/de/help/`, Englisch unter `locales/en/help/`. Die `id` ist in beiden Sprachen gleich. |
| E4 | Die Suche läuft in PHP über die geladenen Einträge. Leere Suche zeigt die ganze Liste. |
| E5 | Pflegeort ist ein Link auf die bestehende CRM-Seite. Fehlt dem Benutzer der Zugriff auf diese Seite, bleibt der Link weg und der Ort steht als Text. |
| E6 | Ein Video erscheint nur, wenn das Akademie-Modul auf dieser Instanz eine Datei hat. Sonst steht der Clip-Name ohne toten Link. |
| E7 | **KH4** schreibt einen Eintrag für jedes sichtbare Feld der CRM-Masken, ohne Ausnahme. Die Umsatzsteueridentifikationsnummer war nur ein Beispiel. `php bin/hilfe-katalog-bauen.php` liest die Masken und schreibt die JSON-Dateien. |
| E8 | Ein späteres neues oder geändertes Feld bekommt seinen Eintrag in derselben Arbeit. Der vorhandene Bestand wird in **KH4** vollständig aufgenommen. |
| E9 | Hauptstrang ist `master`. Daneben läuft `dev`. Jede neue Idee oder jeder Plan bekommt einen kurzen Branch von `dev`. |
| E10 | Nach Implementierung und Test geht der Branch nach `dev`. Wenn `ganz-om.de` auf diesem `dev`-Stand stabil läuft, geht `dev` nach `master`. Danach wird `master` zurück nach `dev` übernommen. |
| E11 | Alle Instanzen außer der Dev-Instanz lesen `master`. Nur `ganz-om.de` liest `dev`. Live-Code bleibt `/var/www/dg-crm/shared/`. Dev-Code liegt in `/var/www/dg-crm/dev/`. Die Instanz-Hülle `instances/ganz-om.de` bleibt Datenbank, Config und Speicher. |
| E12 | Bevor ein Branch nach `dev` geht, hat jedes neue oder geänderte Feld seinen Hilfe-Eintrag. Das veröffentlichte Video kommt von der fertigen Maske auf dem Dev-Stand. |
| E13 | Bis **KG4** den Server umstellt, gelten die heutigen Regeln: testen auf Dev, Merge nach `master`, Upload nach `shared/`. **KH1–KH6** und **KG1–KG3** laufen in dieser Übergangszeit. **KG1** schreibt den neuen Ablauf in die Regeln. |

### Eintrag, Mindestfelder

`id`, `label`, `bereich`, `feld`, `typ`, `muster`, `validierung`, `zweck`, `abhaengigkeiten` (Liste), `pflegeort_text`, `pflegeort_href`, `videos` (Liste aus Akademie-Slug und Titel).

---

## Mini-IDs

Status: `[ ]` offen · `[~]` angefangen · `[x]` erledigt

| ID | Aufgabe | Dateien | Prüfung | Status |
|----|---------|---------|---------|--------|
| KH0 | Plan | `docs/HILFE-REST-PLAN.md` | Plan liegt vor | [x] |
| KH1 | Menü **Hilfe** und leere Seite mit Überschrift | `src/Menu/MenuRegistry.php`, `views/layout/app.php`, `index.php`, `views/modules/hilfe.php`, `locales/de/*.json`, `locales/en/*.json`, `bin/hilfe-kh1-selftest.php` | Selftest + Guard | [x] |
| KH2 | Katalog lesen, Liste, Suche | `src/Help/HelpCatalog.php`, `src/autoload.php`, `views/modules/hilfe.php`, `index.php`, `bin/hilfe-kh2-selftest.php` | Selftest + Guard | [x] |
| KH3 | Detailansicht mit allen Angaben aus dem Fachziel | `src/Help/HelpCatalog.php`, `views/modules/hilfe-detail.php`, `views/modules/hilfe.php`, `index.php`, `bin/hilfe-kh3-selftest.php` | Selftest + Guard | [x] |
| KH4 | Ein Eintrag je sichtbarem Feld der CRM-Masken, Prüfung aus der Maske | `src/Help/HelpFieldScanner.php`, `src/autoload.php`, `bin/hilfe-katalog-bauen.php`, `locales/de/help/*.json`, `locales/en/help/*.json`, `bin/hilfe-kh4-selftest.php` | Selftest vergleicht Scanner und Katalog | [x] |
| KH5 | Akademie-Links an den Einträgen, nur vorhandene Clips | `locales/de/help/*.json`, `locales/en/help/*.json`, `src/Help/HelpCatalog.php`, `bin/hilfe-kh5-selftest.php` | Selftest | [x] |
| KH6 | Browser auf Dev: Menü, Suche, Liste, Detail, Pflegeort | Befund der Probe: Clip ohne Kurs öffnen, unlesbare Listenlabels | Probe auf `ganz-om.de` + `php bin/hilfe-kh6-selftest.php` | [x] |

**Chat-Prompt:** `Nur Mini-ID KH1 laut docs/HILFE-REST-PLAN.md. Keine anderen Dateien außer den genannten. Am Ende Selftest nennen.`

KH2 legt noch keine Feldeinträge an. Die Liste darf leer sein und sagt dann, dass noch keine Einträge da sind.

KH4 nimmt jedes sichtbare Feld der CRM-Masken auf, auch Felder, deren Name erst im Code entsteht. Label, Typ und Prüfung kommen aus der Maske. Fehlt eine Prüfung, steht das im Eintrag. Der Pflegeort ist die Seite, auf der das Feld steht.

**KH6 Dev 2026-12-23:** Shared Core hochgeladen. Menü Hilfe vor Einstellungen, Suche, Liste, Detail und Pflegeort geprüft, Administrator und Mitarbeiter. Befund: vorhandene Clips ohne Kurs waren nur Text. Sie öffnen jetzt die Akademie-Ansicht Clip. Unlesbare Listenlabels und interne Bereichsnamen wurden im Katalog nachgezogen. Probe-Benutzer `hilfe-kh6-admin` und `hilfe-kh6-ma` liegen auf der Dev-Instanz.

---

## Git-Umbau

Heute gibt es nur `master`. Ein Upload zum Testen auf `ganz-om.de` ändert denselben Code, den die anderen Instanzen lesen. Der Umbau trennt den freigegebenen Stand vom Dev-Stand.

```text
kurzer Branch  →  dev  →  master
                     ↑        │
                     └────────┘  nach dem Live-Gang master zurück nach dev
```

| ID | Aufgabe | Dateien | Prüfung | Status |
|----|---------|---------|---------|--------|
| KG1 | Regeln: `master`, `dev`, kurzer Branch von `dev`, Rückführung nach dem Live-Gang | `AGENTS.md`, `docs/TODOS.md`, `docs/HILFE-REST-PLAN.md` | Regeln nennen den neuen Ablauf. Noch kein Server-Schnitt. | [x] |
| KG2 | Branch `dev` von `master` anlegen und nach `origin` schieben | kein Produktcode | `origin/dev` zeigt auf denselben Stand wie `master` beim Anlegen | [x] |
| KG3 | Upload trennen: `shared/` bleibt `master`, Dev-Baum wird `dev` | `bin/*-shared-core.sh`, `bin/*-shared-core.bat`, `docs/CLOUD-AGENT-ACCESS.md` | Skript schreibt `master` nur nach `shared/`. Dev-Upload schreibt nur nach `/var/www/dg-crm/dev/`. | [x] |
| KG4 | Dev-Instanz liest den Dev-Baum. Live-Instanzen lesen weiter `shared/` | Server: nginx, `DG_SHARED_ROOT`, Cron von `ganz-om.de`. Ops-Notiz in `docs/CLOUD-AGENT-ACCESS.md` | `ganz-om.de` liefert den `dev`-Stand. Eine Live-Instanz liefert weiter `master`. | [x] |
| KG5 | Closeout: `dev` nach `master`, danach `master` zurück nach `dev`. Plan und `TODOS.md` abhaken | `docs/HILFE-REST-PLAN.md`, `docs/TODOS.md` | Beide Branches stehen. Plan nennt den Umbau erledigt. | [x] |

**Chat-Prompt Git:** `Nur Mini-ID KG1 laut docs/HILFE-REST-PLAN.md. Keine anderen Dateien außer den genannten.`

KG1 ändert die Arbeitsregeln. KG2 legt nur den Branch an. KG3 ändert die Upload-Skripte. KG4 stellt den Server um und braucht die Freigabe für diesen einen Host. KG5 schließt den Umbau: Plan und `TODOS.md` haken die Serie ab.

**KG1 2026-12-23:** `AGENTS.md` und `docs/TODOS.md` nennen den Ablauf `master`, `dev`, kurzer Branch von `dev` und die Rückführung nach dem Live-Gang. Bis **KG4** bleibt der Server unverändert: ein Baum `shared/`, Merge nach `master`.

**KG2 2026-12-23:** `origin/dev` zeigt auf denselben Stand wie `master` beim Anlegen (`b96338ea`, Merge von KG1). Kein Produktcode.

**KG3 2026-12-23:** `bin/*-shared-core.sh` schreibt `master` nur nach `/var/www/dg-crm/shared/`. `--dev` schreibt `dev` nur nach `/var/www/dg-crm/dev/`. Anderer Branch oder schmutziger Arbeitsbaum wird abgelehnt. Bis **KG4** liest `ganz-om.de` weiter `shared/`.

**KG4 2026-12-23:** `ganz-om.de` liest `/var/www/dg-crm/dev/`. nginx, `DG_SHARED_ROOT` und der Instanz-Stub zeigen auf den Dev-Baum. Für diese Instanz gibt es keinen eigenen System-Cron. `dg.ganz-om.de` und `ganz-soft.de` lesen weiter `/var/www/dg-crm/shared/`. Vor dem Schnitt lag `origin/dev` noch auf dem KG1-Stand; der Branch wurde auf den damaligen `master` (`c7e10a30`) vorgespult, damit Dev nach dem Schnitt denselben Produktstand behält.

**KG5 2026-12-23:** Plan und `TODOS.md` haken den Umbau ab. Der Closeout liegt auf `origin/dev` (`86f616d9`, PR #349). `origin/master` steht auf `795558f9` (KG4), bis der stabile Dev-Stand nach `master` geht. Danach wird `master` zurück nach `dev` übernommen. `ganz-om.de` antwortet mit `/login` 200 und liest den Dev-Baum. `dg.ganz-om.de`, `ganz-soft.de` und `kontur-cosmetics.de` antworten mit `/login` 200 und lesen weiter `/var/www/dg-crm/shared/`. Der Git-Umbau ist erledigt. Ab hier geht der kurze Branch nach `dev`.

Eine Migration darf zuerst nur die Dev-Datenbank ändern. Gleicher Produktcode bleibt die Regel. Der Unterschied ist der Git-Stand, kein Sondercode pro Domain.

---

## Später, eigene Serie

Vorankündigung nach dem Login und Feldhilfe direkt an der Maske stehen in [`VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md`](VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md). **HV0–HV2 ✅** · **VA1–VA4 ✅** · **FH1–FH6 ✅**. Die Serie ist erledigt.
