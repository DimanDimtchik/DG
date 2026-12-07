# LDAP Phase 2 — Rest (tokenarm)

> **Eine Chat-Session = eine Mini-ID.**  
> Fach: [`LDAP-INTEGRATION.md`](LDAP-INTEGRATION.md) · Roadmap C2: [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) · Server: [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md) · [`SERVER-MIGRATION.md`](SERVER-MIGRATION.md)  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md)

Stand: **2026-12-03** · Branch-Empfehlung: `DG/ldap-…`  
**Zielhost: GEX45-1 (Hetzner HEL1) — Server läuft (PB1–PB3 ✅).**  
**Kein WordPress / dg-user / OpenStage in diesem Plan.**  
**Keine Live-LDAP-Aktivierung ohne Mini-ID-Auftrag.**

> **Korrektur 2026-12-07:** Dieser Plan = historischer **CRM-Login**-Pfad.  
> **Eigentlicher LDAP-Auftrag (Telefonbuch):** [`LDAP-TELEFONBUCH-REST-PLAN.md`](LDAP-TELEFONBUCH-REST-PLAN.md).  
> CRM-Login bleibt **local**.

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Kein Explorer** | Nur Datei(en) / Checkliste der Mini-ID |
| **1 ID = 1 Commit oder 1 Ops-Nachweis** | Spec, Hinweistext, Selftest **oder** ein Smoke auf GEX45 |
| **Kein Tenant im Produktcode** | Keine Kunden-/Instanz-Firmen in `src/`/`views/`; Hosts/DN nur Ops-Docs + `ldap.local.php` |
| **Secrets nie in Git** | Bind-Passwort nur in `config/ldap.local.php` (gitignored) |
| **Kein LDAP-Server im CRM** | CRM bleibt **Client**; OpenLDAP/FreeIPA extern (typisch auf/neben GEX45) |
| **Hybrid vor ldap_only** | Lokaler Admin-Fallback bis Abnahme |
| **Kein WordPress** | Phase 2 = nur CRM↔LDAP; WP/dg-user/Telefonbuch-Plugin **out of scope** |

**Chat-Prompt:**  
`Nur Mini-ID LP2a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur genannte Datei(en)/Checkliste. Kein Refactor. Keine Secrets committen. Kein Tenant-Hardcode. Kein WordPress. Kein ldap_only ohne Hybrid-Smoke.`

---

## Token-Stufen

| Symbol | Wann |
|--------|------|
| 🟢 | Doc, Checkliste, Hinweistext, Example ohne Secret |
| 🟡 | kleines PHP / Selftest / UI-Text (ohne Live-Bind) |
| 🔴 | Ops auf GEX45 · Verzeichnis · Live-Login |

---

## Fachziel (verbindlich)

### Problem

Phase-1-Code ist fertig (Migration **078**, Client, UI, Readiness). **GEX45-1** ist da (Ubuntu 26.04, Probe `crm-gex.ganz-soft.de`, PB1–PB3 ✅). Offen ist der **zerlegte Go-Live** auf diesem Host: `php-ldap`, `ldap.local.php`, Hybrid-Test, Rollen/JIT — ohne Mega-Chat und ohne WordPress-Nebenpfad.

### Zielbild Phase 2

| Thema | Regel |
|-------|--------|
| **Host** | Arbeit auf **GEX45** (nicht „warten auf Hetzner“) |
| **Config** | `config/ldap.local.php` je Instanz aus Example; `enabled=true` erst nach Ping |
| **Modus** | zuerst **hybrid**; `ldap_only` erst nach Hybrid + lokalem Admin-Fallback |
| **Login** | LDAP-Bind → Profil → `UserRepository::syncFromLdap()`; sonst lokal (hybrid) |
| **JIT** | nur wenn Flag an; sonst vorab angelegte CRM-Konten |
| **Rollen** | `group_role_map` in local.php; Default-Rolle aus CRM-Einstellungen |
| **Prüfbarkeit** | Readiness CLI Exit 0 · AuditLog Login · kein Secret in Logs/UI |

### Nicht in diesem Plan

- WordPress, dg-user, OpenStage-Telefonbuch, ma.iqstrom.com-Plugin-Handoff
- Eigenen LDAP-Server-Code im CRM
- Stripe / ELSTER live / DNS-Cutover PB4 / Shared-Core SC2 (andere Pläne)
- Tenant-Hardcodes oder Kopieren fremder Instanz-DBs
- Produktiv-`ldap_only` ohne Hybrid-Abnahme

### Ist (Kurz)

| Baustein | Stand |
|----------|--------|
| GEX45-1 Server / Stack / CRM-Probe | ✅ PB1–PB3 |
| Schema 078 + LDAP-Client + UI + Readiness | ✅ Phase 1 |
| `ldap.local.php` live auf Instanz | ✅ LP4a–c — Datei da, `enabled=true`, Readiness **BEREIT** |
| CRM Auth-Modus Probe | ✅ **hybrid** (LP5b beobachtet; `ldap_only` aus) |
| php-ldap auf GEX45 | ✅ LP3a (`php8.5-ldap`, `php -m` → `ldap`) |
| Verzeichnisdienst (LDAP/LDAPS) von GEX45 | ✅ LP3b — **OpenLDAP** loopback + STARTTLS; FreeIPA-Server auf Ubuntu 26.04 **nicht** in apt |
| Hybrid-Smoke | ✅ **LP6a–c** 2026-12-03 |
| ldap_only-Freigabe | ✅ **LP8a** 2026-12-03 — Hybrid grün + Break-Glass dokumentiert |
| ldap_only Smoke (Probe) | ✅ **LP8b** 2026-12-03 — Modus **ldap_only** |
| Rollback hybrid (Probe) | ✅ **LP8c** 2026-12-03 — UI Modus wieder **hybrid** |
| WordPress-Anbindung | ❌ bewusst gestrichen |

---

## Parent-Übersicht

| ID | Thema | Status | Token |
|----|--------|--------|-------|
| **LP0** | Spec / dieser Plan | [x] 2026-12-03 | 🟢 |
| **LP1** | Docs-Hygiene + Ist-Korrektur GEX45 / ohne WP | [x] 2026-12-03 | 🟢 |
| **LP2** | Repo-Prep (Example, UI-Texte, optional Selftest) | [x] LP2a–c ✅ 2026-12-03 | 🟢🟡 |
| **LP3** | GEX45: php-ldap + Verzeichnis erreichbar | [x] LP3a–c ✅ 2026-12-03 | 🔴 |
| **LP4** | `ldap.local.php` auf Zielinstanz (ohne Commit) | [x] LP4a–c ✅ 2026-12-03 | 🔴 |
| **LP5** | CRM-Einstellungen hybrid + JIT/Rolle | [x] LP5a–b ✅ 2026-12-03 | 🔴 |
| **LP6** | Hybrid-Login Smoke + Audit | [x] LP6a–c ✅ 2026-12-03 | 🔴 |
| **LP7** | Gruppen→Rollen + JIT-Nachweis | [x] LP7a–b ✅ 2026-12-03 | 🔴 |
| **LP8** | Optional `ldap_only` (nach Hybrid grün) | [x] LP8a–c ✅ 2026-12-03 | 🔴 |
| **LP9** | ~~WordPress~~ | [x] **gestrichen** | — |
| **LP10** | Closeout Docs/Haken | [x] LP10a–c ✅ 2026-12-03 | 🟢 |

**Reihenfolge:** LP0–LP1 ✅ → LP2a–c ✅ → **LP3** → LP4 → LP5 → LP6 → (LP7) → (LP8) → LP10.  
**LP3+** nur mit Auftrag auf GEX45. DNS-Cutover **PB4** ist **kein** Blocker für Probe-LDAP auf `crm-gex` / GEX-Instanz.

---

## Mini-IDs

### LP0 — Plan

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP0a | Plan angelegt | 🟢 | [x] 2026-12-03 |
| LP0b | Erste Verweise in TODOS / Integration / IQ-STROM | 🟢 | [x] 2026-12-03 |

### LP1 — Docs-Hygiene + Ist-Korrektur

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP1a | `TODOS.md` → dieser Plan | 🟢 | [x] 2026-12-03 |
| LP1b | `LDAP-INTEGRATION.md` Migration 078 + Phase-2-Link | 🟢 | [x] 2026-12-03 |
| LP1c | IQ-STROM §C2 Mini-IDs | 🟢 | [x] 2026-12-03 |
| LP1d | **Korrektur:** GEX45 läuft; WordPress out of scope; Plan/Docs/UI-Texte nachziehen | 🟢 | [x] 2026-12-03 |

**Prompt LP1d:** (dieser Stand) — keine weitere LP1-Arbeit.

### LP2 — Repo-Prep (ohne Live-Bind)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP2a | `ldap.local.php.example`: Phase-2-Reihenfolge; WP-Keys ungenutzt; kein `enabled=true` Default | 🟢 | [x] 2026-12-03 |
| LP2b | `tab-ldap.php` + Settings-Lead: aktuell, **ohne** WordPress-/„nach Umzug“-Text; Katalog; Guard | 🟢 | [x] 2026-12-03 |
| LP2c | Optional: `bin/ldap-phase2-selftest.php` offline (Extension-Flag, Mode-Sanitize, Example lesbar); **kein** Netz-Bind | 🟡 | [x] 2026-12-03 |

**Prompt LP2a:**  
`Nur Mini-ID LP2a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur config/ldap.local.php.example. Keine Secrets. Kein WordPress-Pfad. Kein enabled=true Default.`

**Prompt LP2b:**  
`Nur Mini-ID LP2b laut docs/LDAP-PHASE2-REST-PLAN.md. Nur views/settings/tab-ldap.php (+ SettingsRegistry-Lead falls nötig). Katalog. Kein WordPress. Keine Plan-Codes im Endnutzer-Text. Guard: php bin/ui-form-spacing-selftest.php.`

**Nachweis LP2c:** `php bin/ldap-phase2-selftest.php` → Exit 0. Offline: `extension_loaded('ldap')`-Flag + Source-Gate in `LdapAuthenticator`, `LdapSettings::sanitizeMode` (local/hybrid/ldap_only + Fallback), `config/ldap.local.php.example` lesbar mit `enabled=false` / leerem `bind_password`. Kein `ldap_bind`/`ldap_connect`/Readiness-Ping. Keine Secrets.

**Prompt LP2c:**  
`Nur Mini-ID LP2c laut docs/LDAP-PHASE2-REST-PLAN.md. Nur neues bin/ldap-phase2-selftest.php. Offline, kein ldap_bind gegen Netz.`

### LP3 — GEX45 Ops (php-ldap + Verzeichnis)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP3a | Auf GEX45: `php-ldap` (php8.x-ldap) · `php -m \| grep ldap` | 🔴 | [x] 2026-12-03 · `php8.5-ldap=8.5.4-0ubuntu1.6` · CLI+FPM · kein CRM-Modus-Wechsel |
| LP3b | Verzeichnisdienst erreichbar (OpenLDAP/FreeIPA) · TLS/LDAPS · Ops-Notiz **ohne** Secrets | 🔴 | [x] 2026-12-03 · OpenLDAP loopback · **STARTTLS** enforced (`simple_bind=128`) |
| LP3c | `php bin/ldap-readiness.php` auf GEX-Instanz: Extension OK; Config darf noch fehlen | 🔴 | [x] 2026-12-03 · Extension OK · `ldap.local.php` fehlt · Modus `local` · Exit 1 |

**Ops-Nachweis LP3a (ohne Secrets):** Auf GEX45 fehlte die Extension → `sudo apt-get install -y php8.5-ldap` → `php -m | grep ldap` → `ldap`; `extension_loaded('ldap')=1`; Ini unter `cli`/`fpm` `conf.d/20-ldap.ini`. CRM-Auth-Modus unverändert; keine `ldap.local.php` committed.

**Ops-Nachweis LP3b (ohne Secrets):** Auftrag OpenLDAP → auf GEX45 `slapd` + `ldap-utils` (`2.6.10+dfsg-1ubuntu5`). `base_dn=dc=gex45,dc=local`. Loopback: `ldap://127.0.0.1:389/` · `ldaps://127.0.0.1:636/` · `ldapi:///`. Self-signed `/etc/ldap/tls/`. **STARTTLS primary:** `olcSecurity: simple_bind=128` (Plain-Admin-Bind → Confidentiality required; nach `ldap_start_tls` Admin-Bind OK) · `olcLocalSSF: 256` (ldapi). Nachweis: `-ZZ` → `namingContexts: dc=gex45,dc=local`; PHP `php_starttls_admin=1` / `php_plain_admin=0`. UFW ohne öffentliche 389/636. Admin-PW nur `/root/dg-ldap-ops/` (nicht Git). **LP4-Hinweis:** `host=127.0.0.1` `port=389` `use_tls=true` `use_ssl=false` (wie `LdapAuthenticator`). Keine live-`ldap.local.php`; kein CRM-Modus-Wechsel.

**FreeIPA-Check (Auftrag, ohne Secrets):** Auf GEX45 **Ubuntu 26.04** gibt es **kein** `freeipa-server`-Paket (`apt-cache policy` → Candidate none). Nur `freeipa-client` 4.13.1-1. Externes IPA (`idm`/`ipa` DNS) :389/:636 refused. **Kein** FreeIPA-Client-Join ohne Server; OpenLDAP+STARTTLS bleibt das LP3b-Verzeichnis. FreeIPA-Server bräuchte eigenen Host (typ. RHEL/CentOS-Stream) oder expliziten Container-Auftrag.

**Prompt LP3a:**  
`Nur Mini-ID LP3a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur Ops-Nachweis php-ldap auf GEX45. Kein CRM-Modus-Wechsel. Keine Secrets in Git.`

**Prompt LP3b:**  
`Nur Mini-ID LP3b laut docs/LDAP-PHASE2-REST-PLAN.md. Nur Ops-Nachweis Verzeichnisdienst/TLS von GEX45. Kein CRM-Modus-Wechsel. Keine Secrets in Git.`

**Ops-Nachweis LP3c (ohne Secrets):** Auf GEX45 CRM-Instanz `ganz-om.de` (= vHost `crm-gex.ganz-soft.de`):  
`DG_INSTANCE_ROOT=/var/www/dg-crm/instances/ganz-om.de php /var/www/dg-crm/shared/bin/ldap-readiness.php`  
→ Modus **local**; **[OK] PHP-Extension ldap**; `ldap.local.php` **fehlt** (erwartet); Host/enabled/Ping **OFFEN**; Gesamt **NOCH NICHT BEREIT**, Exit **1**. Kein CRM-Modus-Wechsel; nichts Secret-haltiges angelegt/committed. Weiter **LP4** (`ldap.local.php`).

**Prompt LP3c:**  
`Nur Mini-ID LP3c laut docs/LDAP-PHASE2-REST-PLAN.md. Nur ldap-readiness.php auf GEX-Instanz. Extension OK; Config darf fehlen. Kein CRM-Modus-Wechsel. Keine Secrets in Git.`

### LP4 — Instanz-Config (nicht committen)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP4a | Auf Zielinstanz: Example → `ldap.local.php` · host/base_dn/bind | 🔴 | [x] 2026-12-03 · `enabled=false` · CRM-Modus **local** · nicht in Git |
| LP4b | `enabled => true` erst nach Ping | 🔴 | [x] 2026-12-03 · Ping OK → `enabled=true` · CRM-Modus **local** · nicht in Git |
| LP4c | Readiness „BEREIT“ oder Restblocker — **Datei nicht committen** | 🔴 | [x] 2026-12-03 · **BEREIT** Exit 0 · Datei nicht in Git |

**Ops-Nachweis LP4a (ohne Secrets):** Probe-Instanz `instances/ganz-om.de` (= `crm-gex.ganz-soft.de`). Aus Example + LP3b-Ops: `host=127.0.0.1` `port=389` `use_tls=true` `use_ssl=false` · `base_dn=dc=gex45,dc=local` · `bind_dn=cn=admin,dc=gex45,dc=local` · Bind-PW nur auf Server (wie `/root/dg-ldap-ops/admin.pass`, nicht in Git/Docs). Datei: `…/instances/ganz-om.de/config/ldap.local.php` **und** Kopie unter `…/shared/config/ldap.local.php` (DG_ROOT liest Shared). Rechte `640` Owner wie `database.local.php`. `enabled=false`. CRM `LdapSettings::forForm()` → Modus **local**, `local_configured=yes`, `local_enabled=no`, `isLdapEnabled=no`. Kein WordPress. Weiter **LP4b** (`enabled=true` nach Ping).

**Ops-Nachweis LP4b (ohne Secrets):** Vor `enabled=true`: PHP-Ping gegen OpenLDAP (STARTTLS + Admin-Bind, gleiche Parameter wie LP4a) → **PING=OK**. Danach nur Flag `enabled` false→true in Instanz- **und** Shared-`ldap.local.php` (DG_ROOT). CRM-Auth-Modus unverändert **local** (`isLdapEnabled=no`). Nach Enable: `php bin/ldap-readiness.php` im Shared-Baum → Extension/Config/Host/enabled/Ping alle **OK**, Gesamt **BEREIT**, Exit **0**. Keine Secrets in Git; kein Hybrid-Umschalten (→ LP5).

**Ops-Nachweis LP4c (ohne Secrets):** Formale Readiness auf Probe:  
`DG_INSTANCE_ROOT=/var/www/dg-crm/instances/ganz-om.de php /var/www/dg-crm/shared/bin/ldap-readiness.php`  
→ Modus **local**; alle Items **OK** (Extension, Config, Host `127.0.0.1`, `enabled=true`, Ping); Gesamt **BEREIT für LDAP-Login**, Exit **0**. `local_enabled=yes`, `isLdapEnabled=no` (UI noch local). `ldap.local.php` nur auf Server (`640`), **nicht** in Git. Kein Restblocker für LP4; weiter **LP5** (Hybrid in CRM-UI).

**Prompt LP4a:**  
`Nur Mini-ID LP4a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur Instanz-Datei ldap.local.php. Nicht git add. CRM-Modus noch local. Kein WordPress.`

**Prompt LP4b:**  
`Nur Mini-ID LP4b laut docs/LDAP-PHASE2-REST-PLAN.md. Nur enabled=true nach Ping auf Zielinstanz. Nicht git add. CRM-Modus noch local. Kein WordPress.`

**Prompt LP4c:**  
`Nur Mini-ID LP4c laut docs/LDAP-PHASE2-REST-PLAN.md. Nur ldap-readiness BEREIT/Restblocker auf GEX-Instanz. ldap.local.php nicht committen. Kein Hybrid-Umschalten.`

### LP5 — CRM hybrid

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP5a | Einstellungen → Anmeldung / LDAP: **Hybrid**, JIT, Default-Rolle | 🔴 | [x] 2026-12-03 · UI-Save Hybrid+JIT+Rolle |
| LP5b | UI: local.php vorhanden/aktiviert · Modus hybrid | 🔴 | [x] 2026-12-03 · UI-Nachweis Hybrid · local.php aktiv · JIT/Rolle |

**Ops-Nachweis LP5a (ohne Secrets):** Probe `https://crm-gex.ganz-soft.de`. Vorher CRM-Modus absichtlich **local** (nur für Nachweis). Break-Glass lokal (`Cursor_crm_*`, Werte nicht in Docs/Chat) → Einstellungen → Anmeldung / LDAP: UI selected **local** → Formular-POST `ldap_mode=hybrid` + `ldap_jit_provision=1` + `ldap_default_role=dg_eigenmitarbeiter` + `ldap_save` (CSRF) → **302** zurück auf Tab · Flash gespeichert · UI selected **hybrid**, JIT **Ja — bei erstem Login**, Standard-Rolle **Mitarbeiter** (`dg_eigenmitarbeiter`). Danach `LdapSettings::mode=hybrid`, `ldapOnly=no`, `isLdapEnabled=yes`, Readiness Modus hybrid. Kein `ldap_only`. Keine Secrets in Docs.

**Prompt LP5a:**  
`Nur Mini-ID LP5a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur CRM-UI LDAP hybrid. Kein ldap_only.`

**Ops-Nachweis LP5b (ohne Secrets):** Probe `https://crm-gex.ganz-soft.de` · Break-Glass lokal (`Cursor_crm_*`, Werte nicht in Docs/Chat). Einstellungen → Anmeldung / LDAP: Anmeldemodus **Hybrid** (kein `ldap_only`) · `ldap.local.php` **vorhanden** · LDAP aktiviert **ja** · Host `127.0.0.1` · JIT **Ja — bei erstem Login** · Standard-Rolle **Mitarbeiter** · Readiness alle OK. Keine Form-Änderung/Speichern in diesem Mini-ID. Hybrid/JIT/Rolle bereits gesetzt beobachtet (LP5a-Haken separat). Weiter **LP6** Hybrid-Smoke.

**Prompt LP5b:**  
`Nur Mini-ID LP5b laut docs/LDAP-PHASE2-REST-PLAN.md. Nur UI-Nachweis: Einstellungen → Anmeldung/LDAP zeigt Hybrid, local.php aktiv, JIT/Rolle. Break-Glass Cursor (Secrets Cursor_crm_*) zum Einloggen nutzen. Kein ldap_only. Keine Secrets in Docs/Chat. Kein Refactor.`

### LP6 — Hybrid-Smoke

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP6a | LDAP-Passwort → Session · `auth_source` / `auth_external_id` | 🔴 | [x] 2026-12-03 · Hybrid-Smoke PASS |
| LP6b | Falsches LDAP-Passwort → hybrid/lokal-Verhalten | 🔴 | [x] 2026-12-03 · wrong-pw → fail + Hybrid-Fallthrough |
| LP6c | Lokaler Admin-Fallback · AuditLog | 🔴 | [x] 2026-12-03 · local breakglass + `login_success` |

**Ops-Nachweis LP6a (ohne Secrets):** Probe `crm-gex.ganz-soft.de` (= `instances/ganz-om.de`), Modus **hybrid**, `ldap_only=no`. LDAP-User `uid=cursor` (OpenLDAP `ou=people`) → CRM-Login: `AuthService::attempt` **true**, Session `dg_user_id=1`, HTTP `POST /login` → **302** `/app`, `GET /app` **200** (kein Passwort-Feld). DB: `auth_source=ldap`, `auth_external_id` = LDAP `entryUUID` (36 Zeichen). `LdapAuthenticator::authenticate` Profil OK. `dg_audit_log`: `login_success` user_id=1. Kein `ldap_only`. Keine Secrets in Git/Docs. Weiter **LP6b**.

**Ops-Nachweis LP6b (ohne Secrets):** Gleiche Probe, Modus **hybrid**. Falsches Passwort für `cursor`: `LdapAuthenticator::authenticate` → **null**; `AuthService::attempt` → **false**; keine Session. Audit `login_failed` **ohne** Suffix `(LDAP)` (= Hybrid-Fallthrough auf lokale Prüfung, nicht `ldap_only`-Pfad). Lokaler User vorhanden, `verifyPassword(wrong)` false. HTTP `POST /login` → **200** (Login-Form bleibt); `/app` → Redirect **Login**. Kontroll-Login mit korrektem LDAP-PW weiterhin OK. Kein `ldap_only`. Keine Secrets in Docs. Weiter **LP6c**.

**Ops-Nachweis LP6c (ohne Secrets):** Gleiche Probe, Modus **hybrid**. Lokaler Break-Glass-Admin `breakglass` (`auth_source=local`, Rolle administrator, **nicht** in OpenLDAP). LDAP-Auth → **null**; lokales `verifyPassword` OK; `AuthService::attempt` → **true**, Session user_id=2; Audit `login_success` user_id=2 ohne `(LDAP)`-Tag. HTTP `POST /login` → **302** `/app`, `GET /app` **200**. Passwort nur Server `/root/dg-ldap-ops/breakglass-lp6c.pass` (nicht Git/Docs). Kein `ldap_only`. **LP6 Abnahme** damit erfüllt; optional weiter LP7.

**Prompt LP6a:**  
`Nur Mini-ID LP6a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur Hybrid-Smoke. Kein ldap_only. Keine Secrets in Docs.`

**Prompt LP6b:**  
`Nur Mini-ID LP6b laut docs/LDAP-PHASE2-REST-PLAN.md. Nur Hybrid-Smoke falsches LDAP-Passwort. Kein ldap_only. Keine Secrets in Docs.`

**Prompt LP6c:**  
`Nur Mini-ID LP6c laut docs/LDAP-PHASE2-REST-PLAN.md. Nur lokaler Admin-Fallback + AuditLog. Kein ldap_only. Keine Secrets in Docs.`

### LP7 — Gruppen / JIT

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP7a | `group_role_map` → CRM-Rolle | 🔴 | [x] 2026-12-03 |
| LP7b | JIT an/aus Nachweis | 🔴 | [x] 2026-12-03 |

**Ops-Nachweis LP7a (ohne Secrets):** Probe `instances/ganz-om.de` / OpenLDAP `dc=gex45,dc=local`. `group_role_map` in Instanz-`ldap.local.php`: `crm-admins→administrator`, `crm-staff→dg_eigenmitarbeiter`. Verzeichnis: `ou=groups` · `cn=crm-admins` (`groupOfNames`) · User `uid=cursor` mit `memberOf` · Overlay `memberof` aktiv. CRM-Modus bereits **hybrid** · Readiness Exit 0. Nachweis: (1) Reflection `mapEntryToProfile` → cursor=`administrator`, synthetisch crm-staff=`dg_eigenmitarbeiter`, ohne Gruppe=`default_role`. (2) Live `LdapAuthenticator::authenticate('cursor')` + `UserRepository::syncFromLdap` → `dg_users.role=administrator`, `auth_source=ldap`. Repo: `resolveRole` normalisiert via `CrmRole`; Offline `php bin/ldap-group-role-lp7a-selftest.php`. Keine Secrets in Git.

**Prompt LP7a:**  
`Nur Mini-ID LP7a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur group_role_map → CRM-Rolle. Keine Secrets. Kein WordPress. Kein ldap_only.`

**Ops-Nachweis LP7b (ohne Secrets):** Probe `instances/ganz-om.de`, Modus **hybrid**. Neuer OpenLDAP-User `uid=jitprobe` in `cn=crm-staff` (Passwort nur `/root/dg-ldap-ops/jitprobe-lp7b.pass`, nicht Git). **JIT an:** `authenticate` + `syncFromLdap` legt `dg_users` an (`role=dg_eigenmitarbeiter`, `auth_source=ldap`). **JIT aus:** CRM-Zeile entfernt, `jit_provision=false` → `syncFromLdap` → **null**, `AuthService::attempt` → **false**, kein neuer Datensatz. Danach JIT wieder **an**, User erneut provisioniert. Kein `ldap_only`. Keine Secrets in Docs. Weiter optional **LP8**.

**Prompt LP7b:**  
`Nur Mini-ID LP7b laut docs/LDAP-PHASE2-REST-PLAN.md. Nur JIT an/aus Nachweis. Kein ldap_only. Keine Secrets in Docs.`

### LP8 — Optional ldap_only

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP8a | Freigabe: Hybrid grün + Break-Glass dokumentiert | 🟢 | [x] 2026-12-03 · Freigabe-Satz + Break-Glass |
| LP8b | `ldap_only` Smoke | 🔴 | [x] 2026-12-03 · Probe ldap_only PASS |
| LP8c | Rollback auf hybrid in UI | 🔴 | [x] 2026-12-03 · UI → hybrid · Break-Glass OK |

#### Freigabe-Kriterien LP8a (Nachweis)

| # | Kriterium | Nachweis |
|---|-----------|----------|
| 1 | Readiness Exit 0 | LP4c 2026-12-03 |
| 2 | CRM-Modus hybrid (nicht ldap_only) | LP5b beobachtet |
| 3 | Hybrid-Login + `auth_source`/`auth_external_id` | LP6a |
| 4 | Falsches LDAP-PW → Hybrid-Fallthrough | LP6b |
| 5 | Lokaler Admin-Fallback + Audit | LP6c (`breakglass`, `auth_source=local`) |
| 6 | Optional Gruppen/JIT | LP7a–b ✅ |
| 7 | Break-Glass für `ldap_only` dokumentiert | **dieser Abschnitt** + [`LDAP-INTEGRATION.md`](LDAP-INTEGRATION.md) § Break-Glass |

#### Freigabe-Satz (verbindlich)

> **ldap_only-Gate LP8a ist offen (2026-12-03).**  
> Erlaubt: **LP8b** (`ldap_only` Smoke auf Probe) und **LP8c** (Rollback auf hybrid in UI).  
> **Nicht** ohne erneute Freigabe: Produktiv-`ldap_only` auf Kundeninstanzen.  
> Hybrid-Mindest-Go-Live (LP6) und Break-Glass-Doku sind Voraussetzung — erfüllt.

**LP8a = Doc-Haken + Freigabe-Satz — kein Moduswechsel.** `ldap_only` erst in LP8b.

#### Break-Glass (Ops, ohne Secrets)

In **hybrid** greift lokales Admin-Konto (LP6c: User `breakglass`, `auth_source=local`; Passwort nur Server `/root/dg-ldap-ops/`, nicht Git/Docs).

In **`ldap_only`** ignoriert `AuthService` lokale Passwörter — UI-Login mit Break-Glass **funktioniert nicht**, solange LDAP aktiv (`enabled=true` + Modus `ldap_only`). Wiederherstellung:

1. **Bevorzugt:** noch eingeloggter Admin → Einstellungen → Anmeldung / LDAP → Modus **Hybrid** speichern (**LP8c**).
2. **Ohne Session (Notfall, SSH GEX45):** temporär in Instanz-`config/ldap.local.php` (und Shared-Kopie, falls DG_ROOT Shared liest) `enabled => false` setzen → `/login` wieder lokal → Break-Glass-Admin → Modus auf **hybrid** → `enabled => true` zurück. Alternative: `SettingsStore` Key `ldap` → `mode=hybrid` per PHP-CLI auf der Instanz (kein Secret in Docs).
3. Danach Verzeichnis/Connectivity prüfen (`php bin/ldap-readiness.php`); erst dann erneut über LP8b an `ldap_only` denken.

Keine Secrets in Git. Kein WordPress. Kein Tenant-Hardcode.

**Ops-Nachweis LP8b (ohne Secrets):** Probe `crm-gex.ganz-soft.de` (= `instances/ganz-om.de`). CRM-Modus hybrid→**ldap_only** (`SettingsStore` Key `ldap`; Readiness zeigt Modus `ldap_only`, Exit 0). (1) LDAP-User `uid=cursor`: `LdapAuthenticator::authenticate` OK · `AuthService::attempt` **true** · Session `dg_user_id=1` · HTTP `POST /login` → **302** `/app`, `GET /app` **200** (kein Passwort-Feld) · DB `auth_source=ldap`, `auth_external_id` Länge 36 · Audit `login_success` user_id=1. (2) Lokaler Break-Glass `breakglass` (`auth_source=local`, `verifyPassword` weiterhin **ja**): `AuthService::attempt` **false** · Audit `login_failed` mit Suffix `(LDAP)` · HTTP `POST /login` → **200** Login-Form · `GET /app` → **302** `/login`. Kein Produktiv-Cutover. Secrets nur Server/`Cursor_crm_*` (nicht Git/Docs). Modus bleibt **ldap_only** für **LP8c** Rollback.

**Prompt LP8b:**  
`Nur Mini-ID LP8b laut docs/LDAP-PHASE2-REST-PLAN.md. Nur ldap_only Smoke auf Probe. Break-Glass vorher bekannt. Keine Secrets in Docs. Kein Produktiv-Cutover.`

**Ops-Nachweis LP8c (ohne Secrets):** Probe `crm-gex.ganz-soft.de`. Vorher Modus **ldap_only**. LDAP-Admin `uid=cursor` → Session → Einstellungen → Anmeldung / LDAP: UI zeigte `ldap_only` selected → Formular-POST `ldap_mode=hybrid` + `ldap_save` (CSRF) → **302** zurück auf Tab · UI selected **hybrid** · Flash gespeichert. Danach: `LdapSettings::mode=hybrid`, `ldapOnly=no`, Readiness Modus hybrid. Lokaler Break-Glass `breakglass`: HTTP `POST /login` → **302** `/app`, App **200**; `AuthService::attempt` **true**, Session user_id=2; Audit `login_success` (ohne `(LDAP)`-Suffix). Keine Secrets in Git/Docs. Weiter optional **LP10** Closeout.

**Prompt LP8c:**  
`Nur Mini-ID LP8c laut docs/LDAP-PHASE2-REST-PLAN.md. Nur Rollback CRM-Modus ldap_only → hybrid (Probe). Keine Secrets in Docs.`

### LP9 — gestrichen

WordPress / dg-user / OpenStage **nicht** Teil Phase 2. Historische Notizen nur noch in alter Fachdoku, nicht abarbeiten.

### LP10 — Closeout

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP10a | `LDAP-INTEGRATION.md` Checkliste abhaken | 🟢 | [x] 2026-12-03 |
| LP10b | `TODOS.md` + IQ-STROM §C2 Haken | 🟢 | [x] 2026-12-03 |
| LP10c | Welche Instanzen hybrid/ldap_only (nur Ops-Doc) | 🟢 | [x] 2026-12-03 |

**Nachweis LP10a:** In [`LDAP-INTEGRATION.md`](LDAP-INTEGRATION.md) § Checkliste Go-Live sind alle technischen Haken LP3–LP8 (Migration 078, Readiness, Hybrid-Login, Gruppen/JIT, Break-Glass, ldap_only Freigabe/Smoke/Rollback) **[x]**. Offen nur Doc-Closeout **LP10b** (TODOS + IQ-STROM §C2) und **LP10c** (Instanz-Modi Ops-Doc). Kein Code, kein Ops, keine Secrets, kein WordPress.

**Prompt LP10a:**  
`Nur Mini-ID LP10a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur LDAP-INTEGRATION.md Checkliste abhaken. Kein TODOS/IQ-STROM (LP10b). Kein Instanz-Ops-Doc (LP10c).`

**Nachweis LP10b:** [`TODOS.md`](TODOS.md) Prioritäten-Zeile LDAP Phase 2 und [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) §C2 auf Stand **LP10a–b ✅**, weiter **LP10c**. Checkliste in [`LDAP-INTEGRATION.md`](LDAP-INTEGRATION.md) LP10b **[x]**. Kein Instanz-Ops-Doc (LP10c), kein Code, keine Secrets.

**Prompt LP10b:**  
`Nur Mini-ID LP10b laut docs/LDAP-PHASE2-REST-PLAN.md. Nur TODOS.md + IQ-STROM §C2 Haken. Kein Instanz-Ops-Doc (LP10c).`

**Nachweis LP10c (ohne Secrets):** Ops-Tabelle in [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md) § LDAP Auth-Modus. Live 2026-12-03: GEX45-Probe `crm-gex.ganz-soft.de` / `instances/ganz-om.de` → CRM-Modus **hybrid**, `ldap.local.php` enabled, Readiness **BEREIT**. All-Inkl-CRM (`dg.ganz-soft.de`, `ganz-om.de`, `dg.ganz-om.de`, `ganz-soft.de`, `kontur-cosmetics.de`) → **local**, keine `ldap.local.php`. `office.iqstrom.com` → keine `ldap.local.php` (Default local). **Keine** Instanz `ldap_only`. Kein Produktcode, keine Secrets.

**Prompt LP10c:**  
`Nur Mini-ID LP10c laut docs/LDAP-PHASE2-REST-PLAN.md. Nur Ops-Doc Instanz-Modi hybrid/ldap_only. Keine Secrets. Kein Tenant im Produktcode.`

---

## Abnahme (Mindest-Go-Live = LP6)

- [x] `php bin/ldap-readiness.php` → Exit 0 auf GEX45-Instanz (LP4c 2026-12-03)
- [x] Hybrid-Login Test-User OK — LP6a 2026-12-03 (`auth_source=ldap` + Session)
- [x] Lokaler Admin-Fallback OK — LP6c 2026-12-03 (`breakglass` / `auth_source=local`)
- [x] Keine Secrets in Git (`ldap.local.php` nicht committed) — LP4a–c
- [x] AuditLog Login nachvollziehbar — `login_success` LDAP (LP6a) + lokal (LP6c); `login_failed` Hybrid (LP6b)

Optional: LP7 ✅ → LP8 ✅ → LP10 ✅ (LP10a–c).

---

## Referenzen

- `docs/LDAP-INTEGRATION.md` — Fach & Phase-1-Ist
- `docs/PHASE-B-REST-PLAN.md` — GEX45 PB* (Server da)
- `docs/SERVER-MIGRATION.md` — GEX45-1
- `docs/CLOUD-AGENT-ACCESS.md` — SSH / rsync
- `AGENTS.md` — gleicher Code, eigene Instanz-Dateien
