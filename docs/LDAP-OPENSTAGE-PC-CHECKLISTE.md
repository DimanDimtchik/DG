# LDAP Telefonbuch — Ops-Checkliste OpenStage 40 + PC (LT9)

> **Mini-ID LT9** · Plan: [`LDAP-PHASE2-REST-PLAN.md`](LDAP-PHASE2-REST-PLAN.md)  
> Spec Attribute/DN: [`LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md`](LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md) · Fach: [`LDAP-INTEGRATION.md`](LDAP-INTEGRATION.md)  
> Stand: **2026-12-07**

**Zweck:** Mensch im LAN prüft, dass OpenStage 40 und ein PC-LDAP-Client CRM-Kontakte unter `ou=phonebook` finden.  
**Kein** CRM-Code · **kein** Auth-Umbau · **keine** Secrets in Git · **kein** Admin-DN am Telefon.

---

## 0. Abgrenzung

| Thema | Regel |
|-------|--------|
| CRM-Login | bleibt **local** — Telefonbuch ≠ Anmeldung |
| Bind am Gerät | nur **Reader** `cn=phonebook-reader,ou=services,{base_dn}` |
| Base DN | `ou=phonebook,{base_dn}` (nicht `ou=people`) |
| Schema | `inetOrgPerson` · Suche über `cn` / `sn` / `displayName` · Rufnr. `telephoneNumber` / `mobile` |
| Passwort Reader | nur Server `/root/dg-ldap-ops/phonebook-reader.pass` (root 600) — nie Chat/Git |
| Writer | nur CRM (`cn=crm-phonebook-writer…`) — nicht am Telefon |

---

## 1. Ist-Netz (Hetzner gex45-1 · Stand LT7/LT8)

| Fakt | Wert |
|------|------|
| `base_dn` | `dc=gex45,dc=local` |
| Phonebook-OU | `ou=phonebook,dc=gex45,dc=local` |
| Reader-DN | `cn=phonebook-reader,ou=services,dc=gex45,dc=local` |
| slapd listen | **nur** `127.0.0.1:389` (STARTTLS) und `127.0.0.1:636` (LDAPS) |
| UFW | **kein** öffentliches 389/636 (Absicht LP3) |
| CRM Writer-Smoke | LT8 ✅ — Reader `ldapsearch` vom Server sieht Einträge |

**Folge:** OpenStage/PC im LAN erreichen LDAP **nicht** ohne zusätzlichen Netzpfad.  
Öffentliches LDAP freigeben = **eigene Freigabe** (nicht still in LT9).

### Netzpfad-Optionen (Mensch / Ops)

| Option | Wann | Kurz |
|--------|------|------|
| **A — SSH-Tunnel vom PC** | Test / Demo | `ssh -L 1389:127.0.0.1:389 …` · Gerät/PC → `127.0.0.1:1389` mit STARTTLS |
| **B — VPN / Site-to-Site** | Dauerbetrieb Org | LDAP nur im privaten Netz erreichbar machen |
| **C — LAN-Bind + UFW** | nur mit Auftrag | slapd an private IP · UFW Quelle = Org-LAN · TLS Pflicht — **eigene Mini-ID** |

Vor Gerätetest: Option wählen und Pfad smoke-testen (Abschnitt 2).

---

## 2. Vorab vom Ops-PC (ohne Gerät)

Passwort **nicht** echo’n / nicht loggen.

```bash
# Auf gex45-1 (oder via Tunnel lokal):
READER_PW=$(sudo cat /root/dg-ldap-ops/phonebook-reader.pass)
ldapsearch -x -H ldap://127.0.0.1 -ZZ \
  -D 'cn=phonebook-reader,ou=services,dc=gex45,dc=local' -w "$READER_PW" \
  -b 'ou=phonebook,dc=gex45,dc=local' '(objectClass=inetOrgPerson)' \
  cn sn telephoneNumber mobile displayName o
```

- [ ] Reader-Bind OK (Exit 0)
- [ ] Mind. ein Eintrag mit `telephoneNumber` oder `mobile`
- [ ] Admin-DN **nicht** verwendet
- [ ] Anon-Suche auf phonebook schlägt fehl / leer (ACL LT7)

---

## 3. OpenStage 40 — LDAP-Telefonbuch

Werte in der Telefon-UI (Menüpfade je Firmware leicht abweichend: **Einstellung → System → LDAP** o. Ä.).

| Feld | Soll |
|------|------|
| Server | Erreichbare Adresse laut gewähltem Netzpfad (nicht blind öffentliche IPv4) |
| Port | `389` + STARTTLS **oder** `636` LDAPS |
| TLS | an (STARTTLS bzw. LDAPS) |
| Bind DN | `cn=phonebook-reader,ou=services,dc=gex45,dc=local` |
| Passwort | aus `/root/dg-ldap-ops/phonebook-reader.pass` (nur Ops) |
| Search base | `ou=phonebook,dc=gex45,dc=local` |
| Scope | Subtree (oder One-Level unter phonebook) |
| Namensattribute | `cn` / `sn` / `displayName` |
| Rufnummer | `telephoneNumber` · optional `mobile` |

### Mensch-Checks OpenStage

- [ ] LDAP-Verbindung „OK“ / ohne Fehler
- [ ] Suche nach bekanntem Kontaktnamen → Treffer
- [ ] Rufnummer am Treffer stimmt mit CRM überein
- [ ] Wahl / Anruf aus Treffer möglich (wenn Gerät am SIP angebunden)
- [ ] Kein Zugriff auf `ou=people` / CRM-Login-Accounts nötig oder möglich

---

## 4. PC — LDAP-Adressbuch (z. B. Thunderbird / Outlook LDAP / ldapsearch)

| Feld | Soll |
|------|------|
| Host | wie Netzpfad |
| Port / TLS | 389 + STARTTLS oder 636 LDAPS |
| Bind DN | Reader (wie oben) |
| Base DN | `ou=phonebook,dc=gex45,dc=local` |
| Filter (Beispiel) | `(objectClass=inetOrgPerson)` bzw. clientseitige Namenssuche auf `cn`/`sn` |

### Mensch-Checks PC

- [ ] Verzeichnis verbindet
- [ ] Namenssuche liefert CRM-Kontakt
- [ ] `telephoneNumber` / `mobile` sichtbar
- [ ] Kein Writer-/Admin-Konto am Client hinterlegt

---

## 5. CRM-Gegenprobe (kurz)

- [ ] Kontakt mit Tel in CRM speichern → nach wenigen Sekunden am Gerät/PC sichtbar (Hook LT5) **oder** nach `php bin/ldap-phonebook-sync.php --apply` (nur bei `enabled=true`)
- [ ] Telefonnummer in CRM leeren / Kontakt löschen → Eintrag weg oder ohne Nummer (nachziehen)
- [ ] CRM-Login weiter nur lokal (`/login` ohne LDAP-Bind)

---

## 6. Abnahme LT9

| # | Ergebnis | Status |
|---|----------|--------|
| LT9a | Checkliste (diese Datei) im Repo | [x] 2026-12-07 |
| LT9b | Netzpfad gewählt + Reader-Smoke vom Ops-PC | [ ] Mensch |
| LT9c | OpenStage 40 findet Eintrag | [ ] Mensch im LAN |
| LT9d | PC-Client findet Eintrag | [ ] Mensch im LAN |
| LT9e | Kein Auth-Umbau · kein Secret in Git | [x] Regel |

**Mini-ID LT9 (Dokument):** erledigt mit dieser Checkliste.  
**Gerätetest LT9b–d:** offen bis Mensch abhakt — kein Agent-Ersatz für LAN-Hardware.

---

## Referenzen

- `docs/LDAP-PHASE2-REST-PLAN.md` — LT7 OU/ACL · LT8 Freigabe/Smoke · LT10 Closeout ✅
- `docs/LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md` §8 Lesesicht
- Server-Ops (nicht Git): `/root/dg-ldap-ops/README.txt` · `phonebook-reader.pass`
