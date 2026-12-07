# LDAP — Integration ins DG CRM

Stand: **2026-12-07** · Zielhost **GEX45-1** (Hetzner HEL1). CRM ist **LDAP-Client** — kein eigener LDAP-Server im Produktcode.

**Produktziel (verbindlich):** LDAP = **Telefonbuch** aus CRM-Kontakten für OpenStage 40 / SIP / PC.  
Mini-IDs: [`LDAP-TELEFONBUCH-REST-PLAN.md`](LDAP-TELEFONBUCH-REST-PLAN.md) (**LT0–LT10**).

**CRM-Login:** **lokal** (`dg_users` / `password_hash`) — **ohne** LDAP.  
Historischer Login-Pfad LP0–LP10: [`LDAP-PHASE2-REST-PLAN.md`](LDAP-PHASE2-REST-PLAN.md) (Code/Probe vorhanden, **kein** Produktziel Telefonbuch).  
**WordPress / dg-user:** tot / nicht weiterverfolgen.

---

## Ziel

| Nutzung | Soll |
|---------|------|
| **Telefonbuch** | CRM-Kontakte mit Rufnummer → LDAP `ou=phonebook` → OpenStage/PC lesen |
| **CRM-Anmeldung** | Nur lokal — LDAP prüft **kein** Login-Passwort |

| Komponente | Rolle |
|------------|--------|
| **LDAP-Server** | Telefonbuch-Einträge (extern, typisch OpenLDAP auf/neben GEX45) |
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
| Einstellungen → Organisation → **Anmeldung / LDAP** | UI + Readiness |
| `bin/ldap-readiness.php` | CLI-Check vor Go-Live |

---

## Hosts

### GEX45 (jetzt — Phase 2)

- Root-Server **GEX45-1**, Ubuntu 26.04 LTS, HEL1 — siehe [`SERVER-MIGRATION.md`](SERVER-MIGRATION.md) / [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md).
- CRM-Probe: `https://crm-gex.ganz-soft.de/login` (PB2 ✅). DNS-Cutover Produktivdomains = **PB4** (kein LDAP-Blocker für Probe).
- Phase 2: **php-ldap ✅** (LP3a) · **OpenLDAP ✅** (LP3b STARTTLS) · **Readiness ✅** · Probe-Modus **hybrid** (LP8c/LP10c). FreeIPA-Server auf Ubuntu 26.04/GEX45 nicht in apt.
- **Instanz-Modi (Ops):** [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md) § LDAP Auth-Modus (LP10c).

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

## Schritte Phase 2 (Kurz — Details = Mini-IDs)

Zerlegt in [`LDAP-PHASE2-REST-PLAN.md`](LDAP-PHASE2-REST-PLAN.md). Kurz:

### 1. Migration

```bash
php bin/migrate.php
# oder CRM: Einstellungen → Datenbank
# 078_user_auth_source.sql
```

### 2. LDAP-Server

- OpenLDAP oder FreeIPA (gleiches Netz/VPN wie CRM auf GEX45).
- TLS (`use_tls` oder `ldaps://`).
- Service-Account Readonly (`bind_dn` / `bind_password`).
- Gruppen z. B. `crm-admins`, `crm-staff` → `group_role_map`.

### 3. CRM-Konfiguration (Instanz, nicht Git)

```bash
cp config/ldap.local.php.example config/ldap.local.php
# host, base_dn, bind_dn, filter anpassen
# enabled => true erst nach Ping
```

### 4. CRM-Einstellungen (Admin)

Einstellungen → Organisation → **Anmeldung / LDAP**:

- Modus: zuerst **hybrid**, dann optional **ldap_only**.
- JIT: an, wenn neue LDAP-Nutzer automatisch CRM-Konten bekommen sollen.
- Standard-Rolle: `dg_eigenmitarbeiter` (oder Gruppen-Mapping).

---

## Betriebsmodi

| Modus | Verhalten |
|-------|-----------|
| `local` | Nur CRM-Passwort (`password_hash`) — Standard |
| `hybrid` | LDAP-Login zuerst; bei Fehlschlag lokales Passwort |
| `ldap_only` | Nur Verzeichnis; lokale Passwörter werden ignoriert |

LDAP ist nur aktiv, wenn **gleichzeitig**:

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

**Freigabe ldap_only (LP8a, 2026-12-03):** Hybrid-Mindest-Go-Live (LP6) + Break-Glass dokumentiert → Probe-Smoke **LP8b** erlaubt. Kein Produktiv-`ldap_only` ohne erneute Freigabe.

---

## Checkliste Go-Live

Abgehakt und zerlegt in [`LDAP-PHASE2-REST-PLAN.md`](LDAP-PHASE2-REST-PLAN.md) (LP3–LP8, LP10). Kurz:

- [x] Migration **078** auf betroffenen CRM-Instanzen
- [x] `php bin/ldap-readiness.php` → Exit 0 auf GEX45 (LP4c)
- [x] Test-User hybrid-Login (LP6a 2026-12-03 — Session + `auth_source`/`auth_external_id`)
- [x] Admin-Rolle via Gruppe prüfen (LP7a 2026-12-03 — `crm-admins` → `administrator`)
- [x] JIT an/aus (LP7b 2026-12-03 — Anlage nur bei `jit_provision`; aus → kein CRM-User)
- [x] Fallback lokaler Admin in hybrid bis Cutover (LP6c — `breakglass` / `auth_source=local`)
- [x] Freigabe optional `ldap_only` (LP8a — Hybrid grün + Break-Glass dokumentiert)
- [x] `ldap_only` Smoke Probe (LP8b 2026-12-03 — LDAP-Login OK; lokaler Break-Glass blockiert)
- [x] Rollback `ldap_only` → hybrid in UI (LP8c 2026-12-03 — Break-Glass wieder OK)

**LP10a (2026-12-03):** Technische Go-Live-Haken (LP3–LP8) in dieser Checkliste abgehakt. Doc-Closeout getrennt:

- [x] `docs/TODOS.md` + IQ-STROM §C2 Haken (LP10b 2026-12-03)
- [x] Welche Instanzen hybrid/`ldap_only` — nur Ops-Doc (LP10c 2026-12-03 → [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md) § LDAP Auth-Modus)

---

## Referenzen

- `docs/LDAP-TELEFONBUCH-REST-PLAN.md` — **aktueller Auftrag** Telefonbuch LT0–LT10
- `docs/LDAP-PHASE2-REST-PLAN.md` — historischer Login-Pfad LP* (nicht Telefonbuch)
- `docs/SERVER-MIGRATION.md` — GEX45-1
- `docs/PHASE-B-REST-PLAN.md` — PB* (Server da)
- `AGENTS.md` — gleicher Code, eigene Instanz-Dateien
- ELSTER analog: `docs/ELSTER-ERIC-TODO.md`
