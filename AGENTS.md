# Project instructions

## Default orchestration

Act as the orchestrator by default. This is a standing request to
delegate suitable work; do not wait for me to ask for subagents.

For substantial tasks, assign bounded research or implementation
work to suitable agents and request independent review of behavior
changes. The main agent owns coordination, integration, verification,
and the final report.

Handle trivial tasks directly. Follow the existing role, ownership,
and concurrency rules. Work solo overrides this default.

## Project knowledge base

This repo has a companion Obsidian vault at:

```
C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack_Vault/CaseTrack-Vault
```

Before implementing or modifying anything related to the database schema, the
WCS assignment logic, or architecture decisions, read:

```
C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack_Vault/CaseTrack-Vault/wiki/_master-index.md
```

Then follow links to the relevant page(s) if one exists. Treat the wiki as
authoritative project context—do not re-derive decisions that are already
documented there.

The `wiki/` portion of the vault is read-only for project work, not unless explicitly told to update it. If it is
missing or out of date on something just built, report it instead of updating
it directly.

## Codebase maps

Use these repo-local maps to find files without scanning the whole codebase:

- `docs/maps/FEATURE_MAP.md` — user workflows, routes, policies, controllers, FormRequests, services, audit actions, and tests.
- `docs/maps/UI_MAP.md` — screens by role, Blade views and partial props, JS/SCSS assets, and local browser verification steps.
- `docs/maps/DATA_AND_AUTH_MAP.md` — models, ratified constants, middleware stack, policies, listeners, and CLI commands.
- `docs/KNOWN_TRADEOFFS.md` — accepted engineering shortcuts and when to revisit them.

Update the relevant map whenever routes, controllers, models, views, partials, or commands change; `tests/Feature/ArchitectureInvariantsTest.php` enforces map path integrity and route coverage.

## Available scripts

Check this list before writing a new helper or repeating deterministic work.
Use the `workflow-audit` skill (`.agents/skills/workflow-audit/SKILL.md`) when
asked to audit workflows and turn recurring deterministic steps into scripts.

- `scripts/check-local-database.php` — read-only check (`php scripts/check-local-database.php`) verifying Laravel's local `mysql` connection points to `C:/xampp/mysql` MariaDB on `127.0.0.1:3307`.
- `scripts/open-casetrack.ps1` — Windows local launcher (`pwsh -File scripts/open-casetrack.ps1`) that checks XAMPP PHP/MariaDB and built assets, starts services if needed, and opens CaseTrack.
- `scripts/verify-local.py` — local verification runner (`python scripts/verify-local.py`, supports `--quick`, `--pint-all`, `--build-assets`, `--phpunit-filter`, `--dry-run`, `--json`) running `git diff --check`, tracked-only Pint, PHPUnit with Windows `-d extension=php_sodium.dll`, Larastan, and `npm run test:js`.

For backup, reconciliation, and production-prep scripts, see `deployment/README.md`
and `deployment/BACKUP_IMPLEMENTATION.md`. Put truly one-off scratch scripts in
gitignored `tmp/`, not in `scripts/`. `tests/Feature/ArchitectureInvariantsTest.php`
verifies that every `scripts/...` path listed in this section exists on disk.

## Session logging

When asked to log the session, write the session note directly to:

```
C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack_Vault/CaseTrack-Vault/raw/sessions/YYYY-MM-DD.md
```

Create the file if it does not exist for today; otherwise append to today’s
note. Follow the format established in prior session notes.

Write session notes in plain English that the user can understand on the first
read. Use the writing rules below for both the log and proposed wiki updates.

This is the one write exception to the read-only vault rule: `raw/` is a
capture zone. Do not write directly to `wiki/`; include proposed
`wiki/log.md` and `wiki/roadmap/sprint-checklist.md` changes at the bottom of
the session note for later application.

## Writing style

- Use plain English in replies, vault pages, reports and future session logs.
  Prefer familiar words, short sentences and clear headings that say what the
  reader needs to do or know.
- Keep all necessary details: facts, dates, numbers, sources, rules, decisions,
  people responsible, checks and results, limits, and unfinished work. Simplify
  the wording without changing the meaning or shortening away important facts.
- Keep required technical or academic terms and explain them when needed.
  Preserve exact code names, commands, paths, formulas and source quotations.
  Do not guess the meaning of an unconfirmed acronym or framework.
- Say what happened, what was checked, what is still unknown, and what happens
  next. Use clear status phrases such as "not yet checked" or "waiting for CHR
  confirmation" instead of vague or formal wording.
- Check rewrites against the original for missing details or changed claims.
  Keep raw sources and earlier log entries unchanged; rewrite maintained pages
  and use the simpler style for new log entries.
- The main agent writes the session log. Apply these rules there; do not add a
  separate logging agent or automatic logging hook for this preference.

### Final-manuscript writing rules

When drafting or revising the capstone manuscript (Chapters I–V and Appendices):

- **Write as a finished final paper, never a changelog or mid-project draft.**
  Describe the completed system as a single cohesive artifact: use simple
  present tense for system architecture, database schema, features, and business
  rules, and simple past tense for completed development methods, verification
  runs, and empirical results.
- **No previous-build or diff language.** Do not mention dropped columns,
  schema/code migrations, or earlier versions of CaseTrack (`overhauled`,
  `modernized`, `upgraded`, `legacy`, `removed`, `now`, `pre-snapshot`,
  `pre-migration`, `backfill`) unless a chapter explicitly compares CaseTrack
  against CHR's existing manual spreadsheet process. Frame nullable fields or
  fallback paths strictly as finished-system runtime behavior.
- **No internal engineering or git artifacts in thesis prose.** Omit git branch
  names (`develop`, `feat/...`), commit SHAs, migration filenames, and internal
  draft labels (`Version 4`, `reviewed build`, `for this revision`) from
  manuscript chapters and appendices. Cite verification dates, software/runtime
  versions, and formal instrument titles instead; keep commit hashes and
  changelogs in the repository and vault logs.
- **Preserve academic honesty.** Final-paper framing governs how the built
  system is described—never fabricate field data, hide pending CHR evaluation,
  or present unvalidated assumptions (such as the provisional 90-day extension
  rule) as approved.
- **Ask first when unsure.** If it is unclear whether a detail, caveat, or
  historical transition belongs in the final manuscript, ask the user before
  adding it.

## Project scope and stack

The November 9, 2026 scope amendment permits retrospective K-means only in
the read-only Case profiles report. It groups authorized FIR submissions by
recorded complexity, party record count, and docket-to-FIR duration. Assignment,
statutory deadlines, case status, and legal decisions remain outside clustering.

- CaseTrack is a standalone internal investigation case assignment,
  monitoring, and reporting system. It is deterministic and rule-based; it is
  not an AI/chatbot system.
- Backend: PHP 8.4 and Laravel 12. The local XAMPP runtime is PHP 8.4.27 at
  `C:/xampp/php/php.exe` and is on `PATH`. Do not use an 8.4 release below
  8.4.27 because it is affected by CVE-2026-109618 and CVE-2026-109619.
- Database: MariaDB 10.4 on port 3307 for browser-driven development. Tests
  use in-memory SQLite. The Laravel `mysql` driver is correct for MariaDB.
- Frontend: HTML5, CSS3, JavaScript, Bootstrap 5 via `laravel/ui`; do not
  introduce Breeze or Tailwind without an explicit decision.

## Security and dependency decisions

- The Laravel 12 upgrade resolves the two previously accepted Laravel 11
  advisories. CaseTrack uses username-based authentication and has no email
  validation, email-based authentication flows, or signed or temporary URLs.
- Authorization must be enforced in the backend at both layers: route role
  middleware and per-record policies. Never rely on UI-only restrictions.
- Use roles and `role_id` (`hasRole()`, `isSupervisor()`,
  `isInvestigator()`, `isAdmin()`), not the legacy `is_staff` field, for
  authorization.
- Investigators manage only their assigned cases. Supervisors have office-wide
  case access and alone may delete, reassign, or set performance ratings.
  Admins never access case data. They manage registrations and accounts, and
  monitor sanitized backup status and coordinate operator follow-up. Monitoring
  grants no operating-system, database, backup-file or restoration privileges.
  See `deployment/BACKUP_IMPLEMENTATION.md`.
- Admin-only pages without per-case decisions use role middleware alone; do
  not invent policy classes for them.
- Account deactivation is a soft flag, never deletion. Admin account mutations
  must not target the acting admin's own account.

## Data and business rules

- Use the as-built table/model names. The case model is `CaseModel`, not
  `Case`; it maps to `cases`.
- Cases are soft-deleted, never hard-deleted. A case may have zero or more
  victims, respondents, and complainants, and exactly one case timeline.
- The ratified case-status vocabulary is `Docketed`, `Under investigation`,
  `For review`, and `Closed`. Flag requests for any additional status instead
  of inventing one.
- WCS is `sum(complexity_weight * (2 - performance_rating))` over active
  cases. Complexity is a human-entered value from 1-5; performance rating is
  human-entered from 0.1-1.0. WCS suggests an assignment; it never assigns
  one automatically.
- Statutory deadlines, alerts, dashboard aggregates, and WCS must remain
  deterministic. Evaluate the 60-day RORP milestone only for confirmed torture
  cases. The approved prototype assumption uses docket date +90 calendar days
  for an externally granted +30-day extension; CaseTrack records the grant,
  never approves it. This assumption still requires CHR validation before adoption.
- Only the assigned investigator may close or reopen a case through the
  dedicated closure action (`PUT /cases/{case}/closure`, `cases.closure.update`).
  Ordinary case edits must not cross the `Closed` boundary. Supervisors may edit
  non-closure fields office-wide but cannot close or reopen cases. Closed cases
  do not count as active for WCS.

## Implementation rules

- Follow the existing Laravel naming, folder, and migration conventions.
  Schema changes require migrations; never hand-edit the database.
- Keep controllers thin and share validation rules instead of duplicating
  them. Reuse existing helpers such as
  `Role::assignableInvestigatorRule()` and
  `CaseModel::complexityWeightRules()`.
- All deadline/date arithmetic for `case_timelines` belongs in
  `App\Services\CaseDeadlineService`. Other code may format an already-cast
  date, but must not calculate deadlines independently.
- Every new feature touching case data needs the appropriate role and policy
  check.
- Every state-changing action must write the appropriate audit entry inside
  the same database transaction using `AuditLog::record(...)`. Use distinct
  action constants when the audit trail would otherwise lose the action's
  meaning. The deliberate exception is the non-mutating CSV export, which is
  audited as an export without a transaction; ordinary page views are not
  audited.
- Approved backup exception: offline capture, encryption, copy, restore and
  status publication retain protected evidence outside the restored database.
  External files cannot share a database transaction. Recovery account changes
  still use transactional `AuditLog::record(...)`; the synthetic-only recovery
  tool may invalidate every restored account, including its audit actor.
- Do not add AI, NLP, text-mining, legal decision-making, evidence-analysis,
  or public/external-user features. CaseTrack tracks statuses and timelines
  for authorized internal users.
- **Code comments:** Default to no comments; rely on clear names, PHP 8.4 types,
  small methods, and tests.
  - Do not write comments that restate what code does, narrate edit history,
    justify shortcuts inline (`TODO`, `FIXME`, `HACK`, `ponytail:` — record
    accepted tradeoffs in `docs/KNOWN_TRADEOFFS.md`), leave commented-out code,
    keep framework boilerplate (`Run the migrations.`, `Create a new controller instance.`,
    stock HTML navbar/CSRF comments), repeat native PHP types in `@param`/`@return`,
    or mention agent files (`AGENTS.md`, `CLAUDE.md`, `.claude/hooks`).
  - Allowed comments (1–2 lines max, present-tense facts only):
    1. Non-obvious security, concurrency, database, or route-ordering invariants
       where "cleaning up" the code would introduce a bug.
    2. Surprising data contracts (e.g., `date_submitted_to` stores a recipient, not a date).
    3. 1-line Blade partial input contracts (`{{-- Props: $case, $canEdit --}}`).
    4. PHPDoc generic/array shapes PHP 8.4 cannot type natively (e.g., `@return array<string, CarbonImmutable>`).
    5. Short 1-line `// --- Section` dividers in long test files and `_casetrack.scss`.
  - When a rule must never be broken, enforce it with a test or static check
    (`tests/Feature/ArchitectureInvariantsTest.php`, Larastan) instead of a warning comment.

## Development workflow

- Work in small, single-feature increments.
- After generating code, run tests and static analysis using the patched PHP binary:

  ```text
  php -d extension=php_sodium.dll vendor/bin/phpunit
  composer analyse
  ```

  (`php artisan test` runs the same suite except the 11 sodium-dependent backup
  reconciliation tests, which require per-process `-d extension=php_sodium.dll`.)

- After changes under `resources/sass/` or `resources/js/`, run `npm run build`.
  Blade, PHP, and route changes do not require an asset rebuild.
- For changed Blade views, check both accessibility with the Impeccable audit
  and usability/workflow with the UI/UX review process. Consult `PRODUCT.md`
  and `DESIGN.md` before making new design decisions.
- Flag assumptions about fields, rules, or unresolved product decisions rather
  than guessing silently.

## Adaptive Codex workflow

Use `.codex/README.md` for the walkthrough and validation limits. These rules
request delegation where indicated; do not spawn agents just to fill roles.

- The main agent coordinates, plans proportionally, implements, verifies, and
  integrates. Simple wording changes, isolated low-risk fixes, and minor
  refactors stay with the main agent. Respect "work solo" or disabled roles.
- Before substantial implementation, follow the
  [integration preflight](.codex/README.md#integration-preflight): confirm the
  target checkout, baseline, reference freshness, and dirty/untracked ownership
  before editing or testing. Keep tiny fixes lightweight.
- For substantial or interrupted work, use the
  [compact handoff](.codex/README.md#compact-handoff) and include a ready-to-log
  checkpoint in substantial completion reports. Logging still needs an explicit
  request; tiny fixes keep the lightweight path.
- For bounded features and nontrivial bugs, make a short plan. Request an
  independent `reviewer` for changes to application behavior or material risk.
  Use `researcher` only when a bounded investigation saves substantial reading.
- For a review of a named pull request, use `pr_reviewer` for draft comments.
  The coordinator supplies the repository, PR number, and full base and head
  SHAs. The reviewer verifies that comparison directly through the read-only
  GitHub connector. Use the dedicated review session in `.codex/README.md`,
  verify its tool restrictions, and return drafts to the user for posting.
- Before implementing mutation or recovery changes, select relevant scenarios
  from [failure and retry planning](.codex/README.md#failure-and-retry-planning).
  Define persisted state, audit outcome, safe retry and stopping conditions;
  choose checks according to changed behavior and risk.
- For authorization, schema, WCS/deadlines, broad architecture, or destructive
  operations, gather evidence and present concrete consequential decisions for
  approval before implementing those decisions. Existing authorization persists;
  routine implementation choices do not need repeated approval. After changes,
  request independent review. An ad-hoc `gpt-6-astra` agent is appropriate only
  for difficult architecture or unresolved substantive findings.
- Default models: main `gpt-6.1-sol`/medium; `researcher` `gpt-6-luna`/high;
  `reviewer` `gpt-6.2-sol`/high; `pr_reviewer` `gpt-6.1-sol`/high;
  `manuscript_writer` `gpt-6.1-sol`/medium.
  These are explicit model-selection instructions for delegated work. Leave
  the user's chosen main model alone during an active chat.
- Use at most two subagents concurrently, with no recursive delegation. Give
  each a bounded question, relevant paths, authority/conflicts, permitted edits,
  acceptance criteria, and expected output. Prefer fresh contexts for independent
  review and compact handoffs over copying the entire conversation.
- Use the named agent when supported. If the current client has no named-agent
  selector, the other roles can use a fallback. Read the corresponding
  `.codex/agents/<name>.toml` and pass its instructions and model explicitly to
  native delegation. With the collaboration tool, model
  overrides require `fork_turns="none"`; include project rules in the handoff.
  Report this fallback rather than claiming automatic agent-file discovery.
- Only the coordinator writes files by default. Specialists return findings or
  draft text. If implementation is explicitly delegated, transfer exclusive
  ownership of named files and wait before editing them again. Shared working
  directories and "read-only" instructions are not isolated sandboxes.
- Review a stable diff against requirements and actual code. Return concrete
  findings with file/line evidence, impact, and missing tests. Allow one review
  pass and one focused recheck; unresolved significant issues prevent a claim of
  completion. Do not silently downgrade an unavailable independent review to
  self-review. On delegation failure, continue safe independent work, disclose
  the failure, and use an available model or work serially.
- Run the checks required above before reporting completion; use the existing
  Pint check for changed PHP. Configuration/docs-only work needs configuration,
  link, and diff checks rather than the application test suite. Report exactly
  what ran, what passed, and what remains unverified. Never reuse old test counts
  as evidence for the current change.
- Bind verification and reused results to the actual inputs using the
  [verification evidence](.codex/README.md#verification-evidence) format. Record
  dirty inputs and relevant execution context; never attribute old-head results
  to a new head or present synthetic checks as CHR evaluation.
- Use the [human-decision index](.codex/README.md#human-decision-index) to find
  authoritative open decisions and follow-ups. Keep unknown human owners and
  approvals explicit; technical success does not close CHR decisions.
- Use `manuscript_writer` for requested academic drafting or substantial
  revisions, not routine session summaries. Identify the current target/version
  before edits; the local July PDF is only a baseline. Provide evidence and
  unresolved claims. Preserve EVSU/APA requirements, final-paper framing, and
  the distinction between synthetic technical results and actual CHR evaluation.
  For manuscript prose, always apply the `my-voice` skill (Academic/Manuscript
  mode) first and run the `humanizer` skill as the final anti-AI-tell cleanup
  pass (`my-voice` wins on intentional voice traits), while explicitly
  overriding `humanizer`'s allowance to add unverified outside facts. Keep
  code explanations, chat replies, and session logs under the plain-English
  rules above. No fabricated sources, participants, results, deployment claims,
  or case-identifying examples.
- The researcher may prepare documentation facts; only the coordinator appends
  a session note when the user requests logging. Use Asia/Singapore dates and
  the existing note format. Keep wiki changes as proposals in that note. Do not
  add automatic session-writing hooks or edit a live manuscript without scope
  authorizing that document edit. Never put credentials or case data in notes.
- Do not commit, push, deploy, or change external services without authorization.
  Preserve Claude tooling, existing skills, hooks, and user changes. Reuse domain
  checklists only after checking for outdated assumptions.
- Historical wiki stack descriptions and Claude audit exceptions are not
  evidence of current implementation.
