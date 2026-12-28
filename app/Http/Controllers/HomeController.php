<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CaseModel;
use App\Models\Role;
use App\Models\User;
use App\Services\BackupStatusReader;
use App\Services\CaseAnalyticsService;
use App\Services\CaseDeadlineService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    private const CASE_PROFILES_MIN_ELIGIBLE = 15;

    private const ACTIVE_CASES_PREVIEW_LIMIT = 10;

    private const WORKLOAD_PREVIEW_LIMIT = 6;

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(
        Request $request,
        CaseDeadlineService $deadlines,
        CaseAnalyticsService $analytics,
        BackupStatusReader $backupStatus,
    ) {
        $user = $request->user();

        if ($user->isAdmin()) {
            return $this->adminDashboard($backupStatus);
        }

        if ($user->isSupervisor()) {
            return $this->supervisorDashboard($user, $deadlines, $analytics);
        }

        if (! $user->isInvestigator()) {
            return view('home');
        }

        return $this->investigatorDashboard($user, $deadlines, $analytics);
    }

    private function adminDashboard(BackupStatusReader $backupStatus)
    {
        $approved = User::query()->where('registration_status', User::REGISTRATION_APPROVED);

        return view('admin.dashboard', [
            'pendingCount' => User::where('registration_status', User::REGISTRATION_PENDING)->count(),
            'activeCount' => (clone $approved)->where('is_active', true)->count(),
            'inactiveCount' => (clone $approved)->where('is_active', false)->count(),
            'pending' => User::where('registration_status', User::REGISTRATION_PENDING)
                ->with('role')->oldest()->orderBy('id')->limit(5)->get(),
            'backup' => $backupStatus->read(),
            'recentLogs' => AuditLog::query()
                // Admins may read audit metadata, never case identifiers or free-text notes.
                ->select(['id', 'user_id', 'target_user_id', 'action_performed', 'timestamp'])
                ->with(['user:id,first_name,last_name', 'targetUser:id,first_name,last_name'])
                ->latest('timestamp')
                ->latest('id')
                ->limit(5)
                ->get(),
        ]);
    }

    private function investigatorDashboard(
        User $user,
        CaseDeadlineService $deadlines,
        CaseAnalyticsService $analytics,
    ) {
        $today = CarbonImmutable::today();
        $ytdFrom = $today->startOfYear();

        $allCases = CaseModel::query()
            ->visibleTo($user)
            ->with('timeline')
            ->get();

        $activeCases = $allCases->where('status', '!=', CaseModel::STATUS_CLOSED)->values();
        $closedCount = $allCases->where('status', CaseModel::STATUS_CLOSED)->count();
        $deadlineSummary = $this->deadlineSummaryFor($activeCases, $deadlines, $today);

        $activeCaseRows = $this->sortActiveCaseRows($deadlineSummary['caseRows']);

        return view('dashboard', [
            'activeCount' => $activeCases->count(),
            'closedCount' => $closedCount,
            'totalCount' => $allCases->count(),
            'activeByStatus' => $activeCases->countBy('status'),
            'overdueCount' => $deadlineSummary['overdueCount'],
            'dueSoonCount' => $deadlineSummary['dueSoonCount'],
            'attentionRows' => $deadlineSummary['attentionRows'],
            'untrackedCount' => $deadlineSummary['untrackedCount'],
            'unclassifiedCount' => $deadlineSummary['unclassifiedCount'],
            'activeCaseRows' => array_slice($activeCaseRows, 0, self::ACTIVE_CASES_PREVIEW_LIMIT),
            'activeCasePreviewLimit' => self::ACTIVE_CASES_PREVIEW_LIMIT,
            'ytdFrom' => $ytdFrom,
            'ytdTo' => $today,
            'ytdMetrics' => $analytics->clearanceAndDisposition($allCases, $ytdFrom, $today),
            'profileSummary' => $this->caseProfileSummaryFor($allCases, $deadlines, $ytdFrom, $today),
        ]);
    }

    private function supervisorDashboard(
        User $user,
        CaseDeadlineService $deadlines,
        CaseAnalyticsService $analytics,
    ) {
        $today = CarbonImmutable::today();
        $ytdFrom = $today->startOfYear();

        $allCases = CaseModel::query()
            ->visibleTo($user)
            ->with(['timeline', 'investigator'])
            ->get();

        $activeCases = $allCases->where('status', '!=', CaseModel::STATUS_CLOSED)->values();
        $closedCount = $allCases->where('status', CaseModel::STATUS_CLOSED)->count();
        $deadlineSummary = $this->deadlineSummaryFor($activeCases, $deadlines, $today);

        $workloadBase = User::query()
            ->whereRelation('role', 'role_name', Role::INVESTIGATOR)
            ->approved();

        $workloadTotalCount = (clone $workloadBase)->count();

        $workloadInvestigators = (clone $workloadBase)
            ->where(fn ($query) => $query->where('is_active', true)->orWhereHas('cases', fn ($cases) => $cases->active()))
            ->withCount(['cases as active_cases_count' => fn ($query) => $query->active()])
            ->withSum(['cases as active_complexity_sum' => fn ($query) => $query->active()], 'complexity_weight')
            // Active investigators sort first so assignable capacity is never crowded out by deactivated accounts.
            ->orderByDesc('is_active')
            // COALESCE converts NULL from withSum() for zero-case investigators so NULL multiplication does not distort WCS ordering.
            ->orderByRaw('COALESCE(active_complexity_sum, 0) * (2 - performance_rating)')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(self::WORKLOAD_PREVIEW_LIMIT)
            ->get();

        return view('supervisor-dashboard', [
            'activeCount' => $activeCases->count(),
            'closedCount' => $closedCount,
            'totalCount' => $allCases->count(),
            'activeByStatus' => $activeCases->countBy('status'),
            'overdueCount' => $deadlineSummary['overdueCount'],
            'dueSoonCount' => $deadlineSummary['dueSoonCount'],
            'attentionRows' => $deadlineSummary['attentionRows'],
            'untrackedCount' => $deadlineSummary['untrackedCount'],
            'unclassifiedCount' => $deadlineSummary['unclassifiedCount'],
            'ytdFrom' => $ytdFrom,
            'ytdTo' => $today,
            'ytdMetrics' => $analytics->clearanceAndDisposition($allCases, $ytdFrom, $today),
            'profileSummary' => $this->caseProfileSummaryFor($allCases, $deadlines, $ytdFrom, $today),
            'workloadInvestigators' => $workloadInvestigators,
            'workloadTotalCount' => $workloadTotalCount,
            'suggestedInvestigatorId' => $workloadInvestigators->firstWhere('is_active', true)?->id,
        ]);
    }

    /**
     * @param  Collection<int, CaseModel>  $cases
     * @return array{
     *     overdueCount: int,
     *     dueSoonCount: int,
     *     attentionRows: list<array{case: CaseModel, milestone: array<string, mixed>}>,
     *     caseRows: list<array{case: CaseModel, deadlineStatus: ?string, milestone: ?array<string, mixed>}>,
     *     untrackedCount: int,
     *     unclassifiedCount: int
     * }
     */
    private function deadlineSummaryFor(Collection $cases, CaseDeadlineService $deadlines, CarbonImmutable $today): array
    {
        $attentionRows = [];
        $caseRows = [];
        $overdueCount = 0;
        $dueSoonCount = 0;
        $untracked = 0;

        foreach ($cases as $case) {
            $case->timeline?->setRelation('case', $case);
            $milestones = $deadlines->statusesFor($case->timeline, $today);

            if ($milestones === []) {
                $untracked++;
                $caseRows[] = ['case' => $case, 'deadlineStatus' => null, 'milestone' => null];

                continue;
            }

            $milestone = $deadlines->nextOutstandingFor($case->timeline, $today);
            $deadlineStatus = $deadlines->caseStatusFor($case->timeline, $today);
            $driverStatus = $milestone['status'] ?? CaseDeadlineService::STATUS_ON_TRACK;

            if ($driverStatus === CaseDeadlineService::STATUS_OVERDUE) {
                $overdueCount++;
            } elseif ($driverStatus === CaseDeadlineService::STATUS_DUE_SOON) {
                $dueSoonCount++;
            }

            if ($milestone !== null && in_array($driverStatus, [CaseDeadlineService::STATUS_OVERDUE, CaseDeadlineService::STATUS_DUE_SOON], true)) {
                $attentionRows[] = ['case' => $case, 'milestone' => $milestone];
            }

            $caseRows[] = ['case' => $case, 'deadlineStatus' => $deadlineStatus, 'milestone' => $milestone];
        }

        usort($attentionRows, fn (array $a, array $b) => [$a['milestone']['days_remaining'], $a['case']->id] <=> [$b['milestone']['days_remaining'], $b['case']->id]);

        return [
            'overdueCount' => $overdueCount,
            'dueSoonCount' => $dueSoonCount,
            'attentionRows' => array_slice($attentionRows, 0, 5),
            'caseRows' => $caseRows,
            'untrackedCount' => $untracked,
            'unclassifiedCount' => $cases->whereNull('is_torture_case')->count(),
        ];
    }

    /**
     * @param  list<array{case: CaseModel, deadlineStatus: ?string, milestone: ?array<string, mixed>}>  $rows
     * @return list<array{case: CaseModel, deadlineStatus: ?string, milestone: ?array<string, mixed>}>
     */
    private function sortActiveCaseRows(array $rows): array
    {
        usort($rows, static function (array $a, array $b): int {
            $aBucket = $a['milestone'] !== null ? 0 : ($a['deadlineStatus'] === CaseDeadlineService::STATUS_SUBMITTED ? 1 : 2);
            $bBucket = $b['milestone'] !== null ? 0 : ($b['deadlineStatus'] === CaseDeadlineService::STATUS_SUBMITTED ? 1 : 2);

            if ($aBucket !== $bBucket) {
                return $aBucket <=> $bBucket;
            }

            if ($aBucket === 0) {
                $byDays = $a['milestone']['days_remaining'] <=> $b['milestone']['days_remaining'];
                if ($byDays !== 0) {
                    return $byDays;
                }
            }

            return [$b['case']->docket_no, $b['case']->id] <=> [$a['case']->docket_no, $a['case']->id];
        });

        return $rows;
    }

    /**
     * Counts YTD FIR submissions eligible for Case profiles without running K-means on /home.
     *
     * @param  Collection<int, CaseModel>  $cases
     * @return array{submitted: int, eligible: int, excluded: int, min_eligible: int, ready: bool}
     */
    private function caseProfileSummaryFor(
        Collection $cases,
        CaseDeadlineService $deadlines,
        CarbonImmutable $from,
        CarbonImmutable $to,
    ): array {
        $submitted = 0;
        $eligible = 0;
        $excluded = 0;

        foreach ($cases as $case) {
            if (! $deadlines->isResolvedIn($case->timeline, $from, $to)) {
                continue;
            }

            $submitted++;
            $timeline = $case->timeline;
            $hasSnapshot = ($timeline->fir_snapshot_complexity ?? null) !== null
                && ($timeline->fir_snapshot_victims_count ?? null) !== null
                && ($timeline->fir_snapshot_respondents_count ?? null) !== null
                && ($timeline->fir_snapshot_complainants_count ?? null) !== null;
            $days = $deadlines->daysToFir($timeline);
            $complexity = $hasSnapshot
                ? (int) $timeline->fir_snapshot_complexity
                : (int) $case->complexity_weight;

            if ($days !== null && $days >= 0 && $complexity >= 1 && $complexity <= 5) {
                $eligible++;
            } else {
                $excluded++;
            }
        }

        return [
            'submitted' => $submitted,
            'eligible' => $eligible,
            'excluded' => $excluded,
            'min_eligible' => self::CASE_PROFILES_MIN_ELIGIBLE,
            'ready' => $eligible >= self::CASE_PROFILES_MIN_ELIGIBLE,
        ];
    }
}
