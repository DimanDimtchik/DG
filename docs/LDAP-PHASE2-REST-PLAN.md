# LDAP Phase 2 — Rest (tokenarm)

> **Eine Chat-Session = eine Mini-ID.**  
> Fach: [`LDAP-INTEGRATION.md`](LDAP-INTEGRATION.md) · Roadmap C2: [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) · Hetzner-Gates: [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md)  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md)

Stand: **2026-12-03** · Branch-Empfehlung: `DG/ldap-…`  
**Nur Plan / genannte Mini-ID — keine Live-LDAP-Aktivierung ohne Auftrag + Server-Gate.**

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Kein Explorer** | Nur Datei(en) / Checkliste der Mini-ID |
| **1 ID = 1 Commit oder 1 Ops-Nachweis** | Spec, Hinweistext, Selftest **oder** ein Smoke auf Zielserver |
| **Kein Tenant im Produktcode** | Keine Kunden-/Instanz-Firmen in `src/`/`views/`; Hosts/DN nur Ops-Docs + `ldap.local.php` |
| **Secrets nie in Git** | Bind-Passwort, WP-Token nur in `config/ldap.local.php` (gitignored) |
| **Kein LDAP-Server im CRM** | CRM bleibt **Client**; OpenLDAP/FreeIPA extern |
| **Hybrid vor ldap_only** | Lokaler Admin-Fallback bis Cutover bestätigt |
| **Hetzner-Gate** | Live-Bind / Hybrid-Smoke erst wenn Zielserver php-ldap + erreichbaren Host hat (nach PB2+; Produktiv nach PB4) |

**Chat-Prompt:**  
`Nur Mini-ID LP1a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur genannte Datei(en)/Checkliste. Kein Refactor. Keine Secrets committen. Kein Tenant-Hardcode. Kein ldap_only ohne Hybrid-Smoke.`

---

## Token-Stufen

| Symbol | Wann |
|--------|------|
| 🟢 | Doc, Checkliste, Hinweistext, Example ohne Secret |
| 🟡 | kleines PHP / Selftest / UI-Text (ohne Live-Bind) |
| 🔴 | Mensch am Server · DNS/VPN · Live-Login gegen Verzeichnis |

---

## Fachziel (verbindlich) — LP0

### Problem

Phase 1 (Kasserver) ist vorbereitet: Migration **078**, `LdapAuthenticator`, Einstellungen-UI, `ldap-readiness.php`. Live-Login ist bewusst **aus** (`mode=local`, oft kein php-ldap, keine `ldap.local.php`). Nach Hetzner fehlt ein **zerlegter** Go-Live-Pfad: Config, Hybrid-Test, Rollen/JIT, optional WP-Plugin — ohne einen teuren Mega-Chat.

### Zielbild Phase 2

| Thema | Regel |
|-------|--------|
| **Config** | `config/ldap.local.php` je Instanz aus Example; `enabled=true` erst nach Ping |
| **Modus** | zuerst **hybrid**; `ldap_only` erst nach nachgewiesenem Hybrid + lokalem Admin-Fallback |
| **Login** | LDAP-Bind → Profil → `UserRepository::syncFromLdap()`; sonst lokal (hybrid) |
| **JIT** | nur wenn Flag an; sonst vorab angelegte CRM-Konten |
| **Rollen** | `group_role_map` in local.php; Default-Rolle aus CRM-Einstellungen |
| **WordPress** | optional: Plugin-Code aus No-Repo-Chat ins Repo + REST-URL/Token lokal |
| **Prüfbarkeit** | Readiness CLI Exit 0 · AuditLog Login · kein Secret in Logs/UI |

### Nicht in diesem Plan

- Eigenen LDAP-Server-Code im CRM
- Stripe / ELSTER live / Shared-Core-Cutover (andere Pläne)
- Tenant-Hardcodes oder Kopieren fremder Instanz-DBs
- Produktiv-`ldap_only` ohne Hybrid-Abnahme

### Ist (Code, Kurz)

| Baustein | Ort | Stand |
|----------|-----|--------|
| Schema `auth_source` / `auth_external_id` | `078_user_auth_source.sql` | ✅ Phase 1 |
| Example-Config | `config/ldap.local.php.example` | ✅ |
| Client Bind/Suche/Profil | `src/Auth/LdapAuthenticator.php` | ✅ |
| Modus local/hybrid/ldap_only | `src/Settings/LdapSettings.php` | ✅ |
| Login-Hook | `src/Auth/AuthService.php` | ✅ |
| JIT / Sync | `UserRepository::syncFromLdap()` | ✅ |
| UI Einstellungen | `views/settings/tab-ldap.php` | ✅ |
| CLI Readiness | `bin/ldap-readiness.php` | ✅ |
| Live `ldap.local.php` | Instanz (gitignored) | ❌ bis Ops |
| Hybrid-Smoke Hetzner | — | ❌ Gate |
| WP Plugin im Repo | `wordpress/…` (geplant) | ❌ No-Repo-Handoff |

---

## Parent-Übersicht

| ID | Thema | Status | Token |
|----|--------|--------|-------|
| **LP0** | Spec / dieser Plan | [x] 2026-12-03 | 🟢 |
| **LP1** | Docs-Hygiene + Verweise TODOS / Integration / IQ-STROM | [x] 2026-12-03 | 🟢 |
| **LP2** | Repo-Prep ohne Live-Server (Example/Hinweise/Selftest) | [ ] | 🟢🟡 |
| **LP3** | Server: php-ldap + Verzeichnis erreichbar (Ops) | [ ] Gate | 🔴 |
| **LP4** | `ldap.local.php` auf Zielinstanz (ohne Commit) | [ ] Gate | 🔴 |
| **LP5** | CRM-Einstellungen hybrid + JIT/Rolle | [ ] Gate | 🔴 |
| **LP6** | Hybrid-Login Smoke + Audit | [ ] Gate | 🔴 |
| **LP7** | Gruppen→Rollen + JIT-Nachweis | [ ] Gate | 🔴 |
| **LP8** | Optional `ldap_only` (nach Hybrid grün) | [ ] Gate | 🔴 |
| **LP9** | WordPress Plugin-Handoff (optional) | [ ] | 🟢🟡🔴 |
| **LP10** | Closeout Docs/Haken | [ ] | 🟢 |

**Reihenfolge:** LP0 ✅ → LP1 ✅ → **LP2**.  
**LP3–LP8** erst nach Auftrag **und** Server-Gate (mindestens Probe mit php-ldap; Produktiv nach PB4).  
**LP9** parallel möglich (Plugin-Code), Live-REST erst mit Token auf Instanz.  
**LP10** nach LP6 (Mindest-Go-Live) oder nach LP8/LP9 je Scope.

---

## Mini-IDs

### LP0 — Plan

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP0a | Dieser Plan angelegt | 🟢 | [x] 2026-12-03 |
| LP0b | Verweise in `TODOS.md` + `LDAP-INTEGRATION.md` + IQ-STROM §C2 (siehe LP1) | 🟢 | [x] 2026-12-03 |

**Prompt:** `Nur Mini-ID LP0a laut docs/LDAP-PHASE2-REST-PLAN.md — Plan existiert; keine Code-Änderung.`

---

### LP1 — Docs-Hygiene (jetzt, ohne Server)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP1a | `TODOS.md`: LDAP Phase 2 → dieser Plan; Detail-Handoff-Zeile; „zurückgestellt“-Link | 🟢 | [x] 2026-12-03 |
| LP1b | `LDAP-INTEGRATION.md`: Checkliste Migration **078** (nicht 065); Link Phase-2-Plan; Stand-Datum | 🟢 | [x] 2026-12-03 |
| LP1c | `IQ-STROM-HETZNER-TODO.md` §C2: Verweis auf Mini-IDs LP0–LP10 | 🟢 | [x] 2026-12-03 |

**Prompt LP1a:**  
`Nur Mini-ID LP1a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur docs/TODOS.md. Kein PHP.`

**Prompt LP1b:**  
`Nur Mini-ID LP1b laut docs/LDAP-PHASE2-REST-PLAN.md. Nur docs/LDAP-INTEGRATION.md. Migration 078 korrigieren. Kein PHP.`

**Prompt LP1c:**  
`Nur Mini-ID LP1c laut docs/LDAP-PHASE2-REST-PLAN.md. Nur docs/IQ-STROM-HETZNER-TODO.md §C2. Kein PHP.`

---

### LP2 — Repo-Prep (ohne Live-Bind)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP2a | `ldap.local.php.example`: Kommentar-Block Phase-2-Reihenfolge (hybrid→Smoke→optional ldap_only); Placeholder-DN generisch halten | 🟢 | [ ] |
| LP2b | UI-Hinweis in `tab-ldap.php`: Verweis auf Phase-2-Plan / CLI (Endnutzer-Text ohne Plan-Codes) | 🟢 | [ ] |
| LP2c | Optional: `bin/ldap-phase2-selftest.php` — nur offline (Extension-Flag, Mode-Sanitize, Example lesbar); **kein** Netz-Bind | 🟡 | [ ] |

**Prompt LP2a:**  
`Nur Mini-ID LP2a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur config/ldap.local.php.example. Keine Secrets. Kein enabled=true Default.`

**Prompt LP2b:**  
`Nur Mini-ID LP2b laut docs/LDAP-PHASE2-REST-PLAN.md. Nur views/settings/tab-ldap.php. Katalog-Klassen. Keine Plan-Codes im Endnutzer-Text. Guard: php bin/ui-form-spacing-selftest.php.`

**Prompt LP2c:**  
`Nur Mini-ID LP2c laut docs/LDAP-PHASE2-REST-PLAN.md. Nur neues bin/ldap-phase2-selftest.php. Offline, kein ldap_bind gegen Netz.`

---

### LP3 — Server-Gate (Ops)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP3a | Zielhost: Paket `php-ldap` (bzw. php8.x-ldap) installiert · `php -m \| grep ldap` | 🔴 | [ ] Gate |
| LP3b | Verzeichnisdienst erreichbar (OpenLDAP/FreeIPA) · TLS/LDAPS · Notiz in Ops-Doc **ohne** Secrets | 🔴 | [ ] Gate |
| LP3c | `php bin/ldap-readiness.php` auf Ziel: Extension OK; Config darf noch fehlen | 🔴 | [ ] Gate |

**Prompt LP3a:**  
`Nur Mini-ID LP3a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur Ops-Nachweis php-ldap. Kein CRM-Modus-Wechsel. Keine Secrets in Git.`

---

### LP4 — Instanz-Config (Ops, nicht committen)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP4a | Auf Zielinstanz: `cp config/ldap.local.php.example config/ldap.local.php` · host/base_dn/bind anpassen | 🔴 | [ ] Gate |
| LP4b | `enabled => true` erst nach erfolgreichem Ping (Readiness-Item Verbindung) | 🔴 | [ ] Gate |
| LP4c | Nachweis: Readiness „BEREIT“ oder klarer Restblocker in Session-Notiz — **Datei nicht committen** | 🔴 | [ ] Gate |

**Prompt LP4a:**  
`Nur Mini-ID LP4a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur Instanz-Datei ldap.local.php. Nicht git add. CRM-Modus noch local lassen.`

---

### LP5 — CRM-Einstellungen hybrid

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP5a | Einstellungen → Anmeldung / LDAP: Modus **Hybrid**, JIT nach Vorgabe, Default-Rolle | 🔴 | [ ] Gate |
| LP5b | Speichern · UI zeigt local.php vorhanden / aktiviert · Modus hybrid | 🔴 | [ ] Gate |

**Prompt LP5a:**  
`Nur Mini-ID LP5a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur CRM-UI Einstellungen LDAP hybrid. Kein ldap_only. Kein Plugin-Ausrollen.`

---

### LP6 — Hybrid-Login Smoke

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP6a | Test-User: Login mit LDAP-Passwort → Session OK · `auth_source`/`auth_external_id` gesetzt | 🔴 | [ ] Gate |
| LP6b | Negativ: falsches LDAP-Passwort → hybrid fällt auf lokal (wenn lokales Hash existiert) bzw. Fail | 🔴 | [ ] Gate |
| LP6c | Lokaler Admin-Fallback weiterhin möglich (hybrid) · AuditLog geprüft | 🔴 | [ ] Gate |

**Prompt LP6a:**  
`Nur Mini-ID LP6a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur Hybrid-Smoke Nachweis. Kein ldap_only. Keine Secrets in Docs.`

---

### LP7 — Gruppen / JIT

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP7a | Nutzer in LDAP-Gruppe laut `group_role_map` → CRM-Rolle stimmt | 🔴 | [ ] Gate |
| LP7b | JIT an: neuer LDAP-User → CRM-Konto angelegt; JIT aus: kein Auto-Konto | 🔴 | [ ] Gate |

**Prompt LP7a:**  
`Nur Mini-ID LP7a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur Rollen-Mapping-Smoke. Kein ldap_only.`

---

### LP8 — Optional ldap_only (Gate nach LP6/LP7)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP8a | Freigabe: Hybrid grün + bekannter Break-Glass-Admin-Weg dokumentiert (Ops) | 🟢 | [ ] Gate |
| LP8b | Modus `ldap_only` setzen · lokales Passwort wird ignoriert · Smoke | 🔴 | [ ] Gate |
| LP8c | Rollback-Pfad: zurück auf hybrid in UI (ohne Code-Hotfix) | 🔴 | [ ] Gate |

**Prompt LP8a:**  
`Nur Mini-ID LP8a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur Ops/Doc Freigabe. Kein Moduswechsel ohne LP6/LP7 ✅.`

---

### LP9 — WordPress / Plugin (optional)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP9a | Plugin-Quellcode aus No-Repo-Chat nach `wordpress/` (z. B. openstage-telefonbuch / dg-user) — **ohne** Tokens | 🟢 | [ ] |
| LP9b | README im Plugin-Ordner: REST-Endpunkte, Header-Token, dass CRM nur Client-URL in local.php hält | 🟢 | [ ] |
| LP9c | Optional Live: health/contacts mit Instanz-Token · Notiz ohne Secret | 🔴 | [ ] Gate |

**Prompt LP9a:**  
`Nur Mini-ID LP9a laut docs/LDAP-PHASE2-REST-PLAN.md. Nur wordpress/ Plugin-Handoff ohne Secrets. Kein CRM-Login-Umbau.`

---

### LP10 — Closeout

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP10a | `LDAP-INTEGRATION.md` Checkliste Go-Live abhaken (was erledigt) | 🟢 | [ ] |
| LP10b | `TODOS.md` LDAP Phase 2 → `[x]` + Datum; IQ-STROM §C2 Haken | 🟢 | [ ] |
| LP10c | Kurz: welche Instanzen hybrid/ldap_only (nur Ops-Doc, kein Produktcode) | 🟢 | [ ] |

**Prompt LP10b:**  
`Nur Mini-ID LP10b laut docs/LDAP-PHASE2-REST-PLAN.md. Nur Docs-Haken. Kein PHP.`

---

## Abnahme (Mindest-Go-Live = LP6)

- [ ] `php bin/ldap-readiness.php` → Exit 0 auf Ziel
- [ ] Hybrid-Login Test-User OK
- [ ] Lokaler Admin-Fallback OK
- [ ] Keine Secrets in Git (`git status` ohne `ldap.local.php`)
- [ ] AuditLog Login-Ereignisse nachvollziehbar

Optional danach: LP7 → LP8 → LP9.

---

## Referenzen

- `docs/LDAP-INTEGRATION.md` — Fach & Phase-1-Ist
- `docs/PHASE-B-REST-PLAN.md` — Hetzner PB*
- `docs/SERVER-MIGRATION.md` — Zielserver
- `docs/CLOUD-AGENT-ACCESS.md` — SSH / rsync-Zugang
- `AGENTS.md` — gleicher Code, eigene Instanz-Dateien
