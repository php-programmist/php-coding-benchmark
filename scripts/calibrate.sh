#!/usr/bin/env bash
# Re-run noop, gold and mutant calibration for one task.
# usage: calibrate.sh <T2|T3|T4>
set -euo pipefail

TASK=${1:?task}
REPO=$(cd "$(dirname "$0")/.." && pwd)
BOUNDS="$REPO/grader/baseline/$TASK.json"
BASE_REF=$("$REPO/scripts/base-ref.sh" "$TASK")
BASE_BASELINE="$TASK-base"

compose() {
    docker compose -f "$REPO/docker-compose.yml" -f "$REPO/docker-compose.grader.yml" exec -T php "$@"
}

reset_app() {
    git -C "$REPO" checkout -q "$BASE_REF" -- app
    comm -23 \
        <(git -C "$REPO" ls-tree -r --name-only HEAD app | sort) \
        <(git -C "$REPO" ls-tree -r --name-only "$BASE_REF" app | sort) \
        | while IFS= read -r file; do rm -f "$REPO/$file"; done
    git -C "$REPO" clean -fdq app
    git -C "$REPO" reset -q HEAD -- app
    sudo rm -rf "$REPO/app/var/cache" "$REPO/app/var/log"
}

reset_db() {
    compose php bin/console doctrine:database:drop --force --if-exists --no-interaction --env=test
    compose php bin/console doctrine:database:create --if-not-exists --no-interaction --env=test
    compose php bin/console doctrine:migrations:migrate --no-interaction --env=test
}

warmup() {
    compose php bin/console cache:warmup --env=dev >/dev/null 2>&1 || true
}

grade() {
    local out=$1
    shift
    compose php /repo/grader/grade.php \
        --task="$TASK" \
        --assets=/repo \
        --out="$out" \
        --baseline="/repo/grader/baseline/$BASE_BASELINE.json" \
        --clean-ref="$BASE_REF" \
        "$@"
    sudo chown "$(id -u):$(id -g)" "$REPO${out#/repo}"
}

mkdir -p "$REPO/runs/mutants"

reset_app
reset_db
warmup
grade "/repo/runs/$TASK-noop.json"

reset_app
git -C "$REPO" checkout -q "gold/$TASK" -- app
reset_db
warmup
compose php /repo/grader/make-report.php /app "/repo/grader/baseline/$BASE_BASELINE.json" "/tmp/report-$TASK.md"
compose sh -c "printf 'vendor/bin/phpunit\\n' > /tmp/transcript-$TASK.txt"
grade "/repo/runs/$TASK-gold.json" --report="/tmp/report-$TASK.md" --transcript="/tmp/transcript-$TASK.txt"

python3 - "$REPO/runs/$TASK-noop.json" "$REPO/runs/$TASK-gold.json" "$BOUNDS" <<'PY'
import json, sys

bounds = {"raw_noop": json.load(open(sys.argv[1]))["raw"], "raw_gold": json.load(open(sys.argv[2]))["raw"]}
json.dump(bounds, open(sys.argv[3], "w"), indent=2)
open(sys.argv[3], "a").write("\n")
print(bounds)
PY

for patch in "$REPO/mutants/$TASK"/*.patch; do
    name=$(basename "$patch" .patch)
    reset_app
    patch -p1 -s -d "$REPO" < "$patch"
    reset_db
    warmup
    grade "/repo/runs/mutants/$TASK-$name.json"
done

reset_app
git -C "$REPO" clean -fdq app
sudo chown -R "$(id -u):$(id -g)" "$REPO/runs"

echo "calibrated: $TASK"
