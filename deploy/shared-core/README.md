# Shared Core — Deploy-Vorlagen (GEX45)

Spec: [`docs/SHARED-CORE-REST-PLAN.md`](../../docs/SHARED-CORE-REST-PLAN.md) · Installer-Serie: [`docs/KDV-BETREIBER-REST-PLAN.md`](../../docs/KDV-BETREIBER-REST-PLAN.md) (**SI***).

| Datei | Zweck |
|-------|--------|
| `public-index.php.example` | Nach `…/instances/<fqdn>/public/index.php` kopieren |
| `public-install.php.example` | Nach `…/instances/<fqdn>/public/install.php` kopieren (URL `/install.php`) |
| `nginx-instance.conf.example` | vHost-Vorlage pro FQDN (DS6 / SC5a) — Platzhalter `__FQDN__` … |

## Neue Instanz = Hülle + `/install.php` (Soll)

Auf GEX45 ist **kein** Full-Tree-Copy mehr der Sollweg. Eine neue Kundeninstanz besteht aus:

1. **Hülle** unter `/var/www/dg-crm/instances/<fqdn>/` (`public/`, `config/`, `logs/`, Symlink `storage/` → NVMe) — angelegt per `bash bin/gex-provision-kunde-instance.sh --fqdn <fqdn> --apply` (Checkliste SC5a).
2. **Stubs** in `public/`: `index.php` + `install.php` (aus den `.example`-Vorlagen hier). Kein App-Code in der Hülle.
3. **MariaDB + Locals (NP4):** bei `--apply` automatisch DB/User + Instanz-`config/database.local.php` (+ Storage-Rechte). Admin: Env `DG_MARIADB_ADMIN_*` oder Datei `/var/www/dg-crm/config/mariadb-admin.local.php` (nicht in Git). Secrets nicht loggen.
4. **Browser-Install:** `https://<fqdn>/install.php` — bei vorbereiteter Local entfällt die manuelle DB-Eingabe. Weitere Locals/`storage/.installed` nur in der Instanz-Hülle — nie in `shared/config/`.
5. Danach `/login` auf derselben Domain.

**Nicht Soll:** CRM-Baum per SCP/rsync in den Kunden-Webspace kopieren (All-Inkl-Übergang bleibt als Legacy bestehen, ist aber nicht der GEX-Default). Details: SC5a in [`SHARED-CORE-REST-PLAN.md`](../../docs/SHARED-CORE-REST-PLAN.md) · Live-Smoke **SI5**.

Guard: `php bin/shared-core-layout-selftest.php`  
Installer-Guards: `php bin/shared-install-si2-selftest.php` · `php bin/shared-install-si3-selftest.php`  
Optional Live: `DG_SHARED_ROOT=… DG_INSTANCE_ROOT=… php bin/shared-core-layout-selftest.php`  
Auto-Subdomain Apply (Dry-Run Default): `bash bin/gex-provision-kunde-instance.sh --fqdn {id}.ganz-soft.de` · Selftest `php bin/kunde-subdomain-ds6-selftest.php`

## Deploy (SC4a/SC4b)

| | |
|--|--|
| Remote | **`/var/www/dg-crm/shared/`** auf GEX45 (`deploy@2.29.242.28`) |
| Skript | `bash bin/deploy-shared-core.sh` · PC: `deploy-shared-core.bat` |
| Dry-run | `bash bin/deploy-shared-core.sh --dry-run` |
| Auth | `Hetzner_*` Secrets oder `~/.ssh/id_ed25519_hetzner_{gex,agent}` |
| Docs | [`SHARED-CORE-REST-PLAN.md`](../../docs/SHARED-CORE-REST-PLAN.md) SC4 · [`DEPLOY-PIPELINE-PREP.md`](../../docs/DEPLOY-PIPELINE-PREP.md) §2.4 |

All-Inkl `deploy.bat` / `deploy-via-rsync.sh` **unangetastet**. Pilot SC3 ✅ · Deploy-Pipeline SC4 ✅ · neue Instanz: Checkliste **SC5a** in [`SHARED-CORE-REST-PLAN.md`](../../docs/SHARED-CORE-REST-PLAN.md). Kein DNS-Cutover ohne Freigabe.
