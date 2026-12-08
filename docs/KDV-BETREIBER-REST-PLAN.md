# KDV Betreiber + Shared-Core-Installer — Rest (tokenarm)

> **Eine Chat-Session = eine Mini-ID.**  
> Betreiber-CRM: **`dg.ganz-om.de`** · KDV = **Modul dort** (keine eigene KDV-Subdomain).  
> Legacy-Liste: [`KDV-TODO.md`](KDV-TODO.md) · Shop: [`SHOP-TODO.md`](SHOP-TODO.md) · Shared Core: [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) · Auto-Host: [`KUNDE-SUBDOMAIN-REST-PLAN.md`](KUNDE-SUBDOMAIN-REST-PLAN.md) · Domains: [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md)  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md)

Stand: **2026-12-08** · Branch-Empfehlung: `DG/kdv-betreiber-…` / `DG/shared-install-…`  
**Nur Plan — keine Implementierung ohne Mini-ID-Auftrag.**

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **1 ID = 1 Chat** | Nur genannte Dateien / Checkliste der Mini-ID |
| **Prompt + Ziel** | Jede ID hat kopierbaren Prompt inkl. **Ziel** (Kontrolle Mensch + Agent) |
| **Kein Doppel-Moppel** | KDV zeigt/verknüpft CRM-Module (Kontakte, Belege, CTI, Mail, Dokumente) — kein zweites Adressbuch |
| **Kein Tenant im Kern** | Keine Kundenfirmen/Personen in `src/` Defaults |
| **Kein Plan-Code in UI** | Endnutzer-Texte ohne `SI3` / `KB7` |

**Chat-Prompt-Vorlage (Prefix):**  
`Nur Mini-ID <ID> laut docs/KDV-BETREIBER-REST-PLAN.md. Nur genannte Datei(en)/Checkliste. Kein Refactor. Kein Tenant-Hardcode. Keine Secrets committen.`

---

## Token-Stufen

| Symbol | Wann |
|--------|------|
| 🟢 | Doc, Spec, UI-Hinweis |
| 🟡 | Code + Selftest |
| 🔴 | Ops / Live Dev (`dg.ganz-om.de` / GEX) / Mensch |

---

## Entscheidungen (verbindlich — 2026-12-08)

| # | Wahl | Begründung |
|---|------|------------|
| **E1** | Betreiber-CRM = **`dg.ganz-om.de`** | Eigenes CRM; KDV läuft hier |
| **E2** | KDV = **Modul** im Betreiber-CRM · **keine** Domain `kdv.…` | Eine Instanz, eine DB; Rechnungen/Kommunikation ohne Sync |
| **E3** | Code-Kern bleibt Deploy-Quelle (`dg.ganz-soft.de` / Shared auf GEX) — **kein** KDV-Produkt dort | Trennung Deploy vs. Betreiber-Akte |
| **E4** | **Keine** CRM-Versionsanzeige in KDV | Shared Core + Auto-Update; Version überflüssig |
| **E5** | Stattdessen **Pflichtlücken**: fehlende Pflichtfelder + Pflichtnachweise der **Kundeninstanz** | Support (z. B. UStVA ohne Steuernummer) |
| **E6** | Login-Schutz bleibt **`LoginThrottle`** (IP) · **keine** User-Sperre nach N Fehlversuchen | Bereits `dg_login_attempts`; kein neuer Lockout |
| **E7** | Auto-Sperre Instanz: **≥ 3 unbezahlte Hosting-/Lizenz-Rechnungen** (OPOS) + **manuell** Sperre/Entsperre | LicenseGuard / `block_reason` |
| **E8** | Kommunikation in KDV = **Sicht/Links** auf CRM-Kontaktakte (Telefonate, Mails, Briefe) | Kein Parallel-CRM |
| **E9** | Provision neuer Kundeninstanzen: **GEX Shared Core** (Hülle), nicht neuer Full-Tree All-Inkl | Installer muss Instanz-Locals schreiben |
| **E10** | Referenz-Smoke später: `office.iqstrom.com` auf GEX (eigener Cutover) — erst nach SI* + KB-Kern | Nicht vor Installer-Fix |

### Nicht in diesem Plan

- Stripe live / Auto-Abo-Abbuchung  
- Eigenes Ticket-System (außer Support-Bildschirm-Grundlage KB12)  
- Multi-Firma-Switcher-Umbau (bereits MF*)  
- LDAP-Login, ELSTER live, Lohn D0  
- User-Konto-Sperre nach Fehl-Logins  
- KDV als eigene Subdomain

---

## Ist (Kurz)

| Baustein | Stand |
|----------|--------|
| KDV-Menü / `dg_kdv_customers` / Provision KAS-Pfad | ✅ historisch All-Inkl |
| Lizenz Key / Sperrgrund / Shop-Konto-API | ✅ Teilbasis |
| GEX Shared Core Hüllen + DS6 Auto-Host | ✅ |
| Installer (`bin/install.php`) Shared-Core-fähig | ❌ Locals → `DG_ROOT/config`; kein `public/install.php`-Stub |
| KDV-Akte: Pflichtlücken Kundeninstanz | ❌ |
| KDV: CRM-Belege ↔ SaaS-Kunde · Auto-Sperre 3× | ❌ |
| KDV: Kommunikation eingebettet | ❌ / schwach |
| Support-Bildschirm | ❌ |

---

## Parent-Übersicht

| Serie | ID | Thema | Token | Status |
|-------|-----|--------|-------|--------|
| Install | **SI0** | Spec Install Shared Core (dieser Plan-Abschnitt) | 🟢 | [x] 2026-12-08 |
| Install | **SI1** | `public/install.php`-Stub + Provision kopiert Stub | 🟡 | [ ] |
| Install | **SI2** | Installer: Locals/Storage/Lock über `DG_INSTANCE_ROOT` | 🟡 | [ ] |
| Install | **SI3** | Systemcheck + Selftest Shared-Install | 🟡 | [ ] |
| Install | **SI4** | Docs/KDV-Install-URL Texte Shared Core | 🟢 | [ ] |
| Install | **SI5** | Smoke: leere Hülle → Wizard → `/login` (GEX/Dev) | 🔴 | [ ] |
| KDV | **KB0** | Spec KDV Betreiber (dieser Plan) + TODOS-Haken | 🟢 | [x] 2026-12-08 |
| KDV | **KB1** | Domains/Rollen-Doku: Betreiber = `dg.ganz-om.de` | 🟢 | [ ] |
| KDV | **KB2** | KDV-Kunde ↔ CRM-Kontakt (Betreiber-DB) | 🟡 | [ ] |
| KDV | **KB3** | Akte UI-Gerüst: Panels ohne Versionszeile | 🟡 | [ ] |
| KDV | **KB4** | Pflichtlücken-Check Kundeninstanz (Felder) | 🟡 | [ ] |
| KDV | **KB5** | Pflichtnachweise-Check (Dokumente) | 🟡 | [ ] |
| KDV | **KB6** | Instanz-Zustand: Erreichbarkeit + Fehlerkurzlog | 🟡 | [ ] |
| KDV | **KB7** | Lizenz: Anzeige + Sperre/Entsperre/Reparatur | 🟡 | [ ] |
| KDV | **KB8** | Rechnungen: Liste/Status aus CRM-Belegen | 🟡 | [ ] |
| KDV | **KB9** | Auto-Sperre ≥3 unbezahlt + manuell | 🟡 | [ ] |
| KDV | **KB10** | Kommunikation: Telefon/Mail/Briefe am Kontakt | 🟡 | [ ] |
| KDV | **KB11** | IP-Throttle Support: Fehlversuche anzeigen/löschen (Kundeninstanz) | 🟡 | [ ] |
| KDV | **KB12** | Support-Bildschirm (Grundlage Anzeige/Link) | 🟡 | [ ] |
| KDV | **KB13** | Provision: KDV → GEX-Hülle (Shared) statt nur KAS | 🟡🔴 | [ ] |
| KDV | **KB14** | Closeout: Docs + Smoke Betreiber-Akte (Mensch) | 🟢🔴 | [ ] |

**Reihenfolge:** SI0/KB0 ✅ → **SI1–SI5** → **KB1–KB3** → KB4–KB5 → KB6–KB7 → KB8–KB9 → KB10–KB11 → KB12 → KB13 → KB14.  
SI* vor KB13 (Provision braucht lauffähigen Installer).

---

## Serie SI — Shared-Core-Installer

### SI0 — Spec Install

| | |
|--|--|
| **Ziel** | Verbindlich festhalten: Installer schreibt nur Instanz-Locals/Storage; Stub unter `public/install.php`. |
| **Nicht** | Code ändern außer Plan/TODOS (SI0 = Doc). |
| **Status** | [x] 2026-12-08 |

**Prompt SI0:**  
`Nur Mini-ID SI0 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Docs/Haken. Kein PHP-Umbau. Ziel: Spec Install Shared Core ist im Plan abgehakt und in TODOS verlinkt.`

---

### SI1 — Install-Stub in Instanz-public

| | |
|--|--|
| **Ziel** | `https://{fqdn}/install.php` erreicht den Wizard über Shared Core (wie `index.php`-Stub). |
| **Nicht** | Locals-Schreiblogik (SI2); kein Live-DNS. |
| **Dateien** | `deploy/shared-core/public-install.php.example` · `bin/gex-provision-kunde-instance.sh` · optional `deploy/shared-core/README.md` · Selftest erweitern |
| **Token** | 🟡 |
| **Status** | [ ] |

**Prompt SI1:**  
`Nur Mini-ID SI1 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Stub public/install.php + Provision kopiert Stub + Selftest. Kein Umbau bin/install.php Schreibpfade. Kein Tenant-Hardcode. Ziel: Auf Shared-Core-Hülle ist /install.php erreichbar (Datei existiert und bootet Shared).`

---

### SI2 — Installer schreibt Instanz-Pfade

| | |
|--|--|
| **Ziel** | `database.local.php` / `app.local.php` / Storage / `.installed` landen unter `DG_INSTANCE_ROOT`, nie unter `shared/config`. |
| **Nicht** | KDV-UI; kein GEX-Live ohne Auftrag. |
| **Dateien** | `bin/install.php` · ggf. kurzer Boot vor Constants · Selftest |
| **Token** | 🟡 |
| **Status** | [ ] |

**Prompt SI2:**  
`Nur Mini-ID SI2 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur bin/install.php Pfade auf DG_INSTANCE_ROOT / dg_instance_path / DG_STORAGE. Kein KDV. Keine Secrets. Ziel: performInstallation und Lock/Checks nutzen Instanz-Hülle; Shared-config bleibt ohne Kunden-Locals.`

---

### SI3 — Systemcheck + Selftest

| | |
|--|--|
| **Ziel** | Systemprüfung im Wizard bewertet beschreibbare **Instanz**-config/storage; Offline-Selftest deckt Stub+Pfadregeln ab. |
| **Nicht** | Live-Wizard auf Produktivkunde. |
| **Dateien** | `bin/install.php` Checks · `bin/shared-install-si3-selftest.php` (neu) |
| **Token** | 🟡 |
| **Status** | [ ] |

**Prompt SI3:**  
`Nur Mini-ID SI3 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Systemcheck-Anpassung + Offline-Selftest. Kein Live-SSH. Ziel: Selftest grün beweist Stub-Vorlage, Instanz-Schreibpfade und „kein Write nach shared/config“.`

---

### SI4 — Docs Install-URL Shared Core

| | |
|--|--|
| **Ziel** | Ops/Akademie/KDV-Texte nennen Shared-Core-Install korrekt (Hülle + `/install.php`). |
| **Nicht** | PHP-Logik. |
| **Dateien** | `docs/SHARED-CORE-REST-PLAN.md` (Kurzverweis) · ggf. `deploy/shared-core/README.md` · `docs/KDV-TODO.md` Zeile „Installer = SI*“ |
| **Token** | 🟢 |
| **Status** | [ ] |

**Prompt SI4:**  
`Nur Mini-ID SI4 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Docs. Ziel: Nachzulesen ist klar, dass neue Instanzen auf GEX per Hülle + install.php installiert werden; All-Inkl-Full-Tree ist Übergang.`

---

### SI5 — Smoke Install Shared Core

| | |
|--|--|
| **Ziel** | Einmaliger Nachweis: leere Test-Hülle → Wizard durch → Lock → `/login` 200 (GEX oder freigegebener Probe-Host). |
| **Nicht** | Produktiv-DNS `office.iqstrom.com` ohne Extra-Freigabe; keine echten Kundendaten. |
| **Checkliste** | Hülle · Stub · leere DB · Wizard · `.installed` · Login-Form · Locals nur Instanz |
| **Token** | 🔴 |
| **Status** | [ ] |

**Prompt SI5:**  
`Nur Mini-ID SI5 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Smoke laut Checkliste + Notiz im Plan. Kein Feature-Umbau. Keine Secrets in Git. Ziel: Dokumentierter erfolgreicher Shared-Core-Install-Lauf (Testlabel/Probe).`

---

## Serie KB — KDV Betreiber-Akte

### KB0 — Spec KDV

| | |
|--|--|
| **Ziel** | Entscheidungen E1–E10 + Mini-IDs stehen; TODOS verlinkt. |
| **Nicht** | Feature-Code. |
| **Status** | [x] 2026-12-08 |

**Prompt KB0:**  
`Nur Mini-ID KB0 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Docs/TODOS. Ziel: Plan ist kanonisch; KDV-TODO verweist hierher als Umsetzungsplan.`

---

### KB1 — Domains/Rollen-Doku

| | |
|--|--|
| **Ziel** | `SERVER-DOMAIN-DATENBANK.md` (und Kurz in diesem Plan): Betreiber-CRM = `dg.ganz-om.de` inkl. KDV-Modul; Code-Kern ≠ Betreiber-Akte. |
| **Nicht** | DNS ändern; kein PHP. |
| **Dateien** | `docs/SERVER-DOMAIN-DATENBANK.md` · optional `docs/KDV-TODO.md` Kopf |
| **Token** | 🟢 |
| **Status** | [ ] |

**Prompt KB1:**  
`Nur Mini-ID KB1 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Domain-Docs. Ziel: Domaintabelle sagt klar: dg.ganz-om.de = Betreiber-CRM+KDV; keine KDV-Subdomain; dg.ganz-soft.de bleibt Code-Kern-Rolle.`

---

### KB2 — KDV-Kunde ↔ CRM-Kontakt

| | |
|--|--|
| **Ziel** | Jeder SaaS-Kunde in KDV kann fest mit einem CRM-Kontakt auf `dg.ganz-om.de` verknüpft werden (für Belege/Kommunikation). |
| **Nicht** | Pflichtlücken-Remote-Scan (KB4); keine zweite Kontakttabelle. |
| **Dateien** | Migration (FK/Spalte) · `KdvCustomerRepository` · KDV-Formular · Selftest |
| **Token** | 🟡 |
| **Status** | [ ] |

**Prompt KB2:**  
`Nur Mini-ID KB2 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Verknüpfung KDV-Kunde↔Kontakt + UI-Feld + Selftest. Katalog-Klassen. Ziel: In der Betreiber-DB hängt am KDV-Datensatz eine contact_id; ohne Parallel-Adressbuch.`

---

### KB3 — Akte UI-Gerüst

| | |
|--|--|
| **Ziel** | KDV-Detailseite mit Panels (Stammdaten, Instanz, Lücken, Lizenz, Rechnungen, Kommunikation, Support) — **ohne** Versionszeile. |
| **Nicht** | Volle Panel-Logik (Platzhalter/Leerzustände ok); kein Remote-API. |
| **Dateien** | `views/modules/kdv-*.php` / Partials · Katalog |
| **Token** | 🟡 |
| **Status** | [ ] |

**Prompt KB3:**  
`Nur Mini-ID KB3 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur KDV-Detail-Layout/Panels + Leerhinweise. Keine Versionsanzeige. Guard/Katalog. Ziel: Eine Akte-Seite mit klaren Bereichen; Endnutzer-Texte ohne Plan-Codes.`

---

### KB4 — Pflichtlücken Felder

| | |
|--|--|
| **Ziel** | Liste fehlender **Pflichtfelder** der Kundeninstanz (z. B. Steuernummer), lesbar in KDV — Support-Fall UStVA. |
| **Nicht** | Versionscheck; keine stillen Writes in die Kundeninstanz. |
| **Dateien** | Service „Readiness/Gaps“ · API oder Admin-Fetch · Panel KB3 · Selftest mit Fixture-Lücken |
| **Token** | 🟡 |
| **Status** | [ ] |

**Prompt KB4:**  
`Nur Mini-ID KB4 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Pflichtfeld-Lücken der Kundeninstanz anzeigen. Kein Write in Kunden-DB außer lesendem Check. Keine Version. Ziel: KDV listet fehlende Pflichtangaben verständlich (Beispiel Steuernummer).`

---

### KB5 — Pflichtlücken Nachweise

| | |
|--|--|
| **Ziel** | Fehlende **Pflichtnachweise/Dokumente** der Kundeninstanz analog KB4 auflisten (Matrix/Settings der Instanz). |
| **Nicht** | Datei-Upload aus KDV in Kundeninstanz. |
| **Dateien** | Erweiterung Gaps-Service · Panel · Selftest |
| **Token** | 🟡 |
| **Status** | [ ] |

**Prompt KB5:**  
`Nur Mini-ID KB5 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Pflichtnachweis-Lücken anzeigen. Anknüpfen an KB4. Ziel: KDV zeigt fehlende Nachweise/Dokumente der Kundeninstanz; kein Hochladen von hier.`

---

### KB6 — Instanz-Zustand + Fehlerkurzlog

| | |
|--|--|
| **Ziel** | KDV zeigt, ob Instanz erreichbar ist, und eine kurze Liste gemeldeter/zuletzt bekannter Fehler (Support). |
| **Nicht** | Volles APM; keine Versionsnummer als Hauptinfo. |
| **Dateien** | Heartbeat/Fehler-Endpoint oder Log-Abholung · Panel · Selftest/Mock |
| **Token** | 🟡 |
| **Status** | [ ] |

**Prompt KB6:**  
`Nur Mini-ID KB6 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Erreichbarkeit + Fehlerkurzlog in KDV-Akte. Keine Versionszeile. Ziel: Support sieht sofort online/offline und letzte kritische Meldungen der Kundeninstanz.`

---

### KB7 — Lizenz Anzeige + Reparatur

| | |
|--|--|
| **Ziel** | In der Akte: Lizenzstatus, Key-Bezug, manuell sperren/entsperren, klare Reparatur-Aktionen über License-Server. |
| **Nicht** | Auto-Sperre wegen Rechnungen (KB9); Stripe. |
| **Dateien** | KDV ↔ `license-server` Client · Panel · Selftest |
| **Token** | 🟡 |
| **Status** | [ ] |

**Prompt KB7:**  
`Nur Mini-ID KB7 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Lizenz-Anzeige und manuelle Sperre/Entsperre/Reparatur in KDV. Keine Rechnungs-Auto-Sperre. Keine Secrets in Git. Ziel: Betreiber kann Lizenzzustand sehen und Instanz manuell sperren oder freigeben.`

---

### KB8 — Rechnungen aus CRM

| | |
|--|--|
| **Ziel** | Panel listet Hosting-/Lizenz-Rechnungen des verknüpften Kontakts inkl. Status (offen/teil/bezahlt/…) aus dem Betreiber-CRM. |
| **Nicht** | Zweites Rechnungsmodul; kein Auto-Buchen. |
| **Dateien** | Query Belege/OPOS gefiltert · Panel · Selftest |
| **Token** | 🟡 |
| **Status** | [ ] |

**Prompt KB8:**  
`Nur Mini-ID KB8 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Anzeige CRM-Rechnungen/OPOS am KDV-Kontakt. Katalog. Ziel: KDV zeigt Rechnungsliste mit Status aus vorhandener Buchhaltung; kein paralleles Invoice-System.`

---

### KB9 — Auto-Sperre 3× unbezahlt + manuell

| | |
|--|--|
| **Ziel** | Bei ≥3 unbezahlten Hosting-/Lizenz-Rechnungen wird die Kundeninstanz automatisch gesperrt (`block_reason`); manuell sperren/entsperren bleibt (KB7). Entsperren bei Zahlung/Policy klar. |
| **Nicht** | Alle beliebigen OPOS-Arten ohne Filter; keine User-Login-Sperre. |
| **Dateien** | Cron/Service Zähler · Anbindung LicenseGuard · Audit · Selftest |
| **Token** | 🟡 |
| **Status** | [ ] |

**Prompt KB9:**  
`Nur Mini-ID KB9 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Regel ≥3 unbezahlte Hosting/Lizenz-Rechnungen → Instanzsperre + Zusammenspiel manuell. Selftest. Ziel: Automatische Sperre greift zuverlässig; manuelles Entsperren bleibt möglich und wird protokolliert.`

---

### KB10 — Kommunikation (CRM wiederverwenden)

| | |
|--|--|
| **Ziel** | Panel zeigt Auflistung Telefonate, Mails, Briefe/Dokumente des verknüpften Kontakts (Links in bestehende CRM-Views). |
| **Nicht** | Neues Mail-/CTI-Backend; keine Ticket-Engine. |
| **Dateien** | Partial nutzt Kontakt-Akte / CallLog / Mail / Docs · Panel |
| **Token** | 🟡 |
| **Status** | [ ] |

**Prompt KB10:**  
`Nur Mini-ID KB10 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Kommunikations-Panel aus bestehenden CRM-Daten am contact_id. Kein neues Ticket-System. Ziel: In KDV sieht man Anrufe, Mails und Briefe des SaaS-Kunden ohne Doppelpflege.`

---

### KB11 — LoginThrottle Support (IP)

| | |
|--|--|
| **Ziel** | Support kann für eine Kundeninstanz aktuelle IP-Sperren/`dg_login_attempts`-Lage sehen und Fehlversuche gezielt löschen (Entsperren der IP-Throttle). |
| **Nicht** | User-Konto-Lock nach 10 Fehlversuchen (bewusst abgelehnt). |
| **Dateien** | Sichere Admin-Aktion Richtung Kundeninstanz oder dokumentierter Ops-Weg + UI wenn machbar · Selftest/Mock |
| **Token** | 🟡 |
| **Status** | [ ] |

**Prompt KB11:**  
`Nur Mini-ID KB11 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Anzeige/Reset LoginThrottle (IP) für Support. Keine User-Account-Lockout-Feature. Ziel: Bei „kann mich nicht anmelden“ kann Betreiber IP-Fehlversuche der Kundeninstanz prüfen und zurücksetzen.`

---

### KB12 — Support-Bildschirm

| | |
|--|--|
| **Ziel** | In der Akte ein Bereich „Bildschirm / Support-Anzeige“: Status + Einstieg (Link/Session-Platzhalter), damit Support den Kundenbildschirm nutzen kann — ohne zweites CRM. |
| **Nicht** | Vollprodukt TeamViewer-Ersatz in einem Schritt; kein Cloud-SaaS mit API-Key gegen Fremdsoftware-Regel. |
| **Dateien** | Panel + Spec-Kurzkommentar erlaubter Stack (self-host) · Stub-UI |
| **Token** | 🟡 |
| **Status** | [ ] |

**Prompt KB12:**  
`Nur Mini-ID KB12 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Support-Bildschirm-Grundlage in KDV-Akte (UI+kurze Spec erlaubter Weg). Kein Key-SaaS. Ziel: Platz in der Akte und klarer nächster technischer Schritt; noch kein Zwang zu Live-Streaming in diesem ID.`

---

### KB13 — Provision GEX aus KDV

| | |
|--|--|
| **Ziel** | KDV-Provision legt/nutzt GEX Shared-Core-Hülle (DS6-Pfad), liefert Install-URL, Statusmaschine bis „CRM installiert“. |
| **Nicht** | Neuer Full-Tree auf All-Inkl als Default; kein IQ-Produktiv-Cutover ohne Freigabe. |
| **Dateien** | `KdvDeployService` / Provision-UI · Anbindung `gex-provision-kunde-instance.sh` · Docs |
| **Token** | 🟡🔴 |
| **Status** | [ ] |

**Prompt KB13:**  
`Nur Mini-ID KB13 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur KDV-Provision → GEX Shared Core (nach SI*). Kein All-Inkl-Full-Tree-Default. Ziel: Aus KDV entsteht Hülle + Install-URL auf GEX; Status nachvollziehbar.`

---

### KB14 — Closeout + Smoke Betreiber

| | |
|--|--|
| **Ziel** | Docs/TODOS aktuell; kurzer Mensch-Smoke auf `dg.ganz-om.de`: Akte öffnen, Lücken/Lizenz/Rechnungen/Kommunikation sichtbar laut Stand der erledigten IDs. |
| **Nicht** | Neue Features in diesem ID. |
| **Token** | 🟢🔴 |
| **Status** | [ ] |

**Prompt KB14:**  
`Nur Mini-ID KB14 laut docs/KDV-BETREIBER-REST-PLAN.md. Nur Closeout-Docs + Smoke-Notiz. Kein Feature-Scope. Ziel: Plan-Haken und kurze Abnahme, dass KDV-Akte auf dg.ganz-om.de dem vereinbarten Stand entspricht.`

---

## Abnahme (Gesamt, nach Serie)

- [ ] Shared-Core-Install: Stub + Locals nur Instanz + Smoke SI5  
- [ ] KDV nur auf `dg.ganz-om.de`, keine KDV-Domain  
- [ ] Keine Versionszeile; Pflichtlücken Felder+Nachweise  
- [ ] Lizenz manuell + Auto-Sperre ≥3 Hosting/Lizenz-OPOS  
- [ ] Rechnungen/Kommunikation aus CRM  
- [ ] LoginThrottle-Support; kein User-Lockout-Feature  
- [ ] Support-Bildschirm-Grundlage  
- [ ] Provision GEX  

---

## Verwandte Dateien (Orientierung, nicht alles anfassen)

| Pfad | Rolle |
|------|--------|
| `bin/install.php` | Wizard |
| `deploy/shared-core/*` | Hüllen-Vorlagen |
| `bin/gex-provision-kunde-instance.sh` | GEX Provision |
| `src/Kdv/*` | KDV-Backend |
| `views/modules/kdv*.php` | KDV-UI |
| `src/Security/LoginThrottle.php` | IP-Throttle (bleiben) |
| `docs/KDV-TODO.md` | Legacy-Phasen · Verweis auf diesen Plan |
