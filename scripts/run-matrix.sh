#!/usr/bin/env bash
# Full matrix, strictly sequential: one agent run at a time, then grading.
# env: PCB_MODEL (required), PCB_CONFIG, PCB_TASKS, PCB_THINKINGS, PCB_RUNS, PCB_FORCE=1 to redo finished runs.
set -euo pipefail

REPO=$(cd "$(dirname "$0")/.." && pwd)
MODEL=${PCB_MODEL:?PCB_MODEL is required, e.g. PCB_MODEL=acme/gpt-5}
CONFIG=${PCB_CONFIG:-$(printf '%s' "$MODEL" | tr 'A-Z/.' 'a-z--')}
TASKS=${PCB_TASKS:-"T2 T3 T4"}
THINKINGS=${PCB_THINKINGS:-"off low medium high"}
RUNS=${PCB_RUNS:-3}
FORCE=${PCB_FORCE:-0}

agent_pending=()
grade_pending=()

for thinking in $THINKINGS; do
    for task in $TASKS; do
        for index in $(seq 1 "$RUNS"); do
            dir="$REPO/runs/models/$CONFIG-$thinking/$task-$index"

            if [ "$FORCE" = "1" ] || [ ! -f "$dir/app.tar.gz" ]; then
                agent_pending+=("$task $thinking $index")
            fi

            if [ "$FORCE" = "1" ] || [ ! -f "$dir/result.json" ]; then
                grade_pending+=("$task $thinking $index")
            fi
        done
    done
done

echo "agent phase: ${#agent_pending[@]} runs, sequential"
for line in "${agent_pending[@]}"; do
    read -r task thinking index <<< "$line"
    PCB_MODEL="$MODEL" PCB_CONFIG="$CONFIG-$thinking" \
        "$REPO/scripts/run-agent.sh" "$task" "$thinking" "$index"
done

echo "grading phase: ${#grade_pending[@]} runs, sequential"
for line in "${grade_pending[@]}"; do
    read -r task thinking index <<< "$line"
    PCB_MODEL="$MODEL" PCB_CONFIG="$CONFIG-$thinking" \
        "$REPO/scripts/grade-run.sh" "$task" "$thinking" "$index"
done

echo "matrix done"
