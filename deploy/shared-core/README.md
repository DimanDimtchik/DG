# Shared Core — Deploy-Vorlagen (GEX45)

Spec: [`docs/SHARED-CORE-REST-PLAN.md`](../../docs/SHARED-CORE-REST-PLAN.md).

| Datei | Zweck |
|-------|--------|
| `public-index.php.example` | Nach `…/instances/<fqdn>/public/index.php` kopieren |
| `public-install.php.example` | Nach `…/instances/<fqdn>/public/install.php` kopieren (URL `/install.php`, SI1) |
| `nginx-instance.conf.example` | vHost-Vorlage pro FQDN (DS6 / SC5a) — Platzhalter `__FQDN__` … |

Guard: `php bin/shared-core-layout-selftest.php`  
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
