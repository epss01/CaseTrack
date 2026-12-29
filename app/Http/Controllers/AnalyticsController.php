<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportFilterRequest;
use App\Models\CaseModel;
use App\Models\Role;
use App\Models\User;
use App\Services\CaseAnalyticsService;
use App\Services\CaseDeadlineService;
use App\Services\CaseProfileService;
use App\Support\MultiValueFilter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AnalyticsController extends Controller
{
    public function caseProfiles(Request $request, CaseProfileService $profiles): Renderable
    {
        $this->authorize('viewAny', CaseModel::class);
        $today = CarbonImmutable::today();
        $defaults = ['from' => $today->startOfYear()->toDateString(), 'to' => $today->toDateString()];
        $officeWide = $request->user()->isSupervisor();

        $input = [
            'from' => $request->query('from') ?? $defaults['from'],
            'to' => $request->query('to') ?? $defaults['to'],
        ];
        $rules = [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
        if ($officeWide) {
            $rawInvestigator = $request->query('investigator_id');
            $input['investigator_id'] = $rawInvestigator === '' ? null : $rawInvestigator;
            $rules['investigator_id'] = ['nullable', MultiValueFilter::eachItemRule(
                ['bail', 'integer', Role::investigatorRule()],
                __('investigator')
            )];
        }

        $validated = Validator::make($input, $rules, [], [
            'from' => __('date from'),
            'to' => __('date to'),
            'investigator_id' => __('investigator'),
        ])->validate();

        $investigatorIds = $officeWide
            ? MultiValueFilter::positiveInts($validated['investigator_id'] ?? [])
            : [];
        $investigatorId = count($investigatorIds) === 1 ? $investigatorIds[0] : null;

        $periodFrom = CarbonImmutable::parse($validated['from']);
        $periodTo = CarbonImmutable::parse($validated['to']);
        $relations = ['timeline:case_id,date_of_docket,date_fir_submitted,fir_snapshot_complexity,fir_snapshot_victims_count,fir_snapshot_respondents_count,fir_snapshot_complainants_count'];
        if ($officeWide && count($investigatorIds) !== 1) {
            $relations[] = 'investigator:id,first_name,last_name';
        }

        $cases = DB::transaction(fn () => CaseModel::query()
            ->visibleTo($request->user())
            ->when($investigatorIds !== [], fn ($query) => $query->whereIn('investigator_id', $investigatorIds))
            ->whereHas('timeline', fn ($timeline) => $timeline
                ->where('date_fir_submitted', '>=', CaseDeadlineService::inclusiveStartDate($validated['from']))
                ->where('date_fir_submitted', '<', CaseDeadlineService::exclusiveEndDate($validated['to'])))
            ->select(['id', 'docket_no', 'case_title', 'status', 'complexity_weight', 'complexity_defaulted_on_import', 'is_torture_case', 'investigator_id'])
            ->with($relations)
            ->withCount(['victims', 'respondents', 'complainants'])
            ->get());

        $investigators = $officeWide
            ? User::query()
                ->whereRelation('role', 'role_name', Role::INVESTIGATOR)
                ->approved()
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get()
            : collect();

        foreach ($investigatorIds as $selectedId) {
            if (! $investigators->contains('id', $selectedId)) {
                $missing = User::query()->select(['id', 'first_name', 'last_name'])->find($selectedId);
                if ($missing !== null) {
                    $investigators = $investigators->push($missing);
                }
            }
        }
        $selectedInvestigator = $investigatorId !== null
            ? $investigators->firstWhere('id', $investigatorId)
            : null;

        $rawView = $request->query('view');
        $viewMode = is_string($rawView) && in_array($rawView, ['profiles', 'complexity'], true)
            ? $rawView
            : 'profiles';

        $expand = $request->query('expand');
        $allowedExpands = ['1', '2', '3', 'eligible', 'excluded', 'complexity-1', 'complexity-2', 'complexity-3', 'complexity-4', 'complexity-5'];
        $expandedSection = is_string($expand) && in_array($expand, $allowedExpands, true)
            ? $expand
            : null;

        return view('reports.case-profiles', [
            'from' => $validated['from'],
            'to' => $validated['to'],
            'investigatorId' => $investigatorId,
            'investigatorIds' => $investigatorIds,
            'investigators' => $investigators,
            'selectedInvestigator' => $selectedInvestigator,
            'viewMode' => $viewMode,
            'report' => $profiles->report($cases),
            'filterDefaults' => $defaults,
            'periodFrom' => $periodFrom,
            'periodTo' => $periodTo,
            'periodDays' => CaseDeadlineService::daysInPeriod($periodFrom, $periodTo),
            'expandedSection' => $expandedSection,
        ]);
    }

    public function index(ReportFilterRequest $request, CaseAnalyticsService $analytics)
    {
        $filters = $request->filters();
        $today = CarbonImmutable::today();
        $from = isset($filters['from'])
            ? CarbonImmutable::parse($filters['from'])
            : $today->startOfYear();
        $to = isset($filters['to'])
            ? CarbonImmutable::parse($filters['to'])
            : $today;

        $filters['from'] = $from->toDateString();
        $filters['to'] = $to->toDateString();

        $cases = CaseModel::query()
            ->visibleTo($request->user())
            ->filteredBy(Arr::except($filters, ['from', 'to']))
            ->with(['timeline', 'investigator'])
            ->get();

        return view('reports.analytics', [
            'filters' => $filters,
            'filterDefaults' => ['from' => $today->startOfYear()->toDateString(), 'to' => $today->toDateString()],
            'metrics' => $analytics->clearanceAndDisposition($cases, $from, $to),
            'periodFrom' => $from,
            'periodTo' => $to,
            'statuses' => $cases->pluck('status')->unique()->sort()->values(),
            'investigators' => $request->user()->isSupervisor()
                ? User::query()
                    ->whereRelation('role', 'role_name', Role::INVESTIGATOR)
                    ->approved()
                    ->orderBy('last_name')
                    ->orderBy('first_name')
                    ->get()
                : collect(),
        ]);
    }
}
