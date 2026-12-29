<p align="left">
  <img src="public/images/casetrack-icon.png" alt="CaseTrack icon" width="56" height="56">
</p>

# CaseTrack

CaseTrack is a standalone internal web application for **investigation case assignment, statutory deadline monitoring, and reporting** built for the Commission on Human Rights (CHR) Region VIII.

It is deterministic and rule-based — not an AI/chatbot or legal decision-making system. A bounded retrospective K-means summary is used only in the read-only **Case profiles** report to group authorized FIR submissions; assignment, statutory deadlines, case status, and legal decisions stay outside clustering.

## Roles & Capabilities

All users are internal staff using username-based authentication (no public users or email-based flows). Authorization is enforced in the backend at both route role middleware and per-record policy layers:

| Role | Scope & key capabilities |
| --- | --- |
| **Investigator** | Works only on assigned cases: case intake, edits, people/timeline updates, CSV/XLSX import for own cases, alerts, reports, and **direct close/reopen** via the dedicated closure action. |
| **Supervisor** | Office-wide case visibility, case intake/import, reassignment, soft deletion, **Workload Capacity Score (WCS)** advisory ranking and performance ratings, deadline alerts (list + read-only calendar), CHR Excel/CSV exports, Analytics, and Case profiles. Cannot close or reopen cases. |
| **Admin** | **Never accesses case data.** Approves/rejects registrations (`/admin/registrations`), manages accounts (`/admin/users`), reviews account audit logs (`/admin/audit-logs`), and reads sanitized backup status (`/admin/backup-status`) to coordinate with operators. |

## Screenshots

*All screenshots below show synthetic sample records seeded by `DemoDataSeeder` (`DEMO-VIII-*` dockets). No real CHR case data is shown.*

| Supervisor Dashboard | Cases Workspace |
| --- | --- |
| ![Supervisor Dashboard](docs/screenshots/supervisor-dashboard.png) | ![Cases Workspace](docs/screenshots/cases-workspace.png) |

**Reports & Analytics (Clearance Rate and Disposition Time)**

![Reports Analytics](docs/screenshots/reports-analytics.png)

## Tech Stack

- **Backend:** PHP 8.4 (`8.4.27+`) and Laravel 12
- **Auth & UI:** `laravel/ui` (Blade views + Bootstrap 5; username-based auth; locally bundled IBM Plex Serif/Sans/Mono)
- **Frontend build & charts:** Vite + Sass (`resources/sass/app.scss`, `resources/js/app.js`) and `chart.js` (`^4.6.4`) for progressive-enhancement charts with no-JS CSS/SVG fallbacks
- **Spreadsheets:** `phpoffice/phpspreadsheet` (CHR Excel/CSV import and monitoring worksheet export)
- **Database:** MariaDB 10.4+ (bundled with XAMPP) — the automated test suite runs on in-memory SQLite (`phpunit.xml`)
- **Quality checks:** PHPUnit, Node.js test runner (`npm run test:js`), Laravel Pint, and Larastan Level 5 (`composer analyse`)

## Prerequisites

Make sure these are installed before setting up the project:

| Tool | Version |
| --- | --- |
| PHP | **8.4.27+** |
| Composer | 2.x |
| Node.js | 18+ (LTS recommended) |
| npm | 9+ |
| MariaDB | 10.4+ (bundled with XAMPP) |

**PHP 8.4.27 is the security floor, not a recommendation** — `composer.json` declares `"php": "^8.4"` and `vendor/composer/platform_check.php` aborts with a 500 on anything below `8.4.0`, while PHP releases below `8.4.27` are affected by CVE-2026-109618 and CVE-2026-109619. If `php -v` reports below `8.4.27`, upgrade it rather than working around it.

## Setup Instructions (fresh clone)

1. **Clone the repo**

   ```bash
   git clone <repo-url> CaseTrack
   cd CaseTrack
   ```

2. **Install PHP dependencies**

   ```bash
   composer install
   ```

3. **Install JS dependencies**

   ```bash
   npm install
   ```

4. **Copy the environment file**

   ```bash
   cp .env.example .env
   ```

5. **Generate the app key**

   ```bash
   php artisan key:generate
   ```

6. **Set up the database**

   The app runs on **MariaDB** (XAMPP's bundled database, not a separate MySQL install). `.env.example` already carries the right driver and port for this project's setup — confirm your `.env` matches:

   ```dotenv
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3307
   DB_DATABASE=casetrack
   DB_USERNAME=root
   DB_PASSWORD=
   ```

   (`DB_CONNECTION=mysql` is correct for MariaDB — Laravel's MySQL driver speaks MariaDB's wire protocol natively.) Port `3307` is used for XAMPP's MariaDB when a standalone MySQL instance holds `3306`; adjust if your local database listens on another port.

   Create the schema (via phpMyAdmin or `CREATE DATABASE casetrack;`), then run migrations:

   ```bash
   php artisan migrate
   ```

   **The test suite never touches this database.** `phpunit.xml` pins `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:`, so `php artisan test` builds a fresh in-memory SQLite database on every run. Only browser-driven work reaches MariaDB.

7. **Build front-end assets**

   For local development with hot reload:

   ```bash
   npm run dev
   ```

   Or a one-off production build:

   ```bash
   npm run build
   ```

8. **Start the app**

   ```bash
   php artisan serve
   ```

   Visit [http://127.0.0.1:8000](http://127.0.0.1:8000) — it redirects to `/login`.

   **A fresh database has no Admin account, so registering alone will not get you in.** `/register` creates a `pending` account that cannot log in until an Admin approves it, and there is deliberately no web route to create the first Admin. Bootstrap one from the shell first:

   ```bash
   php artisan make:admin
   ```

   Log in as that Admin to approve signups at `/admin/registrations`. For local development only (both seeders refuse to run outside `local`/`testing`), you can seed baseline accounts (`admin`, `supervisor`, `investigator`, password `password123`) with `php artisan db:seed`, or seed synthetic demo accounts and 42 `DEMO-VIII-*` cases (including 30 YTD FIR submissions across three profiles):

   ```bash
   php artisan db:seed --class=DemoDataSeeder
   ```

## Double-click local startup (Windows/XAMPP)

After completing setup, double-click **Open CaseTrack.cmd** in the project folder. It starts XAMPP MariaDB on port `3307` and CaseTrack on [http://127.0.0.1:8000/login](http://127.0.0.1:8000/login), then opens your default browser. Existing matching services are reused. You can create a Windows desktop shortcut (`.lnk`) pointing to the `.cmd` and set its icon to `public/images/casetrack-icon.ico` (CaseTrack's gold-and-navy CT mark) via **Properties > Change Icon**. Recreate the shortcut if the folder moves.

The launcher requires `C:\xampp`, PHP `8.4.27+`, configured local `.env` settings, and built assets from `npm run build` (stop Vite first; a leftover `public/hot` file is reported as an error). It does not install dependencies, migrate/seed, or log in. Keep the minimized PHP window and MariaDB running while using CaseTrack, and close them when done.

## Pulling changes into an existing clone

`public/build` is **not committed** (see `.gitignore`), so compiled CSS and JS exist only on machines that have built them. After pulling a branch, rebuild before trusting what you see:

```bash
composer install
npm install
php artisan migrate
npm run build
```

For day-to-day local work, `npm run dev` replaces `npm run build`.

**Why this matters:** A *missing* build fails loudly (`Vite manifest not found`), whereas a *stale* build silently serves old CSS/JS. `php artisan test` includes `tests/Feature/AssetsAreBuiltTest.php`, which fails if `public/build` is missing or older than files under `resources/sass` or `resources/js` (skipped while `npm run dev` is running). Blade templates, PHP classes, and routes never need an asset rebuild.

## Key Features & Workflows

### Workload Capacity Score (WCS) & Case Lifecycle
- **Advisory WCS:** `WCS = sum(complexity_weight * (2 - performance_rating))` over active (non-`Closed`, non-deleted) cases. Complexity is human-entered (`1–5`) and performance rating is supervisor-entered (`0.1–1.0`). WCS suggests assignees; it never auto-assigns.
- **Statuses & direct closure:** The four ratified statuses are `Docketed`, `Under investigation`, `For review`, and `Closed`. Only the assigned Investigator can close or reopen a case (`PUT /cases/{case}/closure`); ordinary edits cannot cross the `Closed` boundary. Cases are soft-deleted, never hard-deleted.
- **Transactional auditing & locking:** State-changing mutations write an `AuditLog` entry inside the same database transaction, use optimistic locking (`lock_version`), and carry duplicate-submission protection (`submission_receipts`).

### Cases, Dashboards, Statutory Deadlines, Alerts & Reports
- **Role dashboards (`/home`):** Investigator, Supervisor, and Admin dashboards surface role-scoped urgency KPIs, YTD Analytics snapshots, a Case profiles entry card, Supervisor workload summaries, and Admin registration/audit/sanitized backup status.
- **Cases view & editing:** Opens as a polished folder grid (investigator initials pills, 5-bar complexity meters, four-hue status badges) with a List toggle (session-remembered), a slide-over **Case drawer** for fast inspection/editing, sticky header actions, and multi-select filter dropdowns with removable chips. Create/edit forms feature floating labels, segmented torture-classification toggles (`Unknown`/`Yes`/`No`), an interactive 5-segment Complexity Weight bar picker, clickable section progress, sticky Save bars, and bottom-right 5-rule toast notifications. Supervisors must enter an audit reason when editing or updating timelines.
- **Statutory deadlines (30 / 60 / 120-day):** Centralized in `App\Services\CaseDeadlineService`. Confirmed torture cases receive the **60-day RORP** milestone; `Unknown` classification is explicitly marked not evaluated. The timeline editor can record an **externally granted 30-day extension** (with required approval reference/note), using the approved prototype assumption of **90 calendar days from docketing** — this assumption still requires CHR validation before office adoption. CaseTrack records grants and never approves them.
- **Alerts & Deadline Calendar:** `/alerts` tracks overdue, due-soon (14-day window), and on-track active cases with clickable triage KPI tiles, multi-select urgency/investigator filters, a prioritized **List** view, and a read-only **Calendar** view (`/alerts?view=calendar`).
- **Reports, Exports, Analytics & Case Profiles:**
  - **CHR monitoring worksheet (`/reports`):** Previews monitoring fields with **Download CHR Excel** (one sheet per investigator in CHR template layout) and the eleven-column **CSV** export, both role-scoped. The Excel export is a monitoring report, **not** a database backup.
  - **Analytics (`/reports/analytics`):** Period Clearance Rate and Disposition Time derived from FIR submission dates, rendered with Chart.js horizontal bar and doughnut charts plus no-JS CSS/SVG fallbacks.
  - **Case profiles (`/reports/analytics/case-profiles`):** Read-only retrospective K-means grouping of authorized FIR submissions by complexity, party count, and docket-to-FIR duration, with FIR-time complexity/party snapshots, import-default provenance notices, 3-up Profile Overview cards, a common-axis Chart.js FIR-duration range chart, Supervisor multi-investigator filtering and breakdown, a **`By complexity (1–5)`** comparison/fallback view, and the aggregate-only `cases:profile-sensitivity` pilot CLI.

### Case Imports
- Three-step workflow (`Upload → Preview & verify → Import`) accepting the native CHR monitoring XLSX workbook (merged headers) or flat CSV/XLSX files up to **20 MB**. Reads only the active worksheet, previews new cases before saving, rejects existing dockets, defaults missing status to `Docketed` and complexity to `3` (flagging `complexity_defaulted_on_import`), and leaves torture classification `Unknown`.
- Supervisors can pick a fallback investigator when the sheet has a blank heading (existing workbook names are never overridden); Investigators can import only their own cases.
- Extension request dates and 120th-day ROP submission dates are stored separately and never grant an extension or mark FIR submitted.
- Configure serving PHP (not only CLI PHP) and restart the web server to support 20 MB uploads:

```ini
upload_max_filesize = 20M
post_max_size = 24M
```

## Deployment (office HTTPS)

Office deployment targets **Windows/XAMPP Apache 2.4 (`mod_php`, PHP 8.4.27+)** and still requires CHR IT installation inputs, security review, and formal adoption approval. Full instructions live in [deployment/README.md](deployment/README.md).

High-level flow:
1. **Collect CHR IT inputs** — dedicated internal DNS hostname, TLS certificate full chain + private key, CA trust rollout plan, and dedicated MariaDB credentials.
2. **Prepare a clean release** — run `composer install --no-dev --prefer-dist --optimize-autoloader`, `npm ci`, and `npm run build`; exclude `.env`, `public/hot`, and dev tooling.
3. **Generate & validate Apache HTTPS config (dry run)** — run `deployment/windows/Setup-CaseTrackHttps.ps1` without `-Apply` to inspect generated config and vhost mappings; apply only after IT approval and reload Apache separately.
4. **Initialize or upgrade the database** — configure production `.env`, run `php artisan migrate --force` (and `RoleSeeder` + `make:admin` on a fresh database only; never `migrate:fresh` or `DemoDataSeeder`).
5. **Run the torture-deadline preflight gate before `php artisan up`** — run `php artisan cases:check-torture-deadlines` (nonzero exit blocks rollout until authorized correction), cache config/views (`config:cache`, `view:cache`), and complete office-client acceptance checks.

To run the isolated local HTTPS verification harness on a dev machine (does not alter installed Apache or MariaDB):

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File deployment/windows/Test-CaseTrackHttps.ps1
```

## Backup and recovery

Backup files, encryption keys, and recovery commands remain **outside the web app** and are executed by an authorized shell operator (requires PHP's `sodium` extension via `-d extension=php_sodium.dll` on Windows). Admins can read sanitized status at `/admin/backup-status` to coordinate follow-up without gaining OS, database, backup-file, or restore privileges.

- **Office planning runbook & MariaDB procedures:** [deployment/BACKUP_RECOVERY.md](deployment/BACKUP_RECOVERY.md) (writer freeze, parameterized `mysqldump`/`mysql` templates, encryption/key custody, isolated restore, and security reconciliation).
- **Local synthetic encrypted toolkit & drill record:** [deployment/BACKUP_IMPLEMENTATION.md](deployment/BACKUP_IMPLEMENTATION.md) (`deployment/backup/run.php`, `deployment/reconcile-synthetic.php`, failure/retry contract, and verified synthetic drill results). Office operation is **not** approved by that synthetic drill; CHR still needs to approve storage, operators, retention, and recovery targets.

## Project Structure

Beyond the `laravel/ui` scaffold, the app is organized by feature:

- `app/Http/Controllers/Auth/` — username-based login, registration, and password-confirmation controllers (email reset/verify disabled; schema has no email column)
- `app/Http/Controllers/` — `HomeController` (role dashboard router); `CaseController`, `CaseTimelineController`, `CaseImportController` (case CRUD, direct closure/reopening, timelines, CSV/XLSX import); `AlertController` (deadline list & read-only calendar); `ReportController`, `AnalyticsController` (monitoring worksheet, CHR Excel/CSV exports, analytics, read-only Case profiles); `WorkloadController` (WCS ranking & ratings); `RegistrationApprovalController`, `UserAccountController`, `AuditLogController`, `BackupStatusController` (Admin-only)
- `app/Http/Middleware/` — `EnsureUserHasRole`, `EnsureAccountIsActive`, `PreventDuplicateSubmissions`, `PreventResponseCaching`
- `app/Http/Requests/` — dedicated Form Request validation classes for cases, timelines, imports, reports, ratings, and account mutations
- `app/Models/` — `CaseModel` (maps to `cases`), `User`, `Role`, `AuditLog`, `CaseTimeline`, `Victim`, `Respondent`, `Complainant`
- `app/Policies/CaseModelPolicy.php` — per-case authorization (`view`, `update`, `delete`, `reassign`, `changeClosure`), wired via `authorizeResource()`
- `app/Services/` — `CaseDeadlineService` (sole statutory deadline calculator), `CaseImportService`, `ChrMonitoringExportService`, `CaseAnalyticsService`, `CaseProfileService`, `EphemeralDataPruner`, `SubmissionService`, `AccountCredentialService`, `BackupStatusReader`, `SyntheticRecoveryService`
- `app/Support/` — `AlertsCalendar.php`, `MultiValueFilter.php`, and `Backup/BackupStatus.php`
- `app/Console/Commands/` — `make:admin` (sole Admin provisioning path), `users:rotate-password`, `cases:check-torture-deadlines`, `casetrack:prune-ephemeral` (scheduled daily at `02:00`), `cases:profile-sensitivity`
- `resources/views/` — feature folders (`cases/`, `alerts/`, `reports/`, `workload/`, `admin/`, `auth/`, `partials/`) sharing `layouts/app.blade.php` and `layouts/guest.blade.php`
- `resources/sass/` & `resources/js/` — Bootstrap SCSS overrides (`_variables.scss`, `_casetrack.scss`) and progressive enhancements (`case-drawer.js`, `charts.js`, `toasts.js`, `password-controls.js`, `form-progress.js`, `complexity-picker.js`, `multi-select.js`, `submission-feedback.js`, `filter-controls.js`, `worksheet-zoom.js`)
- `routes/web.php` — role-gated groups (`role:Investigator,Supervisor`, `role:Supervisor`, `role:Admin`) plus `Auth::routes()`
- `database/migrations/` — cases, parties, timelines (including 60-day RORP, CHR actual dates, and FIR-time profile snapshots), operational indexes, `audit_logs`, `submission_receipts`, roles/account status (legacy `is_staff` removed), and Laravel default tables
- `database/seeders/` — `RoleSeeder`, `DatabaseSeeder`, `DemoDataSeeder` (demo/default seeders refuse to run outside `local`/`testing`)

## Common Commands

```bash
python scripts/verify-local.py                                  # full local verification (diff check, Pint, PHPUnit + Sodium, Larastan, JS tests)
php -d extension=php_sodium.dll vendor/bin/phpunit              # full PHPUnit suite on Windows (including Sodium tests & asset freshness)
php artisan test                                                # PHPUnit suite (skips/fails Sodium backup tests when php_sodium.dll is off)
composer analyse                                                # Larastan Level 5 static analysis (matches CI)
npm run test:js                                                 # run JavaScript unit tests (node --test)
./vendor/bin/pint --test                                        # check PHP code formatting (matches CI)
npm run build                                                   # rebuild assets after changes under resources/sass or resources/js
npm run dev                                                     # watch and rebuild assets during development
php artisan route:list                                          # list all routes
php artisan migrate:fresh                                       # reset local dev database (NEVER run in production)
php artisan make:admin                                          # provision an Admin account (no web route exists)
php artisan cases:check-torture-deadlines                       # read-only preflight for 60/90-day torture deadline conflicts
php artisan casetrack:prune-ephemeral --dry-run                 # preview pruning of aged submission receipts and expired DB cache rows
php artisan cases:profile-sensitivity --from=2026-01-01 --to=2026-12-31  # read-only aggregate Case profiles sensitivity check (zero PII)

# generate a new password for an account and end its active sessions
php artisan users:rotate-password <username> --actor=<you>
```

*Note:* On Windows/XAMPP, `php_sodium.dll` is disabled in global `php.ini`, so running backup/reconciliation tests requires `-d extension=php_sodium.dll` (handled automatically by `python scripts/verify-local.py`).

## Running with Docker

An optional, additive alternative to host XAMPP — app (`php:8.4.27-cli`) + database (`mariadb:10.4`) in containers, using a separate database from host XAMPP:

```bash
cp .env.docker .env
docker compose up -d --build
docker compose exec app php artisan migrate
```

Visit [http://localhost:8000/login](http://localhost:8000/login). First boot installs dependencies and builds assets automatically. Seed synthetic demo accounts with `docker compose exec app php artisan db:seed --class=DemoDataSeeder`.

Notes:
- The dev container runs as **root** (acceptable for a local dev container only, not for production).
- The database publishes on **`127.0.0.1:3308`** to avoid conflicting with XAMPP (`3307`) or standalone MySQL (`3306`).
- `node_modules` uses its own container volume so Linux binaries do not collide with Windows host binaries.
- `docker compose down -v` stops everything and removes the Docker database volume.

## Switching back to XAMPP (from Docker)

```bash
cp .env.xampp .env
php artisan key:generate
```

- Start XAMPP MariaDB first (XAMPP Control Panel or `C:\xampp\mysql_start.bat`); `.env.xampp` targets port **`3307`**.
- Use a patched PHP `8.4.27+` runtime (e.g. `C:\xampp\php\php.exe` on `PATH`), then run `php artisan serve`.
- No asset rebuild is needed when switching `.env`.

## Documentation

| Document | Purpose |
| --- | --- |
| [PRODUCT.md](PRODUCT.md) | Roles, product scope, deterministic rules, and accessibility standards |
| [DESIGN.md](DESIGN.md) | Visual identity, typography, palette, and UI guidelines |
| [CONTRIBUTING.md](CONTRIBUTING.md) | Branching strategy (`main`, `develop`, `feature/*`) and checkpoint promotion |
| [deployment/README.md](deployment/README.md) | Office Windows/XAMPP HTTPS deployment runbook and release gate |
| [deployment/BACKUP_RECOVERY.md](deployment/BACKUP_RECOVERY.md) | Office backup, MariaDB capture/restore templates, and security reconciliation |
| [deployment/BACKUP_IMPLEMENTATION.md](deployment/BACKUP_IMPLEMENTATION.md) | Local encrypted synthetic backup/recovery toolkit and drill record |
| [docs/figures/README.md](docs/figures/README.md) | System context, data-flow, use-case, activity, and ERD diagrams |
| [docs/TORTURE_DEADLINE_STATUS.md](docs/TORTURE_DEADLINE_STATUS.md) | Current 60/90-day torture deadline rules, evidence, and open CHR checks |
| [CASE_PROFILES_PILOT.md](CASE_PROFILES_PILOT.md) | Case profiles methodology, sensitivity CLI usage, and CHR staff pilot worksheet |
| [docs/maps/FEATURE_MAP.md](docs/maps/FEATURE_MAP.md) | Feature-to-route, policy, controller, service, audit, and test lookup |
| [docs/maps/UI_MAP.md](docs/maps/UI_MAP.md) | Role screens, Blade views, shared partial props, JS/SCSS assets, and browser checks |
| [docs/maps/DATA_AND_AUTH_MAP.md](docs/maps/DATA_AND_AUTH_MAP.md) | Models, ratified constants, middleware/policy stack, listeners, and CLI commands |
| [docs/KNOWN_TRADEOFFS.md](docs/KNOWN_TRADEOFFS.md) | Accepted engineering shortcuts and triggers for revisiting them |

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the branching strategy — `main` is checkpoint-only, `develop` is the working trunk, and features branch off `develop` and merge with `--no-ff`.
