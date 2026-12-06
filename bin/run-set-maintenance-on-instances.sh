#!/bin/bash
# Wartungsmodus auf CRM-Instanzen setzen.
#   bash bin/run-set-maintenance-on-instances.sh --off
#   bash bin/run-set-maintenance-on-instances.sh --on
#
# PB4c: All-Inkl Cutover-Hosts sind Orphans (503). Live-Wartung = GEX Shared Core.
# Dieses Skript betrifft nur noch All-Inkl Full-Tree-Reste — nicht für Produktiv-GEX.
set -euo pipefail

ROOT="${CRM_ROOT:-/www/htdocs/w0217246}"
FLAG="${1:---off}"

if [ -f "$ROOT/ganz-om.de/PB4C-RETIRED.txt" ] && [ "${DG_PB4C_FORCE_ALLINKL_SYNC:-}" != "1" ]; then
  echo "WARN PB4c: All-Inkl CRM trees retired — Prefer GEX instance maintenance."
  echo "Continue only for orphan trees. Docs: docs/PB4C-ABSCHALTPLAN.md"
fi

run_one() {
  local dir="$1"
  local label="$2"
  if [ ! -f "$dir/index.php" ] || [ ! -f "$dir/bin/set-website-maintenance.php" ]; then
    echo "SKIP $label"
    return
  fi
  echo "=== $label ==="
  (cd "$dir" && php bin/set-website-maintenance.php "$FLAG")
  echo
}

echo "Flag: $FLAG"
run_one "$ROOT" "ganz-soft.de (Live-Root)"
run_one "$ROOT/dg.ganz-om.de" "dg.ganz-om.de (Master)"
run_one "$ROOT/kontur-cosmetics.de" "kontur-cosmetics.de"
echo "Fertig."
