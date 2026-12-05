#!/usr/bin/env bash
# Configure SSH for Hetzner GEX45 from Cursor Cloud Agent secrets.
# Required env (Cursor Dashboard → Cloud Agents → Secrets):
#   Hetzner_Private_Key  (unencrypted OpenSSH private key — not the .pub line)
#   Hetzner_user         (default: root)
#   Hetrzner_Host        (GEX IPv4; secret name has historical typo)
#
# Docs: docs/CLOUD-AGENT-ACCESS.md §1b
set -euo pipefail

USER_NAME="${Hetzner_user:-root}"
HOST_NAME="${Hetrzner_Host:-${Hetzner_Host:-}}"
KEY_RAW="${Hetzner_Private_Key:-}"

# Erwarteter Fingerprint = aktuelles Cloud-Secret / autorisierter Tablet-Key am GEX
# Comment: hetzner-gex45-cursor-agent-tablet-20261205 (Smoke 2026-12-05)
EXPECTED_FP="SHA256:G0wefx5t4ZU1BthTNKdx3K6MRi+lfpmNU9i7IMiuShI"
EXPECTED_COMMENT="hetzner-gex45-cursor-agent-tablet-20261205"

if [[ -z "$HOST_NAME" ]]; then
  echo "cloud-agent-hetzner-ssh-setup: Hetrzner_Host (or Hetzner_Host) is not set." >&2
  exit 1
fi

if [[ -z "$KEY_RAW" ]]; then
  echo "cloud-agent-hetzner-ssh-setup: Hetzner_Private_Key is not set." >&2
  echo "Add the PRIVATE key under https://cursor.com/dashboard/cloud-agents (Secrets)." >&2
  echo "Expected fingerprint: $EXPECTED_FP · Comment: $EXPECTED_COMMENT" >&2
  exit 1
fi

mkdir -p "$HOME/.ssh"
chmod 700 "$HOME/.ssh"

KEY_FILE="$HOME/.ssh/id_ed25519_hetzner_gex"
python3 - "$KEY_FILE" <<'PY'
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

key_path = Path(sys.argv[1])
key_path.write_text(raw if raw.endswith("\n") else raw + "\n")
key_path.chmod(0o600)
PY
chmod 600 "$KEY_FILE"

ACTUAL_FP="$(ssh-keygen -lf "$KEY_FILE" 2>/dev/null | awk '{print $2}')"
echo "cloud-agent-hetzner-ssh-setup: key fingerprint ${ACTUAL_FP:-unknown}"
if [[ -z "$ACTUAL_FP" ]]; then
  echo "cloud-agent-hetzner-ssh-setup: could not read key fingerprint." >&2
  exit 1
fi

if ! ssh-keygen -y -P '' -f "$KEY_FILE" >/dev/null 2>&1; then
  echo "cloud-agent-hetzner-ssh-setup: Hetzner_Private_Key is passphrase-protected." >&2
  echo "  Cloud Agents cannot unlock encrypted keys (BatchMode)." >&2
  echo "  Put the unencrypted private key for $EXPECTED_FP (Comment $EXPECTED_COMMENT)." >&2
  exit 1
fi

if [[ "$ACTUAL_FP" != "$EXPECTED_FP" ]]; then
  echo "cloud-agent-hetzner-ssh-setup: fingerprint mismatch — refusing SSH." >&2
  echo "  expected (Cloud/docs): $EXPECTED_FP · Comment $EXPECTED_COMMENT" >&2
  echo "  actual (Cursor Secret): $ACTUAL_FP" >&2
  echo "  Fix: replace Secret Hetzner_Private_Key with the matching PRIVATE key," >&2
  echo "  then start a new Cloud Agent. See docs/CLOUD-AGENT-ACCESS.md §1b." >&2
  exit 1
fi

MARKER="# cloud-agent-hetzner-ssh-setup"
CONFIG="$HOME/.ssh/config"
touch "$CONFIG"
chmod 600 "$CONFIG"
python3 - "$CONFIG" "$MARKER" "$HOST_NAME" "$USER_NAME" "$KEY_FILE" <<'PY'
from pathlib import Path
import re, sys
cfg_path, marker, host, user, key = sys.argv[1:6]
text = Path(cfg_path).read_text() if Path(cfg_path).exists() else ""
block = (
    f"{marker}\n"
    f"Host hetzner-gex45 gex45\n"
    f"  HostName {host}\n"
    f"  User {user}\n"
    f"  IdentityFile {key}\n"
    f"  IdentitiesOnly yes\n"
    f"  StrictHostKeyChecking accept-new\n"
)
text = re.sub(
    r"(?ms)^# cloud-agent-hetzner-ssh-setup\nHost hetzner-gex45[\s\S]*?(?=^# |\Z)",
    "",
    text,
)
text = re.sub(
    r"(?ms)^Host hetzner-gex45 gex45\n(?:^[ \t].*\n)*",
    "",
    text,
)
text = text.rstrip() + "\n\n" + block
Path(cfg_path).write_text(text if text.endswith("\n") else text + "\n")
PY

ssh -o BatchMode=yes -o ConnectTimeout=20 -o IdentitiesOnly=yes -i "$KEY_FILE" \
  -o StrictHostKeyChecking=accept-new \
  "${USER_NAME}@${HOST_NAME}" 'echo SSH_OK; whoami; hostname'
echo "cloud-agent-hetzner-ssh-setup: OK → ssh hetzner-gex45"
