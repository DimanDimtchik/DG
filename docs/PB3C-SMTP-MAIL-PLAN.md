# PB3c — SMTP / Mail nach Cutover (kurz)

> Stand: **2026-11-30** · Mini-ID **PB3c** · Plan: [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md) · Cutover-DNS: [`PB3A-CUTOVER-CHECKLISTE.md`](PB3A-CUTOVER-CHECKLISTE.md)  
> **Phase 1 = dieser Doc** (Web-Cutover). **Phase 2 (eigener GEX-Versand, geplant):** [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md).  
> **Kein** Mailserver auf GEX und **kein** MX-Drehen in PB3c / PB4. Live-Mail-Smoke nach Web = mit **PB4b**.

---

## Phasenüberblick

| Phase | Was | Wann |
|-------|-----|------|
| **1 — PB3c / PB4** | MX + Postfächer **All-Inkl** · CRM SMTP/IMAP dorthin · Web darf auf GEX | Default bis Freigabe Phase 2 |
| **2 — MG\*** | Authentifizierter Versand über/mit GEX (Relay zuerst) · SPF/DKIM/DMARC | Nach stabilem Web; Mini-IDs in [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md) |
| **3 — optional** | MX / Posteingang auf neuen Host | Erst nach Phase-2-Versand grün |

**Entscheidung 2026-11-30:** Eigener Mail-Betrieb ist **Ziel** (Phase 2+), blockiert aber **nicht** den Web-Cutover. Bis dahin gilt Phase 1 unverändert.

---

## Entscheidung (Phase 1 — Cutover)

| Punkt | Soll nach Web-Cutover |
|-------|------------------------|
| **MX / Postfächer** | Bleiben vorerst bei **All-Inkl** (KAS) — Web-A auf GEX ≠ Mail umziehen |
| **CRM-Versand** | Weiter **SMTP der jeweiligen Mailbox** (All-Inkl oder Anbieter) aus `mail.local.php` / Postfach-Settings — siehe [`KOMMUNIKATION-POSTFAECHER-TODO.md`](KOMMUNIKATION-POSTFAECHER-TODO.md) |
| **Kein (in Phase 1)** | Eigenes Postfix-MTA auf GEX45 als Default · Roundcube o. Ä. · MX sofort mit auf GEX |
| **IMAP Sync** | CRM holt weiter per IMAP vom bestehenden Host; Firewall GEX: Outbound 993/465/587 ok |

Web und Mail dürfen getrennt sein: A-Record CRM → `2.29.242.28`, MX → `w….kasserver.com` (oder bestehender Mailhost).

---

## DNS (Mail vs. Web)

| Record | Bei CRM-Cutover (Phase 1) |
|--------|---------------------------|
| **A/AAAA** Web-Host | → GEX (PB4) |
| **MX** | **unverändert** lassen, bis Phase 3 / MG5 freigegeben |
| **TXT SPF** | prüfen: `a`/`mx`/`include:spf.kasserver.com` weiter gültig, solange SMTP über All-Inkl geht |
| **DKIM / DMARC** | unverändert; nach SMTP-Wechsel (Phase 2) neu setzen — siehe MG2 |
| **Wildcard `*`** | nur Web-Subdomains mit explizitem A; Mail-Subdomains nicht kaputt machen |

Wenn SPF `a` das Web-A meint und Versand weiter All-Inkl-SMTP nutzt: meist unkritisch (Auth über SMTP-User). Nach Umstellung auf fremdes Relay SPF **explizit** anpassen (MG2/MG3).

---

## CRM-Konfig (pro Instanz)

| Datei / Ort | Nach Cutover (Phase 1) |
|-------------|------------------------|
| `config/mail.local.php` | SMTP-Host weiter All-Inkl (oder gleicher Provider); Passwort/Secret nur Instanz |
| Einstellungen → E-Mail / Post | vorhandene Mailboxen testen (eine Testmail) |
| `home_url` | https auf neuem Host — Absender-Links in Mails |
| From-Adresse | Domain der Mailbox; nicht „von GEX IP senden“ ohne Auth |

Ports: SMTP **587 STARTTLS** oder **465** wie bisher im Example (`config/mail.local.php.example`).

Phase 2: dieselben Felder, anderer Host/Secrets — siehe MG3; **kein** Sondercode pro Domain.

---

## Reihenfolge mit PB4

| Phase | Mail-Aktion |
|-------|-------------|
| Vor DNS | SMTP-Zugänge notieren; eine Testmail von All-Inkl-CRM ok |
| PB4a Daten | `mail.local.php` + Postfach-Secrets mit Locals mitnehmen |
| PB4b nach A→GEX | Sofort: Login CRM · **eine** SMTP-Testmail · IMAP-Sync stichproben |
| Später (**MG\***, Freigabe) | Relay/GEX-Versand · dann optional MX — [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md) |

Rollback Web-A (PB3a): Mail oft unberührt, weil MX nie mitgedreht wurde.

---

## Bewusst später (nicht PB3c / nicht PB4)

- Phase-2-Versand (**MG1 ✅** Relay = ESP Brevo Default · **MG2 ✅** SPF/DKIM/DMARC-Soll · **MG3 [~]** Runbook Probe `ganz-om.de` · Live SMTP→Brevo offen) und optional eigener Mail-Stack (**MG4**) / MX (**MG5**) — siehe [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md)  
- Spamhaus/IP-Reputation der GEX-IP für **unauthentifiziertes** Senden (weiter vermeiden)  
- Shop-/Kassen-Mail Sonderfälle (eigene Pläne)

---

## Verweise

| Datei | Rolle |
|-------|--------|
| [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md) | **Phase 2+** geplant · Mini-IDs MG0–MG5 |
| [`KOMMUNIKATION-POSTFAECHER-TODO.md`](KOMMUNIKATION-POSTFAECHER-TODO.md) | IMAP/SMTP im CRM |
| [`PB3A-CUTOVER-CHECKLISTE.md`](PB3A-CUTOVER-CHECKLISTE.md) | MX beim Web-Cutover stehen lassen |
| [`config/mail.local.php.example`](../config/mail.local.php.example) | SMTP-Felder |
