# CaseTrack Feature Map

Fast lookup from user-facing features to routes, authorization, backend code, audit actions, and tests. Keep this file pointer-only; domain history lives in the companion Obsidian vault, and accepted shortcuts live in `docs/KNOWN_TRADEOFFS.md`.

Related maps: `docs/maps/UI_MAP.md` (screens, partials, JS, SCSS, browser checks) and `docs/maps/DATA_AND_AUTH_MAP.md` (models, constants, middleware, commands).

---

## 1. Authentication, Registration & Role Dashboards

- **Routes (`routes/web.php`):**
  - `GET /` → redirect to `login`
  - `GET /login` (`login`) → `Auth\LoginController@showLoginForm`
  - `POST /login` → `Auth\LoginController@login`
  - `POST /logout` (`logout`) → `Auth\LoginController@logout`
  - `GET /register` (`register`) → `Auth\RegisterController@showRegistrationForm`
  - `POST /register` → `Auth\RegisterController@register` (`throttle:5,1`, `submission:register`)
  - `GET /password/change` (`password.change.edit`) → `Auth\PasswordController@edit`
  - `PUT /password/change` (`password.change.update`, `throttle:5,1`) → `Auth\PasswordController@update`
  - `GET /home` (`home`) → `HomeController@index`
- **Authorization:** `guest` / `auth` controller middleware; `EnsureAccountIsActive` and `EnsurePasswordIsChanged` appended globally to `web`; `HomeController@index` dispatches by `isAdmin()`, `isSupervisor()`, `isInvestigator()`.
- **Controllers:**
  - `app/Http/Controllers/Auth/LoginController.php`
  - `app/Http/Controllers/Auth/RegisterController.php`
  - `app/Http/Controllers/Auth/PasswordController.php`
  - `app/Http/Controllers/HomeController.php`
- **Requests, Services & Models:** `app/Http/Requests/UpdateOwnPasswordRequest.php`, `app/Services/AccountCredentialService.php`, `app/Services/CaseDeadlineService.php`, `app/Services/CaseAnalyticsService.php`, `app/Services/BackupStatusReader.php`, `app/Models/User.php`, `app/Models/Role.php`, `app/Models/CaseModel.php`, `app/Models/AuditLog.php`.
- **Audit actions:** `ACTION_ACCOUNT_CREATED` (registration), `ACTION_PASSWORD_CHANGED` (self-service password change), `ACTION_LOGIN` and `ACTION_LOGIN_LOCKOUT` (via listeners in `app/Providers/AppServiceProvider.php`).
- **Tests:** `tests/Feature/AuthenticationTest.php`, `tests/Feature/SecurityHeadersAndPasswordLifecycleTest.php`, `tests/Feature/AdminDashboardTest.php`, `tests/Feature/InvestigatorDashboardTest.php`, `tests/Feature/SupervisorDashboardTest.php`, `tests/Feature/ResponseCacheControlTest.php`.
- **Gotchas:**
  - Auth is username-only (no email column, no password-reset, email-verification, or unused `/password/confirm` routes).
  - Persistent remember-me login is disabled on `LoginController` (shared workstations).
  - `RegisterController::registered()` logs the new pending user straight back out.
  - `LoginController` enforces both `(username, IP)` lockout (5 attempts / 3 min via `ThrottlesLogins`) and per-IP rate limiting (20 attempts / 3 min).
  - Admin/operator password resets set `users.must_change_password = true`, forcing `/password/change` before accessing other routes.

---

## 2. Cases CRUD, Search, Reassignment & Direct Closure

- **Routes (`routes/web.php`, `role:Investigator,Supervisor`):**
  - `GET /cases` (`cases.index`) → `CaseController@index`
  - `GET /cases/create` (`cases.create`) → `CaseController@create`
  - `POST /cases` (`cases.store`, `submission:create`) → `CaseController@store`
  - `GET /cases/{case}` (`cases.show`) → `CaseController@show`
  - `GET /cases/{case}/edit` (`cases.edit`) → `CaseController@edit`
  - `PUT|PATCH /cases/{case}` (`cases.update`, `submission:update`) → `CaseController@update`
  - `DELETE /cases/{case}` (`cases.destroy`, `withTrashed`, `submission:delete`) → `CaseController@destroy`
  - `GET /cases/{case}/delete` (`cases.confirm-delete`) → `CaseController@confirmDelete`
  - `GET /cases/{case}/reassign` (`cases.reassign.edit`) → `CaseController@reassignForm`
  - `PUT /cases/{case}/reassign` (`cases.reassign.update`, `submission:reassign`) → `CaseController@reassign`
  - `PUT /cases/{case}/closure` (`cases.closure.update`, `submission:changeClosure`) → `CaseController@changeClosure`
- **Authorization:** `role:Investigator,Supervisor` + `app/Policies/CaseModelPolicy.php` (`authorizeResource` + explicit `delete`, `reassign`, `changeClosure` checks); listings scoped via `CaseModel::scopeVisibleTo()`.
- **Controller & Requests:**
  - `app/Http/Controllers/CaseController.php`
  - `app/Http/Requests/StoreCaseRequest.php`
  - `app/Http/Requests/UpdateCaseRequest.php`
  - `app/Http/Requests/ChangeCaseClosureRequest.php`
  - `app/Http/Requests/ReassignCaseRequest.php`
- **Services & Models:** `app/Services/CaseDeadlineService.php`, `app/Support/AlertsCalendar.php`, `app/Support/MultiValueFilter.php`, `app/Models/CaseModel.php`, `app/Models/CaseTimeline.php`, `app/Models/Complainant.php`, `app/Models/Victim.php`, `app/Models/Respondent.php`, `app/Models/User.php`, `app/Models/Role.php`, `app/Models/AuditLog.php`.
- **Audit actions:** `ACTION_CREATE`, `ACTION_EDIT`, `ACTION_EDIT_ON_BEHALF`, `ACTION_PEOPLE_ADDED`, `ACTION_PEOPLE_UPDATED`, `ACTION_PEOPLE_REMOVED`, `ACTION_CLASSIFICATION_CHANGED`, `ACTION_CASE_CLOSED`, `ACTION_CASE_REOPENED`, `ACTION_DELETE`, `ACTION_CASE_REASSIGNED`.
- **Tests:** `tests/Feature/CaseAccessControlTest.php`, `tests/Feature/CaseIntakeTest.php`, `tests/Feature/CaseDirectClosureTest.php`, `tests/Feature/CaseEditOptimisticLockTest.php`, `tests/Feature/CasePeopleEditingTest.php`, `tests/Feature/CaseSearchTest.php`, `tests/Feature/CaseSupervisorActionsTest.php`, `tests/Feature/CaseSupervisorEditReasonTest.php`, `tests/Feature/CaseClassificationReviewTest.php`, `tests/Feature/CaseExtensionHistoryTest.php`, `tests/Feature/CaseStatusVocabularyTest.php`, `tests/Feature/CaseDrawerTest.php`, `tests/Feature/CaseViewModeTest.php`, `tests/Feature/UiEnhancementsTest.php`.
- **Gotchas:**
  - Only the assigned investigator may close or reopen via `cases.closure.update`; ordinary edits cannot cross `Closed`.
  - Optimistic locking (`lock_version`) guards `update`, `changeClosure`, `reassign`, and timeline edits.
  - `CaseController@show` returns `cases.partials.drawer-show` with `Vary: X-CaseTrack-Drawer` when `X-CaseTrack-Drawer: 1` is sent.
  - Free-text search decrypts and filters `case_title`, `case_type`, and party names in PHP via `CaseModel::matchesSearch()` only after `scopeVisibleTo()` and SQL structured filters narrow visible rows.
  - Cases support optional `case_type` and encrypted `action_taken`, surfaced on case details, the slide-over drawer, monitoring worksheet, printable case report, and 13-column CSV export without altering the 22-column CHR Excel template (`A:V`).
  - Docketing a case and importing blank deadline cells auto-populate `+30d`, `+100d` FIR target, and `+120d` deadlines via `CaseDeadlineService::defaultMilestonesFor()` (`+60d` only for confirmed torture cases); later docket-date changes recalculate unchanged defaults while preserving manual overrides.
  - Supervisor assignment and reassignment dropdowns display each investigator's active case count alongside WCS.
  - Cases are soft-deleted only; `destroy` uses `withTrashed()` so duplicate delete replays stay idempotent.

---

## 3. Bulk Case Import

- **Routes (`routes/web.php`, `role:Investigator,Supervisor`):**
  - `GET /cases/import` (`cases.import.create`) → `CaseImportController@create`
  - `POST /cases/import/preview` (`cases.import.preview`) → `CaseImportController@preview`
  - `POST /cases/import` (`cases.import.store`, `submission:create`) → `CaseImportController@store`
- **Authorization:** `role:Investigator,Supervisor` + controller `can:create,App\Models\CaseModel`.
- **Controller, Request & Service:**
  - `app/Http/Controllers/CaseImportController.php`
  - `app/Http/Requests/UploadCaseImportRequest.php`
  - `app/Services/CaseImportService.php`
- **Models:** `app/Models/CaseModel.php`, `app/Models/CaseTimeline.php`, `app/Models/Complainant.php`, `app/Models/Victim.php`, `app/Models/Respondent.php`, `app/Models/User.php`, `app/Models/Role.php`, `app/Models/AuditLog.php`.
- **Audit actions:** `ACTION_CREATE` (per imported case) + `ACTION_IMPORTED` (once per batch, `case_id = null`).
- **Tests:** `tests/Feature/CaseImportTest.php`, `tests/Feature/ChrCaseImportTest.php`, `tests/Feature/FirSnapshotAndImportDefaultTest.php`, `tests/Unit/CaseImportServiceTest.php`.
- **Gotchas:**
  - `/cases/import` routes must stay registered **before** `Route::resource('cases', ...)` so `import` is not captured as `{case}`.
  - Missing/invalid imported complexity defaults to `3` and sets `cases.complexity_defaulted_on_import = true`; importing with an FIR date also freezes FIR-time snapshot columns on `case_timelines`.

---

## 4. Case Timelines & Statutory Deadlines

- **Routes (`routes/web.php`, `role:Investigator,Supervisor`):**
  - `GET /cases/{case}/timeline/edit` (`cases.timeline.edit`) → `CaseTimelineController@edit`
  - `PUT /cases/{case}/timeline` (`cases.timeline.update`, `submission:update`) → `CaseTimelineController@update`
- **Authorization:** `role:Investigator,Supervisor` + explicit `$this->authorize('update', $case)`.
- **Controller, Request & Service:**
  - `app/Http/Controllers/CaseTimelineController.php`
  - `app/Http/Requests/UpdateCaseTimelineRequest.php`
  - `app/Services/CaseDeadlineService.php`
- **Models:** `app/Models/CaseModel.php`, `app/Models/CaseTimeline.php`, `app/Models/AuditLog.php`.
- **Audit actions:** `ACTION_TIMELINE_UPDATE`, `ACTION_TIMELINE_EDIT_ON_BEHALF`, `ACTION_TORTURE_EXTENSION_RECORDED`, `ACTION_TORTURE_EXTENSION_RECALCULATED`, `ACTION_TORTURE_EXTENSION_REMOVED`.
- **Tests:** `tests/Feature/CaseTimelineTest.php`, `tests/Feature/CaseTimelineLockingTest.php`, `tests/Feature/TortureExtensionTest.php`, `tests/Feature/FirSnapshotAndImportDefaultTest.php`, `tests/Unit/CaseDeadlineServiceTest.php`.
- **Gotchas:**
  - All deadline/date arithmetic for `case_timelines` belongs exclusively in `CaseDeadlineService`.
  - First `date_fir_submitted` capture freezes `case_timelines.fir_snapshot_*` (cleared only if `date_fir_submitted` is cleared to blank and re-entered); partial `PUT`s omitting `date_fir_submitted` preserve existing snapshots.
  - The 60-day RORP milestone applies only to confirmed torture cases (`is_torture_case === true`); an externally granted +30-day extension uses the prototype `date_of_docket + 90` calendar days assumption (still pending CHR validation).
  - `date_submitted_to` stores a recipient string, not a date.

---

## 5. Deadline Alerts & Calendar

- **Routes (`routes/web.php`, `role:Investigator,Supervisor`):**
  - `GET /alerts` (`alerts.index`) → `AlertController@index`
- **Authorization:** `role:Investigator,Supervisor` + `CaseModel::scopeVisibleTo()`.
- **Controller & Services:**
  - `app/Http/Controllers/AlertController.php`
  - `app/Services/CaseDeadlineService.php`
  - `app/Support/AlertsCalendar.php`
  - `app/Support/MultiValueFilter.php`
- **Models:** `app/Models/CaseModel.php`, `app/Models/CaseTimeline.php`.
- **Audit actions:** None (read-only).
- **Tests:** `tests/Feature/DeadlineAlertsPageTest.php`, `tests/Feature/DeadlineCalendarTest.php`, `tests/Feature/DeadlineBadgeTest.php`, `tests/Feature/UnassessableDeadlinesTest.php`.
- **Gotchas:** Active cases are classified and paginated in PHP to keep deadline logic inside `CaseDeadlineService` (see `docs/KNOWN_TRADEOFFS.md`).

---

## 6. Reports, CSV/Excel Exports, Analytics & Case Profiles

- **Routes (`routes/web.php`, `role:Investigator,Supervisor`):**
  - `GET /reports` (`reports.index`) → `ReportController@index`
  - `GET /reports/export` (`reports.export`) → `ReportController@export`
  - `GET /reports/export/chr-excel` (`reports.export-excel`) → `ReportController@exportExcel`
  - `GET /reports/cases/{case}` (`reports.show`) → `ReportController@show`
  - `GET /reports/analytics` (`reports.analytics`) → `AnalyticsController@index`
  - `GET /reports/analytics/case-profiles` (`reports.case-profiles`) → `AnalyticsController@caseProfiles`
- **Authorization:** `role:Investigator,Supervisor` + `CaseModel::scopeVisibleTo()`; `reports.show` calls `$this->authorize('view', $case)`; `reports.case-profiles` calls `$this->authorize('viewAny', CaseModel::class)`.
- **Controllers, Request, Services & Command:**
  - `app/Http/Controllers/ReportController.php`
  - `app/Http/Controllers/AnalyticsController.php`
  - `app/Http/Requests/ReportFilterRequest.php`
  - `app/Services/CaseDeadlineService.php`
  - `app/Services/ChrMonitoringExportService.php`
  - `app/Services/CaseAnalyticsService.php`
  - `app/Services/CaseProfileService.php`
  - `app/Support/MultiValueFilter.php`
  - `app/Console/Commands/CaseProfileSensitivityCommand.php`
- **Models:** `app/Models/CaseModel.php`, `app/Models/User.php`, `app/Models/Role.php`, `app/Models/AuditLog.php`.
- **Audit actions:** `ACTION_EXPORTED` (CSV and CHR Excel downloads; single insert outside a transaction with `case_id = null`). Page views are not audited.
- **Tests:** `tests/Feature/ReportPageTest.php`, `tests/Feature/ReportExportTest.php`, `tests/Feature/CaseReportTest.php`, `tests/Feature/ChrMonitoringExportTest.php`, `tests/Feature/AnalyticsPageTest.php`, `tests/Feature/CaseProfilesPageTest.php`, `tests/Feature/CaseProfileSensitivityCommandTest.php`, `tests/Feature/FirSnapshotAndImportDefaultTest.php`, `tests/Unit/CaseAnalyticsServiceTest.php`, `tests/Unit/CaseProfileServiceTest.php`.
- **Gotchas:**
  - Retrospective K-means is permitted **only** in the read-only Case Profiles report (`CaseProfileService`).
  - Clearance Rate can exceed 100% and must never be capped or shown as a pie chart.
  - CSV exports prefix leading `=`, `+`, `-`, `@` with `'` to neutralize spreadsheet formulas (see `docs/KNOWN_TRADEOFFS.md`).

---

## 7. Supervisor Workload & Performance Ratings (WCS)

- **Routes (`routes/web.php`, `role:Supervisor`):**
  - `GET /workload` (`workload.index`) → `WorkloadController@index`
  - `PUT /workload/{investigator}` (`workload.update`, `submission:rating`) → `WorkloadController@update`
- **Authorization:** `role:Supervisor` middleware only (no policy class; no per-case decision).
- **Controller & Request:**
  - `app/Http/Controllers/WorkloadController.php`
  - `app/Http/Requests/UpdatePerformanceRatingRequest.php`
- **Models:** `app/Models/User.php` (`workloadCapacityScore()`), `app/Models/Role.php`, `app/Models/CaseModel.php`, `app/Models/AuditLog.php`.
- **Audit actions:** `ACTION_PERFORMANCE_RATING_UPDATED` (`case_id = null`, `target = $investigator`).
- **Tests:** `tests/Feature/WorkloadPageTest.php`, `tests/Feature/WorkloadCapacityScoreTest.php`.
- **Gotchas:** `WCS_i = Σ C_j × (2 − P_i)` over active (non-closed, non-deleted) cases. WCS suggests an assignment; it never assigns automatically.

---

## 8. Admin: Registrations, Accounts, Audit Logs & Backup Status

- **Routes (`routes/web.php`, `role:Admin`, prefix `/admin`):**
  - `GET /admin/registrations` (`admin.registrations.index`) → `RegistrationApprovalController@index`
  - `PUT /admin/registrations/{user}/approve` (`admin.registrations.approve`, `submission:account`) → `RegistrationApprovalController@approve`
  - `PUT /admin/registrations/{user}/reject` (`admin.registrations.reject`, `submission:account`) → `RegistrationApprovalController@reject`
  - `GET /admin/users` (`admin.users.index`) → `UserAccountController@index`
  - `PUT /admin/users/{user}/active` (`admin.users.active`, `submission:account`) → `UserAccountController@updateActive`
  - `PUT /admin/users/{user}/role` (`admin.users.role`, `submission:role`) → `UserAccountController@updateRole`
  - `PUT /admin/users/{user}/password` (`admin.users.password`, `submission:account`) → `UserAccountController@updatePassword`
  - `GET /admin/audit-logs` (`admin.audit-logs.index`) → `AuditLogController@index`
  - `GET /admin/backup-status` (`admin.backup-status`) → `BackupStatusController@__invoke`
- **Authorization:** `role:Admin` middleware only (no policy classes; Admin never accesses case data). All account/registration mutations forbid targeting the acting admin (`403`).
- **Controllers, Requests & Services:**
  - `app/Http/Controllers/RegistrationApprovalController.php`
  - `app/Http/Controllers/UserAccountController.php`
  - `app/Http/Controllers/AuditLogController.php`
  - `app/Http/Controllers/BackupStatusController.php`
  - `app/Http/Requests/UpdateAccountRoleRequest.php`
  - `app/Http/Requests/UpdateAccountPasswordRequest.php`
  - `app/Http/Requests/AuditLogFilterRequest.php`
  - `app/Services/AccountCredentialService.php`
  - `app/Services/BackupStatusReader.php`
  - `app/Support/Backup/BackupStatus.php`
  - `app/Support/MultiValueFilter.php`
- **Models:** `app/Models/User.php`, `app/Models/Role.php`, `app/Models/AuditLog.php`.
- **Audit actions:** `ACTION_REGISTRATION_APPROVED`, `ACTION_REGISTRATION_REJECTED`, `ACTION_ACCOUNT_ACTIVATED`, `ACTION_ACCOUNT_DEACTIVATED`, `ACTION_ACCOUNT_ROLE_CHANGED`, `ACTION_ACCOUNT_PASSWORD_RESET`.
- **Tests:** `tests/Feature/AdminRegistrationApprovalTest.php`, `tests/Feature/AdminUserAccountTest.php`, `tests/Feature/AuditLogViewerTest.php`, `tests/Feature/BackupStatusTest.php`, `tests/Feature/WorkspaceNavigationTest.php`, `tests/Unit/BackupOperatorTest.php`, `tests/Feature/SyntheticReconciliationTest.php`.
- **Gotchas:**
  - Admin audit log queries never select `case_id` or `notes` and never link to case pages.
  - Registration approval/rejection locks the target row and returns HTTP 409 on conflicting or repeated transitions.
  - Backup status is strictly read-only monitoring with no OS/DB/restore privileges (see `deployment/BACKUP_IMPLEMENTATION.md`).
  - Sodium-dependent backup/reconciliation tests require `php -d extension=php_sodium.dll vendor/bin/phpunit`.
