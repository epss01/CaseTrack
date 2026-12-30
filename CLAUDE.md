# CaseTrack — Project Memory

Authoritative agent rules live in `AGENTS.md`. Use the repo-local maps first instead of scanning the codebase:

- `docs/maps/FEATURE_MAP.md` — user features, routes, policies, controllers, FormRequests, services, audit actions, and tests.
- `docs/maps/UI_MAP.md` — screens by role, Blade views and partial props, JS/SCSS assets, and browser verification steps.
- `docs/maps/DATA_AND_AUTH_MAP.md` — models, constants, middleware stack, policies, listeners, and Artisan commands.
- `docs/KNOWN_TRADEOFFS.md` — accepted engineering tradeoffs and revisit triggers.

## What this is
CaseTrack is a standalone internal web-based investigation case assignment, monitoring, and reporting system for CHR Region VIII. It is deterministic and rule-based — not public-facing, not an AI/chatbot system, and not a legal decision-making or evidence-analysis tool. Retrospective K-means is permitted only in the read-only Case Profiles report (`CaseProfileService`).

## Stack & Security Floor
- **Backend:** PHP 8.4.27+ (`C:\xampp\php\php.exe`, on `PATH`; earlier 8.4 builds are affected by CVE-2026-109618 and CVE-2026-109619) and Laravel 12 (`^12.74`, currently `v12.78.0` in `composer.lock`, resolving the former Laravel 11 advisories).
- **Database:** MariaDB 10.4 on port `3307` (`DB_CONNECTION=mysql` in `.env`) for browser-driven dev; in-memory SQLite (`phpunit.xml`) for tests. Docker alternative exists (`docker compose up`).
- **Frontend:** HTML5, CSS3, JavaScript, Bootstrap 5 (`laravel/ui`; do not introduce Breeze or Tailwind).
- **Auth:** Username-only authentication. No email column, no email validation, no email reset/verification flows, and no signed/temporary URLs. Re-audit upstream advisories before introducing any of those.

## Companion Knowledge Base & Session Logging
- Companion Obsidian vault: `C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack_Vault/CaseTrack-Vault`.
- Read `wiki/_master-index.md` before changing schema, WCS logic, or architecture decisions. Treat `wiki/` as read-only; report out-of-date pages instead of editing them.
- When explicitly asked to log a session, create or append to `raw/sessions/YYYY-MM-DD.md` in plain English and keep `wiki/log.md` / `wiki/roadmap/sprint-checklist.md` updates as proposals at the bottom.

### Claude Local Tooling Notes
- `.claude/settings.json` sets `permissions.additionalDirectories` for the vault wiki (`C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack_Vault/CaseTrack-Vault/wiki`). Teammates with a different vault path can override it in gitignored `.claude/settings.local.json`.
- `.claude/launch.json` is gitignored because `runtimeExecutable` requires an absolute path to PHP 8.4.27+; copy `.claude/launch.json.example`.
- `.claude/hooks/guard-writes.php` and the Impeccable hook run independently on `Edit`/`Write` inside Claude Code; universal checks also live in `tests/Feature/ArchitectureInvariantsTest.php`.

## Core Rules (Non-Negotiable)
- **As-built names:** Case model is `CaseModel` (table `cases`, soft-deleted only — never hard-deleted). See `docs/maps/DATA_AND_AUTH_MAP.md` for all 8 models and constants.
- **Ratified case statuses:** `Docketed`, `Under investigation`, `For review`, `Closed`. Flag requests for any new status instead of inventing one.
- **Authorization (backend, two layers):** `EnsureUserHasRole` (`role:`) middleware + `CaseModelPolicy` (`scopeVisibleTo()` for lists). Use `role_id` / `hasRole()` / `isSupervisor()` / `isInvestigator()` / `isAdmin()`; never branch on legacy `is_staff`.
  - **Investigator:** Own assigned cases only; sole role that may close/reopen via `PUT /cases/{case}/closure` (`cases.closure.update`). Ordinary edits cannot cross `Closed`.
  - **Supervisor:** Office-wide case view/non-closure edit, sole role for delete, reassign, and performance ratings (`/workload`).
  - **Admin:** Never accesses case data; manages registrations (`/admin/registrations`), accounts (`/admin/users`), audit logs (`/admin/audit-logs`), and read-only backup status (`/admin/backup-status`). Middleware only (no policy classes). Deactivation is a soft flag (`is_active`), never deletion; mutations forbid targeting the acting admin (`403`). Admin provisioning is `php artisan make:admin` only.
- **WCS:** `WCS_i = Σ_{j ∈ A_i} C_j × (2 − P_i)` in `User::workloadCapacityScore()` over active (non-closed, non-deleted) cases. Complexity `1–5` and rating `0.1–1.0` are human-entered. WCS suggests; it never assigns.
- **Statutory deadlines:** All `case_timelines` date math belongs exclusively in `App\Services\CaseDeadlineService`. Evaluate the 60-day RORP milestone only for confirmed torture cases. The approved prototype assumption uses `date_of_docket + 90` calendar days for externally granted +30-day extensions (CaseTrack records external grants, never approves them; still pending CHR validation).
- **Auditing:** Every state-changing action writes a distinct `AuditLog::record(...)` inside the same `DB::transaction()` (add-only action constants; `audit_logs` has no diff column). Exceptions: non-mutating CSV/Excel exports (`ACTION_EXPORTED`, no transaction; page views are not audited) and offline backup evidence outside the restored DB (`deployment/BACKUP_IMPLEMENTATION.md`). Failed logins are intentionally not audited (unattributable); `ACTION_LOGIN`, `ACTION_LOGIN_LOCKOUT`, and `ACTION_ACCESS_DENIED` are handled by listeners/exception hooks.
- **Validation & schema:** Schema changes require migrations; share validation helpers (`Role::assignableInvestigatorRule()`, `CaseModel::complexityWeightRules()`).

## Code Comments Rule
- Default to no comments; rely on clear names, PHP 8.4 types, small methods, and tests.
- Forbidden: restating code, edit history narratives, inline shortcut justifications (`TODO`, `FIXME`, `HACK`, `ponytail:` — use `docs/KNOWN_TRADEOFFS.md`), commented-out code, framework boilerplate, redundant `@param`/`@return` tags repeating native types, and references to `AGENTS.md`/`CLAUDE.md`/hooks inside runtime code.
- Allowed (1–2 lines max, present-tense facts only): non-obvious security/concurrency/DB/route-order invariants, surprising data contracts, 1-line Blade partial prop headers, non-native PHPDoc array shapes (`array<string, CarbonImmutable>`), and short 1-line `// --- Section` dividers in long test files and `_casetrack.scss`.

## Workflow & Verification
- Work in small increments. Run `python scripts/verify-local.py` (or individually: `php -d extension=php_sodium.dll vendor/bin/phpunit`, `composer analyse`, `./vendor/bin/pint --test`, and `npm run test:js`).
- After edits under `resources/sass/` or `resources/js/`, run `npm run build` and `npm run test:js` (`tests/Feature/AssetsAreBuiltTest.php` flags stale builds).
- For changed Blade views, run `/impeccable audit` (WCAG 2.1 AA) and `ui-ux-reviewer` (usability/workflow); consult `PRODUCT.md`, `DESIGN.md`, and `docs/maps/UI_MAP.md`.
- Check `AGENTS.md` (`Available scripts`) before scripting deterministic tasks; use `.agents/skills/workflow-audit/SKILL.md` for workflow audits.
- Flag assumptions about fields, rules, or unresolved product decisions rather than guessing silently.
