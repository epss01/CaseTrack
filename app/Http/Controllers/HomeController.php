<?php

namespace App\Http\Controllers;

use App\Models\CaseModel;
use App\Models\User;
use App\Services\CaseDeadlineService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request, CaseDeadlineService $deadlines)
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            $approved = User::query()->where('registration_status', User::REGISTRATION_APPROVED);

            return view('admin.dashboard', [
                'pendingCount' => User::where('registration_status', User::REGISTRATION_PENDING)->count(),
                'activeCount' => (clone $approved)->where('is_active', true)->count(),
                'inactiveCount' => (clone $approved)->where('is_active', false)->count(),
                'pending' => User::where('registration_status', User::REGISTRATION_PENDING)
                    ->with('role')->oldest()->orderBy('id')->limit(5)->get(),
            ]);
        }

        if ($user->isSupervisor()) {
            return $this->supervisorDashboard($deadlines);
        }

        if (! $user->isInvestigator()) {
            return view('home');
        }

        $cases = $user->cases()
            ->active()
            ->with('timeline')
            ->latest('docket_no')
            ->get();

        $byStatus = $user->cases()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('dashboard', $this->attentionFor($cases, $deadlines) + [
            'cases' => $cases,
            'activeCount' => $cases->count(),
            'closedCount' => $byStatus[CaseModel::STATUS_CLOSED] ?? 0,
            'totalCount' => $byStatus->sum(),
            'activeByStatus' => $byStatus->forget(CaseModel::STATUS_CLOSED),
        ]);
    }

    private function supervisorDashboard(CaseDeadlineService $deadlines)
    {
        $byStatus = CaseModel::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        // Use except() (non-mutating) because $byStatus is still read below for closedCount and totalCount.
        $activeByStatus = $byStatus->except([CaseModel::STATUS_CLOSED]);

        $cases = CaseModel::query()->active()->with(['timeline', 'investigator'])->get();

        return view('supervisor-dashboard', $this->attentionFor($cases, $deadlines) + [
            'activeCount' => $activeByStatus->sum(),
            'closedCount' => $byStatus[CaseModel::STATUS_CLOSED] ?? 0,
            'totalCount' => $byStatus->sum(),
            'activeByStatus' => $activeByStatus,
        ]);
    }

    /**
     * @param  Collection<int, CaseModel>  $cases
     * @return array{attentionRows: list<array{case: CaseModel, milestone: array<string, mixed>}>, untrackedCount: int, unclassifiedCount: int}
     */
    private function attentionFor(Collection $cases, CaseDeadlineService $deadlines): array
    {
        $rows = [];
        $untracked = 0;

        foreach ($cases as $case) {
            $case->timeline?->setRelation('case', $case);
            if ($case->timeline?->date_of_docket === null) {
                $untracked++;

                continue;
            }

            $milestone = $deadlines->nextOutstandingFor($case->timeline);
            if ($milestone && in_array($milestone['status'], [CaseDeadlineService::STATUS_OVERDUE, CaseDeadlineService::STATUS_DUE_SOON], true)) {
                $rows[] = ['case' => $case, 'milestone' => $milestone];
            }
        }

        usort($rows, fn (array $a, array $b) => [$a['milestone']['days_remaining'], $a['case']->id] <=> [$b['milestone']['days_remaining'], $b['case']->id]);

        return ['attentionRows' => array_slice($rows, 0, 5), 'untrackedCount' => $untracked,
            'unclassifiedCount' => $cases->whereNull('is_torture_case')->count()];
    }
}
