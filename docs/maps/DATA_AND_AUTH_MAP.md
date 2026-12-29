# CaseTrack Data, Auth & Commands Map

Compact lookup for CaseTrack's 8 Eloquent models, ratified constants, middleware pipeline, policy rules, event listeners, and CLI commands.

Related maps: `docs/maps/FEATURE_MAP.md` and `docs/maps/UI_MAP.md`.

---

## 1. Models & Relationships (`app/Models/`)

| Model | Table | Key Relationships | Scopes & Key Helpers |
|---|---|---|---|
| `app/Models/Role.php` | `roles` | `hasMany(User)` | `default()`, `investigatorRule()`, `assignableInvestigatorRule()`, `selectableRoleRule()` |
| `app/Models/User.php` | `users` | `belongsTo(Role)`, `belongsTo(User, 'approved_by')`, `hasMany(CaseModel, 'investigator_id')`, `hasMany(AuditLog)` | `scopeApproved()`, `workloadCapacityScore()`, `passwordRules()`, `hasRole()`, `isSupervisor()`, `isInvestigator()`, `isAdmin()`, `fullName`, `initials` |
| `app/Models/CaseModel.php` | `cases` (`SoftDeletes`) | `belongsTo(User, 'investigator_id')`, `hasOne(CaseTimeline)`, `hasMany(Victim\|Respondent\|Complainant\|AuditLog)` | `scopeActive()`, `scopeVisibleTo()`, `scopeFilteredBy()`, `matchesSearch()`, `complexityWeightRules()`, `statusRulesFor()`, `docketPhase` |
| `app/Models/CaseTimeline.php` | `case_timelines` | `belongsTo(CaseModel, 'case_id')` (1:1 unique) | `chronologyRules()` |
| `app/Models/Complainant.php` | `complainants` | `belongsTo(CaseModel, 'case_id')` | — |
| `app/Models/Victim.php` | `victims` | `belongsTo(CaseModel, 'case_id')` | — |
| `app/Models/Respondent.php` | `respondents` | `belongsTo(CaseModel, 'case_id')` | — |
| `app/Models/AuditLog.php` | `audit_logs` (`CREATED_AT = 'timestamp'`, no `UPDATED_AT`) | `belongsTo(User)`, `belongsTo(User, 'target_user_id')`, `belongsTo(CaseModel)` | `record()`, `extensionHistoryDetails()`, `scopeFilteredBy()` |

---

## 2. Ratified Constants

- **`Role` (`app/Models/Role.php`):** `INVESTIGATOR`, `SUPERVISOR`, `ADMIN`; `CASE_HANDLING = [INVESTIGATOR, SUPERVISOR]`; `ALL = [INVESTIGATOR, SUPERVISOR, ADMIN]`.
- **`User` (`app/Models/User.php`):** `REGISTRATION_PENDING`, `REGISTRATION_APPROVED`, `REGISTRATION_REJECTED`.
- **`CaseModel` (`app/Models/CaseModel.php`):** `STATUS_DOCKETED`, `STATUS_UNDER_INVESTIGATION`, `STATUS_FOR_REVIEW`, `STATUS_CLOSED`; `STATUS_COLOURS`.
- **`CaseDeadlineService` (`app/Services/CaseDeadlineService.php`):** `STATUS_OVERDUE`, `STATUS_DUE_SOON`, `STATUS_ON_TRACK`, `STATUS_SUBMITTED`.
- **`AuditLog` (`app/Models/AuditLog.php`):** 36 constants in `AuditLog::ACTIONS` covering case CRUD, people edits, classification changes, on-behalf edits, reassignment, timelines, torture extensions, closure/reopening, exports, imports, registrations, account management, self-service password changes, ratings, recovery reconciliation, logins, lockouts, and access denials. Legacy filter-only constants: `ACTION_UPDATE`, `ACTION_CLOSURE_PROPOSED`, `ACTION_CLOSURE_CONFIRMED`, `ACTION_CLOSURE_REJECTED`.

---

## 3. Authorization & Middleware Pipeline

### Middleware (`bootstrap/app.php` & `app/Http/Middleware/`)
- **Global prepended:**
  - `app/Http/Middleware/PreventResponseCaching.php` — adds `Cache-Control: no-store, private` to every response.
  - `app/Http/Middleware/AddSecurityHeaders.php` — adds `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer`, `Permissions-Policy`, strict `Content-Security-Policy` (`script-src 'self'`), and conditional HTTPS `Strict-Transport-Security`.
- **Appended to `web`:**
  - `app/Http/Middleware/EnsureAccountIsActive.php` — logs out and redirects immediately if an authenticated user is deactivated or not approved.
  - `app/Http/Middleware/EnsurePasswordIsChanged.php` — redirects users with `must_change_password = true` to `/password/change` (allowing only password change and logout).
- **Route alias `role`:** `app/Http/Middleware/EnsureUserHasRole.php` — enforces role membership on route groups (`role:Investigator,Supervisor`, `role:Supervisor`, `role:Admin`).
- **Route alias `submission`:** `app/Http/Middleware/PreventDuplicateSubmissions.php` — wraps `app/Services/SubmissionService.php` to prevent duplicate POST/PUT/DELETE replays using `_submission_id` receipts and locked authorization re-checks.

### Per-Record Policy (`app/Policies/CaseModelPolicy.php`)
- `create`, `viewAny`: `Role::CASE_HANDLING` (Investigator or Supervisor).
- `view`, `update`: Supervisor (all cases) or assigned Investigator (`investigator_id === $user->id`).
- `delete`, `reassign`: Supervisor only.
- `changeClosure`: Assigned Investigator only.
- Admin pages and `/workload` have no per-case decisions and use `role:` middleware alone.

### Global Exception & Event Hooks
- **`bootstrap/app.php`:**
  - `report`: sanitizes `Database\QueryException` logs (metadata/SQLSTATE only, never SQL bindings).
  - `render`: records `AuditLog::ACTION_ACCESS_DENIED` transactionally for authenticated HTTP 403 / `AuthorizationException` denials.
- **`app/Providers/AppServiceProvider.php`:**
  - `Illuminate\Auth\Events\Login` → `AuditLog::ACTION_LOGIN` (approved + active accounts only).
  - `Illuminate\Auth\Events\Lockout` → `AuditLog::ACTION_LOGIN_LOCKOUT` (when username resolves to an approved + active account).

---

## 4. Services & Support Classes

- `app/Services/AccountCredentialService.php` — Transactional password reset (`must_change_password = true`), self-service password change, remember-token rotation, session revocation, and audit entries.
- `app/Services/BackupStatusReader.php` + `app/Support/Backup/BackupStatus.php` — Read-only sanitized backup status parsing for Admin monitoring.
- `app/Services/CaseAnalyticsService.php` — Clearance Rate and Disposition Time period metrics.
- `app/Services/CaseDeadlineService.php` — Single source of truth for 30/60/90/120-day statutory deadline arithmetic.
- `app/Services/CaseImportService.php` — CSV/XLSX import parsing and validation (batch creation runs in `CaseImportController::store()`).
- `app/Services/CaseProfileService.php` — Retrospective K-means clustering for the read-only Case Profiles report.
- `app/Services/ChrMonitoringExportService.php` — CHR Region VIII monitoring worksheet formatting and Excel export.
- `app/Services/EphemeralDataPruner.php` — Prunes aged completed submission receipts and expired DB cache rows.
- `app/Services/SubmissionService.php` — Transactional idempotency receipt storage and locked replay handling.
- `app/Services/SyntheticRecoveryService.php` — Synthetic-only backup recovery account reconciliation.
- `app/Casts/EncryptedNullableInt.php` — Eloquent cast encrypting nullable integer attributes (`victims.age`, `respondents.age`) with `Crypt::encryptString()`.
- `app/Support/AlertsCalendar.php` — Month/day parsing helpers for the deadline alerts calendar view.
- `app/Support/AuditLogIntegrity.php` — Tamper-evident `audit_logs` HMAC-SHA256 hash chaining (`prev_hash`/`row_hash`), serialized `audit_log_chain_state` tip locking, migration backfill, and verification.
- `app/Support/ColumnEncryption.php` — Authoritative inventory of encrypted live DB columns, idempotent migration backfill/rollback helpers, and `APP_KEY` rotation re-encryption.
- `app/Support/MultiValueFilter.php` — Normalizes multi-value and legacy single-value query filter parameters for `whereIn` filtering and removable filter chips.

---

## 5. Artisan Commands & Schedule

| Command | Implementation | Purpose |
|---|---|---|
| `php artisan make:admin` | `app/Console/Commands/MakeAdminCommand.php` | CLI-only interactive Admin account provisioning (`ACTION_ACCOUNT_CREATED`). |
| `php artisan users:rotate-password` | `app/Console/Commands/RotatePasswordCommand.php` | Generates random 20-char passwords, revokes sessions, audits `ACTION_ACCOUNT_PASSWORD_RESET`. |
| `php artisan cases:check-torture-deadlines` | `app/Console/Commands/CheckTortureDeadlines.php` | Read-only preflight verifying stored torture deadlines against the 60/90-day prototype rule. |
| `php artisan cases:profile-sensitivity` | `app/Console/Commands/CaseProfileSensitivityCommand.php` | Read-only aggregate Case profiles sensitivity check (`k = 2, 3, 4`, leave-longest-out, `--exclude-import-defaults`, `--json`, zero PII). |
| `php artisan casetrack:prune-ephemeral` | `app/Console/Commands/PruneEphemeralDataCommand.php` | Prunes old completed submission receipts, abandoned staged import files (`>24h`), and expired cache rows; scheduled daily at `02:00` in `routes/console.php`. |
| `php artisan casetrack:reencrypt` | `app/Console/Commands/ReencryptDatabaseColumnsCommand.php` | Re-encrypts live encrypted database columns under the current `APP_KEY` using `APP_PREVIOUS_KEYS` (`--dry-run`, `--force`, `--chunk`). |
| `php artisan casetrack:verify-audit-chain` | `app/Console/Commands/VerifyAuditChainCommand.php` | Verifies the tamper-evident HMAC-SHA256 hash chain across `audit_logs` and its `audit_log_chain_state` tip (`--chunk`). |
