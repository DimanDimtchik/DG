# Install-Einladung · Auth-Gate · Resume — Mini-ID-Plan

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Ziel: `/install.php` ist **nicht** öffentlich ohne Passwort. Kunde erhält **Einladung per Mail** → vergibt Passwort → wird zur Installation weitergeleitet. Nach Login: unvollständige Installation **fortsetzen**. Abbruch darf **keine** kaputte Instanz hinterlassen.  
> Vorhanden: Sofort-Provision [`NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md`](NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md) **NP*** ✅ · Install-Interview [`INSTALL-IMPORT-MIGRATION-REST-PLAN.md`](INSTALL-IMPORT-MIGRATION-REST-PLAN.md) **IM*** ✅ · Staff-Einladung `PasswordResetService` / `StaffAccessInviteService` · Lock `storage/.installed`.  
> **Nicht** diese Serie: On-Prem-SSH · Cloud-ESP · Stripe-live · IQ-DNS-Ops (IC8+) als Selbstzweck.

Stand: **2026-12-18** — **IA0–IA6 ✅** (Kern: Gate · Bootstrap · Resume · Mail-CTA · CLI · Selftest).

---

## Fachziel (eine Story)

1. Nach Provision (GEX-Hülle + DB) wird der **Inhaber-Admin** vorbereitet und eine **Einladung** erzeugt.  
2. Mail-CTA: **Passwort festlegen** (nicht mehr offenes `/install.php`).  
3. Nach Passwort → Anmeldung → **Installer** (geschützt).  
4. Kunde darf abbrechen; beim nächsten Login geht es **weiter** (persistierter Wizard-Stand).  
5. Erst mit `.installed` gilt die Installation als fertig; Login leitet dann ins CRM.

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt ausführen.  
2. Den **ganzen** Plan lesen. Andere IDs nicht bauen.  
3. Kein Tenant-Hardcode, keine Secrets in Git, **keine Plan-Codes** in Endnutzer-UI.  
4. Fremdsoftware-Regel (`AGENTS.md` §5) beachten.  
5. Agent: Commit + PR, **nicht** mergen.  
6. Reihenfolge **IA0 → IA1 → …** (nicht springen).

### Entscheidungen

| # | Fest |
|---|------|
| E1 | **GEX / Shared Core** mit `database.local.php`: Wizard nur für **angemeldeten Admin**. Unauthentifiziert = Gate (Login / Hinweis Einladung), **kein** offener Assistent. |
| E2 | **Owner-Bootstrap** bei Provision (oder Ops-CLI): Migrationen + Admin-User (Zufallshash) + Invite-Token; **kein** `.installed`. |
| E3 | Neukunden-Mail CTA bevorzugt **Aktivierungs-URL** (`/konto-aktivieren?token=…`); nach Passwort Auto-Login → `/install.php` wenn noch nicht fertig. |
| E4 | Wizard-Stand unter Instanz-`storage/install-wizard-state.json` (nicht nur PHP-Session) → Resume nach Abbruch/Gerätwechsel. |
| E5 | **Abort-sicher:** Schritte 1–5 nur State/Staging; irreversible Locals/Firma/Website erst bei Abschluss. Bootstrap-User ist bewusste frühe Ausnahme (nötig für Auth). |
| E6 | Schritt 6: vorhandener Bootstrap-Owner wird **nicht** doppelt angelegt; optional weitere Benutzer weiter einladbar. |
| E7 | Nach Login: fehlt `.installed` und User ist Admin → Redirect `/install.php`. |
| E8 | Legacy **Full-Tree ohne** `database.local.php`: erster Install weiterhin ohne Vorab-Login möglich (kein GEX-Hülle-Fall). |
| E9 | Einladungs-Token in der Betreiber-Mail (SMTP des Betreibers); Instanz-SMTP nicht Voraussetzung für die erste Einladung. |

### Status

| ID | Status |
|----|--------|
| IA0 | [x] 2026-12-18 Plan + TODOS-Verweis |
| IA1 | [x] 2026-12-18 Services: Owner-Bootstrap + Wizard-State + Auth-Gate-Hilfen |
| IA2 | [x] 2026-12-18 `bin/install.php`: Gate, Persistenz, Owner nicht doppelt, Abort-Hinweis |
| IA3 | [x] 2026-12-18 Login + `/konto-aktivieren`: Redirect Install wenn unfertig; Auto-Login nach Aktivierung |
| IA4 | [x] 2026-12-18 Provision-Hook + Neukunden-Mail (Aktivierungs-CTA) + Prefill |
| IA5 | [x] 2026-12-18 Ops-CLI `bin/install-owner-invite.php` |
| IA6 | [x] 2026-12-18 Selftest `bin/install-auth-ia-selftest.php` + Docs/TODOS |

Token: 🟢 Docs · 🟡 Code · 🔴 Ops (Live-Einladung IQ)

---

## Prompt-Aufbau (verbindlich)

1. Git aktualisieren (`git fetch` / `git pull` auf `master`).  
2. **Ganzen** Plan `docs/INSTALL-AUTH-REST-PLAN.md` lesen. Danach **nur** die genannte Mini-ID.  
3. Nur diese Mini-ID implementieren.  
4. Testen (Selftest und/oder Smoke).  
5. Plan-Statushaken `[x]` + nötige Docs.  
6. Commit, Push, Pull-Request. **Nicht mergen.**

---

## Mini-IDs — Tabelle

| ID | Ziel |
|----|------|
| **IA0** | Dieser Plan existiert; `TODOS.md` verweist darauf. |
| **IA1** | `InstallOwnerBootstrap`, `InstallWizardState`, Gate-Helfer; Autoload. |
| **IA2** | Installer: Auth-Gate · State laden/speichern · Bootstrap-Owner schonen · UI-Hinweis Abbruch ok. |
| **IA3** | `index.php`: nach Login/Aktivierung → Install wenn unfertig. |
| **IA4** | GEX-Apply/Gate: Prefill + Bootstrap → `activate_url` in Provision-Result; `KdvNeukundeCopy`/`Mail` CTA. |
| **IA5** | CLI `bin/install-owner-invite.php` für bestehende Hüllen. |
| **IA6** | Offline-Selftests + Status/TODOS. |

---

## Abnahme (Mensch)

1. Unauthentifiziertes `/install.php` auf GEX-Hülle zeigt **Gate**, nicht Schritt 1.  
2. Einladungslink → Passwort → landet im Installer.  
3. Abbruch mitten im Wizard → erneuter Login → gleicher Schritt.  
4. Nach `.installed` → `/install.php` 403, Login → CRM.
