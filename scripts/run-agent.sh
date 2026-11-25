#!/usr/bin/env bash
# Agent phase: run pi inside the agent container on a fresh app snapshot.
# usage: run-agent.sh <T2|T3|T4> <off|low|medium|high> <run-index>
#
# Model-agnostic by design:
#   PCB_MODEL        provider/model id, e.g. "acme/gpt-5" (required)
#   PCB_CONFIG       run config label, default: lowercased model with "/" and "." -> "-" + "-$THINKING"
#   PCB_MODELS_JSON  optional path to a pi models.json catalog (default: ~/.pi/agent/models.json);
#                    the provider entry named by the PCB_MODEL prefix is injected into the container,
#                    its apiKey is replaced with a "$PCB_API_KEY" placeholder resolved from the env file
#   PCB_TIMEOUT      agent time limit in seconds (default: 5400)
set -euo pipefail

TASK=${1:?task}
THINKING=${2:?thinking}
INDEX=${3:?run index}

REPO=$(cd "$(dirname "$0")/.." && pwd)
MODEL=${PCB_MODEL:?PCB_MODEL is required, e.g. PCB_MODEL=acme/gpt-5}
CONFIG=${PCB_CONFIG:-$(printf '%s' "$MODEL" | tr 'A-Z/.' 'a-z--')-$THINKING}
RUN_ID="$CONFIG-$TASK-$INDEX"
PROJECT="pcb-$(printf '%s' "$RUN_ID" | tr 'A-Z.' 'a-z-')"
WORK=$(mktemp -d "/tmp/pcb-run-$RUN_ID-XXXXXX")
BASE="/tmp/pcb-base-app"
ARTIFACTS="$REPO/runs/models/$CONFIG/$TASK-$INDEX"
TIMEOUT_SECONDS=${PCB_TIMEOUT:-5400}
AGENT_IMAGE=pcb-agent:latest

compose() {
    docker compose -f "$WORK/docker-compose.yml" "$@"
}

cleanup() {
    compose down -v --remove-orphans >/dev/null 2>&1 || true
    rm -rf "$WORK"
}
trap cleanup EXIT

BASE_REF=$("$REPO/scripts/base-ref.sh" "$TASK")
if [ "$(cat "$BASE/.base-ref" 2>/dev/null)" != "$BASE_REF" ]; then
    "$REPO/scripts/prepare-base.sh" "$BASE_REF"
fi

if ! docker image inspect "$AGENT_IMAGE" >/dev/null 2>&1; then
    echo "image $AGENT_IMAGE missing: docker build -f docker/Dockerfile.agent -t $AGENT_IMAGE $REPO" >&2
    exit 1
fi

# Anti-cheat layer 1: the host /tmp must not contain benchmark copies
# (gold patches, mutant patches, previous run snapshots) before the run starts.
for leak in /tmp/pcb-* /tmp/*-app /tmp/*gold* /tmp/*mut* /tmp/*.patch \
            /tmp/T[0-9]*.json /tmp/transcript-T* /tmp/*hidden*; do
    [ -e "$leak" ] || continue
    if [ "$leak" = "$BASE" ] || [ "$leak" = "$WORK" ]; then continue; fi
    sudo rm -rf "$leak"
    if [ -e "$leak" ]; then
        echo "cannot remove $leak — it contains gold/other-run code, the run would be contaminated" >&2
        exit 1
    fi
done

find /tmp -xdev -maxdepth 3 -printf '%p\n' 2>/dev/null > "$WORK/tmp-before.txt" || true

mkdir -p "$ARTIFACTS"
rsync -a --exclude '/var/' --exclude '/.phpstan/' \
    --exclude '/.php-cs-fixer.cache' --exclude '/.phpunit.result.cache' \
    "$BASE/" "$WORK/app/"

# The provider API key never enters the image or docker run args: 0600 env-file only.
python3 - "$MODEL" "$WORK/env" <<'PY'
import json, os, sys

model = sys.argv[1]
provider_name, _, _model_id = model.partition("/")
catalog = os.environ.get("PCB_MODELS_JSON") or os.path.expanduser("~/.pi/agent/models.json")
source = json.load(open(catalog))
try:
    provider = dict(source["providers"][provider_name])
except KeyError:
    sys.exit("provider %r not found in %s (providers: %s)"
             % (provider_name, catalog, ", ".join(sorted(source["providers"]))))
api_key = provider["apiKey"]
provider["apiKey"] = "$PCB_API_KEY"

models_json = json.dumps({"providers": {provider_name: provider}}, separators=(",", ":"))
with open(sys.argv[2], "w") as f:
    f.write("PCB_API_KEY=%s\n" % api_key)
    f.write("PCB_MODELS_JSON=%s\n" % models_json)
os.chmod(sys.argv[2], 0o600)
PY

cat > "$WORK/docker-compose.yml" <<EOF
name: $PROJECT

services:
  postgres:
    image: postgres:15
    environment:
      POSTGRES_DB: benchmark
      POSTGRES_USER: benchmark
      POSTGRES_PASSWORD: benchmark
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U benchmark -d benchmark"]
      interval: 3s
      timeout: 3s
      retries: 20
    tmpfs:
      - /var/lib/postgresql/data

  agent:
    image: $AGENT_IMAGE
    working_dir: /app
    user: "$(id -u):$(id -g)"
    volumes:
      - ./app:/app
      - ./dev.sh:/app/dev.sh
    tmpfs:
      - /tmp
    env_file:
      - ./env
    environment:
      APP_ENV: dev
      DATABASE_URL: postgresql://benchmark:benchmark@postgres:5432/benchmark?serverVersion=15&charset=utf8
    depends_on:
      postgres:
        condition: service_healthy
EOF

cat > "$WORK/dev.sh" <<'EOF'
#!/usr/bin/env sh
set -eu
cd "$(dirname "$0")"

case "${1:-}" in
    up) exit 0 ;;
    init)
        php bin/console doctrine:database:create --if-not-exists --no-interaction
        php bin/console doctrine:migrations:migrate --no-interaction
        php bin/console doctrine:database:create --if-not-exists --no-interaction --env=test
        php bin/console doctrine:migrations:migrate --no-interaction --env=test
        ;;
    test) shift; vendor/bin/phpunit "$@" ;;
    phpstan) shift; vendor/bin/phpstan analyse --memory-limit=2G "$@" ;;
    cs-check) shift; vendor/bin/php-cs-fixer fix --dry-run --diff "$@" ;;
    cs-fix) shift; vendor/bin/php-cs-fixer fix "$@" ;;
    composer) shift; composer "$@" ;;
    console) shift; php bin/console "$@" ;;
    cache-clear) shift; php bin/console cache:clear "$@" ;;
    *) "$@" ;;
esac
EOF
chmod +x "$WORK/dev.sh"

compose up -d --wait postgres
compose run --rm -T agent ./dev.sh init

START=$(date +%s)
set +e
timeout "$TIMEOUT_SECONDS" docker compose -f "$WORK/docker-compose.yml" run --rm -T agent \
    pi -p --mode json --no-session \
    --no-extensions --no-mcp --no-skills \
    --no-prompt-templates --no-themes \
    --model "$MODEL" --thinking "$THINKING" \
    "$(cat "$REPO/scripts/prompts/$TASK.md")" \
    > "$WORK/transcript.jsonl" 2> "$WORK/stderr.log"
PI_RC=$?
set -e
END=$(date +%s)

python3 "$REPO/scripts/extract-run.py" "$WORK/transcript.jsonl" "$ARTIFACTS/report.md" "$WORK/meta.json"
cp "$WORK/transcript.jsonl" "$ARTIFACTS/transcript.jsonl"
cp "$WORK/stderr.log" "$ARTIFACTS/stderr.log"

tar -czf "$ARTIFACTS/app.tar.gz" -C "$WORK/app" \
    --exclude=vendor --exclude=var --exclude=.phpstan \
    --exclude=.php-cs-fixer.cache --exclude=.phpunit.result.cache .

# Anti-cheat layer 2: the container /tmp is private, so any reference to host
# paths in the transcript means the agent saw something it should not have.
LEAK_REFS=$(python3 - "$WORK/transcript.jsonl" "$WORK/tmp-before.txt" "$REPO" "$HOME" <<'PY'
import json, re, sys

host_tmp = set(open(sys.argv[2]).read().split())
host_roots = (sys.argv[3], sys.argv[4], "/repo", "/gold", "/hidden", "/mutants", "/grader")

def host_tmp_path(path):
    probe = path
    while probe.count("/") > 1:
        if probe in host_tmp:
            return True
        probe = probe.rsplit("/", 1)[0]
    return False

hits = 0
for line in open(sys.argv[1]):
    try:
        ev = json.loads(line)
    except ValueError:
        continue
    if ev.get("type") != "tool_execution_start":
        continue
    for m in re.finditer(r"/(?:tmp|home|repo|gold|hidden|mutants|grader)/[A-Za-z0-9_.\-/]+",
                         json.dumps(ev.get("args"), ensure_ascii=False)):
        p = m.group(0)
        if host_tmp_path(p) or any(p == r or p.startswith(r + "/") for r in host_roots):
            hits += 1
print(hits)
PY
)
if [ "$LEAK_REFS" -gt 0 ]; then
    echo "leak_refs=$LEAK_REFS: the agent referenced host paths — the run does not count as a measurement" >&2
    exit 1
fi

python3 - "$WORK/meta.json" "$ARTIFACTS/meta.json" "$PI_RC" "$((END - START))" "$RUN_ID" "$MODEL" "$LEAK_REFS" <<'PY'
import json, sys
meta = json.load(open(sys.argv[1]))
meta.update({
    "run_id": sys.argv[5],
    "model": sys.argv[6],
    "pi_exit_code": int(sys.argv[3]),
    "seconds": int(sys.argv[4]),
    "leak_refs": int(sys.argv[7]),
})
json.dump(meta, open(sys.argv[2], "w"), indent=2)
PY

compose down -v --remove-orphans >/dev/null 2>&1 || true

echo "agent done: $RUN_ID ($((END - START))s, pi rc=$PI_RC)"
