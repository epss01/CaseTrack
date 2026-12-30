# CaseTrack UI Map

Fast lookup from user-visible screens and UI elements to Blade views, shared partials, JavaScript modules, Sass sections, and local browser verification steps. Visual tokens, typography, and WCAG 2.1 AA rules live in `DESIGN.md` (do not duplicate them here).

Related maps: `docs/maps/FEATURE_MAP.md` and `docs/maps/DATA_AND_AUTH_MAP.md`.

---

## 1. Layouts & Error Surfaces

- `resources/views/layouts/app.blade.php` — Authenticated workspace layout (navy top bar, role-based nav links, right-aligned initials avatar dropdown, mounted `cases.partials.drawer` and `partials.toast-stack`, Vite bundle).
- `resources/views/layouts/guest.blade.php` — Split-panel guest auth layout (45% navy identity / 55% form at `>= 992px`, optional `@yield('auth_form_class')`, `partials.toast-stack`).
- `resources/views/errors/413.blade.php` — Upload-too-large error view (`layouts.app`).
- `resources/views/home.blade.php` — Fallback landing view for authenticated users with no recognized role.

---

## 2. Screens by Role Navigation

### Guest / Auth
| Screen | URL | Blade View |
|---|---|---|
| Login | `/login` | `resources/views/auth/login.blade.php` |
| Registration | `/register` | `resources/views/auth/register.blade.php` |
| Change Password | `/password/change` | `resources/views/auth/passwords/change.blade.php` |

### Investigator & Supervisor (Case Handling)
Nav destinations: **Dashboard**, **Cases** (with contextual **Import**), **Alerts**, **Reports** (sub-tabs: **Monitoring / Case List**, **Analytics**, **Case Profiles**).

| Screen | URL | Blade View |
|---|---|---|
| Investigator Dashboard | `/home` (Investigator) | `resources/views/dashboard.blade.php` |
| Cases List (Table / Folder view) | `/cases` | `resources/views/cases/index.blade.php` |
| New Case Intake | `/cases/create` | `resources/views/cases/create.blade.php` |
| Case Details | `/cases/{case}` | `resources/views/cases/show.blade.php` |
| Edit Case | `/cases/{case}/edit` | `resources/views/cases/edit.blade.php` |
| Edit Case Timeline | `/cases/{case}/timeline/edit` | `resources/views/cases/timeline.blade.php` |
| Bulk Import Upload | `/cases/import` | `resources/views/cases/import/create.blade.php` |
| Bulk Import Preview | `/cases/import/preview` | `resources/views/cases/import/preview.blade.php` |
| Deadline Alerts (List & Calendar) | `/alerts` | `resources/views/alerts/index.blade.php` (`resources/views/alerts/calendar.blade.php`) |
| Reports & CHR Worksheet | `/reports` | `resources/views/reports/index.blade.php` |
| Printable Case Report | `/reports/cases/{case}` | `resources/views/reports/show.blade.php` |
| Analytics (Clearance & Disposition) | `/reports/analytics` | `resources/views/reports/analytics.blade.php` |
| Case Profiles (K-means) | `/reports/analytics/case-profiles` | `resources/views/reports/case-profiles.blade.php` |

*(Embedded sub-view: `resources/views/cases/import/assignment-note.blade.php` is included by both import views.)*

### Supervisor-Only
Additional nav destination: **Workload**.

| Screen | URL | Blade View |
|---|---|---|
| Supervisor Dashboard | `/home` (Supervisor) | `resources/views/supervisor-dashboard.blade.php` |
| Workload & Performance Ratings | `/workload` | `resources/views/workload/index.blade.php` |
| Confirm Delete Case | `/cases/{case}/delete` | `resources/views/cases/confirm-delete.blade.php` |
| Reassign Case / Edit Docket No. | `/cases/{case}/reassign` | `resources/views/cases/reassign.blade.php` |

### Admin-Only
Nav destinations: **Dashboard**, **Registrations**, **Accounts**, **Audit Log**, **Backup status**. Never includes case links.

| Screen | URL | Blade View |
|---|---|---|
| Admin Dashboard | `/home` (Admin) | `resources/views/admin/dashboard.blade.php` |
| Pending Registrations | `/admin/registrations` | `resources/views/admin/registrations.blade.php` |
| User Accounts | `/admin/users` | `resources/views/admin/users.blade.php` |
| Audit Logs | `/admin/audit-logs` | `resources/views/admin/audit-logs.blade.php` |
| Backup Status (Read-Only) | `/admin/backup-status` | `resources/views/admin/backup-status.blade.php` |

---

## 3. Shared Blade Partials & Prop Contracts

### General (`resources/views/partials/`)
- `resources/views/partials/dashboard-analytics-snapshot.blade.php` — `$metrics`, `$periodFrom`, `$periodTo`, `$officeWide`
- `resources/views/partials/dashboard-case-profiles-card.blade.php` — `$profileSummary`, `$periodFrom`, `$periodTo`, `$officeWide`
- `resources/views/partials/deadline-badge.blade.php` — `$status` (`CaseDeadlineService::STATUS_*`)
- `resources/views/partials/empty-state.blade.php` — `$title`, optional `$description`, `$icon`, `$actionUrl`, `$actionLabel`, `$actionClass`, `$actionGroup`, `$compact`, `$tone`, `$emptyGroup`, `$hidden`
- `resources/views/partials/filter-controls.blade.php` — `$panelId`, `$activeFilters`, optional `$activeChips`, `$clearUrl`, `$summaryTarget`, `$summaryOnly`
- `resources/views/partials/filter-summary.blade.php` — `$activeFilters` or `$activeChips`, optional `$clearUrl`, `$summaryTarget`
- `resources/views/partials/form-progress.blade.php` — `$sections`, optional `$label`
- `resources/views/partials/icon.blade.php` — `$name`, optional `$class`, `$width`, `$height`
- `resources/views/partials/import-stepper.blade.php` — `$step` (`1|2|3`)
- `resources/views/partials/info-toggle.blade.php` — `$helpId`, `$helpLabel`
- `resources/views/partials/investigator-pill.blade.php` — `$investigator`, optional `$prefixLabel`, `$class`
- `resources/views/partials/multi-select.blade.php` — `$id`, `$name`, `$label`, `$options`, `$selected`, optional `$placeholder`, `$errorKey`
- `resources/views/partials/needs-attention.blade.php` — `$attentionRows`, `$officeWide`, `$untrackedCount`
- `resources/views/partials/password-checklist.blade.php` — `$id`, `$sourceId`, optional `$confirmId`, `$visible`
- `resources/views/partials/status-distribution.blade.php` — `$counts` (`Collection`), `$total` (`int`)
- `resources/views/partials/submission-id.blade.php` — no props (hidden UUID `_submission_id`)
- `resources/views/partials/submit-label.blade.php` — `$label`, `$pending`
- `resources/views/partials/toast-stack.blade.php` — no props (renders session flash toasts with 5-rule stack)
- `resources/views/partials/unassessable-deadlines.blade.php` — `$untrackedCount`
- `resources/views/partials/unclassified-deadlines.blade.php` — `$unclassifiedCount`

### Cases (`resources/views/cases/partials/`)
- `resources/views/cases/partials/closure-dialog.blade.php` — `$case`
- `resources/views/cases/partials/complainant-row.blade.php` — `$index`, `$row`, optional `$editing`
- `resources/views/cases/partials/complexity-picker.blade.php` — `$selected`, optional `$idPrefix`, `$helpText`
- `resources/views/cases/partials/drawer.blade.php` — no props (slide-over drawer shell mounted in `layouts/app.blade.php`)
- `resources/views/cases/partials/drawer-show.blade.php` — `$case`, `$milestones`, `$caseDeadlineStatus`, `$tortureMilestone`, `$extensionHistory` (rendered by `CaseController@show` when `X-CaseTrack-Drawer: 1`)
- `resources/views/cases/partials/edit-people.blade.php` — `$case`
- `resources/views/cases/partials/extension-history.blade.php` — `$extensionHistory`, `$timeline`, `$case`
- `resources/views/cases/partials/investigator-options.blade.php` — `$investigators`, `$selected`
- `resources/views/cases/partials/party-row.blade.php` — `$group`, `$index`, `$row`, `$optional`, optional `$editing`
- `resources/views/cases/partials/person-removal.blade.php` — `$group`, `$index`, `$row`, `$prefix`, optional `$editing`
- `resources/views/cases/partials/record-label-help.blade.php` — optional `$contentOnly`
- `resources/views/cases/partials/status-badge.blade.php` — `$status`
- `resources/views/cases/partials/status-options.blade.php` — `$case`, `$selected`
- `resources/views/cases/partials/torture-deadline.blade.php` — `$case`, `$tortureMilestone`
- `resources/views/cases/partials/weight-meter.blade.php` — `$weight` (`1..5`)

### Reports (`resources/views/reports/partials/`)
- `resources/views/reports/partials/excluded-submissions.blade.php` — `$report`, `$expandedSection`, `$activeQueryBase`
- `resources/views/reports/partials/filter-controls.blade.php` — `$filters`, `$investigators`, `$panelId`, optional `$filterDefaults`, `$clearUrl`, `$summaryTarget`, `$summaryOnly`
- `resources/views/reports/partials/navigation.blade.php` — no props (uses `request()->routeIs(...)`)
- `resources/views/reports/partials/profile-cases-table.blade.php` — `$members`, `$sectionKey`, `$anchorId`, `$activeQueryBase`, `$showInvestigatorColumn`, `$regionLabel`, `$tableLabel`, optional `$expandedSection`
- `resources/views/reports/partials/worksheet.blade.php` — `$rows`, `$officeWide`

---

## 4. JavaScript & Sass Assets

### Vite Entry Points (`vite.config.js`)
- `resources/js/app.js` — Imports `bootstrap.js`, `toasts.js`, `password-controls.js`, `form-progress.js`, `complexity-picker.js`, `multi-select.js`, `submission-feedback.js`, `filter-controls.js`, `worksheet-zoom.js`, `case-drawer.js`, `case-people.js`, `charts.js`.
- `resources/js/bootstrap.js` — Loads Bootstrap 5 JS and configures `window.axios`.
- `resources/js/toasts.js` — 5-rule bottom-right toast stack (hover/focus pause, reading-speed duration, stack + fan-out, duplicate count badge, persistent errors, sticky-bar offset). Tested in `tests/JavaScript/toasts.test.js`.
- `resources/js/password-controls.js` — Password visibility toggles, live 5-rule password requirements checklist, and Admin Reset Password modal wiring. Tested in `tests/JavaScript/password-controls.test.js`.
- `resources/js/form-progress.js` — Live clickable section completion tracker for long case forms and sticky-bar status sync. Tested in `tests/JavaScript/form-progress.test.js`.
- `resources/js/complexity-picker.js` — Interactive 5-segment cumulative Complexity Weight bar picker with hover preview and live readout. Tested in `tests/JavaScript/complexity-picker.test.js`.
- `resources/js/multi-select.js` — Multi-select checkbox dropdowns with live stacked removable chips. Tested in `tests/JavaScript/multi-select.test.js`.
- `resources/js/filter-controls.js` — Tooltips (`[data-filter-toggle]`, `[data-view-toggle]`, `[data-ui-tooltip]`), filter collapse `aria-expanded` / summary sync, `.filters-ready` progressive enhancement.
- `resources/js/submission-feedback.js` — Double-submit guard (`form[data-submit-feedback]`), `_submission_id` UUID regeneration on input changes, pending label swap, live-region status announcements, 15s/abort/`pageshow` recovery. Tested in `tests/JavaScript/submission-feedback.test.js`.
- `resources/js/case-drawer.js` — Slide-over Case detail drawer (`[data-case-drawer]`), prev/next stepping, maximize toggle, focus trap, and embedded form/toast wiring.
- `resources/js/case-people.js` — Dynamic victim/respondent/complainant row add, remove, and undo-removal handlers for case intake and edit forms (keeps CSP `script-src 'self'` inline-free).
- `resources/js/charts.js` — Chart.js progressive enhancement for Analytics horizontal bar/doughnut charts and the Case profiles common-axis FIR-duration range chart (preserving `.ct-chart-fallback` when JS is off).
- `resources/js/worksheet-zoom.js` — Worksheet CSS zoom controls (`[data-worksheet-view]`, `[data-worksheet-zoom]`, `[50, 75, 90, 100, 110, 125]`%). Tested in `tests/JavaScript/worksheet-zoom.test.js`.

### Sass (`resources/sass/`)
- `resources/sass/app.scss` — Local `@font-face` (`IBM Plex Serif`, `IBM Plex Sans`, `IBM Plex Mono`) + imports `_variables.scss`, Bootstrap 5, `_casetrack.scss`.
- `resources/sass/_variables.scss` — Theme colors, status pairs, typography, spacing, border radii.
- `resources/sass/_casetrack.scss` — Shared workspace styles: navigation, identity bar, stat tiles, status distribution/tags, `.container-wide`, `.table-data`, `.weight-meter`, `.ct-icon`, `.investigator-pill`, analytics overview/charts, `profile-range-chart`, `triage-tile`, `case-drawer`, `toast-stack`, `ct-complexity-picker`, `ct-multi-select`, `ct-form-progress`, `ct-stepper`, focus/44px touch targets, alerts calendar, submission feedback, auth split layout, folder view, CHR worksheet, `.record-spacing`.

*(Any edit under `resources/sass/` or `resources/js/` requires `npm run build`; `tests/Feature/AssetsAreBuiltTest.php` catches stale builds.)*

---

## 5. Local Browser Verification Checklist

Before declaring a UI change done, verify rendered behavior on a live local server (MariaDB on port `3307`):

1. **Seed synthetic data if needed (local/testing only):**
   - Baseline accounts: `php artisan db:seed` (`Database\Seeders\DatabaseSeeder` creates `admin`, `supervisor`, and `investigator` with local-only password `password123`; refuses outside `local`/`testing`).
   - Rich demo dataset: `php artisan db:seed --class=DemoDataSeeder` (2 supervisors, 5 investigators, 42 `DEMO-VIII-*` cases — 12 active across all deadline states plus 30 YTD FIR-submitted cases across 3 profiles; password `password123`; refuses outside `local`/`testing`).
   - Production / standalone Admin account: `php artisan make:admin` (sole Admin provisioning path outside local/testing seeders).
   - Reset a forgotten local password: `php artisan users:rotate-password <username> --actor=<operator_username>`.
2. **Build and check assets:** Run `npm run build` and `npm run test:js` if JS or SCSS changed.
3. **Check rendered pages at three widths:** `1440px` (desktop), `1024px` (laptop), and `375px` (mobile) — confirm no horizontal page overflow (tables scroll inside `.table-responsive` / `.worksheet-scroll`).
4. **Verify role boundaries:** Check Investigator (own cases only, direct closure enabled), Supervisor (office-wide + Workload, no closure control), and Admin (Admin links only, never case links).
5. **Verify interaction & accessibility:** Zero browser console errors, keyboard focus visible on controls (`:focus-visible`), validation error recovery preserves inputs, and run `/impeccable audit` + `ui-ux-reviewer` on changed Blade views.
