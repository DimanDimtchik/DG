# KDV Betreiber + Shared-Core-Installer — Mini-ID-Plan

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Betreiber-CRM: **`dg.ganz-om.de`** · KDV = Modul dort · **keine** KDV-Subdomain.  
> Verweise: [`KDV-TODO.md`](KDV-TODO.md) · [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) · [`KUNDE-SUBDOMAIN-REST-PLAN.md`](KUNDE-SUBDOMAIN-REST-PLAN.md) · [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md) · [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md)

Stand: **2026-12-16**

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt **ausführen/implementieren**.
2. Den **ganzen Plan** lesen (Regeln, Entscheidungen, Tabelle, eigener Prompt) — damit der Kontext stimmt. Andere IDs **nicht** bauen.
3. Kein Tenant-Hardcode, keine Secrets in Git, keine Plan-Codes in der UI.
4. Kein Doppel-Adressbuch: KDV nutzt CRM (Kontakte, Belege, CTI, Mail, Dokumente).
5. **Keine** Versionsanzeige in KDV. Stattdessen Pflichtlücken.
6. LoginThrottle (IP) behalten. **Keine** User-Sperre nach N Fehl-Logins.
7. Reihenfolge: **SI1→SI5**, dann **KB1→KB14**. SI* vor KB13.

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
| SI1 | [x] 2026-12-15 public-install Stub + Provision-Kopie |
| SI2 | [x] 2026-12-15 Installer-Writes nur Instanz-Hülle |
| SI3 | [x] 2026-12-15 Systemcheck Instanz-Pfade + Offline-Selftest |
| SI4 | [x] 2026-12-15 Docs: Hülle + `/install.php` (kein Full-Tree-Soll) |
| SI5 | [x] 2026-12-15 Live-Smoke `99999.ganz-soft.de` |
| KB1 | [x] 2026-12-15 Domänen: Betreiber inkl. KDV; keine `kdv.…`; Kern = `dg.ganz-soft.de` |
| KB2 | [x] 2026-12-15 `contact_id` FK an `dg_kdv_customers` + Formular-Suche + Selftest |
| KB3 | [x] 2026-12-15 Kundenakte mit Panels Stammdaten/Instanz/Pflichtlücken/Lizenz/Rechnungen/Kommunikation/Support |
| KB4 | [x] 2026-12-16 Panel Pflichtlücken: lesende Feld-Lücken der Kundeninstanz |
| KB5 | [x] 2026-12-16 Panel Pflichtlücken: fehlende Pflichtnachweise der Kundeninstanz |
| KB6 | [x] 2026-12-16 Panel Instanz: Erreichbarkeit + kritische Fehler |
| KB7 | [x] 2026-12-16 Panel Lizenz: Status + Sperren/Entsperren/Prüfen-Reparieren |
| KB8 | [x] 2026-12-16 Panel Rechnungen: Hosting-/Lizenz-Belege am CRM-Kontakt |
| KB9 | [x] 2026-12-16 Auto-Sperre ≥3 unbezahlte Hosting-/Lizenz-Rechnungen |
| KB10 | [x] 2026-12-16 Panel Kommunikation: Telefonate / Mails / Briefe am contact_id |
| KB11 | [x] 2026-12-16 Panel Instanz: Login-Schutz IP-Fehlversuche + Entsperren |
| KB12 | [x] 2026-12-16 Panel Support: Button „Support-Ansicht öffnen“ + Spec |
| KB13 | [x] 2026-12-16 KDV-Provision Default = GEX Shared-Core (Install-URL + Status bis CRM installiert) |
| KB14 | [x] 2026-12-16 Closeout: Statushaken, TODOS, Smoke-Checkliste Mensch |

> **Folge nach KB***:** Live-Apply/DB/Shop-Sofort-Install → [`NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md`](NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md) (**NP***).

### KB14 Notiz (2026-12-16)

- Closeout **ohne** neue Features · Serie SI* + gelieferte KB* dokumentiert abgenommen
- **Erledigt:** SI0–SI5 · KB0–KB14 (KB4/KB5 nachgezogen als Restore auf `master`)
- Agent-Vorprobe 2026-12-16: `https://dg.ganz-om.de/login` → **HTTP 200** · öffentliche Startseite → **HTTP 503** (Wartungsmodus, erwartet)
- Smoke-Checkliste **Mensch** (eingeloggt auf Betreiber-CRM `dg.ganz-om.de`):

| # | Stichprobe | Erwartung |
|---|------------|-----------|
| 1 | KDV → Kundenakte öffnen | Panels sichtbar: Stammdaten, Instanz, Pflichtlücken, Lizenz, Rechnungen, Kommunikation, Support |
| 2 | Panel Instanz | Erreichbarkeit-Badge · kritische Fehler (Tabelle/Leer) · Login-Schutz (IP-Tabelle + Entsperren-Button) |
| 3 | Panel Lizenz | Badge Aktiv/Gesperrt · Buttons Sperren / Entsperren / Prüfen-Reparieren |
| 4 | Panel Rechnungen | Tabelle oder Leerzustand; Öffnen-Link falls Belege |
| 5 | Panel Kommunikation | Accordion Telefonate / Mails / Briefe; ohne `contact_id` Hinweis |
| 6 | Panel Support | Button „Support-Ansicht öffnen“ → neuer Tab |
| 7 | Provision (falls Kunde neu/planbar) | GEX-Default · Install-URL `…/install.php` · kein Full-Tree-Default |
| 8 | Pflichtlücken | Feld-Lücken (KB4) + Pflichtnachweise (KB5) oder Hinweis bei unerreichbarer Instanz |

- PR ohne Merge · Abnahme-Haken unten nach Mensch-Smoke und Merge

### KB13 Notiz (2026-12-16)

- Default-Engine **GEX** (`KdvProvisionGateService::ENGINE_GEX`) — Auto-Host immer GEX; Custom-FQDN ebenfalls GEX-Plan (`allow_custom_fqdn`)
- All-Inkl-Full-Tree nur noch **Legacy** (`engine=kas`) in der Provision-UI
- Install-URL `https://{fqdn}/install.php` in Plan/Result/Akte; Dry-Run Default (Live-Apply nur Freigabe / Skript)
- Status-Ablauf sichtbar: Neu → DNS ausstehend → **CRM installiert** → Aktiv; Button „Als CRM installiert markieren“
- Shop-API `/api/kdv/provision` nutzt GEX-Default (kein stilles Full-Tree)
- Selftest: `php bin/kdv-kb13-gex-provision-selftest.php`
- **Kein** IQ-Produktiv-Cutover ohne Freigabe · **Nicht** in KB13: Closeout KB14

### KB12 Notiz (2026-12-16)

- Panel `kdv-akte-support`: Katalog-Button **„Support-Ansicht öffnen“** (`target=_blank`)
- URL: `KdvSupportViewService` — Kunden-`notes` JSON `support_view_url` → `KdvConfig` `support_view_url` → Default `/app?page=support-zuschauen`
- Hilfetext unter dem Button; Live-Stream **nicht** Pflicht
- Selftest: `php bin/kdv-kb12-support-view-selftest.php`
- Spec: Abschnitt **KB12 Spec** unten (nur self-host)

### KB12 Spec (Support-Ansicht — Technik)

1. Support-Ansicht läuft **self-host** im eigenen CRM bzw. auf eigener Infrastruktur.
2. **Kein** Cloud-Key-SaaS und keine Fremd-API mit Pflicht-Konto (z. B. TeamViewer/AnyDesk-Cloud, bezahlte Relay-Dienste mit API-Key).
3. Erlaubt: vorhandene CRM-Freigabe (`support-freigabe` / `support-zuschauen`), WebRTC peer-to-peer, self-host Signal-/TURN-Server ohne Cloud-Abo.
4. Button + konfigurierbare URL (Setting/Platzhalter) reichen; **Live-Video-Stream ist optional**, nicht Lieferpflicht dieser Mini-ID.
5. URL-Quellen: KDV-Einstellung `support_view_url`, optional Override in Kunden-`notes` (JSON), sonst App-Pfad `/app?page=support-zuschauen`.
6. Keine Secrets/API-Keys in Git; keine Tenant-Firmendaten hardcodiert.
7. Öffnen immer in neuem Tab; Betreiber bleibt in der Kundenakte.

### KB11 Notiz (2026-12-16)

- Panel `kdv-akte-instanz` Unterabschnitt **Login-Schutz**: Tabelle IP / 15 Min. / 24 Std. / Status / Zuletzt
- Kundeninstanz: `GET /api/kdv/instance-login-attempts` · `POST …/clear` (Bearer = Lizenzschlüssel) → `LoginThrottle::listIpSummaries` / `clearFailures`
- Betreiber: `KdvInstanceLoginAttemptsClient` · Button **„Fehlversuche löschen / IP entsperren“** mit `confirm()`
- Selftest: `php bin/kdv-kb11-login-attempts-selftest.php`
- **Keine** User-Konto-Sperre nach N Fehl-Logins · **Nicht** in KB11: Support-Button (KB12)

### KB10 Notiz (2026-12-16)

- Panel `kdv-akte-kommunikation`: drei Accordion-Blöcke — Telefonate (`CallLogRepository::listForContact`), Mails (`MailLogRepository::listForContact`), Briefe/Dokumente (`WriterDocumentRepository`)
- Service `KdvContactCommunicationService` · Öffnen → Telefon / Post / Dokumentenverfasser
- Leerzustand: „Keine Einträge“ · ohne `contact_id`: Hinweis auf Stammdaten-Verknüpfung
- Selftest: `php bin/kdv-kb10-communication-selftest.php`
- Nebenbei: `kdvHostingInvoices` + `kdvCrmContact` in Layout-`compact()` (KB8-Nachzug)
- **Kein** Ticket-System · **Nicht** in KB10: IP-Fehlversuche (KB11), Support-Button (KB12)

### KB9 Notiz (2026-12-16)

- Service `KdvUnpaidInvoiceBlockService`: zählt unbezahlte Hosting-/Lizenz-Belege (KB8-Heuristik); bei **≥ 3** → `KdvLicenseService::suspend` mit `block_reason=unpaid_invoice`
- Unter Schwelle + Sperrgrund `unpaid_invoice` → Auto-Entsperrung; andere Sperrgründe (manual/…) bleiben unberührt
- Audit: `kdv_auto_block_unpaid_invoice` / `kdv_auto_unblock_unpaid_invoice`
- Cron: `cron.php?job=kdv-unpaid-invoice-block&token=…`
- Selftest: `php bin/kdv-kb9-unpaid-invoice-block-selftest.php` (2 offen = keine Sperre, 3 offen = Sperre)
- Manuelle KB7-Buttons bleiben · **Kein** User-Login-Lockout

### KB8 Notiz (2026-12-16)

- Panel `kdv-akte-rechnungen`: Tabelle Datum / Nummer·Bezug / Betrag / Status (Offen · Teilweise bezahlt · Bezahlt) + Öffnen
- Quelle: Betreiber-`dg_vouchers` am `contact_id` (Ausgangsrechnungen, kein Entwurf) — `KdvHostingInvoiceService`
- Kein Beleg-Flag „Hosting/Lizenz“ → Heuristik auf Nummer/Beschreibung/Notiz (Stichworte u. a. hosting, liz, lizenz, saas, abo, …)
- Selftest: `php bin/kdv-kb8-hosting-invoices-selftest.php`
- **Kein** neues Rechnungsmodul · **Kein** Buchen · **Keine** Auto-Sperre (KB9)

### KB7 Notiz (2026-12-16)

- Panel `kdv-akte-lizenz`: Badge Lizenzstatus **Aktiv** / **Gesperrt** + Sperrgrund
- Aktionen: **Sperren**, **Entsperren**, **Lizenz prüfen/reparieren** (`KdvLicenseService::checkOrRepair` → Admin-Lookup + Status-Sync + öffentlicher `/check`)
- Selftest: `php bin/kdv-kb7-license-panel-selftest.php`
- **Keine** Rechnungs-Auto-Sperre (KB9) · **Keine** Secrets in Git

### KB6 Notiz (2026-12-16)

- `KdvInstanceReachabilityClient`: HTTP-Check auf `https://{domain}/login` → Badge „Erreichbar“ / „Nicht erreichbar“
- Kundeninstanz: `GET /api/kdv/instance-critical-errors` (Bearer = Lizenzschlüssel) — Ringpuffer unter Instanz-`storage/kdv-critical-errors.json`
- Betreiber: `KdvInstanceCriticalErrorsClient` → Panel `kdv-akte-instanz` Tabelle „Kritische Fehlermeldungen“
- Selftest/Mock: `php bin/kdv-kb6-reachability-selftest.php`
- **Keine** Versionsnummer · **Nicht** in KB6: Lizenz-Buttons (KB7), IP-Fehlversuche (KB11)

### KB5 Notiz (2026-12-16)

- Restore auf aktuellen `master` (geschlossener Draft PR #89; auf KB4-Basis)
- `KdvInstanceProofGapService`: Katalog (`CompanyProofStorage`) + aktive Keys → lesbare Zeilen (z. B. „Handelsregisterauszug fehlt“); optional ausgelassen; Ist ohne FA-Bescheid extra
- Kundeninstanz: `GET /api/kdv/instance-proof-gaps` (Bearer = Lizenzschlüssel) — **nur lesen**, kein Upload
- Betreiber: `KdvInstanceProofGapsClient` → Panel `kdv-akte-pflichtluecken` Unterabschnitt „Pflichtnachweise“
- Selftest: `php bin/kdv-kb5-proof-gaps-selftest.php` (Fixture „Handelsregisterauszug fehlt“)
- **Nicht** in KB5: Erreichbarkeit (KB6), Lizenz-Buttons (KB7), Upload von KDV zur Kundeninstanz

### KB4 Notiz (2026-12-16)

- Restore auf aktuellen `master` (geschlossener Draft PR #88; Commits wieder aufgenommen)
- `KdvInstanceFieldGapService`: Snapshot/lokal → lesbare Zeilen (z. B. „Steuernummer fehlt“); Briefkopf-Pflicht + Kernfeld Steuernummer
- Kundeninstanz: `GET /api/kdv/instance-field-gaps` (Bearer = Lizenzschlüssel) — **nur lesen**, kein Settings-Write
- Betreiber: `KdvInstanceFieldGapsClient` → Panel `kdv-akte-pflichtluecken` (`dg-list`)
- Selftest: `php bin/kdv-kb4-field-gaps-selftest.php` (Fixture „Steuernummer fehlt“)
- **Nicht** in KB4: Pflichtnachweise (KB5), Erreichbarkeit (KB6), Versionsanzeige

### KB3 Notiz (2026-12-15)

- `views/modules/kdv-kunde-form.php`: Edit-Ansicht = **Kundenakte** mit sichtbaren Panel-Überschriften (IDs `kdv-akte-*`)
- Stammdaten + Instanz + Lizenz mit Bestand; Pflichtlücken/Rechnungen/Kommunikation/Support vorerst „folgt“
- **Keine** Zeile „CRM-Version …“; Selftest `php bin/kdv-kb3-akte-panels-selftest.php`
- **Nicht** in KB3: Remote-Lücken (KB4/KB5), Erreichbarkeit (KB6), Lizenz-Buttons-Umbau (KB7), Rechnungen/Kommunikation/Support-Inhalt

### KB2 Notiz (2026-12-15)

- Migration `174_kdv_customers_contact_id.sql`: Spalte **`contact_id`** (FK → `dg_contacts`, `ON DELETE SET NULL`)
- `KdvCustomerRepository::save`/`findById` laden/speichern; Guard `contactIdColumnReady` + Existenzprüfung
- Formular: Panel „CRM-Kontakt“ mit Suche (Writer-Assist `action=contacts`), Speichern, Lösen, Öffnen
- Selftest: `php bin/kdv-kb2-contact-id-selftest.php` (SQLite speichern+lesen)
- **Nicht** in KB2: Pflichtlücken (KB4), Akte-Panels (KB3), zweites Adressbuch

### SI1 Notiz (2026-12-15)

- Neu: Shared-Core-Vorlage `public-install.php.example` (setzt `DG_INSTANCE_ROOT`, lädt Shared `install.php`)
- `bin/gex-provision-kunde-instance.sh` kopiert Stub nach `instances/<fqdn>/public/install.php` (Dry-Run + Apply)
- `KdvGexProvisionService::applyLocally` spiegelt denselben Kopierschritt
- README Shared-Core + Layout-/DS6-Selftests ergänzt
- **Nicht** in SI1: Locals-Schreibpfade in `bin/install.php` (SI2)

### SI2 Notiz (2026-12-15)

- `bin/install.php`: Boot wie `bootstrap.php` (`DG_INSTANCE_ROOT` aus Stub/nginx/Env, sonst Full-Tree-Fallback; sonst Fail-fast)
- Writes: `database.local.php`, `app.local.php`, `users.php`, Storage-Unterordner, `tmp-upload`, Lock via `dg_instance_path` / `DG_STORAGE` — **nicht** `DG_ROOT/config` bei Shared Core
- Guard gegen Locals-Write nach shared/config wenn Instanz ≠ Shared
- Systemcheck-Beschreibbarkeit bezieht sich auf Instanz-Pfade (SI3: eigener Offline-Selftest)
- Guard: `php bin/shared-install-si2-selftest.php`

### SI3 Notiz (2026-12-15)

- Wizard-`systemChecks()`: „config/ beschreibbar“ / „storage/ beschreibbar“ nur über `dg_instance_path('config')` / `DG_STORAGE` (+ Fallback `DG_INSTANCE_ROOT`) — nicht `DG_ROOT/config`
- Offline-Selftest `bin/shared-install-si3-selftest.php`: Stub-Vorlage, Systemcheck-Quelltext, Locals-Writes ≠ shared/config, Laufzeit-Probe Instanz vs. Shared
- Guard: `php bin/shared-install-si3-selftest.php`

### SI4 Notiz (2026-12-15)

- Docs: `shared-core/README.md` (GEX-Vorlagen) — Abschnitt „Neue Instanz = Hülle + `/install.php`“
- Verweis Kopf `docs/KDV-TODO.md` (GEX-Soll vs. All-Inkl-Legacy)
- Kurzabsatz + Checkliste SC5a in `docs/SHARED-CORE-REST-PLAN.md` (Stubs inkl. `install.php`, kein Full-Tree als Soll)
- Kein PHP

### SI5 Smoke-Notiz (2026-12-15)

| | |
|--|--|
| **Datum** | 2026-12-15 |
| **Host** | `99999.ganz-soft.de` (Probe aus DS8; **nicht** `office.iqstrom.com`) |
| **Vorarbeit** | Shared Core mit SI1–SI4 auf GEX aktualisiert · `public/install.php`-Stub auf die Hülle · leere MariaDB `dg_99999_ganz_soft_de` · Probe-Lizenz am License-Server (Key nur Instanz-`config/license.php`, nicht in Git) |
| **Wizard** | `/install.php` Schritte 1–6 (bestehende DB, Auto-CRM ohne Domain, Firmendaten, Import übersprungen, Admin-Einladung) |
| **Lock** | `storage/.installed` gesetzt · `/install.php` danach **403** |
| **Locals** | nur unter `instances/99999.ganz-soft.de/config/` (`database.local.php`, `app.local.php`, `users.php`, `license.php`) · **0** `*.local.php` in `shared/config/` |
| **Login** | `https://99999.ganz-soft.de/login` → **HTTP 200** (Anmeldeformular) |
| **Hinweis** | Erster `performInstallation`-Lauf: PDO HY000/2014 durch Migration 109 (`SELECT 1` via `exec`); Retry ok. Fix in PR `DG/si5-pdo-unbuffered-fix-fe4b` (`MigrationRunner::executeFile` + Migration 109). |

---

## Prompt-Aufbau (verbindlich)

Jeder Prompt ist eine **nummerierte Schrittliste**.

1. Git aktualisieren (`git fetch` / `git pull` auf `master`).
2. **Ganzen** Plan `docs/KDV-BETREIBER-REST-PLAN.md` lesen (Regeln, Entscheidungen, Tabelle, Prompt dieser ID). Danach **nur** die genannte Mini-ID ausführen — keine anderen IDs implementieren.
3. Nur diese Mini-ID implementieren (konkrete Lieferobjekte im Prompt).
4. Testen (Selftest und/oder Smoke laut Ziel).
5. Dokumentation pflegen (Plan-Statushaken `[x]` + nötige Docs).
6. Commit, Push, Pull-Request. **Nicht mergen.**

---

## Mini-IDs — Tabelle (ID · Ziel · Prompt)

| ID | Ziel (ausführlich, konkret) | Prompt |
|----|------------------------------|--------|
| **SI0** | Plan und `TODOS.md` nennen Shared-Core-Installer (Serie SI*) als offenen Block. Kein PHP, keine neuen Features — nur Spec/Verweise/Statushaken. | unten |
| **SI1** | Neue Datei `deploy/shared-core/public-install.php.example`: Stub wie `public-index.php.example`, setzt `DG_INSTANCE_ROOT`, lädt Shared-`install.php`/`bin/install.php`. Skript `bin/gex-provision-kunde-instance.sh` kopiert den Stub nach `instances/<fqdn>/public/install.php`. Kurz in `deploy/shared-core/README.md` erwähnen. Danach existiert auf der Hülle die Datei `public/install.php` (URL `/install.php`). **Nicht** Locals-Schreibpfade in `bin/install.php` ändern (SI2). | unten |
| **SI2** | In `bin/install.php`: alle Writes für `database.local.php`, `app.local.php`, Storage-Unterordner und Lock `storage/.installed` gehen über `DG_INSTANCE_ROOT` / `dg_instance_path` / `DG_STORAGE`. Installer-Boot definiert Instanz-Root wie `bootstrap.php` (nginx/Env). **Verboten:** Schreiben nach `/var/www/dg-crm/shared/config` bzw. `DG_ROOT/config` für Locals. Kein KDV-Code. | unten |
| **SI3** | Wizard-Systemcheck zeigt „config beschreibbar“ / „storage beschreibbar“ bezogen auf **Instanz**-Pfade. Neuer Offline-Selftest (z. B. `bin/shared-install-si3-selftest.php`) prüft: Stub-Vorlage existiert, Installer-Quelltext nutzt Instanz-Pfade, kein Write-Ziel `shared/config` für Locals. Selftest muss grün sein. | unten |
| **SI4** | Docs ergänzen: `deploy/shared-core/README.md`, Verweis in `docs/KDV-TODO.md` und Kurzabsatz in `docs/SHARED-CORE-REST-PLAN.md` — neue Instanz = Hülle + `/install.php`, nicht Full-Tree-Copy. Kein PHP. | unten |
| **SI5** | Einmaliger Live-Smoke (Probe-/Test-Host mit Freigabe): leere Hülle anlegen → `/install.php` Wizard durchklicken → Lock-Datei gesetzt → `/login` HTTP 200. Locals nur unter Instanz-`config/`. Smoke-Notiz (Datum, Host, Ergebnis) in diesen Plan. **Nicht** Produktiv-`office.iqstrom.com` ohne Extra-Freigabe. Keine Secrets in Git. | unten |
| **KB0** | `TODOS.md` und `docs/KDV-TODO.md` verlinken auf diesen Plan als Umsetzungsplan. Status KB0 `[x]`. Kein Feature-Code. | unten |
| **KB1** | In `docs/SERVER-DOMAIN-DATENBANK.md` (und Kopf `KDV-TODO.md`) festschreiben: `dg.ganz-om.de` = Betreiber-CRM **inkl. KDV-Modul**; es gibt **keine** Domain `kdv.…`; `dg.ganz-soft.de` = Code-Kern/Deploy-Quelle. Nur Docs. | unten |
| **KB2** | Datenbank: Spalte/FK `contact_id` (oder gleichwertig) an `dg_kdv_customers`. `KdvCustomerRepository` speichern/laden. Im KDV-Kundenformular: Kontakt-Auswahl/Suche (Katalog-UI), speichern der Verknüpfung. Selftest: speichern + lesen der `contact_id`. **Kein** zweites Adressbuch, kein Gaps-Scan (KB4). | unten |
| **KB3** | KDV-Kundendetail-Seite umbauen/erweitern zu einer Akte mit sichtbaren Panel-Überschriften: Stammdaten, Instanz, Pflichtlücken, Lizenz, Rechnungen, Kommunikation, Support. Jedes Panel darf vorerst Leertext haben („folgt“). **Keine** Zeile „CRM-Version …“. Klassen laut UI-Katalog. Noch keine Remote-API für Lücken/Lizenz. | unten |
| **KB4** | Im Panel „Pflichtlücken“: Liste fehlender Pflichtfelder der **Kundeninstanz** als lesbare Bullet-/Tabellenzeilen (Beispieltext: „Steuernummer fehlt“). Daten per lesendem Check/API — **kein** stilles Speichern in die Kunden-DB. Selftest mit Fixture „Feld fehlt“. Keine Versionsanzeige. | unten |
| **KB5** | Im selben oder angrenzenden Lücken-Panel: Liste fehlender Pflichtnachweise/Dokumente der Kundeninstanz (z. B. „Handelsregisterauszug fehlt“ — Labels aus Instanz-Matrix/Settings). Nur Anzeige. Kein Datei-Upload von KDV zur Kundeninstanz. Selftest. | unten |
| **KB6** | Im Panel „Instanz“: (1) Statuszeile Erreichbarkeit, z. B. Badge/Text „Erreichbar“ / „Nicht erreichbar“ nach HTTP-Check auf Login-URL der Kundeninstanz; (2) darunter bis zu N letzte kritische Fehlermeldungen (Tabelle oder Liste). Keine Versionsnummer. Selftest/Mock erlaubt. | unten |
| **KB7** | Im Panel „Lizenz“: Anzeige Lizenzstatus (aktiv/gesperrt + Sperrgrund falls vorhanden). Drei Aktionen als Katalog-Buttons: **Sperren**, **Entsperren**, **Lizenz prüfen/reparieren** (License-Server-Aufruf). Keine Auto-Sperre aus Rechnungen (KB9). Keine Secrets in Git. Selftest. | unten |
| **KB8** | Im Panel „Rechnungen“: Tabelle aus Betreiber-CRM-Belegen/OPOS des verknüpften Kontakts — Spalten mind. Datum, Nummer/Bezug, Betrag, Status (offen/teil/bezahlt/…). Filter auf Hosting-/Lizenz-Belege falls Kennzeichnung existiert, sonst dokumentierte Heuristik. Kein neues Rechnungsmodul, kein Buchen. Selftest. | unten |
| **KB9** | Cron oder Service: zählt unbezahlte Hosting-/Lizenz-Rechnungen des KDV-Kontakts; bei **≥ 3** setzt Instanzsperre über LicenseGuard/`block_reason` (z. B. `unpaid_invoice`). Manuelle Buttons aus KB7 bleiben. Jede Auto-Sperre/Entsperrung auditieren. Selftest mit 2 vs. 3 offenen Rechnungen. Kein User-Login-Lockout. | unten |
| **KB10** | Im Panel „Kommunikation“: drei Blöcke oder Tabs — Telefonate (CallLog), Mails, Briefe/Dokumente — Daten vom verknüpften `contact_id`. Je Eintrag Link „Öffnen“ in bestehende CRM-Ansicht. Leerzustand: „Keine Einträge“. Kein neues Ticket-System. Katalog-UI. | unten |
| **KB11** | Im Panel „Instanz“ oder Unterbereich Login-Schutz: Tabelle aktueller IP-Fehlversuche/`dg_login_attempts`-Lage der Kundeninstanz (soweit angebunden). Button **„Fehlversuche löschen / IP entsperren“** (Katalog). Bestätigung vor Reset. **Keine** User-Konto-Sperre nach N Fehl-Logins bauen. Selftest/Mock. | unten |
| **KB12** | Im Panel „Support“: sichtbarer Katalog-Button **„Support-Ansicht öffnen“** (Label klar für Endnutzer). Klick öffnet Support-Bildschirm-URL in neuem Tab (Config/Platzhalter-URL erlaubt, z. B. Setting am KDV-Kunden oder Instanz-Default). Kurztext unter dem Button: wofür der Button ist. Zusätzlich 5–10 Zeilen Spec: nur self-host, kein Cloud-Key-SaaS. Live-Video-Stream ist in dieser ID **nicht** Pflicht — Button + URL-Platzhalter + Spec reichen. | unten |
| **KB13** | KDV-Provision (UI/Service): statt All-Inkl-Full-Tree-Default den GEX-Pfad nutzen (`gex-provision-kunde-instance.sh` / DS6). Ergebnis: Hülle angelegt (oder Dry-Run dokumentiert), Install-URL `https://{fqdn}/install.php` angezeigt, KDV-Status bis „CRM installiert“ nachvollziehbar. Voraussetzung SI* erledigt. Kein IQ-Produktiv-Cutover ohne Freigabe. Selftest/Dry-Run. | unten |
| **KB14** | Closeout ohne neue Features: alle erledigten IDs im Status `[x]`; `TODOS.md` aktuell; Smoke-Notiz Mensch auf `dg.ganz-om.de` (Akte öffnen, sichtbare Panels stichproben). PR ohne Merge. | unten |

---

## Prompts (nummeriert — 1:1 kopieren)

### SI0

```
Mini-ID SI0 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur SI0 ausführen — keine anderen Mini-IDs implementieren.
3. Nur SI0: Spec/Statushaken und TODOS-Verweis prüfen oder nachziehen. Kein PHP.
4. Test: Plan-Datei vorhanden, Verweis in TODOS sichtbar.
5. Dokumentation: Status SI0 [x] im Plan.
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Shared-Core-Installer-Serie SI* ist im Plan und in TODOS als Block verankert, ohne Codeänderung.
```

### SI1

```
Mini-ID SI1 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur SI1 ausführen — keine anderen Mini-IDs implementieren.
3. Nur SI1 implementieren:
   - Datei deploy/shared-core/public-install.php.example anlegen (Stub setzt DG_INSTANCE_ROOT, lädt Shared-Installer analog public-index Stub).
   - bin/gex-provision-kunde-instance.sh kopiert Stub nach instances/<fqdn>/public/install.php.
   - deploy/shared-core/README.md kurz ergänzen.
   - Nicht: Locals-Schreibpfade in bin/install.php (das ist SI2).
4. Test: Stub-Datei existiert; Provision dry-run erwähnt install.php; optional kleiner Selftest.
5. Dokumentation: Plan-Status SI1 [x] + kurze Notiz welche Dateien.
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Jede neue Shared-Core-Hülle hat public/install.php; Browser-URL /install.php startet den Wizard aus dem Shared-Code.
```

### SI2

```
Mini-ID SI2 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur SI2 ausführen — keine anderen Mini-IDs implementieren.
3. Nur SI2 implementieren:
   - bin/install.php: database.local.php, app.local.php, Storage, .installed nur über DG_INSTANCE_ROOT / dg_instance_path / DG_STORAGE.
   - Installer-Boot kennt Instanz-Root (wie bootstrap.php aus nginx/Env).
   - Verboten: Locals nach shared/config bzw. DG_ROOT/config schreiben.
   - Kein KDV-Code.
4. Test: Selftest oder Quelltext-/Pfadprüfung der Write-Ziele.
5. Dokumentation: Plan-Status SI2 [x] + kurze technische Notiz.
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Nach dem Wizard liegen Locals und Lock nur in der Instanz-Hülle; shared/config bleibt ohne Kunden-Locals.
```

### SI3

```
Mini-ID SI3 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur SI3 ausführen — keine anderen Mini-IDs implementieren.
3. Nur SI3 implementieren:
   - Systemcheck im Wizard prüft Instanz-config und Instanz-storage auf Beschreibbarkeit.
   - Offline-Selftest (z. B. bin/shared-install-si3-selftest.php): Stub-Vorlage, Instanz-Schreibpfade, kein Locals-Write nach shared/config.
4. Test: Selftest muss grün laufen.
5. Dokumentation: Plan-Status SI3 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Automatischer grüner Selftest beweist Stub + korrekte Instanz-Schreibpfade des Installers.
```

### SI4

```
Mini-ID SI4 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur SI4 ausführen — keine anderen Mini-IDs implementieren.
3. Nur SI4: Docs pflegen in deploy/shared-core/README.md, docs/KDV-TODO.md, kurzer Absatz docs/SHARED-CORE-REST-PLAN.md. Inhalt: neue Instanz = Hülle + /install.php. Kein PHP.
4. Test: Links und Formulierungen stimmen, kein Widerspruch Full-Tree als Default.
5. Dokumentation: Plan-Status SI4 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Ops/Agent findet schriftlich den Shared-Core-Install-Weg (Hülle + install.php) ohne All-Inkl-Full-Tree als Soll.
```

### SI5

```
Mini-ID SI5 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur SI5 ausführen — keine anderen Mini-IDs implementieren.
3. Nur SI5: Live-Smoke auf freigegebenem Probe/Test-Host — leere Hülle, /install.php Wizard durch, Lock gesetzt, /login 200, Locals nur Instanz. Kein Feature-Umbau. Kein office.iqstrom.com ohne Extra-Freigabe. Keine Secrets in Git.
4. Test: Smoke-Checkliste abarbeiten.
5. Dokumentation: Smoke-Notiz (Datum, Host, Ergebnis) + Plan-Status SI5 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Es gibt eine dokumentierte erfolgreiche Neuinstallation über Shared-Core-Installer auf einem Test-Host.
```

### KB0

```
Mini-ID KB0 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur KB0 ausführen — keine anderen Mini-IDs implementieren.
3. Nur KB0: Verweise in TODOS.md und docs/KDV-TODO.md auf diesen Plan prüfen/nachziehen. Kein Feature-Code.
4. Test: Links öffnen/stimmen.
5. Dokumentation: Status KB0 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: KDV-Umsetzung zeigt klar auf diesen Mini-ID-Plan, nicht nur auf die Legacy-KDV-TODO-Liste.
```

### KB1

```
Mini-ID KB1 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur KB1 ausführen — keine anderen Mini-IDs implementieren.
3. Nur KB1: docs/SERVER-DOMAIN-DATENBANK.md und Kopf docs/KDV-TODO.md anpassen — dg.ganz-om.de = Betreiber-CRM inkl. KDV; keine Domain kdv.…; dg.ganz-soft.de = Code-Kern. Nur Docs.
4. Test: Domaintabelle ohne Widerspruch lesen.
5. Dokumentation: Plan-Status KB1 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Schriftlich eindeutig: wo KDV läuft (dg.ganz-om.de) und dass es keine eigene KDV-Subdomain gibt.
```

### KB2

```
Mini-ID KB2 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur KB2 ausführen — keine anderen Mini-IDs implementieren.
3. Nur KB2 implementieren:
   - Migration: contact_id (FK) an dg_kdv_customers.
   - KdvCustomerRepository laden/speichern.
   - KDV-Formular: Kontakt suchen/wählen und speichern (UI-Katalog).
   - Selftest speichern+lesen.
   - Nicht: Pflichtlücken (KB4), keine zweite Kontakttabelle.
4. Test: Selftest grün.
5. Dokumentation: Plan-Status KB2 [x] + Notiz Spaltenname.
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Am KDV-Kunden hängt ein CRM-Kontakt der Betreiber-Instanz; Formular kann die Verknüpfung setzen.
```

### KB3

```
Mini-ID KB3 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur KB3 ausführen — keine anderen Mini-IDs implementieren.
3. Nur KB3 implementieren:
   - KDV-Detailseite als Akte mit Panels: Stammdaten, Instanz, Pflichtlücken, Lizenz, Rechnungen, Kommunikation, Support.
   - Leerhinweise in noch leeren Panels erlaubt.
   - Keine CRM-Versionszeile.
   - UI-Katalog / Guard.
   - Keine Remote-Lücken-/Lizenz-Logik (spätere IDs).
4. Test: Seite rendert; UI-Guard wenn Views geändert.
5. Dokumentation: Plan-Status KB3 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Admin öffnet einen KDV-Kunden und sieht eine Akte mit den genannten Panel-Blöcken, ohne Versionsanzeige.
```

### KB4

```
Mini-ID KB4 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur KB4 ausführen — keine anderen Mini-IDs implementieren.
3. Nur KB4 implementieren:
   - Panel Pflichtlücken füllen: Liste fehlender Pflichtfelder der Kundeninstanz (z. B. Zeile „Steuernummer fehlt“).
   - Nur lesen/anzeigen, kein stilles Write in Kunden-DB.
   - Selftest mit Fixture „Feld fehlt“.
   - Keine Versionsanzeige.
4. Test: Selftest grün; Texte ohne Plan-Codes.
5. Dokumentation: Plan-Status KB4 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Support sieht in der KDV-Akte konkret, welche Pflichtangaben in der Kundeninstanz fehlen (Beispiel Steuernummer).
```

### KB5

```
Mini-ID KB5 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur KB5 ausführen — keine anderen Mini-IDs implementieren.
3. Nur KB5 implementieren:
   - Fehlende Pflichtnachweise/Dokumente der Kundeninstanz als Liste im Lücken-Bereich anzeigen.
   - Kein Upload von KDV zur Kundeninstanz.
   - Selftest.
4. Test: Selftest grün.
5. Dokumentation: Plan-Status KB5 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Support sieht in KDV, welche Pflichtnachweise in der Kundeninstanz noch fehlen.
```

### KB6

```
Mini-ID KB6 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur KB6 ausführen — keine anderen Mini-IDs implementieren.
3. Nur KB6 implementieren:
   - Panel Instanz: Badge/Text Erreichbar vs. Nicht erreichbar (HTTP-Check Login-URL).
   - Liste/Tabelle letzter kritischer Fehler (begrenzt).
   - Keine Versionsnummer.
   - Selftest oder Mock.
4. Test: Selftest/Mock grün.
5. Dokumentation: Plan-Status KB6 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: In der Akte steht sichtbar, ob die Kundeninstanz erreichbar ist, plus eine kurze Fehlerliste.
```

### KB7

```
Mini-ID KB7 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur KB7 ausführen — keine anderen Mini-IDs implementieren.
3. Nur KB7 implementieren:
   - Panel Lizenz: Status + Sperrgrund anzeigen.
   - Buttons: Sperren, Entsperren, Lizenz prüfen/reparieren (License-Server).
   - Keine Rechnungs-Auto-Sperre (KB9). Keine Secrets in Git. Selftest.
4. Test: Selftest grün.
5. Dokumentation: Plan-Status KB7 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Betreiber kann in KDV den Lizenzstatus sehen und die Instanz per Button sperren, entsperren oder prüfen.
```

### KB8

```
Mini-ID KB8 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur KB8 ausführen — keine anderen Mini-IDs implementieren.
3. Nur KB8 implementieren:
   - Panel Rechnungen: Tabelle aus CRM-Belegen/OPOS am verknüpften Kontakt (Datum, Nummer, Betrag, Status).
   - Fokus Hosting/Lizenz; Heuristik dokumentieren falls nötig.
   - Kein neues Invoice-Modul, kein Buchen. Selftest.
4. Test: Selftest grün.
5. Dokumentation: Plan-Status KB8 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: In der KDV-Akte sieht man die relevanten Rechnungen des SaaS-Kunden mit Zahlungsstatus aus der Betreiber-Buchhaltung.
```

### KB9

```
Mini-ID KB9 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur KB9 ausführen — keine anderen Mini-IDs implementieren.
3. Nur KB9 implementieren:
   - Zähler unbezahlte Hosting-/Lizenz-Rechnungen; bei >= 3 Auto-Sperre (block_reason).
   - Manuelle Sperre/Entsperre (KB7) bleibt; Audit schreiben.
   - Selftest: 2 offen = keine Auto-Sperre, 3 offen = Sperre.
   - Kein User-Login-Lockout.
4. Test: Selftest grün.
5. Dokumentation: Plan-Status KB9 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Ab der dritten unbezahlten Hosting-/Lizenz-Rechnung wird die Kundeninstanz automatisch gesperrt; der Vorgang ist nachvollziehbar.
```

### KB10

```
Mini-ID KB10 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur KB10 ausführen — keine anderen Mini-IDs implementieren.
3. Nur KB10 implementieren:
   - Panel Kommunikation: Blöcke/Tabs Telefonate, Mails, Briefe/Dokumente vom contact_id.
   - Pro Zeile Link Öffnen in bestehende CRM-Ansicht.
   - Leerzustand-Text. Kein Ticket-System. Katalog-UI.
4. Test: Render; Selftest wenn sinnvoll.
5. Dokumentation: Plan-Status KB10 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: In der KDV-Akte sieht man Anrufe, Mails und Briefe des verknüpften Kontakts und kann sie im CRM öffnen.
```

### KB11

```
Mini-ID KB11 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur KB11 ausführen — keine anderen Mini-IDs implementieren.
3. Nur KB11 implementieren:
   - Anzeige IP-Fehlversuche / LoginThrottle-Lage der Kundeninstanz.
   - Button „Fehlversuche löschen / IP entsperren“ mit Bestätigung.
   - Keine User-Konto-Sperre nach N Fehl-Logins. Selftest/Mock.
4. Test: Selftest/Mock grün.
5. Dokumentation: Plan-Status KB11 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Support sieht IP-Login-Sperren der Kundeninstanz und kann sie per Button zurücksetzen.
```

### KB12

```
Mini-ID KB12 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur KB12 ausführen — keine anderen Mini-IDs implementieren.
3. Nur KB12 implementieren:
   - Im Panel Support: Button „Support-Ansicht öffnen“ (Katalog .dg-button).
   - Klick öffnet konfigurierbare/platzhalter Support-URL in neuem Tab.
   - Kurzer Hilfetext unter dem Button.
   - 5–10 Zeilen Spec: self-host, kein Cloud-Key-SaaS.
   - Live-Streaming nicht Pflicht — Button + URL + Spec reichen.
4. Test: Button sichtbar; Link-Ziel gesetzt; Spec-Absatz vorhanden; UI-Guard.
5. Dokumentation: Plan-Status KB12 [x] + Spec-Absatz.
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: In der KDV-Akte gibt es einen sichtbaren Button „Support-Ansicht öffnen“, der die Support-URL startet; daneben steht die erlaubte Technik kurz beschrieben.
```

### KB13

```
Mini-ID KB13 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur KB13 ausführen — keine anderen Mini-IDs implementieren. Prüfen: SI* erledigt.
3. Nur KB13 implementieren:
   - KDV-Provision nutzt GEX Shared-Core-Hülle (gex-provision / DS6), nicht All-Inkl-Full-Tree-Default.
   - Install-URL https://{fqdn}/install.php anzeigen.
   - Status bis „CRM installiert“ nachvollziehbar.
   - Kein IQ-Produktiv-Cutover ohne Freigabe.
4. Test: Selftest und/oder Dry-Run.
5. Dokumentation: Plan-Status KB13 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Aus KDV heraus entsteht (oder dry-run plant) eine GEX-Hülle und die Install-URL ist im KDV sichtbar.
```

### KB14

```
Mini-ID KB14 laut docs/KDV-BETREIBER-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/KDV-BETREIBER-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur KB14 ausführen — keine anderen Mini-IDs implementieren.
3. Nur KB14: Closeout — Statushaken, TODOS, Smoke-Notiz Mensch auf dg.ganz-om.de (Akte/Panels stichproben). Keine neuen Features.
4. Test: Smoke-Checkliste abhaken.
5. Dokumentation: Plan-Status KB14 [x] + Abschlussnotiz.
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Serie ist dokumentiert abgenommen; Mensch prüft den PR und merged.
```

---

## Abnahme (nach allen IDs)

- Shared-Core-Install: Stub + Instanz-Locals + Smoke SI5 ✅  
- KDV nur auf `dg.ganz-om.de` ✅  
- Pflichtlücken-Panel statt Versionszeile ✅ · KB4 Feld-Lücken ✅ · KB5 Nachweise ✅  
- Lizenz-Buttons + Auto-Sperre ≥3 Hosting/Lizenz ✅  
- Rechnungen/Kommunikation aus CRM ✅  
- IP-Throttle-Button; kein User-Lockout ✅  
- Button „Support-Ansicht öffnen“ ✅  
- Provision GEX ✅  
- Closeout KB14 + Smoke-Checkliste Mensch ✅ (Akte-Stichprobe Mensch nach Deploy/Merge)  

