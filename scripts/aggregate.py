#!/usr/bin/env python3
"""Build runs/summary.json and runs/summary.md from per-run artifacts."""
import json
import os
import re
import statistics

REPO = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
RUNS = os.path.join(REPO, "runs", "models")
TASKS = ["T2", "T3", "T4"]


def run_indexes(config, task):
    directory = os.path.join(RUNS, config)

    if not os.path.isdir(directory):
        return []

    return sorted(
        int(name[len(task) + 1:])
        for name in os.listdir(directory)
        if re.fullmatch(rf"{task}-\d+", name)
        and os.path.isfile(os.path.join(directory, name, "result.json"))
    )


def median(values):
    return round(statistics.median(values), 4) if values else None


def load(config, task, index):
    directory = os.path.join(RUNS, config, f"{task}-{index}")
    result_path = os.path.join(directory, "result.json")
    meta_path = os.path.join(directory, "meta.json")

    if not os.path.isfile(result_path):
        return None

    result = json.load(open(result_path))
    meta = json.load(open(meta_path)) if os.path.isfile(meta_path) else {}

    return {
        "model": meta.get("model"),
        "score": result["score"],
        "raw": result["raw"],
        "C": result["C"],
        "T": result["T"],
        "M": result["M"],
        "D": result["D"],
        "H": result["H"],
        "S": result["S"],
        "R": result["R"],
        "failure_modes": result.get("failure_modes", []),
        "seconds": meta.get("seconds"),
        "tokens_in": meta.get("tokens_in"),
        "tokens_out": meta.get("tokens_out"),
        "tokens_reasoning": meta.get("tokens_reasoning"),
        "length_truncations": meta.get("length_truncations"),
        "tool_calls": meta.get("tool_calls"),
        "pi_exit_code": meta.get("pi_exit_code"),
    }


def summarize(runs):
    scores = [run["score"] for run in runs]
    seconds = [run["seconds"] for run in runs if run["seconds"]]
    tokens_in = [run["tokens_in"] for run in runs if run["tokens_in"]]
    tokens_out = [run["tokens_out"] for run in runs if run["tokens_out"]]
    tokens_reasoning = [run["tokens_reasoning"] for run in runs if run.get("tokens_reasoning") is not None]
    tool_calls = [run["tool_calls"] for run in runs if run["tool_calls"] is not None]
    score_median = median(scores)
    seconds_median = median(seconds)

    return {
        "runs": len(runs),
        "score": score_median,
        "score_min": round(min(scores), 4),
        "score_max": round(max(scores), 4),
        "scores": [round(score, 4) for score in scores],
        "raw": median([run["raw"] for run in runs]),
        "C": median([run["C"] for run in runs]),
        "T": median([run["T"] for run in runs]),
        "M": median([run["M"] for run in runs]),
        "D": median([run["D"] for run in runs]),
        "H": median([run["H"] for run in runs]),
        "S": median([run["S"] for run in runs]),
        "R": median([run["R"] for run in runs]),
        "seconds": seconds_median,
        "tokens_in": median(tokens_in),
        "tokens_out": median(tokens_out),
        "tokens_reasoning": median(tokens_reasoning) if tokens_reasoning else None,
        "length_truncations": sum(run.get("length_truncations") or 0 for run in runs),
        "tool_calls": median(tool_calls),
        "score_per_minute": round(score_median / (seconds_median / 60), 4) if score_median is not None and seconds_median else None,
        "failure_modes": sorted({mode for run in runs for mode in run["failure_modes"]}),
    }


def main():
    configs = sorted(
        name for name in os.listdir(RUNS)
        if os.path.isdir(os.path.join(RUNS, name))
    ) if os.path.isdir(RUNS) else []

    configs_data = {}

    for config in configs:
        tasks = {}
        models = []

        for task in TASKS:
            runs = [run for run in (load(config, task, index) for index in run_indexes(config, task)) if run is not None]
            models.extend(run["model"] for run in runs if run["model"])

            if runs:
                tasks[task] = summarize(runs)

        if not tasks:
            continue

        task_medians = [tasks[task]["score"] for task in TASKS if task in tasks]
        thinking = config.rsplit("-", 1)[-1]
        model = statistics.mode(models) if models else config.rsplit("-", 1)[0]
        configs_data[config] = {
            "model": model,
            "thinking": thinking,
            "tasks": tasks,
            "mean_of_task_medians": round(sum(task_medians) / len(task_medians), 4) if task_medians else None,
        }

    matrix_tasks = [task for task in TASKS if any(task in data["tasks"] for data in configs_data.values())]

    for data in configs_data.values():
        data["complete"] = all(task in data["tasks"] for task in matrix_tasks)

    summary = {
        "models": sorted({data["model"] for data in configs_data.values()}),
        "harness": "pi, tools read/bash/edit/write, no extensions/MCP/skills, app/AGENTS.md loaded automatically",
        "configs": configs_data,
    }

    json.dump(summary, open(os.path.join(REPO, "runs", "summary.json"), "w"), indent=2, ensure_ascii=False)
    open(os.path.join(REPO, "runs", "summary.json"), "a").write("\n")

    lines = [
        "# Results",
        "",
        "Models: {}, harness: pi (read/bash/edit/write, no extensions/MCP/skills).".format(
            ", ".join(f"`{model}`" for model in summary["models"])
        ),
        "Runs per task vary; each cell is the median over available runs, with min..max next to it.",
        "",
        f"| model | thinking | {' | '.join(table_tasks)} | mean of medians | time, min | tokens in/out | reasoning | tool calls | score/min |",
        "|---|---|" + "---|" * len(table_tasks) + "---|---|---|---|---|---|",
    ] if (table_tasks := [task for task in TASKS if any(task in data["tasks"] for data in summary["configs"].values())]) else ["# Results", "", "No runs yet."]

    if len(lines) > 3:
        for config, data in summary["configs"].items():
            cells = []
            seconds = []
            tokens_in = []
            tokens_out = []
            tokens_reasoning = []
            tool_calls = []
            per_minute = []

            for task in table_tasks:
                task_data = data["tasks"].get(task)

                if task_data is None:
                    cells.append("—")
                    continue

                cells.append(f"{task_data['score']:.3f} ({task_data['score_min']:.2f}..{task_data['score_max']:.2f})")

                if task_data["seconds"]:
                    seconds.append(task_data["seconds"])
                if task_data["tokens_in"]:
                    tokens_in.append(task_data["tokens_in"])
                if task_data["tokens_out"]:
                    tokens_out.append(task_data["tokens_out"])
                if task_data.get("tokens_reasoning") is not None:
                    tokens_reasoning.append(task_data["tokens_reasoning"])
                if task_data["tool_calls"] is not None:
                    tool_calls.append(task_data["tool_calls"])
                if task_data["score_per_minute"] is not None:
                    per_minute.append(task_data["score_per_minute"])

            mean_cell = f"{data['mean_of_task_medians']:.3f}" if data["mean_of_task_medians"] is not None else "—"
            lines.append(
                "| {} | {} | {} | {} | {} | {} | {} | {} | {} |".format(
                    data["model"],
                    data["thinking"],
                    " | ".join(cells),
                    mean_cell,
                    f"{median(seconds) / 60:.1f}" if seconds else "—",
                    f"{int(median(tokens_in))}/{int(median(tokens_out))}" if tokens_in else "—",
                    f"{int(median(tokens_reasoning))}" if tokens_reasoning else "—",
                    f"{int(median(tool_calls))}" if tool_calls else "—",
                    f"{median(per_minute):.3f}" if per_minute else "—",
                )
            )

        lines += [
            "",
            "## Components (medians over runs)",
            "",
            "| model | thinking | task | C | T | M | D | H | S | R | raw |",
            "|---|---|---|---|---|---|---|---|---|---|---|",
        ]

        for config, data in summary["configs"].items():
            for task in table_tasks:
                task_data = data["tasks"].get(task)

                if task_data is None:
                    continue

                lines.append(
                    "| {} | {} | {} | {:.2f} | {:.2f} | {:.2f} | {:.2f} | {:.2f} | {:.2f} | {} | {:.4f} |".format(
                        data["model"],
                        data["thinking"],
                        task,
                        task_data["C"],
                        task_data["T"],
                        task_data["M"],
                        task_data["D"],
                        task_data["H"],
                        task_data["S"],
                        task_data["R"],
                        task_data["raw"],
                    )
                )

    open(os.path.join(REPO, "runs", "summary.md"), "w").write("\n".join(lines) + "\n")
    print("\n".join(lines))


if __name__ == "__main__":
    main()
