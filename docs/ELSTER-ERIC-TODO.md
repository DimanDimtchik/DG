# ELSTER / ERiC — Todo nach Server-Umzug

> **Nicht vor Umzug starten** (Kasserver: kein ERiC).  
> Voraussetzung: Root-Server gemäß [SERVER-MIGRATION.md](./SERVER-MIGRATION.md) — Ziel **Hetzner GEX45** (bestellt) · OS Ubuntu 26.  
> **FiBu-Verkauf:** Live-ERiC ist Verkaufsblocker für DIY-FiBu — parallel AVV/AGB ([`FIBU-VERKAUFSREIFE.md`](FIBU-VERKAUFSREIFE.md)).

---

## Phase 0 — Bereits erledigt (Kasserver, ohne ERiC)

- [x] UStVA-Kennziffern aus Belegen (`UstvaReportService`)
- [x] ELSTER/EÜR-CSV (`ElsterExportService`)
- [x] DIY-Jahresabschluss-Assistent (`FiscalCloseService`)
- [x] Jahres-Sperre für Belege
- [x] `ElsterSettings` + Readiness-Stub (`ElsterEricClient`)
- [x] Einstellungen-Tab ELSTER (Vorbereitung, Modus CSV)
- [x] `config/elster.local.php.example`
- [x] `bin/elster-readiness.php`
- [x] **Zertifikat-Vorbereitung:** Upload `.pfx`, Ablaufdatum, Passwort (ELSTER-Regeln, verschlüsselt), Link Mein-ELSTER-Login, Erinnerung 90/40/30/2 Tage an Buchhaltung (GF nur ohne Buchhalter) — `ElsterCertificateStorage` / `ElsterCertificateReminderService`

---

## Phase 1 — Server & Basis (nach Umzug auf Hetzner)

### Infrastruktur

- [ ] Server **Hetzner GEX45** produktiv (bestellt 2026-11; Lieferung Wochen)
- [ ] OS: **Ubuntu 26**, Updates, Zeitzone `Europe/Berlin`
- [ ] Nutzer `deploy`, SSH-Key, Firewall (22/80/443)
- [ ] nginx + PHP 8.2 FPM + MariaDB 10.11
- [ ] TLS (Let’s Encrypt) für `dg.ganz-om.de`
- [ ] CRM deployen (`deploy.bat` / rsync anpassen auf neuen Host)
- [ ] DB migrieren (Dump Kasserver → Import Hetzner)
- [ ] `storage/` migrieren (Belege, Medien, Mail-Archive)
- [ ] Cronjobs (`cron.php`, Mitarbeiter-Purge) auf neuem Server
- [ ] SMTP/Versand testen
- [x] DNS Cutover + 48 h Monitoring — **PB4b ✅** 2026-12-06 (aktive CRM-Hosts; IQ Strom eigener Weg)
- [x] Kasserver-Instanz read-only / abschalten — **PB4c ✅** 2026-12-06 · [`PB4C-ABSCHALTPLAN.md`](PB4C-ABSCHALTPLAN.md)

### Konfiguration

- [ ] `config/elster.local.php` aus Example anlegen (nur auf Server, nicht in Git)
- [ ] In **Einstellungen → ELSTER**: Modus vorerst `csv` lassen bis ERiC steht

---

## Phase 2 — ERiC organisatorisch

- [x] Registrierung [ELSTER Entwickler](https://www.elster.de/eportal/infoseite/entwickler) — Zugang aktiv (2026-09-07)
- [x] **Hersteller-ID** beantragt (ERiC, Warte auf Freigabe per E-Mail)
- [x] **Hersteller-ID freigegeben: `34573`** (2026-09-13) — in CRM-Einstellungen → ELSTER hinterlegen
- [ ] Optional zusätzlich in `config/elster.local.php` (`manufacturer_id`) auf Root-Server nach Umzug
- [x] ELSTER-Newsletter abonniert (2026-09-07)
- [ ] ERiC Linux x64 (**aktuell ERiC 44.3**, Sept-Update 2026) aus Entwicklerbereich laden — erst nach Hetzner-Umzug installieren; bis dahin CSV-Modus
- [ ] Lizenzvereinbarung ERiC akzeptieren / dokumentieren
- [ ] **Test-Softwarezertifikat** in Mein ELSTER anlegen (nicht Produktions-Zertifikat für Tests)
- [ ] Testfinanzamt / Testmerker `700000004` für UStVA-Tests dokumentieren

---

## Phase 3 — ERiC technisch auf Server

- [ ] Verzeichnis z. B. `/opt/eric/` (Owner `deploy`, Rechte 750)
- [ ] ERiC entpacken, Abhängigkeiten (`libssl`, `libxml2`) prüfen
- [ ] Wrapper `bin/eric-worker` (Shell/PHP/Go — ruft ERiC-API auf)
- [ ] Worker nur localhost oder internes Netz (kein öffentliches Endpoint ohne Auth)
- [ ] `ElsterEricClient` → HTTP/CLI zum Worker implementieren
- [ ] Logging: `storage/logs/elster.log` (ohne PIN/Zertifikat-Inhalt)
- [ ] Migration `053_elster_submissions.sql` anwenden (Abgabe-Historie)
- [ ] `ElsterSubmissionRepository` aktivieren

---

## Phase 4 — UStVA Testbetrieb

- [ ] `ElsterXmlBuilder` — XML aus `UstvaReportService`-Positionen
- [ ] Einstellungen: Testmodus an, Test-Zertifikat hochladen (verschlüsselt)
- [ ] Button **„ELSTER prüfen“** (`dryRun` / Testmerker) auf UStVA-Seite
- [ ] Testübermittlung ans Testfinanzamt
- [ ] Antwort-PDF speichern und in UI anzeigen
- [ ] Fehlercodes ERiC → verständliche Meldungen
- [ ] Regression: CSV-Export weiterhin verfügbar (Fallback)

---

## Phase 5 — UStVA Produktion

- [ ] Echtes ELSTER-Softwarezertifikat auf Server (verschlüsselt, Backup-Plan)
- [ ] PIN-Handling: nur verschlüsselt in DB/Settings, nie Logs
- [ ] Modus in Einstellungen: `eric` aktivieren
- [ ] Button **„An Finanzamt senden“** mit Bestätigungsdialog
- [ ] Abgabe in `dg_elster_submissions` protokollieren
- [ ] Berichtigte Anmeldung (Kennzeichen „Berichtigung“) — Anforderungen klären
- [ ] AuditLog-Eintrag bei jeder Abgabe

---

## Phase 6 — Erweiterungen (optional, später)

- [ ] EÜR per ERiC (Anlage EÜR XML)
- [ ] USt-Jahreserklärung
- [ ] KDV-Kundeninstanzen: ERiC pro Mandant vs. zentraler Worker (Architektur entscheiden)
- [ ] Automatische ERiC-Mindestversion prüfen (Cron + Admin-Warnung)
- [x] Zertifikat-Ablauf-Erinnerung (90/40/30/2 Tage) — Vorbereitung; Live-ERiC weiter nach Umzug

---

## Zertifikat-Regeln (Merken)

| Situation | Zertifikat | Testmerker |
|-----------|------------|------------|
| Entwicklung | Test-Zertifikat (Mein ELSTER) | `700000004` |
| Staging | Test-Zertifikat | `700000004` |
| Live-Abgabe | **Echtes** Software-Zertifikat | **keiner** |

⚠️ Test-UStVA kann als abgegeben gelten — nur mit Testdaten / Testmandant testen.

---

## Nützliche Befehle (nach Umzug)

```bash
# Readiness-Check im CRM-Verzeichnis
php bin/elster-readiness.php

# Migration (wenn 053 existiert)
php bin/db-migrate.php
```

---

## Offene Architektur-Fragen (vor Phase 5 klären)

1. Ein ERiC-Worker für alle KDV-Mandanten oder Worker pro Kunde?
2. Zertifikat pro Mandant in KDV-Instanz oder nur Master-CRM?
3. Backups: Zertifikat `.pfx` separat offline sichern?
