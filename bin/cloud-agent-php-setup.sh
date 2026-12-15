#!/usr/bin/env bash
# Install PHP CLI + extensions for Cursor Cloud Agent Selftests/Guards.
# Idempotent. Ubuntu packages (agent image) — not the production PHP 8.5 on GEX.
#
# Used from .cursor/environment.json (install). Safe to re-run.
set -euo pipefail

log() { echo "cloud-agent-php-setup: $*"; }

need_install=0
if ! command -v php >/dev/null 2>&1; then
  need_install=1
  log "php fehlt — installiere CLI + Extensions"
else
  # Mindestens die Extensions, die Selftests/Guards oft brauchen
  if ! php -m 2>/dev/null | grep -qi '^mbstring$'; then need_install=1; fi
  if ! php -m 2>/dev/null | grep -qi '^xml$'; then need_install=1; fi
  if ! php -m 2>/dev/null | grep -qi '^curl$'; then need_install=1; fi
  if ! php -m 2>/dev/null | grep -qi '^zip$'; then need_install=1; fi
  if ! php -m 2>/dev/null | grep -qi '^pdo_mysql$'; then need_install=1; fi
  if [[ "$need_install" -eq 0 ]]; then
    log "OK $(php -v | head -1)"
    exit 0
  fi
  log "PHP vorhanden, fehlende Extensions — nachinstalliere"
fi

export DEBIAN_FRONTEND=noninteractive
sudo apt-get update -qq
sudo apt-get install -y -qq \
  php-cli \
  php-mbstring \
  php-xml \
  php-curl \
  php-zip \
  php-sqlite3 \
  php-mysql

if ! command -v php >/dev/null 2>&1; then
  log "FAIL: php nach apt immer noch nicht im PATH"
  exit 1
fi

log "OK $(php -v | head -1)"
php -m | grep -Eic '^(mbstring|xml|curl|zip|pdo_mysql|sqlite3)$' >/dev/null \
  || log "WARN: erwartete Extensions unvollständig (php -m prüfen)"
exit 0
