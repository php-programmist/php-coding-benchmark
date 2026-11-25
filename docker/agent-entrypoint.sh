#!/bin/sh
set -eu

mkdir -p "$HOME" "$PI_CODING_AGENT_DIR"

if [ -n "${PCB_MODELS_JSON:-}" ]; then
    printf '%s\n' "$PCB_MODELS_JSON" > "$PI_CODING_AGENT_DIR/models.json"
fi

exec "$@"
