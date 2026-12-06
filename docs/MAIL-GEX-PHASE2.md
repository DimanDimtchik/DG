# Mail auf GEX45 — Phase 2 (geplant)

> Stand: **2026-12-06** · Folge zu [`PB3C-SMTP-MAIL-PLAN.md`](PB3C-SMTP-MAIL-PLAN.md) · Cutover-Web: [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md)  
> **Plan + Mini-IDs.** Secrets nie committen.  
> **Korrektur 2026-12-06:** Cloud-ESP (Brevo, Postmark u. Ä.) und fremde SMTP-Relay-SaaS sind **verworfen** — global dieselbe Fremdsoftware-Regel wie KI/Ops.

---

## Fremdsoftware (verbindlich, global)

Nur Software / Dienste, die **alle** erfüllen:

| Muss | Bedeutung |
|------|-----------|
| **Legal** | Klare Lizenz, nutzbar im Betrieb ohne Grauzone |
| **Kostenlos** | Kein Abo-/Paywall-Zwang für den Kernnutzen |
| **Ohne Anmeldung** | Kein Pflicht-Account beim Anbieter |
| **Ohne Cloud-API-Key / Limits** | Kein fremder Key-Dienst mit Quoten |
| **Bevorzugt self-host** | Läuft auf unserem Server (GEX), Daten bleiben bei uns |

**Verboten u. a.:** Brevo, Postmark, SendGrid, Mailgun, Amazon SES und vergleichbare Transactional-/Marketing-ESPs · Cloud-Search-Keys (Brave/Tavily) · unauthentifiziertes Senden von der GEX-IP.

**Phase 1 bleibt erlaubt:** bestehende **All-Inkl-Mailboxen** (SMTP/IMAP der Instanz) — das ist der aktuelle Hosting-Posteingang, kein neues Cloud-ESP.

---

## Zielbild

| Stufe | Inhalt |
|-------|--------|
| **Phase 1 (PB3c / PB4)** | MX + Postfächer **All-Inkl** · CRM SMTP/IMAP dorthin · Web auf GEX |
| **Phase 2 (dieses Doc)** | **Eigener Mail-Stack auf GEX** (Default: **Mailcow** o. Ä. Open-Source, self-host) · SPF/DKIM/DMARC · CRM SMTP/IMAP dorthin |
| **Phase 3** | MX / Posteingang auf den eigenen Stack — erst nach stabilem Versand/Abruf auf GEX |

**Regel:** MX bleibt All-Inkl, **solange** Phase-2-Stack nicht freigegeben und nachweislich ok ist. Web-Cutover und Mail-Cutover sind **getrennte** Freigaben.

---

## Entscheidungen (verbindlich)

| # | Wert |
|---|------|
| **M1** | Phase 2 ist **geplant** — Termin nach stabilem Web (PB4/PB5 ✅). |
| **M2** | Default Phase 2 = **self-host Mail-Stack auf GEX** (Mailcow oder gleichwertig: legal, kostenlos, ohne Cloud-Key). Absender-Domain mit SPF/DKIM/DMARC. |
| **M3** | Stack getrennt vom CRM-vHost (z. B. `mail.…`), CRM bleibt nativ (nginx/PHP/MariaDB). |
| **M4** | CRM-Konfig bleibt Instanz-`mail.local.php` / Postfach-UI — nur Host/Secrets wechseln, kein Sondercode pro Domain. |
| **M5** | Roundcube/Webmail nur als Teil des gewählten Open-Source-Stacks, wenn gewünscht — kein separates SaaS-Webmail. |
| **M6** | **Kein** Cloud-ESP, **kein** Hetzner-Webhosting-Mailbox als Phase-2-Default, **kein** unauth. Versand von der Dedicated-IP. |

---

## Mini-IDs

Token: 🟢 Doc · 🟡 Config/Skript · 🔴 Ops/DNS

| ID | Thema | Token | Status |
|----|--------|-------|--------|
| **MG0** | Dieser Plan + Verweis in PB3c / Phase B | 🟢 | [x] 2026-11-30 · Korrektur ESP-raus 2026-12-06 |
| **MG1** | Stack-Entscheidung: **Mailcow self-host** (ESP verworfen) | 🟢 | [x] 2026-12-06 · Abschnitt unten |
| **MG2** | SPF/DKIM/DMARC-Soll für **eigenen** Stack + Testcheckliste | 🟢 | [ ] neu nach MG1 (kein ESP-DNS) |
| **MG3** | Spec/Install-Prep Mailcow auf GEX (ohne MX-Drehen) | 🟡🔴 | [ ] |
| **MG4** | CRM-Probe (`ganz-om.de`): SMTP/IMAP → eigener Stack · Testmail | 🟡🔴 | [ ] nach MG3 |
| **MG5** | Optional: MX-Cutover All-Inkl → eigener Mailhost — eigene Freigabe, Rollback | 🔴 | [ ] nach MG4 grün |

**Chat-Prompt (nächste Mini-ID):**  
`Nur Mini-ID MG2 laut docs/MAIL-GEX-PHASE2.md — SPF/DKIM/DMARC-Soll für Mailcow/self-host. Kein ESP. Kein MX. Kein Live-DNS.`

---

## MG1 — Stack-Wahl (2026-12-06)

> Nur Dokumentation. **Kein** Install, **kein** DNS, **kein** CRM-SMTP-Umschalten in MG1.

### Entscheidung

| # | Wert |
|---|------|
| **R1** | Phase-2-Ziel = **eigener Mail-Stack auf GEX** (Open Source, self-host). |
| **R2** | **Default:** **Mailcow** (oder gleichwertiger Stack, der die Fremdsoftware-Regel erfüllt) — Entscheidung fest, Spec/Install = **MG3**. |
| **R3** | Cloud-ESP (**Brevo, Postmark, …**) = **Nein** — endgültig, nicht Fallback. |
| **R4** | Extra **Hetzner-Webhosting-Mailbox** = **Nein** als Phase-2-Pfad (Anmeldung/Produkt, nicht GEX-Inklusiv). |
| **R5** | Phase 1 (All-Inkl SMTP/IMAP) bleibt bis MG4/MG5 der produktive Weg. |
| **R6** | Unauth. Versand von der GEX-IP = **Nein**. |

Begründung (kurz): Dieselbe Regel wie SearXNG/Ollama/OpenHands — Daten und Versand unter eigener Kontrolle, kein Cloud-Key-Dienst. Deliverability und Reputation pflegen wir am eigenen Stack (SPF/DKIM/DMARC, Warm-up, Monitoring) statt über SaaS-Relay.

### Vergleich (nur zur Klarstellung — ESP nicht wählbar)

| Option | Urteil |
|--------|--------|
| **Mailcow / self-host auf GEX** | **Default R2** |
| **All-Inkl-Mailbox** | Phase **1** weiter; Übergang bis MG5 |
| **Cloud-ESP (Brevo/Postmark/…)** | **Verboten** (Fremdsoftware-Regel) |
| **Hetzner-Webhosting-Mail** | **Nicht** Phase-2-Pfad |
| **Direkt PHP/sendmail ohne Stack** | **Nein** |

### Was MG1 bewusst nicht macht

- Kein Mailcow-Install (→ MG3)  
- Kein SPF/DKIM schreiben (→ MG2)  
- Kein CRM-SMTP umstellen (→ MG4)  
- Kein MX (→ MG5)  
- Kein ESP-Konto, kein Cloud-Key  

---

## MG2 — SPF / DKIM / DMARC (Soll für eigenen Stack)

> Status: **offen** — Doc neu schreiben in eigener Mini-ID.  
> **Nicht** ESP-Dashboard-Records. Soll gilt für Mailcow/self-host (Selector, SPF `mx`/`ip4` der Mail-IP, DMARC `p=none` Start, Reporting an eigenes Postfach).

Phase 1 (jetzt): All-Inkl-SPF/DKIM unverändert lassen, solange Versand dort bleibt.

---

## MG3 — Mailcow Spec / Install-Prep

> Status: **offen**. Scope später: Host `mail.…`, Docker nur für Mail-Stack (CRM bleibt nativ), TLS, Backup, Ports, Abgrenzung Storage. **Kein** MX in MG3.

---

## MG4 — CRM-Probe auf eigenen Stack

> Status: **offen**. Probe-Instanz Dev `ganz-om.de`: SMTP + IMAP auf eigenen Stack umstellen · Testmail · Rollback auf All-Inkl dokumentieren. Kein Kunden-Massen-Umschalten.

---

## MG5 — MX-Cutover

> Status: **offen**. Eigene Freigabe, Rollback-Plan, TTL — erst nach MG4 grün.

---

## Historie / Verworfenes

| Datum | Inhalt |
|-------|--------|
| 2026-11-30 | Erstfassung: ESP-Relay (Brevo Default, Postmark Alt.) als Phase-2-Pfad |
| **2026-12-06** | **ESP-Pfad entfernt.** Default = Mailcow/self-host. Fremdsoftware-Regel global. Alte Brevo-/Postmark-Runbooks ungültig. |

---

## Abgrenzung

| Nicht in Phase 2 / MG | Wo |
|----------------------|-----|
| Web-DNS / PB4–PB5 | [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md) |
| Shared-Core | [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) |
| CRM IMAP/SMTP-UI | [`KOMMUNIKATION-POSTFAECHER-TODO.md`](KOMMUNIKATION-POSTFAECHER-TODO.md) |
| Shop-/Kassen-Mail | eigene Pläne |
| KI Fremdsoftware-Beispiel | [`KI-AGENT-WEG-A-PLAN.md`](KI-AGENT-WEG-A-PLAN.md) · [`SUPERKICHEL-SKB0-ENTSCHEIDUNG.md`](SUPERKICHEL-SKB0-ENTSCHEIDUNG.md) |

---

## Prüfer- / Praxis-Hinweis

Belege und Mahnungen brauchen zuverlässige Zustellung. Das lösen wir mit **eigenem** authentifiziertem Stack + DNS-Auth — nicht mit Cloud-ESP. Bis der Stack steht: Phase 1 All-Inkl.

---

## Verweise

| Datei | Rolle |
|-------|--------|
| [`PB3C-SMTP-MAIL-PLAN.md`](PB3C-SMTP-MAIL-PLAN.md) | Phase 1 (Web-Cutover) |
| [`PB3A-CUTOVER-CHECKLISTE.md`](PB3A-CUTOVER-CHECKLISTE.md) | MX beim Web-Cutover stehen lassen |
| [`config/mail.local.php.example`](../config/mail.local.php.example) | SMTP-Felder |
