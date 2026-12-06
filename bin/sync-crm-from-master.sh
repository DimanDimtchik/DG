#!/bin/bash
# Sync CRM code FROM code-core (dg.ganz-soft.de) TO CRM instances.
# Preserves each instance's local config and storage.
# NEVER use --delete against the account root (would wipe sibling domains).
# Tenant folders at domain root (e.g. klarwin/) are user content — never delete.
#
# Scope (SC7a): ALL-INKL ONLY (KAS account w0217246, Full-Tree).
# GEX45 Shared Core: this script is OBSOLETE — deploy once to
#   /var/www/dg-crm/shared/ via bin/deploy-shared-core.sh; instances are
#   shells only (no N× rsync from a master tree). See docs/SHARED-CORE-REST-PLAN.md.
#
# PB4c (2026-12-06): All-Inkl CRM Cutover-Hosts retired (live on GEX).
# Full-Tree sync must not refresh orphan trees. See docs/PB4C-ABSCHALTPLAN.md.
set -euo pipefail

if [ "${DG_PB4C_FORCE_ALLINKL_SYNC:-}" != "1" ]; then
  echo "ABORT PB4c: All-Inkl CRM Full-Tree sync retired 2026-12-06."
  echo "Live = GEX45 Shared Core. Use bin/*-shared-core.sh (SC4b)."
  echo "Plan: docs/PB4C-ABSCHALTPLAN.md"
  echo "Emergency only: DG_PB4C_FORCE_ALLINKL_SYNC=1 (orphan trees, not live)."
  exit 1
fi

ROOT=/www/htdocs/w0217246
MASTER="$ROOT/dg.ganz-soft.de"

EXCLUDES=(
  --exclude 'config/database.local.php'
  --exclude 'config/app.local.php'
  --exclude 'config/users.php'
  --exclude 'config/license.php'
  --exclude 'config/mail.local.php'
  --exclude 'config/kas.local.php'
  --exclude 'config/cron.local.php'
  --exclude 'config/company.local.php'
  --exclude 'config/*.local.php'
  --exclude 'storage/'
  --exclude 'logs/'
  --exclude 'tmp-upload/'
  --exclude 'cursor-transfer/'
  --exclude '.git/'
  --exclude 'probe*.txt'
  --exclude '*.bak'
  --exclude 'www/'
  --exclude 'wp-backup-archive/'
  --exclude 'klarwin/'
  --exclude 'apps/'
  --exclude 'license-server/'
)

sync_to() {
  local target="$1"
  local label="$2"
  local use_delete="${3:-yes}"
  echo "=== Sync -> $label ($target) ==="
  if [ ! -d "$target" ]; then
    echo "SKIP: missing $target"
    return
  fi
  if [ ! -f "$MASTER/index.php" ] || [ ! -d "$MASTER/src" ]; then
    echo "ABORT: master CRM incomplete at $MASTER"
    exit 1
  fi
  mkdir -p "$target/config" "$target/storage" "$target/bin"
  local extra=()
  if [ "$use_delete" = "yes" ]; then
    extra=(--delete)
  fi
  rsync -a "${extra[@]}" \
    "${EXCLUDES[@]}" \
    "$MASTER/" "$target/"
  if [ ! -f "$target/index.php" ]; then
    echo "FAIL: index.php missing after sync to $label"
    exit 1
  fi
  echo "OK: $label"
}

echo "Master: $MASTER"
if [ ! -f "$MASTER/config/version.php" ]; then
  echo "ABORT: missing $MASTER/config/version.php — deploy master first"
  exit 1
fi
VER=$(php -r 'echo include $argv[1];' "$MASTER/config/version.php")
echo "version: $VER"

# Dev
sync_to "$ROOT/ganz-om.de" "ganz-om.de (Dev)" yes
# Firma Ganz OM
sync_to "$ROOT/dg.ganz-om.de" "dg.ganz-om.de (Firma Ganz OM)" yes
# Künftig GmbH — wie Kunde
sync_to "$ROOT/ganz-soft.de" "ganz-soft.de (Kunde/künftig GmbH)" yes
sync_to "$ROOT/kontur-cosmetics.de" "kontur-cosmetics.de" yes
# office.iqstrom.com liegt auf Account w01f1176 — eigener Sync, nicht hier.

# Cleanup accidental top-level copies from bad scp
rm -rf "$ROOT/Install" "$ROOT/Website" 2>/dev/null || true

echo
echo "=== Post-sync MD5 check (index.php) ==="
md5sum "$MASTER/index.php" "$ROOT/ganz-om.de/index.php" "$ROOT/dg.ganz-om.de/index.php" "$ROOT/ganz-soft.de/index.php" "$ROOT/kontur-cosmetics.de/index.php"
echo DONE
