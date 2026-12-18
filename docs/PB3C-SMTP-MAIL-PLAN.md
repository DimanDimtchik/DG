# PB3c — SMTP / Mail nach Cutover (kurz)

> Stand: **2026-12-06** · Mini-ID **PB3c** · Plan: [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md) · Cutover-DNS: [`PB3A-CUTOVER-CHECKLISTE.md`](PB3A-CUTOVER-CHECKLISTE.md)  
> **Phase 1 = dieser Doc** (Web-Cutover). **Phase 2 (eigener GEX-Mail-Stack, geplant):** [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md).  
> **Kein** Mailserver auf GEX und **kein** MX-Drehen in PB3c / PB4. Live-Mail-Smoke nach Web = mit **PB4b**.  
> **Fremdsoftware:** Cloud-ESP (Brevo/Postmark/…) global **verboten** — siehe Phase-2-Plan.

---

## Phasenüberblick

| Phase | Was | Wann |
|-------|-----|------|
| **1 — PB3c / PB4** | MX + Postfächer **All-Inkl** · CRM SMTP/IMAP dorthin · Web darf auf GEX | Default bis Freigabe Phase 2 |
| **2 — MG\*** | **Self-host Mail-Stack auf GEX** (Mailcow o. Ä.) · SPF/DKIM/DMARC · CRM SMTP/IMAP dorthin | Nach stabilem Web; Mini-IDs in [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md) |
| **3 — optional** | MX / Posteingang auf eigenen Host | Erst nach Phase-2-Versand/Abruf grün |

**Entscheidung:** Eigener Mail-Betrieb auf GEX ist **Ziel** (Phase 2+), blockiert aber **nicht** den Web-Cutover. Bis dahin gilt Phase 1 unverändert. Cloud-ESP ist **kein** Zwischenziel.

---

## Entscheidung (Phase 1 — Cutover)

| Punkt | Soll nach Web-Cutover |
|-------|------------------------|
| **MX / Postfächer** | Bleiben vorerst bei **All-Inkl** (KAS) — Web-A auf GEX ≠ Mail umziehen |
| **CRM-Versand** | Weiter **SMTP der jeweiligen Mailbox** (All-Inkl) aus `mail.local.php` / Postfach-Settings — siehe [`KOMMUNIKATION-POSTFAECHER-TODO.md`](KOMMUNIKATION-POSTFAECHER-TODO.md) |
| **Kein (in Phase 1)** | Eigenes Postfix-MTA auf GEX45 als Default · Roundcube o. Ä. · MX sofort mit auf GEX · Cloud-ESP |
| **IMAP Sync** | CRM holt weiter per IMAP vom bestehenden Host; Firewall GEX: Outbound 993/465/587 ok |

Web und Mail dürfen getrennt sein: A-Record CRM → GEX, MX → `w….kasserver.com` (oder bestehender Mailhost).

---

## DNS (Mail vs. Web)

| Record | Bei CRM-Cutover (Phase 1) |
|--------|---------------------------|
| **A/AAAA** Web-Host | → GEX (PB4) |
| **MX** | **unverändert** lassen, bis Phase 3 / MG5 freigegeben |
| **TXT SPF** | prüfen: `a`/`mx`/`include:spf.kasserver.com` weiter gültig, solange SMTP über All-Inkl geht |
| **DKIM / DMARC** | unverändert; nach Wechsel auf eigenen Stack (Phase 2) neu setzen — siehe MG2 |
| **Wildcard `*`** | nur Web-Subdomains mit explizitem A; Mail-Subdomains nicht kaputt machen |

Wenn SPF `a` das Web-A meint und Versand weiter All-Inkl-SMTP nutzt: meist unkritisch (Auth über SMTP-User). Nach Umstellung auf den eigenen Stack SPF/DKIM **explizit** anpassen (MG2/MG4).

---

## CRM-Konfig (pro Instanz)

| Datei / Ort | Nach Cutover (Phase 1) |
|-------------|------------------------|
| `config/mail.local.php` | SMTP-Host weiter All-Inkl; Passwort/Secret nur Instanz |
| Einstellungen → E-Mail / Post | vorhandene Mailboxen testen (eine Testmail) |
| `home_url` | https auf neuem Host — Absender-Links in Mails |
| From-Adresse | Domain der Mailbox; nicht „von GEX IP senden“ ohne Auth |

Ports: SMTP **587 STARTTLS** oder **465** wie bisher im Example (`config/mail.local.php.example`).

Phase 2: dieselben Felder, Host/Secrets → eigener Stack — siehe MG4; **kein** Sondercode pro Domain.

---

## Reihenfolge mit PB4

| Phase | Mail-Aktion |
|-------|-------------|
| Vor DNS | SMTP-Zugänge notieren; eine Testmail von All-Inkl-CRM ok |
| PB4a Daten | `mail.local.php` + Postfach-Secrets mit Locals mitnehmen |
| PB4b nach A→GEX | Sofort: Login CRM · **eine** SMTP-Testmail · IMAP-Sync stichproben |
| Später (**MG\***, Freigabe) | Self-host-Stack · dann optional MX — [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md) |

Rollback Web-A (PB3a): Mail oft unberührt, weil MX nie mitgedreht wurde.

---

## Bewusst später (nicht PB3c / nicht PB4)

- Phase-2-Versand (**MG1 ✅** Default Mailcow/self-host · **MG2 ✅** Auth-Soll + Live `ganz-om.de` · **MG3 ✅** Spec/Install-Prep · **MG4 ✅** CRM-Probe Dev · **MG5 Spec ✅** · MG5-Live offen) — [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md)  
- Spamhaus/IP-Reputation der GEX-IP für **unauthentifiziertes** Senden (weiter vermeiden)  
- Shop-/Kassen-Mail Sonderfälle (eigene Pläne)

---

## Verweise

| Datei | Rolle |
|-------|--------|
| [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md) | **Phase 2+** geplant · Mini-IDs MG0–MG5 · kein Cloud-ESP |
| [`KOMMUNIKATION-POSTFAECHER-TODO.md`](KOMMUNIKATION-POSTFAECHER-TODO.md) | IMAP/SMTP im CRM |
| [`PB3A-CUTOVER-CHECKLISTE.md`](PB3A-CUTOVER-CHECKLISTE.md) | MX beim Web-Cutover stehen lassen |
| [`config/mail.local.php.example`](../config/mail.local.php.example) | SMTP-Felder |
