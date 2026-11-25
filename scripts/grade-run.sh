#!/usr/bin/env bash
# Grade phase: two passes so the DB schema matches the code under test.
#   pass 1: agent migrations -> C, T, D, H, S, R
#   pass 2: gold migrations  -> M (mutants are gold-based)
# usage: grade-run.sh <T2|T3|T4> <off|low|medium|high> <run-index>
set -euo pipefail

TASK=${1:?task}
THINKING=${2:?thinking}
INDEX=${3:?run index}

REPO=$(cd "$(dirname "$0")/.." && pwd)
BASE_REF=$("$REPO/scripts/base-ref.sh" "$TASK")
BASE_BASELINE="$TASK-base"
CONFIG=${PCB_CONFIG:-$(printf '%s' "${PCB_MODEL:?PCB_MODEL is required}" | tr 'A-Z/.' 'a-z--')-$THINKING}
RUN_ID="$CONFIG-$TASK-$INDEX"
ARTIFACTS="$REPO/runs/models/$CONFIG/$TASK-$INDEX"

if [ ! -f "$ARTIFACTS/app.tar.gz" ]; then
    echo "missing snapshot: $ARTIFACTS/app.tar.gz" >&2
    exit 1
fi

compose() {
    docker compose -f "$REPO/docker-compose.yml" -f "$REPO/docker-compose.grader.yml" exec -T php "$@"
}

reset_app() {
    local ref=${1:-$BASE_REF}
    git -C "$REPO" checkout -q "$ref" -- app
    comm -23 \
        <(git -C "$REPO" ls-tree -r --name-only HEAD app | sort) \
        <(git -C "$REPO" ls-tree -r --name-only "$ref" app | sort) \
        | while IFS= read -r file; do rm -f "$REPO/$file"; done
    git -C "$REPO" clean -fdq app
    git -C "$REPO" reset -q HEAD -- app
}

reset_db() {
    compose php bin/console doctrine:database:drop --force --if-exists --no-interaction --env=test
    compose php bin/console doctrine:database:create --if-not-exists --no-interaction --env=test
    compose php bin/console doctrine:migrations:migrate --no-interaction --env=test
}

# tar over reset_app resurrects files the agent deleted: remove base files
# that are absent from the snapshot.
prune_deleted() {
    local manifest
    manifest=$(mktemp)
    tar -tzf "$ARTIFACTS/app.tar.gz" | sed 's|^\./||' | grep -v '/$' | sort > "$manifest"
    git -C "$REPO" ls-tree -r --name-only "$BASE_REF" -- app | sed 's|^app/||' | sort \
        | comm -23 - "$manifest" \
        | while IFS= read -r file; do rm -f "$REPO/app/$file"; done
    rm -f "$manifest"
}

grade() {
    local out=$1 report=$2 transcript=$3
    compose php /repo/grader/grade.php \
        --task="$TASK" \
        --assets=/repo \
        --out="$out" \
        --baseline="/repo/grader/baseline/$BASE_BASELINE.json" \
        --clean-ref="$BASE_REF" \
        --report="$report" \
        --transcript="$transcript"
}

reset_app
sudo rm -rf "$REPO/app/var/cache" "$REPO/app/var/log"
tar -xzf "$ARTIFACTS/app.tar.gz" -C "$REPO/app"
prune_deleted
compose php bin/console cache:warmup --env=dev >/dev/null 2>&1 || true
reset_db
grade "/repo/runs/models/$CONFIG/$TASK-$INDEX/result-a.json" \
    "/repo/runs/models/$CONFIG/$TASK-$INDEX/report.md" \
    "/repo/runs/models/$CONFIG/$TASK-$INDEX/transcript.jsonl"

reset_app
reset_app "gold/$TASK"
sudo rm -rf "$REPO/app/var/cache" "$REPO/app/var/log"
reset_db
reset_app
sudo rm -rf "$REPO/app/var/cache" "$REPO/app/var/log"
tar -xzf "$ARTIFACTS/app.tar.gz" -C "$REPO/app"
prune_deleted
compose php bin/console cache:warmup --env=dev >/dev/null 2>&1 || true
grade "/repo/runs/models/$CONFIG/$TASK-$INDEX/result-b.json" \
    "/repo/runs/models/$CONFIG/$TASK-$INDEX/report.md" \
    "/repo/runs/models/$CONFIG/$TASK-$INDEX/transcript.jsonl"

python3 - "$ARTIFACTS/result-a.json" "$ARTIFACTS/result-b.json" "$REPO/grader/baseline/$GRADE_TASK.json" "$ARTIFACTS/result.json" <<'PY'
import json, sys

a = json.load(open(sys.argv[1]))
b = json.load(open(sys.argv[2]))
normalization = json.load(open(sys.argv[3]))

a["M"] = b["M"]
a["details"]["mutants"] = b["details"].get("mutants", {"total": 0, "caught": 0})
a["details"]["mutant_results"] = b["details"].get("mutant_results", {})

raw = 0.40 * a["C"] + 0.15 * a["T"] + 0.20 * a["M"] + 0.15 * a["D"] + 0.05 * a["H"] + 0.05 * a["S"]
raw = round(raw, 4)
a["raw"] = raw

raw_noop = float(normalization["raw_noop"])
raw_gold = float(normalization["raw_gold"])
score = (raw - raw_noop) / (raw_gold - raw_noop) - 0.05 * a["R"]
a["score"] = round(score, 4)

json.dump(a, open(sys.argv[4], "w"), indent=2, ensure_ascii=False)
open(sys.argv[4], "a").write("\n")
PY

sudo chown -R "$(id -u):$(id -g)" "$REPO/app/var" "$ARTIFACTS"

reset_app
git -C "$REPO" clean -fdq app
rm -f "$ARTIFACTS/result-a.json" "$ARTIFACTS/result-b.json"

echo "graded: $RUN_ID"
