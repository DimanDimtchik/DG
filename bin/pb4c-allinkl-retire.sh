#!/bin/bash
# PB4c: All-Inkl CRM Cutover-Hosts read-only (503) + Marker + Cron off.
# Run ON All-Inkl (w0217246), e.g.:
#   ssh allinkl-ganzom 'bash -s' < bin/pb4c-allinkl-retire.sh
# Does NOT delete docroots/DBs. Does NOT touch IQ / shop / license-server L10.
set -euo pipefail

ROOT="${CRM_ROOT:-/www/htdocs/w0217246}"
DATE_UTC="$(date -u +%Y-%m-%dT%H:%MZ)"
HOSTS=(
  ganz-om.de
  dg.ganz-om.de
  ganz-soft.de
  dg.ganz-soft.de
  kontur-cosmetics.de
)

retire_one() {
  local host="$1"
  local dir="$ROOT/$host"
  echo "=== PB4c retire: $host ==="
  if [ ! -d "$dir" ]; then
    echo "SKIP: missing $dir"
    return
  fi

  # Marker (idempotent)
  cat > "$dir/PB4C-RETIRED.txt" <<EOF
PB4c retired $DATE_UTC
Live CRM: GEX45 Shared Core (DNS A → GEX).
This All-Inkl tree is orphaned for rollback only — do not sync, do not use as live.
Plan: docs/PB4C-ABSCHALTPLAN.md
EOF
  echo "OK marker"

  # Cron token off
  if [ -f "$dir/config/cron.local.php" ]; then
    mv -f "$dir/config/cron.local.php" "$dir/config/cron.local.php.pb4c-off"
    echo "OK cron → cron.local.php.pb4c-off"
  else
    echo "OK cron already absent"
  fi

  # .htaccess: backup once, then force 503 first in rewrite block
  local ht="$dir/.htaccess"
  if [ ! -f "$ht" ]; then
    echo "WARN: no .htaccess — writing minimal 503 block"
    cat > "$ht" <<'EOF'
# PB4c: All-Inkl orphan after GEX cutover
<IfModule mod_rewrite.c>
  RewriteEngine On
  RewriteRule ^ - [R=503,L]
</IfModule>
ErrorDocument 503 "CRM auf GEX (PB4c). All-Inkl-Kopie gesperrt."
EOF
    echo "OK .htaccess created"
    return
  fi

  if [ ! -f "$ht.pb4c-bak" ]; then
    cp -a "$ht" "$ht.pb4c-bak"
    echo "OK .htaccess.pb4c-bak"
  else
    echo "OK .htaccess.pb4c-bak exists"
  fi

  if grep -q 'PB4c' "$ht" 2>/dev/null; then
    echo "OK .htaccess already PB4c"
  else
    # Restore from bak then inject, so re-runs stay clean if marker missing
    cp -a "$ht.pb4c-bak" "$ht"
    # Insert 503 rule immediately after "RewriteEngine On"
    awk '
      BEGIN { done=0 }
      {
        print
        if (!done && $0 ~ /^[[:space:]]*RewriteEngine[[:space:]]+On/) {
          print ""
          print "  # PB4c: All-Inkl orphan after GEX cutover — direct hits blocked"
          print "  RewriteRule ^ - [R=503,L]"
          done=1
        }
      }
      END {
        # ErrorDocument outside IfModule is fine; append if we injected
      }
    ' "$ht.pb4c-bak" > "$ht.tmp"
    # Ensure ErrorDocument once
    if ! grep -q 'ErrorDocument 503' "$ht.tmp"; then
      printf '\nErrorDocument 503 "CRM auf GEX (PB4c). All-Inkl-Kopie gesperrt."\n' >> "$ht.tmp"
    fi
    mv -f "$ht.tmp" "$ht"
    echo "OK .htaccess 503 injected"
  fi
}

echo "PB4c All-Inkl retire · ROOT=$ROOT · $DATE_UTC"
for h in "${HOSTS[@]}"; do
  retire_one "$h"
done
echo
echo "=== Markers ==="
ls -la "$ROOT"/*/PB4C-RETIRED.txt 2>/dev/null || true
echo "=== Cron off ==="
ls -la "$ROOT"/*/config/cron.local.php.pb4c-off 2>/dev/null || true
echo "DONE PB4c"
