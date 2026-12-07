# LDAP Phase 2 — Rest (tokenarm)

> **Eine Chat-Session = eine Mini-ID.**  
> Fach: [`LDAP-INTEGRATION.md`](LDAP-INTEGRATION.md) · Roadmap C2: [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) · Server: [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md) · [`SERVER-MIGRATION.md`](SERVER-MIGRATION.md)  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md)

Stand: **2026-12-07** · Branch-Empfehlung: `DG/ldap-…`  
**Zielhost:** Server **gex45-1** beim Anbieter **Hetzner** (HEL1, Ubuntu 26.04). Kurz `gex45` / `GEX45` / „Hetzner“ = dieselbe Maschine (Schreibfaulheit) — **kein** zweiter Host.  
**Kein WordPress / dg-user.**  
**Keine Live-LDAP-Aktivierung ohne Mini-ID-Auftrag.**

---

## Fehler & Korrektur (verbindlich, 2026-12-07)

### Was falsch gelaufen ist

| # | Fehler | Folge |
|---|--------|--------|
| **F1** | LDAP-Auftrag als **CRM-Login** (Hybrid / `ldap_only`) geführt | LP5–LP8, LP10 und Go-Live-Checkliste als „fertig“ abgehakt — **falsches Produktziel** |
| **F2** | Satz „Arbeit auf GEX45 (**nicht** warten auf Hetzner)“ | Klingt nach Gegensatz. **Gegenteil der Wahrheit:** Hetzner = Anbieter, **gex45-1** = gemieteter Server; Kurzformen `gex45`/`GEX45`/„Hetzner“ sind Absicht (Faulheit), nicht zwei Orte |
| **F3** | OpenStage-/Kontakt-Telefonbuch in „Nicht in diesem Plan“ | Eigentlicher Auftrag ausgeklammert |
| **F4** | Separater Plan `LDAP-TELEFONBUCH-REST-PLAN.md` (LT0) statt Korrektur **hier** | Fehler und Fortschritt waren gespalten; Agent zeigte falsche Datei als „den“ Plan |

### Korrekturregel

1. **Ein** Plan: **diese Datei**. Telefonbuch-Fortsetzung = Mini-IDs **LT*** hier.  
2. Alle **Produkt-Abnahmen** Login-LDAP (unten LP*) sind **zurückgesetzt** und als **❌ FEHLERHAFT** markiert.  
3. Ops-Infrastruktur (php-ldap, OpenLDAP auf gex45-1) bleibt als **Technik-Ist** nutzbar — das ist **keine** Produkt-Abnahme für Login.  
4. **CRM-Login = lokal.** LDAP = **Telefonbuch** (Kontakte → OpenStage/PC).  
5. **Fehlerhaften Login-LDAP-Code nicht löschen** — **verstecken / archivieren** unter [`archive/ldap-crm-login/`](../archive/ldap-crm-login/README.md) (+ Git-Tag), damit er für ein **anderes Projekt** wiederfindbar ist.

### Klarstellungen (keine „fehlenden Arbeitspakete“)

| Satz (alt missverstanden) | Bedeutung |
|---------------------------|-----------|
| „Kein eigenen LDAP-Server-Code im CRM“ | **Architektur:** CRM bleibt **Client**; kein `slapd`/Verzeichnisdienst im PHP-Produkt. OpenLDAP läuft auf **gex45-1** (Hetzner). Kein Mini-ID „LDAP-Server bauen“. |
| „Kein Produktiv-`ldap_only` ohne Hybrid-Abnahme“ | War Login-Pfad-Regel. Mit Korrektur: **kein** Produktiv-Login über LDAP — Modus Produkt **`local`**. Hybrid/`ldap_only` als Produktziel = **FEHLERHAFT**. |
| Kurz `gex45` / `GEX45` / „Hetzner“ | = Server **gex45-1** beim Anbieter Hetzner. Vollform nur wenn Missverständnis droht. |

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Kein Explorer** | Nur Datei(en) / Checkliste der Mini-ID |
| **1 ID = 1 Commit oder 1 Ops-Nachweis** | Spec, Hinweistext, Selftest **oder** ein Smoke auf Hetzner gex45-1 |
| **Kein Tenant im Produktcode** | Keine Kunden-/Instanz-Firmen in `src/`/`views/`; Hosts/DN nur Ops-Docs + `*.local.php` |
| **Secrets nie in Git** | Bind-Passwort nur Server-`local.php` (gitignored) |
| **CRM = LDAP-Client** | Kein Verzeichnisdienst-Code im CRM; OpenLDAP extern auf/neben Hetzner gex45-1 |
| **Login lokal** | Kein Hybrid/`ldap_only` als Produktziel |
| **Kein WordPress** | WP/dg-user tot |

**Chat-Prompt (aktuell):**  
`Nur Mini-ID LT… laut docs/LDAP-PHASE2-REST-PLAN.md. Nur genannte Datei(en)/Checkliste. Kein LDAP-Login als Produkt. Kein Refactor Auth. Keine Secrets committen.`

---

## Token-Stufen

| Symbol | Wann |
|--------|------|
| 🟢 | Doc, Checkliste, Hinweistext, Example ohne Secret |
| 🟡 | kleines PHP / Selftest / UI-Text (ohne Live-Bind) |
| 🔴 | Ops auf Hetzner gex45-1 · Verzeichnis · Live-Sync / Gerät |

---

## Fachziel (verbindlich — nach Korrektur)

### Problem

LDAP sollte **Telefonbuch** liefern (CRM-Kontakte → OpenStage 40 / SIP / PC). Stattdessen wurde Phase 2 als **CRM-Login** (LP*) abgenommen. Login war schon lokal fertig; der echte Auftrag fehlt noch.

### Zielbild

| Thema | Regel |
|-------|--------|
| **Host** | Server **gex45-1** (Anbieter Hetzner; Kurz gex45/GEX45) |
| **CRM-Login** | Immer **local** (`password_hash` in `dg_users`) |
| **LDAP** | Nur Telefonbuch — CRM schreibt, Telefone/PC lesen |
| **Quelle** | `dg_contacts` mit mind. einer Rufnummer (`phone_1` / `phone_2`) |
| **OU** | `ou=phonebook,{base_dn}` — getrennt von Login-Probe `ou=people` |
| **Config** | `config/ldap-phonebook.local.php` (nicht Auth-`ldap.local.php` missbrauchen) |
| **Prüfbarkeit** | Dry-Run CLI · `ldapsearch` · Gerätetest · kein Secret in Logs/UI |

### Nicht in diesem Plan

- WordPress, dg-user, ma.iqstrom.com-Plugin-Handoff  
- Eigenen LDAP-**Server**-Code im CRM (Client-only — siehe Klarstellung oben)  
- Stripe / ELSTER live / DNS-Cutover PB4 (andere Pläne)  
- Tenant-Hardcodes oder Kopieren fremder Instanz-DBs  
- Produkt-Login über LDAP (Hybrid/`ldap_only`)

### Ist / Lücke

| Baustein | Stand |
|----------|--------|
| Hetzner gex45-1 / Stack / CRM-Probe | ✅ PB1–PB3 |
| Schema 078 + Login-LDAP-Client + UI | ✅ Phase 1 Code (Login-Produktziel **verworfen**) |
| php-ldap + OpenLDAP STARTTLS auf gex45-1 | ✅ Technik-Ist LP3 (wiederverwendbar für Telefonbuch) |
| `ldap.local.php` Auth-Probe | Technik da — **Produkt-Abnahme Login ❌ FEHLERHAFT** |
| CRM Auth-Modus Produkt | Soll **local** (Probe ggf. noch hybrid → zurück auf local bei LT) |
| Kontakt → LDAP Telefonbuch | ✅ Mapper **LT3** · Writer **LT4** · Hook **LT5** · CLI **LT6** · Ops **LT7** · Freigabe/Smoke **LT8** |
| `ldap-phonebook.local.php` | Example **LT4 ✅** · Live Dev **LT7/LT8 ✅** (`enabled=true` nach LT8-Smoke) |
| OpenStage/PC liest CRM-Kontakte | ⚠️ Checkliste **LT9 ✅** · Gerätetest Mensch (LT9b–d) offen |
| Closeout Login≠Telefonbuch | ✅ **LT10** Docs/UI Klartext · Produkt-Login **local** |

---

## Parent-Übersicht

### A) Login-Pfad LP* — Abnahmen zurückgesetzt

| ID | Thema | Status | Token |
|----|--------|--------|-------|
| **LP0** | Spec / Plan (Login-Ziel) | ❌ **FEHLERHAFT** Ziel · 2026-12-03 gesetzt, 2026-12-07 zurück | 🟢 |
| **LP1** | Docs-Hygiene Login | ❌ **FEHLERHAFT** (Login als Soll) | 🟢 |
| **LP2** | Repo-Prep Auth Example/UI/Selftest | ⚠️ Code darf bleiben · **Produkt-Abnahme ❌** | 🟢🟡 |
| **LP3** | php-ldap + OpenLDAP auf Hetzner gex45-1 | ⚠️ **Technik-Ist nutzbar** · keine Login-Produkt-Abnahme | 🔴 |
| **LP4** | `ldap.local.php` Auth-Config | ⚠️ Technik-Ist · **Login-Abnahme ❌ FEHLERHAFT** | 🔴 |
| **LP5** | CRM hybrid + JIT/Rolle | ❌ **FEHLERHAFT** Produkt-Abnahme zurückgesetzt | 🔴 |
| **LP6** | Hybrid-Login Smoke + Audit | ❌ **FEHLERHAFT** Produkt-Abnahme zurückgesetzt | 🔴 |
| **LP7** | Gruppen→Rollen + JIT | ❌ **FEHLERHAFT** Produkt-Abnahme zurückgesetzt | 🔴 |
| **LP8** | `ldap_only` Freigabe/Smoke/Rollback | ❌ **FEHLERHAFT** Produkt-Abnahme zurückgesetzt | 🔴 |
| **LP9** | ~~WordPress~~ | [x] gestrichen | — |
| **LP10** | Closeout „Login fertig“ | ❌ **FEHLERHAFT** Closeout zurückgesetzt | 🟢 |

Ops-Protokolle unter „Archiv LP*“ bleiben als **Nachweis was passiert ist** — sie gelten **nicht** als Produkt-Go-Live.

### B) Telefonbuch LT* — Fortsetzung (dieser Plan)

| ID | Thema | Token | Status |
|----|--------|-------|--------|
| **LT0** | Korrektur in **diesem** Plan + Verweise TODOS/Integration (kein Separatplan) | 🟢 | [x] 2026-12-07 · Separatdatei LT0 als Fehler **F4** korrigiert |
| **LT1** | Entscheidungen T1–T7 + Auth bleibt local dokumentieren | 🟢 | [x] 2026-12-07 |
| **LT2** | OpenStage-Attribut-/DN-Spec (ohne Code) | 🟢 | [x] 2026-12-07 · [`LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md`](LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md) |
| **LT3** | `ContactToLdapMapper` + Offline-Selftest | 🟡 | [x] 2026-12-07 · `src/Ldap/ContactToLdapMapper.php` · `bin/ldap-phonebook-lt3-selftest.php` |
| **LT4** | `ldap-phonebook.local.example.php` + `LdapPhonebookWriter` (Dry-Run) | 🟡 | [x] 2026-12-07 · `config/ldap-phonebook.local.example.php` · `src/Ldap/LdapPhonebookWriter.php` · `bin/ldap-phonebook-lt4-selftest.php` |
| **LT5** | Hook: Kontakt speichern → Upsert/Delete LDAP | 🟡 | [x] 2026-12-07 · `LdapPhonebookContactHook` in `ContactRepository::save`/`delete` · Live nur bei enabled |
| **LT6** | CLI `bin/ldap-phonebook-sync.php` (`--dry-run` / `--apply`) | 🟡 | [x] 2026-12-07 · `LdapPhonebookSync` · `bin/ldap-phonebook-sync.php` · Selftest `bin/ldap-phonebook-lt6-selftest.php` |
| **LT7** | Hetzner gex45-1 Ops: `ou=phonebook` + Read-ACL · Config live | 🔴 | [x] 2026-12-07 · `ou=phonebook` · Writer/Reader · ACL · `instances/ganz-om.de/config/ldap-phonebook.local.php` `enabled=false` |
| **LT8** | Smoke: Kontakt mit Tel → `ldapsearch` zeigt Eintrag | 🔴 | [x] 2026-12-07 · Shared-Core-Upload · `enabled=true` · Writer upsert id=1 · Reader `ldapsearch` `# numEntries: 1` |
| **LT9** | Ops-Checkliste OpenStage 40 + PC (Mensch im LAN) | 🟢🔴 | [x] 2026-12-07 · [`LDAP-OPENSTAGE-PC-CHECKLISTE.md`](LDAP-OPENSTAGE-PC-CHECKLISTE.md) · Gerätetest LT9b–d Mensch offen |
| **LT10** | Closeout: Integration/TODOS · Login≠Telefonbuch | 🟢 | [x] 2026-12-07 · Docs/UI Klartext · Settings-Tab „Anmeldung“ · Produkt **local** · kein Auth-Umbau |

**Reihenfolge:** LT0 ✅ → … → LT10 ✅.  
**Serie LT\* Telefonbuch-Code/Ops geschlossen.** Offen nur Mensch-Gerätetest LT9b–d ([`LDAP-OPENSTAGE-PC-CHECKLISTE.md`](LDAP-OPENSTAGE-PC-CHECKLISTE.md)).  
**Nächster Chat-Prompt (außerhalb LT\*):**  
`Phase C ERiC/IQ laut docs/IQ-STROM-HETZNER-TODO.md` · optional License L10 · Gerätetest OpenStage/PC Mensch.

---

## Telefonbuch — Entscheidungen T1–T7 (**FINAL** · LT1 2026-12-07)

> Verbindlich für LT2–LT10. Änderung nur mit neuer Mini-ID und Begründung — nicht „kurz mal so“ im Code.

| # | Wahl | Begründung | Status |
|---|------|------------|--------|
| **T1** | Auth-Modus Produkt = **local** | Login war fertig; LDAP nicht für Anmeldung | **FINAL** |
| **T2** | OU `ou=phonebook,{base_dn}` | Nicht mit Login-Probe `ou=people` vermischen | **FINAL** |
| **T3** | Sync nur Kontakte mit Rufnummer (`phone_1` oder `phone_2` nicht leer) | OpenStage braucht Nummern; leere Einträge sinnlos | **FINAL** |
| **T4** | ObjectClass `inetOrgPerson` (+ `organizationalPerson`/`person`) | Üblich für OpenStage LDAP-Telefonbuch | **FINAL** |
| **T5** | Stabile Sync-ID = CRM-Kontakt-ID (`crmContactId` / RDN) | Upsert/Delete eindeutig | **FINAL** |
| **T6** | Config `ldap-phonebook.local.php` | Auth-`ldap.local.php` nicht missbrauchen | **FINAL** |
| **T7** | Trigger: Kontakt speichern + CLI-Vollsync (`--dry-run` Default) | Sofort sichtbar + nachziehbar | **FINAL** |

**Abgrenzung (T1, dokumentiert):** CRM-Login prüft **kein** LDAP-Passwort. Hybrid/`ldap_only` im Code = historisch / Archiv — **kein** Produktziel. Fachtext: [`LDAP-INTEGRATION.md`](LDAP-INTEGRATION.md) § Abgrenzung.

### Attribute (Soll → OpenStage)

Kurzüberblick — **verbindliche Detail-Spec:** [`LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md`](LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md) (**LT2 ✅**).

| LDAP | CRM-Quelle |
|------|------------|
| `employeeNumber` (= Sync-ID / RDN; Semantik crmContactId) | `contacts.id` |
| `cn` / `displayName` | Anzeigename |
| `sn` | Nachname (Fallback „.“ wenn leer) |
| `givenName` | Vorname |
| `telephoneNumber` | `phone_1` (normiert; nur-`phone_2` → hier) |
| `mobile` | `phone_2` wenn `phone_1` auch gesetzt |
| `mail` | `email` |
| `o` | Firmenname |
| `ou` | v1 weglassen / später |

**DN:** `employeeNumber={id},ou=phonebook,{base_dn}` · **Nicht syncen:** Passwörter, CRM-Login, Rollen, Belegdaten.

### Datenfluss

```mermaid
flowchart LR
  ContactUI[Kontakt_speichern] --> Mapper[ContactToLdapMapper]
  Mapper --> Writer[LdapPhonebookWriter]
  Writer --> OU[ou_phonebook_OpenLDAP]
  OU --> OpenStage[OpenStage_40_SIP]
  OU --> PC[PC_LDAP_Client]
  Login[CRM_Login] --> LocalDB[dg_users_local]
```

### Login-LDAP-Code (was damit passiert)

| Maßnahme | Bedeutung |
|----------|-----------|
| **Nicht löschen** | Snapshot + README: [`archive/ldap-crm-login/`](../archive/ldap-crm-login/README.md) · Git-Tag `archive/ldap-crm-login-2026-12-07` |
| Live-Tree | Kopien dürfen vorerst in `src/` bleiben (Modus **local** → greift nicht); Produktziel Login-LDAP = aus |
| Produktregel | CRM-Anmeldung **ohne** LDAP |
| Probe gex45-1 | Auth **local**; Telefonbuch = andere Config/OU |
| UI „Anmeldung“ | ✅ **LT10:** Klartext Login lokal / Telefonbuch separat |
| Anderes Projekt | Archiv-Ordner oder Tag auschecken — nicht aus dem Telefonbuch-Pfad „weiterentwickeln“ |

---

## Abnahme

### Produkt-Abnahme Login-LDAP (LP*) — ZURÜCKGESETZT

Früher fälschlich als Mindest-Go-Live (= LP6) abgehakt. **Gilt nicht.**

- [ ] ~~Hybrid-Login Go-Live~~ → ❌ **FEHLERHAFT** (war nie Produktziel Telefonbuch)
- [ ] ~~`ldap_only` Freigabe/Smoke als Produkt~~ → ❌ **FEHLERHAFT**
- [ ] ~~LP10 Closeout „LDAP Login fertig“~~ → ❌ **FEHLERHAFT** / Docs zurück auf offenen Auftrag LT*

Technik-Ist (darf bleiben, ohne Login-Produkt-Haken): php-ldap, OpenLDAP STARTTLS, `ldap.local.php` auf Probe, Migration 078, Code Auth-Client.

### Produkt-Abnahme Telefonbuch (gültig)

- [x] Kontakt mit Telefon → Eintrag unter `ou=phonebook` (**LT8** 2026-12-07 · Writer upsert + Reader `ldapsearch`)
- [ ] Kontakt Telefon löschen / Kontakt löschen → LDAP-Eintrag weg oder ohne Nummer
- [x] `ldapsearch` (Ops) zeigt `telephoneNumber` / Name (**LT8**)
- [x] Ops-Checkliste OpenStage 40 + PC (**LT9** Doc) · Gerätetest Mensch [`LDAP-OPENSTAGE-PC-CHECKLISTE.md`](LDAP-OPENSTAGE-PC-CHECKLISTE.md) LT9b–d
- [x] CRM-Login weiterhin **nur lokal** (kein LDAP-Bind beim `/login`) — Closeout **LT10** 2026-12-07 (Docs/UI; kein Auth-Umbau)

### LT7 — Ops-Nachweis (ohne Secrets)

| Check | Ergebnis 2026-12-07 |
|-------|---------------------|
| `ou=phonebook,dc=gex45,dc=local` | angelegt |
| `ou=services` + Writer/Reader | `cn=crm-phonebook-writer` · `cn=phonebook-reader` |
| ACL phonebook | Writer **write** · Reader **read** · sonst **none** |
| Writer Probe add/delete | OK (Eintrag wieder entfernt) |
| Reader Search | OK |
| Anon auf phonebook | verweigert |
| CRM Config Dev | `instances/ganz-om.de/config/ldap-phonebook.local.php` · damals `enabled=false` |
| Auth-Umbau | keiner |

### LT8 — Freigabe + Smoke (ohne Secrets / ohne Personenakten)

| Check | Ergebnis 2026-12-07 |
|-------|---------------------|
| Shared-Core-Upload | LT3–LT6 PHP auf `/var/www/dg-crm/shared` |
| Config Freigabe | `enabled=true` auf `instances/ganz-om.de` |
| Dry-Run CLI | contacts mit Tel = 6 (upsert geplant) |
| Targeted Apply | `employeeNumber={id},ou=phonebook,…` · `applied=true` |
| Reader `ldapsearch` | `# numEntries: 1` · `telephoneNumber` + `cn` gesetzt |
| Auth-Umbau / Gerätetest | keiner (LT9) |

---

## Archiv LP* (Ops-Protokoll — keine Produkt-Abnahme)

> Nur Historie. Status der **Produkt-Haken** = ❌ FEHLERHAFT. Details unverändert als Nachweis.

### LP0 — Plan (Login-Ziel) ❌

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP0a | Plan angelegt (Login-Schwerpunkt) | 🟢 | ❌ FEHLERHAFT Ziel · 2026-12-03 |
| LP0b | Verweise TODOS / Integration / IQ-STROM (Login) | 🟢 | ❌ FEHLERHAFT · durch LT-Korrektur überholt |

### LP1 — Docs-Hygiene ❌

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP1a–d | TODOS / Integration / IQ-STROM / GEX-Ist ohne WP | 🟢 | ❌ FEHLERHAFT als Login-Soll |

### LP2 — Repo-Prep Auth ⚠️

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP2a | `ldap.local.php.example` | 🟢 | ⚠️ Datei da · Produkt-Abnahme ❌ |
| LP2b | `tab-ldap.php` UI | 🟢 | ⚠️ Datei da · Produkt-Abnahme ❌ |
| LP2c | `bin/ldap-phase2-selftest.php` offline | 🟡 | ⚠️ Selftest da · Produkt-Abnahme ❌ |

### LP3 — Hetzner gex45-1 Ops (Technik) ⚠️

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP3a | `php8.5-ldap` · `php -m \| grep ldap` | 🔴 | ⚠️ Technik-Ist 2026-12-03 · wiederverwendbar |
| LP3b | OpenLDAP + STARTTLS loopback `dc=gex45,dc=local` | 🔴 | ⚠️ Technik-Ist · Host = Hetzner gex45-1 |
| LP3c | `ldap-readiness.php` Extension OK | 🔴 | ⚠️ Technik-Ist |

**Ops-Kurz (ohne Secrets):** `php8.5-ldap` · `slapd` · STARTTLS `olcSecurity: simple_bind=128` · UFW ohne öffentliche 389/636 · Admin-PW nur `/root/dg-ldap-ops/`. FreeIPA-Server auf Ubuntu 26.04 **nicht** in apt.

### LP4 — Auth-Config ⚠️ / Login-Abnahme ❌

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| LP4a–c | `ldap.local.php` · enabled · Readiness BEREIT | 🔴 | ⚠️ Datei auf Probe · **Login-Produkt-Abnahme ❌ FEHLERHAFT** |

### LP5–LP8 — Login-Produkt ❌

| ID | Thema | Status |
|----|--------|--------|
| LP5a–b | Hybrid UI + JIT/Rolle | ❌ FEHLERHAFT Produkt-Abnahme zurückgesetzt |
| LP6a–c | Hybrid-Smoke / wrong-pw / Break-Glass | ❌ FEHLERHAFT Produkt-Abnahme zurückgesetzt |
| LP7a–b | group_role_map / JIT | ❌ FEHLERHAFT Produkt-Abnahme zurückgesetzt |
| LP8a–c | ldap_only Freigabe / Smoke / Rollback hybrid | ❌ FEHLERHAFT Produkt-Abnahme zurückgesetzt |

Break-Glass/Notfalltexte bleiben in [`LDAP-INTEGRATION.md`](LDAP-INTEGRATION.md) nur für den Fall, dass Probe noch Hybrid hat — **kein** Produktiv-Soll.

### LP9 — gestrichen

WordPress / dg-user **nicht** Teil Phase 2.

### LP10 — Closeout Login ❌

| ID | Aufgabe | Status |
|----|---------|--------|
| LP10a–c | Checkliste/TODOS/Instanz-Modi als „Login fertig“ | ❌ **FEHLERHAFT** Closeout zurückgesetzt · Auftrag läuft über **LT*** |

---

## Referenzen

- `docs/LDAP-INTEGRATION.md` — Fach; Login lokal / LDAP Telefonbuch  
- `docs/LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md` — **LT2** DN/Attribute OpenStage (verbindlich für LT3+)  
- `docs/LDAP-TELEFONBUCH-REST-PLAN.md` — **Stub** → verweist hierher (kein zweiter Plan)  
- `archive/ldap-crm-login/` — Login-LDAP Snapshot (nicht löschen; anderes Projekt)  
- `docs/PHASE-B-REST-PLAN.md` — gex45-1 / Hetzner PB*  
- `docs/SERVER-MIGRATION.md` — Server  
- `docs/CLOUD-AGENT-ACCESS.md` — SSH / rsync  
- `src/Contact/ContactRepository.php` — `phone_1` / `phone_2`  
- `src/Ldap/ContactToLdapMapper.php` — **LT3** Kontakt → DN/Attribute (offline)  
- `bin/ldap-phonebook-lt3-selftest.php` — **LT3** Offline-Selftest  
- `config/ldap-phonebook.local.example.php` — **LT4** Telefonbuch-Config Example (kein Secret)  
- `src/Ldap/LdapPhonebookWriter.php` — **LT4/LT5** Dry-Run + Live-Apply bei enabled  
- `bin/ldap-phonebook-lt4-selftest.php` — **LT4** Offline-Selftest  
- `src/Ldap/LdapPhonebookContactHook.php` — **LT5** afterSave/afterDelete (nie Exception nach außen)  
- `bin/ldap-phonebook-lt5-selftest.php` — **LT5** Offline-Selftest  
- `src/Ldap/LdapPhonebookSync.php` — **LT6** Vollsync-Orchestrierung + Orphan-Cleanup  
- `bin/ldap-phonebook-sync.php` — **LT6** CLI (`--dry-run` Default / `--apply`)  
- `bin/ldap-phonebook-lt6-selftest.php` — **LT6** Offline-Selftest  
- Ops **LT7** (nur Server, nicht Git): `ou=phonebook,dc=gex45,dc=local` · `cn=crm-phonebook-writer` / `cn=phonebook-reader` unter `ou=services` · Passwort-Dateien `/root/dg-ldap-ops/phonebook-*.pass` · Instanz-Config `instances/ganz-om.de/config/ldap-phonebook.local.php`  
- Ops **LT8**: Config `enabled=true` · Shared-Core-Upload · Writer upsert → Reader `ldapsearch` OK  
- Checkliste **LT9**: [`LDAP-OPENSTAGE-PC-CHECKLISTE.md`](LDAP-OPENSTAGE-PC-CHECKLISTE.md) (Netz: slapd nur Loopback → Tunnel/VPN vor Gerät)  
- `src/Auth/LdapAuthenticator.php` — Login-Client im Live-Tree · Archiv-Kopie unter `archive/ldap-crm-login/` · **nicht** Telefonbuch-Writer  
- `AGENTS.md` — gleicher Code, eigene Instanz-Dateien
