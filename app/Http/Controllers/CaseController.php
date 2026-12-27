<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangeCaseClosureRequest;
use App\Http\Requests\ReassignCaseRequest;
use App\Http\Requests\StoreCaseRequest;
use App\Http\Requests\UpdateCaseRequest;
use App\Models\AuditLog;
use App\Models\CaseModel;
use App\Models\Role;
use App\Models\User;
use App\Services\CaseDeadlineService;
use App\Support\AlertsCalendar;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CaseController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * authorizeResource() wires CaseModelPolicy into every resource action:
     * index => viewAny, create/store => create, show => view,
     * edit/update => update, destroy => delete. A failed check aborts with 403
     * before the action runs, which is what stops an investigator from opening
     * another investigator's case by URL.
     *
     * It does not cover the custom actions (confirmDelete, reassignForm,
     * reassign, changeClosure) — those authorize explicitly.
     */
    public function __construct()
    {
        $this->middleware('auth');
        $this->authorizeResource(CaseModel::class, 'case');
        $this->middleware('submission:create')->only('store');
        $this->middleware('submission:update')->only('update');
        $this->middleware('submission:delete')->only('destroy');
        $this->middleware('submission:changeClosure')->only('changeClosure');
        $this->middleware('submission:reassign')->only('reassign');
    }

    /**
     * List the cases the current user is allowed to see, optionally narrowed
     * by a free-text search over docket no., title, and linked party names.
     */
    public function index(Request $request)
    {
        $validated = $request->validate([
            // max:255 bounds the LIKE — a trust-boundary guard, not a UX one.
            'search' => ['nullable', 'string', 'max:255'],
            'view' => ['nullable', 'in:folders,list'],
            'classification' => ['nullable', 'in:unknown'],
            'deadlines' => ['nullable', 'in:unassessable'],
            'status' => ['nullable', 'string', Rule::in(array_keys(CaseModel::STATUS_COLOURS))],
        ]);
        $search = $validated['search'] ?? null;
        $classification = $validated['classification'] ?? null;
        $unassessableDeadlines = ($validated['deadlines'] ?? null) === 'unassessable';
        $statusFilter = $validated['status'] ?? null;
        $view = $validated['view'] ?? $request->session()->get('cases_view', 'folders');
        $request->session()->put('cases_view', $view);

        $cases = CaseModel::visibleTo($request->user())
            ->search($search)
            ->filteredBy(['status' => $statusFilter])
            ->when($classification === 'unknown', fn ($query) => $query
                ->whereNull('is_torture_case')
                ->orderByRaw('CASE WHEN status = ? THEN 1 ELSE 0 END', [CaseModel::STATUS_CLOSED]))
            ->when($unassessableDeadlines, fn ($query) => $query->active()
                ->whereDoesntHave('timeline', fn ($timeline) => $timeline->whereNotNull('date_of_docket')))
            ->with(['investigator', 'timeline'])
            ->latest('docket_no')
            ->paginate(15)
            ->withQueryString();

        $unknown = CaseModel::visibleTo($request->user())->whereNull('is_torture_case');

        return view('cases.index', [
            'cases' => $cases, 'search' => $search, 'view' => $view, 'classification' => $classification,
            'unassessableDeadlines' => $unassessableDeadlines,
            'statusFilter' => $statusFilter,
            'unknownTotal' => (clone $unknown)->count(),
            'unknownActive' => $unknown->active()->count(),
        ]);
    }

    /**
     * Show the case intake form.
     */
    public function create(Request $request)
    {
        return view('cases.create', [
            'investigators' => $this->assignableInvestigators($request->user()),
        ]);
    }

    /**
     * Docket a new case together with its parties and its opening timeline.
     */
    public function store(StoreCaseRequest $request)
    {
        $case = DB::transaction(function () use ($request) {
            $case = CaseModel::create([
                'docket_no' => $request->validated('docket_no'),
                'case_title' => $request->validated('case_title'),
                'incident_details' => $request->validated('incident_details'),
                'source_info' => $request->validated('source_info'),
                'investigator_id' => $request->validated('investigator_id'),
                'complexity_weight' => $request->validated('complexity_weight'),
                'is_torture_case' => $request->validated('is_torture_case'),
                'status' => CaseModel::STATUS_DOCKETED,
            ]);

            $case->complainants()->createMany($request->validated('complainants') ?? []);
            $case->victims()->createMany($request->validated('victims'));
            $case->respondents()->createMany($request->validated('respondents'));

            // Opening the timeline is what makes the Case Profile Matrix's
            // timeline section real; the milestone dates are set later.
            $case->timeline()->create([
                'date_of_docket' => $request->validated('date_of_docket'),
            ]);

            AuditLog::record($request->user(), $case, AuditLog::ACTION_CREATE);

            return $case;
        });

        return redirect()
            ->route('cases.show', $case)
            ->with('status', __('Case docketed.'));
    }

    /**
     * Show the Case Profile Matrix: the whole case on one read-only page.
     */
    public function show(Request $request, CaseModel $case, CaseDeadlineService $deadlines)
    {
        $case->load(['investigator', 'complainants', 'victims', 'respondents', 'timeline']);
        $case->timeline?->setRelation('case', $case);

        $alertsPage = $request->user()->isSupervisor()
            ? filter_var($request->query('alerts_page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        $alertsMonth = AlertsCalendar::month($request->query('alerts_month'));
        $alertsDay = $alertsMonth ? AlertsCalendar::day($alertsMonth, $request->query('alerts_day')) : null;
        $alertsReturnUrl = $alertsPage
            ? route('alerts.index', ['page' => $alertsPage, 'resume_case' => $case->id]).'#alerts-resume'
            : null;

        if ($alertsDay) {
            $alertsReturnUrl = route('alerts.index', [
                'view' => 'calendar',
                'month' => $alertsMonth->format('Y-m'),
                'day' => $alertsDay->toDateString(),
            ]).'#alerts-day';
        }

        $viewData = [
            'case' => $case,
            'alertsReturnUrl' => $alertsReturnUrl,
            'nextObligation' => $deadlines->nextOutstandingFor($case->timeline),
            'tortureMilestone' => $deadlines->statusesFor($case->timeline)[CaseDeadlineService::SIXTIETH_DAY] ?? null,
            'extensionHistory' => $case->auditLogs()
                ->whereIn('action_performed', [
                    AuditLog::ACTION_TORTURE_EXTENSION_RECORDED,
                    AuditLog::ACTION_TORTURE_EXTENSION_RECALCULATED,
                    AuditLog::ACTION_TORTURE_EXTENSION_REMOVED,
                ])
                ->with('user:id,first_name,last_name')
                ->latest('timestamp')->latest('id')
                ->paginate(10, ['*'], 'extension_history_page')
                ->withQueryString()->fragment('extension-history'),
        ];

        if ($request->header('X-CaseTrack-Drawer') === '1') {
            return response()
                ->view('cases.partials.drawer-show', $viewData)
                ->header('Vary', 'X-CaseTrack-Drawer');
        }

        return response()
            ->view('cases.show', $viewData)
            ->header('Vary', 'X-CaseTrack-Drawer');
    }

    /**
     * Show the edit form for a case.
     */
    public function edit(Request $request, CaseModel $case)
    {
        $case->load(['victims', 'respondents', 'complainants']);

        return view('cases.edit', [
            'case' => $case,
            'onBehalf' => $request->user()->isSupervisor() && $case->investigator_id !== $request->user()->id,
        ]);
    }

    /**
     * Persist an edit.
     *
     * docket_no and investigator_id are deliberately not editable here:
     * reassigning a case is a supervisory action, not part of casework, and
     * lives in reassign() below. Closure and reopening use changeClosure().
     *
     * Audited as ACTION_EDIT rather than ACTION_CASE_REASSIGNED.
     *
     * A supervisor editing a case they are not the assigned investigator on
     * must state why (CHR-Answers-2026-08-01, item 6): no hard technical
     * gate, since CHR described this as an accountability expectation for
     * leave/handover coverage, not a workflow to enforce. An investigator's
     * own cases stay exactly as unconditional as before — CaseModelPolicy is
     * untouched.
     */
    public function update(UpdateCaseRequest $request, CaseModel $case)
    {
        $validated = $request->validated();

        DB::transaction(function () use ($request, $case, $validated) {
            // Optimistic lock: lockForUpdate() so the compare-then-write can't
            // race a concurrent save between the read and the write below.
            $fresh = CaseModel::whereKey($case->getKey())->lockForUpdate()->firstOrFail();

            $this->authorize('update', $fresh);

            if ($fresh->lock_version !== (int) $validated['lock_version']) {
                throw ValidationException::withMessages([
                    'lock_version' => __('This case was updated by someone else while you were editing. Reload the page to see the latest version before saving again.'),
                ]);
            }

            $onBehalf = $request->user()->isSupervisor() && $fresh->investigator_id !== $request->user()->id;

            if ($fresh->status !== $validated['status']
                && ($fresh->status === CaseModel::STATUS_CLOSED || $validated['status'] === CaseModel::STATUS_CLOSED)) {
                $this->authorize('changeClosure', $fresh);
                throw ValidationException::withMessages([
                    'status' => __('Use Close case or Reopen case on case details to change the closure status.'),
                ]);
            }

            $previousClassification = $fresh->is_torture_case;
            $wasImportDefaulted = (bool) $fresh->complexity_defaulted_on_import;
            $fresh->fill(collect($validated)->except(['lock_version', 'reason', 'victims', 'respondents', 'complainants'])->all());
            $replacedImportDefault = $wasImportDefaulted && $fresh->isDirty('complexity_weight');
            if ($replacedImportDefault) {
                $fresh->complexity_defaulted_on_import = false;
            }
            if ($fresh->isDirty('is_torture_case') && $fresh->is_torture_case !== true && $fresh->timeline?->extension_60th_days !== null) {
                throw ValidationException::withMessages([
                    'is_torture_case' => __('Clear the recorded external extension in the timeline editor before changing this classification to No or Unknown.'),
                ]);
            }
            $fresh->lock_version++;
            $fresh->save();

            // One-time post-import complexity review replaces the placeholder default in a frozen FIR snapshot.
            if ($replacedImportDefault && $fresh->timeline !== null && $fresh->timeline->fir_snapshot_complexity !== null) {
                $fresh->timeline->fir_snapshot_complexity = (int) $fresh->complexity_weight;
                $fresh->timeline->save();
            }

            foreach (['victims', 'respondents', 'complainants'] as $group) {
                foreach ($validated[$group] ?? [] as $row) {
                    $person = isset($row['id']) ? $fresh->{$group}()->findOrFail($row['id']) : $fresh->{$group}()->make();
                    if ($row['_remove'] ?? false) {
                        $person->delete();
                        AuditLog::record($request->user(), $fresh, AuditLog::ACTION_PEOPLE_REMOVED, notes: $group.':'.$person->id);

                        continue;
                    }
                    $new = ! $person->exists;
                    $person->fill(collect($row)->except(['id', '_remove'])->all());
                    if ($new || $person->isDirty()) {
                        $person->save();
                        AuditLog::record($request->user(), $fresh, $new ? AuditLog::ACTION_PEOPLE_ADDED : AuditLog::ACTION_PEOPLE_UPDATED, notes: $group.':'.$person->id);
                    }
                }
            }

            if ($previousClassification !== $fresh->is_torture_case) {
                AuditLog::record($request->user(), $fresh, AuditLog::ACTION_CLASSIFICATION_CHANGED,
                    notes: json_encode(['from' => $previousClassification, 'to' => $fresh->is_torture_case], JSON_THROW_ON_ERROR));
            }

            if ($onBehalf) {
                AuditLog::record($request->user(), $fresh, AuditLog::ACTION_EDIT_ON_BEHALF, notes: $validated['reason']);
            } else {
                AuditLog::record($request->user(), $fresh, AuditLog::ACTION_EDIT);
            }
        });

        return redirect()
            ->route($request->query('classification') === 'unknown' ? 'cases.index' : 'cases.show',
                $request->query('classification') === 'unknown' ? ['classification' => 'unknown'] : $case)
            ->with('status', __('Case updated.'));
    }

    public function changeClosure(ChangeCaseClosureRequest $request, CaseModel $case)
    {
        $this->authorize('changeClosure', $case);
        $validated = $request->validated();

        DB::transaction(function () use ($request, $case, $validated) {
            $fresh = CaseModel::whereKey($case->getKey())->lockForUpdate()->firstOrFail();
            $this->authorize('changeClosure', $fresh);

            if ($fresh->lock_version !== (int) $validated['lock_version']) {
                throw ValidationException::withMessages([
                    'lock_version' => __('This case has changed. Review the latest case details before trying again.'),
                ]);
            }

            $closing = $validated['status'] === CaseModel::STATUS_CLOSED;
            if (($fresh->status === CaseModel::STATUS_CLOSED) === $closing) {
                throw ValidationException::withMessages([
                    'status' => __('Choose an active status when reopening, or use Edit case for ordinary status changes.'),
                ]);
            }

            $fresh->status = $validated['status'];
            $fresh->lock_version++;
            $fresh->save();

            AuditLog::record($request->user(), $fresh, AuditLog::ACTION_EDIT);
            AuditLog::record($request->user(), $fresh, $closing
                ? AuditLog::ACTION_CASE_CLOSED
                : AuditLog::ACTION_CASE_REOPENED);
        });

        return to_route('cases.show', $case)->with('status', $validated['status'] === CaseModel::STATUS_CLOSED
            ? __('Case closed.')
            : __('Case reopened.'));
    }

    /**
     * Ask a supervisor to confirm before a case is deleted.
     *
     * A custom action, so authorizeResource() does not cover it.
     */
    public function confirmDelete(CaseModel $case)
    {
        $this->authorize('delete', $case);

        return view('cases.confirm-delete', ['case' => $case]);
    }

    /**
     * Delete a case.
     *
     * The case is soft-deleted, so the audit entry written here keeps a
     * case_id that still resolves.
     */
    public function destroy(Request $request, CaseModel $case)
    {
        DB::transaction(function () use ($request, $case) {
            AuditLog::record($request->user(), $case, AuditLog::ACTION_DELETE);

            $case->delete();
        });

        return redirect()
            ->route('cases.index')
            ->with('status', __('Case :docket deleted.', ['docket' => $case->docket_no]));
    }

    /**
     * Show the reassignment form.
     */
    public function reassignForm(Request $request, CaseModel $case)
    {
        $this->authorize('reassign', $case);

        return view('cases.reassign', [
            'case' => $case,
            'investigators' => $this->assignableInvestigators($request->user()),
        ]);
    }

    /**
     * Move a case to another investigator, correcting the docket number if it
     * was mis-entered.
     */
    public function reassign(ReassignCaseRequest $request, CaseModel $case)
    {
        $this->authorize('reassign', $case);

        DB::transaction(function () use ($request, $case) {
            $fresh = CaseModel::whereKey($case->getKey())->lockForUpdate()->firstOrFail();

            $this->authorize('reassign', $fresh);

            $fresh->fill($request->validated());
            $fresh->lock_version++;
            $fresh->save();

            AuditLog::record($request->user(), $case, AuditLog::ACTION_CASE_REASSIGNED);
        });

        return redirect()
            ->route('cases.show', $case)
            ->with('status', __('Case reassigned.'));
    }

    /**
     * The investigators a supervisor may assign a new case to, least loaded
     * first.
     *
     * Ordered by Workload Capacity Score rather than by name, so the
     * investigator the score suggests sits at the top of the picker. Name
     * order is the tie-break, which is what an all-equal office falls back to.
     *
     * Investigators do not choose: the form has no picker for them and
     * StoreCaseRequest pins the assignment to themselves regardless.
     *
     * Offers only investigators who can actually take the case — approved
     * registration, still active. Role::assignableInvestigatorRule()
     * enforces the same set server-side, so a rejected/pending/deactivated
     * id can't be POSTed straight past this list either.
     *
     * @return Collection<int, User>
     */
    protected function assignableInvestigators(User $user)
    {
        if (! $user->isSupervisor()) {
            return new Collection;
        }

        return User::query()
            ->whereRelation('role', 'role_name', Role::INVESTIGATOR)
            ->approved()
            ->where('is_active', true)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get()
            ->sortBy(fn (User $investigator) => $investigator->workloadCapacityScore())
            ->values();
    }
}
