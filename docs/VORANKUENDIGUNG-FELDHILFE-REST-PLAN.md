# Vorankündigung und Feldhilfe — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.
> Ziel: Nach der Anmeldung sieht ein CRM-Benutzer jede noch ungelesene Vorankündigung, auch wenn mehrere Updates dazwischen lagen. An der Maske öffnet **Hilfe** am Feld denselben Eintrag wie die Hilfeseite.
> Vorläufer: [`HILFE-REST-PLAN.md`](HILFE-REST-PLAN.md) **KH0–KH6 ✅**. Katalog, Liste, Suche und Detailansicht bleiben.
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md) · Guard `php bin/ui-form-spacing-selftest.php`.
> Videos bleiben die Akademie-Clips. Die Feldhilfe verlinkt den vorhandenen Hilfe-Eintrag, keinen zweiten Player.
> **Nicht** diese Serie: phpDocumentor · neue Suche mit eigenem Dienst · ComfyUI · Hilfe für Kundenkonten · Vorankündigung in der Mitarbeiter-App · Git-Umbau.

Stand: **2026-12-23** — **HV0–HV2 ✅** · **VA1–VA4 ✅** · **FH1–FH6 ✅**. Die Serie ist erledigt. Letzte Migration auf diesem Stand: `197_user_notice_acks.sql`. Git: kurzer Branch von `dev`, Pull Request nach `dev`. Dev `ganz-om.de` liest `/var/www/dg-crm/dev/`.

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Eine ID** | Ein Chat baut nur die Mini-ID aus dem Prompt. |
| **Ganzen Plan lesen** | Ziel, Regeln, Entscheidungen, eigene ID. Andere IDs nicht bauen. |
| **Nur genannte Dateien** | Öffnen und ändern nur die Dateien der Mini-ID. |
| **Benannter Selftest** | Jede Code-ID nennt `php bin/hilfe-<id>-selftest.php`. UI zusätzlich den Guard. |
| **Kein Vorgriff** | Keine Seite, kein Feld und keine Bestätigung einer späteren ID. |
| **Katalog als Datei** | Vorankündigung und Feldhilfe liegen unter `locales/{sprache}/`. Keine Tabelle für die Texte, kein Suchserver. |
| **Vorhandene Hilfe** | Die Feldhilfe öffnet `/app?page=hilfe&eintrag=<id>`. Keine zweite Detailseite. |

Token: 🟢 Docs · 🟡 Katalog, Seite, ein Maskenblock · 🔴 alle CRM-Masken, Browser auf Dev

Geld: keine neue Bibliothek, kein Cloud-Dienst. Dev-Upload nach Freigabe mit `bin/*-shared-core.sh --dev`.

---

## Fachziel

### Vorankündigung

Ein Mitarbeiter meldet sich an. Liegt mindestens eine Vorankündigung vor, die dieses Konto noch nicht bestätigt hat, erscheint zuerst die Seite **Vorankündigung**. Sie zeigt jede ungelesene Meldung, die älteste zuerst. Wer mehrere Updates verpasst hat, sieht alle fehlenden Meldungen, nicht nur die letzte.

Jede Meldung zeigt Datum, Titel und Text. Ein optionaler Link öffnet die genannte CRM-Seite, wenn der Benutzer sie öffnen darf. Sonst bleibt der Link weg.

**Gelesen und weiter** bestätigt die gezeigten Meldungen für dieses Konto und führt zum Ziel, das nach der Anmeldung sonst gekommen wäre. Die nächste Anmeldung zeigt eine bestätigte Meldung nicht erneut. Eine neue Meldung erscheint bei der nächsten Anmeldung.

Ohne ungelesene Meldung bleibt der Weg nach der Anmeldung unverändert.

### Feldhilfe

An einem sichtbaren Feld der CRM-Maske steht die kleine Taste **Hilfe**. Sie öffnet die vorhandene Detailansicht dieses Feldes: Label, Feld, Typ, Muster, Validierung, Zweck, Abhängigkeiten, Pflegeort, Videos.

Der kurze Hinweis unter dem Feld bleibt, wo die Maske ihn schon zeigt. Die lange Erklärung steht in der Hilfe.

Die Detailansicht behält **Zurück zur Liste**. Kam der Aufruf von der Maske, steht zusätzlich der Rückweg zur Maske, wenn der Benutzer diese Maske öffnen darf.

---

## Ist, bevor gebaut wird

| Stelle | Heute |
|--------|--------|
| Hilfe | Menü **Hilfe**, Katalog unter `locales/de/help/` und `locales/en/help/`, 1579 Einträge je Sprache, davon 1555 mit Pflegeort im CRM und 24 auf Anmeldung, Registrierung, Passwort, Kontoaktivierung, Postfach-Passwort und Stempeluhr. |
| Feld an der Maske | Label und Eingabe. Einzelne Masken haben schon `.dg-field-hint`. Keine Taste **Hilfe** am Feld. |
| Hilfe-Kennung | `HelpFieldScanner` bildet sie aus Seite, optionalem Reiter und Feldname. `vat_id` auf der Kontaktmaske ist `kontakte-vat-id`. |
| Nach der Anmeldung | Passwort, Firmenwechsel und schon bestehende Sitzung führen über `InstallAuthGate::postAuthRedirect` zur Startseite oder zur offenen Einrichtung. Eine Vorankündigung gibt es nicht. |
| Letzte Anmeldung | `dg_users` speichert kein Anmeldedatum. `dg_login_attempts` dient der Sperre, nicht dem Lesestand. |
| Lesestand | Keine Tabelle, welche Meldung ein Konto bestätigt hat. |
| Kundenkonto | Darf sich am CRM anmelden, sieht **Hilfe** nicht. Start ist das Profil. |
| Support-Session | `AuthService::user()` liefert den Support-Benutzer. Die Bestätigung darf nicht am Mitarbeiterkonto der Instanz landen und nicht an einer Kennung ohne Zeile in `dg_users`. |

`docs/` wird beim Upload nicht mitkopiert. `locales/` schon. Die Texte der Vorankündigung gehören deshalb nach `locales/`.

---

## Regeln

1. Nur die eine Mini-ID aus dem Prompt ausführen.
2. Reihenfolge **VA1 → VA2 → VA3 → VA4**, danach **FH1 → FH2 → FH3 → FH4 → FH5 → FH6**, danach **HV1 → HV2**. Nicht springen.
3. Gleicher Produktcode für alle Instanzen. Kein Firmenname und kein Personenname in Vorankündigung, Katalog oder Oberfläche.
4. Sichtbare Texte über `UiLocale`, Deutsch und Englisch. Kein Plan-Code in der Oberfläche. Datum sichtbar über `DateDisplay`, Speicherung ISO.
5. UI nur Katalog-Klassen. Seite in `.dg-wrap` und `.dg-panel`. Liste als `.dg-list` oder `.dg-table`. Bestätigung in `.dg-form` und `.dg-form-actions`. Taste **Hilfe** als `.dg-button.dg-button--small`.
6. Vorankündigung und Feldhilfe sehen Mitarbeiter, Administrator und aktiver Mitarbeiter. Kundenkonten sehen beides nicht. Die öffentliche Anmeldung, die Stempeluhr und die Kundenmaske bleiben ohne Feldhilfe.
7. Agent: Commit + PR nach `dev`, nicht mergen. Dev-Upload erst nach Freigabe.
8. Neue Klasse in `src/autoload.php` eintragen, und nur in der Mini-ID, die die Klasse anlegt.
9. Migration erst in der Mini-ID, die sie nennt. Nummer = nächste freie auf `dev`. Eine Migration darf zuerst nur die Dev-Datenbank ändern.
10. Browser auf Dev erst in **HV1**. Dazwischen Selftest. Fehlende Testdaten auf Dev dürfen angelegt werden und werden danach mitgeteilt.
11. Ein späteres neues oder geändertes Feld behält seinen Hilfe-Eintrag und bekommt in derselben Arbeit die Taste **Hilfe** an der Maske.
12. Eine Vorankündigung schreibt die Arbeit, die die sichtbare Änderung ausliefert. Diese Serie legt den Weg an und eine erste Meldung für Feldhilfe und Vorankündigung selbst, sobald beide Wege stehen. **VA3** legt diese Meldung noch nicht an.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | Seite der Vorankündigung: `/app?page=vorankuendigung`. Kein Menüpunkt. Ohne ungelesene Meldung leitet die Seite auf die Startseite. |
| E2 | Eine Meldung ist eine JSON-Datei. Deutsch unter `locales/de/notice/`, Englisch unter `locales/en/notice/`. Die `id` ist in beiden Sprachen gleich und enthält nur Kleinbuchstaben, Ziffern und Bindestrich. |
| E3 | Pflichtfelder der Meldung: `id`, `datum` (ISO `JJJJ-MM-TT`), `titel`, `text`. Optional `ziel_text` und `ziel_href` auf eine bestehende CRM-Seite. |
| E4 | Ungelesen heißt: für dieses Benutzerkonto fehlt die Bestätigung dieser `id`. Das Alter der letzten Anmeldung spielt keine Rolle. Mehrere fehlende Bestätigungen erscheinen alle, sortiert nach `datum`, bei gleichem Datum nach `id`. |
| E5 | Bestätigt wird je Konto und Meldung in `dg_user_notice_acks`. Erneutes Bestätigen derselben Meldung ändert nichts. Das Audit schreibt `notice_ack` mit Benutzer und den Kennungen. |
| E6 | Nach erfolgreicher Anmeldung, nach Firmenwechsel mit automatischer Anmeldung und nach Kontoaktivierung gilt: gibt es ungelesene Meldungen und führt das Ziel ins CRM, kommt zuerst die Vorankündigung. Das bisherige Ziel bleibt in der Sitzung. Führt das Ziel in die offene Einrichtung, bleibt die Einrichtung zuerst. |
| E7 | Solange ungelesene Meldungen offen sind, führt ein Aufruf von `/app` wieder zur Vorankündigung. Abmelden bleibt möglich. |
| E8 | Support-Session zeigt ungelesene Meldungen, speichert aber keine Bestätigung. **Weiter** führt zum Ziel, die Meldung bleibt für das echte Konto ungelesen. |
| E9 | Kundenkonto sieht die Vorankündigung nicht und behält den bisherigen Weg zum Profil. |
| E10 | Die Taste **Hilfe** steht unmittelbar beim Feld, außerhalb von `label.dg-field`, damit der Klick das Feld nicht aktiviert. Sichtbar nur, wenn der Katalog die Kennung kennt und der Benutzer **Hilfe** öffnen darf. |
| E11 | Die Kennung bildet dieselbe Regel wie `HelpFieldScanner`: Seite, Reiter falls vorhanden, Feldname. **FH1** macht diese Regel am Katalog aufrufbar. Die Maske erfindet keine zweite Kennung. |
| E12 | Aufruf von der Maske: `/app?page=hilfe&eintrag=<id>&von=maske`. Der Rückweg ist der Pflegeort des Eintrags, und nur wenn der Benutzer ihn öffnen darf. Sonst bleibt **Zurück zur Liste**. |
| E13 | **FH2** setzt die Taste auf der Kontaktmaske. **FH3** auf den Einstellungen. **FH4** auf Formularen der Buchhaltung und Belege. **FH5** auf den übrigen CRM-Masken mit Katalogfeldern. Login, Stempeluhr und reine Kundenseiten gehören nicht dazu. |
| E14 | Ein vorhandener `.dg-field-hint` bleibt. Die Feldhilfe ersetzt ihn nicht und wiederholt nicht den ganzen Hilfe-Eintrag unter dem Feld. |
| E15 | Fehlt dem angemeldeten Benutzer das Recht auf die Zielseite einer Meldung, bleibt der Link weg und der Titel steht ohne toten Link. |

### Meldung, Mindestfelder

`id`, `datum`, `titel`, `text`. Optional `ziel_text`, `ziel_href`.

### Lesestand

Tabelle `dg_user_notice_acks`: `user_id`, `notice_id`, `acked_at`. Primärschlüssel Benutzer und Kennung. Fremdschlüssel auf `dg_users`, Löschen des Kontos löscht den Lesestand.

---

## Mini-IDs

Status: `[ ]` offen · `[~]` angefangen · `[x]` erledigt

| ID | Aufgabe | Dateien | Prüfung | Status |
|----|---------|---------|---------|--------|
| HV0 | Plan | `docs/VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md`, `docs/HILFE-REST-PLAN.md`, `docs/TODOS.md` | Plan liegt vor | [x] |
| VA1 | Meldungen lesen, Deutsch und Englisch, kaputte Datei überspringen | `src/Help/NoticeCatalog.php`, `src/autoload.php`, `bin/hilfe-va1-selftest.php` | Selftest | [x] |
| VA2 | Lesestand je Benutzer | `database/migrations/197_user_notice_acks.sql`, `src/Help/NoticeAckStore.php`, `src/autoload.php`, `bin/hilfe-va2-selftest.php` | Selftest. Nummer anpassen, falls `197` schon vergeben ist | [x] |
| VA3 | Seite nach der Anmeldung, alle ungelesenen Meldungen, Ziel danach | `views/modules/vorankuendigung.php`, `index.php`, `src/Auth/AuthService.php`, `src/Install/InstallAuthGate.php`, `locales/de/*.json`, `locales/en/*.json`, `bin/hilfe-va3-selftest.php` | Selftest + Guard. Noch keine erste Produktmeldung | [x] |
| VA4 | Bestätigen, Audit, Support ohne Speichern, Kundenkonto ohne Seite | `index.php`, `views/modules/vorankuendigung.php`, `src/Help/NoticeAckStore.php`, `src/Security/AuditLog.php` nur falls der Aufruf dort fehlt, `bin/hilfe-va4-selftest.php` | Selftest + Guard | [x] |
| FH1 | Kennung und Taste **Hilfe**, Rückweg von der Detailansicht | `src/Help/HelpCatalog.php`, `src/Help/HelpFieldScanner.php`, `views/partials/help-field.php`, `views/modules/hilfe-detail.php`, `index.php`, `locales/de/*.json`, `locales/en/*.json`, `bin/hilfe-fh1-selftest.php` | Selftest + Guard. Noch keine Maske außer der Probe im Selftest | [x] |
| FH2 | Taste an den 190 Feldern mit Pflegeort Kontakte | `views/modules/kontakte-form.php`, `views/modules/kontakte.php`, `views/partials/employee-data-field-inputs.php`, `views/partials/bank-account-card.php`, `views/partials/hr-personnel-events.php`, `views/partials/staff-access-invite.php`, `views/partials/employee-data-wage-assignments.php`, `views/partials/employment-contract-generate.php`, `views/partials/contact-company-employee-card.php`, `views/partials/employee-data-form.php`, `views/partials/contact-import-sonstiges-conflict.php`, `views/partials/contact-import-sonstiges-remap.php`, `views/partials/contact-import-sonstiges-identity.php`, `views/partials/contact-import-sonstiges-skipped.php`, `views/partials/contact-import-sonstiges-staff.php`, `views/partials/contact-import-soft-match.php`, `views/partials/contact-signature-history.php`, `bin/hilfe-fh2-selftest.php` | Selftest + Guard | [x] |
| FH3 | Taste an den Feldern der Einstellungen | `views/settings/tab-*.php`, `views/settings/partials/` nur bei Katalogfeldern, `bin/hilfe-fh3-selftest.php` | Selftest + Guard | [x] |
| FH4 | Taste an Buchhaltung und Belegen | Views, deren Pflegeort mit `buchhaltung` beginnt, `bin/hilfe-fh4-selftest.php` | Selftest + Guard | [x] |
| FH5 | Taste an den übrigen CRM-Masken mit Katalogfeldern | restliche `views/modules/` mit Pflegeort `/app?page=`, `bin/hilfe-fh5-selftest.php` | Selftest vergleicht Katalog und Masken | [x] |
| FH6 | Erste Meldung: Vorankündigung und Feldhilfe sind da | `locales/de/notice/*.json`, `locales/en/notice/*.json`, `bin/hilfe-fh6-selftest.php` | Selftest | [x] |
| HV1 | Browser auf Dev: Anmeldung mit mehreren Meldungen, Bestätigung, Feldhilfe, Kundenkonto ohne beides | Befund der Probe | Probe auf `ganz-om.de` + `php bin/hilfe-hv1-selftest.php` | [x] |
| HV2 | Closeout: Plan und `TODOS.md` abhaken | `docs/VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md`, `docs/TODOS.md`, `docs/HILFE-REST-PLAN.md` | Plan nennt die Serie erledigt | [x] |

**Chat-Prompt:** `Nur Mini-ID VA1 laut docs/VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md. Keine anderen Dateien außer den genannten. Am Ende Selftest nennen.`

VA1 legt noch keine Seite an. Der Selftest schreibt eigene Dateien in einen temporären Ordner. Der Produktkatalog darf leer sein.

VA3 zeigt die Seite und merkt das Ziel. Bestätigen kommt in **VA4**. Bis dahin darf **Weiter** die Seite verlassen, ohne den Lesestand zu schreiben, und der Selftest von VA3 prüft nur Anzeige und Umleitung.

FH1 liefert die Taste als Partial. Die Masken rufen das Partial erst ab **FH2** auf.

FH5 nimmt jedes Katalogfeld auf einer CRM-Maske auf, das FH2 bis FH4 noch nicht gesetzt haben. Fehlt ein Feld in der Maske, schlägt der Selftest fehl.

**HV0 2026-12-23:** Plan geschrieben. Hilfe-Seiten und Git-Umbau bleiben in [`HILFE-REST-PLAN.md`](HILFE-REST-PLAN.md). Als Nächstes **VA1**.

**HV1 2026-12-23:** Dev-Probe auf `ganz-om.de`. Nach der Anmeldung blieb die Seite **Vorankündigung** ohne die ungelesenen Meldungen, weil der Rahmen die Liste nicht an die Ansicht reichte. `index.php` übergibt die Meldungen. Der Upload ohne `rsync` nimmt `locales/` mit. Geprüft: mehrere Meldungen, die älteste zuerst; **Gelesen und weiter**; eine weitere Meldung allein; Taste **Hilfe** an der Umsatzsteueridentifikationsnummer mit Rückweg; Kundenkonto ohne beides; Support-Session ohne Speichern. Probemeldungen `hv1-probe-aelter`, `hv1-probe-spaeter`, `hv1-probe-weitere` und Probe-Benutzer `hilfe-hv1-admin`, `hilfe-hv1-ma`, `hilfe-hv1-kunde` liegen nur auf der Dev-Instanz. Die erste echte Meldung bleibt im Katalog. Der Fix liegt auf `origin/dev` (`45ce6c1a`, PR #362).

**HV2 2026-12-23:** Plan, `TODOS.md` und `HILFE-REST-PLAN.md` haken die Serie ab. **VA1–VA4**, **FH1–FH6** und **HV1** liegen auf `origin/dev` (PR #352 bis #362). Die Serie Vorankündigung und Feldhilfe ist erledigt. Spätere Arbeit bleibt die eigene Serie weiter unten.

---

## Abnahme auf Dev (HV1)

1. Mitarbeiter ohne Bestätigung sieht nach der Anmeldung beide Probemeldungen, die ältere zuerst.
2. Nach **Gelesen und weiter** führt der Weg zur Startseite. Die nächste Anmeldung zeigt die Seite nicht erneut.
3. Eine weitere Meldung erscheint bei der nächsten Anmeldung allein.
4. Administrator öffnet an der Kontaktmaske **Hilfe** bei der Umsatzsteueridentifikationsnummer und landet auf `kontakte-vat-id`. Der Rückweg führt zur Kontaktmaske.
5. Kundenkonto sieht weder Vorankündigung noch Taste **Hilfe**.
6. Support-Session kann die Meldung lesen. Danach sieht das Mitarbeiterkonto sie weiter als ungelesen.

Probemeldungen und Probe-Benutzer nur auf der Dev-Instanz, danach mitteilen. Die erste echte Meldung aus **FH6** bleibt im Katalog.

---

## Später, eigene Serie

- Vorankündigung in der Mitarbeiter-App.
- Hilfe für Kundenkonten.
