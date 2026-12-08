# KDV Betreiber + Shared-Core-Installer — Mini-ID-Plan

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Betreiber-CRM: **`dg.ganz-om.de`** · KDV = Modul dort · **keine** KDV-Subdomain.  
> Verweise: [`KDV-TODO.md`](KDV-TODO.md) · [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) · [`KUNDE-SUBDOMAIN-REST-PLAN.md`](KUNDE-SUBDOMAIN-REST-PLAN.md) · [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md) · [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md)

Stand: **2026-12-08**

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt.
2. Kein Tenant-Hardcode, keine Secrets in Git, keine Plan-Codes in der UI.
3. Kein Doppel-Adressbuch: KDV nutzt CRM (Kontakte, Belege, CTI, Mail, Dokumente).
4. **Keine** Versionsanzeige in KDV. Stattdessen Pflichtlücken.
5. LoginThrottle (IP) behalten. **Keine** User-Sperre nach N Fehl-Logins.
6. Reihenfolge: **SI1→SI5**, dann **KB1→KB14**. SI* vor KB13.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | Betreiber = `dg.ganz-om.de` inkl. KDV |
| E2 | Keine Domain `kdv.…` |
| E3 | Code-Kern ≠ Betreiber-Akte |
| E4–E5 | Keine Version · Pflichtfelder + Pflichtnachweise der Kundeninstanz |
| E6 | Nur IP-Throttle (`dg_login_attempts`) |
| E7 | ≥3 unbezahlte Hosting-/Lizenz-Rechnungen → Auto-Sperre + manuell |
| E8 | Kommunikation = CRM-Kontaktakte |
| E9 | Neue Instanzen = GEX Shared Core |
| E10 | `office.iqstrom.com` erst nach SI* + KB-Kern |

### Status

| ID | Status |
|----|--------|
| SI0 / KB0 | [x] 2026-12-08 Plan angelegt |
| SI1–SI5 | [ ] |
| KB1–KB14 | [ ] |

---

## Prompt-Aufbau (verbindlich für jede ID)

Jeder Prompt ist eine **nummerierte Schrittliste**. Nicht als Fließtext „Ist/Soll“ schreiben.

1. Git aktualisieren (`git fetch` / `git pull` auf aktuellem `master`).
2. Plan lesen: nur `docs/KDV-BETREIBER-REST-PLAN.md`, nur diese Mini-ID.
3. Nur diese Mini-ID implementieren (nichts aus anderen IDs).
4. Testen (Selftest und/oder Smoke laut Ziel).
5. Dokumentation anlegen oder pflegen (Plan-Statushaken + nötige Docs).
6. Commit, Push, Pull-Request erstellen. **Nicht mergen** — Mensch prüft und merged.

---

## Mini-IDs — Tabelle (ID · Ziel · Prompt)

| ID | Ziel (ausführlich) | Prompt (kopieren) |
|----|--------------------|-------------------|
| **SI0** | Spec Shared-Core-Installer im Plan und in TODOS verankern. Kein PHP. | siehe unten |
| **SI1** | Shared-Core-Hülle bekommt `public/install.php` (Stub wie `index.php`), der den Wizard aus dem Shared-Code startet. Provision-Skript kopiert den Stub mit. Danach ist `https://{fqdn}/install.php` erreichbar. Locals-Schreiblogik noch nicht umbauen (das ist SI2). | siehe unten |
| **SI2** | Installer schreibt `database.local.php`, `app.local.php`, Storage-Ordner und Lock `.installed` nur unter `DG_INSTANCE_ROOT` / Instanz-Storage — niemals nach `shared/config`. Systemboot des Installers kennt Instanz-Root. | siehe unten |
| **SI3** | Wizard-Systemcheck prüft beschreibbare Instanz-config/storage. Offline-Selftest beweist: Stub-Vorlage existiert, Schreibpfade gehen auf Instanz, kein Write nach `shared/config`. | siehe unten |
| **SI4** | Docs erklären den Shared-Core-Install-Weg (Hülle + `/install.php`). Verweise in Shared-Core-README / KDV-TODO / kurzer Hinweis SHARED-CORE-Plan. Kein PHP. | siehe unten |
| **SI5** | Live-Smoke auf freigegebenem Probe-/Test-Host: leere Hülle → Wizard durch → Lock gesetzt → `/login` 200. Locals nur in Instanz. Ergebnis als Smoke-Notiz im Plan. Kein Produktiv-`office.iqstrom.com` ohne Extra-Freigabe. | siehe unten |
| **KB0** | Spec KDV-Betreiber im Plan; TODOS/KDV-TODO verlinken. Kein Feature-Code. | siehe unten |
| **KB1** | Domaintabelle/Docs: `dg.ganz-om.de` = Betreiber-CRM + KDV-Modul; keine KDV-Subdomain; `dg.ganz-soft.de` = Code-Kern. Nur Docs. | siehe unten |
| **KB2** | Jeder KDV-SaaS-Kunde kann mit genau einem CRM-Kontakt auf dem Betreiber verknüpft werden (`contact_id`). Migration + Repository + Formularfeld + Selftest. Kein zweites Adressbuch. | siehe unten |
| **KB3** | KDV-Detail-Akte mit Panels: Stammdaten, Instanz, Pflichtlücken, Lizenz, Rechnungen, Kommunikation, Support. Leerzustände erlaubt. **Keine** Versionszeile. Katalog-UI. Noch keine volle Panel-Logik. | siehe unten |
| **KB4** | Panel listet fehlende **Pflichtfelder** der Kundeninstanz (z. B. Steuernummer fehlt → USt-Problem erkennbar). Nur lesen/anzeigen, nichts Stillschweigendes in die Kunden-DB schreiben. Keine Versionsinfo. | siehe unten |
| **KB5** | Panel listet fehlende **Pflichtnachweise/Dokumente** der Kundeninstanz (analog KB4). Kein Upload von KDV in die Kundeninstanz. | siehe unten |
| **KB6** | Panel zeigt Erreichbarkeit der Kundeninstanz (online/offline bzw. HTTP-Check) und eine kurze Liste letzter kritischer Fehlermeldungen. Keine Versionsnummer als Hauptinfo. Kein volles APM. | siehe unten |
| **KB7** | Panel zeigt Lizenzstatus und erlaubt manuell sperren / entsperren / einfache Reparatur über den License-Server. Keine Auto-Sperre wegen Rechnungen (KB9). Keine Secrets in Git. | siehe unten |
| **KB8** | Panel listet Hosting-/Lizenz-Rechnungen des verknüpften Kontakts inkl. Status aus der Betreiber-Buchhaltung. Kein zweites Rechnungsmodul, kein Auto-Buchen. | siehe unten |
| **KB9** | Ab ≥3 unbezahlten Hosting-/Lizenz-Rechnungen wird die Kundeninstanz automatisch gesperrt (`block_reason`). Manuelles Sperren/Entsperren bleibt. Vorgänge auditieren. Keine Sperre aller beliebigen OPOS ohne Filter. Kein User-Login-Lockout. | siehe unten |
| **KB10** | Panel zeigt Telefonate, Mails und Briefe/Dokumente des verknüpften CRM-Kontakts (Links/Listen aus bestehendem CRM). Kein neues Ticket- oder Mail-Backend. | siehe unten |
| **KB11** | Support kann IP-Throttle-Lage (`dg_login_attempts`) der Kundeninstanz sehen und Fehlversuche zurücksetzen. **Keine** User-Konto-Sperre nach N Fehlversuchen. | siehe unten |
| **KB12** | Panel „Support-Bildschirm“: Platz + Status + Einstieg (Link/Session-Platzhalter), self-host-tauglich. Kein Cloud-Key-SaaS. Noch kein Zwang zu Live-Streaming in dieser ID — Grundlage reicht. | siehe unten |
| **KB13** | KDV-Provision legt/nutzt GEX Shared-Core-Hülle (DS6-Pfad), liefert Install-URL, Status bis „CRM installiert“. Default nicht mehr Full-Tree All-Inkl. Voraussetzung: SI* erledigt. Kein IQ-Produktiv-Cutover ohne Freigabe. | siehe unten |
| **KB14** | Closeout: Plan-Haken, TODOS aktuell, kurze Smoke-Notiz Mensch auf `dg.ganz-om.de` für erledigte Panels. Keine neuen Features. | siehe unten |

---

## Prompts (nummeriert — 1:1 kopieren)

### SI0

```
Mini-ID SI0 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur SI0 / Regeln / Status.
3. Nur SI0: Spec/Statushaken und TODOS-Verweis prüfen oder nachziehen. Kein PHP.
4. Test: Datei vorhanden, Verweis in TODOS sichtbar.
5. Dokumentation: Status SI0 [x] im Plan pflegen.
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Spec Shared-Core-Installer ist im Plan und in TODOS verankert.
```

### SI1

```
Mini-ID SI1 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur SI1.
3. Nur SI1 implementieren:
   - Vorlage deploy/shared-core/public-install.php.example (Stub setzt DG_INSTANCE_ROOT, lädt Shared-Installer).
   - bin/gex-provision-kunde-instance.sh kopiert Stub nach instances/<fqdn>/public/install.php.
   - README Shared-Core kurz erwähnen.
   - Kein Umbau der Locals-Schreibpfade in bin/install.php (SI2).
4. Test: Offline-Selftest oder Dateiprüfung Stub + Provision dry-run erwähnt install.php.
5. Dokumentation: Plan-Status SI1 [x]; kurze Notiz was angelegt wurde.
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Auf Shared-Core-Hülle existiert public/install.php und startet den Wizard aus Shared.
```

### SI2

```
Mini-ID SI2 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur SI2.
3. Nur SI2 implementieren:
   - bin/install.php nutzt DG_INSTANCE_ROOT / dg_instance_path / DG_STORAGE für Locals, Storage, Lock.
   - Keine Writes nach shared/config.
   - Kein KDV-Code.
4. Test: Selftest oder gezielte Prüfung der Schreibpfade.
5. Dokumentation: Plan-Status SI2 [x] + kurze technische Notiz.
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Installation schreibt nur in die Instanz-Hülle, nie in shared/config.
```

### SI3

```
Mini-ID SI3 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur SI3.
3. Nur SI3 implementieren:
   - Systemcheck im Wizard prüft Instanz-config/storage beschreibbar.
   - Offline-Selftest bin/shared-install-si3-selftest.php (oder gleichwertig): Stub, Instanzpfade, kein shared/config-Write.
4. Test: Selftest muss grün laufen.
5. Dokumentation: Plan-Status SI3 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Automatischer Nachweis, dass Shared-Install-Pfade korrekt sind.
```

### SI4

```
Mini-ID SI4 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur SI4.
3. Nur SI4: Docs pflegen (Shared-Core-README, KDV-TODO-Hinweis, kurzer Verweis SHARED-CORE-Plan). Kein PHP.
4. Test: Docs lesbar, Links stimmen.
5. Dokumentation: Plan-Status SI4 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Nachzulesen ist klar, wie man auf GEX per Hülle + /install.php installiert.
```

### SI5

```
Mini-ID SI5 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur SI5.
3. Nur SI5: Smoke auf freigegebenem Probe/Test-Host (leere Hülle → Wizard → Lock → /login 200). Kein Feature-Umbau. Kein office.iqstrom.com ohne Extra-Freigabe. Keine Secrets in Git.
4. Test: Smoke-Checkliste abarbeiten und Ergebnis notieren.
5. Dokumentation: Smoke-Notiz + Plan-Status SI5 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Dokumentierter erfolgreicher Shared-Core-Install-Lauf.
```

### KB0

```
Mini-ID KB0 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur KB0 / Regeln.
3. Nur KB0: Spec/Status und Verweise TODOS + KDV-TODO prüfen. Kein Feature-Code.
4. Test: Verweise vorhanden.
5. Dokumentation: Status KB0 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: KDV-Betreiber-Plan ist kanonisch verlinkt.
```

### KB1

```
Mini-ID KB1 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur KB1.
3. Nur KB1: docs/SERVER-DOMAIN-DATENBANK.md (und ggf. KDV-TODO-Kopf) anpassen — Betreiber dg.ganz-om.de + KDV-Modul; keine KDV-Subdomain; Code-Kern getrennt. Nur Docs.
4. Test: Domaintabelle widerspruchsfrei lesen.
5. Dokumentation: Plan-Status KB1 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Domain-Rollen sind schriftlich klar für Betreiber vs. Kern vs. Kunden.
```

### KB2

```
Mini-ID KB2 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur KB2.
3. Nur KB2 implementieren: contact_id an KDV-Kunde (Migration, Repository, Formular, Selftest). Katalog-UI. Kein Gaps-Scan (KB4).
4. Test: Selftest grün.
5. Dokumentation: Plan-Status KB2 [x] + kurze Notiz Spalte/API.
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: SaaS-Kunde in KDV hängt am CRM-Kontakt der Betreiber-Instanz.
```

### KB3

```
Mini-ID KB3 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur KB3.
3. Nur KB3 implementieren: KDV-Detail-Akte mit Panel-Gerüst (Stammdaten, Instanz, Lücken, Lizenz, Rechnungen, Kommunikation, Support). Leerhinweise ok. Keine Versionszeile. UI-Katalog. Keine volle Remote-Logik.
4. Test: Seite rendert; ui-form/guard falls Views geändert.
5. Dokumentation: Plan-Status KB3 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Eine übersichtliche KDV-Akte-Seite ohne Versionszeile.
```

### KB4

```
Mini-ID KB4 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur KB4.
3. Nur KB4 implementieren: Pflichtfeld-Lücken der Kundeninstanz lesen und im Lücken-Panel anzeigen. Kein stilles Write. Keine Version. Selftest mit Fixture-Lücke.
4. Test: Selftest grün; Anzeige verständlich ohne Plan-Codes.
5. Dokumentation: Plan-Status KB4 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Support sieht fehlende Pflichtangaben (z. B. Steuernummer) in KDV.
```

### KB5

```
Mini-ID KB5 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur KB5.
3. Nur KB5 implementieren: Pflichtnachweis-Lücken anzeigen (Anschluss an KB4). Kein Upload in Kundeninstanz. Selftest.
4. Test: Selftest grün.
5. Dokumentation: Plan-Status KB5 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Support sieht fehlende Pflichtnachweise/Dokumente der Kundeninstanz.
```

### KB6

```
Mini-ID KB6 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur KB6.
3. Nur KB6 implementieren: Erreichbarkeit + Fehlerkurzlog in der Akte. Keine Versionszeile. Selftest/Mock ok.
4. Test: Selftest oder Mock-Nachweis.
5. Dokumentation: Plan-Status KB6 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Support sieht online/offline und letzte kritische Fehler der Kundeninstanz.
```

### KB7

```
Mini-ID KB7 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur KB7.
3. Nur KB7 implementieren: Lizenz anzeigen, manuell sperren/entsperren/reparieren über License-Server. Keine Rechnungs-Auto-Sperre. Keine Secrets committen. Selftest.
4. Test: Selftest grün.
5. Dokumentation: Plan-Status KB7 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Betreiber steuert Lizenz-/Instanzsperre manuell aus KDV.
```

### KB8

```
Mini-ID KB8 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur KB8.
3. Nur KB8 implementieren: Rechnungsliste/Status aus Betreiber-CRM-Belegen am verknüpften Kontakt. Kein paralleles Invoice-System. Selftest.
4. Test: Selftest grün.
5. Dokumentation: Plan-Status KB8 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: KDV zeigt Hosting-/Lizenz-Rechnungen mit Status aus der Buchhaltung.
```

### KB9

```
Mini-ID KB9 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur KB9.
3. Nur KB9 implementieren: Regel ≥3 unbezahlte Hosting-/Lizenz-Rechnungen → Instanzsperre; Zusammenspiel mit manueller Sperre; Audit; Selftest. Kein User-Lockout.
4. Test: Selftest grün (Zähler + Sperrpfad).
5. Dokumentation: Plan-Status KB9 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Auto-Sperre bei 3 offenen Hosting/Lizenz-Rechnungen funktioniert nachvollziehbar.
```

### KB10

```
Mini-ID KB10 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur KB10.
3. Nur KB10 implementieren: Kommunikations-Panel aus CRM-Daten (Telefon/Mail/Briefe) am contact_id. Kein neues Ticket-System. Katalog-UI.
4. Test: Render/Selftest soweit möglich.
5. Dokumentation: Plan-Status KB10 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Anrufe, Mails und Briefe des SaaS-Kunden sind in KDV sichtbar ohne Doppelpflege.
```

### KB11

```
Mini-ID KB11 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur KB11.
3. Nur KB11 implementieren: LoginThrottle-IP-Lage anzeigen und Fehlversuche zurücksetzen (Support). Keine User-Account-Sperre nach Fehl-Logins.
4. Test: Selftest/Mock.
5. Dokumentation: Plan-Status KB11 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Support kann IP-Login-Sperren der Kundeninstanz prüfen und lösen.
```

### KB12

```
Mini-ID KB12 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur KB12.
3. Nur KB12 implementieren: Support-Bildschirm-Panel (UI + kurze Spec erlaubter self-host Weg). Kein Key-SaaS. Live-Streaming nicht Pflicht in dieser ID.
4. Test: UI rendert; Spec-Absatz vorhanden.
5. Dokumentation: Plan-Status KB12 [x] + Kurzspec im Plan oder Docs.
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: In der Akte gibt es einen klaren Einstieg für Support-Bildschirm.
```

### KB13

```
Mini-ID KB13 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur KB13. Voraussetzung SI* erledigt prüfen.
3. Nur KB13 implementieren: KDV-Provision → GEX Shared-Core-Hülle, Install-URL, Statusmaschine. Kein All-Inkl-Full-Tree-Default. Kein IQ-Cutover ohne Freigabe.
4. Test: Selftest und/oder Dry-Run-Provision.
5. Dokumentation: Plan-Status KB13 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Aus KDV entsteht GEX-Hülle inkl. Install-URL mit nachvollziehbarem Status.
```

### KB14

```
Mini-ID KB14 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Plan lesen: nur KB14.
3. Nur KB14: Closeout-Docs, TODOS, Smoke-Notiz Mensch auf dg.ganz-om.de. Keine neuen Features.
4. Test: Smoke-Checkliste der erledigten Panels abhaken.
5. Dokumentation: Plan-Status KB14 [x] + Abschlussnotiz.
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Serie ist dokumentiert abgenommen; Mensch merged den PR.
```

---

## Abnahme (nach allen IDs)

- Shared-Core-Install: Stub + Instanz-Locals + Smoke SI5  
- KDV nur auf `dg.ganz-om.de`  
- Pflichtlücken statt Version  
- Lizenz manuell + Auto-Sperre ≥3 Hosting/Lizenz  
- Rechnungen/Kommunikation aus CRM  
- IP-Throttle-Support; kein User-Lockout  
- Support-Bildschirm-Grundlage  
- Provision GEX  
