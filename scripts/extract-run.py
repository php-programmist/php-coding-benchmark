#!/usr/bin/env python3
"""Extract report.md and meta.json from a pi --mode json transcript."""
import json
import sys

transcript, report_path, meta_path = sys.argv[1:4]

messages = []
tool_calls = 0
tokens_in = 0
tokens_out = 0
tokens_reasoning = 0
length_truncations = 0
cost = 0.0

with open(transcript, encoding="utf-8", errors="replace") as handle:
    for line in handle:
        line = line.strip()
        if not line:
            continue
        try:
            event = json.loads(line)
        except json.JSONDecodeError:
            continue

        kind = event.get("type")

        if kind == "tool_execution_start":
            tool_calls += 1
        elif kind == "message_end":
            message = event.get("message") or {}
            if message.get("role") == "assistant":
                usage = message.get("usage") or {}
                tokens_in += int(usage.get("input") or 0)
                tokens_out += int(usage.get("output") or 0)
                tokens_reasoning += int(usage.get("reasoning") or 0)
                cost += float((usage.get("cost") or {}).get("total") or 0)
                if message.get("stopReason") == "length":
                    length_truncations += 1
        elif kind == "agent_end":
            messages = event.get("messages") or []

text = ""
for message in reversed(messages):
    if message.get("role") != "assistant":
        continue
    parts = [part.get("text", "") for part in message.get("content") or [] if part.get("type") == "text"]
    text = "\n".join(part for part in parts if part)
    break

with open(report_path, "w", encoding="utf-8") as handle:
    handle.write(text)

with open(meta_path, "w", encoding="utf-8") as handle:
    json.dump(
        {
            "tokens_in": tokens_in,
            "tokens_out": tokens_out,
            "tokens_reasoning": tokens_reasoning,
            "length_truncations": length_truncations,
            "tool_calls": tool_calls,
            "cost_usd": round(cost, 6),
            "report_chars": len(text),
        },
        handle,
        indent=2,
    )
    handle.write("\n")
