# CaseTrack Codex workflow

This is the development workflow approved on November 11, 2026. It uses native
Codex delegation and existing project checks. It does not add agents to the
CaseTrack application.

Workflow procedures integrated on 8 December 2026 from the November 30 draft. The November 11 validation
record below remains historical evidence for the original setup.

## Quick start

1. Open the CaseTrack project in Codex and start a new chat so the saved project
   configuration can load. The project default is GPT-6.1 Sol at medium reasoning;
   an explicit model selection can override it. Existing chats may retain theirs.
2. Describe the outcome you need. No special command is required. The repository
   `AGENTS.md` asks Codex to choose the proportional workflow.
3. Approve concrete consequential decisions when asked. Ordinary fixes proceed
   within your existing authorization.
4. Read the completion report for changes, checks actually run, and remaining
   issues. Say **"Log this session"** if you want an Obsidian session entry.

Useful prompts:

| Intent | Example |
| --- | --- |
| Small fix | "Fix this validation message. Work solo." |
| Feature | "Implement this report filter using the project workflow. Have the reviewer check the final diff." |
| Investigate | "Have the researcher trace how FIR deadlines are calculated. Do not change code." |
| Plan only | "Assess this schema change and propose the smallest solution. Do not implement yet." |
| Review | "Have the reviewer inspect the current diff for authorization and audit regressions. Do not edit files." |
| Pull request review | "Use `pr_reviewer` to review PR #42 and draft GitHub comments." |
| Manuscript | "Use the manuscript writer to draft Chapter III's Case profiles methods from the current implementation and CASE_PROFILES_PILOT.md. Return a draft only." |
| Record work | "Log this session, including verified results, unfinished work, and proposed wiki updates." |
| Bypass delegation | "Work solo for this task; keep the normal checks." |
| Skip a role | "Do not use the researcher for this task." |

Naming a role requests it; it does not prove that the client loaded a custom agent
definition. See the fallback and validation sections below.

## Who does what

| Role | Model / reasoning | Responsibility |
| --- | --- | --- |
| Main agent | `gpt-6.1-sol` / `medium` | Understand, plan, implement, integrate, verify, report; write requested session notes |
| `researcher` | `gpt-6-luna` / `high` | Bounded code/vault investigation and factual documentation drafts |
| `reviewer` | `gpt-6.2-sol` / `high` | Independent findings on a stable diff; no code edits |
| `pr_reviewer` | `gpt-6.1-sol` / `high` | Review a named PR and draft paste-ready comments |
| `manuscript_writer` | `gpt-6.1-sol` / `medium` | Academic draft prose, evidence references, unresolved claims |

These are starting defaults, not benchmarked rankings. Astra (`gpt-6-astra`) is
available for an occasional difficult architecture question or substantive review
dispute. There is no permanent architect or separate implementation agent: the
main agent already owns those responsibilities. Terra is available locally but
is not assigned a role in this setup.

At most two subagents should run at once alongside the main agent. Specialists
must not spawn further agents. Research can run alongside independent coordinator
work; implementation must finish before review of the final diff. Do not run all
roles for every task.

## How a task progresses

### Simple work

For wording, an isolated low-risk fix, or a minor refactor: inspect the relevant
code and callers, make the smallest complete change, run applicable checks, and
report. No planning ceremony or extra agent is needed.

### Integration preflight

Before substantial implementation, record the following briefly in the task plan
or handoff, before editing or testing. Tiny fixes retain the simple-work path.

1. **Target and checkout:** identify the intended integration target/base branch
   from the task and project guidance, and the selected checkout/worktree path and
   branch. State unknown targets explicitly; do not invent a branch name.
2. **Observed references:** record HEAD and the relevant local base reference with
   full commit IDs and observation date. Say whether remote freshness was verified
   and how; a local remote-tracking reference alone is not proof of the live remote.
   Mark stale or unknown information and what it prevents you from concluding.
3. **Existing work:** inspect tracked changes and relevant untracked files. Identify
   task-owned inputs and unrelated work, with ownership unknown where necessary.
   Preserve other work; do not reset, clean, stash, switch over, or overwrite it
   merely to obtain a clean status. Keep secrets and case data out of records.
4. **Required application baseline:** identify the code, dependency changes, or
   prior feature the task needs and verify they exist in the selected working tree.
   Compare against the relevant base where needed. HEAD alone does not describe
   dirty or untracked inputs. Do not start implementation or claim representative
   test results from an older checkout missing the required baseline.
5. **Next safe action:** prefer a suitable existing checkout. If isolation is
   needed, choose it within existing authority and preserve ownership of unrelated
   work. Recheck the baseline in the selected location before implementation and
   testing. If a missing target, baseline, or authority blocks dependent work, state
   the gap and seek only the missing decision; continue independent authorized work.

Use read-only inspection such as `rtk git status --short --untracked-files=all`,
`rtk git rev-parse HEAD`, and `rtk git worktree list`; inspect the relevant base and
required files as the task warrants. Inspection does not authorize creating an
inferred branch, overwriting work, committing, publishing, merging, or deploying.
Existing authorization remains valid for routine reversible local steps. The
branching examples in [CONTRIBUTING.md](../CONTRIBUTING.md) describe project
conventions; they are not permission to run pull, merge, or push for a task.

**Documentation/tabletop examples (not executed tests):**

- **Ordinary:** a report-filter task names a base branch. Record the selected
  existing checkout, branch, full HEAD/base IDs, and reference freshness. Inspect
  the report query and policy baseline, separate an unrelated untracked design
  draft from task inputs, and preserve it. With the baseline present, the next
  action is the authorized filter change and its applicable checks there.
- **Stale checkout:** an interrupted task resumes in a checkout missing the report
  feature it must extend; its local base reference has not been refreshed. Record
  both limits before editing or testing. Inspect a suitable existing checkout or
  isolate under existing authority, then verify its baseline and input ownership.
  If the target cannot be established, ask for that decision while continuing
  independent inspection. Earlier tests remain evidence for their old inputs;
  they do not establish success for the newly selected baseline.

### Moderate work

For a bounded feature or nontrivial bug: make a short plan, investigate only what
is needed, implement, and verify. Request independent review when application
behavior changes or the task carries material risk. Address significant findings
and request one focused recheck where needed.

### Consequential work

For authorization, schema, WCS/deadlines, broad architecture, or destructive work:
consult the vault and current implementation, identify consequences and unresolved
decisions, and present a concrete proposal before implementing consequential
decisions. Approval already given stays valid. Proceed with ordinary implementation
choices without repeatedly asking. Finish with checks and independent review.

One review pass plus one focused recheck is the normal limit. Remaining significant
findings are reported as unresolved; the limit never means silently accepting a
security defect or claiming completion.

### Failure and retry planning

For future tasks changing mutations or recovery, plan acceptance before
implementation. After the [integration preflight](#integration-preflight), select
only scenarios relevant to the changed behavior and risk; do not impose every
item on every task.

- Delayed responses or uncertain success: how to inspect resulting state before
  a potentially unsafe retry.
- Cancellation or navigation: whether processing continues, what users see on
  return, and when retry is safe.
- Same-identifier replay or changed payload: expected repeated-request behavior
  and whether a conflict must stop the action.
- Concurrent changes or stale versions: which state wins, what is rejected, and
  what must be refreshed before another attempt.
- Changed roles, assignment or account status: which permissions are rechecked
  and what happens when authority has changed since the form was opened.
- Validation, transaction or audit failure: expected rollback of persisted
  changes and mutation audit entries together; any separate denied-access audit
  or approved external-evidence exception follows the existing project rules.
- Recovery failure: what state and protected evidence remain, who may continue,
  and when the operator must stop for the responsible decision or access.

For each selected scenario, state the expected persisted state, audit outcome,
safe retry behavior and stopping conditions where relevant. When success is
uncertain, establish resulting state before a potentially unsafe retry. Restoring
a client-side button does not prove server-side duplicate prevention. Record the
selected expectations in the task plan or [compact handoff](#compact-handoff);
record actual later checks using [verification evidence](#verification-evidence).

These are planning rules, not authorization to run recovery drills, database
probes, credential changes, live mutations or failure injections. Such actions
need their own applicable scope and authority. The tabletop walkthroughs below
illustrate the guidance; they are not executed acceptance tests.

**Documentation/tabletop examples (not executed tests):**

- **Ordinary:** before changing a case-update workflow, select valid save,
  validation failure, stale version and audit-failure scenarios. Define the saved
  state and applicable audit on success, unchanged state after validation/stale
  rejection, and mutation/audit rollback on audit failure. A rejected stale edit
  stops until the latest record is reviewed; checking these expectations later
  requires separately recorded results.
- **Interrupted or failed response:** a save response is lost after submission.
  Treat success as unknown; inspect the resulting record and authorized audit
  evidence before retrying. If state cannot be established or authority changed,
  stop the retry and identify the needed access or decision. A usable button
  alone establishes neither failure nor safe replay. For a recovery task, also
  define retained evidence and stop conditions if the operation fails midway;
  this walkthrough performs no save, restore or failure injection.

### Example lifecycle

For a report-filter request, the main agent traces the current query and policy,
defines the expected behavior, implements it, and runs the required tests. A
reviewer checks the stable diff for authorization and filtering regressions. The
main agent fixes findings and verifies the fix. If requested, the manuscript
writer drafts the corresponding explanation from the verified behavior. A session
note is appended only when you request logging.

## Ownership, handoffs, and fallback

All agents share the working directory and inherit parent permissions. A role's
"do not edit" instruction is a behavioral boundary, not a separate read-only
sandbox. Only the coordinator writes by default. If you explicitly delegate
implementation, it must have exclusive ownership of named files until it hands
them back. No two agents should edit the same file concurrently.

A delegation should state:

- The bounded question and required result.
- Relevant paths, authoritative project rules, and known conflicts.
- Permitted reads/writes and file ownership.
- Acceptance criteria and verification already performed.
- The required concise output: evidence, findings, draft text, or blockers.

Prefer fresh review contexts so the reviewer checks the code rather than repeating
the author's reasoning. Research summaries should cite files and symbols instead
of pasting long logs. Never include secrets or identifying case data in handoffs.

### Compact handoff

For substantial or interrupted work, use this compact format in the handoff or
completion report. Include only relevant detail; tiny fixes keep their brief
change/checks/limits report. Update current state rather than copying whole chats.

```text
Objective and authority: outcome; approved scope; exclusions; approval references
  (or approval not required / pending, with the boundary stated).
Checkout and inputs: absolute path; branch; full HEAD; relevant base/freshness;
  dirty and relevant untracked task inputs, unrelated work, and ownership.
Progress: current step; completed work; unresolved findings; pending decisions.
Verification: summary and link to the verification evidence below; unexecuted
  checks and limits.
Evidence: paths or links to supporting records and results.
Next safe action: what can proceed within authority; blockers and who must decide.
```

Use the [verification evidence](#verification-evidence) format for the supporting
check record.

Persist a handoff only when useful, for example at `tmp/<task>/handoff.md`.
First confirm that location is already ignored with `rtk git check-ignore`;
if it is not, choose an already ignored location. Do not add ignore rules or create
tracked task dumps for this purpose. Keep credentials and identifying case data
out. Link existing evidence instead of duplicating session records. A handoff
creates no automatic logging requirement.

In substantial completion reports, add a concise **Ready-to-log checkpoint**:
what changed, checks actually completed and their limits, unresolved work or
decisions, and the next safe action. This is report text only. A session note
still requires an explicit request and follows [Obsidian and documentation](#obsidian-and-documentation).

**Documentation/tabletop examples (not executed tests):**

- **Ordinary:** after a report-filter change, identify the approved filter scope,
  checkout and dirty input snapshot, completed checks and evidence paths, and any
  remaining review. The next action states whether review or integration remains.
  Include the ready-to-log checkpoint in the completion report; do not write a
  session note unless requested.
- **Interrupted:** work stops after implementation but before tests. Record the
  current checkout, existing unrelated work and ownership, implemented files,
  pending review, and tests as unexecuted. Save a handoff in a confirmed ignored
  task location if useful. The next agent rechecks the checkout and inputs before
  running the missing checks; the interruption is not reported as verified work.

If the client supports named custom agents, use the matching definition. This
chat's collaboration tool has no selector for project-defined agents. For
roles other than `pr_reviewer`, the coordinator can read the corresponding TOML
file and explicitly pass its instructions and model to native delegation.
With this tool, model overrides require a fresh
context (`fork_turns="none"`), so the coordinator must include the relevant project
instructions. This fallback uses the files as instruction sources; it is not
automatic named-agent discovery.

If an agent/model is unavailable, report it, use an available model or continue
serially, and preserve the task boundaries. Do not retry indefinitely. If review
cannot be independent, disclose that limitation; self-review is not independent
verification. Stop for input only where an unresolved decision or required access
actually blocks progress.

## Reviewer runtime compatibility

On November 28, 2026, the standalone CLI rejected `gpt-6.1-sol` and
`gpt-6.2-sol` with `model_not_in_accessible_catalog`, despite their presence
in the local cached catalog. A cached model list does not prove inference access.
Native collaboration dispatched as `gpt-6.2-sol` with high reasoning completed
inference and a local read. Use this verified native path for the reviewer;
keep the main chat model and global configuration unchanged. Pass the reviewer
instructions explicitly with a fresh context when the named role cannot select
that model. Report the selected model and actual available tools. The native
harness exposes write tools under inherited workspace permissions: read-only
review is a behavioral boundary, not an isolated filesystem sandbox. Do not
claim the failed CLI invocation performed a review.


## Pull request review

Start a fresh Codex CLI session from the repository root using the review
directory. Its configuration is scoped to that directory.

```powershell
rtk proxy codex -C .codex/pr-review
```

The coordinator passes the repository, PR number, and full base and head SHAs.
If the user supplies a pinned pair, preserve it. The reviewer calls GitHub to
compare those commits, reads files at the returned merge base and pinned head,
and checks the PR discussion for existing comments. It reports stale or missing
evidence and returns one paste-ready draft per confirmed issue. The user decides
which comments to post.

Codex applies connector permissions to the parent session. The review directory
allows seven GitHub read actions: `compare_commits`, `fetch_file`,
`fetch_pr_comments`, `fetch_pr_patch`, `get_pr_info`, `get_user_login`, and
`list_pr_changed_filenames`. It disables shell, browser, computer use,
and known local MCP servers. Before starting the named role, confirm the client
loaded this directory's configuration and verify the tools available to the
model. A raw app-server MCP inventory may list actions filtered out of model access;
that inventory alone cannot verify the boundary. Check for any
write route through locally added MCP servers or higher-priority settings too.
If the client cannot enforce or verify that boundary, stop the PR review and
report the limitation. Do not start the role in an unrestricted parent chat. The generic
collaboration fallback does not apply to `pr_reviewer`. Verify permissions by
inspecting tools, without trying a live write.

The account read identifies the connected GitHub login and checks it against an
expected account when supplied. The paginated file list and patch reads reconcile
the full PR comparison. They read the live PR, so check its base and head before
and after those reads; use them as pinned evidence only when both match the
supplied SHAs. If the PR moves or evidence is incomplete, report the gap and keep
reading files at the pinned merge base/head. Start a fresh review session after
changing either this configuration or the role instructions; an existing session
may retain its previous permissions.

### Selecting and checking the review session

Use the parent CLI session launched with `-C .codex/pr-review`, then select
`pr_reviewer` there. The role file alone does not restrict an existing parent
chat. Confirm the effective working directory and loaded configuration layers
with the client's configuration inspection, then inspect the model-visible tool
set. The parent may expose delegation only to start the named reviewer; it must
have no shell, file mutation, web/browser/computer tools or write-capable
connectors. After dispatch, verify the reviewer's own model-visible tools are
exactly the seven GitHub reads, with no further delegation, before giving it PR
evidence. The role's `[agents] enabled = false` configures that child restriction.
Inspect any additional MCP servers and inherited settings; the listed server
names are only the known local ones. Never test the boundary by attempting a write.

Record client version, loaded layers, observed tool names, and any gap. TOML
parsing and configured allowlists establish configuration intent only. They do
not prove enforcement in a running session. No restricted-session smoke test
is recorded by the historical November 11 validation below. A fresh session
must verify this boundary before using the role; otherwise stop and report it.
The reviewer returns drafts only, with no comments posted or reviews submitted.

## Manuscript walkthrough

For a draft, give the writer the chapter/section, desired change, source material,
and any length or style requirements. For edits, identify the exact current
document/version and authorize the specific edit scope.

The writer starts with the existing vault manuscript index, structure, writing
guide, and change checklist. Exact layout questions go back to the original EVSU
template and outline. The July WIP PDF is a baseline, not proof of the current
Google Doc contents; its adjacent Markdown contains metadata, not manuscript prose.

For manuscript prose, the writer applies the `my-voice` skill (Academic/Manuscript
mode) first and runs the `humanizer` skill as a final anti-AI-tell cleanup pass
(`my-voice` takes priority on intentional voice traits, and both remain subject
to the strict no-invented-facts rule).

The writer returns:

1. Proposed replacement prose.
2. A compact mapping of factual claims to source material.
3. Missing evidence and unresolved adviser/CHR questions.

The main agent verifies technical claims before applying authorized edits.
Synthetic test or benchmark results must never be described as CHR user evaluation.
Planned rollout must not become completed deployment. Citation formatting does not
make an unverified source valid. Preserve the specific-objective mapping through
results and conclusions. Do not expose real case identifiers in academic examples.

The writer does not automatically update a live manuscript, publish text, maintain
the wiki, or turn every code change into a manuscript revision.

## Obsidian and documentation

The existing vault is:

```text
C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack_Vault/CaseTrack-Vault
```

Direct Markdown access is sufficient; no additional Obsidian integration is
installed. The repository owns executable workflow configuration and developer
instructions. The vault owns curated project/manuscript context and session
history. Link to existing notes instead of duplicating them.

On **"Log this session"**, the coordinator uses the Asia/Singapore date and appends
to `raw/sessions/YYYY-MM-DD.md`, creating it only if absent. Follow the existing
format: implemented work, verification, next work, and proposed wiki updates.
Distinguish attempted work, actual results, assumptions, and incomplete tasks.
Do not overwrite existing notes or rewrite their front matter when appending.

`wiki/` stays read-only unless separately authorized. Proposed changes to
`wiki/log.md` and `wiki/roadmap/sprint-checklist.md` go at the bottom of the session
note. Logging is an explicit coordinator action, not a Stop hook. Manuscript
editing is separate from session logging.

## Human-decision index

This coordination index retains observations from **30 November 2026
(Asia/Singapore)**; follow the canonical records for later updates.
The linked records own substantive policy answers and evidence. Decision authority
is separate from implementation responsibility; no agent becomes a CHR approver.
Individual contacts below are not yet supplied; recorded approval roles remain authoritative. Proposed follow-ups are actions
to arrange, not assignments or approvals already made. Technical tests do not
close human decisions.

The companion vault is intentionally local only; no remote or publication is
needed. Follow [Obsidian and documentation](#obsidian-and-documentation) for its
read-only boundary and explicitly requested logging.

| Decision needed | Decision owner | Work blocked and next follow-up | Canonical source / dated evidence | Status and approval evidence |
| --- | --- | --- | --- | --- |
| Real backup operator/deputy, contacts, service identities, separated storage and independent key custody | Not yet named; CHR IT role identified in runbook | Office operation/resilience acceptance; obtain named authorities and approved storage/custody record | [CHR questions][dec-questions], [recovery plan][dec-recovery], [current local implementation][dec-implementation] | Open; no office approval supplied. Same-host local copies and one executing identity do not establish independent custody. |
| Backup frequency, checks, failure escalation and incident contacts | Not yet named; CHR responsible personnel to identify | Operational schedule/response commitment; obtain schedule and escalation owner | [CHR questions][dec-questions], [office runbook][dec-runbook] | Open; local prototype approval supplies no office frequency or staffing decision. |
| Retention and preservation holds for people/audits/security logs/exports/staging/backup generations; archive meaning and retrieval authority | Not yet named; responsible CHR privacy/IT authority to identify | Expiry/disposal and archive retrieval scope; seek sourced policy answers and link them in existing records | [CHR questions, including recorded case-retention answer][dec-questions], [recovery plan][dec-recovery] | Open for these handling rules; existing substantive case-retention answer remains authoritative in the linked record. No new disposal permission. |
| Acceptable lost work and staffed recovery time, including weekends/holidays | Not yet named; CHR authority to identify | Office recovery targets; obtain explicit targets and acceptance criteria | [recovery plan][dec-recovery], [office runbook][dec-runbook], [current local limits][dec-implementation] | Open; 24 elapsed hours/eight staffed hours and four/four remain proposals. Local drill timings are not office commitments. |
| Restore approver, emergency delegate, service reopening authority and required return-to-service evidence | Not yet named; CHR authorities to identify | Office restore/reopening; name approvers and approve office inventory/rehearsal and evidence requirements | [CHR questions][dec-questions], [office runbook][dec-runbook], [November 30 limits][dec-session] | Open; separately approved synthetic work grants no office authority. |
| CHR deployment/readiness schedule, representative staff acceptance and formal adoption | Regional Director has final deployment/adoption approval under the June 6, 2026 letter; individual contact and technical/staff acceptance owners still to confirm | Office rollout/sign-off; obtain documented approval, installation/client-trust evidence and staff acceptance | [filed-letter authority][dec-questions], [rollout record][dec-rollout], [current follow-ups][dec-next], [November 30 limits][dec-session] | Open; no completed CHR deployment or acceptance supplied. Staff acceptance and formal deployment approval remain separate. |
| ISO edition, intended TAM framework, instrument/participants/scoring/privacy review and questionnaire approval | Adviser/panel role identified; named approver not yet named | Questionnaire approval and actual evaluation; confirm framework and reviewers before collecting responses | [evaluation plan][dec-evaluation], [current follow-ups][dec-next] | Open; no approved instrument or participant/results evidence supplied in these records. |
| Actual spoken screen-reader status, physical Escape cancellation, physical/other-engine zoom and representative usability checks | Human tester/acceptance owner not yet named | Human accessibility/usability acceptance; arrange approved synthetic checks and record actual observations | [current follow-ups][dec-next], [prepared Narrator checklist][dec-narrator], [November 30 limits][dec-session] | Open; rendered previews/automated checks do not establish actual speech or physical-device acceptance. |
| Prototype torture-extension timing/reference and RORP/FIR workflow confirmation before adoption | CHR decision owner not yet named | Institutional adoption of provisional deadline assumptions; obtain sourced CHR confirmation | [CHR questions, current torture-monitoring follow-up][dec-questions], [rollout record][dec-rollout] | Open; existing prototype authorization is not formal CHR adoption. |

**Dated supersession and source limits:** the recovery plan's November 19
assessment and older unchecked items in the issue tracker predate the approved
local synthetic implementation. [Backup implementation][dec-implementation] and
the [November 30 session][dec-session] supersede those local build/drill-status
claims only. They do not supersede CHR policy gates, establish off-host resilience,
or approve office rollout. The November 20 runbook explicitly distinguishes its
office planning gates from the later local prototype. Historical records remain
unchanged; publication/CI details in the session were not live-verified here.

When a later answer arrives, link its dated authoritative evidence and mark the
relevant observation superseded with a date; retain the earlier observation or
its reference. Do not silently replace history or copy substantive policy answers
into this index. Updates to the vault require separate authority.

**Documentation/tabletop examples (not executed tests):**

- **Ordinary:** before planning office backup operation, follow the custody and
  schedule rows to the canonical records. With owners/approval still unknown,
  arrange that follow-up and leave office operation blocked; implementation work
  does not make its author the decision owner.
- **Stale or contradictory source:** an older unchecked item says no recovery
  mechanism exists, while November 30 records local synthetic acceptance. Link
  the dated superseding technical evidence, preserve its single-host limits and
  keep CHR storage/custody and office acceptance open. Do not treat this source
  walkthrough as a new drill, CI result or CHR decision.

[dec-questions]: C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack_Vault/CaseTrack-Vault/wiki/project/chr-open-questions.md
[dec-next]: C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack_Vault/CaseTrack-Vault/wiki/project/next-steps-and-issues.md
[dec-recovery]: C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack_Vault/CaseTrack-Vault/wiki/project/archiving-and-recovery-plan.md
[dec-rollout]: C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack_Vault/CaseTrack-Vault/wiki/project/chr-rollout-record.md
[dec-evaluation]: C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack_Vault/CaseTrack-Vault/wiki/project/evaluation-plan.md
[dec-session]: C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack_Vault/CaseTrack-Vault/raw/sessions/2026-11-30.md
[dec-implementation]: ../deployment/BACKUP_IMPLEMENTATION.md
[dec-runbook]: ../deployment/BACKUP_RECOVERY.md
[dec-narrator]: ../deployment/STAGE5_ACCEPTANCE.md

## Verification and safety

For generated application code, run the existing Laravel suite with patched PHP:

```powershell
rtk proxy php artisan test
```

For changed PHP, use the installed Pint check on the changed files. CI also checks
the full PHP tree. For Sass/JavaScript changes, run:

```powershell
rtk npm run build
```

For Blade changes, perform Impeccable accessibility and separate usability/workflow
review, consulting PRODUCT.md and DESIGN.md. No JavaScript type-check or lint
command is invented where the project has none. Configuration/docs-only changes
need configuration and diff checks rather than an application test run.

### Verification evidence

Keep one compact record for each relevant check or group of checks. Link it from
the [compact handoff](#compact-handoff), rather than copying full logs. Scale the
record to the scope; a tiny documentation fix can state its inputs and result in
the completion report.

```text
Inputs: tested commit, or dirty working snapshot (HEAD plus relevant changed,
  untracked and generated inputs identified by bounded diff/file hashes or saved
  non-sensitive copies). HEAD alone does not identify a dirty tested tree.
Context: relevant runtime and dependency versions/state; fixture, configuration
  and generated-asset context capable of affecting this check; unknowns/limits.
Check: command or inspection; local test / hosted CI / browser / synthetic
  acceptance / actual CHR evaluation; outcome and exit status where available.
Record: date; evidence location; unexecuted checks explicitly unverified.
Reuse, if any: earlier evidence identity; relevant input/context equivalence and
  its evidence; exact scope reused and remaining checks.
```

Capture only task-relevant inputs, not machine-wide fingerprints. Never copy
credentials or identifying case data, or hash secret-valued configuration into
shared records. Describe relevant configuration safely without its secret values;
if safe evidence cannot establish equivalence, state the limit and rerun affected
required checks in the appropriate environment.

Reuse requires documented equivalence of the inputs relevant to that check and a
compatible execution context. Identical source alone does not prove equivalent
dependencies, configuration, fixtures, generated assets or runtime. Integration
changes invalidate affected evidence. Without proved equivalence, run the checks
required for the affected scope. Documentation-only changes need documentation
checks; they do not automatically require Laravel or browser reruns.

Hosted results retain their actual commit identity: old-head CI is not new-head
success. Keep local tests, hosted CI, browser checks, synthetic acceptance and
actual CHR evaluation distinct. Historical counts remain dated evidence, not
current verification. A planned or unexecuted check is explicitly unverified.

**Documentation/tabletop examples (not executed tests):**

- **Ordinary bounded reuse:** a later change edits only workflow prose. An earlier
  local application result identifies its actual dirty application inputs and
  relevant dependency, configuration, fixture, generated-asset and runtime context.
  Comparing those records establishes equivalence for that application check.
  Cite its original date/inputs and explain the bounded reuse; run documentation
  checks for the new prose. Do not relabel the earlier result as newly executed.
- **Changed or stale inputs:** a dirty checkout at the same HEAD gains a dependency,
  fixture, configuration or application change. An earlier result naming HEAD alone
  cannot establish equivalence. Record the changed inputs and unknown context;
  rerun affected required checks. If integration advances HEAD, keep old hosted CI
  attached to its old commit and mark new-head hosted CI unverified until observed.

No agent may automatically commit, push, deploy, mutate live data, or edit external
documents outside your authorization. Existing Claude configuration and Impeccable
hooks are preserved. Claude-specific hook payloads are not treated as Codex hooks.
Codex hooks require trust review; their presence is not proof that they executed.

The current closure rule is in [AGENTS.md](../AGENTS.md#data-and-business-rules).
Closing and reopening use the dedicated assigned-investigator action; ordinary
edits cannot cross the `Closed` boundary. The older ordinary-form conflict is
historical. Older wiki stack descriptions and Claude audit exceptions require
current evidence.

## Change models or disable delegation

The project main-model defaults are in `.codex/config.toml`. Each specialist has
its own `model` and `model_reasoning_effort` in `.codex/agents/<name>.toml`. If you
change a model permanently, also update the model summary in AGENTS.md and this
manual so fallback instructions stay consistent. Keep global settings separate.

In an interactive CLI session, `/model` selects the active model. The app's model
selector may override file defaults for a chat. Configuration changes do not
guarantee an already-running chat changes model; start a fresh chat and verify.

To bypass delegation for one task, say **"Work solo."** To disable it at project
level, set `enabled = false` in the `[agents]` section of `.codex/config.toml` and
start a new chat. Keep normal verification requirements in either case.

To disable one role durably, add an explicit instruction in AGENTS.md naming the
disabled role and move its TOML file outside `.codex/agents/`. This avoids fallback
delegation recreating the role merely because a filename is absent. There is no
invented per-role `enabled` key. Restore both when re-enabling it.

## Files and maintenance

- `AGENTS.md`: task routing, delegation request, boundaries, project rules.
- `.codex/config.toml`: project model/reasoning and concurrency defaults.
- `.codex/agents/*.toml`: project specialist definitions.
- `.codex/README.md`: this manual and validation record.
- `CONTRIBUTING.md`: deployment packaging excludes internal tooling.

Do not add permanent agents, scripts, hooks, or dependencies unless repeated work
shows a concrete need. The existing `.codex/hooks.json`, Claude tooling, and skills
remain separate. Dev-tooling directories are excluded from deployment/submission
packages under the existing checkpoint policy; this setup does not perform a
commit, promotion, push, or deployment.

## Validation record

Checked on November 11, 2026, with installed Codex CLI 0.148.0:

| Check | Result |
| --- | --- |
| Native strict project configuration parsing | Passed in an isolated temporary Codex home with this project trusted |
| Effective project values through local `config/read` | Sol, medium reasoning, agents enabled, maximum two concurrent subagents |
| Three role files | Required name/description strings checked; model, reasoning, and instruction fields passed the native strict configuration parser in isolation |
| Configured models and reasoning levels | Present in the local model catalog; actual Sol and Luna delegation completed |
| Researcher smoke test | Correctly identified SQLite `:memory:` and the `build`/`dev` npm scripts; no writes |
| Reviewer smoke test / independent review | Reviewed all seven changed/new workflow files; no findings |
| Writer smoke test | Produced a bounded scope draft and explicitly left CHR pilot usefulness unverified; no manuscript edits |
| Vault session-directory write/read | A uniquely named temporary probe was written, read back, and removed; existing notes unchanged |
| Diff whitespace check | Passed |

The three delegation tests explicitly loaded role instructions and selected their
models through the current collaboration tool. They do **not** establish automatic
named-agent discovery. The CLI prompt preview loaded the project routing text but
did not expose the three custom descriptions, so automatic discovery remains
unverified. The instruction-driven fallback is the tested path in this chat.

Full validation against the real user-level CLI environment was limited: strict
mode rejected an existing global Ponytail hook-state `trusted_content_hash` field;
a non-strict app-server attempt could not initialize its state database under the
managed sandbox. Neither issue was repaired by changing global settings. The
isolated checks validate this project's configuration without those global side
effects. The existing running desktop chat and native delegation remained usable.

Start a fresh project chat to pick up the saved defaults. If warnings appear,
report their exact text rather than disabling protections or editing global hook
trust data. Existing Impeccable hook execution/trust, automatic named-agent
selection, and model persistence across a desktop restart were not tested.

No application code changed, so Laravel tests, Pint, asset builds, and browser
checks were not run for this configuration/documentation-only change. No session
note, wiki page, live manuscript, commit, push, or deployment was created. The
original untracked `.agents/` content and `.codex/hooks.json` were preserved.

## Official references

- [Custom agents and inherited permissions](https://learn.chatgpt.com/docs/agent-configuration/subagents)
- [Configuration reference](https://learn.chatgpt.com/docs/config-file/config-reference)
- [Hooks and trust review](https://learn.chatgpt.com/docs/hooks)
- [CLI model commands](https://learn.chatgpt.com/docs/developer-commands?surface=cli)
- [Model selection](https://developers.openai.com/api/docs/guides/model-selection)
