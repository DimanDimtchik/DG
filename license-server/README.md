# License-Server — ausgelagert

Der Lizenzserver liegt **nicht** mehr in diesem CRM-Repo.

- **Lokal:** `C:\Users\User\Projekts\dg-license-server`
- **Remote:** https://github.com/DimanDimtchik/dg-license-server
- **Live:** https://license-server.ganz-soft.de (Host: **GEX45**, Cutover 2026-12-04)
- **Ops:** [`docs/LICENSE-SERVER-GEX-CUTOVER.md`](../docs/LICENSE-SERVER-GEX-CUTOVER.md)
- **CRM-Client:** `src/Security/LicenseGuard.php`, `src/Kdv/KdvLicenseClient.php`

Ausrollen nur in den Docroot der Subdomain auf GEX — **nicht** über `bin/sync-crm-from-master.sh`.
