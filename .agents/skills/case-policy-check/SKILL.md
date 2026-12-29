---
name: case-policy-check
description: Wire authorization for a new controller action, route, or form request that touches case data, workload, or admin routes — pairing EnsureUserHasRole route middleware with CaseModelPolicy, locked-row rechecks, visibleTo() scoping, transactional auditing, and feature tests.
---

# Wiring authorization in CaseTrack

CaseTrack enforces authorization in the backend at two layers: route role
middleware and per-record policies. Never rely on hiding a button or link in a
Blade view — tests in `tests/Feature/CaseAccessControlTest.php` and
`tests/Feature/AccessDeniedAuditTest.php` exist because direct-URL access is
the threat.

## Step 1 — decide which layer the action belongs to

Ask: **does the decision depend on a specific case record?**

- **Yes (per-case decision)** — use the `role:Investigator,Supervisor` route
  group **and** a `CaseModelPolicy` check (`view`, `update`, `delete`,
  `reassign`, `changeClosure`, etc.).
- **No, office-wide Supervisor-only page** (e.g. `/workload`) — use
  `role:Supervisor` route middleware alone. Do not invent a policy class when
  there is no case in scope.
- **No, Admin-only page** (`admin/*`: registrations, user accounts, audit
  logs, backup status) — use `role:Admin` route middleware alone. Do not
  invent a policy class. Admins never access case data, and admin account
  mutations must never target the acting admin's own account.

## Step 2 — wire the route in `routes/web.php`

Use one of the three existing role-gated groups instead of declaring new
middleware:

```php
// Case-handling routes — CaseModelPolicy narrows per-case access.
Route::middleware(['auth', 'role:Investigator,Supervisor'])->group(function () { ... });

// Office-wide supervisor-only routes — no per-case policy decision.
Route::middleware(['auth', 'role:Supervisor'])->group(function () { ... });

// Identity/access administration — Admin is outside Role::CASE_HANDLING.
Route::middleware(['auth', 'role:Admin'])->prefix('admin')->name('admin.')->group(function () { ... });
```

- Role constants live on `App\Models\Role`: `Role::INVESTIGATOR`,
  `Role::SUPERVISOR`, `Role::ADMIN`, and `Role::CASE_HANDLING`.
- The `role` middleware alias maps to `App\Http\Middleware\EnsureUserHasRole`,
  which aborts with `403` on a missing or wrong role.
- **Route order matters:** register static subpaths (such as `cases/import`,
  `reports/export`, `reports/analytics`) **before** wildcard routes
  (`Route::resource('cases', ...)`, `reports/cases/{case}`) so Laravel does
  not swallow a static segment as `{case}`.

## Step 3 — add or reuse a `CaseModelPolicy` method

Match the existing role boundaries in `app/Policies/CaseModelPolicy.php`:

- `viewAny()` / `create()`: `$user->hasRole(...Role::CASE_HANDLING)`
- `view()` / `update()`: `$user->isSupervisor() || $this->isAssignedTo($user, $case)`
- `delete()` / `reassign()`: `$user->isSupervisor()` (office-wide decision,
  even for an investigator's own case)
- `changeClosure()`: `$this->isAssignedTo($user, $case)` (**assigned
  investigator only** — supervisors may edit non-closure fields office-wide,
  but cannot close or reopen cases; ordinary edits must not cross the `Closed`
  boundary)

Always use `$user->isSupervisor()`, `isInvestigator()`, `isAdmin()`, or
`hasRole(...)`. Never use the removed legacy `is_staff` field.

## Step 4 — invoke the policy in controllers and FormRequests

- `CaseController::__construct()` calls `authorizeResource(CaseModel::class, 'case')`,
  which covers only the seven resource actions (`index`→`viewAny`,
  `create`/`store`→`create`, `show`→`view`, `edit`/`update`→`update`,
  `destroy`→`delete`).
- Every **custom** action (`confirmDelete`, `reassignForm`, `reassign`,
  `changeClosure`, `CaseTimelineController::edit`/`update`,
  `ReportController::show`) must authorize explicitly:

  ```php
  $this->authorize('yourAbility', $case);
  ```

  For non-resource class-level creation routes (such as `CaseImportController`),
  use `$this->middleware('can:create,App\Models\CaseModel')`.
- **Re-authorize inside the lock for mutating case actions:** when updating a
  case inside `DB::transaction()` with `lockForUpdate()` (see
  `CaseController::changeClosure`, `CaseController::reassign`, and
  `CaseTimelineController::update`), re-run `$this->authorize(..., $fresh)` on
  the locked record so a concurrent reassignment or role change cannot slip
  past the pre-transaction check.
- **FormRequests:** keep policy logic in `CaseModelPolicy`, never duplicated
  inline. Either leave `authorize()` returning `true` with a docblock noting
  the controller enforces the policy (`ReassignCaseRequest`), or delegate
  directly to the policy (`ChangeCaseClosureRequest`:
  `$this->user()->can('changeClosure', $this->route('case'))`). Reuse shared
  rules such as `Role::assignableInvestigatorRule()`,
  `Role::selectableRoleRule()`, and `CaseModel::complexityWeightRules()`.

## Step 5 — scope every multi-case query

Any query returning multiple cases (`/cases`, `/alerts`, `/reports`, exports,
analytics) must go through `CaseModel::visibleTo($user)`. A single-record
policy check does not protect a listing or aggregate.

## Step 6 — audit and test

- **Auditing:** every state-changing action must call `AuditLog::record(...)`
  inside the **same `DB::transaction()`** using a distinct `AuditLog::ACTION_*`
  constant (never lose the action's meaning under a generic constant). The
  deliberate exception is non-mutating file export (`ACTION_EXPORTED`);
  ordinary page views are not audited. Denied case-access probes also record
  `AuditLog::ACTION_ACCESS_DENIED` (see `tests/Feature/AccessDeniedAuditTest.php`).
- **Feature tests:** add coverage to `tests/Feature/CaseAccessControlTest.php`
  (or the closest feature test file):
  1. The permitted role reaches the route and gets the expected success status.
  2. Denied roles — including another investigator, a supervisor on
     investigator-only closure, and an admin on case routes — hit the **raw
     URL** and get `assertForbidden()`.
  3. Persisted state did not change on denied attempts (`$model->fresh()`).
  4. Use `User::factory()->investigator()`, `->supervisor()`, `->admin()`, and
     `CaseModel::factory()->assignedTo($user)`.

## Before finishing

Run the Laravel test suite with the patched PHP 8.4.27 runtime:

```text
php artisan test
```
