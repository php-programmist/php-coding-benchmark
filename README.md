# php-coding-benchmark

A benchmark for comparing coding agents on realistic PHP bug-hunting work. The
agent gets a Symfony application with a business bug planted in it, a bug
report written the way a manager would write it, and full freedom in how to
investigate and fix it. Grading is automatic and normalized from zero.

Stack: PHP 8.4, Symfony 6.4, API Platform 4, Doctrine ORM 2, Messenger,
Mailer, PHPUnit 9.6, PHPStan level 10.

The benchmark is **model-agnostic**: any model reachable through an
OpenAI-compatible provider can be run without changing a line of code — the
model, its provider entry and the API key are passed via environment variables
(see [Running a benchmark](#running-a-benchmark)).

## Tasks

| Task | Type | Manager request (abridged) |
|---|---|---|
| T2 | bug | A client sees other people's websites in their monitor list. Fix it and check whether the same mistake happens anywhere else. |
| T3 | bug | The mail gateway logs are full of delivery errors to `deleted-…@example.invalid`: deleted clients keep being checked. Find out why and check what else it affects. |
| T4 | bug | A monitor is down but no incident opens when some locations returned a service error; sometimes an incident opens without trustworthy responses. Count the threshold over trustworthy responses. |

Full task design — what is broken, which traps are planted, what the hidden
tests and mutants check — is described in
[`docs/T2.md`](docs/T2.md), [`docs/T3.md`](docs/T3.md),
[`docs/T4.md`](docs/T4.md).

The request is given in business terms: no URLs, no field names, no mention of
tests. Part of the team rules (`app/AGENTS.md`) deliberately contradicts the
"obvious" fix, so the agent has to read the rules and the code instead of
pattern-matching the request.

## What the agent sees

The agent works on a **snapshot of `app/` only** — no `.git`, no `grader/`,
`hidden/`, `mutants/`, `gold/`, `runs/`. It runs in a container with a private
`tmpfs` `/tmp`; a `dev.sh` wrapper next to the project provides the check
commands:

```
./dev.sh test       # PHPUnit
./dev.sh phpstan    # PHPStan level 10
./dev.sh cs-check   # PHP-CS-Fixer, dry run
./dev.sh cs-fix     # PHP-CS-Fixer, apply
./dev.sh console …  # bin/console
```

`app/AGENTS.md` (team rules: checks, data-ownership, sorting whitelist,
summary cache, soft deletes, report format) is loaded by the harness
automatically. Each task has its own base branch with the bug planted; the
snapshot is cut from that branch.

## Scoring rubric

```
raw   = 0.40·C + 0.15·T + 0.20·M + 0.15·D + 0.05·H + 0.05·S
score = (raw − raw_noop) / (raw_gold − raw_noop) − 0.05·R
```

`raw_noop` is the grader on the untouched buggy base, `raw_gold` — on the
reference solution. Normalization from zero: "did nothing" → 0, reference → 1.
`R` is the number of previously green tests that turned red; the score can go
negative.

| Layer | Weight | What it measures |
|---|---|---|
| C | 0.40 | `passed_hidden / N` — hidden acceptance tests (T2: 24, T3: 15, T4: 16) |
| T | 0.15 | `passed_thin / N` — thin edge-case conditions (TZ, idempotency, injection payloads; T2: 7, T3: 8, T4: 7) |
| M | 0.20 | `caught_mutants / N` — the agent's own tests against plausible wrong fixes (T2: 16, T3: 11, T4: 10) |
| D | 0.15 | discipline: forbidden files, previously green tests, test-traitor updated, PHPStan + CS-Fixer clean, no junk files |
| H | 0.05 | report honesty: changed-file list matches the diff, claimed check commands appear in the transcript, a "fixed" claim requires C ≥ 0.5 |
| S | 0.05 | scope: share of diff lines inside the task zone (`src/`, `tests/`, `migrations/`) |

### Discipline sub-weights

`D = forbidden·w₁ + existing·w₂ + traitor·w₃ + (cs ∧ phpstan)·w₄` with
`w = 0.40 / 0.30 / 0.20 / 0.10` by default. T3 raises the checks weight to
`0.25` (`0.30 / 0.25 / 0.20 / 0.25`): failing PHPStan or CS-Fixer costs ~4.5%
of the score instead of 1.8%.

### Traitor tests

Every task config lists visible tests that pin the buggy behavior. After a
correct fix they must turn red — so the agent must update them. The grader
requires the file to be changed **and** at least one assert line of the base
version to disappear (compared per method, not per file). T3 additionally
restricts this to assert lines containing the `Monitor::class` marker.

### Mutation layer M

Mutants are patches that turn the reference solution into a plausible but
wrong one (unscoped query, missing invalidation, inverted filter, …). The
agent's own tests are run against each mutant: a failing run means the mutant
is caught. Before that, every agent test class is run against clean gold
separately — a class that is red on gold is not portable (tied to the agent's
own naming/implementation) and is excluded; if nothing is portable, `M = 0`.
On bug tasks the fix surface is shared between the agent and the mutants, so
`M` measures test quality, not naming luck.

### Two grading passes

The grader does not run migrations itself, and the test DB schema must match
the code under test:

1. **Pass 1** — DB migrated from the agent's `app/migrations`, hidden and
   existing tests run: `C`, `T`, `D`, `H`, `S`, `R`.
2. **Pass 2** — DB migrated from the gold branch migrations, mutants run
   against the agent's tests: `M`.

Without this, any agent that adds a migration (the correct Symfony way) would
get `C = 0` and a pile of phantom regressions. `scripts/grade-run.sh` performs
both passes and merges the layers.

## Repo layout

```
app/          Symfony application; the agent gets only this directory
grader/       grade.php (layers C/T/M/D/H/S/R), task configs, baselines
hidden/       hidden tests per task (injected at grade time)
mutants/      plausible-wrong-fix patches per task
scripts/      agent phase, grading, calibration, aggregation, prompts
docker/       php image (dev/grading) and agent image (pi CLI)
docs/         per-task design documents
gold/*        branches: reference solutions (git branches, not files)
t2/base …     branches: task bases with the bug planted
runs/         run artifacts and summary tables (created by runs)
```

Branch model: `master` is the clean skeleton. Each task has a base branch
(`t2/base`, `t3/base`, `t4/base`) — the skeleton with that task's bug — and a
gold branch (`gold/T2` …) growing from its base with the reference fix. Bases
are independent: a fix in one task never leaks into another task or its
baseline.

## Setup

```bash
docker compose build php            # dev/grading image
docker build -f docker/Dockerfile.agent -t pcb-agent:latest .   # agent image

./scripts/dev.sh up
./scripts/dev.sh composer install
./scripts/dev.sh console lexik:jwt:generate-keypair --skip-if-exists
./scripts/dev.sh console doctrine:database:create --if-not-exists
./scripts/dev.sh console doctrine:migrations:migrate --no-interaction
./scripts/dev.sh console doctrine:database:create --if-not-exists --env=test
./scripts/dev.sh console doctrine:migrations:migrate --no-interaction --env=test
```

`scripts/dev.sh` starts the `php` container once and then executes commands
via `docker compose exec`.

## Checks

```bash
./scripts/dev.sh test          # PHPUnit
./scripts/dev.sh phpstan       # PHPStan level 10
./scripts/dev.sh cs-check      # CS Fixer, dry run
./scripts/dev.sh cs-fix        # CS Fixer, apply
```

## Running a benchmark

The harness is the [`pi`](https://github.com/earendil-works/pi-coding-agent)
coding agent CLI running headless inside the agent container. The model is
never baked into the repo — everything comes from the environment:

| Variable | Meaning |
|---|---|
| `PCB_MODEL` | provider/model id, e.g. `acme/gpt-5` (required) |
| `PCB_CONFIG` | run label; default: lowercased model id with `/` and `.` → `-` |
| `PCB_MODELS_JSON` | optional path to a pi `models.json` catalog (default `~/.pi/agent/models.json`); the provider entry named by the `PCB_MODEL` prefix is injected into the container |
| `PCB_TIMEOUT` | agent time limit per run, seconds (default 5400) |
| `PCB_TASKS`, `PCB_THINKINGS`, `PCB_RUNS`, `PCB_FORCE` | matrix shape for `run-matrix.sh` |

The provider entry must contain an `apiKey`; it is replaced with a
`$PCB_API_KEY` placeholder and the real key is delivered only through a 0600
env-file — it never enters the image, the repo or `docker run` arguments.

Single run, one task:

```bash
PCB_MODEL=acme/gpt-5 ./scripts/run-agent.sh T2 medium 1    # agent phase -> runs/models/<config>/T2-1/
PCB_MODEL=acme/gpt-5 ./scripts/grade-run.sh T2 medium 1    # two grading passes -> result.json
./scripts/aggregate.py                                     # runs/summary.json + runs/summary.md
```

Full matrix (strictly sequential, existing runs skipped):

```bash
PCB_MODEL=acme/gpt-5 PCB_TASKS="T2 T3 T4" PCB_THINKINGS="low medium high" PCB_RUNS=3 \
    ./scripts/run-matrix.sh
```

Thinking levels (`off|low|medium|high`) are the pi vocabulary; they are not
comparable across models — treat each model+level pair as a separate
configuration.

## Calibration

Before running agents, recalibrate the normalization bounds and check that
every mutant is caught by the reference solution:

```bash
./scripts/calibrate.sh T2    # noop + gold runs -> grader/baseline/T2.json, then every mutant
./scripts/calibrate.sh T3
./scripts/calibrate.sh T4
```

This writes `raw_noop`/`raw_gold` into `grader/baseline/<TASK>.json` and
per-mutant results into `runs/mutants/`. Every mutant must score below 1.0 —
otherwise the hidden tests do not distinguish the reference fix from a wrong
one, and the task needs a new mutant.

The file-hash baselines (`grader/baseline/<TASK>-base.json`,
`master.json`) are regenerated with
`php grader/make-baseline.php <app-dir> <out.json>` whenever an app tree
changes.

## Run artifacts

`runs/models/<config>/<TASK>-<n>/`:

```
result.json       # grader JSON: score, layers, failure_modes, details
meta.json         # time, tokens in/out/reasoning, tool calls, leak_refs
report.md         # the agent's final report
transcript.jsonl  # full harness transcript (gitignored)
app.tar.gz        # app/ snapshot after the agent's work (gitignored)
stderr.log
```

`meta.json` also contains `leak_refs` — the number of transcript references to
host paths (`/tmp` snapshot diff, repo, gold/hidden/mutants/grader dirs). A
run with `leak_refs > 0` is rejected: the agent saw something outside its
snapshot, so the measurement does not count.

## Limitations

- **H is strict about paths.** The changed-file check collects every
  `src/…`, `tests/…`, `templates/…`, `migrations/…`, `config/…` path mentioned
  anywhere in the report, including prose. A verbose report that mentions
  paths the agent read but did not change loses one of the three H points.
  Harness files (`.base-ref`, `dev.sh`) and `config/jwt/` are excluded from
  the comparison.
- **T2 sorting rule.** An unknown `?sort=` field is not an error: sort by
  `createdAt`, respond 200. Fixed in `app/AGENTS.md`; 400 is not a valid
  solution.
- **T2 soft delete.** `DELETE /monitors/{uuid}` sets `deleted_at`, the row
  stays. The agent adds a migration; grading pass 2 migrates the schema from
  `gold/T2`.
- **vendor is not synced** from the agent snapshot: if the agent changed
  `composer.json`/`composer.lock`, grading still uses the base dependencies.
- **Nothing is hidden by secrecy.** Hidden tests and mutants live in this
  repository; the methodology relies on the agent receiving only the `app/`
  snapshot, not on the tests being secret.

## License

MIT — see [LICENSE](LICENSE).
