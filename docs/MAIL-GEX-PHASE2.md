# Mail auf GEX45 — Phase 2 (geplant)

> Stand: **2026-11-30** · Folge zu [`PB3C-SMTP-MAIL-PLAN.md`](PB3C-SMTP-MAIL-PLAN.md) · Cutover-Web: [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md)  
> **Plan + Mini-IDs.** Kein Mailserver, kein MX-Drehen in diesem Doc — Live-SMTP nur laut **MG3** (Gates + CRM-UI), Secrets nie committen.

---

## Zielbild

| Stufe | Inhalt |
|-------|--------|
| **Phase 1 (PB3c / PB4)** | MX + Postfächer **All-Inkl** · CRM SMTP/IMAP dorthin · Web darf schon auf GEX liegen |
| **Phase 2 (dieses Doc)** | **Eigener Versand** von/über GEX (auth. Relay oder eigener Stack) · SPF/DKIM/DMARC |
| **Phase 3 (optional)** | MX / Posteingang auch auf GEX — erst nach stabilem Versand |

**Regel:** MX bleibt All-Inkl, **solange** Phase 2 Versand nicht freigegeben und nachweislich ok ist. Web-Cutover und Mail-Cutover sind **getrennte** Freigaben.

---

## Entscheidungen (verbindlich bis geändert)

| # | Wert |
|---|------|
| **M1** | Phase 2 ist **geplant** (nicht „vielleicht“) — Termin nach stabilem Web-Pilot / PB4-Smoke. |
| **M2** | Default Phase 2: **authentifiziertes SMTP-Relay** (z. B. Hetzner Mail / ESP), Absender-Domain mit SPF/DKIM/DMARC — **kein** unauthentifiziertes Senden von der GEX-IP. |
| **M3** | Eigenes Postfix-MTA / Mailcow o. Ä. auf GEX = **Option**, eigene Mini-ID, getrennt vom CRM-vHost (z. B. `mail.…`), nicht Blocker für CRM-Hosting. |
| **M4** | CRM-Konfig bleibt Instanz-`mail.local.php` / Postfach-UI — nur Host/Secrets wechseln, kein Sondercode pro Domain. |
| **M5** | Roundcube/Webmail auf GEX nur wenn bewusst gewünscht — nicht Teil von MG0–MG2. |

---

## Mini-IDs

Token: 🟢 Doc · 🟡 Config/Skript · 🔴 Ops/DNS/Provider

| ID | Thema | Token | Status |
|----|--------|-------|--------|
| **MG0** | Dieser Plan + Verweis in PB3c / Phase B | 🟢 | [x] 2026-11-30 |
| **MG1** | Relay-Wahl dokumentieren (Hetzner Mail vs. ESP vs. später Mailcow) + Konten/Kosten-Notiz ohne Secrets | 🟢 | [x] 2026-11-30 · Abschnitt unten |
| **MG2** | SPF/DKIM/DMARC-Soll für Absender-Domain(en); Testcheckliste externe Postfächer | 🟢 | [x] 2026-11-30 · Abschnitt unten |
| **MG3** | CRM: eine Dev-/Probe-Instanz SMTP auf Relay umstellen · Testmail + IMAP unverändert All-Inkl | 🟡🔴 | [~] Runbook 2026-11-30 · Live offen (ESP/DNS/Mensch) |
| **MG4** | Optional: eigener Mail-Stack (Mailcow/… ) Spec — nur nach MG3 grün | 🟢 | [ ] |
| **MG5** | Optional: MX-Cutover All-Inkl → neuer Mailhost — eigene Freigabe, Rollback-Plan | 🔴 | [ ] |

**Chat-Prompt (nächste Mini-ID):**  
`Nur Mini-ID MG3 laut docs/MAIL-GEX-PHASE2.md — Live: Dev ganz-om.de SMTP→Brevo. IMAP All-Inkl. Kein MX. Kein Mail-Install auf GEX. Secrets nur in CRM-UI.`

---

## MG1 — Relay-Wahl (2026-11-30)

> Nur Dokumentation. **Kein** Konto-Kauf, **kein** SMTP-Umschalten, **kein** MX, **kein** Mail-Install auf GEX in MG1. Umsetzung = MG3 (nach MG2 DNS-Soll).

### Entscheidung (verbindlich bis geändert)

| # | Wert |
|---|------|
| **R1** | Phase-2-Versand = **authentifiziertes SMTP-Relay bei einem ESP** (Transactionals), nicht unauthentifiziert von der GEX-IP (`2.29.242.28`). |
| **R2** | **Bevorzugter ESP:** **Brevo** (SMTP + Domain-Verify; EU-Datenhosting; DPA in AGB-Anhang) — Probe mit Free-Tier, dann bezahlter Plan nach Volumen. |
| **R3** | **Alternative ESP:** **Postmark** — wenn Deliverability/Support wichtiger als EU-Host-Präferenz (US-Anbieter; DPA separat prüfen). |
| **R4** | **Hetzner-Webhosting-Mailbox** (`mail.your-server.de`) = nur **Fallback / Notlösung**, nicht Default. Hetzner bietet **kein** eigenständiges Transactional-SMTP-Produkt für Dedicated/GEX. |
| **R5** | **Mailcow / eigener MTA** auf GEX = **nicht** Phase-2-Default → erst **MG4** nach stabilem Relay (MG3). MX weiter All-Inkl bis **MG5**. |

Begründung (kurz): Belege, Mahnungen und Systemmails brauchen Zustellung und Reputation. Frische Dedicated-IP ohne Relay landet leicht im Spam. ESP liefert fertiges SPF/DKIM-Setup, Bounce-Logs und Volumen-Limits — passt zu CRM-SMTP (`mail.local.php` / Postfach-UI) ohne Sondercode.

### Vergleich (Stand Recherche 2026-11-30 — Preise vor Kauf erneut prüfen)

| Option | Was es ist | Für CRM-Versand | Kostenrahmen (ohne Secrets / ohne Fixpreis-Garantie) | AVV / Ort | Urteil |
|--------|------------|-----------------|------------------------------------------------------|-----------|--------|
| **ESP Brevo** | Transactional + Marketing; SMTP-Relay Port 587 | Auth SMTP → CRM Host/User/Pass | Free ≈ 300 Mails/Tag (Freigabe nötig); Paid ab ca. **9 USD/Monat** (Volumen) | EU-Hosting (u. a. FR/DE/BE); DPA in ToS | **Default R2** |
| **ESP Postmark** | Transactional-fokussiert; SMTP + API | Auth SMTP | Free ≈ 100 Mails/Monat; Paid ab ca. **15 USD/Monat** / 10 k | US; DPA prüfen | Alternative R3 |
| **Hetzner „Mail“** | Mailboxen im **Webhosting**-Paket; SMTP `mail.your-server.de:587` | Technisch möglich (Mailbox-Auth), aber Webhosting ≠ GEX45; Stunden-/Missbrauchs-Limits üblich | Webhosting S ab ca. **1,60 €/Monat** zzgl. Domain; **kein** GEX-Inklusiv | Hetzner AVV bereits vorhanden (Hosting) | **Fallback R4** — extra Produkt, nicht Transactional-Stack |
| **Mailcow / eigener Stack** | Postfix+… auf GEX (`mail.…`) | Volle Kontrolle; Port-25/Reputation selbst pflegen | Server schon da; Ops-Zeit + Monitoring hoch | Daten auf GEX (HEL1) | **MG4** — nach Relay grün |
| **Direkt von GEX-IP** | lokaler MTA / PHP ohne Relay | Verboten laut **M2** | „kostenlos“, aber Spam-Risiko | — | **Nein** |

Quellen (öffentlich): [Hetzner E-Mail-Setup](https://docs.hetzner.com/managed/email/set-up-email-account/setting-up-an-email-account/) · [Hetzner SMTP-Relay (Managed)](https://docs.hetzner.com/managed/email/email-address/smtp-relay/) · [Brevo Pricing](https://www.brevo.com/pricing/) · [Postmark Pricing](https://www.postmarkapp.com/pricing) · [Hetzner Webhosting](https://www.hetzner.com/webhosting/).

**Hinweis Dedicated vs. Cloud:** GEX45 ist **Robot Dedicated** (HEL1), nicht Cloud-VPS. Cloud-Port-25-Sperren gelten so nicht 1:1 — **ändert nichts** an R1: trotzdem Relay, weil IP-Reputation und Prüfbarkeit wichtiger sind als „Port offen“.

### Konten / Ablage (ohne Secrets)

| Was | Wo / Wie |
|-----|----------|
| ESP-Konto (Brevo oder Postmark) | Firmen-Account (keine Privat-Mail als Master); 2FA an |
| SMTP-Login / API-Key | **nur** Instanz: CRM-Postfach-Settings bzw. `mail.local.php` (Import) — **nie** in Git / Docs / Chat |
| Absender-Domain | Domain der Instanz (From = echte Mailbox-Domain); Domain-Verify im ESP-Dashboard |
| IMAP / Posteingang | bleibt **All-Inkl** (Phase 1) bis MG5 |
| AVV ESP | PDF/Link in Firmenablage (wie Hetzner-DPA) — nicht ins Repo |
| Kosten-Notiz intern | Rechnung ESP + Volumen; Budget-Merkposten: Probe Free → Prod Paid nach MG3-Smoke |

### Was MG1 bewusst nicht macht

- Kein ESP-Konto anlegen / bezahlen  
- Kein CRM-SMTP umstellen (→ MG3)  
- Kein SPF/DKIM schreiben (→ MG2)  
- Kein Mailcow, kein MX (→ MG4/MG5)

---

## MG2 — SPF / DKIM / DMARC-Soll + Testcheckliste (2026-11-30)

> Nur Dokumentation / Soll-Zustand. **Kein** DNS setzen, **kein** ESP-Konto, **kein** CRM-SMTP-Umschalten (→ MG3), **kein** MX, **kein** Mail-Install auf GEX.  
> Werte aus dem ESP-Dashboard **exakt** übernehmen — unten sind Muster/Regeln, keine kopierfertigen Secrets.

### Entscheidungen (verbindlich bis geändert)

| # | Wert |
|---|------|
| **D1** | Absender-Domain = Domain der CRM-**From**-Adresse (Mailbox-Domain der Instanz). Pro Instanz eigene Domain-Verify im ESP; kein Hardcode im CRM-Kern. |
| **D2** | DNS-Zone typisch bei **All-Inkl (KAS)** belassen, solange MX dort liegt. Nur die unten genannten Auth-Records ergänzen/anpassen — **MX unverändert** bis MG5. |
| **D3** | Default ESP = **Brevo** (MG1 **R2**). Domain-Auth = Brevo-Code + DKIM + DMARC. Shared-IP: Brevo verlangt **kein** SPF-`include` für Domain-Auth; DMARC läuft über **DKIM-Alignment**. |
| **D4** | Bestehendes All-Inkl-**SPF** für Postfach-Versand **behalten** (`include:spf.kasserver.com` bzw. bisheriger Record), solange IMAP/SMTP-Mailboxen All-Inkl bleiben. **Ein** SPF-TXT pro Host — nie zwei parallele `v=spf1`-Records. |
| **D5** | DMARC-Start: **`p=none`** + Reporting. Härter (`quarantine`/`reject`) erst nach stabilen Reports und grünem MG3-Smoke — nicht in MG2/MG3 erzwingen. |
| **D6** | Alternative ESP **Postmark** (MG1 **R3**): DKIM + optional Custom-Return-Path; Root-SPF-`include` **nicht** nötig. Fallback Hetzner-Mailbox (R4): eigene Provider-Anleitung, nicht Brevo-Tabelle. |

### SPF — Soll (Root der Absender-Domain)

| Zustand | Soll |
|---------|------|
| **Phase 1 (jetzt)** | Weiter All-Inkl-SMTP: bestehendes SPF prüfen (`a`/`mx`/`include:spf.kasserver.com` o. Ä.). Web-A auf GEX allein ändert den Versandpfad nicht. |
| **Phase 2 Brevo (Shared-IP)** | All-Inkl-SPF **lassen**. Brevo-Domain-Auth braucht **kein** zusätzliches `include:` — Return-Path liegt bei Brevo; DMARC-Pass über DKIM. |
| **Optional / Dedicated-IP / Dashboard zeigt SPF** | Nur dann `include:` laut Dashboard in **denselben** bestehenden SPF-Record einfügen (Lookup-Limit ≤ 10 beachten). Nicht raten; nicht zweiten SPF-TXT anlegen. |
| **Postmark (Alt.)** | Root-SPF-`include:spf.mtasv.net` **nicht** erforderlich. Optional Custom-Return-Path: CNAME z. B. `pm-bounces` → `pm.mtasv.net` (Hostname exakt aus Dashboard). |
| **Verboten** | GEX-IP (`2.29.242.28`) als alleinigen SPF-`ip4:` für CRM-Versand ohne Relay; unauth. Versand von der Dedicated-IP. |

Beispiel-Struktur (Platzhalter — Live-Werte aus KAS/ESP):

```text
v=spf1 mx include:spf.kasserver.com ~all
```

`~all` bevorzugen, solange DMARC noch `p=none` ist; hartes `-all` erst nach klarer Absender-Inventur.

### DKIM — Soll

| ESP | Was setzen | Hinweis |
|-----|------------|---------|
| **Brevo** | Entweder **2× CNAME** (`brevo1._domainkey` / `brevo2._domainkey` → Werte aus Dashboard) **oder** älteres **1× TXT** unter dem angezeigten Selector | CNAME-Paar bevorzugen (Rotation, 2048-bit). Exakte Hosts/Values nur aus Brevo kopieren. |
| **Postmark** | 1× TXT (Hostname + `v=DKIM1; k=rsa; p=…` aus DNS Settings) | Nach Verify signiert Postmark die Domain. |
| **Allgemein** | From-Domain und DKIM-`d=` müssen zur Absender-Domain passen (relaxed Alignment reicht für Start) | Keine selbst erfundenen Selector-Namen. |

### DMARC — Soll

| Punkt | Soll |
|-------|------|
| **Host** | `_dmarc` (TXT) an der Absender-Domain |
| **Startwert (Brevo-Default)** | `v=DMARC1; p=none; rua=mailto:rua@dmarc.brevo.com` — wenn Dashboard anderes zeigt: Dashboard gewinnt |
| **Bereits vorhandenes DMARC** | **Einen** Record behalten; ggf. `rua=` ergänzen (eigene Adresse und/oder ESP per Komma). Nicht zweiten `_dmarc`-TXT anlegen |
| **Postmark / ohne Brevo-rua** | Eigenes `rua=mailto:…` (Monitoring-Postfach) reicht für Start mit `p=none` |
| **Später** | `p=quarantine` / `p=reject` erst nach Report-Review — eigene Freigabe, nicht Teil von MG2 |

### Brevo — Record-Übersicht (Muster)

Werte **nur** aus Settings → Senders, Domains → Domain authentifizieren. Keine erfundenen Hex-Codes ins Repo.

| Zweck | Typ (üblich) | Name (Muster) | Wert |
|-------|--------------|---------------|------|
| Besitz / Brevo-Code | TXT | `@` bzw. wie angezeigt | `brevo-code:…` oder `brevo-code=…` laut UI |
| DKIM | 2× CNAME **oder** 1× TXT | z. B. `brevo1._domainkey` / `brevo2._domainkey` | Ziel-Hosts aus Dashboard |
| DMARC | TXT | `_dmarc` | `v=DMARC1; p=none; rua=mailto:rua@dmarc.brevo.com` (oder Dashboard) |
| SPF | — | — | Shared-IP: **nicht** Teil der Brevo-Pflicht-Auth; All-Inkl-SPF separat behalten |

Quellen: [Brevo Domain authentifizieren](https://help.brevo.com/hc/en-us/articles/12163873383186-Authenticate-your-domain-with-Brevo-Brevo-code-DKIM-DMARC) · [Brevo DMARC-FAQ](https://help.brevo.com/hc/en-us/articles/10415456027666-FAQs-What-is-a-DMARC-policy-and-how-does-it-affect-the-sending-of-my-emails) · [Postmark SPF](https://postmarkapp.com/support/article/how-do-i-set-up-spf-for-postmark) · [Postmark Return-Path](https://postmarkapp.com/support/article/910-how-do-i-add-a-custom-return-path).

### Reihenfolge (Ops → MG3 Live)

1. ESP-Konto + Domain in ESP anlegen (Mensch; nicht Git).  
2. DNS laut Dashboard setzen (KAS) — TTL beachten, Verify im ESP abwarten.  
3. Erst **dann** CRM-SMTP der Probe laut **MG3** (S2–S7).  
4. Testcheckliste unten abhaken; IMAP bleibt All-Inkl.

### Testcheckliste — externe Postfächer (nach DNS + MG3-Probe)

Ziel: eine CRM-Testmail (Beleg/Systemmail-Stil) von der Probe-Instanz über Relay; Empfang **nicht** nur intern.

| # | Check | Soll |
|---|--------|------|
| T1 | ESP: Domain „authenticated“ / DKIM verified | grün im Dashboard |
| T2 | DNS: Brevo-Code + DKIM (+ DMARC) sichtbar (`dig`/KAS) | Records matchen Dashboard |
| T3 | Empfang **Gmail** (privates Testkonto) | Inbox (nicht Spam); Header `Authentication-Results`: DKIM=pass, DMARC=pass (o. Ä.) |
| T4 | Empfang **Outlook.com / Microsoft** | Zustellung ok; Auth-Header stichproben |
| T5 | Empfang Dritt-Provider (z. B. All-Inkl-Fremdmailbox oder anderer DE-Host) | Zustellung ok |
| T6 | Absender = echte Instanz-From-Domain | kein „via“/On-behalf störend; Reply-To falls gesetzt prüfen |
| T7 | Spam-Ordner? | Wenn Spam: ESP-Reputation/Content prüfen — **kein** MX-Drehen als Fix |
| T8 | IMAP CRM | Weiter All-Inkl; Sync unverändert (MG3-Abgrenzung) |
| T9 | Rollback | DNS-Auth-Records können stehen bleiben; CRM-SMTP zurück auf All-Inkl ohne Mailbruch |

Hilfsmittel (extern, optional): Header in der empfangenen Mail lesen; Tools wie mail-tester.com nur mit **Test**-Absender, keine Produktiv-Inhalte/PII.

### Was MG2 bewusst nicht macht

- Keine DNS-Änderungen live  
- Kein ESP-Kauf / Domain-Verify ausführen  
- Kein CRM-SMTP umstellen (→ MG3)  
- Kein MX, kein Mailcow, kein GEX-MTA (→ MG4/MG5)

---

## MG3 — Probe-Instanz SMTP → Relay (Runbook 2026-11-30)

> **Ziel:** Genau **eine** Dev-/Probe-CRM-Instanz sendet über **Brevo SMTP-Relay**; **IMAP bleibt All-Inkl**. **Kein** MX-Wechsel, **kein** Mail-Install auf GEX, **kein** Sondercode.  
> Secrets (SMTP-Key, Passwörter) **nur** in der Instanz-UI / DB — **nie** Git, Docs, Chat.

### Entscheidungen (verbindlich bis geändert)

| # | Wert |
|---|------|
| **P1** | Probe-Instanz = **Dev `ganz-om.de`** (All-Inkl CRM-Dev). Nicht Kunden-Instanzen, nicht Code-Kern `dg.ganz-soft.de`, nicht leere GEX-Hülle `crm-gex.ganz-soft.de` (ohne echte Mailbox-/From-Domain). |
| **P2** | Relay = **Brevo** (MG1 **R2**). Öffentliche SMTP-Werte unten; Login/Key nur aus Brevo-Dashboard. |
| **P3** | **SMTP umstellen**, **IMAP unverändert** (All-Inkl Host/User/Pass der Mailbox). Split bewusst: Versand ESP, Empfang Phase-1. |
| **P4** | Zwei CRM-Pfade: (A) **System/Beleg-SMTP** = Einstellungen → **E-Mail** (`MailSettings` / `dg_settings`). (B) **Post-Compose** = Einstellungen → **Postfächer** (`dg_mailboxes.smtp_*`). Beide SMTP→Brevo; IMAP-Felder der Postfächer **nicht** anfassen. |
| **P5** | Absender-Domain = Firmen-E-Mail-Domain der Probe (Firmendaten). Domain muss im Brevo-Dashboard **authenticated** sein (MG2 DNS) **bevor** Live-SMTP umgestellt wird. |
| **P6** | Rollback = SMTP-Felder zurück auf All-Inkl (`*.kasserver.com` o. Ä.); DNS-Auth-Records dürfen stehen bleiben (T9). |

### Voraussetzungen (Gate — Mensch, vor Live)

| # | Check | Soll |
|---|--------|------|
| G1 | Brevo-Firmenkonto + 2FA | angelegt |
| G2 | SMTP-Key erzeugt (nicht API-Key) | Dashboard → SMTP & API → SMTP |
| G3 | Absender-Domain der Probe in Brevo angelegt | Verify gestartet |
| G4 | DNS: Brevo-Code + DKIM (+ DMARC `p=none`) laut MG2 | ESP zeigt Domain authenticated / DKIM verified (T1) |
| G5 | All-Inkl-SMTP-Istwerte der Probe notiert (Rollback) | Host/Port/User ohne Passwort in Ops-Notiz — Passwort bleibt nur in CRM |

Ohne G1–G4: **kein** CRM-SMTP-Umschalten.

### Brevo SMTP — öffentliche Felder (keine Secrets)

| CRM-Feld | Wert |
|----------|------|
| Host | `smtp-relay.brevo.com` |
| Port | **587** (Default) |
| Verschlüsselung | **tls** (= STARTTLS) — passt zu `SmtpClient` |
| Benutzer | SMTP-Login aus Brevo (Konto-E-Mail **oder** `…@smtp-brevo.com` laut Dashboard) |
| Passwort | **SMTP-Key** (nicht API-Key, nicht Konto-Passwort) |

Fallback nur wenn 587 blockiert: Port **2525** + tls, oder **465** + ssl. Quellen: [Brevo SMTP](https://help.brevo.com/hc/en-us/articles/7924908994450-Send-transactional-emails-using-Brevo-SMTP) · [Ports](https://help.brevo.com/hc/en-us/articles/10905415650322-Which-SMTP-port-should-I-use-Port-587-465-or-2525).

### Live-Schritte (Probe `ganz-om.de`)

| # | Schritt | Wo | Status |
|---|---------|-----|--------|
| S0 | Runbook (dieser Abschnitt) | Docs | [x] 2026-11-30 |
| S1 | Gates G1–G4 erfüllt | Brevo + KAS DNS | [ ] Mensch |
| S2 | Ist-SMTP notieren (Rollback) | CRM Einstellungen → E-Mail (+ Postfach falls genutzt) | [ ] |
| S3 | System-SMTP → Brevo-Werte speichern · „E-Mail-Versand aktiviert“ an | Einstellungen → **E-Mail** | [ ] |
| S4 | Diagnose/Testmail in der E-Mail-UI (falls vorhanden) bzw. eine System-/Beleg-Testmail | CRM | [ ] |
| S5 | Postfach(e) mit Senden: **nur** `smtp_*` → Brevo; `imap_*` All-Inkl lassen | Einstellungen → **Postfächer** | [ ] |
| S6 | Externe Empfangschecks T3–T7 (MG2-Checkliste) | Gmail / Outlook / Dritt | [ ] |
| S7 | T8 IMAP-Sync stichproben · T9 Rollback-Pfad bekannt | CRM Post | [ ] |

Nach S1–S7 grün: Mini-ID **MG3** auf `[x]` setzen; Chat-Prompt → MG4.

### Was unverändert bleibt

| Thema | Regel |
|-------|--------|
| IMAP / MX / Roundcube | All-Inkl; MX bis MG5 |
| Code-Kern | kein Relay-Hardcode, kein Domain-Sondercode |
| Andere Instanzen | **nicht** umstellen in MG3 |
| GEX | kein MTA, kein Mailcow (→ MG4) |
| `mail.local.php` | veraltet (Import einmalig); Live-Werte in DB — Example bleibt Platzhalter |

### Was MG3 bewusst nicht macht

- Kein ESP-Konto anlegen / bezahlen (Mensch, Gate)  
- Keine DNS-Records setzen (Mensch laut MG2; Gate G4)  
- Kein MX, kein Mailcow, kein GEX-Mail-Install  
- Kein Umschalten von Produktiv-/Kunden-Instanzen  
- Keine Secrets in Git/Docs/Chat  

---

## Abgrenzung

| Nicht in Phase 2 / MG | Wo |
|----------------------|-----|
| Web-DNS / PB4 | [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md) |
| Shared-Core Pilot | [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) |
| CRM IMAP/SMTP-UI Produkt | [`KOMMUNIKATION-POSTFAECHER-TODO.md`](KOMMUNIKATION-POSTFAECHER-TODO.md) |
| Shop-/Kassen-Mail | eigene Pläne |

---

## Prüfer- / Praxis-Hinweis

Belege und Mahnungen brauchen **zuverlässige Zustellung**. Ein frischer Server ohne Relay landet leicht im Spam. Deshalb: erst Relay + DNS-Auth, dann ggf. eigener Stack, MX zuletzt.

---

## Verweise

| Datei | Rolle |
|-------|--------|
| [`PB3C-SMTP-MAIL-PLAN.md`](PB3C-SMTP-MAIL-PLAN.md) | Phase 1 (Web-Cutover) |
| [`PB3A-CUTOVER-CHECKLISTE.md`](PB3A-CUTOVER-CHECKLISTE.md) | MX beim Web-Cutover stehen lassen |
| [`config/mail.local.php.example`](../config/mail.local.php.example) | SMTP-Felder |
