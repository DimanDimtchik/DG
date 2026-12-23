#!/usr/bin/env bash
# Deploy DG CRM code → GEX45.  # pragma: allowlist secret
# Live:  master → /var/www/dg-crm/shared
# Dev:   dev    → /var/www/dg-crm/dev
# Parallel to All-Inkl deploy.bat / bin/deploy-via-rsync.sh — does NOT touch them.  # pragma: allowlist secret
#
# Usage:
#   bash bin/deploy-shared-core.sh                 # master → shared/  # pragma: allowlist secret
#   bash bin/deploy-shared-core.sh --dry-run       # rsync dry-run (no changes)  # pragma: allowlist secret
#   bash bin/deploy-shared-core.sh --dev           # dev → /var/www/dg-crm/dev/  # pragma: allowlist secret
#   bash bin/deploy-shared-core.sh --dev --dry-run  # pragma: allowlist secret
#
# Auth (Cloud Secrets or local key file):
#   Hetzner_user / Hetrzner_Host / Hetzner_Private_Key
#   or existing ~/.ssh/id_ed25519_hetzner_gex | id_ed25519_hetzner_agent
#
# Spec: docs/HILFE-REST-PLAN.md KG3 · docs/SHARED-CORE-REST-PLAN.md SC4b
# Until KG4 the Dev instance still reads shared/. This script only separates the upload targets.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

SHARED_PATH="/var/www/dg-crm/shared"
DEV_PATH="/var/www/dg-crm/dev"
DRY_RUN=false
DEV_UPLOAD=false

usage() {
  echo "deploy-shared-core: bash bin/deploy-shared-core.sh [--dev] [--dry-run]" >&2  # pragma: allowlist secret
}

for arg in "$@"; do
  case "$arg" in
    --dry-run) DRY_RUN=true ;;
    --dev) DEV_UPLOAD=true ;;
    -h|--help)
      usage
      exit 0
      ;;
    *)
      echo "deploy-shared-core: unknown argument: $arg" >&2  # pragma: allowlist secret
      usage
      exit 1
      ;;
  esac
done

if $DEV_UPLOAD; then
  REMOTE_PATH="$DEV_PATH"
  REQUIRED_BRANCH="dev"
  OTHER_PATH="$SHARED_PATH"
else
  REMOTE_PATH="$SHARED_PATH"
  REQUIRED_BRANCH="master"
  OTHER_PATH="$DEV_PATH"
fi

if $DEV_UPLOAD; then
  if [[ "$REMOTE_PATH" != "/var/www/dg-crm/dev" ]]; then
    echo "deploy-shared-core: dev upload target must be /var/www/dg-crm/dev." >&2  # pragma: allowlist secret
    exit 1
  fi
else
  if [[ "$REMOTE_PATH" != "/var/www/dg-crm/shared" ]]; then
    echo "deploy-shared-core: live upload target must be /var/www/dg-crm/shared." >&2  # pragma: allowlist secret
    exit 1
  fi
fi

if [[ "$REMOTE_PATH" == "$OTHER_PATH" ]]; then
  echo "deploy-shared-core: upload targets must stay separate." >&2  # pragma: allowlist secret
  exit 1
fi

require_upload_stand() {
  local want="$1"
  local branch head want_sha dirty

  if ! git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
    echo "deploy-shared-core: upload needs a git checkout." >&2  # pragma: allowlist secret
    exit 1
  fi

  branch="$(git rev-parse --abbrev-ref HEAD)"
  head="$(git rev-parse HEAD)"

  if git rev-parse --verify --quiet "refs/remotes/origin/${want}" >/dev/null; then
    want_sha="$(git rev-parse "origin/${want}")"
  elif git rev-parse --verify --quiet "refs/heads/${want}" >/dev/null; then
    want_sha="$(git rev-parse "${want}")"
  else
    echo "deploy-shared-core: branch ${want} is missing." >&2  # pragma: allowlist secret
    exit 1
  fi

  if [[ "$head" != "$want_sha" ]]; then
    echo "deploy-shared-core: refused. HEAD is not ${want} (${want_sha})." >&2  # pragma: allowlist secret
    echo "  Live upload writes master only to ${SHARED_PATH}/." >&2
    echo "  Dev upload writes dev only to ${DEV_PATH}/." >&2
    exit 1
  fi

  if [[ "$branch" != "HEAD" && "$branch" != "$want" ]]; then
    echo "deploy-shared-core: refused. Current branch is ${branch}, expected ${want}." >&2  # pragma: allowlist secret
    exit 1
  fi

  dirty="$(git status --porcelain)"
  if [[ -n "$dirty" ]]; then
    echo "deploy-shared-core: refused. Working tree is not clean." >&2  # pragma: allowlist secret
    exit 1
  fi
}

require_upload_stand "$REQUIRED_BRANCH"

USER_NAME="${Hetzner_user:-deploy}"  # pragma: allowlist secret
# Secret name has known typo Hetrzner_Host (CLOUD-AGENT-ACCESS §1b)
HOST_NAME="${Hetrzner_Host:-${Hetzner_Host:-2.29.242.28}}"

KEY_GEX="$HOME/.ssh/id_ed25519_hetzner_gex"
KEY_AGENT="$HOME/.ssh/id_ed25519_hetzner_agent"
KEY_FILE=""

materialize_key_from_secret() {
  local dest="$1"
  local raw="${Hetzner_Private_Key:-}"
  if [[ -z "$raw" ]]; then
    return 1
  fi
  mkdir -p "$HOME/.ssh"
  chmod 700 "$HOME/.ssh"
  python3 - "$dest" <<'PY'
import os, re, sys
from pathlib import Path

raw = os.environ.get("Hetzner_Private_Key", "").strip().replace("\\n", "\n")
if not raw:
    sys.exit("missing Hetzner_Private_Key")
if raw.startswith("ssh-ed25519 ") or raw.startswith("ssh-rsa "):
    sys.exit("Hetzner_Private_Key looks like a PUBLIC key — need PRIVATE key PEM")
if "\n" not in raw:
    match = re.match(r"(-----BEGIN [^-]+-----)\s*(.+?)\s*(-----END [^-]+-----)$", raw)
    if not match:
        sys.exit("could not parse single-line SSH private key")
    begin, body, end = match.groups()
    body = re.sub(r"\s+", "", body)
    wrapped = "\n".join(body[i : i + 70] for i in range(0, len(body), 70))
    raw = f"{begin}\n{wrapped}\n{end}\n"
path = Path(sys.argv[1])
path.write_text(raw if raw.endswith("\n") else raw + "\n")
path.chmod(0o600)
PY
  chmod 600 "$dest"
}

if [[ -n "${Hetzner_Private_Key:-}" ]]; then
  materialize_key_from_secret "$KEY_GEX"
  KEY_FILE="$KEY_GEX"
elif [[ -f "$KEY_GEX" ]]; then
  KEY_FILE="$KEY_GEX"
elif [[ -f "$KEY_AGENT" ]]; then
  KEY_FILE="$KEY_AGENT"
else
  echo "deploy-shared-core: no Hetzner SSH key." >&2  # pragma: allowlist secret
  echo "  Set Hetzner_Private_Key (Cloud) or place id_ed25519_hetzner_gex / id_ed25519_hetzner_agent in ~/.ssh/" >&2
  echo "  See docs/CLOUD-AGENT-ACCESS.md §1b" >&2
  exit 1
fi

SSH_BASE=(ssh -a -x -i "$KEY_FILE" -o BatchMode=yes -o IdentitiesOnly=yes
  -o ConnectTimeout=30 -o StrictHostKeyChecking=accept-new)

echo "=== Shared Core upload → ${USER_NAME}@${HOST_NAME}:${REMOTE_PATH}/ ==="
echo "Stand: ${REQUIRED_BRANCH} · Key: $KEY_FILE · dry-run=$DRY_RUN · other tree untouched: ${OTHER_PATH}/"

# Auth probe. Live shared/ must already exist. Dev tree may be created on a real upload.
if $DEV_UPLOAD; then
  if $DRY_RUN; then
    "${SSH_BASE[@]}" "${USER_NAME}@${HOST_NAME}" 'echo SSH_OK' || {
      echo "deploy-shared-core: SSH missing." >&2  # pragma: allowlist secret
      exit 1
    }
  else
    "${SSH_BASE[@]}" "${USER_NAME}@${HOST_NAME}" "mkdir -p '${DEV_PATH}' && test -d '${DEV_PATH}' && echo SSH_OK" || {
      echo "deploy-shared-core: SSH or remote dev/ missing." >&2  # pragma: allowlist secret
      exit 1
    }
  fi
else
  "${SSH_BASE[@]}" "${USER_NAME}@${HOST_NAME}" 'test -d /var/www/dg-crm/shared && echo SSH_OK' || {
    echo "deploy-shared-core: SSH or remote shared/ missing." >&2  # pragma: allowlist secret
    exit 1
  }
fi

# Minify (same as All-Inkl deploy; offline stub untouched)  # pragma: allowlist secret
if [[ -f "$ROOT/bin/minify-dg-css.sh" ]]; then
  bash "$ROOT/bin/minify-dg-css.sh" || echo "deploy-shared-core: minify skipped/failed (continue)" >&2  # pragma: allowlist secret
fi

RSYNC_EXCLUDES=(
  --exclude 'config/*.local.php'
  --exclude 'config/database.local.php'
  --exclude 'config/app.local.php'
  --exclude 'config/users.php'
  --exclude 'config/license.php'
  --exclude 'config/mail.local.php'
  --exclude 'config/kas.local.php'
  --exclude 'config/cron.local.php'
  --exclude 'config/company.local.php'
  --exclude 'storage/'
  --exclude 'logs/'
  --exclude 'tmp-upload/'
  --exclude '.git/'
  --exclude 'cursor-transfer/'
  --exclude 'klarwin/'
  --exclude 'shop/'
  --exclude 'apps/'
  --exclude 'license-server/'
  --exclude 'probe*.txt'
  --exclude '*.bak'
  --exclude 'instances/'
  --exclude 'node_modules/'
  --exclude 'docs/'
  --exclude 'tests/'
  --exclude '.cursor/'
  --exclude 'agent-transcripts/'
)

RSYNC_SSH="ssh -a -x -i ${KEY_FILE} -o BatchMode=yes -o IdentitiesOnly=yes -o ConnectTimeout=30 -o StrictHostKeyChecking=accept-new"

if command -v rsync >/dev/null 2>&1; then
  RSYNC_FLAGS=(-az --delete)
  if $DRY_RUN; then
    RSYNC_FLAGS+=(--dry-run --itemize-changes)
  fi
  echo "=== rsync → ${REMOTE_PATH}/ ==="
  rsync "${RSYNC_FLAGS[@]}" \
    "${RSYNC_EXCLUDES[@]}" \
    -e "$RSYNC_SSH" \
    "$ROOT/" "${USER_NAME}@${HOST_NAME}:${REMOTE_PATH}/"
else
  if $DRY_RUN; then
    echo "deploy-shared-core: rsync missing — dry-run not available; would tar|scp core trees to ${REMOTE_PATH}/." >&2  # pragma: allowlist secret
    exit 0
  fi
  echo "=== tar|ssh fallback (no rsync) ==="
  # Core trees only — mirrors PB2b probe; never Locals/Storage
  # deploy/shared-core: nginx/public-install Vorlagen für GEX-Provision (NP4/NP5/NP9)  # pragma: allowlist secret
  tar -czf - \
    --exclude='config/*.local.php' \
    --exclude='config/users.php' \
    --exclude='config/license.php' \
    index.php bootstrap.php .htaccess cron.php composer.json composer.lock \
    assets config src views database bin downloads vendor deploy/shared-core 2>/dev/null \  # pragma: allowlist secret
    | "${SSH_BASE[@]}" "${USER_NAME}@${HOST_NAME}" \
      "mkdir -p '${REMOTE_PATH}' && tar -xzf - -C '${REMOTE_PATH}'"
fi

# Readable assets for FPM/nginx alias
if ! $DRY_RUN; then
  "${SSH_BASE[@]}" "${USER_NAME}@${HOST_NAME}" \
    "chmod -R a+rX '${REMOTE_PATH}/assets' '${REMOTE_PATH}/downloads' 2>/dev/null || true"
  # SC7b: code trees may never carry Full-Tree leftovers (storage/logs). rsync
  # --exclude protects them from --delete, so remove explicitly if recreated.
  "${SSH_BASE[@]}" "${USER_NAME}@${HOST_NAME}" \
    "rm -rf '${REMOTE_PATH}/storage' '${REMOTE_PATH}/logs' && echo SC7b_shared_clean_ok"
fi

echo
if $DRY_RUN; then
  echo "deploy-shared-core: dry-run complete (no remote changes) → ${REMOTE_PATH}/"  # pragma: allowlist secret
else
  echo "deploy-shared-core: OK → ${REMOTE_PATH}/"  # pragma: allowlist secret
  echo "All-Inkl pipeline unchanged. storage/logs stripped (SC7b). Other tree untouched: ${OTHER_PATH}/"
fi
