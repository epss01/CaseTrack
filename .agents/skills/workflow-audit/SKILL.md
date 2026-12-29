---
name: workflow-audit
description: Use when the user asks to "audit my workflow", points at a directory, log, or task description to identify recurring deterministic work, or wants to convert repetitive manual agent steps into standalone scripts and register them in AGENTS.md.
---

# Workflow Audit

Turn repeating deterministic workflow steps into tested standalone scripts so future sessions spend tokens on judgment rather than mechanical repetition.

## Default scope

- Audit whatever directory, log, transcript, or task description the user points to.
- If the user says "audit my workflow" without specifying a target, default to:
  - the CaseTrack repository (`scripts/`, `deployment/`, `.codex/`, `.claude/hooks/`, `composer.json`, `package.json`, `docs/`, `tmp/`)
  - `C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack_Vault/CaseTrack-Vault/raw/sessions/`
- Treat `CaseTrack-Vault/wiki/` as read-only. Never modify any file in the companion vault unless the user explicitly asks to edit it.

## Step 1 — Inventory

1. Read the relevant code, scripts, logs, session notes, or task descriptions in scope.
2. Read `AGENTS.md`'s `## Available scripts` section plus existing project entry points (`composer.json`, `package.json`, `php artisan`, `deployment/`).
3. List every distinct step that repeats across tasks (parsing, formatting, verifying outputs, checking drift, calling APIs, transforming data, preparing fixtures, etc.).

## Step 2 — Classify and pause for approval

Classify each inventoried step into one of two buckets:

- **A (Deterministic):** same input produces the same output; no judgment needed.
- **B (Judgment):** requires interpretation, trade-offs, domain knowledge, or writing/design creativity.

Output this table:

| Step | Bucket | Frequency | Where it lives now | Recommendation |
|---|---|---|---|---|

Apply this filter before recommending a new script:

- Reuse existing `AGENTS.md` `Available scripts`, `composer`, `npm`, `artisan`, or `deployment/` commands instead of duplicating them.
- Recommend scripting only **A** steps that repeat meaningfully or prevent recurring multi-step mistakes. Mark trivial one-liners or rare steps as `Skip` with a short reason.

Below the table, list each proposed new script with:
- target path (`scripts/<name>` for reusable scripts, `tmp/<name>` for truly one-off scripts)
- runtime (`python`, `php`, or `pwsh`)
- CLI arguments and whether `--dry-run` applies

**STOP here.** Ask the user to approve, drop, or adjust the proposed scripts before writing any script or editing `AGENTS.md`.

## Step 3 — Script approved A-steps

For each approved A-step:

- **Location:**
  - Reusable scripts go in `scripts/`.
  - Truly one-off scripts go in gitignored `tmp/` (never `temp/`).
- **Runtime:**
  - Default to standalone Python using only the Python standard library (no third-party pip packages).
  - Use PHP 8.4 when checking Laravel/Eloquent/database state, or PowerShell (`pwsh`) for Windows launcher/shell glue, when clearly simpler than Python.
- **Script contract:**
  - Clear CLI arguments with `--help`.
  - Structured JSON or plain-text output to `stdout`; diagnostic errors to `stderr`.
  - Exit code `0` on success and `1` on failure.
  - Read credentials from environment variables only; never hardcode secrets or print credential values.
  - Require `--dry-run` on every mutating script (showing planned actions without modifying state). Pure read-only scripts may omit `--dry-run` or accept it as a no-op.
- **CaseTrack safety rules:**
  - Never print, log, or embed real case data, PII, or credentials.
  - Never write directly to `CaseTrack-Vault/wiki/`.
  - Never bypass Laravel migrations or transactional `AuditLog::record(...)` for application database mutations.
  - Follow the `AGENTS.md` Code comments rule (minimal present-tense comments only; no `TODO`/`FIXME`/agent-file references inside runtime code).
- **Smoke-test before wiring:**
  - Run `--help` and `--dry-run` (or a safe read-only/fixture invocation) on every new script and verify the exit code and output.

## Step 4 — Wire it up

1. Add every new reusable `scripts/...` entry to `AGENTS.md` under `## Available scripts` with a one-line description of what it does and how to invoke it. Do not register `tmp/` one-offs.
2. Verify script path integrity:

```text
php -d extension=php_sodium.dll vendor/bin/phpunit tests/Feature/ArchitectureInvariantsTest.php
```

## Step 5 — Report

End every completed audit with these three items:

1. **Steps scripted:** count and file paths (plus any A-steps reused from existing commands or intentionally skipped).
2. **Estimated token savings per run:** state as a clearly labeled rough range using `~4 chars/token`, and show the observable basis (for example, file reads, tool calls, or prompt turns avoided).
3. **Remaining B (judgment) steps:** what stayed manual and why.
