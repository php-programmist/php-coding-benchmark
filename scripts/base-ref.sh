#!/usr/bin/env bash
# Print the base commit for a task (sha, not branch name: the /tmp/pcb-base-app
# cache must expire when the branch moves).
set -euo pipefail

REPO=$(cd "$(dirname "$0")/.." && pwd)

case "${1:?task}" in
    T2) BRANCH=t2/base ;;
    T3) BRANCH=t3/base ;;
    T4) BRANCH=t4/base ;;
    *) BRANCH=master ;;
esac

git -C "$REPO" rev-parse "$BRANCH"
