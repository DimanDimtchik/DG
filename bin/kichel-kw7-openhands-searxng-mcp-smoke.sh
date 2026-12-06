#!/usr/bin/env bash
# KW7 — OpenHands + SearXNG-MCP Smoke (GEX, via SSH).
# Usage (Cloud Agent):
#   bash bin/cloud-agent-hetzner-ssh-setup.sh   # einmal / bei Bedarf
#   bash bin/kichel-kw7-openhands-searxng-mcp-smoke.sh
#
# Prüft: mcp-searxng-http Up · MCP tools/list · searxng_web_search → URL ·
# OpenHands mcp_config · kein search_api_key · Bind nur 127.0.0.1:8811.
# Kein Brave/Tavily · kein CRM-PHP · kein KW8.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

SSH_HOST="${KW7_SSH_HOST:-hetzner-gex45}"
FAILED=0

ok() { echo "OK  $*"; }
fail() { echo "FAIL $*"; FAILED=$((FAILED + 1)); }

if ! ssh -o BatchMode=yes -o ConnectTimeout=12 "$SSH_HOST" 'echo SSH_OK' >/tmp/kw7-ssh.txt 2>/tmp/kw7-ssh.err; then
  echo "KW7: SSH to ${SSH_HOST} failed. Run: bash bin/cloud-agent-hetzner-ssh-setup.sh" >&2
  cat /tmp/kw7-ssh.err >&2 || true
  exit 1
fi
grep -q SSH_OK /tmp/kw7-ssh.txt && ok "SSH ${SSH_HOST}" || fail "SSH marker"

REMOTE_OUT=$(ssh -o BatchMode=yes "$SSH_HOST" 'bash -s' <<'REMOTE'
set -euo pipefail
FAILED=0
ok() { echo "OK  $*"; }
fail() { echo "FAIL $*"; FAILED=$((FAILED + 1)); }

# --- Container ---
if docker ps --format '{{.Names}}' | grep -qx 'mcp-searxng-http'; then
  ok "container mcp-searxng-http running"
else
  fail "container mcp-searxng-http not running"
fi

IMG=$(docker inspect mcp-searxng-http --format '{{.Config.Image}}' 2>/dev/null || true)
case "$IMG" in
  *mcp-searxng*) ok "image mcp-searxng ($IMG)" ;;
  *) fail "unexpected image=$IMG" ;;
esac

ENVS=$(docker inspect mcp-searxng-http --format '{{range .Config.Env}}{{println .}}{{end}}' 2>/dev/null || true)
echo "$ENVS" | grep -q '^SEARXNG_URL=http://127.0.0.1:8080$' && ok "SEARXNG_URL localhost:8080" || fail "SEARXNG_URL"
echo "$ENVS" | grep -q '^MCP_HTTP_HOST=127.0.0.1$' && ok "MCP_HTTP_HOST=127.0.0.1" || fail "MCP_HTTP_HOST"
echo "$ENVS" | grep -q '^MCP_HTTP_PORT=8811$' && ok "MCP_HTTP_PORT=8811" || fail "MCP_HTTP_PORT"

# --- Bind / UFW ---
if ss -lnt | grep -q '127.0.0.1:8811'; then
  ok "listen 127.0.0.1:8811"
else
  fail "listen 127.0.0.1:8811 missing"
fi
if ss -lnt | grep -E '0\.0\.0\.0:8811|\[::\]:8811' >/dev/null; then
  fail "8811 publicly bound"
else
  ok "8811 not public-bound"
fi
if sudo ufw status 2>/dev/null | grep -E '\b8811\b' >/dev/null; then
  fail "UFW allows 8811"
else
  ok "UFW no 8811"
fi

# --- SearXNG JSON ---
SX_CODE=$(curl -sS -o /tmp/kw7-sx.json -w '%{http_code}' 'http://127.0.0.1:8080/search?q=Mindestlohn&format=json' || true)
if [[ "$SX_CODE" == "200" ]]; then
  SX_N=$(python3 -c 'import json; print(len(json.load(open("/tmp/kw7-sx.json")).get("results",[])))')
  if [[ "${SX_N:-0}" -ge 1 ]]; then
    ok "SearXNG JSON results=$SX_N"
  else
    fail "SearXNG JSON empty"
  fi
else
  fail "SearXNG HTTP $SX_CODE"
fi

# --- MCP initialize + tools/list + search ---
python3 - <<'PY'
import json, re, subprocess, sys, urllib.request

def post(payload: dict) -> tuple[int, str]:
    data = json.dumps(payload).encode()
    req = urllib.request.Request(
        "http://127.0.0.1:8811/mcp",
        data=data,
        headers={
            "Content-Type": "application/json",
            "Accept": "application/json, text/event-stream",
        },
        method="POST",
    )
    with urllib.request.urlopen(req, timeout=45) as resp:
        return resp.status, resp.read().decode("utf-8", "replace")

def parse_rpc(raw: str) -> dict:
    m = re.search(r"data:\s*(\{.*\})", raw, re.S)
    return json.loads(m.group(1) if m else raw)

failed = 0
def ok(msg): print("OK ", msg)
def fail(msg):
    global failed
    failed += 1
    print("FAIL", msg)

st, raw = post({
    "jsonrpc": "2.0",
    "id": 1,
    "method": "initialize",
    "params": {
        "protocolVersion": "2024-11-05",
        "capabilities": {},
        "clientInfo": {"name": "kw7-smoke", "version": "0"},
    },
})
if st != 200:
    fail(f"MCP initialize HTTP {st}")
    sys.exit(failed)
init = parse_rpc(raw)
name = ((init.get("result") or {}).get("serverInfo") or {}).get("name", "")
if "mcp-searxng" in name:
    ok(f"MCP initialize {name}")
else:
    fail(f"MCP serverInfo={name!r}")

# tools/list (stateless HTTP often needs no session)
st, raw = post({"jsonrpc": "2.0", "id": 2, "method": "tools/list"})
tools_rpc = parse_rpc(raw)
tools = ((tools_rpc.get("result") or {}).get("tools") or [])
names = [t.get("name") for t in tools if isinstance(t, dict)]
need = {"searxng_web_search", "web_url_read"}
if need.issubset(set(names)):
    ok(f"tools/list has {sorted(need)} (n={len(names)})")
else:
    fail(f"tools/list missing need; got={names}")

st, raw = post({
    "jsonrpc": "2.0",
    "id": 3,
    "method": "tools/call",
    "params": {
        "name": "searxng_web_search",
        "arguments": {"query": "BMAS Mindestlohn 2026", "count": 5},
    },
})
call = parse_rpc(raw)
if "error" in call:
    fail(f"search error {call['error']}")
else:
    content = ((call.get("result") or {}).get("content") or [])
    text = "\n".join(c.get("text", "") for c in content if isinstance(c, dict))
    if "http" in text.lower() and "bmas" in text.lower():
        ok("searxng_web_search returns BMAS URL text")
    elif "http" in text.lower():
        ok("searxng_web_search returns URL text")
    else:
        fail("searxng_web_search no URL in content")

sys.exit(failed)
PY
MCP_RC=$?
FAILED=$((FAILED + MCP_RC))

# --- OpenHands settings ---
SETTINGS="$HOME/.openhands/settings.json"
if [[ ! -f "$SETTINGS" ]]; then
  fail "missing $SETTINGS"
else
  python3 - <<'PY'
import json, sys
from pathlib import Path
p = Path.home() / ".openhands/settings.json"
d = json.loads(p.read_text())
failed = 0
def ok(m): print("OK ", m)
def fail(m):
    global failed
    failed += 1
    print("FAIL", m)

if d.get("search_api_key") not in (None, "", False):
    fail(f"search_api_key set ({d.get('search_api_key')!r}) — Brave/Tavily verboten")
else:
    ok("search_api_key empty")

mcp = ((d.get("agent_settings") or {}).get("mcp_config") or {})
servers = (mcp.get("mcpServers") or {})
sx = servers.get("searxng") or {}
url = str(sx.get("url") or "")
transport = str(sx.get("transport") or "")
if url.rstrip("/") == "http://127.0.0.1:8811/mcp" and transport == "http":
    ok("OpenHands mcp_config searxng → 127.0.0.1:8811/mcp http")
else:
    fail(f"mcp_config searxng unexpected url={url!r} transport={transport!r}")

suffix = ((d.get("agent_settings") or {}).get("agent_context") or {}).get("system_message_suffix") or ""
if "[DG-SEARXNG]" in suffix and "8811" in suffix:
    ok("system_message_suffix [DG-SEARXNG]")
else:
    fail("missing [DG-SEARXNG] suffix")

blob = json.dumps(d).lower()
for bad in ("brave", "tavily", "serpapi"):
    if bad in blob:
        fail(f"settings contain {bad}")
        break
else:
    ok("no Brave/Tavily/SerpAPI in settings.json")

sys.exit(failed)
PY
  SETTINGS_RC=$?
  FAILED=$((FAILED + SETTINGS_RC))
fi

echo "KW7_REMOTE_FAILED=$FAILED"
exit 0
REMOTE
)

echo "$REMOTE_OUT"
REMOTE_FAILED=$(echo "$REMOTE_OUT" | awk -F= '/^KW7_REMOTE_FAILED=/{print $2}' | tail -1)
REMOTE_FAILED=${REMOTE_FAILED:-1}
FAILED=$((FAILED + REMOTE_FAILED))

# Repo-side: Plan muss KW7 §4.15 + Smoke-Skript nennen (Abnahme Docs)
if grep -q '### 4.15 KW7' "$ROOT/docs/KICHEL-WEB-RECHERCHE-PLAN.md" \
  && grep -q 'kichel-kw7-openhands-searxng-mcp-smoke' "$ROOT/docs/KICHEL-WEB-RECHERCHE-PLAN.md"; then
  ok "plan documents KW7 §4.15 + smoke"
else
  fail "plan missing KW7 §4.15 / smoke"
fi
if grep -q 'KW7 ✅' "$ROOT/docs/CLOUD-AGENT-ACCESS.md" \
  && grep -q '127.0.0.1:8811' "$ROOT/docs/CLOUD-AGENT-ACCESS.md"; then
  ok "CLOUD-AGENT-ACCESS documents KW7"
else
  fail "CLOUD-AGENT-ACCESS missing KW7"
fi

echo
if [[ "$FAILED" -eq 0 ]]; then
  echo "KW7_OK OpenHands SearXNG-MCP smoke passed"
  exit 0
fi
echo "KW7_FAIL count=$FAILED" >&2
exit 1
