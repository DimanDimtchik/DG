# LDAP Telefonbuch — OpenStage Attribut-/DN-Spec (LT2)

> **Mini-ID LT2** · Plan: [`LDAP-PHASE2-REST-PLAN.md`](LDAP-PHASE2-REST-PLAN.md)  
> Fach: [`LDAP-INTEGRATION.md`](LDAP-INTEGRATION.md)  
> Entscheidungen **T1–T7 FINAL** (LT1) gelten unverändert.  
> **Ohne Code** — verbindlich für Mapper/Writer (LT3–LT6), Ops (LT7–LT9).

Stand: **2026-12-07**

---

## 1. Zweck

Festlegung von DN, ObjectClass und Attribut-Mapping, damit:

1. CRM-Kontakte mit Rufnummer eindeutig unter `ou=phonebook` liegen,
2. OpenStage 40 / SIP / PC-LDAP-Clients Name + Telefon finden,
3. Upsert/Delete stabil an der CRM-Kontakt-ID hängen (nicht am Anzeigenamen).

**Nicht hier:** PHP, Live-Bind, Schema-Ops auf gex45-1, Gerätetest, Auth-Login.

---

## 2. Verzeichnis-Kontext (T2)

| Größe | Wert |
|-------|------|
| **Parent-OU** | `ou=phonebook,{base_dn}` |
| **base_dn** | Nur Instanz-/Ops-Config (`ldap-phonebook.local.php`, LT4/LT7) — **kein** Hardcode in Spec oder Produktcode |
| **Login-OU** | `ou=people,…` nur historisch — **nie** Telefonbuch-Einträge dort |
| **Richtung** | CRM schreibt · Telefone/PC lesen (Read-ACL = LT7) |

Beispiel-Form (Platzhalter, kein Tenant):

```text
ou=phonebook,dc=example,dc=local
```

---

## 3. DN & Sync-Schlüssel (T5 — FINAL für Implementierung)

### 3.1 Stabile Sync-ID

| Regel | Wert |
|-------|------|
| **Semantik** | CRM-`dg_contacts.id` (positiv, unveränderlich) |
| **LDAP-Attribut** | `employeeNumber` (Standard `inetOrgPerson`) |
| **Wert** | Dezimalstring der ID, z. B. `42` — **ohne** Präfix/Padding |
| **Warum nicht Custom-Attribut zuerst** | Kein Extra-Schema auf OpenLDAP nötig für LT7; OpenStage kennt `employeeNumber` nicht als Suchpflicht — Anzeige läuft über `cn`/`sn`/`telephoneNumber` |
| **Name „crmContactId“** | Nur Doku-Semantik = dieselbe ID; **kein** Pflicht-Attribut in v1 |

Späteres Custom-Attribut `crmContactId` nur mit neuer Mini-ID + Schema — nicht still im Code erfinden.

### 3.2 RDN (verbindlich)

```text
employeeNumber={id},ou=phonebook,{base_dn}
```

| Eigenschaft | Folge |
|-------------|--------|
| RDN = Sync-ID | Umbenennen Kontakt ändert DN **nicht** |
| Eindeutig | Ein Kontakt = ein DN |
| Attribut im Entry | `employeeNumber` muss am Eintrag gesetzt sein (RDN-Pflicht) |

**Verboten als RDN:** nur `cn=…` (Kollisionen bei gleichen Namen; Rename-Schmerz).

### 3.3 DN-Escaping

Werte nach **RFC 4514** escapen (Mapper LT3): führende/trailing Spaces, `,`, `+`, `"`, `\`, `<`, `>`, `;`, `#`.  
`employeeNumber` enthält nur Ziffern → praktisch kein Escape nötig; trotzdem zentrale Escape-Hilfe vorsehen.

---

## 4. ObjectClass (T4)

Jeder Telefonbuch-Eintrag trägt **genau** diese Klassen (Reihenfolge egal, alle Pflicht):

| objectClass | Rolle |
|-------------|--------|
| `top` | LDAP-Basis |
| `person` | `sn`, `cn` |
| `organizationalPerson` | u. a. `telephoneNumber`, `ou` |
| `inetOrgPerson` | `givenName`, `displayName`, `mail`, `mobile`, `employeeNumber`, `o` |

Keine `posixAccount` / `shadowAccount` / Login-Objektklassen. Keine Passwort-Attribute.

---

## 5. Attribut-Mapping (CRM → LDAP)

Quelle: Zeile aus `dg_contacts` (Entity `Contact`). Telefon bereits speicherseitig über `PhoneNormalizer` (E.164 wo möglich).

### 5.1 Pflicht / Kern

| LDAP | CRM-Quelle | Regel |
|------|------------|--------|
| `employeeNumber` | `id` | String der ID; = RDN |
| `cn` | Anzeigename | Siehe §5.3 — **nicht leer** |
| `sn` | Nachname / Fallback | Siehe §5.4 — **nicht leer** (`inetOrgPerson`/`person`) |
| `objectClass` | — | §4 |

### 5.2 Optional (setzen wenn Quelle nicht leer)

| LDAP | CRM-Quelle | Regel |
|------|------------|--------|
| `displayName` | wie `cn` | Gleicher Anzeigename; hilft manchen Clients |
| `givenName` | `first_name` | Nur wenn nicht leer; bei Firma typisch weglassen |
| `telephoneNumber` | `phone_1` | Nur wenn nach Trim ≠ `''`; Wert **wie gespeichert** (normiert) |
| `mobile` | `phone_2` | Nur wenn gesetzt |
| `mail` | `email` | Nur primäre E-Mail; `email_2` **nicht** syncen |
| `o` | `company_name` | Firmenname; bei Person mit Arbeitgeber-Feld = `company_name` falls gefüllt |
| `ou` | — | **v1 leer / weglassen** (Abteilung später, eigene Mini-ID) |

Mindestens **eine** von `telephoneNumber` / `mobile` muss gesetzt sein (sonst kein Sync — T3).

### 5.3 Anzeigename → `cn` / `displayName`

Priorität (wie CRM-Listenlabel, ohne Login als letztes Mittel für LDAP):

1. `display_name` getrimmt, wenn ≠ `''`
2. sonst bei `salutation === 'Firma'`: `company_name`
3. sonst `trim(first_name + ' ' + last_name)`
4. sonst `company_name`
5. sonst Fallback `Kontakt {id}` — damit `cn` nie leer ist

Normalisierung für Attributwert: Trim; interne Mehrfachspaces auf ein Space; **kein** Unicode-Strip (Umlaute bleiben).

### 5.4 `sn` (Nachname-Pflicht)

| Fall | `sn` |
|------|------|
| `last_name` nicht leer | `last_name` |
| Firma (`salutation === 'Firma'`) und `company_name` nicht leer | `company_name` |
| sonst | `.` (einzelner Punkt — T1-Attributtabelle / inetOrgPerson-Pflicht) |

### 5.5 Rufnummern

| Regel | Detail |
|-------|--------|
| Quelle | Nur `phone_1` / `phone_2` |
| Format | Wie in DB nach `PhoneNormalizer::normalize` (bevorzugt E.164 `+49…`) |
| Leer | Attribut weglassen (nicht leerer String schreiben) |
| Vertauschen | Niemals `phone_2` → `telephoneNumber` wenn `phone_1` leer und `phone_2` gesetzt: dann `telephoneNumber` = `phone_2`, `mobile` weglassen (Gerät zeigt oft primär `telephoneNumber`) |

Konkret:

- `phone_1` gesetzt → `telephoneNumber = phone_1`; `phone_2` gesetzt → `mobile = phone_2`
- nur `phone_2` → `telephoneNumber = phone_2`; kein `mobile`

---

## 6. Sync-Menge & Lebenszyklus (T3, T7)

| Ereignis | LDAP-Aktion (Soll für LT5/LT6) |
|----------|--------------------------------|
| Kontakt speichern, mind. eine Rufnummer | **Upsert** am DN `employeeNumber={id},…` |
| Kontakt speichern, **keine** Rufnummer mehr | **Delete** dieses DN (kein leerer Eintrag) |
| Kontakt löschen | **Delete** dieses DN |
| CLI Vollsync | Alle Kontakte mit Nummer upserten; Einträge unter OU deren `employeeNumber` nicht mehr in Sync-Menge → delete (LT6) |

**Nicht syncen:** Passwörter, `login`, Rollen, Bankdaten, Steuer-IDs, Belege, Notizen, Adressen (v1), Social, Mitarbeiterakten.

---

## 7. Beispiel-Entry (illustrativ)

```text
dn: employeeNumber=42,ou=phonebook,dc=example,dc=local
objectClass: top
objectClass: person
objectClass: organizationalPerson
objectClass: inetOrgPerson
employeeNumber: 42
cn: Erika Muster
sn: Muster
givenName: Erika
displayName: Erika Muster
telephoneNumber: +491701234567
mobile: +493012345678
mail: erika@example.com
o: Beispiel GmbH
```

Firma ohne Personennamen:

```text
dn: employeeNumber=7,ou=phonebook,dc=example,dc=local
objectClass: top
objectClass: person
objectClass: organizationalPerson
objectClass: inetOrgPerson
employeeNumber: 7
cn: Beispiel GmbH
sn: Beispiel GmbH
displayName: Beispiel GmbH
telephoneNumber: +493012345678
mail: info@example.com
o: Beispiel GmbH
```

---

## 8. OpenStage 40 / PC — Lesesicht

| Thema | Empfehlung (Ops, kein CRM-Code) |
|-------|----------------------------------|
| Base DN | `ou=phonebook,{base_dn}` |
| Scope | Subtree (oder one-level unter phonebook) |
| Namenssuche | `cn` / `sn` / `displayName` |
| Rufnummer | `telephoneNumber`, `mobile` |
| Bind | Read-only User (LT7 ACL) — kein Admin-DN am Telefon |
| Schema | Standard `inetOrgPerson` reicht für v1 |

CRM mappt **nicht** gerätespezifische OpenStage-XML; Geräte lesen LDAP-Attribute direkt.  
**Ops-Checkliste (LT9):** [`LDAP-OPENSTAGE-PC-CHECKLISTE.md`](LDAP-OPENSTAGE-PC-CHECKLISTE.md) — Mensch im LAN; slapd derzeit nur Loopback.

---

## 9. Abgrenzung Auth

| | Telefonbuch (diese Spec) | Login-LDAP (Archiv/historisch) |
|--|--------------------------|--------------------------------|
| OU | `ou=phonebook` | `ou=people` |
| Config | `ldap-phonebook.local.php` | `ldap.local.php` |
| Writer | `LdapPhonebookWriter` (LT4 Dry-Run; LT5 Apply bei enabled + Kontakt-Hook) | `LdapAuthenticator` — **nicht** wiederverwenden |
| objectClass | `inetOrgPerson` Kontakt | Nutzer-Accounts (Probe) |

CRM-Login bleibt **local** (T1).

---

## 10. Abnahme LT2

- [x] DN = `employeeNumber={id},ou=phonebook,{base_dn}` dokumentiert
- [x] Sync-ID = `employeeNumber` ← `contacts.id` (ohne Custom-Schema v1)
- [x] ObjectClass-Set T4 festgehalten
- [x] Attributtabelle + cn/sn/Telefon-Regeln inkl. Firma-Fallback
- [x] Upsert/Delete-Regeln T3/T7
- [x] Kein PHP, kein Secret, kein Tenant-Host in Spec
- [x] Verweise Plan / Integration / TODOS gesetzt

**LT3 ✅ (2026-12-07):** `src/Ldap/ContactToLdapMapper.php` · Offline-Selftest `bin/ldap-phonebook-lt3-selftest.php`.  
**LT4 ✅ (2026-12-07):** `config/ldap-phonebook.local.example.php` · `src/Ldap/LdapPhonebookWriter.php` (Dry-Run) · `bin/ldap-phonebook-lt4-selftest.php`.  
**LT5 ✅ (2026-12-07):** `LdapPhonebookContactHook` in `ContactRepository::save`/`delete` · Live nur bei `enabled` · `bin/ldap-phonebook-lt5-selftest.php`.  
**LT6 ✅ (2026-12-07):** CLI `bin/ldap-phonebook-sync.php` (`--dry-run` Default / `--apply`) · `LdapPhonebookSync` · Orphan-Purge · `bin/ldap-phonebook-lt6-selftest.php`.  
**LT7 ✅ (2026-12-07):** Ops Hetzner gex45-1 — `ou=phonebook` · Writer/Reader · Read-ACL · `ldap-phonebook.local.php` live.  
**LT8 ✅ (2026-12-07):** Freigabe `enabled=true` · Writer upsert · Reader `ldapsearch` zeigt `telephoneNumber`/`cn`.  
**LT9 ✅ (2026-12-07):** Ops-Checkliste [`LDAP-OPENSTAGE-PC-CHECKLISTE.md`](LDAP-OPENSTAGE-PC-CHECKLISTE.md) · Gerätetest Mensch offen.

**LT10 ✅ (2026-12-07):** Closeout Integration/TODOS · UI Klartext Login≠Telefonbuch · Serie LT0–LT10 geschlossen.  
**Offen:** Gerätetest Mensch LT9b–d ([`LDAP-OPENSTAGE-PC-CHECKLISTE.md`](LDAP-OPENSTAGE-PC-CHECKLISTE.md)).
