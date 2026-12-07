# LDAP Telefonbuch — Rest (tokenarm)

> **Eine Chat-Session = eine Mini-ID.**  
> **Das ist der LDAP-Auftrag:** CRM-Kontakte → LDAP → OpenStage 40 / SIP / PC-Telefonbuch.  
> **Kein neuer Auftrag** — Korrektur des Ziels (Login-Pfad LP* war der falsche Schwerpunkt).

Stand: **2026-12-07** · Branch-Empfehlung: `cursor/ldap-telefonbuch-…`  
Fach Alt/Login: [`LDAP-INTEGRATION.md`](LDAP-INTEGRATION.md) · Login-Probe LP*: [`LDAP-PHASE2-REST-PLAN.md`](LDAP-PHASE2-REST-PLAN.md) (Auth — **nicht** Telefonbuch)  
UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md)

---

## Verbindliche Abgrenzung

| Thema | Regel |
|-------|--------|
| **CRM-Login** | **Immer lokal** (`password_hash` in `dg_users`). Kein Hybrid/`ldap_only` als Produktziel. |
| **LDAP** | **Nur Telefonbuch** — Telefone/PC lesen Einträge; CRM schreibt aus Kontakten. |
| **Quelle** | CRM-**Kontakte** (`dg_contacts`), nicht `dg_users` |
| **Richtung** | CRM → LDAP (Schreiben). OpenStage/SIP/PC nur lesen. |
| **Kein WordPress / dg-user** | Tot / gestrichen — nicht wiederbeleben |
| **Kein Tenant im Kern** | Hosts/DN nur Ops + `*.local.php` |
| **Secrets** | Bind-Passwort nur Server-`local.php`, nie Git |

**Chat-Prompt:**  
`Nur Mini-ID LT… laut docs/LDAP-TELEFONBUCH-REST-PLAN.md. Nur genannte Datei(en)/Checkliste. Kein LDAP-Login. Kein Refactor Auth. Keine Secrets committen.`

---

## Entscheidungen (fest — LT1)

| # | Wahl | Begründung |
|---|------|------------|
| **T1** | Auth-Modus Produkt = **local** | Login war schon fertig; Nutzerwunsch |
| **T2** | Telefonbuch-OU getrennt: `ou=phonebook,{base_dn}` | Nicht mit Login-`ou=people` vermischen |
| **T3** | Sync-Menge: Kontakte mit **mind. einer** Rufnummer (`phone_1` oder `phone_2` nicht leer) | OpenStage braucht Nummern; leere Einträge sinnlos |
| **T4** | ObjectClass `inetOrgPerson` (+ `organizationalPerson`/`person`) | Üblich für OpenStage LDAP-Telefonbuch |
| **T5** | DN: `cn={displayNormalized}+crmId={id},ou=phonebook,…` bzw. stabil `crmContactId={id}` als RDN-Attribut | Stabile Sync-ID = CRM-Kontakt-ID |
| **T6** | Config: `config/ldap-phonebook.local.php` (eigene Datei) | Auth-`ldap.local.php` nicht für Telefonbuch missbrauchen |
| **T7** | Trigger: Speichern Kontakt + CLI-Vollsync (`--dry-run` Default) | Sofort sichtbar + Nachziehbar |

### Attribute (Soll → OpenStage)

| LDAP | CRM-Quelle |
|------|------------|
| `crmContactId` (eigenes Attribut oder `employeeNumber`) | `contacts.id` |
| `cn` / `displayName` | Anzeigename |
| `sn` | Nachname (Pflicht bei inetOrgPerson — Fallback „.“ wenn leer) |
| `givenName` | Vorname |
| `telephoneNumber` | `phone_1` (normiert) |
| `mobile` | `phone_2` wenn gesetzt |
| `mail` | `email` |
| `o` | Firmenname |
| `ou` | optional leer / Abteilung später |

**Nicht syncen:** Passwörter, CRM-Login, Rollen, Belegdaten.

---

## Ist / Lücke

| Baustein | Stand |
|----------|--------|
| OpenLDAP auf GEX (LP3) | ✅ vorhanden — bisher Login-Probe `ou=people` |
| CRM-Login LDAP Hybrid | ✅ Code/Probe — **Produktziel verworfen** → Modus **local** belassen |
| Kontakt → LDAP Telefonbuch | ❌ fehlt |
| Config `ldap-phonebook.local.php` | ❌ fehlt |
| OpenStage/PC liest CRM-Kontakte | ❌ fehlt |

---

## Datenfluss

```mermaid
flowchart LR
  ContactUI[Kontakt_speichern] --> Mapper[ContactToLdapMapper]
  Mapper --> Writer[LdapPhonebookWriter]
  Writer --> OU[ou_phonebook_OpenLDAP]
  OU --> OpenStage[OpenStage_40_SIP]
  OU --> PC[PC_LDAP_Client]
  Login[CRM_Login] --> LocalDB[dg_users_local]
```

---

## Token-Stufen

| Symbol | Wann |
|--------|------|
| 🟢 | Doc, Checkliste, Example ohne Secret |
| 🟡 | PHP Mapper/Writer/Selftest ohne Live-Bind |
| 🔴 | Ops GEX · Live-Sync · Gerätetest |

---

## Mini-IDs

| ID | Thema | Token | Status |
|----|--------|-------|--------|
| **LT0** | Dieser Plan + Haken `TODOS.md` / Integration | 🟢 | [x] 2026-12-07 |
| **LT1** | Entscheidungen T1–T7 + Auth bleibt local dokumentieren | 🟢 | [ ] |
| **LT2** | OpenStage-Attribut-/DN-Spec (ohne Code) | 🟢 | [ ] |
| **LT3** | `ContactToLdapMapper` + Offline-Selftest | 🟡 | [ ] |
| **LT4** | `ldap-phonebook.local.example.php` + `LdapPhonebookWriter` (Dry-Run) | 🟡 | [ ] |
| **LT5** | Hook: Kontakt speichern → Upsert/Delete LDAP | 🟡 | [ ] |
| **LT6** | CLI `bin/ldap-phonebook-sync.php` (`--dry-run` / `--apply`) | 🟡 | [ ] |
| **LT7** | GEX Ops: `ou=phonebook` + Read-ACL für Telefone · Config live | 🔴 | [ ] |
| **LT8** | Smoke: Kontakt mit Tel → `ldapsearch` zeigt Eintrag | 🔴 | [ ] |
| **LT9** | Ops-Checkliste OpenStage 40 + PC (Mensch im LAN) | 🟢🔴 | [ ] |
| **LT10** | Closeout: Integration/TODOS · Hinweis Login≠Telefonbuch | 🟢 | [ ] |

**Empfohlene Reihenfolge:** LT0 ✅ → LT1 → LT2 → LT3 → LT4 → LT5 → LT6 → LT7 → LT8 → LT9 → LT10.

**Nächster Chat-Prompt:**  
`Nur Mini-ID LT1 laut docs/LDAP-TELEFONBUCH-REST-PLAN.md. Entscheidungen T1–T7 final in Plan + LDAP-INTEGRATION Abgrenzung Login lokal / LDAP nur Telefonbuch. Kein Code-Auth-Umbau.`

---

## Was mit dem Login-LDAP (LP*) passiert

| Maßnahme | Bedeutung |
|----------|-----------|
| Code behalten | Kein Groß-Delete; schadet nicht wenn Modus **local** |
| Produktregel | CRM-Anmeldung **ohne** LDAP |
| Probe GEX | Auth-Hybrid darf aus / local — Telefonbuch nutzt **andere** Config/OU |
| UI „Anmeldung / LDAP“ | Später LT10: Klartext „für Telefonbuch siehe …“ / Login bleibt lokal — **kein** Hybrid als Soll |

---

## Abnahme (Telefonbuch fertig)

- [ ] Kontakt mit Telefon speichern → Eintrag unter `ou=phonebook`
- [ ] Kontakt Telefon löschen / Kontakt löschen → LDAP-Eintrag weg oder ohne Nummer
- [ ] `ldapsearch` (Ops) zeigt `telephoneNumber` / Name
- [ ] OpenStage 40 (LAN) findet Eintrag (LT9)
- [ ] CRM-Login weiterhin **nur lokal** (kein LDAP-Bind beim `/login`)

---

## Verweise

| Datei | Rolle |
|-------|--------|
| [`LDAP-INTEGRATION.md`](LDAP-INTEGRATION.md) | Fach — Abgrenzung Login vs Telefonbuch nachziehen |
| [`LDAP-PHASE2-REST-PLAN.md`](LDAP-PHASE2-REST-PLAN.md) | Historischer Login-Pfad (LP*) — nicht weiter als Telefonbuch führen |
| [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md) | Instanz-Modi Auth |
| `src/Contact/ContactRepository.php` | Quelle `phone_1` / `phone_2` |
| `src/Auth/LdapAuthenticator.php` | Nur Login — **nicht** für Telefonbuch-Writer verwenden |
