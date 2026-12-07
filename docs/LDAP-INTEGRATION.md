# LDAP — Integration ins DG CRM

Stand: **2026-12-07** · Zielhost Server **gex45-1** (Anbieter **Hetzner**, HEL1; Kurz `gex45`/`GEX45`/`Hetzner` = dieselbe Maschine). CRM ist **LDAP-Client** — kein Verzeichnisdienst-Code im Produkt. Login-LDAP-Snapshot: [`archive/ldap-crm-login/`](../archive/ldap-crm-login/README.md).

**Produktziel (verbindlich):** LDAP = **Telefonbuch** aus CRM-Kontakten für OpenStage 40 / SIP / PC.  
**Ein Plan:** [`LDAP-PHASE2-REST-PLAN.md`](LDAP-PHASE2-REST-PLAN.md) — Fehler F1–F4, Login-Abnahmen LP* ❌ FEHLERHAFT zurückgesetzt, Mini-IDs **LT0–LT10 ✅**.  
**DN/Attribute:** [`LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md`](LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md) (LT2) · Mapper/Writer/Hook/CLI LT3–LT6 · Ops LT7–LT8 · Gerät-Checkliste [`LDAP-OPENSTAGE-PC-CHECKLISTE.md`](LDAP-OPENSTAGE-PC-CHECKLISTE.md) (LT9) · Closeout LT10.

**CRM-Login:** **lokal** (`dg_users` / `password_hash`) — **ohne** LDAP (**LT10** Docs/UI bestätigt).  
**WordPress / dg-user:** tot / nicht weiterverfolgen.

---

## Abgrenzung Login lokal / LDAP nur Telefonbuch (LT1)

| | CRM-Login | LDAP Telefonbuch |
|---|-----------|------------------|
| **Zweck** | Nutzer anmelden | OpenStage 40 / SIP / PC finden Kontakte |
| **Quelle** | `dg_users` + `password_hash` | `dg_contacts` mit Rufnummer |
| **LDAP-Rolle** | **keine** (kein Bind beim `/login`) | CRM **schreibt**; Telefone/PC **lesen** |
| **OU** | Login-Probe `ou=people` nur historisch | `ou=phonebook,{base_dn}` (T2) |
| **Config** | `ldap.local.php` = Auth-Probe, Produkt aus | `ldap-phonebook.local.php` (T6) |
| **Produkt-Modus** | **`local`** (T1) | Sync bei Kontakt speichern + CLI (T7) |

**Nicht vermischen:** Auth-Client (`LdapAuthenticator`) ist **kein** Telefonbuch-Writer. Hybrid/`ldap_only` = Code/Archiv, **kein** Soll.  
Entscheidungen **T1–T7 FINAL:** Plan § Telefonbuch — Entscheidungen.

---

## Ziel

| Nutzung | Soll |
|---------|------|
| **Telefonbuch** | CRM-Kontakte mit Rufnummer → LDAP `ou=phonebook` → OpenStage/PC lesen |
| **CRM-Anmeldung** | Nur lokal — LDAP prüft **kein** Login-Passwort |

| Komponente | Rolle |
|------------|--------|
| **LDAP-Server** | Telefonbuch-Einträge (extern, typisch OpenLDAP auf/neben Hetzner gex45-1) |
| **DG CRM** | Schreibt Kontakte ins Verzeichnis; Login bleibt DB-lokal |

---

## Was im CRM bereits vorbereitet ist

| Datei / Ort | Zweck |
|-------------|--------|
| `database/migrations/078_user_auth_source.sql` | Spalten `auth_source`, `auth_external_id` in `dg_users` |
| `config/ldap.local.php.example` | Server-Host, Bind, Filter, Gruppen→Rollen (nicht committen) |
| `src/Auth/LdapAuthenticator.php` | Bind, Suche, Passwort-Prüfung, Profil-Mapping |
| `src/Settings/LdapSettings.php` | Modus local / hybrid / ldap_only, JIT-Flag |
| `src/Auth/AuthService.php` | Login: LDAP zuerst (wenn aktiv), sonst lokal |
| `src/User/UserRepository.php` | `syncFromLdap()` — Update oder JIT-Anlage |
| Einstellungen → Organisation → **Anmeldung** | UI + Readiness (LT10: Login lokal ≠ Telefonbuch) |
| `bin/ldap-readiness.php` | CLI-Check vor Go-Live |
| `src/Ldap/ContactToLdapMapper.php` | LT3: Kontakt → DN/`inetOrgPerson`-Attribute (offline) |
| `bin/ldap-phonebook-lt3-selftest.php` | LT3 Offline-Selftest |
| `config/ldap-phonebook.local.example.php` | LT4: Telefonbuch-Config Example (T6; nicht Auth-`ldap.local.php`) |
| `src/Ldap/LdapPhonebookWriter.php` | LT4/LT5: Dry-Run + Live-Apply nur bei `enabled` |
| `bin/ldap-phonebook-lt4-selftest.php` | LT4 Offline-Selftest |
| `src/Ldap/LdapPhonebookContactHook.php` | LT5: afterSave/afterDelete → Writer (Kontakt-DB bleibt führend) |
| `bin/ldap-phonebook-lt5-selftest.php` | LT5 Offline-Selftest |
| `src/Ldap/LdapPhonebookSync.php` | LT6: Vollsync-Orchestrierung + Orphan-Cleanup |
| `bin/ldap-phonebook-sync.php` | LT6: CLI `--dry-run` (Default) / `--apply` |
| `bin/ldap-phonebook-lt6-selftest.php` | LT6 Offline-Selftest |

---

## Hosts

### Hetzner gex45-1 (Phase 2)

- Root-Server **Hetzner gex45-1**, Ubuntu 26.04 LTS, HEL1 — siehe [`SERVER-MIGRATION.md`](SERVER-MIGRATION.md) / [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md).
- CRM-Probe: `https://crm-gex.ganz-soft.de/login` (PB2 ✅). DNS-Cutover Produktivdomains = **PB4** (kein LDAP-Blocker für Probe).
- Technik-Ist: **php-ldap** (LP3a) · **OpenLDAP** STARTTLS (LP3b) · Auth-Readiness auf Probe — **Login-Produkt-Abnahmen LP5–LP10 ❌ FEHLERHAFT** (siehe Plan). FreeIPA-Server auf Ubuntu 26.04 nicht in apt.
- **Instanz-Modi (Ops):** [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md) § LDAP Auth-Modus — Status unter Korrektur (Soll Produkt **local**).

### All-Inkl Kasserver (Alt / parallel)

- PHP-Extension **`ldap`** fehlt oft; kein typischer LDAP-Betrieb.
- Modus dort **`local`** lassen — Phase-1-Code schadet nicht.
- Migration **078** ist abwärtskompatibel.

```bash
php bin/ldap-readiness.php
# Kasserver: oft Extension/Verbindung OFFEN, Exit 1
# GEX45 Ziel: Extension OK, nach Config Exit 0
```

---

## Schritte Phase 2 (Kurz — Details = Mini-IDs LT*)

Zerlegt in [`LDAP-PHASE2-REST-PLAN.md`](LDAP-PHASE2-REST-PLAN.md). **Soll:** Telefonbuch, nicht Login.

### 1. OpenLDAP auf Hetzner gex45-1

- Verzeichnis Technik-Ist (LP3) · Telefonbuch-OU/`ou=phonebook` + Read-ACL Writer/Reader (**LT7 ✅**).
- TLS/STARTTLS; Bind nur Server-`local.php`, nie Git.

### 2. CRM Telefonbuch-Config (Instanz, nicht Git)

```bash
# Example: config/ldap-phonebook.local.example.php (LT4 ✅)
# Live Dev: instances/ganz-om.de/config/ldap-phonebook.local.php (LT7/LT8 ✅, enabled=true)
# Nicht Auth-ldap.local.php missbrauchen
```

### 3. CRM-Login

Einstellungen → Organisation → **Anmeldung**: Modus **local** (Produkt, LT10 Klartext).  
Hybrid/`ldap_only` = Code vorhanden, **kein** Produktziel (LP* ❌ FEHLERHAFT).  
LDAP-Telefonbuch = eigene Server-Config (`ldap-phonebook.local.php`) — nicht dieser Anmelde-Tab.

---

## Betriebsmodi (Auth-Code — Produkt nur `local`)

| Modus | Verhalten | Produkt |
|-------|-----------|---------|
| `local` | Nur CRM-Passwort (`password_hash`) | **Soll** |
| `hybrid` | LDAP-Login zuerst; sonst lokal | ❌ nicht Produktziel |
| `ldap_only` | Nur Verzeichnis | ❌ nicht Produktziel |

Auth-LDAP-Client ist nur aktiv, wenn **gleichzeitig**:

1. Modus ≠ `local` (in DB-Einstellungen),
2. `config/ldap.local.php` mit `enabled = true`,
3. php-ldap geladen und Host erreichbar.

---

## Rollen

| CRM-Rolle | Typisch |
|-----------|---------|
| `administrator` | CRM-Admins |
| `dg_eigenmitarbeiter` | Mitarbeiter (employee_active = 1) |
| `dg_kunde` | Kundenportal |

Gruppen-Mapping in `ldap.local.php` → `group_role_map`.

---

## Sicherheit / Prüfpfad

- Bind-Passwort nur in `ldap.local.php` (gitignored).
- LDAP-User erhalten zufälligen `password_hash` (Login nur über LDAP, wenn aktiv).
- Login-Fehler weiter über `LoginThrottle` + `AuditLog`.
- JIT nur wenn explizit aktiviert — sonst müssen Konten vorher existieren.

---

## Break-Glass / Notfallzugang

| Modus | Lokaler Admin-Login |
|-------|---------------------|
| `hybrid` | Ja — LDAP zuerst, sonst `password_hash` (Probe: User `breakglass`, LP6c) |
| `ldap_only` | Nein — lokale Passwörter werden ignoriert |

**Vor `ldap_only`:** mind. ein lokaler Administrator mit bekanntem Passwort (nur Server-Ops, nicht Git) und dokumentierter Rollback-Pfad.

**Notfall ohne CRM-Session unter `ldap_only`:** per SSH `enabled => false` in `ldap.local.php` (temporär) **oder** Settings-Modus auf `hybrid` setzen → lokal einloggen → Modus hybrid belassen / Verzeichnis reparieren → `enabled` wieder `true`. Details und Freigabe: [`LDAP-PHASE2-REST-PLAN.md`](LDAP-PHASE2-REST-PLAN.md) § LP8a.

**Freigabe ldap_only (LP8a):** ❌ **FEHLERHAFT** als Produkt-Abnahme — zurückgesetzt 2026-12-07. Produkt = Login **local**; kein Produktiv-`ldap_only`.

---

## Checkliste Go-Live

### Login-LDAP (LP*) — ZURÜCKGESETZT ❌ FEHLERHAFT

Früher abgehakt als Produkt-Go-Live. **Gilt nicht** — falsches Ziel (siehe Plan § Fehler F1).

- [ ] ~~Hybrid-Login / JIT / Gruppen / ldap_only / LP10-Closeout~~ → ❌ **FEHLERHAFT** zurückgesetzt
- Technik-Ist (ohne Produkt-Haken): Migration **078**, php-ldap, OpenLDAP, Auth-Code darf bei Modus **local** liegen bleiben

### Telefonbuch (gültig) — Mini-IDs LT* im Plan

- [x] Entscheidungen T1–T7 FINAL + Abgrenzung Login lokal (LT1 2026-12-07)
- [x] OpenStage-Attribut-/DN-Spec (LT2 2026-12-07) — [`LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md`](LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md)
- [x] `ContactToLdapMapper` + Offline-Selftest (LT3 2026-12-07) — `src/Ldap/ContactToLdapMapper.php` · `bin/ldap-phonebook-lt3-selftest.php`
- [x] `ldap-phonebook.local.example.php` + `LdapPhonebookWriter` Dry-Run (LT4 2026-12-07) — `bin/ldap-phonebook-lt4-selftest.php`
- [x] Kontakt-Hook Speichern/Löschen → Writer (LT5 2026-12-07) — `LdapPhonebookContactHook` · Live nur bei enabled · `bin/ldap-phonebook-lt5-selftest.php`
- [x] CLI Vollsync `--dry-run` / `--apply` (LT6 2026-12-07) — `bin/ldap-phonebook-sync.php` · `LdapPhonebookSync`
- [x] Ops `ou=phonebook` + Read-ACL + Live-Config (LT7 2026-12-07) — Hetzner gex45-1
- [x] Freigabe `enabled=true` + Smoke Kontakt→Reader-`ldapsearch` (LT8 2026-12-07)
- [ ] Löschen/ohne Nummer → LDAP nachgezogen
- [x] Ops-Checkliste OpenStage 40 / PC (LT9 2026-12-07) — [`LDAP-OPENSTAGE-PC-CHECKLISTE.md`](LDAP-OPENSTAGE-PC-CHECKLISTE.md) · Gerätetest Mensch offen
- [x] CRM-Login nur lokal (Produkt T1 — Closeout **LT10** 2026-12-07: Docs/UI Klartext, kein Auth-Umbau)

---

## Referenzen

- `docs/LDAP-PHASE2-REST-PLAN.md` — **der** LDAP-Plan (Fehler, LP* zurückgesetzt, **LT0–LT10 ✅**)
- `docs/LDAP-OPENSTAGE-PC-CHECKLISTE.md` — LT9 OpenStage/PC (Mensch im LAN)
- `docs/LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md` — DN/`employeeNumber`/Attribute (LT2)
- `src/Ldap/ContactToLdapMapper.php` — Kontakt → DN/Attribute (LT3)
- `bin/ldap-phonebook-lt3-selftest.php` — LT3 Offline-Selftest
- `config/ldap-phonebook.local.example.php` — Telefonbuch-Config Example (LT4)
- `src/Ldap/LdapPhonebookWriter.php` — Dry-Run + Apply bei enabled (LT4/LT5) · Orphan-Purge (LT6)
- `bin/ldap-phonebook-lt4-selftest.php` — LT4 Offline-Selftest
- `src/Ldap/LdapPhonebookContactHook.php` — Kontakt save/delete Hook (LT5)
- `bin/ldap-phonebook-lt5-selftest.php` — LT5 Offline-Selftest
- `src/Ldap/LdapPhonebookSync.php` — Vollsync (LT6)
- `bin/ldap-phonebook-sync.php` — CLI Vollsync (LT6)
- `bin/ldap-phonebook-lt6-selftest.php` — LT6 Offline-Selftest
- `docs/LDAP-TELEFONBUCH-REST-PLAN.md` — Stub → PHASE2
- `docs/SERVER-MIGRATION.md` — Hetzner gex45-1
- `docs/PHASE-B-REST-PLAN.md` — PB* (Server da)
- `AGENTS.md` — gleicher Code, eigene Instanz-Dateien
- ELSTER analog: `docs/ELSTER-ERIC-TODO.md`
