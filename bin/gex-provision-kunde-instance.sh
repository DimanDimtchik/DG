#!/usr/bin/env bash
# DS6/NP4 — GEX Shared-Core Provision für Auto-Subdomain {id}.ganz-soft.de
#
#   bash bin/gex-provision-kunde-instance.sh --fqdn 42.ganz-soft.de
#   bash bin/gex-provision-kunde-instance.sh --fqdn 42.ganz-soft.de --apply
#   bash bin/gex-provision-kunde-instance.sh --fqdn 42.ganz-soft.de --apply --tls
#
# Default: Dry-Run (kein mkdir, kein nginx, kein certbot, kein MariaDB).
# Apply: Hülle + nginx + Auto-MariaDB/Locals (+ Storage-Rechte). Secrets nicht echoen.
# Spec: docs/KUNDE-SUBDOMAIN-REST-PLAN.md · NP4: docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md
# Kein Live ohne Freigabe. Kein KAS.
set -euo pipefail

FQDN=""
APPLY=0
TLS=0
CRM_ROOT="${DG_CRM_ROOT:-/var/www/dg-crm}"
SHARED_ROOT="${DG_SHARED_ROOT:-/var/www/dg-crm/shared}"
STORAGE_ROOT="${DG_STORAGE_ROOT:-/mnt/data/crm-storage}"
PHP_FPM="${DG_PHP_FPM:-unix:/run/php/php8.5-fpm.sock}"
NGINX_AVAILABLE="${DG_NGINX_AVAILABLE:-/etc/nginx/sites-available}"
NGINX_ENABLED="${DG_NGINX_ENABLED:-/etc/nginx/sites-enabled}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
NGINX_TPL="${REPO_ROOT}/deploy/shared-core/nginx-instance.conf.example"
PUBLIC_TPL="${REPO_ROOT}/deploy/shared-core/public-index.php.example"
INSTALL_TPL="$(dirname "$PUBLIC_TPL")/public-install.php.example"
PHP_BIN="${DG_PHP_BIN:-php}"

usage() {
  sed -n '2,14p' "$0" | sed 's/^# \?//'
  exit "${1:-0}"
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --fqdn) FQDN="${2:-}"; shift 2 ;;
    --apply) APPLY=1; shift ;;
    --tls) TLS=1; shift ;;
    --crm-root) CRM_ROOT="${2:-}"; shift 2 ;;
    --help|-h) usage 0 ;;
    *) echo "Unbekanntes Argument: $1" >&2; usage 1 ;;
  esac
done

FQDN="$(echo -n "$FQDN" | tr '[:upper:]' '[:lower:]' | sed -E 's#^https?://##; s#/.*##; s#\.$##')"
if [[ -z "$FQDN" ]]; then
  echo "Fehler: --fqdn erforderlich (z. B. 42.ganz-soft.de)" >&2
  usage 1
fi

# Nur numerisches Label.{domain} — Ops-Hosts / Apex nicht über dieses Skript
LABEL="${FQDN%%.*}"
if ! [[ "$LABEL" =~ ^[0-9]+$ ]]; then
  echo "Fehler: nur Auto-Subdomain {kdv_id}.{base} — Label '$LABEL' ist nicht numerisch." >&2
  exit 1
fi

INSTANCE_ROOT="${CRM_ROOT}/instances/${FQDN}"
STORAGE_PATH="${STORAGE_ROOT}/${FQDN}"
NGINX_AVAIL_FILE="${NGINX_AVAILABLE}/${FQDN}"
NGINX_EN_FILE="${NGINX_ENABLED}/${FQDN}"
DB_HINT="dg_$(echo -n "$FQDN" | tr '.-' '_' | tr '[:upper:]' '[:lower:]')"
CERTBOT_CMD="certbot --nginx -d ${FQDN}"

echo "=== DS6/NP4 GEX Provision ==="
echo "FQDN:            ${FQDN}"
echo "Instance:        ${INSTANCE_ROOT}"
echo "Storage:         ${STORAGE_PATH}"
echo "nginx available: ${NGINX_AVAIL_FILE}"
echo "DB/User:         ${DB_HINT}"
echo "Login:           https://${FQDN}/login"
echo "Install:         https://${FQDN}/install.php"
echo "Mode:            $([[ $APPLY -eq 1 ]] && echo APPLY || echo DRY-RUN)$([[ $TLS -eq 1 ]] && echo ' +TLS' || true)"
echo

if [[ ! -f "$NGINX_TPL" ]]; then
  echo "Fehler: nginx-Vorlage fehlt: $NGINX_TPL" >&2
  exit 1
fi
if [[ ! -f "$PUBLIC_TPL" ]]; then
  echo "Fehler: public-index Stub fehlt: $PUBLIC_TPL" >&2
  exit 1
fi
if [[ ! -f "$INSTALL_TPL" ]]; then
  echo "Fehler: public-install Stub fehlt: $INSTALL_TPL" >&2
  exit 1
fi

render_nginx() {
  sed \
    -e "s|__FQDN__|${FQDN}|g" \
    -e "s|__INSTANCE_ROOT__|${INSTANCE_ROOT}|g" \
    -e "s|__SHARED_ROOT__|${SHARED_ROOT}|g" \
    -e "s|__PHP_FPM__|${PHP_FPM}|g" \
    "$NGINX_TPL"
}

if [[ $APPLY -eq 0 ]]; then
  echo "[dry-run] mkdir -p ${INSTANCE_ROOT}/{public,config,logs}"
  echo "[dry-run] mkdir -p ${STORAGE_PATH}"
  echo "[dry-run] cp public-index.php.example → ${INSTANCE_ROOT}/public/index.php"
  echo "[dry-run] cp public-install.php.example → ${INSTANCE_ROOT}/public/install.php"
  echo "[dry-run] ln -sfn ${STORAGE_PATH} ${INSTANCE_ROOT}/storage"
  echo "[dry-run] write ${NGINX_AVAIL_FILE}"
  echo "[dry-run] ln -sfn ${NGINX_AVAIL_FILE} ${NGINX_EN_FILE}"
  echo "[dry-run] nginx -t && systemctl reload nginx"
  echo "[dry-run] MariaDB: DB/User ${DB_HINT} + ${INSTANCE_ROOT}/config/database.local.php (+ Storage-Rechte) — Passwort nicht loggen"
  if [[ $TLS -eq 1 ]]; then
    echo "[dry-run] ${CERTBOT_CMD}"
  else
    echo "[dry-run] TLS übersprungen (ohne --tls) — später: ${CERTBOT_CMD}"
  fi
  echo
  echo "nginx-Vorschau (erste Zeilen):"
  render_nginx | head -n 20
  echo "…"
  echo "OK dry-run. Mit --apply auf GEX ausführen (TLS nur mit Freigabe + DNS)."
  exit 0
fi

# --- Apply (nur auf GEX mit Freigabe) ---
mkdir -p "${INSTANCE_ROOT}/public" "${INSTANCE_ROOT}/config" "${INSTANCE_ROOT}/logs"
mkdir -p "${STORAGE_PATH}"
if [[ ! -f "${INSTANCE_ROOT}/public/index.php" ]]; then
  cp "$PUBLIC_TPL" "${INSTANCE_ROOT}/public/index.php"
fi
if [[ ! -f "${INSTANCE_ROOT}/public/install.php" ]]; then
  cp "$INSTALL_TPL" "${INSTANCE_ROOT}/public/install.php"
fi
if [[ ! -e "${INSTANCE_ROOT}/storage" ]]; then
  ln -sfn "${STORAGE_PATH}" "${INSTANCE_ROOT}/storage"
fi

# nginx/sites-* und certbot brauchen root (deploy hat NOPASSWD auf GEX)
render_nginx | sudo -n tee "${NGINX_AVAIL_FILE}" >/dev/null
if [[ ! -e "${NGINX_EN_FILE}" ]]; then
  sudo -n ln -sfn "${NGINX_AVAIL_FILE}" "${NGINX_EN_FILE}"
fi

sudo -n nginx -t
sudo -n systemctl reload nginx

# NP4: MariaDB + Locals über PHP (Secrets nicht echoen).
# Socket-Root ohne Passwort braucht typisch root → sudo -n php (deploy NOPASSWD auf GEX).
export DG_CRM_ROOT="${CRM_ROOT}"
if ! sudo -n "${PHP_BIN}" "${REPO_ROOT}/bin/gex-provision-mariadb-apply.php" \
  --fqdn "${FQDN}" \
  --instance-root "${INSTANCE_ROOT}" \
  --storage-path "${STORAGE_PATH}" \
  --crm-root "${CRM_ROOT}"; then
  echo "Fehler: MariaDB/Locals-Apply fehlgeschlagen (Details ohne Passwort oben)." >&2
  exit 1
fi
# Locals/Hülle: php-fpm (www-data) muss config/ schreiben und Locals lesen können
sudo -n chown -R deploy:www-data "${INSTANCE_ROOT}/config" "${INSTANCE_ROOT}/logs" "${INSTANCE_ROOT}/public" 2>/dev/null || true
sudo -n chmod 2775 "${INSTANCE_ROOT}/config" "${INSTANCE_ROOT}/logs" 2>/dev/null || true
if [[ -f "${INSTANCE_ROOT}/config/database.local.php" ]]; then
  sudo -n chown deploy:www-data "${INSTANCE_ROOT}/config/database.local.php"
  sudo -n chmod 640 "${INSTANCE_ROOT}/config/database.local.php"
fi
sudo -n chown -R deploy:www-data "${STORAGE_PATH}" 2>/dev/null || true
sudo -n chmod -R g+rwX "${STORAGE_PATH}" 2>/dev/null || true

if [[ $TLS -eq 1 ]]; then
  sudo -n ${CERTBOT_CMD}
else
  echo "TLS nicht angefordert. Nach DNS: ${CERTBOT_CMD}"
fi

echo "OK apply: https://${FQDN}/login · Install: https://${FQDN}/install.php"
