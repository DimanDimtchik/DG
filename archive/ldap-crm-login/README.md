# Archiv — CRM-Login per LDAP (nicht Produktziel DG CRM)

**Zweck:** Login-LDAP-Code **nicht löschen**, sondern hier **versteckt / findbar** ablegen — für ein **anderes Projekt** später wiederverwendbar.

| | |
|--|--|
| **Stand Snapshot** | 2026-12-07 |
| **Git-Tag** | `archive/ldap-crm-login-2026-12-07` (nach Merge ggf. neu setzen) |
| **Plan** | [`docs/LDAP-PHASE2-REST-PLAN.md`](../../docs/LDAP-PHASE2-REST-PLAN.md) — Fehler F1, LP* ❌ FEHLERHAFT |
| **DG-CRM-Produkt** | Login = **local**; LDAP = **Telefonbuch** (LT*) |

## Host-Namen (kein Gegensatz)

- **Hetzner** = Anbieter  
- **gex45-1** = gemieteter Server  
- Kurz: `gex45` / `GEX45` / „Hetzner“ = dieselbe Maschine (Schreibfaulheit)

## Inhalt (Snapshot-Kopien)

| Archivpfad | Original im Live-Tree |
|------------|------------------------|
| `src/Auth/LdapAuthenticator.php` | `src/Auth/LdapAuthenticator.php` |
| `src/Settings/LdapSettings.php` | `src/Settings/LdapSettings.php` |
| `views/settings/tab-ldap.php` | `views/settings/tab-ldap.php` |
| `config/ldap.local.php.example` | `config/ldap.local.php.example` |
| `bin/ldap-*.php` | `bin/ldap-*.php` |
| `docs/078_user_auth_source.sql` | `database/migrations/078_user_auth_source.sql` |

Live-Kopien im CRM dürfen vorerst bleiben (Modus **local** → Login-LDAP greift nicht). **Nicht** als Produkt-Go-Live werten. Für Wiederverwendung: **diese Archivdateien** oder den Git-Tag nehmen.

## Wiederfinden

```bash
# Ordner
ls archive/ldap-crm-login/

# Git-Tag (nach Anlegen)
git show archive/ldap-crm-login-2026-12-07 --stat
git checkout archive/ldap-crm-login-2026-12-07 -- archive/ldap-crm-login/
```

Keine Secrets in diesem Ordner. Bind-Passwörter nur Server-`*.local.php`.
