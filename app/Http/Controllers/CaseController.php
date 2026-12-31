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
use App\Support\MultiValueFilter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CaseController extends Controller
{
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

    public function index(Request $request)
    {
        $validated = $request->validate([
            // Bounds search input length as a trust-boundary guard.
            'search' => ['nullable', 'string', 'max:255'],
            'view' => ['nullable', 'in:folders,list'],
            'classification' => ['nullable', 'in:unknown'],
            'deadlines' => ['nullable', 'in:unassessable'],
            'status' => ['nullable', MultiValueFilter::eachItemRule(
                ['string', Rule::in(array_keys(CaseModel::STATUS_COLOURS))],
                __('status')
            )],
        ]);
        $search = $validated['search'] ?? null;
        $classification = $validated['classification'] ?? null;
        $unassessableDeadlines = ($validated['deadlines'] ?? null) === 'unassessable';
        $statusFilters = MultiValueFilter::strings($validated['status'] ?? []);
        $statusFilter = $statusFilters[0] ?? null;
        $view = $validated['view'] ?? $request->session()->get('cases_view', 'folders');
        $request->session()->put('cases_view', $view);

        $query = CaseModel::visibleTo($request->user())
            ->filteredBy(['status' => $statusFilters])
            ->when($classification === 'unknown', fn ($query) => $query
                ->whereNull('is_torture_case')
                ->orderByRaw('CASE WHEN status = ? THEN 1 ELSE 0 END', [CaseModel::STATUS_CLOSED]))
            ->when($unassessableDeadlines, fn ($query) => $query->active()
                ->whereDoesntHave('timeline', fn ($timeline) => $timeline->whereNotNull('date_of_docket')))
            ->latest('docket_no');

        if (blank($search)) {
            $cases = $query
                ->with(['investigator', 'timeline'])
                ->paginate(15)
                ->withQueryString();
        } else {
            // Encrypted case_title and party names cannot use SQL LIKE; filter after visibility and SQL filters.
            $matched = $query
                ->with(['investigator', 'timeline', 'victims', 'respondents', 'complainants'])
                ->get()
                ->filter(fn (CaseModel $case) => $case->matchesSearch($search))
                ->values();

            $perPage = 15;
            $page = LengthAwarePaginator::resolveCurrentPage();
            $cases = (new LengthAwarePaginator(
                $matched->forPage($page, $perPage)->values(),
                $matched->count(),
                $perPage,
                $page,
                ['path' => $request->url()]
            ))->withQueryString();
        }

        $unknown = CaseModel::visibleTo($request->user())->whereNull('is_torture_case');

        return view('cases.index', [
            'cases' => $cases, 'search' => $search, 'view' => $view, 'classification' => $classification,
            'unassessableDeadlines' => $unassessableDeadlines,
            'statusFilter' => $statusFilter,
            'statusFilters' => $statusFilters,
            'unknownTotal' => (clone $unknown)->count(),
            'unknownActive' => $unknown->active()->count(),
        ]);
    }

    public function create(Request $request)
    {
        return view('cases.create', [
            'investigators' => $this->assignableInvestigators($request->user()),
        ]);
    }

    public function store(StoreCaseRequest $request)
    {
        $case = DB::transaction(function () use ($request) {
            $case = CaseModel::create([
                'docket_no' => $request->validated('docket_no'),
                'case_title' => $request->validated('case_title'),
                'case_type' => $request->validated('case_type'),
                'incident_details' => $request->validated('incident_details'),
                'action_taken' => $request->validated('action_taken'),
                'source_info' => $request->validated('source_info'),
                'investigator_id' => $request->validated('investigator_id'),
                'complexity_weight' => $request->validated('complexity_weight'),
                'is_torture_case' => $request->validated('is_torture_case'),
                'status' => CaseModel::STATUS_DOCKETED,
            ]);

            $case->complainants()->createMany($request->validated('complainants') ?? []);
            $case->victims()->createMany($request->validated('victims'));
            $case->respondents()->createMany($request->validated('respondents'));

            $docketedOn = $request->validated('date_of_docket');
            $case->timeline()->create([
                'date_of_docket' => $docketedOn,
            ] + CaseDeadlineService::defaultMilestonesFor($docketedOn, $case->is_torture_case));

            AuditLog::record($request->user(), $case, AuditLog::ACTION_CREATE);

            return $case;
        });

        return redirect()
            ->route('cases.show', $case)
            ->with('status', __('Case docketed.'));
    }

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

    public function edit(Request $request, CaseModel $case)
    {
        $case->load(['victims', 'respondents', 'complainants']);

        return view('cases.edit', [
            'case' => $case,
            'onBehalf' => $request->user()->isSupervisor() && $case->investigator_id !== $request->user()->id,
        ]);
    }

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
                if ($fresh->timeline !== null && CaseDeadlineService::syncTortureSixtiethDayDefault($fresh->timeline, $fresh->is_torture_case)) {
                    $fresh->timeline->save();
                }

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

    public function confirmDelete(CaseModel $case)
    {
        $this->authorize('delete', $case);

        return view('cases.confirm-delete', ['case' => $case]);
    }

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

    public function reassignForm(Request $request, CaseModel $case)
    {
        $this->authorize('reassign', $case);

        return view('cases.reassign', [
            'case' => $case,
            'investigators' => $this->assignableInvestigators($request->user()),
        ]);
    }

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
            ->withCount(['cases as active_cases_count' => fn ($query) => $query->active()])
            ->withSum(['cases as active_complexity_sum' => fn ($query) => $query->active()], 'complexity_weight')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get()
            ->sortBy(fn (User $investigator) => $investigator->workloadCapacityScore())
            ->values();
    }
}
