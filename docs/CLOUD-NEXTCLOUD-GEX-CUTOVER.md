# Nextcloud `cloud.ganz-om.de` — Cutover-Checkliste (All-Inkl → GEX45)

> Stand: **2026-12-04 (Go-Live)** · Eigenes Fenster (**nicht** CRM-PB4) · Restore-Hintergrund: [`CLOUD-NEXTCLOUD-RESTORE.md`](CLOUD-NEXTCLOUD-RESTORE.md) · Domains: [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md)  
> **Kein CRM Shared Core** — Nextcloud ist eigener Stack (Code + `data/` + MariaDB).

**Ziel:** gleiche URL `https://cloud.ganz-om.de` auf GEX45 · Clients (Desktop/Handy) möglichst **ohne** Neu-Einrichtung · Upgrade 34→35 **nach** stabilem Smoke, nicht im Restore.

---

## 0. Abgrenzung

| Thema | Regel |
|--------|--------|
| DNS | A `cloud.ganz-om.de` zeigt bereits auf GEX (früh gedreht) |
| CRM | Unberührt; eigener Cutover-Plan PB4 |
| Update | Erst 1:1 **34.0.5** live, dann optional 34.0.6 / später Major 35 via `occ upgrade` |
| Passwords-App | Mitziehen; Master-Passwort nur Nutzer-seitig prüfen |
| Rollback | A-Record zurück All-Inkl `85.13.168.110` (solange Quelle noch existiert) |

---

## 1. Pfade & Rollen (Soll)

| Was | Wo |
|-----|-----|
| Code (DocumentRoot) | `/var/www/cloud.ganz-om.de` |
| `data/` | `/mnt/data/nextcloud/cloud.ganz-om.de/data` |
| Backup-Staging | `/mnt/data/backup-staging/nextcloud-cloud.ganz-om.de/<stamp>/` |
| DB | MariaDB `nextcloud_om` · User `nextcloud_om` · Secret nur Server: `/root/nextcloud-cloud.ganz-om.de.db.secret` |
| nginx | `/etc/nginx/sites-available/cloud.ganz-om.de` |
| Umzugssperre | `/etc/nginx/snippets/cloud-ganz-om-maintenance.conf` (`return 503` → nach Go-Live entfernen) |
| TLS | Let’s Encrypt `cloud.ganz-om.de` |
| Quelle All-Inkl | `/www/htdocs/w0217246/cloud.ganz-om.de` · alte DB `d046bc58` |

---

## 2. Checkliste

### A — Backup & Vorbereitung

| # | Schritt | Status | Hinweis |
|---|---------|--------|---------|
| A1 | All-Inkl: `occ maintenance:mode --on` während Dump/Tar | [x] | Quelle bleibt Wartung bis D1/C8 | [~] | Während Stream oft an; nach Backup-Ende Quelle wieder aus |
| A2 | DB-Dump `nextcloud_om` / `d046bc58` → `nextcloud_om.sql.gz` | [x] | 2026-12-04 · ~1,8 MB · SHA256 im Staging |
| A3 | Dateien All-Inkl → GEX Staging | [x] | **2026-12-04** Chunk-Rsync Stamp `20261204T192629Z` · Tree **9,7 GB** · P1 Code ✅ · P2 data ✅ · P3 Photoshop 3,6 GB ✅ · P4 Premiere 3,5 GB ✅ · Skip: `updater-*`, `nextcloud.log` · Monolith-Tar verworfen (EOF/Stall) | [~] | Monolith-Tar **abgebrochen** (EOF/Stall). **Chunk-Rsync** Stamp `20261204T192629Z`: **P1** Code · **P2** data ohne Updater/Log/2×ESD-ZIP · **P3** PhotoshopElements 3,6 GB · **P4** PremiereElements 3,5 GB · Skip: `updater-*`, `nextcloud.log` |
| A4 | MANIFEST im Staging | [x] | `MANIFEST.txt` (method=`rsync_chunks_p1_p4`, tree_bytes≈10,2 GB) · kein Einzel-Tar-SHA | [ ] | Nach Stream-Ende |
| A5 | GEX: Ordner Web + Data angelegt, Rechte `www-data` | [x] | |
| A6 | GEX: DB anlegen + Dump importieren (193 Tabellen) | [x] | |
| A7 | PHP 8.5 Module (gd/intl/zip/… + gmp/apcu/imagick/redis) | [x] | |
| A8 | PHP Upload-Limits 16G / memory 512M (FPM+CLI) | [x] | `99-nextcloud-uploads.ini` |
| A9 | nginx vHost Nextcloud + LE + Holding-503 | [x] | Holding entfernt bei C1 | [x] | HTTPS 503 „Umzug“ öffentlich OK |
| A10 | Redis-Server lokal (127.0.0.1 + Unix-Socket, `requirepass`, maxmemory 256 MB) | [x] | 2026-12-04 · Secret `/root/nextcloud-cloud.ganz-om.de.redis.secret` · `www-data` ∈ Gruppe `redis` · **kein** UFW 6379 |

### B — Restore auf GEX (nach Stream-Ende)

| # | Schritt | Status | Hinweis |
|---|---------|--------|---------|
| B1 | Integrität | [x] | Rsync-Parts statt Tar; ZIPs 1:1 Größe | [ ] | |
| B2 | Code → `/var/www/cloud.ganz-om.de` | [x] | rsync aus Staging-Tree · **1,6 GB** | [ ] | Nicht CRM-Pfade überschreiben |
| B3 | `data/` → `/mnt/data/nextcloud/cloud.ganz-om.de/data` | [x] | **8,2 GB** | [ ] | Alte All-Inkl-Pfade nicht als DocumentRoot lassen |
| B4 | Rechte: Code + data → `www-data` | [x] | | [ ] | |
| B5 | `config/config.php` anpassen | [x] | datadir/DB/HTTPS/Redis Sock `port=0` | [ ] | siehe §3 |
| B6 | `occ status` | [x] | 34.0.5 · needsDbUpgrade false | [ ] | version 34.0.5, needsDbUpgrade false |
| B7 | `occ files:scan --all` | [x] | 533 Ordner / 2008 Dateien · 0 Errors | [ ] | |
| B8 | Redis Cache/Locking in `config.php` | [x] | APCu + Redis Unix-Socket · `port=0` Pflicht | [~] | Daemon ✅ 2026-12-04 · Snippet `/root/nextcloud-redis.config.php.snippet` nach Restore mergen · APCu lokal + Redis distributed/locking |

### C — Go-Live

| # | Schritt | Status | Hinweis |
|---|---------|--------|---------|
| C1 | Umzugssperre aus | [x] | 2026-12-04 Snippet ohne `return 503` · nginx reload | [ ] | |
| C2 | HTTPS `/` → Login | [x] | `/` 302 → `/login` **200** | [ ] | |
| C3 | Login `info@ganz-om.de` (Web) | [ ] | Nutzer |
| C4 | Passwords-App + Master-Passwort | [ ] | Nutzer |
| C5 | Datei hochladen / öffnen · Sync Desktop/Handy **ohne** Server-URL-Wechsel | [ ] | |
| C6 | `occ maintenance:mode --off` | [x] | nach Scan | [ ] | |
| C7 | Cron alle 5 Min | [x] | `/etc/cron.d/nextcloud-cloud-ganz-om` | [ ] | |
| C8 | 24–48 h beobachten (Logs, freier Platz `/mnt/data`) | [ ] | |

### D — Aufräumen / Rollback-Fähigkeit

| # | Schritt | Status | Hinweis |
|---|---------|--------|---------|
| D1 | All-Inkl NC Wartung lassen bis C8 | [~] | Quelle weiter `maintenance=true` | [ ] | Nicht sofort löschen |
| D2 | Staging behalten ≥ 7 Tage | [~] | `…/20261204T192629Z/` + ältere Truncated/Stalled | [ ] | |
| D3 | DNS bleibt GEX | [x] | bereits gedreht | [ ] | nur wenn GEX hapert **und** All-Inkl noch steht |
| D4 | Docs/Domainliste: Host = GEX notieren | [ ] | [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md) |
| D5 | Optional Update 34.0.6 — **nach** C5 | [ ] | Major 35 eigener Schritt |

---

## 3. `config.php` — Pflichtfelder nach Restore

Aus All-Inkl-Backup anpassen (keine Secrets committen):

| Key | Soll |
|-----|------|
| `datadirectory` | `/mnt/data/nextcloud/cloud.ganz-om.de/data` |
| `dbtype` | `mysql` |
| `dbname` / `dbuser` / `dbpassword` / `dbhost` | aus `/root/nextcloud-cloud.ganz-om.de.db.secret` · host `localhost` |
| `trusted_domains` | mind. `cloud.ganz-om.de` |
| `overwrite.cli.url` | `https://cloud.ganz-om.de` |
| `overwriteprotocol` | `https` |
| `maintenance` | erst `true`, nach Smoke `false` |

**Cache (vorbereitet):** Snippet auf dem Server `/root/nextcloud-redis.config.php.snippet` in `$CONFIG` mergen:

| Key | Wert |
|-----|------|
| `memcache.local` | `\OC\Memcache\APCu` |
| `memcache.distributed` / `memcache.locking` | `\OC\Memcache\Redis` |
| `redis.host` | `/run/redis/redis-server.sock` |
| `redis.port` | `0` |
| `redis.password` | aus `/root/nextcloud-cloud.ganz-om.de.redis.secret` |

CLI-Smoke Redis (ohne Secrets ausgeben):

```bash
sudo systemctl is-active redis-server
sudo -u www-data redis-cli -s /run/redis/redis-server.sock -a "$(sudo awk -F= '/^redis_pass=/{print $2}' /root/nextcloud-cloud.ganz-om.de.redis.secret)" --no-auth-warning ping
```

CLI-Smoke Nextcloud (als `www-data`):

```bash
sudo -u www-data php /var/www/cloud.ganz-om.de/occ status
sudo -u www-data php /var/www/cloud.ganz-om.de/occ maintenance:mode --off
```

Umzugssperre öffnen:

```bash
# Snippet: nur Kommentare, kein "return 503;"
sudo nginx -t && sudo systemctl reload nginx
```

---

## 4. Clients

| Client | Erwartung |
|--------|-----------|
| Desktop / Handy Nextcloud-App | Server-URL bleibt `https://cloud.ganz-om.de` — **kein** Neu-Setup, wenn TLS+Login OK |
| Neu verbinden | nur bei URL-Wechsel, kaputtem App-Passwort oder Zertifikat-Ablehnung während Holding |

---

## 5. Rollback (kurz)

1. Snippet wieder `return 503` **oder** A-Record `cloud.ganz-om.de` → `85.13.168.110`
2. All-Inkl: `occ maintenance:mode --off` wenn Nutzer wieder dort sollen
3. GEX-Instanz nicht löschen, bis Ursache klar

---

## 6. Verweise

- Restore-Historie August 2026: [`CLOUD-NEXTCLOUD-RESTORE.md`](CLOUD-NEXTCLOUD-RESTORE.md)
- CRM-Cutover (Nextcloud **außerhalb**): [`PB3A-CUTOVER-CHECKLISTE.md`](PB3A-CUTOVER-CHECKLISTE.md)
- Platten GEX: [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md)

---

## 7. Post-Go-Live Fixes (2026-12-04 Abend)

Ursache vieler Overview-/Log-Meldungen nach Cutover (+ Upgrade auf **35.0.3**):

| Fix | Maßnahme |
|-----|----------|
| `.mjs` als `application/octet-stream` | nginx `types { text/javascript js mjs; … }` in Static-Location |
| Security-Header-Warnungen | HSTS + X-Content-Type-Options / Frame / Robots / Referrer / Permitted-Cross-Domain |
| Log-Spam `clamscan` fehlt | zuerst App disabled · **2026-12-04 Abend:** ClamAV 1.5.4 + `clamav-daemon` installiert · App wieder **enabled** (`av_mode=socket`, `/var/run/clamav/clamd.ctl`, max 256 MiB, Aktion `onlylog`) |
| App inkompatibel NC35 | `markdownreadme` disabled |
| Fehlende Indizes | `occ db:add-missing-indices` |
| Redis Sock | `redis.port=0` (bereits) |
| Alte Log-Zähler | `nextcloud.log` rotiert |

**Offen / bewusst später:** MetaVox ohne Team-Folders · OCRmyPDF. **ClamAV ✅** · **MariaDB-Tuning ✅** · **Whiteboard-WebSocket ✅** (`/etc/mysql/mariadb.conf.d/99-gex-shared-tuning.cnf`: Buffer-Pool 4 G, Log 256 M, tmp 64 M, slow log, READ-COMMITTED — shared Host, nicht 60 % RAM).

---

## 8. MariaDB shared tuning (2026-12-04)

Datei: `/etc/mysql/mariadb.conf.d/99-gex-shared-tuning.cnf`

| Setting | Wert | Begründung |
|---------|------|------------|
| `innodb_buffer_pool_size` | **4G** | Alle DBs ~1,2 GiB Daten; Host shared (PHP/ClamAV/Redis) — nicht 60 % von 62 GiB |
| `innodb_log_file_size` | **256M** | Schreibdurchsatz; MariaDB 11.8 Ubuntu ohne `innodb_redo_log_capacity` |
| `tmp_table_size` / `max_heap_table_size` | **64M** | weniger Temp-Tables auf Disk |
| `max_connections` | **200** | Peak war niedrig (~5) |
| `max_allowed_packet` | **64M** | größere Packets |
| `slow_query_log` / `long_query_time` | ON / **2** | Beobachtung |
| `transaction_isolation` | **READ-COMMITTED** | NC/CRM |

Hinweis: Serverinfo-Advisor nutzt teils Lifetime-Counter (Aborted/Replica) — nach Tuning können Warnungen in der UI noch kurz nachziehen.

---

## 9. Whiteboard WebSocket (2026-12-04)

Ohne Collab-Server speichert die App Änderungen **nicht** in Nextcloud (nur Browser-Local). Daher Docker + nginx:

| Was | Wert |
|-----|------|
| Compose | `/opt/nextcloud-whiteboard/docker-compose.yml` |
| Image | `ghcr.io/nextcloud-releases/whiteboard:stable` |
| Bind | `127.0.0.1:3002` · Recording aus |
| nginx | `location /whiteboard/` → Proxy + WebSocket-Upgrade |
| App | `collabBackendUrl=https://cloud.ganz-om.de/whiteboard` · JWT in App + `/opt/nextcloud-whiteboard/jwt_secret` |

Setup-Check: **✓** Whiteboard real-time collaboration. Browser-Admin-Test ggf. noch manuell.

