# IQ Strom GmbH + Hetzner — Implementierungs-ToDo

> **Stand:** 2026-11-08 (Phase A tokenarm: [`PHASE-A-REST-PLAN.md`](PHASE-A-REST-PLAN.md); Lohn: zuerst Lexware-Office-Niveau, Baulohn später)  
> **Ziel:** DG CRM als CRM+FiBu (+ Lohn) — Einsatz u. a. **IQ Strom GmbH** (Cloud, ≥3 Nutzer remote; perspektivisch ohne Steuerberater).  
> **Reihenfolge:** A jetzt → B Hetzner → C nach Umzug → D Lohn / Jahresblock / Rest.  
> Detailquellen: [`TODOS.md`](TODOS.md) · [`VOR-HETZNER-CHECK.md`](VOR-HETZNER-CHECK.md) · [`ELSTER-ERIC-TODO.md`](ELSTER-ERIC-TODO.md) · [`TESTLISTE-2026-09-22.md`](TESTLISTE-2026-09-22.md) · [`buchhaltung-todo.html`](buchhaltung-todo.html) · [`MULTI-FIRMA-KONZEPT.md`](MULTI-FIRMA-KONZEPT.md) · [`LOHNABRECHNUNG-ERWEITERUNG.md`](LOHNABRECHNUNG-ERWEITERUNG.md) · [`ERP-ERWEITERUNG-LASTENHEFT-V2.md`](ERP-ERWEITERUNG-LASTENHEFT-V2.md)  
> **Phase A tokenarm (1 Chat = 1 Mini-ID):** [`PHASE-A-REST-PLAN.md`](PHASE-A-REST-PLAN.md)

**Hinweis Behörden:** Keine Finanzamt-„Softwarefreigabe“. Extern: ELSTER-ID ✅ `34573`, Softwarezertifikat, ERiC, Hetzner-AVV. **Lohn:** ITSG erst für direkten SV-Versand aus DG (Stufe B). **Baulohn** ist Produktfeature **nach** Normal-Lohn (Stufe C), nicht an die IQ-Strom-SOKA-Jahresprüfung gekoppelt.

---

## A · Jetzt (vor Hetzner) — erledigen in diesem Zustand

> **Mini-Schritte (1 Chat = 1 ID):** [`PHASE-A-REST-PLAN.md`](PHASE-A-REST-PLAN.md) — PA1…PA6.

### A1 · GoBD / Belege / FiBu-Härte (Blocker für Produktiv-FiBu)

> **Stand PA1e (2026-11-08):** A1 **vollständig abgehakt** — GoBD-Kern ✅ · Druck §14/gemischt/Klauseln ✅ PA1a–c · PV-Automatik ✅ PA1d · Haken-Nachzug ✅ PA1e.  
> Nachweis Druck: [`USTG-14-DRUCKSTICHPROBE.md`](USTG-14-DRUCKSTICHPROBE.md) · Tokenarm: [`PHASE-A-REST-PLAN.md`](PHASE-A-REST-PLAN.md)

- [x] **GoBD Änderungshistorie / Unveränderbarkeit** schließen  
  Ausgang: Revision/Storno; Eingang nach Buchung gesperrt; manuelle Buchung = Gegenbuchung (kein DELETE).  
  → [`VOR-HETZNER-CHECK.md`](VOR-HETZNER-CHECK.md) §3 · [`FIBU-VERKAUFSREIFE.md`](FIBU-VERKAUFSREIFE.md)
- [x] **Stichprobe §14 UStG** je Dokumentart (Angebot, AB, Rechnung, Schluss, Gutschrift) — Druck/PDF  
  → ✅ PA1a 2026-11-08 Dev `ganz-om.de` · [`USTG-14-DRUCKSTICHPROBE.md`](USTG-14-DRUCKSTICHPROBE.md) · Gutschrift-Titel-Fix
- [x] **Stichprobe gemischte Steuersätze** 19 % / 7 % / 0 % auf einem Beleg — ✅ PA1b 2026-11-08 Dev
- [x] **§19 / §13b / PV §12 Abs. 3** Klauseln am Druck prüfen (Firma-Flags) — ✅ PA1c 2026-11-08 Dev · [`USTG-14-DRUCKSTICHPROBE.md`](USTG-14-DRUCKSTICHPROBE.md)
- [x] **PV-Automatik:** bei Firma-Flag Photovoltaik und 0 %-Zeilen Hinweis §12 Abs. 3 im Druck/PDF/E-Mail wie bei §19 (Firmenstatus, nicht Beleg-Checkbox) — ✅ PA1d · `VoucherDocumentPrintService` + `bin/pv-legal-clause-selftest.php`
- [x] **ARAP:** automatischer Prozent-Vorschlag aus Liefer-/Belegdatum (Restlaufzeit) ist im Belegformular-Code vorhanden.
  Wichtig Jahresabschluss: kein zweiter ARAP-Prozess bauen — `VoucherAccrual` splittet die Belegbuchung und `LedgerPostingService` erzeugt die Auflösung zum 01.01. des Folgejahres; der Jahresabschluss sperrt/übernimmt danach nur die bestehenden Buchungen.
  → `assets/js/buchhaltung-belege.js` · `src/Accounting/VoucherAccrual.php` · `src/Accounting/LedgerPostingService.php`
- [x] **Kontohinweise** redaktionell geprüft (SKR-Hilfetexte) — Bewirtung: 70-%-Grenze als Betriebsausgabenabzug, Vorsteuer nicht pauschal kuerzen

### A2 · Manuelle Tests (ganz-soft.de / Master)

> **Stand PA2k (2026-11-08):** A2 **vollständig abgehakt** — PA2a–j ✅ auf Dev `ganz-om.de` · Nachzug ✅ PA2k.  
> Live-IMAP/SMTP und Briefpapier-UI-Pixel bleiben Instanz-/Deploy-Themen (nicht A2-Blocker).  
> Tokenarm: [`PHASE-A-REST-PLAN.md`](PHASE-A-REST-PLAN.md)

- [x] Belegkette Angebot → AB → LS → Rechnung → Schlussrechnung — ✅ PA2a 2026-11-08 Dev  
  → Hauptkette Angebot→AB→LS→Abschlag→Schluss (Rest 833 € nach 357 € Abschlag); Nebenkette …→Rechnung  
  → [`BUCHHALTUNG-BELEGKETTE.md`](BUCHHALTUNG-BELEGKETTE.md) · [`TESTLISTE-2026-09-22.md`](TESTLISTE-2026-09-22.md) §6
- [x] Dokumentstatus / Filter / Freitext / Klauseln / Skonto / Mahnung / Teilzahlungen / OPOS — ✅ PA2b 2026-11-08 Dev  
  → Status draft→sent→accepted/billed · Filter · Druck Freitext+§13b · Skonto-Stufen · Teilzahlung/OPOS · Mahn-Candidates (SMTP Dev aus)  
  → Fixes: `PaymentTermsService::tierForPaymentDate` (engste Stufe) · `DunningService` Spalte `email_2`
- [x] **Bank Geisterumsätze** erkennen + manuell ausblenden (Migration 064) — ✅ PA2c 2026-11-08 Dev  
  → `duplicate_open` + `payment_exists` erkannt · `hideGhost` → `ignored` · classify ohne Auto-Hide · `insertOrSkip` Duplikat
- [x] UStVA: Nullmeldung, Berichtigung, §13b-Kennziffern, ELSTER-CSV-Export — ✅ PA2d 2026-11-08 Dev  
  → Nullmeldung leerer Monat · Berichtigung-Flag · §13b KZ 48/67 (Bau 19 %) · ELSTER-CSV (BOM + Steuernummer)  
  → Fix: `UstvaReportService` KZ als String (PHP-int-Keys → `strnatcmp`-Crash)
- [x] Jahresabschluss-Checkliste + Jahr sperren / Saldenvortrag (operativ) — ✅ PA2e 2026-11-08 Dev  
  → Checkliste 7 Punkte (Warnungen blockieren nicht) · n. a. Urlaubsrückstellung · closeYear 2097 + Saldenvortrag 2098 · Jahressperre Manual-Ledger · reopen + Cleanup
- [x] DATEV EXTF + Beleg-ZIP Stichprobe (Berater/Mandant) — ✅ PA2f 2026-11-08 Dev  
  → EXTF 700/21 Buchungsstapel (63 Zeilen) · Beleg-ZIP (EXTF+Stammdaten+document.xml; keine Attachments auf Dev) · Steuerberater-Paket (EXTF/UStVA/EÜR/SuSa/Beleg-ZIP)  
  → Hinweis: Berater/Mandant auf Dev war leer — Smoke mit Temp-Nummern, Settings danach wieder leer
- [x] Zeiterfassung Z2–Z6 Smoke (Stempel, Schichten, Urlaub, Rückstellungen, Lohn-Export) — ✅ PA2g 2026-11-08 Dev  
  → Stempel+Aggregation+Monatsblatt+Korrektur · Schicht-Soll · Urlaub/Krankheit+Attest · Rückstellung Preview/CSV/Buchung · Lohn CSV/DATEV-Block/DATEV/Lex  
  → [`TESTLISTE-2026-09-22.md`](TESTLISTE-2026-09-22.md) §0–5
- [x] Kichel Smoke — ✅ PA2h 2026-11-08 Dev  
  → Widget+Assets · Nav-Aliase 7/7 · USt-ID/Pflichtseiten/Backup · Skonto PHP 23,80 · Protokoll record/list (`dg_kichel_log`)
- [x] Kommunikation Postfächer Smoke (falls noch nicht) — ✅ PA2i 2026-11-08 Dev  
  → Menü Kommunikation · Liste/Cards · Shared Lesen vs Senden · Ordner-Defaults · lokale Nachricht+Suche+Kontakt/Beleg · Compose-Validierung · Auth-Fehlertexte  
  → Hinweis: Dev ohne echte IMAP-Postfächer; Live-Anhang/SMTP-Versand erst mit Instanz-Credentials  
  → [`KOMMUNIKATION-POSTFAECHER-TODO.md`](KOMMUNIKATION-POSTFAECHER-TODO.md)
- [x] Dokumentenverfasser Smoke — ✅ PA2j 2026-11-08 Dev  
  → Menü/Draft/Kontakt+Beleg-Link/Export TXT·MD·DOCX·PDF-HTML · Finalize/Reopen/Archiv/Versionen · `bin/smoke-dokumentenverfasser.php` SMOKE_OK  
  → Fix: `SettingsStore::ensureTable` ohne Implicit-Commit + `WriterDocument::fromRow` ohne Letterhead mid-txn  
  → [`DOKUMENTENVERFASSER-TODO.md`](DOKUMENTENVERFASSER-TODO.md)

### A3 · Vor-Hetzner Infrastruktur (ohne ERiC)

> **Stand PA3d (2026-11-08):** A3 Doc-Mini-IDs PA3a–f ✅ · **Hetzner-AVV unterzeichnet** ✅ 07.11.2026 (v1.2) · TÜV-TOM-Audit-PDF ✅ · Standort **Finnland HEL1** · **PB1–PB3 ✅** 2026-11-12 · **SC3–SC7 ✅** (SC7b/c 2026-12-05) · **PB4a–c ✅** 2026-12-06 · **`office.iqstrom.com` nicht über PB4** (eigener Weg).  
> Tokenarm: [`PHASE-A-REST-PLAN.md`](PHASE-A-REST-PLAN.md) · AVV: [`HETZNER-AVV-TOM-CHECKLISTE.md`](HETZNER-AVV-TOM-CHECKLISTE.md)

- [x] **Shared-Core-Ordnerplan** dokumentiert (Ist Full-Tree-Sync · Ziel Shared+Instanz) — ✅ PA3a 2026-11-08  
  → [`VOR-HETZNER-CHECK.md`](VOR-HETZNER-CHECK.md) §1.1  
  → Umsetzung Mini-IDs: [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) (**SC0–SC7 ✅** 2026-12-05 · **PB4a–c ✅**)  
- [x] **Backup/Restore-Test** + Notiz — ✅ PA3b 2026-11-08 (Dev `ganz-om.de`, Staging-Restore, kein Live-DB-Overwrite)  
  → [`BACKUP-RESTORE-TEST.md`](BACKUP-RESTORE-TEST.md) · Konzept: [`CRON-AUTOSTART.md`](CRON-AUTOSTART.md)
- [x] **Asset-Minify** im Deploy — App: `dg.app.min.css` via `bin/minify-dg-css.sh` (rsync/sftp/`deploy.bat`); `dg.min.css` = Offline-Stub  
  → Selftest `bin/asset-css-minify-selftest.php` ✅ 2026-11-08 (PA3c) · [`VOR-HETZNER-CHECK.md`](VOR-HETZNER-CHECK.md) §2
- [x] **Hetzner-AVV / TOMs** — ✅ PA3d + Org-Nachweis 2026-11-08  
  → AVV aktiv **07.11.2026** · Version **1.2** (16.02.2026) · TÜV-Bericht 63017991-01 (19.02.2026)  
  → PDFs **nicht in Git** · Status [`HETZNER-AVV-TOM-CHECKLISTE.md`](HETZNER-AVV-TOM-CHECKLISTE.md) Abschnitt D
- [x] Deploy-Pipeline auf neuen Host vorbereiten (rsync/SSH, ohne Cutover) — ✅ PA3e 2026-11-08  
  → [`DEPLOY-PIPELINE-PREP.md`](DEPLOY-PIPELINE-PREP.md)

### A4 · IQ Strom GmbH — Instanz vorbereiten (noch Kasserver oder parallele Domain ok)

> **Stand PA4i (2026-11-08):** A4 **vollständig abgehakt** — PA4a–h ✅ auf `office.iqstrom.com` · Haken-Nachzug ✅ PA4i.  
> Offen außerhalb A4: Nutzer-Aktivierung (Links in `storage/pa4d-invite-links.txt`, keine Mail versendet) · Lexoffice-Import (nach Checkliste PA4f).  
> Tokenarm: [`PHASE-A-REST-PLAN.md`](PHASE-A-REST-PLAN.md)

- [x] **CRM-Instanz IQ Strom** auf **`office.iqstrom.com`** (All-Inkl `w01f1176`) — ✅ PA4a–h 2026-11-08  
  → Code-Sync vom Kern `dg.ganz-soft.de` → Instanz (`bin/sync-crm-to-iqstrom.sh`); `index.php` MD5 = Kern; `/login` HTTPS 200; Wartung `/` 503  
  → ✅ KAS-DB + `config/database.local.php` / `app.local.php` (Secrets `IQ_CRM_DB_*`, nicht in Git) · Schema damals bis alte Kassen-IDs `155_*` (CLI `php83`); nach Master-Merge Nummern `145`–`158` (Kasse) + `159`–`160` (Fließlinie) · Install-Lock gesetzt  
  → ✅ Firmendaten/Flags/Benutzer/Nummern/Bank/Logo = PA4b–e · Domain/TLS = PA4h  
  → kein Sondercode / kein Tenant-Hardcode
- [x] Firmendaten GmbH: Steuernummer, USt-IdNr., Finanzamt Bad Kissingen, Gewinnermittlung **Bilanz**, SKR04 — ✅ PA4b 2026-11-08 (Instanz-DB `office.iqstrom.com`; Quelle Impressum + JA2024-Protokoll)
- [x] Steuerliche Sonderfälle aktivieren: **Photovoltaik §12 Abs. 3**, **§13b Bauleistung** — ✅ PA4c 2026-11-08 (`office.iqstrom.com` Firmeneinstellungen)
- [x] ≥ **3 Benutzer** + Rechte (Buchhaltung / Angebote / Admin) — ✅ PA4d 2026-11-08 · Aktivierungslinks auf Server `storage/pa4d-invite-links.txt`
- [x] Nummernkreise, Bankverbindung, Briefpapier/Logo — ✅ PA4e 2026-11-08  
  → Nummern: `RE-/AN-/…-{JJJJ}{MM}-{NR}` ab Zähler **5000** (Lücke zu Lexoffice ≤0338) · Bank: VR-Bank Main-Rhön FirmenKonto (Auszug) · Logo/Briefpapier aus Website-Upload (Instanz-Medienbibliothek)
- [x] Migrationskonzept Lexoffice → DG: Kontakte, Artikel, offene Belege, Bank (CSV/Excel) — Checkliste ✅ PA4f 2026-11-08  
  → [`LEXOFFICE-DG-MIGRATION.md`](LEXOFFICE-DG-MIGRATION.md) · Parallelbetrieb = PA4g
- [x] **Parallelbetrieb** festlegen: Zeitraum Lex + DG (1–2 Monate), Originalbeleg-Regel — ✅ PA4g 2026-11-08  
  → [`LEXOFFICE-DG-PARALLELBETRIEB.md`](LEXOFFICE-DG-PARALLELBETRIEB.md) · Instanz trägt Stichtage ein
- [x] Domain/TLS: Subdomain + DB + Let's Encrypt aktiv — ✅ PA4h 2026-11-08  
  → DNS A `85.13.136.84` · Zertifikat CN `office.iqstrom.com` (+ `www`) bis **2027-01-30** · HTTPS `/login` 200 + HSTS · `home_url=https://office.iqstrom.com`  
  → Hinweis: HTTP ohne Force-Redirect (wie `dg.ganz-soft.de` / `ganz-om.de`); optional später KAS „HTTPS erzwingen“  
  → [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md) · SSH [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md) (`IQ_ALLINKL_*`)

### A5 · Kleine FiBu-Fixes (jetzt sinnvoll)

- [x] **Soll-/Ist-Versteuerung** inkl. FA-Bescheid, UStVA nach Zahlung, Verrechnungskonto — [`UST-IST-SOLL-VERSTEUERUNG.md`](UST-IST-SOLL-VERSTEUERUNG.md)
- [x] **GoBD-Prüferexport** + Verfahrensdoku-Vorlage — [`FIBU-VERKAUFSREIFE.md`](FIBU-VERKAUFSREIFE.md)
- [x] GmbH-Hinweise: Jahresabschluss-UI nicht als „EÜR ohne Kanzlei“ bei GmbH/Bilanz — ✅ 2026-11-08 PA5a (`views/modules/buchhaltung-jahresabschluss.php`)
- [x] ZUGFeRD-Ausgang: Entscheidung dokumentiert — PDF + XRechnung-XML bewusst behalten; Factur-X-Einbettung = D2  
  → [`ZUGFERD-AUSGANG-ENTSCHEIDUNG.md`](ZUGFERD-AUSGANG-ENTSCHEIDUNG.md) (PA5b ✅ 2026-11-08)
- [x] E-Rechnung §13b: XRechnung Reverse-Charge → Kategorie **AE**, BT-120/121 (`VATEX-EU-AE`) — ✅ PA5c 2026-11-08  
  → `VoucherEInvoiceXmlService` · Selftest `bin/einvoice-reverse-charge-selftest.php`

### A6 · Laufende Nebenpunkte (jetzt, niedrige Priorität neben A1–A4)

- [~] **Telefon/CTI Fritzbox:** Code ✅ · Statusnotiz ✅ PA6a 2026-11-08 · **Aktivierung Org/LAN offen**  
  → auf `office.iqstrom.com`: CTI noch **aus** (Defaults) · CallMonitor/Linphone/Bridge nur vor Ort  
  → [`CTI-FRITZBOX-STATUS.md`](CTI-FRITZBOX-STATUS.md)
- [ ] Multi-Firma Switcher Feinschliff nur falls für IQ/Holding nötig (MB1–MB4 Code ✅)
- [x] **ERP-Maschinenblock** (M0–M5) + Gemeinkosten (nicht buchungswirksam) + Maschinenwissen/Akademie — Code ✅ 2026-11-08  
  → [`ERP-ERWEITERUNG-LASTENHEFT-V2.md`](ERP-ERWEITERUNG-LASTENHEFT-V2.md) · [`ERP-REST-PLAN.md`](ERP-REST-PLAN.md) E0–E2 ✅ · M0a: [`MASCHINENBLOCK-M0A-DATENMODELL.md`](MASCHINENBLOCK-M0A-DATENMODELL.md)

---

## B · Umzug auf Hetzner (Cutover)

> **PB5a ✅** 2026-12-06 — Phase **B Cutover geschlossen** für die PB4-Hosts (PB1–PB4c + Doc-Nachzug). **`office.iqstrom.com` nicht** (eigener Weg). Offen darunter = Rest/Phase **C**, kein B-Blocker.  
> Voraussetzung war: A1–A3 weitgehend grün · **AVV ✅**.  
> Tokenarm: [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md) · Hardware: [`SERVER-MIGRATION.md`](SERVER-MIGRATION.md) · Abschalt: [`PB4C-ABSCHALTPLAN.md`](PB4C-ABSCHALTPLAN.md)

- [x] Server **Hetzner GEX45-1** bestellt — Bestellnr. **B20261107-3544202** (2026-11-07) · Standort **Finnland, HEL1** · OS **Ubuntu 26.04 LTS** · **1× Primäre IPv4**  
  → früher Favorit SX65-2 verworfen · Specs in [`SERVER-MIGRATION.md`](SERVER-MIGRATION.md) · Support HEL1 nur Englisch
- [x] **Basis grün (PB1)** 2026-11-11 — IPv4 `2.29.242.28` · IPv6 `2a01:4f9:3120:23ae::2` · Ubuntu 26.04 · Berlin · UFW 22/80/443 · SSH-Key User `deploy` · Passwort-SSH aus · Reboot ok (ohne Secrets in Git)
- [x] Server freigeschaltet / Primäre IPv4 notiert (Standort HEL1 per Bestellung bestätigt) — PB1a
- [x] OS **Ubuntu 26.04 LTS** · `Europe/Berlin` · Firewall · User `deploy` — PB1b/c
- [x] **PB2 Stack + Probe ✅** 2026-11-12 — nginx/PHP 8.5 FPM/MariaDB/certbot · shared Deploy · Probe-HTTPS **`https://crm-gex.ganz-soft.de/login`** 200 · Ollama-Proxy getrennt **`llm.ganz-soft.de`** (SKC1) · kein Produktiv-DNS-Cutover (**PB4**)
- [x] CRM probeweise auf GEX (ohne Produktiv-DNS) — PB2b/c ✅
- [x] **Shared-Core Pilot SC3 ✅** 2026-12-04 — Hülle `instances/ganz-om.de` · Storage-Symlink · nginx root=`…/public` · Smoke `/login` am Probe-Host · **kein** DNS-Cutover `ganz-om.de` · Detail [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md)
- [x] **SC4a Deploy-Ziel ✅** 2026-12-04 — Docs: rsync/scp → `/var/www/dg-crm/shared/` (PC + Cloud); All-Inkl unangetastet
- [x] **SC4b Parallel-Skript ✅** 2026-12-04 — `bin/deploy-shared-core.sh` + `deploy-shared-core.bat` · All-Inkl unangetastet
- [x] **SC4c Kurztest ✅** 2026-12-04 — Marker in `shared/assets/` → Probe-Host `/assets/` **200** · Login **200** · kein DNS-Cutover · Parent **SC4 ✅**
- [x] **SC5a Checkliste ✅** 2026-12-04 — Docs: neue Instanz (Ordner, Locals, DB, Storage, vHost, TLS)
- [x] **SC5b/c Hüllen ✅** 2026-12-04 — `dg.ganz-om.de` · `ganz-soft.de` · `kontur-cosmetics.de` · `office.iqstrom.com` auf GEX45 (DB+Local+nginx+Smoke); **kein** DNS-Cutover (**PB4**)
- [x] **SC6a Backup-Matrix ✅** 2026-12-04 — Shared selten · Locals/DB/`crm-storage` oft · Abgleich PB3b
- [x] **SC6b Verweise ✅** 2026-12-04 — `CRON-AUTOSTART.md` + `GEX45-DISK-LAYOUT.md` → SC6a · Parent **SC6 ✅**
- [x] **SC7a Sync-Status ✅** 2026-12-04 — `sync-crm-from-master.sh` = **All-Inkl only** · GEX45 Shared Core **obsolet** (Parallel-Skript unter `bin/`, Suffix `-shared-core.sh`) · **SC7b/c ✅** 2026-12-05
- [x] **SC7b Full-Tree-Aufräumen ✅** 2026-12-05 — Liste: `pb4a-ganz-om`/`pb4a-dg-ganz-om`/`pb4a-ganz-soft.de` Staging + `shared/storage`/`logs`/SC5-Quarantäne/ldap.bak entfernt · `/login` 200 · Guard im Shared-Core-Skript unter `bin/` (Suffix `-shared-core.sh`)
- [x] **SC7c Parent-Closeout ✅** 2026-12-05 — SC0–SC7 in Plan/TODOS/IQ-STROM nachgezogen
- [x] DB-Dump Kasserver → Import · `storage/` migrieren — **PB4a ✅** 2026-12-05 (`ganz-om.de` / `dg.ganz-om.de` / `ganz-soft.de` / `dg.ganz-soft.de` / `kontur-cosmetics.de`) · **`office.iqstrom.com` bewusst nicht** (eigener Weg, kein PB4a)
- [ ] Cronjobs (`cron.php`, Mitarbeiter-Purge) — Rest **nach B** (GEX Shared Core / Instanz-Cron; kein PB4-Blocker)
- [x] DNS Cutover ✅ (aktive Hosts) · **48 h Monitoring grün** 2026-12-06 (nichts Auffälliges) — **PB4b ✅** · SMTP-Nachzug bei Bedarf · IQ Strom nicht in PB4b
- [x] Kasserver-Instanzen read-only / abschalten — **PB4c ✅** 2026-12-06 · [`PB4C-ABSCHALTPLAN.md`](PB4C-ABSCHALTPLAN.md) (IQ nicht)
- [ ] `config/elster.local.php` auf Server (nicht in Git) — Phase **C** / ERiC
- [ ] Alle Instanzen syncen inkl. **IQ Strom**-Instanz — IQ = **eigener Weg** (nicht PB4/PB5)

---

## C · Nach Hetzner — als Nächstes

### C1 · ELSTER / ERiC live (UStVA)

- [ ] ERiC Linux laden, Lizenz, `/opt/eric/`, Worker  
  → [`ELSTER-ERIC-TODO.md`](ELSTER-ERIC-TODO.md) Phase 2–3
- [ ] Test-Softwarezertifikat (Mein ELSTER) · Testmerker `700000004`
- [ ] `ElsterXmlBuilder` · Dry-Run · Testfinanzamt · Antwort-PDF in UI
- [ ] Produktions-Softwarezertifikat · Modus `eric` · „An Finanzamt senden“
- [ ] Abgabe-Historie `dg_elster_submissions` + AuditLog
- [ ] CSV-Fallback behalten

### C2 · Auth / Betrieb

- [x] **LDAP Phase 2 Telefonbuch (Hetzner gex45-1):** Login-Abnahmen **LP0–LP10 ❌ FEHLERHAFT** · **LT0–LT10 ✅** · Login **local** · T1–T7 FINAL · Spec [`LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md`](LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md) · Checkliste [`LDAP-OPENSTAGE-PC-CHECKLISTE.md`](LDAP-OPENSTAGE-PC-CHECKLISTE.md) (Gerätetest Mensch LT9b–d offen)  
  → [`LDAP-PHASE2-REST-PLAN.md`](LDAP-PHASE2-REST-PLAN.md) · Fach [`LDAP-INTEGRATION.md`](LDAP-INTEGRATION.md)
- [x] **Backup-Konzept Hetzner + Retention-Übersicht** — tokenarm **CB0–CB8 ✅** 2026-12-17 · [`C2-BACKUP-RETENTION-REST-PLAN.md`](C2-BACKUP-RETENTION-REST-PLAN.md) (**Ist = All-Inkl**-Zwischenziel · restic + Timer + Restore-Stichprobe · Storage Box später/**CB3 Spec behalten**)  
  · Basis: SC6a · [`PB3B-BACKUP-OFFSITE.md`](PB3B-BACKUP-OFFSITE.md) · [`BACKUP-RESTORE-TEST.md`](BACKUP-RESTORE-TEST.md)

### C3 · IQ Strom Produktiv-Schnitt

> **Tokenarm:** [`IQ-C3-CUTOVER-REST-PLAN.md`](IQ-C3-CUTOVER-REST-PLAN.md) — **IC0–IC5 ✅** · **IC6–IC11** offen (Import→Smoke→DNS→48 h · Betrieb = IC10).
> **IM12-Notiz 2026-12-17:** Install-Migration **IM0–IM12 ✅**. Nutzdaten-Weg IQ = Frisch-Install + IM-Import auf GEX — **kein** All-Inkl-Dump.
> **IC1-Notiz 2026-12-17:** DNS noch All-Inkl · GEX = SC5c-Hülle · All-Inkl HTTP/TLS-Drift = Orphan-Thema.
> **IC2-Notiz 2026-12-17:** Cutover-Checkliste verdichtet; nach IC4-Korrektur A–I **ohne** All-Inkl-Dump.
> **IC3-Notiz 2026-12-17:** Frisch-Install Testträger ✅; durch Irrläufer-Dump überschrieben, per IC4-Korrektur wieder leer/Install-fähig.
> **IC4-Notiz 2026-12-17:** **korrigiert** — All-Inkl = Spielmüll; Dump verworfen; GEX DB/Storage gewischt; Datenweg = Neu-Install + Import (Freigabe).
> **IC5-Notiz 2026-12-17:** `home_url` https · Locals da · SMTP-Ist ohne `mail.local` · nginx+LE-Prep · DNS unverändert.

- [ ] **IC\*** Cutover-Serie — Start [`IQ-C3-CUTOVER-REST-PLAN.md`](IQ-C3-CUTOVER-REST-PLAN.md) (**IC0–IC5 ✅**; weiter **Neu-Install+Import** Freigabe → IC6)
- [ ] Parallelbetrieb beenden: Cutover-Datum, Lex nur noch Archiv/Leserecht → **IC7/IC8 + IC10**
- [ ] Erste echte UStVA aus DG (erst CSV oder schon ERiC — je nach C1) → Hinweis **IC10** / Technik C1
- [ ] Schulung 3 Nutzer (Akademie-Szenarien Belege / Bank / UStVA) → **IC10**
- [x] optional: Frisch-Install GEX als Testträger (vor/ohne Produktiv-Cutover; eigene Freigabe) → **IC3** ✅ 2026-12-17

---

## D · Rest (nach C / bewusst gestaffelt)

### D0 · Lohnabrechnung (Produkt — von Anfang an vorgesehen)

**Reihenfolge fest:** zuerst **normale Lohn- und Gehaltsabrechnung** wie derzeit in **Lexware Office**, danach Automatik SV, **danach** Baulohn als eigenes Modul.  
IQ-Strom-SOKA-Jahresprüfung (Ordner `Buchhaltung/BaulohnUntersuchung/`) ist **Betrieb/Compliance** und steuert **nicht**, ob DG CRM Baulohn kann — das Produkt soll Baulohn später können.

**Heute im CRM:** nur Zeiterfassung + Lohn-**Export** (DATEV/Lex) + Upload fremder `payroll_slip` — **keine** Abrechnung.

Detailkonzept: [`LOHNABRECHNUNG-ERWEITERUNG.md`](LOHNABRECHNUNG-ERWEITERUNG.md).  
**Implementierungsplan (token-sparend, Serien L0–L10 / LB / LC):** [`LOHNABRECHNUNG-IMPLEMENTIERUNG.md`](LOHNABRECHNUNG-IMPLEMENTIERUNG.md).  
Architekturleitlinie: Strategy-Pattern fuer Berechnungs-Engines, gemeinsamer CRM-Code fuer alle Instanzen, Mandanten-/Branchenlogik ueber Stammdaten und Lohnarten.

#### Stufe A — Normaler Lohn/Gehalt (Lexware-Office-Niveau) — **zuerst bauen**

- [ ] Arbeitgeber-Stammdaten (Betriebsnummer, BG, Umlagen, Steuernummer, Bundesland)
- [ ] Beschäftigte: GF (auch sv-frei beherrschend), Angestellte Festgehalt, Mini-/Midijob
- [ ] Brutto→Netto: LSt, SolZ, KiSt, SV-Beiträge (Jahres-/Beitragspflege)
- [ ] Lohnabrechnung PDF + Lohnkonto
- [ ] Buchung freigegebener Monate ins Hauptbuch (Aufwand / Verbindlichkeiten)
- [ ] SEPA-XML fuer Nettoauszahlungen
- [ ] **Lohnsteuer-Anmeldung** per ELSTER (nach C1 / ERiC)
- [ ] SV-Beiträge und Meldewerte **vorbereiten**; Versand zunächst über **SV-Meldeportal** (Übergang ok)
- [ ] Anbindung an bestehende Zeiterfassung / Lohn-Export (Z6) wo sinnvoll

#### Stufe B — Automatik SV (nach Stufe A)

- [ ] ITSG-**Systemuntersuchung** (§ 95b SGB IV) — auch Eigenbau prüfungspflichtig
- [ ] Pilot ≥ 2 Anwender · Prod-MOD-ID · **jährliche** QS
- [ ] ITSG-Trust-Center-Schluessel / Zertifikatsbetrieb und Meldeprotokolle
- [ ] Beitragsnachweise + DEÜV-Meldungen **direkt aus DG** (ohne Portal-Manuell)
- [ ] ELStAM-Abruf / Sofortmeldung soweit für Standardlohn nötig

#### Stufe C — Baulohn / SOKA (Produktfeature — **nach** A, idealerweise nach B)

Vorgesehen für DG CRM (Mandanten mit Bau/SOKA). **Nicht** in Phase A–C FiBu; Spezifikation erst wenn Stufe A steht.

- [ ] Spec: SOKA-Beiträge, Meldungen, Winterbau/Umlagen, Tarif Bau / Sofortmeldung Bau wo nötig
- [ ] Abgrenzung: Baulohn-Lohnarten vs. Normal-Lohn; Mandanten-Flag „Baulohn aktiv“
- [ ] Implementierung Baulohn-Modul
- [ ] ITSG-/Meldewege für Baulohn-Anteile klären (ggf. Erweiterung Stufe B)

### D1 · GmbH ohne Steuerberater — Jahresblock (größtes Fach-Gap)

Ohne diese Punkte ersetzt DG Lex **nicht** vollständig für eine bilanzierungspflichtige GmbH:

- [ ] **E-Bilanz** (Taxonomie, Übermittlung)
- [ ] **Körperschaftsteuererklärung** per ELSTER
- [ ] **Gewerbesteuererklärung** per ELSTER
- [ ] **USt-Jahreserklärung** per ERiC (Phase 6)
- [ ] Anhang / Offenlegung (verkürzte Bilanz) Workflow dokumentieren
- [ ] Anlagenbuch / AfA an Abschluss anbinden — tokenarm **AF\*** [`ANLAGENBUCH-REST-PLAN.md`](ANLAGENBUCH-REST-PLAN.md) (**AF0–AF4 ✅** 2026-12-18 · Schema + CRUD + UI + optionale Artikel-Verknüpfung · weiter AF5–AF10; heute: Anschaffungsrechner + Stamm-Hooks AP6 + Karten speicherbar/UI — noch keine AfA-Buchung)

### D2 · E-Rechnung / Automatisierung

- [ ] **ZUGFeRD/Factur-X eingebettet** im Ausgangs-PDF (statt nur PDF + XML)  
  → Entscheidung/Ticket: [`ZUGFERD-AUSGANG-ENTSCHEIDUNG.md`](ZUGFERD-AUSGANG-ENTSCHEIDUNG.md)
- [ ] §13b + E-Rechnung Ende Übergangsfrist (2027/2028) absichern
- [ ] Beleg-OCR / Auto-Auslesen  
  → [`buchhaltung-todo.html`](buchhaltung-todo.html) §6
- [ ] Bank **PSD2/API**-Sync (heute CAMT/MT940-Datei)
- [ ] Auto-AB aus Angebots-Mail Feinschliff (Code teilweise da — Regression)

### D3 · Produkt / Mobile / Shop / Cloud

- [ ] **Mobile Apps** Flutter M0 → M1 Kalender → M2 Mitarbeiter  
  → [`MOBILE-APPS-PLAN.md`](MOBILE-APPS-PLAN.md)
- [ ] Amazon Business Stufe 2  
  → [`AMAZON-BUSINESS-STUFE2.md`](AMAZON-BUSINESS-STUFE2.md)
- [x] ERP-Erweiterung: Maschinen-Gemeinkosten + Maschinenwissen/Akademie (Code ✅ 2026-11-08)  
  → [`ERP-REST-PLAN.md`](ERP-REST-PLAN.md) E0–E2 · Fach: [`ERP-ERWEITERUNG-LASTENHEFT-V2.md`](ERP-ERWEITERUNG-LASTENHEFT-V2.md)
- [ ] Stripe Shop live  
  → [`SHOP-TODO.md`](SHOP-TODO.md)
- [ ] Nextcloud `cloud.ganz-om.de` / IQ-Cloud  
  → [`CLOUD-NEXTCLOUD-RESTORE.md`](CLOUD-NEXTCLOUD-RESTORE.md)
- [ ] PHP 8.5 nur falls noch relevant nach Hetzner  
  → [`PHP85-TEST-HANDOFF.md`](PHP85-TEST-HANDOFF.md)
- [ ] Multi-Firma Phase 1+ Vollausbau Holding (wenn IQ + weitere Gesellschaften)

### D4 · Architektur-Fragen (vor ELSTER Prod klären)

- [ ] Ein ERiC-Worker für alle KDV-Mandanten vs. Worker pro Kunde?
- [ ] Softwarezertifikat pro Mandant vs. zentral?
- [ ] `.pfx`-Backup offline?
- [ ] Lohn Stufe B: ERiC-Worker vs. ITSG-Annahmewege — Architektur mit D0 abstimmen

---

## Reihenfolge (Kurz)

| Phase | Fokus | Grobe Dauer |
|-------|--------|-------------|
| **A** | GoBD, Tests, IQ-Instanz, Lex-Parallel | 2–6 Wochen |
| **B** | Hetzner Cutover | **✅ PB5a** 2026-12-06 (PB4-Hosts; IQ eigener Weg) |
| **C** | ERiC UStVA, LDAP, IQ Cutover | 2–4 Wochen nach B |
| **D0 A** | Normal-Lohn wie Lexware Office (PDF, FiBu, LSt; SV via Portal) | Monate + Jahrespflege Tabellen |
| **D0 B** | SV-Automatik + ITSG | nach A |
| **D0 C** | Baulohn-Modul (Produkt) | nach A (besser nach B) |
| **D1** | E-Bilanz / KSt / GewSt | 2–4+ Monate Entwickler |
| **D2–D4** | Komfort / Mobile / Shop | laufend |

**Pragmatisch bis D1 fertig:** Tagesgeschäft in DG; Jahresabschluss GmbH weiter extern (StB) **oder** Zwischenlösung nur für Jahressteuern — nicht dauerhaft doppelte FiBu.  
**Lohn bis D0 A live:** weiter Lexware Office Lohn / externes Lohnbüro; DG nur Zeiten + Export.

---

## Erledigt (Kontext, nicht erneut bauen)

- ELSTER Hersteller-ID **34573** · Entwicklerzugang · Newsletter
- Doppelte Buchführung, SKR, Belegkette, §13b, PV-Klauseln, UStVA-CSV, DATEV, Bank CAMT/MT940, OPOS, DIY-Jahresabschluss operativ
- Zeiterfassung Z2–Z7 Code · Multi-Firma MB1–MB4 · LDAP Phase 1 Prep · Lager / Akademie Kern
Bei Abhaken: hier und ggf. kurze Notiz in [`TODOS.md`](TODOS.md) Prioritäten aktualisieren.
