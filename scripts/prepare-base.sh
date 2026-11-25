#!/usr/bin/env bash
# Freeze a pristine app/ snapshot for the agent phase.
set -euo pipefail

REPO=$(cd "$(dirname "$0")/.." && pwd)
BASE="/tmp/pcb-base-app"
REF=${1:-master}

if [ ! -d "$REPO/app/vendor" ]; then
    echo "app/vendor missing" >&2
    exit 1
fi

rm -rf "$BASE"
mkdir -p "$BASE"
git -C "$REPO" archive "$REF" app | tar -x --strip-components=1 -C "$BASE"
rsync -a "$REPO/app/vendor/" "$BASE/vendor/"
printf '%s\n' "$REF" > "$BASE/.base-ref"

echo "base snapshot: $BASE ($REF)"
